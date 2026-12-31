# SEO TRACKER V2 — User Flows

## 1. Commercial Registration & Email Verification
1. User submits `/register`: Name, Company (optional), Work Email, Mandatory E.164 Phone (validated strictly server-side, client flag removed), Password, mandatory Terms acceptance, separate optional Marketing Consent.
2. `TrialAbuseService::evaluateSignup()` scores HMAC IP + phone reuse + domain reuse + disposable email + duplicate company name without banning single shared NAT IPs permanently.
3. Account + `CustomerLead` created -> 6-digit hashed Email OTP dispatched via `EmailOtpService`.
4. User verifies OTP at `/verify-email-otp` -> enters Guided Onboarding (`/onboarding`).

## 2. Guided Onboarding & Website Setup
1. Step 1: Create Company Workspace (marks `EmailVerified`, warns non-leaking on possible duplicate name).
2. Step 2: Select Free Trial (default 7 days, max 1 website, max 10 canonical articles; Internal Plan blocked).
3. Step 3: Add first website -> domain conflict check -> redirects to Website Overview & 4-step Setup Wizard (Verification -> GSC One-Click OAuth / Service Account / CSV -> Sitemap/WP Sync).

## 3. Master Admin Authentication with MFA
1. Master Admin submits email + password at `/login`.
2. If MFA is enabled (`hasMfaEnabled()`), session stops at `/login/mfa-challenge` (user remains guest until verified).
3. User enters 6-digit RFC 6238 TOTP code or one-time recovery code (`XXXX-XXXX`) -> authenticated & logged (`master_admin.mfa_verified`) -> redirected to `/master-admin`.
