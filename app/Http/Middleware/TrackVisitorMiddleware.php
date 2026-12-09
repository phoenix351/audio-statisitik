<?php

namespace App\Http\Middleware;

use App\Models\VisitorLog;
use App\Services\TrafficClassifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat kunjungan halaman publik secara terpusat.
 * - Hanya GET pada halaman publik (daftar halaman di bawah).
 * - Halaman detail & pencarian dicatat langsung oleh controller (butuh dokumen/kata kunci).
 * - Percobaan membuka alamat sensitif (mis. /wp-login.php) juga dicatat sebagai mencurigakan.
 * - Bot/crawler TIDAK dibuang, hanya ditandai.
 */
class TrackVisitorMiddleware
{
    private const TRACKED_ROUTES = [
        'home' => 'Beranda',
        'documents.publications' => 'Daftar Publikasi',
        'documents.brs' => 'Daftar BRS',
        'documents.index' => 'Daftar Dokumen',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $this->track($request, $response);
        } catch (\Throwable $e) {
            report($e);
        }

        return $response;
    }

    private function track(Request $request, Response $response): void
    {
        if (!$request->isMethod('GET') || $request->is('admin', 'admin/*')) {
            return;
        }

        $name = $request->route()?->getName();

        if ($name && isset(self::TRACKED_ROUTES[$name]) && $response->getStatusCode() < 400) {
            VisitorLog::logVisit($request->path(), 'view', null, null, VisitorLog::CHANNEL_WEB, self::TRACKED_ROUTES[$name]);

            return;
        }

        // Alamat tidak dikenal: catat hanya bila terindikasi probing.
        if (!$name && $response->getStatusCode() >= 400) {
            $class = app(TrafficClassifier::class)->classify($request, false);
            if ($class['traffic_flag'] === TrafficClassifier::SUSPICIOUS) {
                VisitorLog::logVisit($request->path(), 'view', null, null, VisitorLog::CHANNEL_WEB, 'Akses Tidak Dikenal');
            }
        }
    }
}
