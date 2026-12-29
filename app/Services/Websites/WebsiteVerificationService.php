<?php

namespace App\Services\Websites;

use App\Enums\WebsiteVerificationMethod;
use App\Enums\WebsiteVerificationStatus;
use App\Models\GscConnection;
use App\Models\Website;
use App\Services\Seo\Crawler\CrawlerSecurityException;
use App\Services\Seo\Crawler\DestinationValidator;
use App\Services\Seo\Crawler\SafeHttpFetcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WebsiteVerificationService
{
    public function __construct(
        private readonly DestinationValidator $destinationValidator,
        private readonly SafeHttpFetcher $httpFetcher,
    ) {}

    public function ensureToken(Website $website): string
    {
        if (filled($website->verification_token)) {
            return (string) $website->verification_token;
        }

        $token = 'seo-tracker-verify-'.Str::lower(Str::random(24));
        $website->update(['verification_token' => $token]);

        return $token;
    }

    /**
     * Verify ownership using official non-password methods:
     * 1. GSC Property match
     * 2. Meta tag (<meta name="seo-tracker-verification" content="...">)
     * 3. HTML file (/.well-known/seo-tracker-verify.txt or /{token}.html)
     * 4. DNS TXT record
     *
     * @return array{verified: bool, status: WebsiteVerificationStatus, message: string}
     */
    public function verify(Website $website, WebsiteVerificationMethod $method): array
    {
        $token = $this->ensureToken($website);

        $result = match ($method) {
            WebsiteVerificationMethod::Gsc => $this->verifyViaGsc($website),
            WebsiteVerificationMethod::MetaTag => $this->verifyViaMetaTag($website, $token),
            WebsiteVerificationMethod::HtmlFile => $this->verifyViaHtmlFile($website, $token),
            WebsiteVerificationMethod::DnsTxt => $this->verifyViaDnsTxt($website, $token),
        };

        $website->update([
            'verification_method' => $method,
            'verification_status' => $result['status'],
            'verified_at' => $result['verified'] ? now() : null,
            'last_sync_error' => $result['verified'] ? null : $result['message'],
        ]);

        return $result;
    }

    /**
     * @return array{verified: bool, status: WebsiteVerificationStatus, message: string}
     */
    private function verifyViaGsc(Website $website): array
    {
        $property = trim((string) ($website->gsc_property_url ?? ''));
        $connection = GscConnection::query()
            ->whereNull('disconnected_at')
            ->where(function ($q) use ($website, $property): void {
                $q->where('website_id', $website->id);
                if ($property !== '') {
                    $q->orWhere('property_url', $property);
                }
                $q->orWhere('property_url', 'like', '%'.$website->domain.'%');
            })
            ->latest('connected_at')
            ->first();

        if ($connection === null || blank($connection->property_url)) {
            return [
                'verified' => false,
                'status' => WebsiteVerificationStatus::Pending,
                'message' => 'Belum ditemukan properti Google Search Console aktif yang cocok dengan domain '.$website->domain.'. Hubungkan GSC terlebih dahulu.',
            ];
        }

        if ($website->gsc_property_url === null) {
            $website->gsc_property_url = $connection->property_url;
        }

        return [
            'verified' => true,
            'status' => WebsiteVerificationStatus::Verified,
            'message' => 'Kepemilikan website terverifikasi melalui properti Google Search Console: '.$connection->property_url,
        ];
    }

    /**
     * @return array{verified: bool, status: WebsiteVerificationStatus, message: string}
     */
    private function verifyViaMetaTag(Website $website, string $token): array
    {
        $response = $this->httpFetcher->fetchHtml($website->base_url, respectRobots: false);

        if (! $response->successful || $response->body === null) {
            return [
                'verified' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Halaman beranda website tidak dapat diakses untuk membaca meta tag verifikasi: '.($response->errorMessage ?: 'HTTP error'),
            ];
        }

        $pattern = '/<meta[^>]+name=["\']seo-tracker-verification["\'][^>]+content=["\']'.preg_quote($token, '/').'["\']/i';
        $altPattern = '/<meta[^>]+content=["\']'.preg_quote($token, '/').'["\'][^>]+name=["\']seo-tracker-verification["\']/i';

        if (preg_match($pattern, $response->body) === 1 || preg_match($altPattern, $response->body) === 1) {
            return [
                'verified' => true,
                'status' => WebsiteVerificationStatus::Verified,
                'message' => 'Meta tag verifikasi ditemukan pada halaman utama '.$website->domain.'.',
            ];
        }

        return [
            'verified' => false,
            'status' => WebsiteVerificationStatus::Failed,
            'message' => 'Meta tag <meta name="seo-tracker-verification" content="'.$token.'"> belum ditemukan pada halaman utama.',
        ];
    }

    /**
     * @return array{verified: bool, status: WebsiteVerificationStatus, message: string}
     */
    private function verifyViaHtmlFile(Website $website, string $token): array
    {
        $verifyUrl = rtrim($website->base_url, '/').'/.well-known/seo-tracker-verification.txt';

        try {
            $destination = $this->destinationValidator->validate($verifyUrl);
            $response = Http::withHeaders([
                'User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0'),
                'Accept' => 'text/plain,text/html;q=0.8,*/*;q=0.1',
            ])
                ->timeout(8)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions($this->httpFetcher->buildTransportOptions($destination))
                ->get($destination->fetchUrl());
        } catch (CrawlerSecurityException $e) {
            return [
                'verified' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'URL verifikasi file ditolak oleh validasi keamanan: '.$e->getMessage(),
            ];
        } catch (ConnectionException) {
            return [
                'verified' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Koneksi ke '.$verifyUrl.' gagal atau timeout.',
            ];
        }

        if ($response->successful() && str_contains((string) $response->body(), $token)) {
            return [
                'verified' => true,
                'status' => WebsiteVerificationStatus::Verified,
                'message' => 'File verifikasi /.well-known/seo-tracker-verification.txt cocok.',
            ];
        }

        return [
            'verified' => false,
            'status' => WebsiteVerificationStatus::Failed,
            'message' => 'Token verifikasi belum ditemukan di '.$verifyUrl.'.',
        ];
    }

    /**
     * @return array{verified: bool, status: WebsiteVerificationStatus, message: string}
     */
    private function verifyViaDnsTxt(Website $website, string $token): array
    {
        $records = @dns_get_record($website->domain, DNS_TXT);
        if (is_array($records)) {
            foreach ($records as $record) {
                $txt = (string) ($record['txt'] ?? '');
                if (str_contains($txt, $token)) {
                    return [
                        'verified' => true,
                        'status' => WebsiteVerificationStatus::Verified,
                        'message' => 'DNS TXT record verifikasi ditemukan pada domain '.$website->domain.'.',
                    ];
                }
            }
        }

        return [
            'verified' => false,
            'status' => WebsiteVerificationStatus::Pending,
            'message' => 'DNS TXT record "'.$token.'" belum terdeteksi pada '.$website->domain.' (propagasi DNS dapat memerlukan waktu).',
        ];
    }
}
