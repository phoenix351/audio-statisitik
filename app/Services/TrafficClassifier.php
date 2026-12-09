<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Mengklasifikasikan request: normal / crawler / suspicious.
 * Bot TIDAK dibuang, hanya ditandai agar bisa difilter & dipantau admin.
 */
class TrafficClassifier
{
    public const NORMAL = 'normal';
    public const CRAWLER = 'crawler';
    public const SUSPICIOUS = 'suspicious';

    /** Batas hit per menit per IP sebelum dianggap mencurigakan. */
    public const RATE_LIMIT_PER_MINUTE = 40;

    private const CRAWLER_PATTERN = '/googlebot|bingbot|slurp|duckduckbot|baiduspider|yandex|facebookexternalhit|applebot|semrush|ahrefs|mj12bot|petalbot|bytespider|bot\b|crawler|spider/i';
    private const TOOL_PATTERN = '/curl|wget|python-requests|python-urllib|aiohttp|scrapy|sqlmap|nikto|nmap|masscan|go-http-client|libwww|httpclient|havij|acunetix|headlesschrome|phantomjs/i';
    private const PROBE_PATTERN = '/wp-login|wp-admin|xmlrpc|phpmyadmin|\.env|\.git|vendor\/phpunit|eval-stdin|cgi-bin|\.php$|etc\/passwd|shell|adminer/i';

    /**
     * @return array{is_bot:bool, traffic_flag:string, flag_reason:?string, device_type:string, referrer_domain:string, visitor_hash:string}
     */
    public function classify(Request $request, bool $countRate = true): array
    {
        if ($cached = $request->attributes->get('_traffic_class')) {
            return $cached;
        }

        $ua = (string) $request->userAgent();
        $ip = (string) $request->ip();
        $flag = self::NORMAL;
        $reason = null;

        if (preg_match(self::PROBE_PATTERN, '/' . ltrim($request->path(), '/'))) {
            $flag = self::SUSPICIOUS;
            $reason = 'Mencoba membuka alamat sensitif: /' . mb_substr($request->path(), 0, 80);
        } elseif ($ua === '') {
            $flag = self::SUSPICIOUS;
            $reason = 'Tanpa identitas browser (User-Agent kosong)';
        } elseif (preg_match(self::TOOL_PATTERN, $ua, $m)) {
            $flag = self::SUSPICIOUS;
            $reason = 'Alat akses otomatis: ' . strtolower($m[0]);
        } elseif (preg_match(self::CRAWLER_PATTERN, $ua, $m)) {
            $flag = self::CRAWLER;
            $reason = 'Crawler / mesin pencari: ' . $m[0];
        }

        if ($countRate && $flag === self::NORMAL && $ip !== '') {
            $hits = $this->hitCount($ip);
            if ($hits > self::RATE_LIMIT_PER_MINUTE) {
                $flag = self::SUSPICIOUS;
                $reason = "Akses beruntun terlalu cepat ({$hits} hit/menit)";
            }
        }

        $result = [
            'is_bot' => $flag !== self::NORMAL,
            'traffic_flag' => $flag,
            'flag_reason' => $reason,
            'device_type' => $this->device($ua),
            'referrer_domain' => $this->referrer($request),
            'visitor_hash' => hash('sha256', $ip . '|' . $ua . '|' . now()->toDateString() . '|' . config('app.key')),
        ];

        $request->attributes->set('_traffic_class', $result);

        return $result;
    }

    private function hitCount(string $ip): int
    {
        $key = 'vt:rate:' . $ip . ':' . now()->format('YmdHi');
        Cache::add($key, 0, 120);

        return (int) Cache::increment($key);
    }

    public function device(string $ua): string
    {
        if ($ua === '') {
            return 'unknown';
        }
        if (preg_match('/ipad|tablet|kindle|silk/i', $ua)) {
            return 'tablet';
        }
        if (preg_match('/mobi|android|iphone|ipod|blackberry|opera mini/i', $ua)) {
            return 'mobile';
        }
        if (preg_match('/okhttp|dart|cfnetwork|reactnative|expo/i', $ua)) {
            return 'mobile';
        }
        if (preg_match(self::TOOL_PATTERN, $ua) || preg_match(self::CRAWLER_PATTERN, $ua)) {
            return 'bot';
        }

        return 'desktop';
    }

    private function referrer(Request $request): string
    {
        $ref = $request->headers->get('referer');
        if (!$ref) {
            return 'Langsung';
        }
        $host = parse_url($ref, PHP_URL_HOST);
        if (!$host) {
            return 'Langsung';
        }
        if (strcasecmp($host, $request->getHost()) === 0) {
            return 'Internal';
        }

        return mb_substr(preg_replace('/^www\./i', '', $host), 0, 150);
    }
}
