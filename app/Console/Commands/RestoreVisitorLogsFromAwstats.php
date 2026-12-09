<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use ZipArchive;

class RestoreVisitorLogsFromAwstats extends Command
{
    protected $signature = 'analytics:restore-from-awstats
        {source=awstats.zip : Path ke file .zip atau folder berisi file awstats*.txt}
        {--date=2026-12-09 : Tanggal saat migrasi menimpa created_at (YYYY-MM-DD)}
        {--before= : Abaikan data AWStats mulai tanggal ini (default: sama dengan --date)}
        {--max-id= : Batas atas kolom id yang dipulihkan}
        {--window-start= : Awal rentang created_at burst (mis. "2026-12-09 02:09:00")}
        {--window-end= : Akhir rentang created_at burst (eksklusif, mis. "2026-12-09 02:10:00")}
        {--dry-run : Simulasikan tanpa mengubah database}';

    protected $description = 'Mendistribusikan ulang created_at visitor_logs yang tertimpa migrasi berdasarkan proporsi harian AWStats';

    public function handle(): int
    {
        $source = (string) $this->argument('source');
        if (!file_exists($source)) {
            $source = base_path($source);
        }
        if (!file_exists($source)) {
            $this->error("Sumber AWStats tidak ditemukan: {$this->argument('source')}");

            return self::FAILURE;
        }

        $migrationDate = (string) $this->option('date');
        $beforeDate = (string) ($this->option('before') ?: $migrationDate);
        $beforeYmd = str_replace('-', '', $beforeDate);

        $dailyWeights = $this->loadAwstatsDaily($source, $beforeYmd);
        if (empty($dailyWeights)) {
            $this->error('Tidak ada data harian (BEGIN_DAY) yang valid ditemukan di sumber AWStats.');

            return self::FAILURE;
        }

        $targetQuery = $this->buildTargetQuery($migrationDate);
        if ($targetQuery === null) {
            return self::FAILURE;
        }

        $ids = $targetQuery->orderBy('id')->pluck('id')->all();
        $totalRows = count($ids);

        if ($totalRows === 0) {
            $this->warn('Tidak ada baris visitor_logs yang cocok dengan kriteria pemulihan.');

            return self::SUCCESS;
        }

        $allocation = $this->allocateByWeight($totalRows, $dailyWeights);

        $this->info(sprintf(
            'AWStats: %d hari (%s s.d. %s), total pages = %s',
            count($dailyWeights),
            array_key_first($dailyWeights),
            array_key_last($dailyWeights),
            number_format(array_sum($dailyWeights))
        ));
        $this->info(sprintf(
            'Target visitor_logs: %s baris (id %d s.d. %d)',
            number_format($totalRows),
            $ids[0],
            $ids[$totalRows - 1]
        ));

        $this->printMonthlyPreview($allocation);

        if ($this->option('dry-run')) {
            $this->comment('Mode --dry-run aktif: tidak ada perubahan yang ditulis ke database.');

            return self::SUCCESS;
        }

        $this->ensureCreatedAtNotAutoUpdated();

        $updates = $this->buildTimestampAssignments($ids, $allocation);
        $this->applyBatchUpdates($updates);

        $this->info('Selesai: created_at berhasil didistribusikan ulang berdasarkan data AWStats.');

        return self::SUCCESS;
    }

    /** @return array<string, int> [YYYYMMDD => pages] terurut kronologis */
    private function loadAwstatsDaily(string $source, string $beforeYmd): array
    {
        $daily = [];

        if (is_dir($source)) {
            $files = glob(rtrim($source, '/\\') . DIRECTORY_SEPARATOR . '*.txt') ?: [];
            foreach ($files as $file) {
                $content = file_get_contents($file);
                if ($content !== false) {
                    $this->parseAwstatsContent($content, $beforeYmd, $daily);
                }
            }
        } else {
            $zip = new ZipArchive();
            if ($zip->open($source) !== true) {
                $this->error("Gagal membuka file zip: {$source}");

                return [];
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (!is_string($name) || !str_ends_with($name, '.txt')) {
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if ($content !== false) {
                    $this->parseAwstatsContent($content, $beforeYmd, $daily);
                }
            }
            $zip->close();
        }

        ksort($daily);

        return array_filter($daily, fn (int $pages) => $pages > 0);
    }

    /** @param array<string, int> $daily */
    private function parseAwstatsContent(string $content, string $beforeYmd, array &$daily): void
    {
        if (!preg_match('/BEGIN_DAY\s+\d+\R(.*?)END_DAY/s', $content, $match)) {
            return;
        }

        $lines = preg_split('/\R+/', trim($match[1])) ?: [];
        foreach ($lines as $line) {
            $parts = preg_split('/\s+/', trim($line));
            if (!$parts || count($parts) < 5) {
                continue;
            }
            $ymd = $parts[0];
            $pages = (int) $parts[1];
            if (!preg_match('/^\d{8}$/', $ymd) || $ymd >= $beforeYmd) {
                continue;
            }
            $daily[$ymd] = ($daily[$ymd] ?? 0) + $pages;
        }
    }

    private function buildTargetQuery(string $migrationDate)
    {
        $maxId = $this->option('max-id');
        $winStart = $this->option('window-start');
        $winEnd = $this->option('window-end');

        $q = DB::table('visitor_logs');

        if ($maxId !== null) {
            $q->where('id', '<=', (int) $maxId);
        }

        if ($winStart && $winEnd) {
            return $q->where('created_at', '>=', $winStart)->where('created_at', '<', $winEnd);
        }

        if ($maxId !== null && !$winStart && !$winEnd) {
            return $q->whereDate('created_at', $migrationDate);
        }

        // Deteksi otomatis menit dengan lonjakan terbanyak pada tanggal migrasi
        $minuteExpr = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m-%d %H:%M', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m-%d %H:%i')";

        $burst = DB::table('visitor_logs')
            ->whereDate('created_at', $migrationDate)
            ->selectRaw("{$minuteExpr} as m, COUNT(*) as cnt")
            ->groupBy('m')
            ->orderByDesc('cnt')
            ->first();

        if (!$burst || !$burst->m) {
            $this->warn("Tidak ditemukan baris visitor_logs pada tanggal {$migrationDate}.");

            return null;
        }

        $start = Carbon::createFromFormat('Y-m-d H:i', $burst->m)->startOfMinute();
        $end = $start->copy()->addMinute();

        $this->line("Deteksi otomatis jendela migrasi: {$start->format('Y-m-d H:i:s')} s.d. {$end->format('Y-m-d H:i:s')} ({$burst->cnt} baris)");

        return $q->where('created_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $end->format('Y-m-d H:i:s'));
    }

    /**
     * Alokasi largest-remainder agar total baris terbagi tepat tanpa sisa.
     *
     * @param  array<string, int>  $weights
     * @return array<string, int>
     */
    private function allocateByWeight(int $totalRows, array $weights): array
    {
        $totalWeight = array_sum($weights);
        $allocated = [];
        $remainders = [];
        $assigned = 0;

        foreach ($weights as $ymd => $weight) {
            $exact = ($totalRows * $weight) / $totalWeight;
            $base = (int) floor($exact);
            $allocated[$ymd] = $base;
            $remainders[$ymd] = $exact - $base;
            $assigned += $base;
        }

        arsort($remainders);
        $leftover = $totalRows - $assigned;
        foreach (array_keys($remainders) as $ymd) {
            if ($leftover <= 0) {
                break;
            }
            $allocated[$ymd]++;
            $leftover--;
        }

        return array_filter($allocated, fn (int $count) => $count > 0);
    }

    /** @param array<string, int> $allocation */
    private function printMonthlyPreview(array $allocation): void
    {
        $monthly = [];
        foreach ($allocation as $ymd => $count) {
            $ym = substr($ymd, 0, 4) . '-' . substr($ymd, 4, 2);
            $monthly[$ym] = ($monthly[$ym] ?? 0) + $count;
        }

        $rows = [];
        foreach ($monthly as $ym => $count) {
            $rows[] = [$ym, number_format($count)];
        }

        $this->table(['Bulan', 'Jumlah Baris Dialokasikan'], $rows);
    }

    private function ensureCreatedAtNotAutoUpdated(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE visitor_logs MODIFY created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }
    }

    /**
     * @param  int[]  $ids
     * @param  array<string, int>  $allocation
     * @return array<int, string> [id => 'Y-m-d H:i:s']
     */
    private function buildTimestampAssignments(array $ids, array $allocation): array
    {
        $updates = [];
        $cursor = 0;

        foreach ($allocation as $ymd => $count) {
            $dayStart = Carbon::createFromFormat('Ymd', $ymd)->setTime(1, 0, 0);
            $spanSeconds = 22 * 3600; // 01:00:00 s.d. 22:59:59

            for ($i = 0; $i < $count; $i++) {
                $offset = $count > 1 ? (int) floor(($i * $spanSeconds) / $count) : 12 * 3600;
                $updates[$ids[$cursor]] = $dayStart->copy()->addSeconds($offset)->format('Y-m-d H:i:s');
                $cursor++;
            }
        }

        return $updates;
    }

    /** @param array<int, string> $updates */
    private function applyBatchUpdates(array $updates): void
    {
        $chunks = array_chunk($updates, 500, true);
        $bar = $this->output->createProgressBar(count($updates));
        $bar->start();

        DB::transaction(function () use ($chunks, $bar) {
            foreach ($chunks as $chunk) {
                $cases = [];
                $bindings = [];
                $idPlaceholders = [];

                foreach ($chunk as $id => $ts) {
                    $cases[] = 'WHEN ? THEN ?';
                    $bindings[] = $id;
                    $bindings[] = $ts;
                }

                foreach (array_keys($chunk) as $id) {
                    $idPlaceholders[] = '?';
                    $bindings[] = $id;
                }

                $sql = 'UPDATE visitor_logs SET created_at = CASE id '
                    . implode(' ', $cases)
                    . ' END WHERE id IN (' . implode(',', $idPlaceholders) . ')';

                DB::update($sql, $bindings);
                $bar->advance(count($chunk));
            }
        });

        $bar->finish();
        $this->newLine();
    }
}
