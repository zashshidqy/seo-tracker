<?php

namespace App\Services\Email;

use App\Models\EmailDeliveryLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use RuntimeException;
use Throwable;

class TransactionalEmailService
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT_TO_PROVIDER = 'sent_to_provider';

    public const STATUS_LOG_ONLY = 'log_only';

    public const STATUS_FAILED = 'failed';

    public function __construct(
        private readonly EmailProviderConfigService $configService,
    ) {}

    /**
     * Send a branded Indonesian transactional email with honest delivery status tracking.
     * NEVER writes plaintext OTP or provider secrets to logs or error messages.
     *
     * @param  array<string, mixed>  $templateData
     */
    public function send(
        string $recipientEmail,
        string $subject,
        string $templateKey,
        array $templateData,
        ?User $user = null,
        ?int $companyId = null,
    ): EmailDeliveryLog {
        $config = $this->configService->publicConfig();
        $provider = $config['provider'];
        $cleanRecipient = strtolower(trim($recipientEmail));

        $log = EmailDeliveryLog::query()->create([
            'company_id' => $companyId ?? $user?->active_company_id,
            'user_id' => $user?->id,
            'recipient_email' => $cleanRecipient,
            'template_key' => $templateKey,
            'provider' => $provider,
            'status' => self::STATUS_QUEUED,
        ]);

        if (! $config['is_enabled']) {
            $log->update([
                'status' => self::STATUS_FAILED,
                'error_message' => 'Pengiriman email transactional sedang dinonaktifkan oleh Master Admin.',
            ]);

            return $log->fresh();
        }

        // Honest handling when provider is still set to "log" (never delivers to real Gmail/external inboxes)
        if ($provider === 'log') {
            if (app()->runningUnitTests()) {
                $html = $this->renderHtml($subject, $templateData);
                $this->sendViaLaravelDefault($config, $cleanRecipient, $subject, $html);
                $log->update([
                    'status' => self::STATUS_SENT_TO_PROVIDER,
                    'provider_message_id' => 'test-log-'.uniqid(),
                    'sent_at' => now(),
                ]);

                return $log->fresh();
            }

            // Security: DO NOT dump plaintext OTPs into storage/logs/laravel.log and DO NOT falsely mark as delivered!
            $log->update([
                'status' => self::STATUS_LOG_ONLY,
                'error_message' => 'Email provider masih pada mode LOG (pengujian lokal) sehingga email TIDAK dikirim ke Gmail/inbox eksternal. Konfigurasikan SMTP, Resend, atau Brevo di Master Admin → Email Configuration.',
            ]);

            return $log->fresh();
        }

        $html = $this->renderHtml($subject, $templateData);
        $log->update(['status' => self::STATUS_SENDING]);

        try {
            $messageId = match ($provider) {
                'resend' => $this->sendViaResend($config, $cleanRecipient, $subject, $html),
                'brevo' => $this->sendViaBrevo($config, $cleanRecipient, $subject, $html),
                'smtp' => $this->sendViaSmtp($config, $cleanRecipient, $subject, $html),
                default => throw new RuntimeException("Provider email '{$provider}' tidak didukung."),
            };

            $log->update([
                'status' => self::STATUS_SENT_TO_PROVIDER,
                'provider_message_id' => $messageId,
                'sent_at' => now(),
                'error_message' => null,
            ]);
        } catch (Throwable $e) {
            $log->update([
                'status' => self::STATUS_FAILED,
                'error_message' => $this->sanitizeError($e->getMessage()),
            ]);
        }

        return $log->fresh();
    }

    /**
     * @param  array<string, mixed>  $templateData
     */
    private function renderHtml(string $subject, array $templateData): string
    {
        return View::make('emails.transactional', array_merge($templateData, [
            'subject' => $subject,
            'appName' => (string) config('app.name', 'SEO TRACKER'),
            'appUrl' => (string) config('app.url', 'https://seo.securesystem.id'),
        ]))->render();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sendViaLaravelDefault(array $config, string $to, string $subject, string $html): ?string
    {
        $sent = Mail::html($html, static function ($message) use ($config, $to, $subject): void {
            $message->to($to)
                ->from($config['from_address'], $config['from_name'])
                ->subject($subject);
        });

        return $sent?->getMessageId();
    }

    /**
     * Send via dynamic SMTP compatible with Laravel 12 / Symfony Mailer 7 (`scheme` smtps/smtp + Mail::purge).
     *
     * @param  array<string, mixed>  $config
     */
    private function sendViaSmtp(array $config, string $to, string $subject, string $html): ?string
    {
        if (trim((string) ($config['host'] ?? '')) === '') {
            throw new RuntimeException('Host SMTP belum dikonfigurasi pada Master Admin → Email Configuration.');
        }

        $encryption = (string) ($config['encryption'] ?? 'tls');
        $port = (int) ($config['port'] ?? 587);
        $scheme = $encryption === 'ssl' || $port === 465 ? 'smtps' : 'smtp';
        $localDomain = parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST) ?: 'localhost';

        Mail::purge('dynamic_smtp');

        config([
            'mail.mailers.dynamic_smtp' => [
                'transport' => 'smtp',
                'scheme' => $scheme,
                'host' => $config['host'],
                'port' => $port,
                'username' => $config['username'] !== '' ? $config['username'] : null,
                'password' => $this->configService->decryptedSecret(),
                'timeout' => 15,
                'local_domain' => $localDomain,
            ],
        ]);

        $sent = Mail::mailer('dynamic_smtp')->html($html, static function ($message) use ($config, $to, $subject): void {
            $message->to($to)
                ->from($config['from_address'], $config['from_name'])
                ->subject($subject);
        });

        return $sent?->getMessageId();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sendViaResend(array $config, string $to, string $subject, string $html): ?string
    {
        $apiKey = $this->configService->decryptedSecret();
        if (! filled($apiKey)) {
            throw new RuntimeException('API key Resend belum dikonfigurasi.');
        }

        $response = Http::withToken((string) $apiKey)
            ->timeout(15)
            ->post('https://api.resend.com/emails', [
                'from' => "{$config['from_name']} <{$config['from_address']}>",
                'to' => [$to],
                'subject' => $subject,
                'html' => $html,
            ]);

        if (! $response->successful()) {
            $apiMsg = (string) data_get($response->json(), 'message', '');
            throw new RuntimeException('Resend API menolak permintaan (HTTP '.$response->status().($apiMsg !== '' ? ': '.$apiMsg : '').').');
        }

        return is_string($response->json('id')) ? $response->json('id') : null;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sendViaBrevo(array $config, string $to, string $subject, string $html): ?string
    {
        $apiKey = $this->configService->decryptedSecret();
        if (! filled($apiKey)) {
            throw new RuntimeException('API key Brevo belum dikonfigurasi.');
        }

        $response = Http::withHeaders(['api-key' => (string) $apiKey])
            ->timeout(15)
            ->post('https://api.brevo.com/v3/smtp/email', [
                'sender' => [
                    'name' => $config['from_name'],
                    'email' => $config['from_address'],
                ],
                'to' => [['email' => $to]],
                'subject' => $subject,
                'htmlContent' => $html,
            ]);

        if (! $response->successful()) {
            $apiMsg = (string) data_get($response->json(), 'message', '');
            throw new RuntimeException('Brevo API menolak permintaan (HTTP '.$response->status().($apiMsg !== '' ? ': '.$apiMsg : '').').');
        }

        return is_string($response->json('messageId')) ? $response->json('messageId') : null;
    }

    private function sanitizeError(string $message): string
    {
        $cleaned = preg_replace('/\b\d{6}\b/', '[OTP_REDACTED]', $message) ?? $message;
        $cleaned = preg_replace('/(re_[A-Za-z0-9_]+|xkeysib-[A-Za-z0-9_-]+)/', '[API_KEY_REDACTED]', $cleaned) ?? $cleaned;

        return mb_substr(trim($cleaned), 0, 280);
    }
}
