# SEO TRACKER V2 — Product & Domain Architecture

## Modular Monolith Architecture (ADR-001 & ADR-002 Reinforced)
SEO TRACKER V2 retains a **single deployable Laravel 13 Modular Monolith** with strict internal domain boundaries across 17 logical domains:
1. Identity & Authentication (`AuthenticatedSessionController`, `MasterAdminMfaChallengeController`, `RegisteredUserController`, `EmailOtpService`, `TotpService`)
2. Organization & Tenancy (`TenantContextService`, `CompanyWorkspaceController`, `CompanyIdentityProtectionService`)
3. Website Management (`WebsiteConnectionController`, `WebsiteVerificationService`, `WebsiteAccessService`)
4. SEO Crawling (`SafeHttpFetcher`, `DestinationValidator`, `IpSafetyClassifier`, `RobotsPolicyService`)
5. SEO Analysis (`SeoAuditService`, `HtmlDocumentParser`, `RuleRegistry`, `SeoScoringService`, `SeoIssueService`)
6. Article Intelligence (`ArticleController`, `OnDemandArticleAuditService`, `ArticleTitleResolver`, `WordPressPostSyncService`)
7. Keyword Intelligence (`KeywordInventoryController`, `KeywordInventoryService`, `PageComparisonService`)
8. SERP Integration (`SerpProviderRegistry`, `SerpRequestService`, `SerpSnapshotService`, `SerpDomainClassifier`)
9. Competitor Intelligence (`CompetitorIntelligenceController`, `AutonomousCompetitorDiscoveryService`, `UnifiedCompetitorAnalysisService`)
10. GSC Integration (`GoogleOAuthService`, `GoogleServiceAccountService`, `GscConnectionService`, `GscSyncService`)
11. Subscription & Billing (`MasterAdminCommercialController`, `CompanyEntitlementService`, `TrialLifecycleService`, `PaymentGatewayInterface`)
12. Usage & Entitlements (`CompanyEntitlementService`, `AiQuotaService`)
13. Customer Support (`SupportTicketController`, `MasterAdminOperationsController`)
14. Platform Administration (`MasterAdminController`, `MasterAdminCommercialController`, `MasterAdminIntegrationController`, `MasterAdminSecurityController`, `MasterAdminDisputeController`, `MasterAdminInternalWorkspaceController`, `MasterAdminSerpProviderController`)
15. Notifications (`TransactionalEmailService`, `EmailProviderConfigService`)
16. Audit & Security (`ActivityLogger`, `TrialAbuseService`, `EnsurePlatformCapability`, `EnforceSupportSessionReadOnly`)
17. Infrastructure Operations (`SystemHealthService`, `JobProgressTracker`, CI workflow, backup verification scripts)

## Key V2 Refactors Completed
- Decomposed monolithic `MasterAdminController` (1,321L -> ~530L) by extracting `MasterAdminCommercialController` and `MasterAdminIntegrationController`.
- Memoized layout View Composers per HTTP request in `AppServiceProvider` (eliminating 4x repeated layout queries per page load).
- Removed unconditional `SaasCatalogSeeder::run()` calls from HTTP controllers (`OnboardingController`, `MasterAdminController`).
