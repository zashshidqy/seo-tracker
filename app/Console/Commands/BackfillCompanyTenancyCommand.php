<?php

namespace App\Console\Commands;

use App\Enums\CompanyRole;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\GscConnection;
use App\Models\GscSyncRun;
use App\Models\KeywordInventoryItem;
use App\Models\SeoIssue;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website;
use Database\Seeders\SaasCatalogSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BackfillCompanyTenancyCommand extends Command
{
    protected $signature = 'app:backfill-company-tenancy
                            {--company= : Nama perusahaan internal default}
                            {--promote-admins : Promosikan user role admin existing menjadi Master Admin}
                            {--dry-run : Tampilkan perkiraan perubahan tanpa menulis ke database}';

    protected $description = 'Backfill non-destruktif data existing ke arsitektur multi-tenant Company (mendukung --dry-run).';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $promoteAdmins = (bool) $this->option('promote-admins');
        $companyName = trim((string) ($this->option('company') ?: config('seo.company_name', 'Internal Workspace')));
        if ($companyName === '') {
            $companyName = 'Internal Workspace';
        }

        $counts = [
            'users_without_membership' => User::query()->whereDoesntHave('companyMemberships')->count(),
            'admins_to_promote' => $promoteAdmins ? User::query()->where('role', UserRole::Admin->value)->where('is_master_admin', false)->count() : 0,
            'websites_unscoped' => Website::withTrashed()->whereNull('company_id')->count(),
            'articles_unscoped' => Article::withTrashed()->whereNull('company_id')->count(),
            'audits_unscoped' => Audit::withTrashed()->whereNull('company_id')->count(),
            'seo_issues_unscoped' => SeoIssue::withTrashed()->whereNull('company_id')->count(),
            'gsc_connections_unscoped' => GscConnection::query()->whereNull('company_id')->count(),
            'gsc_sync_runs_unscoped' => GscSyncRun::query()->whereNull('company_id')->count(),
            'keyword_inventory_unscoped' => KeywordInventoryItem::query()->whereNull('company_id')->count(),
            'subscriptions_unscoped' => Subscription::query()->whereNull('company_id')->count(),
        ];

        $this->info($dryRun ? '[DRY-RUN] Preview backfill multi-tenancy:' : 'Menjalankan backfill multi-tenancy...');
        $this->table(
            ['Entitas', 'Record Belum Memiliki Company'],
            collect($counts)->map(static fn (int $count, string $key): array => [$key, (string) $count])->values()->all()
        );

        if ($dryRun) {
            $this->info('Mode --dry-run selesai. Tidak ada perubahan yang ditulis ke database.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($companyName, $promoteAdmins): void {
            app(SaasCatalogSeeder::class)->run();

            $company = Company::query()->where('is_internal', true)->first();
            if ($company === null) {
                $firstAdmin = User::query()->where('role', UserRole::Admin->value)->orderBy('id')->first();
                $slug = Str::slug($companyName) ?: 'internal-workspace';
                if (Company::withTrashed()->where('slug', $slug)->exists()) {
                    $slug .= '-internal';
                }

                $company = Company::query()->create([
                    'name' => $companyName,
                    'slug' => $slug,
                    'status' => 'active',
                    'is_internal' => true,
                    'billing_email' => $firstAdmin?->email,
                    'timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
                    'onboarding_completed_at' => now(),
                    'created_by' => $firstAdmin?->id,
                ]);
            }

            if ($promoteAdmins) {
                User::query()->where('role', UserRole::Admin->value)->update(['is_master_admin' => true]);
            }

            foreach (User::query()->get() as $user) {
                $role = match ($user->role) {
                    UserRole::Admin => CompanyRole::CompanyAdmin,
                    UserRole::Management => CompanyRole::Management,
                    UserRole::SeoStaff => CompanyRole::SeoStaff,
                    default => CompanyRole::Viewer,
                };

                CompanyMembership::query()->firstOrCreate(
                    ['company_id' => $company->id, 'user_id' => $user->id],
                    ['role' => $role, 'is_active' => $user->isActive(), 'joined_at' => now()]
                );

                if ($user->active_company_id === null) {
                    $user->forceFill(['active_company_id' => $company->id])->save();
                }
            }

            Website::withTrashed()->whereNull('company_id')->update(['company_id' => $company->id]);
            Article::withTrashed()->whereNull('company_id')->update(['company_id' => $company->id]);
            Audit::withTrashed()->whereNull('company_id')->update(['company_id' => $company->id]);
            SeoIssue::withTrashed()->whereNull('company_id')->update(['company_id' => $company->id]);
            GscConnection::query()->whereNull('company_id')->update(['company_id' => $company->id]);
            GscSyncRun::query()->whereNull('company_id')->update(['company_id' => $company->id]);
            KeywordInventoryItem::query()->whereNull('company_id')->update(['company_id' => $company->id]);
            Subscription::query()->whereNull('company_id')->update(['company_id' => $company->id]);

            $internalPlan = SubscriptionPlan::query()->where('code', 'internal')->first();
            if ($internalPlan !== null && ! Subscription::query()->where('company_id', $company->id)->exists()) {
                $ownerId = $company->created_by ?? User::query()->orderBy('id')->value('id');
                if ($ownerId !== null) {
                    Subscription::query()->create([
                        'company_id' => $company->id,
                        'user_id' => $ownerId,
                        'subscription_plan_id' => $internalPlan->id,
                        'status' => SubscriptionStatus::Internal,
                        'billing_cycle' => 'monthly',
                        'is_internal_exempt' => true,
                        'starts_at' => now(),
                        'notes' => 'Auto-assigned Internal Plan via backfill command',
                    ]);
                }
            }
        });

        $this->info('Backfill multi-tenancy selesai secara aman dalam transaksi database.');

        return self::SUCCESS;
    }
}
