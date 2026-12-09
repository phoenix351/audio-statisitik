<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Indicator;
use App\Models\User;
use App\Models\VisitorLog;
use App\Services\AnalyticsExporter;
use App\Services\VisitorAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VisitorAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36';

    private function browser(string $ip = '127.0.0.1'): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => self::BROWSER]);
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin', 'email' => 'a@example.com', 'password' => Hash::make('x'),
            'role' => 'admin', 'is_active' => true,
        ]);
    }

    private function document(array $extra = []): Document
    {
        $indicator = Indicator::firstOrCreate(['slug' => 'inflasi'], [
            'name' => 'Inflasi', 'description' => 'd', 'icon' => 'x', 'is_active' => true,
        ]);

        return Document::create(array_merge([
            'title' => 'Laporan Inflasi', 'slug' => 'laporan-inflasi-' . uniqid(), 'type' => 'publication',
            'year' => 2026, 'indicator_id' => $indicator->id, 'file_name' => 'a.pdf', 'file_mime_type' => 'application/pdf',
            'status' => 'completed', 'is_active' => true, 'created_by' => $this->admin_id ??= $this->admin()->id,
        ], $extra));
    }

    private function log(array $attrs): void
    {
        $attrs = array_merge([
            'ip_address' => '1.1.1.1', 'user_agent' => self::BROWSER, 'page_visited' => 'home',
            'page_label' => 'Beranda', 'action' => 'view', 'channel' => 'web',
        ], $attrs);

        (new VisitorLog())->forceFill($attrs)->save();
    }

    public function test_public_page_is_tracked_with_label_and_hash(): void
    {
        $this->browser()->get('/')->assertOk();

        $log = VisitorLog::first();
        $this->assertSame('Beranda', $log->page_label);
        $this->assertFalse($log->is_bot);
        $this->assertSame('normal', $log->traffic_flag);
        $this->assertNotEmpty($log->visitor_hash);
        $this->assertSame('web', $log->channel);
    }

    public function test_bots_are_recorded_but_flagged_not_discarded(): void
    {
        $this->withServerVariables(['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->get('/')->assertOk();
        $this->withServerVariables(['HTTP_USER_AGENT' => 'python-requests/2.31'])->get('/')->assertOk();

        $this->assertSame(2, VisitorLog::count());
        $this->assertSame('crawler', VisitorLog::where('user_agent', 'like', '%Googlebot%')->first()->traffic_flag);
        $suspicious = VisitorLog::where('user_agent', 'like', '%python%')->first();
        $this->assertSame('suspicious', $suspicious->traffic_flag);
        $this->assertTrue($suspicious->is_bot);
        $this->assertNotEmpty($suspicious->flag_reason);
    }

    public function test_rapid_requests_from_one_ip_are_flagged_suspicious(): void
    {
        for ($i = 0; $i < 43; $i++) {
            $this->browser('8.8.8.8')->get('/')->assertOk();
        }

        $this->assertTrue(VisitorLog::where('traffic_flag', 'suspicious')->where('flag_reason', 'like', 'Akses beruntun%')->exists());
    }

    public function test_probing_unknown_path_is_logged_as_suspicious(): void
    {
        $this->browser()->get('/wp-login.php')->assertNotFound();

        $log = VisitorLog::first();
        $this->assertNotNull($log);
        $this->assertSame('suspicious', $log->traffic_flag);
    }

    public function test_admin_pages_and_assets_are_not_tracked(): void
    {
        $this->actingAs($this->admin())->browser()->get('/admin/dashboard')->assertOk();

        $this->assertSame(0, VisitorLog::count());
    }

    public function test_document_detail_view_counts_once_per_visitor_window(): void
    {
        $doc = $this->document();

        $this->browser()->get('/documents/uuid/' . $doc->uuid)->assertOk();
        $this->browser()->get('/documents/uuid/' . $doc->uuid)->assertOk();

        $this->assertSame(1, $doc->fresh()->view_count);
        $this->assertSame(1, VisitorLog::where('document_id', $doc->id)->where('action', 'view')->count());
    }

    public function test_audio_download_goes_through_laravel_and_is_logged(): void
    {
        $doc = $this->document(['mp3_path' => 'x/audio.mp3']);
        $disk = \Illuminate\Support\Facades\Storage::disk('documents');
        $disk->put("{$doc->id}/audio.mp3", 'FAKEMP3');

        try {
            $this->browser()->get("/documents/{$doc->id}/audio/mp3/download")->assertOk();
        } finally {
            $disk->deleteDirectory((string) $doc->id);
        }

        $this->assertSame(1, $doc->fresh()->download_count);
        $this->assertSame(1, VisitorLog::where('action', 'download')->where('document_id', $doc->id)->count());
    }

    public function test_search_is_logged_with_keyword(): void
    {
        $this->browser()->get('/search?query=inflasi+2026')->assertOk();

        $log = VisitorLog::where('action', 'search')->first();
        $this->assertNotNull($log);
        $this->assertNotEmpty($log->search_data['query'] ?? null);
    }

    public function test_mobile_play_and_download_logged_in_mobile_channel(): void
    {
        $doc = $this->document();

        $this->postJson("/api/documents/{$doc->uuid}/play")->assertOk();
        $this->postJson("/api/documents/{$doc->uuid}/download")->assertOk();

        $this->assertSame(1, $doc->fresh()->play_count);
        $this->assertSame(2, VisitorLog::where('channel', 'mobile_api')->count());
    }

    public function test_service_filters_channel_traffic_and_keeps_old_years(): void
    {
        $this->log(['visitor_hash' => 'a', 'created_at' => now()]);
        $this->log(['visitor_hash' => 'a', 'created_at' => now()]);
        $this->log(['visitor_hash' => 'b', 'channel' => 'mobile_api', 'created_at' => now()]);
        $this->log(['visitor_hash' => 'c', 'is_bot' => true, 'traffic_flag' => 'suspicious', 'flag_reason' => 'x', 'created_at' => now()]);
        $this->log(['visitor_hash' => 'd', 'channel' => 'admin', 'page_visited' => 'admin/dashboard', 'created_at' => now()]);
        $this->log(['ip_address' => '2.2.2.2', 'created_at' => now()->subYear()->startOfYear()->addDays(10)]);

        $svc = new VisitorAnalyticsService();
        $mk = fn (array $q) => $svc->filtersFromRequest(new Request($q));

        $all = $svc->summary($mk(['period' => '30d']))['current'];
        $this->assertSame(3, $all['hits']);           // bot & admin tidak masuk (default: pengunjung normal)
        $this->assertSame(2, $all['unique']);         // a (2 hit) + b

        $web = $svc->summary($mk(['period' => '30d', 'channel' => 'web']))['current'];
        $this->assertSame(2, $web['hits']);

        $mobile = $svc->summary($mk(['period' => '30d', 'channel' => 'mobile_api']))['current'];
        $this->assertSame(1, $mobile['hits']);

        $withBots = $svc->summary($mk(['period' => '30d', 'traffic' => 'all']))['current'];
        $this->assertSame(4, $withBots['hits']);

        $onlyBots = $svc->summary($mk(['period' => '30d', 'traffic' => 'bots']));
        $this->assertSame(1, $onlyBots['current']['hits']);
        $this->assertSame(1, $onlyBots['bots']['suspicious']);

        $lastYear = $svc->summary($mk(['period' => 'last_year']))['current'];
        $this->assertSame(1, $lastYear['hits']);       // riwayat tahun lalu tetap bisa diakses

        $everything = $svc->summary($mk(['period' => 'all']))['current'];
        $this->assertSame(4, $everything['hits']);
    }

    public function test_top_documents_and_report_build(): void
    {
        $doc = $this->document(['download_count' => 7]);
        $this->log(['document_id' => $doc->id, 'action' => 'download', 'created_at' => now()]);
        $this->log(['document_id' => $doc->id, 'action' => 'download', 'created_at' => now()]);
        $this->log(['document_id' => $doc->id, 'action' => 'play', 'created_at' => now()]);
        $this->log(['action' => 'search', 'search_data' => ['query' => 'Inflasi'], 'created_at' => now()]);
        $this->log(['action' => 'search', 'search_data' => ['query' => 'inflasi '], 'created_at' => now()]);

        $svc = new VisitorAnalyticsService();
        $report = $svc->report($svc->filtersFromRequest(new Request(['period' => '30d'])));

        $top = $report['documents']->first();
        $this->assertSame(2, (int) $top->downloads);
        $this->assertSame(1, (int) $top->plays);
        $this->assertSame(7, (int) $top->total_downloads);
        $this->assertSame('inflasi', $report['keywords']->first()->term);
        $this->assertSame(2, $report['keywords']->first()->count);
        $this->assertCount(24, $report['hours']);
    }

    public function test_admin_page_and_exports_work_and_are_protected(): void
    {
        $this->get('/admin/statistik-pengunjung')->assertRedirect();

        $this->log(['created_at' => now()]);

        $this->actingAs($this->admin())->browser();
        $this->get('/admin/statistik-pengunjung?period=all&channel=all&traffic=all')
            ->assertOk()->assertSee('Statistik Pengunjung')->assertSee('Pantauan Bot');

        $xlsx = $this->get('/admin/statistik-pengunjung/export?format=xlsx&period=all');
        $xlsx->assertOk();
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('Content-Type'));

        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, $xlsx->getContent());
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $sheet4Xml = $zip->getFromName('xl/worksheets/sheet4.xml');
        $zip->close();
        @unlink($tmp);
        $this->assertStringContainsString('Bot &amp; Mencurigakan', $workbookXml);
        $this->assertStringContainsString('Konten Terpopuler', $workbookXml);
        $this->assertNotFalse($sheet4Xml);

        $csv = $this->get('/admin/statistik-pengunjung/export?format=csv&period=all');
        $csv->assertOk();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv->getContent());
    }

    public function test_export_neutralizes_formula_injection(): void
    {
        $this->assertSame("'=SUM(A1)", AnalyticsExporter::safe('=SUM(A1)'));
        $this->assertSame("'@cmd", AnalyticsExporter::safe('@cmd'));
        $this->assertSame('aman', AnalyticsExporter::safe('aman'));
    }
}
