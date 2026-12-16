<?php

return [
    'gemini' => [
        'model'             => env('GEMINI_CHAT_MODEL', 'gemini-2.5-flash'),
        'base_url'          => 'https://generativelanguage.googleapis.com/v1beta/models',
        'timeout'           => (int) env('ASSISTANT_GEMINI_TIMEOUT', 45),
        'temperature'       => 0.2,
        'max_output_tokens' => 2048,
        'max_history_turns' => 6,
        'max_tool_rounds'   => 3,
    ],

    'rate_limits' => [
        'per_minute'            => (int) env('ASSISTANT_LIMIT_PER_MIN', 8),
        'per_hour'              => (int) env('ASSISTANT_LIMIT_PER_HOUR', 40),
        'per_day'               => (int) env('ASSISTANT_LIMIT_PER_DAY', 100),
        'max_turns_per_session' => (int) env('ASSISTANT_MAX_SESSION_TURNS', 20),
        'global_daily_cap'      => (int) env('ASSISTANT_GLOBAL_DAILY_CAP', 2000),
    ],

    'abuse' => [
        'violation_window_seconds' => 600,
        'max_violations'           => 5,
        'ban_seconds'              => 3600,
        'lock_seconds'             => 15,
    ],

    'input' => [
        'max_chars'    => 400,
        'max_audio_kb' => 1024,
    ],

    'cache' => [
        'answer_ttl_seconds' => 3600,
        'audio_disk'         => 'local',
        'audio_dir'          => 'assistant_audio',
    ],
];
