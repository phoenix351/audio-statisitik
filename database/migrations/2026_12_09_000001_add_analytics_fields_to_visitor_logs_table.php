<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menambah kolom analitik pada visitor_logs.
 * HANYA menambah kolom/indeks dan memberi label pada data lama;
 * tidak ada satu baris pun yang dihapus (riwayat tahun lalu tetap utuh).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitor_logs', function (Blueprint $table) {
            $table->string('visitor_hash', 64)->nullable()->after('user_agent');
            $table->string('route_name', 100)->nullable()->after('page_visited');
            $table->string('page_label', 150)->nullable()->after('route_name');
            $table->string('channel', 20)->default('web')->after('action');
            $table->string('device_type', 20)->nullable()->after('channel');
            $table->string('referrer_domain', 150)->nullable()->after('device_type');
            $table->boolean('is_bot')->default(false)->after('referrer_domain');
            $table->string('traffic_flag', 30)->default('normal')->after('is_bot');
            $table->string('flag_reason', 150)->nullable()->after('traffic_flag');

            $table->index(['channel', 'traffic_flag', 'created_at'], 'vl_channel_flag_created_idx');
            $table->index(['is_bot', 'created_at'], 'vl_bot_created_idx');
            $table->index(['action', 'created_at'], 'vl_action_created_idx');
            $table->index(['document_id', 'action', 'created_at'], 'vl_doc_action_created_idx');
            $table->index(['visitor_hash', 'created_at'], 'vl_hash_created_idx');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE visitor_logs MODIFY created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('visitor_logs', function (Blueprint $table) {
            $table->dropIndex('vl_channel_flag_created_idx');
            $table->dropIndex('vl_bot_created_idx');
            $table->dropIndex('vl_action_created_idx');
            $table->dropIndex('vl_doc_action_created_idx');
            $table->dropIndex('vl_hash_created_idx');

            $table->dropColumn([
                'visitor_hash', 'route_name', 'page_label', 'channel', 'device_type',
                'referrer_domain', 'is_bot', 'traffic_flag', 'flag_reason',
            ]);
        });
    }

    /** Memberi label pada data lama tanpa menghapus apa pun. */
    private function backfill(): void
    {
        // Aktivitas admin -> kanal 'admin' (tetap tersimpan, hanya terpisah dari statistik publik)
        DB::table('visitor_logs')->where('page_visited', 'like', 'admin%')->update(['channel' => 'admin']);

        // Label halaman yang ramah dibaca
        $labels = [
            'home' => 'Beranda',
            'publications' => 'Daftar Publikasi',
            'brs' => 'Daftar BRS',
            'voice-search' => 'Pencarian Suara',
            'search' => 'Pencarian',
            'documents' => 'Daftar Dokumen',
            '/' => 'Beranda',
        ];
        foreach ($labels as $path => $label) {
            DB::table('visitor_logs')->whereNull('page_label')->where('page_visited', $path)->update(['page_label' => $label]);
        }
        DB::table('visitor_logs')->whereNull('page_label')->where('page_visited', 'like', 'document/%')->update(['page_label' => 'Detail Dokumen']);

        // Tandai crawler & klien otomatis dari User-Agent lama
        DB::table('visitor_logs')->where('channel', '!=', 'admin')->where(function ($q) {
            foreach (['bot', 'crawler', 'spider', 'slurp'] as $kw) {
                $q->orWhere('user_agent', 'like', "%{$kw}%");
            }
        })->update(['is_bot' => true, 'traffic_flag' => 'crawler', 'flag_reason' => 'Crawler / mesin pencari (data lama)']);

        DB::table('visitor_logs')->where('channel', '!=', 'admin')->where(function ($q) {
            foreach (['curl', 'wget', 'python', 'scrapy', 'sqlmap', 'nikto', 'nmap', 'masscan', 'libwww'] as $kw) {
                $q->orWhere('user_agent', 'like', "%{$kw}%");
            }
        })->update(['is_bot' => true, 'traffic_flag' => 'suspicious', 'flag_reason' => 'Alat akses otomatis (data lama)']);
    }
};
