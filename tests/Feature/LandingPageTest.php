<?php

namespace Tests\Feature;

use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_renders_clear_hook_flow_labeled_preview_and_real_pricing_config(): void
    {
        SubscriptionPlan::query()->create([
            'code' => 'free_trial',
            'name' => 'Free Trial',
            'description' => 'Evaluasi lengkap 7 hari.',
            'price_amount' => 0,
            'annual_price_amount' => 0,
            'currency' => 'IDR',
            'billing_cycle' => 'monthly',
            'trial_days' => 7,
            'max_websites' => 1,
            'max_articles' => 10,
            'max_users' => 2,
            'ai_credits_monthly' => 5,
            'is_internal_plan' => false,
            'is_trial_plan' => true,
            'status' => 'active',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        SubscriptionPlan::query()->create([
            'code' => 'growth',
            'name' => 'Growth',
            'description' => 'Untuk tim SEO multi-website.',
            'price_amount' => 399000,
            'annual_price_amount' => 3990000,
            'currency' => 'IDR',
            'billing_cycle' => 'bulan',
            'trial_days' => 7,
            'max_websites' => 10,
            'max_articles' => 500,
            'max_users' => 10,
            'ai_credits_monthly' => 100,
            'is_internal_plan' => false,
            'is_trial_plan' => false,
            'status' => 'active',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $response = $this->get(route('home'))->assertOk();

        // Hook & flow sections
        $response
            ->assertSee('Jangan cuma lihat angka SEO.')
            ->assertSee('Tahu halaman mana yang harus diperbaiki.')
            ->assertSee('Contoh Tampilan Data')
            ->assertSee('id="masalah"', false)
            ->assertSee('id="fitur"', false)
            ->assertSee('id="cara-kerja"', false)
            ->assertSee('id="harga"', false)
            ->assertSee('id="faq"', false)
            ->assertSee('id="mulai"', false)
            ->assertSee('Free Trial 7 Hari')
            ->assertSee('10 Artikel')
            ->assertSee('IDR 399,000')
            ->assertSee('data-lp-billing="annual"', false);

        // Quick-start email form prefills /register
        $this->get(route('register', ['plan' => 'free_trial', 'email' => 'seo@perusahaan.id']))
            ->assertOk()
            ->assertSee('value="seo@perusahaan.id"', false);
    }
}
