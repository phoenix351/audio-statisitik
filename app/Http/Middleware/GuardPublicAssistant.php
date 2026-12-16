<?php

namespace App\Http\Middleware;

use App\Models\VisitorLog;
use App\Services\TrafficClassifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware keamanan untuk endpoint asisten percakapan publik (tanpa login).
 * - Memblokir bot/crawler/automation tools (berbasis TrafficClassifier).
 * - Menerapkan rate limit bertingkat (menit/jam/hari) per visitor_hash & IP.
 * - Menerapkan auto-cooldown ban sementara & global daily circuit breaker.
 */
class GuardPublicAssistant
{
    public function __construct(
        private TrafficClassifier $classifier
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $class = $this->classifier->classify($request, false);
        $visitorHash = $class['visitor_hash'];

        // 1. Blokir tegas bot, crawler, dan automation tool (curl, python, headless, dll.)
        if ($class['traffic_flag'] !== TrafficClassifier::NORMAL) {
            $this->logSuspicious($request, 'Blokir akses asisten: ' . ($class['flag_reason'] ?? $class['traffic_flag']));

            return response()->json([
                'success' => false,
                'code'    => 'bot_blocked',
                'message' => 'Akses otomatis tidak diizinkan pada layanan asisten statistik.',
            ], 403);
        }

        // 2. Cek temporary ban akibat pelanggaran berulang
        $banKey = "assistant:ban:{$visitorHash}";
        if (Cache::has($banKey)) {
            return response()->json([
                'success' => false,
                'code'    => 'temporarily_blocked',
                'message' => 'Akses asisten Anda dibatasi sementara karena aktivitas tidak wajar. Silakan coba lagi nanti.',
            ], 429);
        }

        // 3. Global daily circuit breaker (lindungi kuota Gemini admin)
        $globalCap = (int) config('assistant.rate_limits.global_daily_cap', 2000);
        $globalKey = 'assistant:global_day:' . now()->format('Ymd');
        $globalCount = (int) Cache::get($globalKey, 0);
        if ($globalCount >= $globalCap) {
            return response()->json([
                'success'       => false,
                'code'          => 'quota_exceeded',
                'fallback_mode' => true,
                'message'       => 'Layanan asisten percakapan sedang mencapai batas harian. Silakan gunakan pencarian kata kunci atau putar ringkasan audio dokumen.',
            ], 503);
        }

        // Hanya hitung rate limit untuk permintaan tanya (POST /ask) & sintesis audio
        if ($request->isMethod('POST')) {
            $limits = [
                ['key' => "assistant:min:{$visitorHash}",  'max' => (int) config('assistant.rate_limits.per_minute', 8),   'decay' => 60,    'label' => 'per menit'],
                ['key' => "assistant:hour:{$visitorHash}", 'max' => (int) config('assistant.rate_limits.per_hour', 40),   'decay' => 3600,  'label' => 'per jam'],
                ['key' => "assistant:day:{$visitorHash}",  'max' => (int) config('assistant.rate_limits.per_day', 100),   'decay' => 86400, 'label' => 'per hari'],
            ];

            foreach ($limits as $limit) {
                if (RateLimiter::tooManyAttempts($limit['key'], $limit['max'])) {
                    $this->recordViolation($request, $visitorHash, "Melebihi batas pertanyaan {$limit['label']}");

                    return response()->json([
                        'success'     => false,
                        'code'        => 'rate_limited',
                        'retry_after' => RateLimiter::availableIn($limit['key']),
                        'message'     => "Anda mengirim pertanyaan terlalu cepat (batas {$limit['label']} tercapai). Mohon tunggu sebentar sebelum bertanya lagi.",
                    ], 429);
                }
            }

            foreach ($limits as $limit) {
                RateLimiter::hit($limit['key'], $limit['decay']);
            }

            Cache::add($globalKey, 0, 90000);
            Cache::increment($globalKey);
        }

        $request->attributes->set('_assistant_visitor_hash', $visitorHash);

        return $next($request);
    }

    public static function recordViolation(Request $request, string $visitorHash, string $reason): void
    {
        $window = (int) config('assistant.abuse.violation_window_seconds', 600);
        $maxViolations = (int) config('assistant.abuse.max_violations', 5);
        $banSeconds = (int) config('assistant.abuse.ban_seconds', 3600);

        $vKey = "assistant:violations:{$visitorHash}";
        Cache::add($vKey, 0, $window);
        $count = (int) Cache::increment($vKey);

        if ($count >= $maxViolations) {
            Cache::put("assistant:ban:{$visitorHash}", true, $banSeconds);
            self::logSuspiciousStatic($request, "Auto-ban asisten ({$count}x pelanggaran): {$reason}");
        }
    }

    private function logSuspicious(Request $request, string $reason): void
    {
        self::logSuspiciousStatic($request, $reason);
    }

    private static function logSuspiciousStatic(Request $request, string $reason): void
    {
        try {
            VisitorLog::logVisit(
                $request->path(),
                'assistant_blocked',
                null,
                ['reason' => $reason],
                VisitorLog::CHANNEL_WEB,
                'Asisten Diblokir'
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
