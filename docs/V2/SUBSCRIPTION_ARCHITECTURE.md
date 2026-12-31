# SEO TRACKER V2 — Subscription & Trial Architecture

- **Single Source of Truth:** `CompanyEntitlementService` + `SubscriptionSettingsService` + `subscription_plans` + `add_ons` (database-driven, editable via `MasterAdminCommercialController` & `MasterAdminOperationsController` without code changes).
- **V2 Trial Defaults (Aligned in DB & Code):**
  - Duration: **7 days** (configurable 1–90 days)
  - Website Limit: **1**
  - Canonical Article Limit: **10** (counted by `DISTINCT normalized_url_hash`)
  - Grace Period: **7 days** (read-only + export allowed)
  - Scheduled Purge Retention: **30 days** (`TrialLifecycleService` daily `01:30` command, `DB::transaction` + `lockForUpdate()`, cancels automatically on upgrade, never touches Internal workspaces).
- **Contract Protection:** Active subscriptions store immutable `plan_snapshot` JSON so future pricing/quota edits never alter running customer contracts.
- **Billing Honesty:** `PaymentGatewayInterface` remains bound to `NullPaymentGateway`. Paid plans (`starter`, `growth`, `business`, `enterprise`) and 8 add-ons remain `draft` at `IDR 0` until Master Admin sets prices and activates them. Manual invoice/payment verification is fully functional; automated online checkout is **Not Implemented** pending payment gateway selection (Midtrans/Xendit) and signed webhook verification.
