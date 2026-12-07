# AGENTS.md — Instructions for AI Coding Agents

## Project identity

You are implementing **SEO TRACKER**, an internal Laravel web app for WordPress article SEO audits and Google Search Console performance monitoring.

## Authoritative documentation

Read these files before coding:
1. `00_PROJECT_OVERVIEW.md`
2. `01_PRD.md`
3. `02_SRS.md`
4. `04_ARCHITECTURE.md`
5. `05_ERD.md`
6. `06_DATABASE_DICTIONARY.md`
7. Relevant module specification (SEO, GSC, WordPress, security, UI, testing).

If a requirement is unclear or conflicts with another document, do not invent a business rule. Record the conflict and propose the smallest safe resolution.

## Stack constraints

- Laravel 13.
- PHP >= 8.3.
- Laravel Blade.
- Bootstrap 5 for structural components, overridden by custom Neobrutalism CSS.
- MySQL.
- Chart.js for charts.
- Laravel Queue and Scheduler for long-running work.
- No React/Vue/Inertia, microservices, or separate Node backend unless explicitly approved.
- No AI-generated scoring in MVP; use deterministic rules.

## Engineering rules

- Controllers stay thin.
- Use Form Requests for validation.
- Use Policies/middleware for authorization.
- Put business logic in Services/Actions.
- Use Jobs for crawling and GSC sync.
- Use database transactions when saving audit snapshots.
- Use migrations and Eloquent relationships.
- Use explicit enums/constants for status and role values.
- Use pagination for tables.
- Use environment variables for secrets.
- Keep `.env` out of version control.
- Write unit/feature tests for each feature.
- Do not rewrite unrelated code or replace working architecture without reason.

## Critical crawler security rules

- Never fetch arbitrary user-supplied URLs.
- Enforce exact allowlist host rules.
- Validate DNS resolution and reject private, loopback, link-local, multicast, reserved, unspecified and metadata IPs (IPv4 and IPv6).
- Revalidate every redirect hop.
- Limit redirects, body size, response time, ports, concurrent jobs, and request rate.
- Protect against DNS rebinding by ensuring the actual connection destination is validated/pinned where supported.
- Respect robots.txt and do not bypass login/WAF/access control.
- Safely parse XML; disable external entities/DTD.
- Only parse expected content types.
- Never log response bodies wholesale or secrets.

## GSC rules

- Use OAuth 2.0, never ask for a Google password.
- Use `webmasters.readonly` scope for read-only integration.
- Validate OAuth state.
- Keep tokens server-side and encrypted.
- Use property URL exactly as returned by Sites API.
- Use Search Analytics `type`; do not use deprecated `searchType`.
- Preserve date range, report type, dimension schema, data state, and filters.
- Paginate with `startRow` where needed.
- Upsert with a stable logical key; repeated sync must be idempotent.
- Do not assume Search Analytics API returns every possible row.
- Do not aggregate CTR by simple average; derive from total clicks / total impressions.
- Never sum average position.

## SEO score rules

- SEO Score is a custom internal score, not a Google score or ranking prediction.
- Save scoring version and coverage.
- `not_applicable` and `error` are not `fail`.
- A low-coverage score must be marked provisional/partial.
- Keyword checks require a manually supplied focus keyword.
- Avoid claiming word count, keyword density, URL length, or number of H1 tags alone determines ranking.
- Do not change historical audit snapshots when rules change.

## UI rules

- Use clean Neobrutalism: off-white background, black 2px borders, hard shadows, small radius, yellow accent, restrained lime/blue.
- No glassmorphism, excessive gradients, excessive animation, or fake production metrics.
- Every data screen needs loading, empty, error, and partial state where relevant.
- Use semantic HTML and accessible focus states.
- Keep responsive behavior for desktop/tablet/mobile.

## Workflow

For each task:
1. State the exact files and behavior to change.
2. Inspect relevant existing code before editing.
3. Implement the smallest coherent change.
4. Add/update tests.
5. Run relevant tests, formatter, static checks, and build if configured.
6. Report changed files, commands run, results, known limitations, and next task.
7. Do not claim tests passed unless they were actually executed.

## Prohibited shortcuts

- Do not hardcode domain, credentials, OAuth tokens, or production data.
- Do not create fake successful GSC responses in production code.
- Do not silently turn missing GSC data into zero.
- Do not expose token values in Blade/JavaScript.
- Do not bypass robots.txt or security controls.
- Do not put all business logic in one controller.
- Do not install unnecessary dependencies.
- Do not delete user data or migrations to make tests pass.

## Required final report for every task

```text
Task:
Implementation summary:
Files changed:
Database changes:
Tests executed:
Test results:
Security considerations:
Known limitations:
Next recommended task:
```
