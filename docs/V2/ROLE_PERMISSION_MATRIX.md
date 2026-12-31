# SEO TRACKER V2 — Role & Permission Matrix

## Strict Two-Plane Authorization Model

### Plane 1 — Master Admin Control Plane (`is_master_admin = true` + `platform-capability`)
| Platform Role | `manage_companies` | `manage_users` | `manage_pricing` | `manage_subscriptions` / `manage_billing` | `manage_integrations` | `manage_support` | `leads` | `manage_security` | `view_system_health` | `manage_platform_settings` |
|---|---|---|---|---|---|---|---|---|---|---|
| `platform_admin` | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes |
| `support_agent` | No | No | No | No | No | **Yes** | **Yes** | No | No | No |
| `billing_support` | **Yes** | No | **Yes** | **Yes** | No | **Yes** | **Yes** | No | No | No |
| `technical_support` | **Yes** | **Yes** | No | No | **Yes** | **Yes** | No | **Yes** | **Yes** | **Yes** |

- All 75 `/master-admin/*` routes and all 7 legacy global admin routes (`/users`, `/admin/data-management`, `/admin/subscriptions`, `/operations`, `/settings`, `/google/connection`, `/ai-usage/admin`) require `master-admin` + matching `platform-capability:*` middleware (`EnsurePlatformCapability`).
- Non-Master Admin accounts (`role=admin` with `is_master_admin=false`) receive **HTTP 403** on all global platform routes.

### Plane 2 — Customer Workspace (`company_memberships.role` + Resource Policies)
| Company Role | Websites & GSC | Team & Billing | Articles & Audits | SEO Issues | Keyword & Competitor | Reports | Support Tickets | Master Admin / Global Routes |
|---|---|---|---|---|---|---|---|---|
| `company_admin` | Full (own company) | Full (own company) | Full | Full | Full | Full | Full (own company) | **403 Denied** |
| `management` | Read | None | Read | Read | Read | Full | Own company | **403 Denied** |
| `seo_staff` | Read/Sync | None | Create/Edit/Audit (no Delete) | Update | Full | Full | Own company | **403 Denied** |
| `viewer` | Read | None | Read | Read | Read | Read | Own company | **403 Denied** |
