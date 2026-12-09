<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestoreVisitorLogsFromAwstatsTest extends TestCase
{
    use RefreshDatabase;

    private function seedBurstLogs(int $burstCount, int $postCount): void
    {
        $rows = [];
        for ($i = 1; $i <= $burstCount; $i++) {
            $rows[] = [
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0',
                'page_visited' => 'home',
                'action' => 'view',
                'channel' => 'web',
                'is_bot' => false,
                'traffic_flag' => 'normal',
                'created_at' => sprintf('2026-12-09 02:09:%02d', $i % 60),
            ];
        }
        for ($j = 1; $j <= $postCount; $j++) {
            $rows[] = [
                'ip_address' => '127.0.0.2',
                'user_agent' => 'Mozilla/5.0',
                'page_visited' => 'brs',
                'action' => 'view',
                'channel' => 'web',
                'is_bot' => false,
                'traffic_flag' => 'normal',
                'created_at' => '2026-12-09 04:15:00',
            ];
        }
        DB::table('visitor_logs')->insert($rows);
    }

    public function test_dry_run_does_not_modify_rows(): void
    {
        $this->seedBurstLogs(100, 3);

        $this->artisan('analytics:restore-from-awstats', [
            'source' => 'awstats.zip',
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertSame(
            103,
            DB::table('visitor_logs')->whereDate('created_at', '2026-12-09')->count()
        );
    }

    public function test_restore_redistributes_burst_rows_and_preserves_post_migration_rows(): void
    {
        $this->seedBurstLogs(200, 3);

        $this->artisan('analytics:restore-from-awstats', [
            'source' => 'awstats.zip',
        ])->assertExitCode(0);

        // Hanya 3 baris pasca-migrasi yang tetap berada di 2026-12-09
        $this->assertSame(
            3,
            DB::table('visitor_logs')->whereDate('created_at', '2026-12-09')->count()
        );

        // 200 baris burst terdistribusi ke tanggal sebelum 2026-12-09 (mulai 2025-09)
        $restored = DB::table('visitor_logs')
            ->where('created_at', '<', '2026-12-09 00:00:00')
            ->orderBy('id')
            ->get();

        $this->assertCount(200, $restored);
        $this->assertTrue(str_starts_with($restored->first()->created_at, '2025-09-'));
        $this->assertLessThan('2026-12-09 00:00:00', $restored->last()->created_at);
    }
}
