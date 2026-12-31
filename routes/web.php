<?php

use App\Http\Controllers\AdminDataManagementController;
use App\Http\Controllers\AdminSubscriptionController;
use App\Http\Controllers\AiSeoAssistantController;
use App\Http\Controllers\AiUsageController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\ArticlePerformanceController;
use App\Http\Controllers\ArticleSearchController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\MasterAdminMfaChallengeController;
use App\Http\Controllers\Auth\PasswordOtpResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CompanyInvitationController;
use App\Http\Controllers\CompanyVerificationController;
use App\Http\Controllers\CompanyWorkspaceController;
use App\Http\Controllers\CompetitorIntelligenceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoogleConnectionController;
use App\Http\Controllers\GscPerformanceController;
use App\Http\Controllers\JobStatusController;
use App\Http\Controllers\KeywordInventoryController;
use App\Http\Controllers\KeywordMonitorController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MasterAdminCommercialController;
use App\Http\Controllers\MasterAdminController;
use App\Http\Controllers\MasterAdminDisputeController;
use App\Http\Controllers\MasterAdminIntegrationController;
use App\Http\Controllers\MasterAdminInternalWorkspaceController;
use App\Http\Controllers\MasterAdminOperationsController;
use App\Http\Controllers\MasterAdminSecurityController;
use App\Http\Controllers\MasterAdminSerpProviderController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OperationsMonitorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RankingMonitorController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SeoAnalysisController;
use App\Http\Controllers\SeoImprovementController;
use App\Http\Controllers\SeoIssueController;
use App\Http\Controllers\SeoToolsController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WebsiteConnectionController;
use App\Http\Controllers\WebsiteGoogleWizardController;
use App\Http\Controllers\WizardDraftController;
use App\Models\SubscriptionPlan;
use App\Services\Subscriptions\SubscriptionSettingsService;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return auth()->user()?->isMasterAdmin()
            ? redirect()->route('master-admin.dashboard')
            : redirect()->route('dashboard');
    }

    $trialSettings = app(SubscriptionSettingsService::class)->allTrialSettings();
    $activePlans = SubscriptionPlan::query()
        ->where('is_internal_plan', false)
        ->where('status', 'active')
        ->orderBy('sort_order')
        ->get();

    return view('landing', [
        'trialSettings' => $trialSettings,
        'activePlans' => $activePlans,
    ]);
})->name('home');

Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');

// Company Team Invitations
Route::get('/invitations/{token}', [CompanyInvitationController::class, 'show'])->name('invitations.show');
Route::post('/invitations/{token}', [CompanyInvitationController::class, 'accept'])
    ->middleware('throttle:10,1')
    ->name('invitations.accept');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:15,1')
        ->name('login.store');

    // Master Admin TOTP MFA Challenge
    Route::get('/login/mfa-challenge', [MasterAdminMfaChallengeController::class, 'show'])->name('mfa.challenge.show');
    Route::post('/login/mfa-challenge', [MasterAdminMfaChallengeController::class, 'verify'])
        ->middleware('throttle:otp-verify')
        ->name('mfa.challenge.verify');

    // Public Commercial Registration
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('register.store');

    // Email OTP Password Recovery
    Route::get('/forgot-password', [PasswordOtpResetController::class, 'showRequestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordOtpResetController::class, 'sendOtp'])
        ->middleware('throttle:otp-requests')
        ->name('password.otp.send');
    Route::get('/forgot-password/verify', [PasswordOtpResetController::class, 'showVerifyForm'])->name('password.otp.verify.show');
    Route::post('/forgot-password/verify', [PasswordOtpResetController::class, 'verifyOtp'])
        ->middleware('throttle:otp-verify')
        ->name('password.otp.verify');
    Route::get('/forgot-password/reset', [PasswordOtpResetController::class, 'showResetForm'])->name('password.otp.reset.show');
    Route::post('/forgot-password/reset', [PasswordOtpResetController::class, 'resetPassword'])
        ->middleware('throttle:10,1')
        ->name('password.otp.reset');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Email Verification OTP (for self-registered users)
    Route::get('/verify-email-otp', [RegisteredUserController::class, 'showVerification'])->name('verification.otp.show');
    Route::post('/verify-email-otp', [RegisteredUserController::class, 'verify'])
        ->middleware('throttle:otp-verify')
        ->name('verification.otp.verify');
    Route::post('/verify-email-otp/resend', [RegisteredUserController::class, 'resend'])
        ->middleware('throttle:otp-requests')
        ->name('verification.otp.resend');

    // Guided SaaS Onboarding Wizard
    Route::get('/onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
    Route::post('/onboarding/company', [OnboardingController::class, 'storeCompany'])
        ->middleware('throttle:sensitive-mutations')
        ->name('onboarding.company.store');
    Route::post('/onboarding/plan', [OnboardingController::class, 'selectPlan'])
        ->middleware('throttle:sensitive-mutations')
        ->name('onboarding.plan.select');
    Route::post('/onboarding/website', [OnboardingController::class, 'storeWebsite'])
        ->middleware('throttle:sensitive-mutations')
        ->name('onboarding.website.store');

    // Active Company Workspace Switcher (membership verified strictly in backend)
    Route::post('/company/switch', [CompanyWorkspaceController::class, 'switchCompany'])->name('company.switch');

    // Step-by-Step Wizard Draft Persistence (strictly scoped to authenticated user)
    Route::get('/wizard-drafts/{wizardKey}', [WizardDraftController::class, 'show'])->name('wizard-drafts.show');
    Route::put('/wizard-drafts/{wizardKey}', [WizardDraftController::class, 'upsert'])
        ->middleware('throttle:60,1')
        ->name('wizard-drafts.upsert');
    Route::delete('/wizard-drafts/{wizardKey}', [WizardDraftController::class, 'destroy'])->name('wizard-drafts.destroy');

    // Company Admin Panel (strictly scoped to active company; zero Master Admin access)
    Route::middleware('company-admin')->prefix('company')->name('company.')->group(function () {
        Route::get('/team', [CompanyWorkspaceController::class, 'team'])->name('team.index');
        Route::post('/team/invite', [CompanyWorkspaceController::class, 'inviteMember'])
            ->middleware('throttle:sensitive-mutations')
            ->name('team.invite');
        Route::patch('/team/{membership}/role', [CompanyWorkspaceController::class, 'updateMemberRole'])->name('team.role');
        Route::patch('/team/{membership}/toggle', [CompanyWorkspaceController::class, 'toggleMemberStatus'])->name('team.toggle');

        Route::get('/subscription', [CompanyWorkspaceController::class, 'subscription'])->name('subscription.index');
        Route::post('/subscription/change', [CompanyWorkspaceController::class, 'requestPlanChange'])
            ->middleware('throttle:sensitive-mutations')
            ->name('subscription.change');

        Route::get('/settings', [CompanyWorkspaceController::class, 'settings'])->name('settings.edit');
        Route::put('/settings', [CompanyWorkspaceController::class, 'updateSettings'])->name('settings.update');
        Route::get('/settings/export', [CompanyWorkspaceController::class, 'exportCompanyData'])
            ->middleware('throttle:report-exports')
            ->name('settings.export');

        Route::get('/verification', [CompanyVerificationController::class, 'index'])->name('verification.index');
        Route::post('/verification', [CompanyVerificationController::class, 'store'])
            ->middleware('throttle:sensitive-mutations')
            ->name('verification.store');
    });

    // Master Admin Panel (Platform Owner & Scoped Platform Roles — strictly capability-enforced on backend)
    Route::middleware('master-admin')->prefix('master-admin')->name('master-admin.')->group(function () {
        Route::get('/', [MasterAdminController::class, 'dashboard'])->name('dashboard');

        // Companies & Support Access (manage_companies)
        Route::middleware('platform-capability:manage_companies')->group(function () {
            Route::get('/companies', [MasterAdminController::class, 'companies'])->name('companies.index');
            Route::get('/companies/create', [MasterAdminController::class, 'createCompany'])->name('companies.create');
            Route::post('/companies', [MasterAdminController::class, 'storeCompany'])
                ->middleware('throttle:sensitive-mutations')
                ->name('companies.store');
            Route::get('/companies/{company}', [MasterAdminController::class, 'showCompany'])->name('companies.show');
            Route::post('/companies/{company}/status', [MasterAdminController::class, 'toggleCompanyStatus'])
                ->middleware('throttle:sensitive-mutations')
                ->name('companies.status');
            Route::post('/companies/{company}/support-enter', [MasterAdminController::class, 'enterSupportMode'])
                ->middleware('throttle:sensitive-mutations')
                ->name('companies.support-enter');

            // Company Identity Verification, Duplicate Disputes & Website Ownership Transfers
            Route::get('/verification-disputes', [MasterAdminDisputeController::class, 'index'])->name('disputes.index');
            Route::get('/verification-disputes/{claim}', [MasterAdminDisputeController::class, 'show'])->name('disputes.show');
            Route::get('/verification-disputes/{claim}/document', [MasterAdminDisputeController::class, 'downloadDocument'])->name('disputes.document');
            Route::post('/verification-disputes/{claim}/request-evidence', [MasterAdminDisputeController::class, 'requestEvidence'])
                ->middleware('throttle:sensitive-mutations')
                ->name('disputes.request-evidence');
            Route::post('/verification-disputes/{claim}/approve', [MasterAdminDisputeController::class, 'approve'])
                ->middleware('throttle:sensitive-mutations')
                ->name('disputes.approve');
            Route::post('/verification-disputes/{claim}/reject', [MasterAdminDisputeController::class, 'reject'])
                ->middleware('throttle:sensitive-mutations')
                ->name('disputes.reject');
            Route::post('/verification-disputes/{claim}/suspend-workspace', [MasterAdminDisputeController::class, 'suspendWorkspace'])
                ->middleware('throttle:sensitive-mutations')
                ->name('disputes.suspend-workspace');
            Route::post('/verification-disputes/{claim}/transfer-ownership', [MasterAdminDisputeController::class, 'transferOwnership'])
                ->middleware('throttle:sensitive-mutations')
                ->name('disputes.transfer-ownership');
        });

        // Commercial: Subscriptions, Plans, Add-ons & Billing
        Route::middleware('platform-capability:manage_subscriptions,manage_billing')->group(function () {
            Route::post('/companies/{company}/plan', [MasterAdminController::class, 'assignCompanyPlan'])
                ->middleware('throttle:sensitive-mutations')
                ->name('companies.plan');
            Route::post('/companies/{company}/add-ons', [MasterAdminController::class, 'assignCompanyAddOn'])
                ->middleware('throttle:sensitive-mutations')
                ->name('companies.add-ons');
            Route::post('/companies/{company}/payments', [MasterAdminController::class, 'recordManualPayment'])
                ->middleware('throttle:sensitive-mutations')
                ->name('companies.payments');
            Route::get('/billing', [MasterAdminCommercialController::class, 'billing'])->name('billing.index');
        });

        Route::middleware('platform-capability:manage_pricing')->group(function () {
            Route::get('/plans', [MasterAdminCommercialController::class, 'plans'])->name('plans.index');
            Route::get('/plans/create', [MasterAdminCommercialController::class, 'createPlan'])->name('plans.create');
            Route::post('/plans', [MasterAdminCommercialController::class, 'storePlan'])
                ->middleware('throttle:sensitive-mutations')
                ->name('plans.store');
            Route::get('/plans/{plan}/edit', [MasterAdminCommercialController::class, 'editPlan'])->name('plans.edit');
            Route::put('/plans/{plan}', [MasterAdminCommercialController::class, 'updatePlan'])->name('plans.update');
            Route::post('/plans/{plan}/duplicate', [MasterAdminCommercialController::class, 'duplicatePlan'])->name('plans.duplicate');
            Route::patch('/plans/{plan}/toggle', [MasterAdminCommercialController::class, 'togglePlanStatus'])->name('plans.toggle');
            Route::post('/plans/{plan}/archive', [MasterAdminCommercialController::class, 'archivePlan'])->name('plans.archive');
            Route::get('/add-ons/create', [MasterAdminCommercialController::class, 'createAddOn'])->name('add-ons.create');
            Route::post('/add-ons', [MasterAdminCommercialController::class, 'storeAddOn'])->name('add-ons.store');
            Route::get('/add-ons/{addOn}/edit', [MasterAdminCommercialController::class, 'editAddOn'])->name('add-ons.edit');
            Route::put('/add-ons/{addOn}', [MasterAdminCommercialController::class, 'updateAddOn'])->name('add-ons.update');
            Route::post('/add-ons/{addOn}/duplicate', [MasterAdminCommercialController::class, 'duplicateAddOn'])->name('add-ons.duplicate');
            Route::patch('/add-ons/{addOn}/toggle', [MasterAdminCommercialController::class, 'toggleAddOnStatus'])->name('add-ons.toggle');
            Route::post('/add-ons/{addOn}/archive', [MasterAdminCommercialController::class, 'archiveAddOn'])->name('add-ons.archive');
        });

        // Master Admin — Internal Workspace Access, Directory & Account Recovery (manage_users)
        Route::middleware('platform-capability:manage_users')->group(function () {
            Route::get('/internal-workspace', [MasterAdminInternalWorkspaceController::class, 'index'])->name('internal-workspace.index');
            Route::post('/internal-workspace/provision', [MasterAdminInternalWorkspaceController::class, 'provision'])
                ->middleware('throttle:sensitive-mutations')
                ->name('internal-workspace.provision');
            Route::post('/internal-workspace/open', [MasterAdminInternalWorkspaceController::class, 'openWorkspace'])
                ->middleware('throttle:sensitive-mutations')
                ->name('internal-workspace.open');
            Route::post('/internal-workspace/users/{user}/password-reset', [MasterAdminInternalWorkspaceController::class, 'sendPasswordReset'])
                ->middleware('throttle:otp-requests')
                ->name('internal-workspace.users.password-reset');
            Route::post('/internal-workspace/users/{user}/resend-verification', [MasterAdminInternalWorkspaceController::class, 'resendVerification'])
                ->middleware('throttle:otp-requests')
                ->name('internal-workspace.users.resend-verification');
            Route::post('/internal-workspace/users/{user}/recovery', [MasterAdminInternalWorkspaceController::class, 'initiateRecovery'])
                ->middleware('throttle:sensitive-mutations')
                ->name('internal-workspace.users.recovery');
            Route::post('/internal-workspace/recoveries/{recovery}/resolve', [MasterAdminInternalWorkspaceController::class, 'resolveRecovery'])
                ->middleware('throttle:sensitive-mutations')
                ->name('internal-workspace.recoveries.resolve');
            Route::get('/directory', [MasterAdminController::class, 'directory'])->name('directory.index');
        });

        // Platform Integrations: Email, Google, SERP, Free Discovery (manage_integrations)
        Route::middleware('platform-capability:manage_integrations')->group(function () {
            Route::get('/email-provider', [MasterAdminIntegrationController::class, 'emailProvider'])->name('email-provider.index');
            Route::put('/email-provider', [MasterAdminIntegrationController::class, 'updateEmailProvider'])
                ->middleware('throttle:sensitive-mutations')
                ->name('email-provider.update');
            Route::post('/email-provider/test-connection', [MasterAdminIntegrationController::class, 'testEmailConnection'])
                ->middleware('throttle:sensitive-mutations')
                ->name('email-provider.test-connection');
            Route::post('/email-provider/test-send', [MasterAdminIntegrationController::class, 'sendTestEmail'])
                ->middleware('throttle:sensitive-mutations')
                ->name('email-provider.test-send');

            Route::get('/google-integration', [MasterAdminIntegrationController::class, 'googleIntegration'])->name('google-integration.index');
            Route::put('/google-integration', [MasterAdminIntegrationController::class, 'updateGoogleIntegration'])
                ->middleware('throttle:sensitive-mutations')
                ->name('google-integration.update');

            Route::get('/serp-provider', [MasterAdminIntegrationController::class, 'serpProvider'])->name('serp-provider.index');
            Route::put('/serp-provider', [MasterAdminIntegrationController::class, 'updateSerpProvider'])
                ->middleware('throttle:sensitive-mutations')
                ->name('serp-provider.update');
            Route::post('/serp-provider/test', [MasterAdminIntegrationController::class, 'testSerpProvider'])
                ->middleware('throttle:sensitive-mutations')
                ->name('serp-provider.test');
            Route::middleware('throttle:sensitive-mutations')->prefix('serp-providers')->name('serp-providers.')->group(function () {
                Route::put('/free-discovery', [MasterAdminSerpProviderController::class, 'updateFreeDiscovery'])->name('free-discovery.update');
                Route::post('/free-discovery/test', [MasterAdminSerpProviderController::class, 'testFreeDiscovery'])->name('free-discovery.test');
                Route::post('/', [MasterAdminSerpProviderController::class, 'store'])->name('store');
                Route::put('/{serpProvider}', [MasterAdminSerpProviderController::class, 'update'])->name('update');
                Route::post('/{serpProvider}/test', [MasterAdminSerpProviderController::class, 'test'])->name('test');
                Route::post('/{serpProvider}/default', [MasterAdminSerpProviderController::class, 'setDefault'])->name('default');
                Route::patch('/{serpProvider}/toggle', [MasterAdminSerpProviderController::class, 'toggle'])->name('toggle');
                Route::delete('/{serpProvider}/credentials', [MasterAdminSerpProviderController::class, 'clearCredentials'])->name('credentials.clear');
                Route::delete('/{serpProvider}', [MasterAdminSerpProviderController::class, 'destroy'])->name('destroy');
            });
        });

        // Customer Support & CRM Leads
        Route::middleware('platform-capability:manage_support')->group(function () {
            Route::get('/tickets', [MasterAdminOperationsController::class, 'tickets'])->name('tickets.index');
            Route::get('/tickets/{ticket}', [MasterAdminOperationsController::class, 'showTicket'])->name('tickets.show');
            Route::patch('/tickets/{ticket}', [MasterAdminOperationsController::class, 'updateTicket'])
                ->middleware('throttle:sensitive-mutations')
                ->name('tickets.update');
            Route::post('/tickets/{ticket}/messages', [MasterAdminOperationsController::class, 'addTicketMessage'])
                ->middleware('throttle:sensitive-mutations')
                ->name('tickets.messages.store');
        });

        Route::middleware('platform-capability:leads')->group(function () {
            Route::get('/leads', [MasterAdminOperationsController::class, 'leads'])->name('leads.index');
            Route::patch('/leads/{lead}', [MasterAdminOperationsController::class, 'updateLead'])
                ->middleware('throttle:sensitive-mutations')
                ->name('leads.update');
        });

        // Security, Anti-Abuse & Audit Logs
        Route::middleware('platform-capability:manage_security')->group(function () {
            Route::get('/abuse-events', [MasterAdminOperationsController::class, 'abuseEvents'])->name('abuse.index');
            Route::post('/abuse-events/{event}/review', [MasterAdminOperationsController::class, 'reviewAbuseEvent'])
                ->middleware('throttle:sensitive-mutations')
                ->name('abuse.review');
            Route::get('/audit-logs', [MasterAdminController::class, 'auditLogs'])->name('audit-logs.index');
        });

        Route::put('/trial-settings', [MasterAdminOperationsController::class, 'updateTrialSettings'])
            ->middleware(['platform-capability:manage_billing,manage_pricing', 'throttle:sensitive-mutations'])
            ->name('trial-settings.update');

        // Platform Settings & System Health
        Route::middleware('platform-capability:manage_platform_settings')->group(function () {
            Route::get('/platform', [MasterAdminController::class, 'platform'])->name('platform.index');
            Route::put('/platform/audit-settings', [MasterAdminController::class, 'updateAuditOperationalSettings'])
                ->middleware('throttle:sensitive-mutations')
                ->name('platform.audit-settings.update');
        });

        Route::get('/system', [MasterAdminController::class, 'system'])
            ->middleware('platform-capability:view_system_health')
            ->name('system.index');

        // Own Master Admin Account, MFA (TOTP) & Active Sessions (accessible to any active Master Admin)
        Route::get('/account', [MasterAdminController::class, 'account'])->name('account.index');
        Route::post('/account/mfa/setup', [MasterAdminSecurityController::class, 'initiateMfaSetup'])
            ->middleware('throttle:sensitive-mutations')
            ->name('account.mfa.setup');
        Route::post('/account/mfa/enable', [MasterAdminSecurityController::class, 'enableMfa'])
            ->middleware('throttle:sensitive-mutations')
            ->name('account.mfa.enable');
        Route::post('/account/mfa/disable', [MasterAdminSecurityController::class, 'disableMfa'])
            ->middleware('throttle:sensitive-mutations')
            ->name('account.mfa.disable');
        Route::delete('/account/sessions/{sessionId}', [MasterAdminSecurityController::class, 'revokeSession'])
            ->middleware('throttle:sensitive-mutations')
            ->name('account.sessions.revoke');

        // Explicit Support Session Exit (always permitted for active Master Admin)
        Route::post('/support-exit', [MasterAdminController::class, 'exitSupportMode'])
            ->name('support-exit');
    });

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/seo-analysis', [SeoAnalysisController::class, 'index'])->name('seo-analysis.index');
    Route::get('/competitors', [CompetitorIntelligenceController::class, 'index'])->name('competitors.index');
    Route::post('/competitors/discover', [CompetitorIntelligenceController::class, 'discover'])
        ->middleware('throttle:sensitive-mutations')
        ->name('competitors.discover');
    Route::post('/competitors', [CompetitorIntelligenceController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('competitors.store');
    Route::post('/competitors/toggle-domain', [CompetitorIntelligenceController::class, 'toggleDomainStatus'])
        ->middleware('throttle:sensitive-mutations')
        ->name('competitors.toggle-domain');
    Route::get('/competitors/{website}', [CompetitorIntelligenceController::class, 'show'])->name('competitors.show');
    Route::post('/competitors/{website}/toggle-exclusion', [CompetitorIntelligenceController::class, 'toggleExclusion'])
        ->middleware('throttle:sensitive-mutations')
        ->name('competitors.toggle-exclusion');
    Route::put('/competitors/{website}', [CompetitorIntelligenceController::class, 'update'])
        ->middleware('throttle:sensitive-mutations')
        ->name('competitors.update');
    Route::delete('/competitors/{website}', [CompetitorIntelligenceController::class, 'destroy'])
        ->middleware('throttle:sensitive-mutations')
        ->name('competitors.destroy');
    Route::post('/competitors/{website}/crawl', [CompetitorIntelligenceController::class, 'crawl'])
        ->middleware('throttle:sensitive-mutations')
        ->name('competitors.crawl');
    Route::get('/competitors/{website}/compare', [CompetitorIntelligenceController::class, 'compare'])->name('competitors.compare');
    Route::get('/competitors/{website}/export', [CompetitorIntelligenceController::class, 'export'])
        ->middleware('throttle:report-exports')
        ->name('competitors.export');
    Route::get('/seo-tools', [SeoToolsController::class, 'index'])->name('seo-tools.index');
    Route::get('/monitoring', [MonitoringController::class, 'index'])->name('monitoring.index');
    Route::get('/jobs/status', [JobStatusController::class, 'index'])->name('jobs.status');

    // Website Connections (multi-website + multi-company authorization enforced in controller/service)
    Route::get('/websites', [WebsiteConnectionController::class, 'index'])->name('websites.index');
    Route::get('/websites/create', [WebsiteConnectionController::class, 'create'])->name('websites.create');
    Route::post('/websites/switch', [WebsiteConnectionController::class, 'switch'])->name('websites.switch');
    Route::get('/websites/{website}', [WebsiteConnectionController::class, 'show'])->name('websites.show');
    Route::get('/websites/{website}/verification-file', [WebsiteConnectionController::class, 'downloadVerificationFile'])
        ->name('websites.verification-file');
    Route::post('/websites', [WebsiteConnectionController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.store');
    Route::put('/websites/{website}', [WebsiteConnectionController::class, 'update'])->name('websites.update');
    Route::post('/websites/{website}/verification-code', [WebsiteConnectionController::class, 'saveVerificationCode'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.verification-code');
    Route::post('/websites/{website}/verify', [WebsiteConnectionController::class, 'verify'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.verify');
    Route::post('/websites/{website}/sync', [WebsiteConnectionController::class, 'sync'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.sync');
    Route::post('/websites/{website}/finish-setup', [WebsiteConnectionController::class, 'finishSetup'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.finish-setup');
    Route::post('/websites/{website}/connect-service-account', [WebsiteConnectionController::class, 'connectServiceAccount'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.connect-service-account');
    Route::post('/websites/{website}/gsc-csv/preview', [WebsiteConnectionController::class, 'previewGscCsv'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.gsc-csv.preview');
    Route::post('/websites/{website}/gsc-csv/import', [WebsiteConnectionController::class, 'confirmGscCsvImport'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.gsc-csv.import');
    Route::post('/websites/{website}/gsc-property', [WebsiteConnectionController::class, 'mapGscProperty'])
        ->name('websites.gsc-property');
    Route::post('/websites/{website}/disconnect-gsc', [WebsiteConnectionController::class, 'disconnectGsc'])
        ->name('websites.disconnect-gsc');
    Route::delete('/websites/{website}', [WebsiteConnectionController::class, 'destroy'])->name('websites.destroy');

    // One-Click Google OAuth & Website Search Console Wizard (authorized via GscConnectionPolicy + WebsiteAccessService)
    Route::get('/google/connect', [GoogleConnectionController::class, 'connect'])
        ->middleware('throttle:sensitive-mutations')
        ->name('google.connect');
    Route::get('/google/callback', [GoogleConnectionController::class, 'callback'])->name('google.callback');
    Route::get('/websites/{website}/google/wizard', [WebsiteGoogleWizardController::class, 'show'])
        ->name('websites.google.wizard');
    Route::post('/websites/{website}/google/connect-property', [WebsiteGoogleWizardController::class, 'connectProperty'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.google.connect-property');
    Route::post('/websites/{website}/google/test', [WebsiteGoogleWizardController::class, 'test'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.google.test');
    Route::post('/websites/{website}/google/sync', [WebsiteGoogleWizardController::class, 'sync'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.google.sync');
    Route::post('/websites/{website}/google/disconnect', [WebsiteGoogleWizardController::class, 'disconnect'])
        ->middleware('throttle:sensitive-mutations')
        ->name('websites.google.disconnect');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:sensitive-mutations')
        ->name('profile.password.update');
    Route::patch('/profile/marketing-consent', [ProfileController::class, 'updateMarketingConsent'])
        ->middleware('throttle:sensitive-mutations')
        ->name('profile.marketing-consent.update');

    // Customer Support Ticketing (strictly isolated to active company; internal staff notes hidden)
    Route::get('/support-tickets', [SupportTicketController::class, 'index'])->name('support-tickets.index');
    Route::post('/support-tickets', [SupportTicketController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('support-tickets.store');
    Route::get('/support-tickets/{ticket}', [SupportTicketController::class, 'show'])->name('support-tickets.show');
    Route::post('/support-tickets/{ticket}/reply', [SupportTicketController::class, 'reply'])
        ->middleware('throttle:sensitive-mutations')
        ->name('support-tickets.reply');

    // Article Management & Imports (authorization enforced via ArticlePolicy)
    Route::get('/articles', [ArticleController::class, 'index'])->name('articles.index');
    Route::get('/articles/search', ArticleSearchController::class)
        ->middleware('throttle:60,1')
        ->name('articles.search');
    Route::get('/articles/create', [ArticleController::class, 'create'])->name('articles.create');
    Route::post('/articles', [ArticleController::class, 'store'])->name('articles.store');
    Route::post('/articles/import/csv', [ArticleController::class, 'importCsv'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.import.csv');
    Route::post('/articles/import/sitemap', [ArticleController::class, 'importSitemap'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.import.sitemap');
    Route::post('/articles/sync-wordpress-posts', [ArticleController::class, 'syncWordPressPosts'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.sync-wordpress-posts');
    Route::post('/articles/backfill-titles', [ArticleController::class, 'backfillTitles'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.backfill-titles');
    Route::post('/articles/sync-yoast-keywords', [ArticleController::class, 'syncYoastKeywords'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.sync-yoast-keywords');
    Route::get('/articles/{article}', [ArticleController::class, 'show'])->name('articles.show');
    Route::get('/articles/{article}/edit', [ArticleController::class, 'edit'])->name('articles.edit');
    Route::put('/articles/{article}', [ArticleController::class, 'update'])->name('articles.update');
    Route::patch('/articles/{article}/focus-keyword', [ArticleController::class, 'updateFocusKeyword'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.focus-keyword.update');
    Route::post('/articles/{article}/sync-yoast-keyword', [ArticleController::class, 'syncYoastKeyword'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.sync-yoast-keyword');
    Route::delete('/articles/{article}', [ArticleController::class, 'destroy'])->name('articles.destroy');

    // SEO Audits & Snapshots
    Route::post('/articles/{article}/audits', [AuditController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.audits.store');
    Route::get('/audits', [AuditController::class, 'index'])->name('audits.index');
    Route::get('/audits/compare', [AuditController::class, 'compare'])->name('audits.compare');
    Route::get('/audits/{audit}/status', [AuditController::class, 'status'])->name('audits.status');
    Route::get('/audits/{audit}', [AuditController::class, 'show'])->name('audits.show');

    // SEO Issues Workflow & Improvement Tracking (Before/After Validate Fix)
    Route::get('/seo-issues', [SeoIssueController::class, 'index'])->name('seo-issues.index');
    Route::get('/seo-issues/{issue}', [SeoIssueController::class, 'show'])->name('seo-issues.show');
    Route::patch('/seo-issues/{issue}', [SeoIssueController::class, 'update'])->name('seo-issues.update');
    Route::post('/articles/{article}/improvements', [SeoImprovementController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.improvements.store');
    Route::post('/improvements/{improvementLog}/validate-fix', [SeoImprovementController::class, 'validateFix'])
        ->middleware('throttle:sensitive-mutations')
        ->name('improvements.validate-fix');

    // GSC Performance & Sync
    Route::get('/performance', [GscPerformanceController::class, 'index'])->name('performance.index');
    Route::post('/google/sync', [GscPerformanceController::class, 'sync'])
        ->middleware('throttle:sensitive-mutations')
        ->name('google.sync');
    Route::get('/google/sync-runs', [GscPerformanceController::class, 'syncRuns'])->name('google.sync-runs.index');
    Route::get('/google/sync-runs/{syncRun}/status', [GscPerformanceController::class, 'syncRunStatus'])->name('google.sync-runs.status');

    // Keyword Inventory (multi-website isolated keyword hub)
    Route::get('/keyword-inventory', [KeywordInventoryController::class, 'index'])->name('keyword-inventory.index');
    Route::get('/keyword-inventory/search', [KeywordInventoryController::class, 'search'])
        ->middleware('throttle:60,1')
        ->name('keyword-inventory.search');
    Route::post('/keyword-inventory', [KeywordInventoryController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keyword-inventory.store');
    Route::post('/keyword-inventory/sync', [KeywordInventoryController::class, 'sync'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keyword-inventory.sync');
    Route::get('/keyword-inventory/{keywordItem}', [KeywordInventoryController::class, 'show'])->name('keyword-inventory.show');
    Route::patch('/keyword-inventory/{keywordItem}', [KeywordInventoryController::class, 'update'])->name('keyword-inventory.update');
    Route::post('/keyword-inventory/{keywordItem}/competitors', [KeywordInventoryController::class, 'storeCompetitor'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keyword-inventory.competitors.store');
    Route::patch('/keyword-inventory/{keywordItem}/competitors/{competitor}', [KeywordInventoryController::class, 'updateCompetitor'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keyword-inventory.competitors.update');
    Route::delete('/keyword-inventory/{keywordItem}/competitors/{competitor}', [KeywordInventoryController::class, 'destroyCompetitor'])
        ->name('keyword-inventory.competitors.destroy');
    Route::post('/keyword-inventory/{keywordItem}/serp/refresh', [KeywordInventoryController::class, 'refreshSerp'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keyword-inventory.serp.refresh');
    Route::post('/keyword-inventory/{keywordItem}/serp/import', [KeywordInventoryController::class, 'importManualSerp'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keyword-inventory.serp.import');
    Route::patch('/keyword-inventory/{keywordItem}/serp-results/{result}', [KeywordInventoryController::class, 'updateSerpResult'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keyword-inventory.serp-results.update');
    Route::post('/keyword-inventory/{keywordItem}/compare', [KeywordInventoryController::class, 'comparePages'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keyword-inventory.compare.store');
    Route::get('/keyword-inventory/{keywordItem}/compare/{comparison}', [KeywordInventoryController::class, 'showComparison'])
        ->name('keyword-inventory.compare.show');
    Route::post('/keyword-inventory/{keywordItem}/compare/{comparison}/ai', [KeywordInventoryController::class, 'generateComparisonAi'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keyword-inventory.compare.ai');
    Route::get('/keyword-inventory/{keywordItem}/compare/{comparison}/export', [KeywordInventoryController::class, 'exportComparison'])
        ->middleware('throttle:report-exports')
        ->name('keyword-inventory.compare.export');

    // Keyword Monitor (GSC-Only Website/Query Performance — temporarily disabled via feature flag)
    Route::middleware('feature:keyword_monitor')->group(function () {
        Route::get('/keywords', [KeywordMonitorController::class, 'index'])->name('keywords.index');
        Route::post('/keywords/sync', [KeywordMonitorController::class, 'sync'])
            ->middleware('throttle:sensitive-mutations')
            ->name('keywords.sync');
        Route::get('/keywords/sync/{syncHistory}/status', [KeywordMonitorController::class, 'syncStatus'])
            ->name('keywords.sync.status');
        Route::get('/keywords/{queryHash}', [KeywordMonitorController::class, 'show'])->name('keywords.show');
    });

    // Article Performance (GSC-Only Query + Page URL Performance — temporarily disabled via feature flag)
    Route::middleware('feature:article_performance')->group(function () {
        Route::get('/article-performance', [ArticlePerformanceController::class, 'index'])->name('article-performance.index');
        Route::post('/article-performance/sync', [ArticlePerformanceController::class, 'sync'])
            ->middleware('throttle:sensitive-mutations')
            ->name('article-performance.sync');
        Route::get('/article-performance/sync/{syncHistory}/status', [ArticlePerformanceController::class, 'syncStatus'])
            ->name('article-performance.sync.status');
        Route::get('/article-performance/{queryHash}', [ArticlePerformanceController::class, 'show'])->name('article-performance.show');

        // Deactivated legacy SERP Ranking / Manage Keywords routes redirect safely when Article Performance is enabled
        Route::redirect('/serp-ranking', '/article-performance', 302);
        Route::redirect('/manage-keywords', '/article-performance', 302);
    });

    // Ranking Monitor (Beta — admin-toggleable without deleting historical data)
    Route::middleware('ranking-beta')->group(function () {
        Route::get('/ranking-monitor', [RankingMonitorController::class, 'index'])->name('ranking-monitor.index');
        Route::post('/ranking-monitor/check-article', [RankingMonitorController::class, 'checkArticle'])
            ->middleware('throttle:sensitive-mutations')
            ->name('ranking-monitor.check-article');
        Route::post('/ranking-monitor/keywords', [RankingMonitorController::class, 'store'])
            ->middleware('throttle:sensitive-mutations')
            ->name('ranking-monitor.keywords.store');
        Route::get('/ranking-monitor/keywords/{managedKeyword}', [RankingMonitorController::class, 'show'])->name('ranking-monitor.show');
        Route::put('/ranking-monitor/keywords/{managedKeyword}', [RankingMonitorController::class, 'update'])
            ->middleware('throttle:sensitive-mutations')
            ->name('ranking-monitor.keywords.update');
        Route::delete('/ranking-monitor/keywords/{managedKeyword}', [RankingMonitorController::class, 'destroy'])
            ->middleware('throttle:sensitive-mutations')
            ->name('ranking-monitor.keywords.destroy');
        Route::post('/ranking-monitor/keywords/{managedKeyword}/check', [RankingMonitorController::class, 'check'])
            ->middleware('throttle:sensitive-mutations')
            ->name('ranking-monitor.keywords.check');
    });

    // Reports & Export (PDF / Excel)
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf'])
        ->middleware('throttle:report-exports')
        ->name('reports.export.pdf');
    Route::get('/reports/export/excel', [ReportController::class, 'exportExcel'])
        ->middleware('throttle:report-exports')
        ->name('reports.export.excel');

    // AI SEO Assistant & Personal AI Usage / Credits (temporarily disabled via feature flag)
    Route::middleware('feature:ai_assistant')->group(function () {
        Route::get('/ai-seo-assistant', [AiSeoAssistantController::class, 'index'])->name('ai.assistant.index');
        Route::post('/ai-seo-assistant/analyze', [AiSeoAssistantController::class, 'analyze'])
            ->middleware('throttle:sensitive-mutations')
            ->name('ai.assistant.analyze');
        Route::get('/ai-seo-assistant/analyses/{analysis}', [AiSeoAssistantController::class, 'show'])->name('ai.assistant.show');
        Route::get('/ai-usage', [AiUsageController::class, 'index'])->name('ai.usage.index');
    });

    // Legacy Global Platform Administration routes — strictly locked to Master Admin + granular capabilities
    // (Prevents non-Master Admin `role=admin` or Company Admin from ever accessing cross-tenant data or global controls)
    Route::middleware('master-admin')->group(function () {
        Route::middleware(['feature:ai_assistant', 'platform-capability:manage_integrations'])->group(function () {
            Route::get('/ai-usage/admin', [AiUsageController::class, 'admin'])->name('ai.usage.admin');
            Route::put('/ai-usage/admin/settings', [AiUsageController::class, 'updateSettings'])->name('ai.usage.admin.settings');
            Route::put('/ai-usage/admin/users/{user}/quota', [AiUsageController::class, 'updateUserQuota'])->name('ai.usage.admin.user-quota');
        });

        Route::middleware('platform-capability:manage_integrations')->group(function () {
            Route::get('/google/connection', [GoogleConnectionController::class, 'show'])->name('google.connection.show');
            Route::post('/google/service-account', [GoogleConnectionController::class, 'updateServiceAccount'])
                ->middleware('throttle:sensitive-mutations')
                ->name('google.service-account.update');
            Route::post('/google/service-account/test', [GoogleConnectionController::class, 'testServiceAccount'])
                ->middleware('throttle:sensitive-mutations')
                ->name('google.service-account.test');
            Route::delete('/google/service-account', [GoogleConnectionController::class, 'clearServiceAccount'])
                ->middleware('throttle:sensitive-mutations')
                ->name('google.service-account.clear');
            Route::post('/google/properties', [GoogleConnectionController::class, 'selectProperty'])->name('google.properties.select');
            Route::post('/google/test', [GoogleConnectionController::class, 'test'])
                ->middleware('throttle:sensitive-mutations')
                ->name('google.test');
            Route::post('/google/disconnect', [GoogleConnectionController::class, 'disconnect'])->name('google.disconnect');
        });

        Route::middleware('platform-capability:view_system_health')->group(function () {
            Route::get('/operations', [OperationsMonitorController::class, 'index'])->name('operations.index');
            Route::post('/operations/failed-jobs/{uuid}/retry', [OperationsMonitorController::class, 'retryFailedJob'])->name('operations.failed-jobs.retry');
            Route::delete('/operations/failed-jobs/{uuid}', [OperationsMonitorController::class, 'forgetFailedJob'])->name('operations.failed-jobs.forget');
        });

        Route::middleware('platform-capability:manage_platform_settings')->group(function () {
            Route::get('/admin/data-management', [AdminDataManagementController::class, 'index'])->name('admin.data-management.index');
            Route::post('/admin/data-management/reset', [AdminDataManagementController::class, 'reset'])
                ->middleware('throttle:sensitive-mutations')
                ->name('admin.data-management.reset');

            Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
            Route::put('/settings/maintenance', [SettingController::class, 'updateMaintenance'])
                ->middleware('throttle:sensitive-mutations')
                ->name('settings.maintenance.update');
            Route::put('/settings/ranking-beta', [SettingController::class, 'updateRankingBeta'])
                ->middleware('throttle:sensitive-mutations')
                ->name('settings.ranking-beta.update');
        });

        Route::middleware('platform-capability:manage_subscriptions,manage_pricing')->group(function () {
            Route::get('/admin/subscriptions', [AdminSubscriptionController::class, 'index'])->name('admin.subscriptions.index');
            Route::put('/admin/subscriptions/settings', [AdminSubscriptionController::class, 'updateSettings'])->name('admin.subscriptions.settings.update');
            Route::post('/admin/subscriptions/plans', [AdminSubscriptionController::class, 'storePlan'])->name('admin.subscriptions.plans.store');
            Route::patch('/admin/subscriptions/plans/{plan}/toggle', [AdminSubscriptionController::class, 'togglePlan'])->name('admin.subscriptions.plans.toggle');
            Route::post('/admin/subscriptions/assign', [AdminSubscriptionController::class, 'assign'])->name('admin.subscriptions.assign');
        });

        Route::middleware('platform-capability:manage_users')->group(function () {
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::patch('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
        });
    });
});
