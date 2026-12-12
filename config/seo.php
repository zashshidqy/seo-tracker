<?php

return [
    'company_name' => env('SEO_COMPANY_NAME', ''),

    'demo_mode' => (bool) env('SEO_DEMO_MODE', false),

    'local_demo_password' => env('SEO_LOCAL_DEMO_PASSWORD'),

    'allowed_hosts' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('SEO_ALLOWED_HOSTS', ''))
    ))),

    'sitemap_url' => env('SEO_SITEMAP_URL', ''),

    'crawler' => [
        'timeout' => (int) env('SEO_CRAWL_TIMEOUT', 15),
        'connect_timeout' => (int) env('SEO_CRAWL_CONNECT_TIMEOUT', 5),
        'max_bytes' => (int) env('SEO_CRAWL_MAX_BYTES', 5_242_880),
        'max_redirects' => (int) env('SEO_CRAWL_MAX_REDIRECTS', 5),
        'concurrency' => (int) env('SEO_CRAWL_CONCURRENCY', 1),
        'delay_ms' => (int) env('SEO_CRAWL_DELAY_MS', 1000),
        'user_agent' => env('SEO_CRAWLER_USER_AGENT', 'SEOTrackerBot/1.0'),
        'respect_robots' => true,
        'allowed_ports' => [80, 443],
    ],

    'scoring' => [
        'version' => '1.0',
        'provisional_coverage_threshold' => 80.0,
    ],

    'gsc' => [
        'default_report_type' => 'web',
        'max_rows_per_request' => 25000,
    ],

    'wordpress' => [
        'rest_username' => env('WP_REST_USERNAME', ''),
        'rest_app_password' => env('WP_REST_APP_PASSWORD', ''),
        'yoast_focus_field' => env('WP_YOAST_FOCUS_FIELD', 'yoast_focuskw'),
    ],

    'serp' => [
        'provider' => strtolower(trim((string) env('SERP_PROVIDER', 'dataforseo'))),
        'default_country_code' => 'ID',
        'default_location_label' => 'Indonesia (Nationwide)',
        'default_language_code' => 'id',
        'default_search_depth' => 30,
        'timeout_seconds' => max(5, (int) env('SERP_TIMEOUT_SECONDS', 30)),
        'rate_limit_delay_ms' => max(0, (int) env('SERP_RATE_LIMIT_DELAY_MS', 500)),
        'max_requests_per_minute' => max(1, (int) env('SERP_MAX_REQUESTS_PER_MINUTE', 20)),
        'providers' => [
            'dataforseo' => [
                'base_url' => rtrim((string) env('DATAFORSEO_BASE_URL', 'https://api.dataforseo.com'), '/'),
                'login' => (string) env('DATAFORSEO_LOGIN', ''),
                'password' => (string) env('DATAFORSEO_PASSWORD', ''),
                'indonesia_location_code' => 2360,
                'cost_per_request_usd_depth_30' => 0.0060,
            ],
            'serpapi' => [
                'base_url' => rtrim((string) env('SERPAPI_BASE_URL', 'https://serpapi.com'), '/'),
                'api_key' => (string) env('SERPAPI_API_KEY', ''),
                'google_domain' => 'google.co.id',
                'location' => 'Indonesia',
                'cost_per_request_usd_depth_30' => 0.0250,
            ],
        ],
    ],
];
