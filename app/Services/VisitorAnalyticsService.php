<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun statistik pengunjung & konten populer dari tabel visitor_logs
 * (dikumpulkan sendiri oleh aplikasi, bukan dari log cPanel).
 *
 * Definisi:
 *  - Kunjungan (hit)   : baris ber-action 'view' (halaman/detail dokumen) dan 'search'.
 *  - Pengunjung unik   : jumlah pengunjung berbeda per hari (visitor_hash; data lama memakai IP).
 *  - Diputar/Diunduh   : action 'play' / 'download'.
 */
class VisitorAnalyticsService
{
    public const HIT_ACTIONS = ['view', 'search'];

    public const PERIODS = [
        'today' => 'Hari Ini',
        '7d' => '7 Hari Terakhir',
        '30d' => '30 Hari Terakhir',
        'month' => 'Bulan Ini',
        'year' => 'Tahun Ini',
        'last_year' => 'Tahun Lalu',
        'all' => 'Semua Waktu',
        'custom' => 'Pilih Tanggal Sendiri',
    ];

    public const CHANNELS = [
        'all' => 'Semua (Website + Aplikasi Mobile)',
        'web' => 'Hanya Website',
        'mobile_api' => 'Hanya Aplikasi Mobile',
    ];

    public const TRAFFIC = [
        'human' => 'Pengunjung Normal (tanpa bot)',
        'all' => 'Semua Trafik (termasuk bot)',
        'bots' => 'Khusus Bot & Mencurigakan',
    ];

    public const DOC_TYPES = [
        'all' => 'Semua Jenis',
        'publication' => 'Publikasi',
        'brs' => 'BRS',
    ];

    /** Normalisasi input request menjadi filter yang valid. */
    public function filtersFromRequest(Request $request): array
    {
        $period = $request->input('period', '30d');
        if (!isset(self::PERIODS[$period])) {
            $period = '30d';
        }

        $now = now();
        $start = null;
        $end = $now->copy()->endOfDay();

        switch ($period) {
            case 'today':
                $start = $now->copy()->startOfDay();
                break;
            case '7d':
                $start = $now->copy()->subDays(6)->startOfDay();
                break;
            case 'month':
                $start = $now->copy()->startOfMonth();
                break;
            case 'year':
                $start = $now->copy()->startOfYear();
                break;
            case 'last_year':
                $start = $now->copy()->subYear()->startOfYear();
                $end = $now->copy()->subYear()->endOfYear();
                break;
            case 'all':
                $min = DB::table('visitor_logs')->min('created_at');
                $start = $min ? Carbon::parse($min)->startOfDay() : $now->copy()->subDays(29)->startOfDay();
                break;
            case 'custom':
                try {
                    $start = Carbon::parse($request->input('start_date'))->startOfDay();
                    $end = Carbon::parse($request->input('end_date'))->endOfDay();
                } catch (\Throwable $e) {
                    $start = $now->copy()->subDays(29)->startOfDay();
                    $end = $now->copy()->endOfDay();
                }
                if ($end->lt($start)) {
                    [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
                }
                break;
            default: // 30d
                $start = $now->copy()->subDays(29)->startOfDay();
        }

        $channel = $request->input('channel', 'all');
        $traffic = $request->input('traffic', 'human');
        $docType = $request->input('doc_type', 'all');
        $sort = $request->input('sort', 'downloads');

        return [
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'channel' => isset(self::CHANNELS[$channel]) ? $channel : 'all',
            'traffic' => isset(self::TRAFFIC[$traffic]) ? $traffic : 'human',
            'doc_type' => isset(self::DOC_TYPES[$docType]) ? $docType : 'all',
            'sort' => in_array($sort, ['downloads', 'plays', 'views'], true) ? $sort : 'downloads',
        ];
    }

    /** Parameter query string untuk mempertahankan filter pada tautan/ekspor. */
    public function queryParams(array $f): array
    {
        return array_filter([
            'period' => $f['period'],
            'start_date' => $f['period'] === 'custom' ? $f['start']->toDateString() : null,
            'end_date' => $f['period'] === 'custom' ? $f['end']->toDateString() : null,
            'channel' => $f['channel'],
            'traffic' => $f['traffic'],
            'doc_type' => $f['doc_type'],
            'sort' => $f['sort'],
        ]);
    }

    /**
     * Query dasar. Kanal 'admin' selalu dikecualikan (aktivitas admin bukan pengunjung).
     */
    private function base(array $f, bool $applyTraffic = true, ?Carbon $start = null, ?Carbon $end = null): Builder
    {
        $q = DB::table('visitor_logs')
            ->where('visitor_logs.channel', '!=', 'admin')
            ->whereBetween('visitor_logs.created_at', [$start ?? $f['start'], $end ?? $f['end']]);

        if ($f['channel'] !== 'all') {
            $q->where('visitor_logs.channel', $f['channel']);
        }

        if ($applyTraffic) {
            if ($f['traffic'] === 'human') {
                $q->where('visitor_logs.is_bot', false);
            } elseif ($f['traffic'] === 'bots') {
                $q->where('visitor_logs.is_bot', true);
            }
        }

        return $q;
    }

    private function hits(Builder $q): Builder
    {
        return $q->whereIn('visitor_logs.action', self::HIT_ACTIONS);
    }

    private function visitorExpr(): string
    {
        return 'COALESCE(visitor_logs.visitor_hash, visitor_logs.ip_address)';
    }

    private function dayExpr(): string
    {
        return DB::getDriverName() === 'sqlite' ? 'date(visitor_logs.created_at)' : 'DATE(visitor_logs.created_at)';
    }

    private function monthExpr(): string
    {
        return DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', visitor_logs.created_at)"
            : "DATE_FORMAT(visitor_logs.created_at, '%Y-%m')";
    }

    private function hourExpr(): string
    {
        return DB::getDriverName() === 'sqlite'
            ? "CAST(strftime('%H', visitor_logs.created_at) AS INTEGER)"
            : 'HOUR(visitor_logs.created_at)';
    }

    private function applyDocType(Builder $q, array $f): Builder
    {
        if ($f['doc_type'] !== 'all') {
            $q->join('documents as d_f', 'd_f.id', '=', 'visitor_logs.document_id')
                ->where('d_f.type', $f['doc_type']);
        }

        return $q;
    }

    /** Ringkasan angka utama + pembanding periode sebelumnya. */
    public function summary(array $f): array
    {
        $current = $this->periodNumbers($f, $f['start'], $f['end']);

        $previous = null;
        if ($f['period'] !== 'all') {
            $days = max(1, $f['start']->diffInDays($f['end']) + 1);
            $pEnd = $f['start']->copy()->subSecond();
            $pStart = $f['start']->copy()->subDays((int) $days)->startOfDay();
            $previous = $this->periodNumbers($f, $pStart, $pEnd);
        }

        $change = [];
        foreach ($current as $key => $value) {
            $change[$key] = $previous !== null ? $this->percentChange($previous[$key], $value) : null;
        }

        // Ringkasan bot selalu tampil (abaikan filter jenis trafik)
        $botBase = fn () => $this->base($f, false)->where('visitor_logs.is_bot', true);
        $bots = [
            'crawler' => (clone $botBase())->where('visitor_logs.traffic_flag', 'crawler')->count(),
            'suspicious' => (clone $botBase())->where('visitor_logs.traffic_flag', 'suspicious')->count(),
            'suspicious_ips' => (clone $botBase())->where('visitor_logs.traffic_flag', 'suspicious')->distinct()->count('visitor_logs.ip_address'),
        ];

        return ['current' => $current, 'previous' => $previous, 'change' => $change, 'bots' => $bots];
    }

    private function periodNumbers(array $f, Carbon $start, Carbon $end): array
    {
        $hits = $this->hits($this->base($f, true, $start, $end))->count();

        $daily = $this->hits($this->base($f, true, $start, $end))
            ->selectRaw($this->dayExpr() . ' as d, ' . $this->visitorExpr() . ' as v')
            ->distinct();
        $unique = DB::query()->fromSub($daily, 'x')->count();

        $content = function (string $action) use ($f, $start, $end) {
            $q = $this->base($f, true, $start, $end)->where('visitor_logs.action', $action);
            if ($action === 'view') {
                $q->whereNotNull('visitor_logs.document_id');
            }

            return $this->applyDocType($q, $f)->count();
        };

        return [
            'hits' => $hits,
            'unique' => $unique,
            'views' => $content('view'),
            'plays' => $content('play'),
            'downloads' => $content('download'),
        ];
    }

    private function percentChange(int $old, int $new): ?float
    {
        if ($old === 0) {
            return $new === 0 ? 0.0 : null; // null = tidak ada pembanding berarti
        }

        return round((($new - $old) / $old) * 100, 1);
    }

    /** Tren harian (rentang <= 92 hari) atau bulanan (lebih panjang / lintas tahun). */
    public function trend(array $f): array
    {
        $days = $f['start']->diffInDays($f['end']) + 1;
        $monthly = $days > 92;
        $expr = $monthly ? $this->monthExpr() : $this->dayExpr();

        $hitList = "'" . implode("','", self::HIT_ACTIONS) . "'";
        $rows = $this->base($f)
            ->selectRaw(
                "$expr as bucket,
                 SUM(CASE WHEN visitor_logs.action IN ($hitList) THEN 1 ELSE 0 END) as hits,
                 COUNT(DISTINCT CASE WHEN visitor_logs.action IN ($hitList) THEN " . $this->visitorExpr() . " END) as uniq,
                 SUM(CASE WHEN visitor_logs.action = 'play' THEN 1 ELSE 0 END) as plays,
                 SUM(CASE WHEN visitor_logs.action = 'download' THEN 1 ELSE 0 END) as downloads"
            )
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->keyBy('bucket');

        $labels = [];
        $series = ['hits' => [], 'unique' => [], 'plays' => [], 'downloads' => []];

        $cursor = $monthly ? $f['start']->copy()->startOfMonth() : $f['start']->copy()->startOfDay();
        $last = $f['end']->copy();
        while ($cursor->lte($last)) {
            $key = $monthly ? $cursor->format('Y-m') : $cursor->toDateString();
            $row = $rows->get($key);
            $labels[] = $monthly ? $cursor->translatedFormat('M Y') : $cursor->translatedFormat('d M');
            $series['hits'][] = (int) ($row->hits ?? 0);
            $series['unique'][] = (int) ($row->uniq ?? 0);
            $series['plays'][] = (int) ($row->plays ?? 0);
            $series['downloads'][] = (int) ($row->downloads ?? 0);
            $monthly ? $cursor->addMonth() : $cursor->addDay();
        }

        return ['monthly' => $monthly, 'labels' => $labels, 'series' => $series];
    }

    public function topPages(array $f, int $limit = 10): Collection
    {
        $rows = $this->hits($this->base($f))
            ->selectRaw("COALESCE(visitor_logs.page_label, 'Halaman Lainnya') as label, COUNT(*) as hits, COUNT(DISTINCT " . $this->visitorExpr() . ') as visitors')
            ->groupBy('label')
            ->orderByDesc('hits')
            ->limit($limit)
            ->get();

        $total = max(1, (int) $rows->sum('hits'));

        return $rows->map(function ($r) use ($total) {
            $r->percent = round($r->hits / $total * 100, 1);

            return $r;
        });
    }

    /** Peringkat dokumen pada periode terpilih + total akumulasi sepanjang waktu. */
    public function topDocuments(array $f, int $limit = 10): Collection
    {
        $q = $this->base($f)
            ->join('documents', 'documents.id', '=', 'visitor_logs.document_id')
            ->leftJoin('indicators', 'indicators.id', '=', 'documents.indicator_id')
            ->whereNotNull('visitor_logs.document_id')
            ->whereIn('visitor_logs.action', ['view', 'play', 'download']);

        if ($f['doc_type'] !== 'all') {
            $q->where('documents.type', $f['doc_type']);
        }

        $order = ['downloads' => 'downloads', 'plays' => 'plays', 'views' => 'views'][$f['sort']];

        return $q->selectRaw(
            "documents.id, documents.uuid, documents.title, documents.type, documents.year,
             indicators.name as indicator_name,
             documents.view_count as total_views, documents.play_count as total_plays, documents.download_count as total_downloads,
             SUM(CASE WHEN visitor_logs.action = 'view' THEN 1 ELSE 0 END) as views,
             SUM(CASE WHEN visitor_logs.action = 'play' THEN 1 ELSE 0 END) as plays,
             SUM(CASE WHEN visitor_logs.action = 'download' THEN 1 ELSE 0 END) as downloads"
        )
            ->groupBy(
                'documents.id', 'documents.uuid', 'documents.title', 'documents.type', 'documents.year',
                'indicators.name', 'documents.view_count', 'documents.play_count', 'documents.download_count'
            )
            ->orderByDesc($order)
            ->orderByDesc('views')
            ->limit($limit)
            ->get();
    }

    /** Kata kunci pencarian (teks & suara) terpopuler. */
    public function topKeywords(array $f, int $limit = 10): Collection
    {
        $rows = $this->base($f)
            ->whereIn('visitor_logs.action', ['search', 'voice_search'])
            ->whereNotNull('visitor_logs.search_data')
            ->orderByDesc('visitor_logs.id')
            ->limit(5000)
            ->pluck('visitor_logs.search_data');

        $tally = [];
        foreach ($rows as $json) {
            $data = is_string($json) ? json_decode($json, true) : $json;
            if (!is_array($data)) {
                continue;
            }
            $term = $data['query'] ?? $data['transcript'] ?? null;
            $term = is_string($term) ? mb_strtolower(trim($term)) : '';
            if ($term === '') {
                continue;
            }
            $tally[$term] = ($tally[$term] ?? 0) + 1;
        }
        arsort($tally);

        return collect(array_slice($tally, 0, $limit, true))
            ->map(fn ($count, $term) => (object) ['term' => $term, 'count' => $count])
            ->values();
    }

    public function devices(array $f): Collection
    {
        $labels = ['desktop' => 'Komputer', 'mobile' => 'HP / Tablet', 'tablet' => 'Tablet', 'bot' => 'Bot / Skrip', 'unknown' => 'Tidak diketahui'];

        $rows = $this->hits($this->base($f))
            ->selectRaw("COALESCE(visitor_logs.device_type, 'unknown') as device, COUNT(*) as hits")
            ->groupBy('device')
            ->orderByDesc('hits')
            ->get();

        return $rows->map(function ($r) use ($labels) {
            $r->label = $labels[$r->device] ?? ucfirst($r->device);

            return $r;
        });
    }

    public function referrers(array $f, int $limit = 6): Collection
    {
        return $this->hits($this->base($f))
            ->selectRaw("COALESCE(visitor_logs.referrer_domain, 'Tidak tercatat') as label, COUNT(*) as hits")
            ->groupBy('label')
            ->orderByDesc('hits')
            ->limit($limit)
            ->get();
    }

    /** Distribusi jam 0-23. */
    public function hours(array $f): array
    {
        $rows = $this->hits($this->base($f))
            ->selectRaw($this->hourExpr() . ' as h, COUNT(*) as hits')
            ->groupBy('h')
            ->pluck('hits', 'h');

        $out = [];
        for ($h = 0; $h < 24; $h++) {
            $out[] = (int) ($rows[$h] ?? 0);
        }

        return $out;
    }

    /** Daftar IP berpenanda bot/mencurigakan (mengabaikan filter jenis trafik). */
    public function botActivity(array $f, int $limit = 50): Collection
    {
        return $this->base($f, false)
            ->where('visitor_logs.is_bot', true)
            ->selectRaw(
                'visitor_logs.ip_address, visitor_logs.traffic_flag, COUNT(*) as hits,
                 MAX(visitor_logs.created_at) as last_seen, MAX(visitor_logs.flag_reason) as reason,
                 MAX(visitor_logs.page_visited) as sample_page, MAX(visitor_logs.channel) as channel'
            )
            ->groupBy('visitor_logs.ip_address', 'visitor_logs.traffic_flag')
            ->orderByRaw("CASE WHEN visitor_logs.traffic_flag = 'suspicious' THEN 0 ELSE 1 END")
            ->orderByDesc('hits')
            ->limit($limit)
            ->get();
    }

    /** Semua data sekaligus (dipakai halaman & ekspor). */
    public function report(array $f, int $limit = 10): array
    {
        return [
            'filters' => $f,
            'summary' => $this->summary($f),
            'trend' => $this->trend($f),
            'pages' => $this->topPages($f, $limit),
            'documents' => $this->topDocuments($f, $limit),
            'keywords' => $this->topKeywords($f, $limit),
            'devices' => $this->devices($f),
            'referrers' => $this->referrers($f),
            'hours' => $this->hours($f),
            'bots' => $this->botActivity($f),
        ];
    }
}
