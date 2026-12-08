<?php

namespace Tests\Feature;

use App\Models\ApplicationSetting;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use App\Services\Seo\Parser\HtmlDocumentParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SafeHttpCrawlerTest extends TestCase
{
    use RefreshDatabase;

    private function configureAllowlist(array $hosts = ['blog.example.test']): void
    {
        ApplicationSetting::query()->updateOrCreate(
            ['key' => 'allowed_hosts'],
            ['value' => json_encode($hosts, JSON_THROW_ON_ERROR), 'type' => 'json']
        );
    }

    /**
     * @param  array<string, list<string>>  $dnsMap
     */
    private function bindFakeDns(array $dnsMap): void
    {
        $this->app->bind(DnsResolverInterface::class, static fn () => new class($dnsMap) implements DnsResolverInterface
        {
            /** @param array<string, list<string>> $map */
            public function __construct(private readonly array $map) {}

            public function resolveAll(string $host): array
            {
                return $this->map[strtolower($host)] ?? [];
            }
        });
    }

    public function test_blocks_localhost_private_ip_and_non_allowlisted_host_before_fetching(): void
    {
        $this->configureAllowlist(['blog.example.test', 'rebind.example.test']);
        $this->bindFakeDns([
            'blog.example.test' => ['93.184.216.34'],
            'rebind.example.test' => ['93.184.216.34', '169.254.169.254'],
        ]);

        Http::fake();
        $fetcher = app(SafeHttpFetcher::class);

        // TC-006: localhost / private IP literal blocked before any HTTP call.
        $localhostResult = $fetcher->fetchHtml('http://127.0.0.1/admin');
        $this->assertFalse($localhostResult->successful);
        $this->assertSame('HOST_NOT_ALLOWED', $localhostResult->errorCode);

        // Mixed public + metadata IP in DNS blocked (SSRF / DNS rebinding defense).
        $rebindResult = $fetcher->fetchHtml('https://rebind.example.test/page');
        $this->assertFalse($rebindResult->successful);
        $this->assertSame('SSRF_BLOCKED_IP', $rebindResult->errorCode);

        Http::assertNothingSent();
    }

    public function test_blocks_redirects_to_private_ip_or_outside_allowlist(): void
    {
        $this->configureAllowlist(['blog.example.test']);
        $this->bindFakeDns(['blog.example.test' => ['93.184.216.34']]);

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response('', 404),
            'https://blog.example.test/redirect-metadata' => Http::response('', 302, [
                'Location' => 'http://169.254.169.254/latest/meta-data/',
            ]),
            'https://blog.example.test/redirect-external' => Http::response('', 301, [
                'Location' => 'https://attacker.invalid/phish',
            ]),
        ]);

        $fetcher = app(SafeHttpFetcher::class);

        // TC-007: Redirect to private/metadata IP is blocked.
        $metaRedirect = $fetcher->fetchHtml('https://blog.example.test/redirect-metadata');
        $this->assertFalse($metaRedirect->successful);
        $this->assertSame('HOST_NOT_ALLOWED', $metaRedirect->errorCode);

        // Redirect outside allowlist is blocked.
        $externalRedirect = $fetcher->fetchHtml('https://blog.example.test/redirect-external');
        $this->assertFalse($externalRedirect->successful);
        $this->assertSame('HOST_NOT_ALLOWED', $externalRedirect->errorCode);
    }

    public function test_respects_robots_txt_disallow_and_marks_result_blocked(): void
    {
        $this->configureAllowlist(['blog.example.test']);
        $this->bindFakeDns(['blog.example.test' => ['93.184.216.34']]);

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response("User-agent: *\nDisallow: /private/\n", 200),
        ]);

        $result = app(SafeHttpFetcher::class)->fetchHtml('https://blog.example.test/private/draft-post');

        $this->assertFalse($result->successful);
        $this->assertTrue($result->blocked);
        $this->assertSame('ROBOTS_BLOCKED', $result->errorCode);
    }

    public function test_rejects_oversized_response_unsupported_content_type_and_handles_timeout(): void
    {
        $this->configureAllowlist(['blog.example.test']);
        ApplicationSetting::query()->updateOrCreate(
            ['key' => 'crawl_max_bytes'],
            ['value' => '1024', 'type' => 'integer']
        );
        $this->bindFakeDns(['blog.example.test' => ['93.184.216.34']]);

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response('', 404),
            'https://blog.example.test/huge' => Http::response(str_repeat('a', 2048), 200, ['Content-Type' => 'text/html']),
            'https://blog.example.test/file.pdf' => Http::response('%PDF-1.7', 200, ['Content-Type' => 'application/pdf']),
            'https://blog.example.test/slow' => fn () => throw new ConnectionException('Operation timed out'),
        ]);

        $fetcher = app(SafeHttpFetcher::class);

        // TC-013: Oversized HTML rejected.
        $hugeResult = $fetcher->fetchHtml('https://blog.example.test/huge');
        $this->assertFalse($hugeResult->successful);
        $this->assertSame('RESPONSE_TOO_LARGE', $hugeResult->errorCode);

        // Binary PDF rejected.
        $pdfResult = $fetcher->fetchHtml('https://blog.example.test/file.pdf');
        $this->assertFalse($pdfResult->successful);
        $this->assertSame('UNSUPPORTED_CONTENT_TYPE', $pdfResult->errorCode);

        // TC-014: Timeout returns safe error code without crashing worker.
        $timeoutResult = $fetcher->fetchHtml('https://blog.example.test/slow');
        $this->assertFalse($timeoutResult->successful);
        $this->assertSame('CRAWL_TIMEOUT', $timeoutResult->errorCode);
    }

    public function test_fetches_valid_html_across_allowlisted_redirect_and_parses_document(): void
    {
        $this->configureAllowlist(['blog.example.test']);
        $this->bindFakeDns(['blog.example.test' => ['93.184.216.34']]);

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response("User-agent: *\nAllow: /\n", 200),
            'https://blog.example.test/old-slug' => Http::response('', 301, ['Location' => '/new-slug']),
            'https://blog.example.test/new-slug' => Http::response(
                '<html><head><title>Judul Final Artikel</title></head><body><article><h1>Heading Utama</h1><p>Isi konten artikel WordPress.</p></article></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8', 'X-Robots-Tag' => 'index, follow']
            ),
        ]);

        $crawl = app(SafeHttpFetcher::class)->fetchHtml('https://blog.example.test/old-slug');

        $this->assertTrue($crawl->successful);
        $this->assertSame(200, $crawl->httpStatus);
        $this->assertSame('https://blog.example.test/new-slug', $crawl->finalUrl);
        $this->assertSame(['https://blog.example.test/old-slug'], $crawl->redirectChain);
        $this->assertSame('93.184.216.34', $crawl->pinnedIp);

        $parsed = app(HtmlDocumentParser::class)->parseFromCrawlResult($crawl);
        $this->assertSame('Judul Final Artikel', $parsed->primaryTitle());
        $this->assertSame(['Heading Utama'], $parsed->h1);
        $this->assertFalse($parsed->hasNoindexDirective());
    }

    public function test_wordpress_trailing_slash_and_http_to_https_redirect_chain_succeed_without_looping(): void
    {
        $this->configureAllowlist(['blog.example.test']);
        $this->bindFakeDns(['blog.example.test' => ['93.184.216.34']]);

        Http::fake([
            'http://blog.example.test/robots.txt' => Http::response('', 404),
            'https://blog.example.test/robots.txt' => Http::response('', 404),
            'http://blog.example.test/cctv-pabrik' => Http::response('', 301, [
                'Location' => 'https://blog.example.test/cctv-pabrik',
            ]),
            'https://blog.example.test/cctv-pabrik' => Http::response('', 301, [
                'Location' => 'https://blog.example.test/cctv-pabrik/',
            ]),
            'https://blog.example.test/cctv-pabrik/' => Http::response(
                '<html><head><title>CCTV Pabrik Industri</title></head><body><main><h1>CCTV Pabrik</h1><p>Konten artikel WordPress valid.</p></main></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8']
            ),
        ]);

        // 1. Direct WordPress trailing-slash redirect (slash-less -> trailing-slash -> 200 OK)
        $trailingSlashCrawl = app(SafeHttpFetcher::class)->fetchHtml('https://blog.example.test/cctv-pabrik');
        $this->assertTrue($trailingSlashCrawl->successful);
        $this->assertSame(200, $trailingSlashCrawl->httpStatus);
        $this->assertSame('https://blog.example.test/cctv-pabrik/', $trailingSlashCrawl->finalUrl);
        $this->assertSame(['https://blog.example.test/cctv-pabrik'], $trailingSlashCrawl->redirectChain);

        // 2. Multi-hop HTTP -> HTTPS -> trailing slash chain succeeds cleanly
        $httpToHttpsCrawl = app(SafeHttpFetcher::class)->fetchHtml('http://blog.example.test/cctv-pabrik');
        $this->assertTrue($httpToHttpsCrawl->successful);
        $this->assertSame(200, $httpToHttpsCrawl->httpStatus);
        $this->assertSame('https://blog.example.test/cctv-pabrik/', $httpToHttpsCrawl->finalUrl);
        $this->assertSame([
            'http://blog.example.test/cctv-pabrik',
            'https://blog.example.test/cctv-pabrik',
        ], $httpToHttpsCrawl->redirectChain);
    }

    public function test_detects_redirect_loops_distinctly_from_max_redirects_exceeded_and_blocks_ssrf_redirects(): void
    {
        $this->configureAllowlist(['blog.example.test', 'private-hop.example.test']);
        $this->bindFakeDns([
            'blog.example.test' => ['93.184.216.34'],
            'private-hop.example.test' => ['10.0.0.15'],
        ]);

        ApplicationSetting::query()->updateOrCreate(
            ['key' => 'crawl_max_redirects'],
            ['value' => '2', 'type' => 'integer']
        );

        Http::fake([
            'https://blog.example.test/robots.txt' => Http::response('', 404),
            // Self-loop: A -> A
            'https://blog.example.test/self-loop/' => Http::response('', 302, [
                'Location' => 'https://blog.example.test/self-loop/',
            ]),
            // Two-step loop: A -> B -> A
            'https://blog.example.test/loop-a' => Http::response('', 307, [
                'Location' => 'https://blog.example.test/loop-b',
            ]),
            'https://blog.example.test/loop-b' => Http::response('', 308, [
                'Location' => 'https://blog.example.test/loop-a',
            ]),
            // Long non-looping chain exceeding max_redirects=2: hop0 -> hop1 -> hop2 -> hop3
            'https://blog.example.test/hop-0' => Http::response('', 301, ['Location' => '/hop-1']),
            'https://blog.example.test/hop-1' => Http::response('', 302, ['Location' => '/hop-2']),
            'https://blog.example.test/hop-2' => Http::response('', 301, ['Location' => '/hop-3']),
            'https://blog.example.test/hop-3' => Http::response('<html><body>Too far</body></html>', 200, ['Content-Type' => 'text/html']),
            // Redirect to allowlisted hostname whose DNS resolves to a private IP (SSRF)
            'https://blog.example.test/to-private-dns' => Http::response('', 302, [
                'Location' => 'https://private-hop.example.test/internal',
            ]),
        ]);

        $fetcher = app(SafeHttpFetcher::class);

        // 1. Self-loop detected immediately as REDIRECT_LOOP_DETECTED
        $selfLoop = $fetcher->fetchHtml('https://blog.example.test/self-loop/');
        $this->assertFalse($selfLoop->successful);
        $this->assertSame('REDIRECT_LOOP_DETECTED', $selfLoop->errorCode);
        $this->assertStringContainsString('https://blog.example.test/self-loop/', (string) $selfLoop->errorMessage);

        // 2. Multi-hop loop A -> B -> A detected as REDIRECT_LOOP_DETECTED with safe chain
        $twoStepLoop = $fetcher->fetchHtml('https://blog.example.test/loop-a');
        $this->assertFalse($twoStepLoop->successful);
        $this->assertSame('REDIRECT_LOOP_DETECTED', $twoStepLoop->errorCode);
        $this->assertStringContainsString('/loop-a -> https://blog.example.test/loop-b -> https://blog.example.test/loop-a', (string) $twoStepLoop->errorMessage);

        // 3. Long valid-target chain exceeding configured limit (2) returns MAX_REDIRECTS_EXCEEDED with safe chain
        $tooMany = $fetcher->fetchHtml('https://blog.example.test/hop-0');
        $this->assertFalse($tooMany->successful);
        $this->assertSame('MAX_REDIRECTS_EXCEEDED', $tooMany->errorCode);
        $this->assertStringContainsString('(2)', (string) $tooMany->errorMessage);
        $this->assertStringContainsString('/hop-0 -> https://blog.example.test/hop-1 -> https://blog.example.test/hop-2', (string) $tooMany->errorMessage);

        // 4. Redirect to hostname resolving to private IP is blocked by SSRF check
        $privateDnsRedirect = $fetcher->fetchHtml('https://blog.example.test/to-private-dns');
        $this->assertFalse($privateDnsRedirect->successful);
        $this->assertSame('SSRF_BLOCKED_IP', $privateDnsRedirect->errorCode);
    }
}
