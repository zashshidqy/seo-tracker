<?php

namespace App\Services\Email;

use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class EmailProviderConfigService
{
    public const VALID_PROVIDERS = ['smtp', 'resend', 'brevo', 'log'];

    private const KEYS = [
        'provider' => 'email_provider_driver',
        'host' => 'email_smtp_host',
        'port' => 'email_smtp_port',
        'username' => 'email_smtp_username',
        'encryption' => 'email_smtp_encryption',
        'from_name' => 'email_from_name',
        'from_address' => 'email_from_address',
        'secret_encrypted' => 'email_provider_secret_encrypted',
        'is_enabled' => 'email_provider_enabled',
    ];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    /**
     * Safe configuration for UI display — NEVER exposes decrypted password or API key.
     *
     * @return array<string, mixed>
     */
    public function publicConfig(): array
    {
        $rows = ApplicationSetting::query()
            ->whereIn('key', array_values(self::KEYS))
            ->pluck('value', 'key');

        $provider = (string) ($rows[self::KEYS['provider']] ?? config('mail.default', 'log'));
        if (! in_array($provider, self::VALID_PROVIDERS, true)) {
            $provider = 'log';
        }

        $fromAddress = (string) ($rows[self::KEYS['from_address']] ?? config('mail.from.address', 'noreply@seo.securesystem.id'));
        $domain = str_contains($fromAddress, '@') ? explode('@', $fromAddress)[1] : 'seo.securesystem.id';

        return [
            'provider' => $provider,
            'host' => (string) ($rows[self::KEYS['host']] ?? config('mail.mailers.smtp.host', '')),
            'port' => (int) ($rows[self::KEYS['port']] ?? config('mail.mailers.smtp.port', 587)),
            'username' => (string) ($rows[self::KEYS['username']] ?? config('mail.mailers.smtp.username', '')),
            'encryption' => (string) ($rows[self::KEYS['encryption']] ?? 'tls'),
            'from_name' => (string) ($rows[self::KEYS['from_name']] ?? config('mail.from.name', config('app.name', 'SEO TRACKER'))),
            'from_address' => $fromAddress,
            'has_secret' => filled($rows[self::KEYS['secret_encrypted']] ?? null) || filled(config('mail.mailers.smtp.password')),
            'is_enabled' => filter_var($rows[self::KEYS['is_enabled']] ?? true, FILTER_VALIDATE_BOOL),
            'sender_domain' => $domain,
            'dns_guide' => $this->spfDkimDmarcGuide($domain),
        ];
    }

    public function decryptedSecret(): ?string
    {
        $encrypted = ApplicationSetting::query()
            ->where('key', self::KEYS['secret_encrypted'])
            ->value('value');

        if (filled($encrypted)) {
            try {
                return Crypt::decryptString((string) $encrypted);
            } catch (Throwable) {
                return null;
            }
        }

        $envPassword = config('mail.mailers.smtp.password');

        return is_string($envPassword) && $envPassword !== '' ? $envPassword : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(array $data, User $actor, ?string $ipAddress = null): void
    {
        $provider = in_array((string) ($data['provider'] ?? 'smtp'), self::VALID_PROVIDERS, true)
            ? (string) $data['provider']
            : 'smtp';

        $encryption = (string) ($data['encryption'] ?? 'tls');
        if (! in_array($encryption, ['tls', 'ssl', 'none'], true)) {
            $encryption = 'tls';
        }

        $updates = [
            self::KEYS['provider'] => $provider,
            self::KEYS['host'] => trim((string) ($data['host'] ?? '')),
            self::KEYS['port'] => (string) max(1, min(65535, (int) ($data['port'] ?? 587))),
            self::KEYS['username'] => trim((string) ($data['username'] ?? '')),
            self::KEYS['encryption'] => $encryption,
            self::KEYS['from_name'] => trim((string) ($data['from_name'] ?? config('app.name', 'SEO TRACKER'))),
            self::KEYS['from_address'] => trim((string) ($data['from_address'] ?? config('mail.from.address', 'noreply@seo.securesystem.id'))),
            self::KEYS['is_enabled'] => ! empty($data['is_enabled']) ? '1' : '0',
        ];

        $newSecret = trim((string) ($data['secret'] ?? ''));
        if ($newSecret !== '') {
            $updates[self::KEYS['secret_encrypted']] = Crypt::encryptString($newSecret);
        }

        foreach ($updates as $key => $value) {
            ApplicationSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'updated_by' => $actor->id]
            );
        }

        $this->activityLogger->log(
            action: 'master_admin.email_provider_updated',
            actor: $actor,
            metadata: [
                'provider' => $provider,
                'host' => $updates[self::KEYS['host']],
                'port' => (int) $updates[self::KEYS['port']],
                'from_address' => $updates[self::KEYS['from_address']],
                'secret_updated' => $newSecret !== '',
            ],
            ipAddress: $ipAddress,
            isPlatformEvent: true,
        );
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array
    {
        $cfg = $this->publicConfig();
        $provider = $cfg['provider'];

        if ($provider === 'log') {
            return [
                'ok' => true,
                'message' => 'Mode log/development aktif. Email dicatat di log transport internal tanpa dikirim ke inbox eksternal.',
            ];
        }

        if (in_array($provider, ['resend', 'brevo'], true)) {
            if (! $cfg['has_secret']) {
                return ['ok' => false, 'message' => 'API Key untuk provider '.strtoupper($provider).' belum dikonfigurasi.'];
            }

            return [
                'ok' => true,
                'message' => 'Kredensial '.strtoupper($provider).' tersimpan terenkripsi. Gunakan tombol Kirim Test Email untuk memverifikasi pengiriman nyata ke inbox.',
            ];
        }

        if ($cfg['host'] === '') {
            return ['ok' => false, 'message' => 'Host SMTP belum diisi.'];
        }

        $errno = 0;
        $errstr = '';
        $connection = @fsockopen($cfg['host'], (int) $cfg['port'], $errno, $errstr, 5);
        if ($connection === false) {
            return [
                'ok' => false,
                'message' => "Tidak dapat menjangkau server SMTP {$cfg['host']}:{$cfg['port']} (kode {$errno}). Periksa host, port, dan firewall server.",
            ];
        }

        fclose($connection);

        return [
            'ok' => true,
            'message' => "Koneksi TCP ke server SMTP {$cfg['host']}:{$cfg['port']} berhasil dijangkau.",
        ];
    }

    /**
     * @return array<string, string>
     */
    public function spfDkimDmarcGuide(string $domain): array
    {
        $safeDomain = preg_replace('/[^a-zA-Z0-9.-]/', '', $domain) ?: 'domain-anda.com';

        return [
            'spf' => "TXT @ → v=spf1 include:_spf.provider-email-anda.com ~all (domain: {$safeDomain})",
            'dkim' => "TXT selector._domainkey.{$safeDomain} → Public key DKIM dari provider SMTP/Resend/Brevo Anda",
            'dmarc' => "TXT _dmarc.{$safeDomain} → v=DMARC1; p=quarantine; rua=mailto:dmarc@{$safeDomain}",
        ];
    }
}
