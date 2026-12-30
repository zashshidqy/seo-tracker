<?php

namespace App\Services\Email;

use App\Models\EmailDeliveryLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Throwable;

class TransactionalEmailService
{
    public function __construct(
        private readonly EmailProviderConfigService $configService,
    ) {}

    /**
     * Send a branded Indonesian transactional email with honest delivery logging (never logs OTP/secrets).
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

        // In automated testing with array/log mailer, use Laravel's Mail facade so Mail::fake() & transport work cleanly
        $defaultMailer = (string) config('mail.default', 'log');
        if (app()->runningUnitTests() || in_array($defaultMailer, ['array'], true)) {
            $provider = 'log';
        }

        $html = View::make('emails.transactional', array_merge($templateData, [
            'subject' => $subject,
            'appName' => (string) config('app.name', 'SEO TRACKER'),
            'appUrl' => (string) config('app.url', 'https://seo.securesystem.id'),
        ]))->render();

        $log = EmailDeliveryLog::query()->create([
            'company_id' => $companyId ?? $user?->active_company_id,
            'user_id' => $user?->id,
            'recipient_email' => strtolower(trim($recipientEmail)),
            'template_key' => $templateKey,
            'provider' => $provider,
            'status' => 'queued',
        ]);

        try {
            $messageId = match ($provider) {
                'resend' => $this->sendViaResend($config, $recipientEmail, $subject, $html),
                'brevo' => $this->sendViaBrevo($config, $recipientEmail, $subject, $html),
                'smtp' => $this->sendViaSmtp($config, $recipientEmail, $subject, $html),
                default => $this->sendViaLaravelDefault($config, $recipientEmail, $subject, $html),
            };

            $log->update([
                'status' => 'sent',
                'provider_message_id' => $messageId,
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            $log->update([
                'status' => 'failed',
                'error_message' => $this->sanitizeError($e->getMessage()),
            ]);
        }

        return $log->fresh();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sendViaLaravelDefault(array $config, string $to, string $subject, string $html): ?string
    {
        Mail::html($html, static function ($message) use ($config, $to, $subject): void {
            $message->to($to)
                ->from($config['from_address'], $config['from_name'])
                ->subject($subject);
        });

        return null;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sendViaSmtp(array $config, string $to, string $subject, string $html): ?string
    {
        config([
            'mail.mailers.dynamic_smtp' => [
                'transport' => 'smtp',
                'host' => $config['host'],
                'port' => (int) $config['port'],
                'encryption' => $config['encryption'] === 'none' ? null : $config['encryption'],
                'username' => $config['username'] !== '' ? $config['username'] : null,
                'password' => $this->configService->decryptedSecret(),
                'timeout' => 12,
            ],
        ]);

        Mail::mailer('dynamic_smtp')->html($html, static function ($message) use ($config, $to, $subject): void {
            $message->to($to)
                ->from($config['from_address'], $config['from_name'])
                ->subject($subject);
        });

        return null;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sendViaResend(array $config, string $to, string $subject, string $html): ?string
    {
        $apiKey = $this->configService->decryptedSecret();
        if (! filled($apiKey)) {
            throw new \RuntimeException('API key Resend belum dikonfigurasi.');
        }

        $response = Http::withToken((string) $apiKey)
            ->timeout(12)
            ->post('https://api.resend.com/emails', [
                'from' => "{$config['from_name']} <{$config['from_address']}>",
                'to' => [$to],
                'subject' => $subject,
                'html' => $html,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('Resend API menolak permintaan (HTTP '.$response->status().').');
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
            throw new \RuntimeException('API key Brevo belum dikonfigurasi.');
        }

        $response = Http::withHeaders(['api-key' => (string) $apiKey])
            ->timeout(12)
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
            throw new \RuntimeException('Brevo API menolak permintaan (HTTP '.$response->status().').');
        }

        return is_string($response->json('messageId')) ? $response->json('messageId') : null;
    }

    private function sanitizeError(string $message): string
    {
        $cleaned = preg_replace('/\b\d{6}\b/', '[OTP_REDACTED]', $message) ?? $message;

        return mb_substr(trim($cleaned), 0, 280);
    }
}
