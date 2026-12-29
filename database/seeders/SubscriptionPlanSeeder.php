<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => 'internal',
                'name' => 'Internal Company',
                'description' => 'Paket khusus operasional internal perusahaan tanpa biaya dan tanpa kewajiban trial.',
                'price_amount' => 0,
                'currency' => 'IDR',
                'duration_days' => 365,
                'trial_days' => 0,
                'max_websites' => null,
                'max_articles' => null,
                'max_audits_per_month' => null,
                'max_keywords' => null,
                'ai_credits_daily' => 50,
                'sync_limit_daily' => null,
                'features' => ['multi_website' => true, 'ai_assistant' => true, 'ranking_monitor' => true, 'reports_export' => true],
                'is_internal_plan' => true,
                'is_active' => true,
            ],
            [
                'code' => 'free',
                'name' => 'Free',
                'description' => 'Paket dasar untuk eksplorasi 1 website.',
                'price_amount' => 0,
                'currency' => 'IDR',
                'duration_days' => 30,
                'trial_days' => 0,
                'max_websites' => 1,
                'max_articles' => 50,
                'max_audits_per_month' => 25,
                'max_keywords' => 100,
                'ai_credits_daily' => 3,
                'sync_limit_daily' => 2,
                'features' => ['multi_website' => false, 'ai_assistant' => false, 'ranking_monitor' => false, 'reports_export' => true],
                'is_internal_plan' => false,
                'is_active' => true,
            ],
            [
                'code' => 'trial',
                'name' => 'Trial',
                'description' => 'Paket uji coba penuh sesuai durasi trial yang dikonfigurasi Admin.',
                'price_amount' => 0,
                'currency' => 'IDR',
                'duration_days' => 14,
                'trial_days' => 14,
                'max_websites' => 2,
                'max_articles' => 200,
                'max_audits_per_month' => 100,
                'max_keywords' => 500,
                'ai_credits_daily' => 10,
                'sync_limit_daily' => 5,
                'features' => ['multi_website' => true, 'ai_assistant' => true, 'ranking_monitor' => true, 'reports_export' => true],
                'is_internal_plan' => false,
                'is_active' => true,
            ],
            [
                'code' => 'basic',
                'name' => 'Basic',
                'description' => 'Untuk tim kecil dan website bisnis bertumbuh.',
                'price_amount' => 199000,
                'currency' => 'IDR',
                'duration_days' => 30,
                'trial_days' => 14,
                'max_websites' => 3,
                'max_articles' => 500,
                'max_audits_per_month' => 300,
                'max_keywords' => 1000,
                'ai_credits_daily' => 15,
                'sync_limit_daily' => 10,
                'features' => ['multi_website' => true, 'ai_assistant' => true, 'ranking_monitor' => true, 'reports_export' => true],
                'is_internal_plan' => false,
                'is_active' => true,
            ],
            [
                'code' => 'professional',
                'name' => 'Professional',
                'description' => 'Untuk agensi dan tim SEO multi-website.',
                'price_amount' => 499000,
                'currency' => 'IDR',
                'duration_days' => 30,
                'trial_days' => 14,
                'max_websites' => 10,
                'max_articles' => 2500,
                'max_audits_per_month' => 1500,
                'max_keywords' => 5000,
                'ai_credits_daily' => 40,
                'sync_limit_daily' => 30,
                'features' => ['multi_website' => true, 'ai_assistant' => true, 'ranking_monitor' => true, 'reports_export' => true],
                'is_internal_plan' => false,
                'is_active' => true,
            ],
            [
                'code' => 'enterprise',
                'name' => 'Enterprise',
                'description' => 'Kapasitas kustom untuk organisasi skala besar.',
                'price_amount' => 1499000,
                'currency' => 'IDR',
                'duration_days' => 30,
                'trial_days' => 30,
                'max_websites' => null,
                'max_articles' => null,
                'max_audits_per_month' => null,
                'max_keywords' => null,
                'ai_credits_daily' => 100,
                'sync_limit_daily' => null,
                'features' => ['multi_website' => true, 'ai_assistant' => true, 'ranking_monitor' => true, 'reports_export' => true],
                'is_internal_plan' => false,
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->updateOrCreate(['code' => $plan['code']], $plan);
        }
    }
}
