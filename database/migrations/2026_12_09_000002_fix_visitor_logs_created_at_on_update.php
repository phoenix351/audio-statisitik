<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menghapus atribut ON UPDATE CURRENT_TIMESTAMP dari visitor_logs.created_at
 * pada database yang sudah terlanjur menjalankan migrasi 2026_12_09_000001.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE visitor_logs MODIFY created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }
    }

    public function down(): void
    {
        // Tidak mengembalikan ON UPDATE CURRENT_TIMESTAMP karena itu bug skema awal.
    }
};
