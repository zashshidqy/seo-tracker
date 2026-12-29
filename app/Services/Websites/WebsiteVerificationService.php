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

class WebsiteVerificationService
{
    public function __construct(
        private readonly DestinationValidator $destinationValidator,
        private readonly SafeHttpFetcher $httpFetcher,
        private readonly DnsTxtResolverInterface $dnsTxtResolver,
    ) {}

    /**
     * Extract an official Google verification token from a pasted HTML meta tag,
     * DNS TXT record ("google-site-verification=..."), or raw token string.
     * Never invents or generates a fake Google verification token.
     */
    public function extractGoogleVerificationToken(?string $rawInput): ?string
    {
        $input = trim((string) $rawInput);
        if ($input === '') {
            return null;
        }

        // 1. Full <meta name="google-site-verification" content="..."> tag (any attribute order)
        if (preg_match('/<meta\b[^>]*name\s*=\s*["\']google-site-verification["\'][^>]*content\s*=\s*["\']([^"\']+)["\']/i', $input, $m) === 1) {
            return $this->sanitizeToken($m[1]);
        }
        if (preg_match('/<meta\b[^>]*content\s*=\s*["\']([^"\']+)["\'][^>]*name\s*=\s*["\']google-site-verification["\']/i', $input, $m) === 1) {
            return $this->sanitizeToken($m[1]);
        }

        // 2. DNS TXT value format: google-site-verification=TOKEN
        if (preg_match('/^google-site-verification\s*=\s*([A-Za-z0-9._\-]{8,200})$/i', $input, $m) === 1) {
            return $this->sanitizeToken($m[1]);
        }

        // 3. Raw Google verification token
        return $this->sanitizeToken($input);
    }

    /**
     * Normalize and validate an official Google HTML verification filename (e.g. google1234567890abcdef.html).
     */
    public function normalizeGoogleVerificationFilename(?string $rawInput): ?string
    {
        $input = trim((string) $rawInput);
        if ($input === '') {
            return null;
        }

        $input = basename(str_replace('\\', '/', $input));
        if (preg_match('/^google[a-z0-9]{6,64}\.html$/i', $input) !== 1) {
            return null;
        }

        return strtolower($input);
    }

    /**
     * Build the official file contents for Google HTML file verification.
     */
    public function buildGoogleHtmlFileContent(string $filename): string
    {
        return "google-site-verification: {$filename}\n";
    }

    /**
     * Save user-provided official Google verification metadata without claiming verification succeeded.
     *
     * @return array{ok: bool, message: string}
     */
    public function saveVerificationInput(
        Website $website,
        WebsiteVerificationMethod $method,
        ?string $tokenInput = null,
        ?string $filenameInput = null,
    ): array {
        $updates = ['verification_method' => $method];

        if (in_array($method, [WebsiteVerificationMethod::MetaTag, WebsiteVerificationMethod::DnsTxt], true)) {
            $token = $this->extractGoogleVerificationToken($tokenInput);
            if ($token === null) {
                return [
                    'ok' => false,
                    'message' => 'Format kode verifikasi Google tidak valid. Tempelkan tag <meta name="google-site-verification" content="..."> atau nilai google-site-verification=... resmi dari Google Search Console.',
                ];
            }

            $updates['google_verification_token'] = $token;
            if ($website->verification_status !== WebsiteVerificationStatus::Verified) {
                $updates['verification_status'] = WebsiteVerificationStatus::Unverified;
            }
        }

        if ($method === WebsiteVerificationMethod::HtmlFile) {
            $filename = $this->normalizeGoogleVerificationFilename($filenameInput);
            if ($filename === null) {
                return [
                    'ok' => false,
                    'message' => 'Nama file verifikasi Google tidak valid. Gunakan nama file resmi seperti google1234567890abcdef.html dari Google Search Console.',
                ];
            }

            $updates['google_verification_filename'] = $filename;
            if ($website->verification_status !== WebsiteVerificationStatus::Verified) {
                $updates['verification_status'] = WebsiteVerificationStatus::Unverified;
            }
        }

        $website->update($updates);

        return [
            'ok' => true,
            'message' => 'Kode verifikasi resmi Google disimpan. Pasang pada website Anda lalu klik "Periksa Kode".',
        ];
    }

    /**
     * Verify ownership or detect official Google verification markers safely.
     * IMPORTANT: Detecting a Meta Tag, DNS TXT, HTML File, or GA/GTM snippet proves placement only
     * (`Kode Terdeteksi` / `Verifikasi Google Belum Selesai`), NEVER grants Search Analytics API access
     * and NEVER marks GSC Connected.
     *
     * @return array{verified: bool, detected: bool, status: WebsiteVerificationStatus, message: string}
     */
    public function verify(Website $website, WebsiteVerificationMethod $method): array
    {
        $result = match ($method) {
            WebsiteVerificationMethod::MetaTag => $this->checkGoogleMetaTag($website),
            WebsiteVerificationMethod::DnsTxt => $this->checkGoogleDnsTxt($website),
            WebsiteVerificationMethod::HtmlFile => $this->checkGoogleHtmlFile($website),
            WebsiteVerificationMethod::GaGtm => $this->checkGaOrGtm($website),
            WebsiteVerificationMethod::Gsc => $this->verifyViaActiveGsc($website),
        };

        $website->update([
            'verification_method' => $method,
            'verification_status' => $result['status'],
            'verified_at' => $result['verified'] ? now() : $website->verified_at,
            'verification_detected_at' => $result['detected'] ? now() : $website->verification_detected_at,
            'last_sync_error' => ($result['verified'] || $result['detected']) ? null : $result['message'],
        ]);

        return $result;
    }

    /**
     * @return array{verified: bool, detected: bool, status: WebsiteVerificationStatus, message: string}
     */
    private function checkGoogleMetaTag(Website $website): array
    {
        if ($website->isDomainProperty()) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Metode HTML Meta Tag tidak tersedia untuk Domain Property (sc-domain:). Gunakan metode DNS TXT Record.',
            ];
        }

        $token = trim((string) ($website->google_verification_token ?? ''));
        if ($token === '') {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Unverified,
                'message' => 'Kode meta tag resmi dari Google Search Console belum dimasukkan. Salin kode dari Google Search Console lalu simpan terlebih dahulu.',
            ];
        }

        $response = $this->httpFetcher->fetchHtml($website->base_url, respectRobots: false);

        if (! $response->successful || $response->body === null) {
            $statusCode = $response->statusCode;
            $reason = in_array($statusCode, [401, 403], true)
                ? 'Halaman utama memerlukan login atau menolak akses publik (HTTP '.$statusCode.').'
                : ($response->errorMessage ?: 'HTTP error');

            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Halaman beranda '.$website->domain.' tidak dapat diakses secara publik: '.$reason,
            ];
        }

        if (! $this->hostMatchesWebsite($response->finalUrl, $website->domain)) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Halaman beranda diarahkan ke domain berbeda sehingga verifikasi meta tag tidak cocok dengan '.$website->domain.'.',
            ];
        }

        $html = (string) $response->body;
        $headHtml = $this->extractHeadSection($html);

        if ($headHtml === null) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Tag <head> tidak ditemukan pada HTML halaman beranda '.$website->domain.'.',
            ];
        }

        $foundInHead = $this->extractMetaVerificationContents($headHtml);
        if (in_array($token, $foundInHead, true)) {
            return [
                'verified' => false,
                'detected' => true,
                'status' => WebsiteVerificationStatus::TagDetected,
                'message' => 'Kode meta tag Google terdeteksi di dalam <head> halaman beranda '.$website->domain.'. Selesaikan klik "Verifikasi" di Google Search Console, lalu hubungkan akses data GSC pada Langkah 3 (meta tag saja tidak memberikan akses Search Analytics API).',
            ];
        }

        $foundAnywhere = $this->extractMetaVerificationContents($html);
        if (in_array($token, $foundAnywhere, true)) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Meta tag ditemukan di luar bagian <head>. Pindahkan kode meta tag ke dalam bagian <head> sebelum tag </head> penutup.',
            ];
        }

        if ($foundInHead !== []) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Ditemukan meta tag google-site-verification pada <head>, tetapi nilai token tidak cocok dengan token yang Anda masukkan.',
            ];
        }

        return [
            'verified' => false,
            'detected' => false,
            'status' => WebsiteVerificationStatus::Unverified,
            'message' => 'Meta tag google-site-verification belum terdeteksi di bagian <head> halaman beranda '.$website->domain.'.',
        ];
    }

    /**
     * @return array{verified: bool, detected: bool, status: WebsiteVerificationStatus, message: string}
     */
    private function checkGoogleDnsTxt(Website $website): array
    {
        $token = trim((string) ($website->google_verification_token ?? ''));
        if ($token === '') {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Unverified,
                'message' => 'Nilai DNS TXT resmi dari Google Search Console belum dimasukkan. Salin nilai google-site-verification=... dari GSC terlebih dahulu.',
            ];
        }

        $expectedRecord = 'google-site-verification='.$token;
        $records = $this->dnsTxtResolver->resolveTxt($website->domain);

        foreach ($records as $txt) {
            if (trim($txt) === $expectedRecord || str_contains($txt, $expectedRecord)) {
                return [
                    'verified' => false,
                    'detected' => true,
                    'status' => WebsiteVerificationStatus::TagDetected,
                    'message' => 'DNS TXT record resmi Google terdeteksi pada '.$website->domain.'. Selesaikan verifikasi di Google Search Console lalu lanjutkan koneksi data GSC pada Langkah 3.',
                ];
            }
        }

        return [
            'verified' => false,
            'detected' => false,
            'status' => WebsiteVerificationStatus::Pending,
            'message' => 'DNS TXT record untuk '.$website->domain.' belum terdeteksi (propagasi DNS dapat memerlukan beberapa menit hingga beberapa jam).',
        ];
    }

    /**
     * @return array{verified: bool, detected: bool, status: WebsiteVerificationStatus, message: string}
     */
    private function checkGoogleHtmlFile(Website $website): array
    {
        if ($website->isDomainProperty()) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Metode HTML File hanya berlaku untuk URL-prefix property. Gunakan DNS TXT Record untuk Domain Property.',
            ];
        }

        $filename = $this->normalizeGoogleVerificationFilename($website->google_verification_filename);
        if ($filename === null) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Unverified,
                'message' => 'Nama file verifikasi resmi Google (contoh: google1234567890abcdef.html) belum dimasukkan.',
            ];
        }

        $verifyUrl = rtrim($website->base_url, '/').'/'.$filename;
        $expectedBody = 'google-site-verification: '.$filename;

        try {
            $destination = $this->destinationValidator->validate($verifyUrl);
            $response = Http::withHeaders([
                'User-Agent' => (string) config('seo.crawler.user_agent', 'SEOTrackerBot/1.0'),
                'Accept' => 'text/html,text/plain;q=0.9,*/*;q=0.1',
            ])
                ->timeout(8)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions($this->httpFetcher->buildTransportOptions($destination))
                ->get($destination->fetchUrl());
        } catch (CrawlerSecurityException $e) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'URL file verifikasi ditolak oleh validasi keamanan: '.$e->getMessage(),
            ];
        } catch (ConnectionException) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Koneksi ke '.$verifyUrl.' gagal atau timeout.',
            ];
        }

        if ($response->successful() && str_contains(trim((string) $response->body()), $expectedBody)) {
            return [
                'verified' => false,
                'detected' => true,
                'status' => WebsiteVerificationStatus::TagDetected,
                'message' => 'File verifikasi '.$filename.' dapat diakses publik dan isinya sesuai. Selesaikan verifikasi di Google Search Console lalu hubungkan data GSC pada Langkah 3.',
            ];
        }

        return [
            'verified' => false,
            'detected' => false,
            'status' => WebsiteVerificationStatus::Failed,
            'message' => 'File '.$filename.' belum ditemukan atau isinya belum cocok di '.$verifyUrl.' (HTTP '.$response->status().').',
        ];
    }

    /**
     * Detect Google Analytics (GA4) or Google Tag Manager (GTM) snippets on the public homepage.
     * IMPORTANT: Presence of a tracking snippet NEVER proves ownership on its own.
     *
     * @return array{verified: bool, detected: bool, status: WebsiteVerificationStatus, message: string}
     */
    private function checkGaOrGtm(Website $website): array
    {
        if ($website->isDomainProperty()) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Verifikasi via Google Analytics / Tag Manager hanya didukung Google untuk URL-prefix property. Gunakan DNS TXT untuk Domain Property.',
            ];
        }

        $response = $this->httpFetcher->fetchHtml($website->base_url, respectRobots: false);
        if (! $response->successful || $response->body === null) {
            return [
                'verified' => false,
                'detected' => false,
                'status' => WebsiteVerificationStatus::Failed,
                'message' => 'Halaman beranda '.$website->domain.' tidak dapat diakses untuk memeriksa kode Google Analytics / Tag Manager.',
            ];
        }

        $html = (string) $response->body;
        $hasGtm = preg_match('/googletagmanager\.com\/gtm\.js\?id=(GTM-[A-Z0-9]+)/i', $html, $gtmMatch) === 1;
        $hasGa4 = preg_match('/(?:googletagmanager\.com\/gtag\/js\?id=|gtag\([\'"]config[\'"],\s*[\'"])(G-[A-Z0-9]+)/i', $html, $gaMatch) === 1;

        if ($hasGtm || $hasGa4) {
            $detectedLabels = [];
            if ($hasGa4) {
                $detectedLabels[] = 'Google Analytics ('.$gaMatch[1].')';
            }
            if ($hasGtm) {
                $detectedLabels[] = 'Google Tag Manager ('.$gtmMatch[1].')';
            }

            return [
                'verified' => false,
                'detected' => true,
                'status' => WebsiteVerificationStatus::Pending,
                'message' => 'Terdeteksi '.implode(' dan ', $detectedLabels).' pada halaman beranda. Kode tracking saja tidak membuktikan kepemilikan — selesaikan verifikasi resmi di Google Search Console menggunakan akun yang memiliki hak Edit/Publish, lalu hubungkan data GSC pada Langkah 3.',
            ];
        }

        return [
            'verified' => false,
            'detected' => false,
            'status' => WebsiteVerificationStatus::Unverified,
            'message' => 'Kode Google Analytics (GA4) atau Google Tag Manager (GTM) tidak terdeteksi di HTML publik '.$website->domain.'. Gunakan metode HTML Meta Tag atau DNS TXT.',
        ];
    }

    /**
     * Confirm ownership strictly via an active GSC connection matching this website.
     *
     * @return array{verified: bool, detected: bool, status: WebsiteVerificationStatus, message: string}
     */
    private function verifyViaActiveGsc(Website $website): array
    {
        $property = trim((string) ($website->gsc_property_url ?? ''));
        $connection = GscConnection::query()
            ->whereNull('disconnected_at')
            ->where('auth_mode', '!=', 'csv_import')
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
                'detected' => false,
                'status' => WebsiteVerificationStatus::Pending,
                'message' => 'Belum ditemukan koneksi Google Search Console API aktif untuk domain '.$website->domain.'. Hubungkan melalui Service Account atau OAuth pada Langkah 3.',
            ];
        }

        if ($website->gsc_property_url === null) {
            $website->gsc_property_url = $connection->property_url;
        }

        return [
            'verified' => true,
            'detected' => true,
            'status' => WebsiteVerificationStatus::Verified,
            'message' => 'Kepemilikan website terverifikasi melalui properti Google Search Console aktif: '.$connection->property_url,
        ];
    }

    private function sanitizeToken(string $raw): ?string
    {
        $token = trim($raw, " \t\n\r\0\x0B\"'");
        if (preg_match('/^[A-Za-z0-9._\-=]{8,200}$/', $token) !== 1) {
            return null;
        }

        return $token;
    }

    private function extractHeadSection(string $html): ?string
    {
        if (preg_match('/<head\b[^>]*>(.*?)<\/head>/is', $html, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * @return list<string>
     */
    private function extractMetaVerificationContents(string $html): array
    {
        $tokens = [];
        if (preg_match_all('/<meta\b[^>]*>/i', $html, $tags) === 0) {
            return [];
        }

        foreach ($tags[0] as $tag) {
            if (preg_match('/\bname\s*=\s*["\']google-site-verification["\']/i', $tag) !== 1) {
                continue;
            }
            if (preg_match('/\bcontent\s*=\s*["\']([^"\']+)["\']/i', $tag, $contentMatch) === 1) {
                $tokens[] = trim($contentMatch[1]);
            }
        }

        return $tokens;
    }

    private function hostMatchesWebsite(?string $finalUrl, string $expectedDomain): bool
    {
        if (blank($finalUrl)) {
            return true;
        }

        $host = strtolower((string) parse_url($finalUrl, PHP_URL_HOST));
        if ($host === '') {
            return true;
        }

        $expected = strtolower(trim($expectedDomain));
        $bareHost = preg_replace('/^www\./', '', $host) ?? $host;
        $bareExpected = preg_replace('/^www\./', '', $expected) ?? $expected;

        return $host === $expected || $bareHost === $bareExpected;
    }
}
