<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AudioSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('audio_settings')->insertOrIgnore([
            'voice_model' => 'default',
            'speech_rate' => 1.0,
            'audio_quality' => 128,
            'tts_config' => json_encode([]),
            'auto_play' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
