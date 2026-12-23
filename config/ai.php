<?php

return [
    'enabled' => (bool) env('AI_FEATURE_ENABLED', false),

    'data_sharing_approved' => (bool) env('AI_DATA_SHARING_APPROVED', false),

    'provider' => 'gemini',

    'prompt_version' => 'v1.0',

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
    ],

    'quota' => [
        'default_daily_credits' => max(1, (int) env('AI_MAX_REQUESTS_PER_USER_PER_DAY', 5)),
        'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),
    ],

    'limits' => [
        'max_input_chars' => max(500, (int) env('AI_MAX_INPUT_CHARS', 8000)),
        'max_output_tokens' => max(200, (int) env('AI_MAX_OUTPUT_TOKENS', 2048)),
        'timeout_seconds' => max(5, (int) env('AI_TIMEOUT_SECONDS', 30)),
        'max_gsc_queries' => 15,
        'cache_ttl_hours' => 24,
    ],
];
