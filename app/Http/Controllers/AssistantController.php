<?php

namespace App\Http\Controllers;

use App\Http\Middleware\GuardPublicAssistant;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Document;
use App\Models\VisitorLog;
use App\Services\StatisticalChatService;
use App\Services\TrafficClassifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class AssistantController extends Controller
{
    public function __construct(
        private StatisticalChatService $chat,
        private TrafficClassifier $classifier
    ) {}

    public function ask(Request $request)
    {
        $maxChars = (int) config('assistant.input.max_chars', 400);
        $maxAudioKb = (int) config('assistant.input.max_audio_kb', 1024);

        $validated = $request->validate([
            'text'          => ['nullable', 'string', "max:{$maxChars}"],
            'audio'         => ['nullable', 'file', "max:{$maxAudioKb}", 'mimes:webm,ogg,mp3,wav,m4a,mp4'],
            'session_uuid'  => ['nullable', 'uuid'],
            'document_uuid' => ['nullable', 'uuid'],
            'input_mode'    => ['nullable', 'string', 'in:text,voice'],
        ]);

        $text = trim((string) ($validated['text'] ?? ''));
        $audioFile = $request->file('audio');

        if ($text === '' && $audioFile === null) {
            return response()->json([
                'success' => false,
                'message' => 'Silakan ketik pertanyaan atau rekam suara Anda terlebih dahulu.',
            ], 422);
        }

        $visitorHash = (string) ($request->attributes->get('_assistant_visitor_hash')
            ?: $this->classifier->classify($request, false)['visitor_hash']);

        $lockSeconds = (int) config('assistant.abuse.lock_seconds', 15);
        $lock = Cache::lock("assistant:lock:{$visitorHash}", $lockSeconds);

        if (!$lock->get()) {
            return response()->json([
                'success' => false,
                'code'    => 'concurrent_request',
                'message' => 'Pertanyaan sebelumnya masih diproses. Mohon tunggu sebentar.',
            ], 429);
        }

        try {
            $session = null;
            if (!empty($validated['session_uuid'])) {
                $session = ChatSession::where('uuid', $validated['session_uuid'])->first();
            }

            $activeDoc = null;
            if (!empty($validated['document_uuid'])) {
                $activeDoc = Document::active()->completed()->where('uuid', $validated['document_uuid'])->first();
            }

            if (!$session) {
                $session = ChatSession::create([
                    'visitor_hash'       => $visitorHash,
                    'channel'            => 'web',
                    'active_document_id' => $activeDoc?->id,
                    'last_activity_at'   => now(),
                ]);
            } elseif ($activeDoc && $session->active_document_id !== $activeDoc->id) {
                $session->update(['active_document_id' => $activeDoc->id]);
            }

            $maxTurns = (int) config('assistant.rate_limits.max_turns_per_session', 20);
            if ($session->turn_count >= $maxTurns) {
                return response()->json([
                    'success'      => false,
                    'code'         => 'session_limit',
                    'session_uuid' => $session->uuid,
                    'message'      => 'Batas panjang percakapan untuk sesi ini telah tercapai. Silakan mulai sesi baru.',
                ], 429);
            }

            $inputMode = $validated['input_mode'] ?? ($audioFile ? 'voice' : 'text');
            $result = $this->chat->ask($session, $text, $audioFile, $inputMode);

            if ($result['security_flag'] === 'prompt_injection') {
                GuardPublicAssistant::recordViolation($request, $visitorHash, 'Indikasi prompt injection');
            }

            $assistantMsg = $result['assistant_message'];

            VisitorLog::logVisit(
                'assistant/ask',
                'assistant_chat',
                $session->active_document_id,
                [
                    'input_mode' => $inputMode,
                    'intent'     => $assistantMsg->intent,
                    'query'      => mb_substr($result['user_message']->message_text, 0, 120),
                ],
                VisitorLog::CHANNEL_WEB,
                'Asisten Statistik'
            );

            return response()->json([
                'success'      => true,
                'session_uuid' => $session->uuid,
                'user_text'    => $result['user_message']->message_text,
                'message'      => [
                    'uuid'                  => $assistantMsg->uuid,
                    'text_answer'           => $assistantMsg->message_text,
                    'spoken_answer'         => $assistantMsg->spoken_text,
                    'intent'                => $assistantMsg->intent,
                    'cited_documents'       => $assistantMsg->cited_documents ?? [],
                    'chart_series'          => $assistantMsg->chart_series,
                    'follow_up_suggestions' => $assistantMsg->follow_up_suggestions ?? [],
                    'audio_url'             => route('assistant.audio', ['messageUuid' => $assistantMsg->uuid]),
                    'has_cached_audio'      => !empty($assistantMsg->audio_path),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('[Assistant] Gagal memproses pertanyaan', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Maaf, sistem sedang sibuk memproses data statistik. Silakan coba beberapa saat lagi.',
            ], 500);
        } finally {
            $lock->release();
        }
    }

    /**
     * On-demand Gemini Kore TTS untuk balasan asisten tertentu.
     */
    public function audio(string $messageUuid)
    {
        $message = ChatMessage::where('uuid', $messageUuid)
            ->where('role', 'assistant')
            ->firstOrFail();

        try {
            $message = $this->chat->synthesizeMessageAudio($message);
        } catch (\Throwable $e) {
            Log::error('[Assistant] Gagal sintesis audio Kore', [
                'message_uuid' => $messageUuid,
                'error'        => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Audio suara Kore gagal dibuat saat ini. Silakan baca jawaban teks di layar.',
            ], 503);
        }

        $disk = Storage::disk((string) config('assistant.cache.audio_disk', 'local'));
        if (!$message->audio_path || !$disk->exists($message->audio_path)) {
            abort(404);
        }

        $fullPath = $disk->path($message->audio_path);

        return response()->file($fullPath, [
            'Content-Type'  => 'audio/mpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function history(string $sessionUuid)
    {
        $session = ChatSession::where('uuid', $sessionUuid)->firstOrFail();

        $messages = $session->messages()->get()->map(fn(ChatMessage $m) => [
            'uuid'                  => $m->uuid,
            'role'                  => $m->role,
            'input_mode'            => $m->input_mode,
            'text_answer'           => $m->message_text,
            'spoken_answer'         => $m->spoken_text,
            'intent'                => $m->intent,
            'cited_documents'       => $m->cited_documents ?? [],
            'chart_series'          => $m->chart_series,
            'follow_up_suggestions' => $m->follow_up_suggestions ?? [],
            'audio_url'             => $m->role === 'assistant'
                ? route('assistant.audio', ['messageUuid' => $m->uuid])
                : null,
        ]);

        return response()->json([
            'success'      => true,
            'session_uuid' => $session->uuid,
            'messages'     => $messages,
        ]);
    }
}
