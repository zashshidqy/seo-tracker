# MASTER ADMIN OPERATIONS GUIDE — SEO TRACKER

**Tanggal Evaluasi:** 31 Desember 2026

## Peta Control Plane (`/master-admin/*`)
1. **Overview:** Dashboard metrik platform (`/master-admin`), Internal Workspace & Account Recovery (`/master-admin/internal-workspace`).
2. **Tenants & Commercial:** Companies (`/master-admin/companies`), Plans & Add-ons (`/master-admin/plans`), Billing & Invoices (`/master-admin/billing`), Customer Leads CRM (`/master-admin/leads`), Verification & Disputes (`/master-admin/verification-disputes`), Users & Websites Directory (`/master-admin/directory`).
3. **Customer Support:** Support Tickets (`/master-admin/tickets`) dengan lifecycle `open → assigned → in_progress → waiting_customer → resolved → closed`, SLA otomatis berdasar prioritas, serta **Internal Notes** yang dijamin tersembunyi dari tampilan pelanggan.
4. **Trial & Anti-Abuse:** Konfigurasi Trial/Grace/Retensi & Review IP Abuse Events (`/master-admin/abuse-events`).
5. **Integrations & System:** Google Integration (`/master-admin/google-integration`), SERP Providers & Free Discovery (`/master-admin/serp-provider`), Email Configuration (`/master-admin/email-provider`), Platform Settings (`/master-admin/platform`), System Health (`/master-admin/system`), Audit Logs (`/master-admin/audit-logs`).

## Least-Privilege Platform Roles (`users.platform_role`)
- `platform_admin`: Akses penuh seluruh Master Admin Console.
- `support_agent`: Akses Support Tickets & Customer Leads.
- `billing_support`: Akses Support Tickets, Billing, Trial Settings, & Customer Leads.
- `technical_support`: Akses Support Tickets, Integrations, System Health, & Abuse Events.
