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
        'version' => (string) env('SEO_CRAWLER_VERSION', '2.0'),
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

    // Non-destructive module feature flags (internship report core scope defaults to false for post-MVP extensions).
    'features' => [
        'keyword_monitor' => (bool) env('SEO_FEATURE_KEYWORD_MONITOR', false),
        'article_performance' => (bool) env('SEO_FEATURE_ARTICLE_PERFORMANCE', false),
        'ai_assistant' => (bool) env('SEO_FEATURE_AI_ASSISTANT', true),
        'ranking_monitor_beta' => (bool) env('SEO_FEATURE_RANKING_MONITOR_BETA', true),
    ],

    // Production transport security controls (keep HSTS disabled during initial SSL verification).
    'security' => [
        'hsts_enabled' => (bool) env('SECURITY_HSTS_ENABLED', true),
        'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31_536_000),
        'hsts_include_subdomains' => (bool) env('SECURITY_HSTS_INCLUDE_SUBDOMAINS', true),
    ],
];
