<?php

namespace Tests\Feature;

use App\Models\EmailDeliveryLog;
use App\Models\User;
use App\Services\Email\EmailProviderConfigService;
use App\Services\Email\TransactionalEmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmailDeliveryIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_resend_provider_sends_email_stores_message_id_and_never_leaks_api_key_or_otp(): void
    {
        $masterAdmin = User::factory()->masterAdmin()->create();
        $secretKey = 're_live_secret_token_987654321';

        Http::fake([
            'https://api.resend.com/domains' => Http::response(['data' => [['name' => 'securesystem.id']]], 200),
            'https://api.resend.com/emails' => Http::response(['id' => 're_msg_abc12345'], 200),
        ]);

        // Save Resend configuration via Master Admin
        $this->actingAs($masterAdmin)
            ->put(route('master-admin.email-provider.update'), [
                'provider' => 'resend',
                'from_name' => 'SEO TRACKER',
                'from_address' => 'noreply@securesystem.id',
                'secret' => $secretKey,
                'is_enabled' => '1',
            ])
            ->assertRedirect();

        // Connection test hits real Resend /domains check
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.email-provider.test-connection'))
            ->assertSessionHas('status');

        // Send test email -> stores sent_to_provider + provider_message_id
        $this->actingAs($masterAdmin)
            ->post(route('master-admin.email-provider.test-send'), [
                'test_email' => 'tester@gmail.com',
            ])
            ->assertSessionHas('status');

        $log = EmailDeliveryLog::query()->where('recipient_email', 'tester@gmail.com')->latest('id')->firstOrFail();
        $this->assertSame(TransactionalEmailService::STATUS_SENT_TO_PROVIDER, $log->status);
        $this->assertSame('resend', $log->provider);
        $this->assertSame('re_msg_abc12345', $log->provider_message_id);

        // UI renders masked secret indicator & message ID, NEVER raw API key
        $page = $this->actingAs($masterAdmin)->get(route('master-admin.email-provider.index'));
        $page->assertOk();
        $page->assertSee('re_msg_abc12345');
        $page->assertDontSee($secretKey);
    }

    public function test_brevo_provider_handles_success_and_sanitizes_provider_errors(): void
    {
        $masterAdmin = User::factory()->masterAdmin()->create();
        $brevoKey = 'xkeysib-supersecretbrevo999999';

        app(EmailProviderConfigService::class)->update([
            'provider' => 'brevo',
            'from_name' => 'SEO TRACKER',
            'from_address' => 'noreply@securesystem.id',
            'secret' => $brevoKey,
            'is_enabled' => true,
        ], $masterAdmin);

        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::sequence()
                ->push(['messageId' => '<brevo-123@securesystem.id>'], 201)
                ->push(['message' => 'Rejected key xkeysib-supersecretbrevo999999 for OTP 654321'], 401),
        ]);

        $mailer = app(TransactionalEmailService::class);

        $okLog = $mailer->send('ok@gmail.com', 'Test Brevo', 'test_email', ['heading' => 'Hi'], $masterAdmin);
        $this->assertSame(TransactionalEmailService::STATUS_SENT_TO_PROVIDER, $okLog->status);
        $this->assertSame('<brevo-123@securesystem.id>', $okLog->provider_message_id);

        $failLog = $mailer->send('fail@gmail.com', 'Test Fail', 'test_email', ['heading' => 'Hi'], $masterAdmin);
        $this->assertSame(TransactionalEmailService::STATUS_FAILED, $failLog->status);
        $this->assertStringNotContainsString($brevoKey, (string) $failLog->error_message);
        $this->assertStringNotContainsString('654321', (string) $failLog->error_message);
        $this->assertStringContainsString('[API_KEY_REDACTED]', (string) $failLog->error_message);
        $this->assertStringContainsString('[OTP_REDACTED]', (string) $failLog->error_message);
    }

    public function test_disabled_email_provider_fails_honestly_and_log_mode_warns_on_connection_test(): void
    {
        $masterAdmin = User::factory()->masterAdmin()->create();
        $configService = app(EmailProviderConfigService::class);

        // Log mode warns honestly on testConnection (does NOT claim Gmail delivery)
        $configService->update([
            'provider' => 'log',
            'from_name' => 'SEO TRACKER',
            'from_address' => 'noreply@securesystem.id',
            'is_enabled' => true,
        ], $masterAdmin);

        $check = $configService->testConnection();
        $this->assertFalse($check['ok']);
        $this->assertFalse($configService->isExternalProviderReady());

        // Disabled provider marks delivery failed immediately
        $configService->update([
            'provider' => 'resend',
            'from_name' => 'SEO TRACKER',
            'from_address' => 'noreply@securesystem.id',
            'secret' => 're_dummy_key',
            'is_enabled' => false,
        ], $masterAdmin);

        $log = app(TransactionalEmailService::class)->send('user@gmail.com', 'Disabled Test', 'test_email', ['heading' => 'Test'], $masterAdmin);
        $this->assertSame(TransactionalEmailService::STATUS_FAILED, $log->status);
        $this->assertStringContainsString('dinonaktifkan', (string) $log->error_message);
    }
}
