# SEO TRACKER V2 — Design System Specification

**Visual Direction:** Premium Modern SaaS — Compact, Precise, Clean, Professional (`resources/css/design-system-v2.css`, loaded after `neobrutalism.css` + `saas-redesign.css` in `resources/css/app.css`).

## Core Tokens & Standards
- **Surface & Borders:** `--v2-bg: #f8fafc`, `--v2-surface: #ffffff`, `--v2-border: #e2e8f0`, `--v2-border-strong: #cbd5e1`, subtle shadows (`--v2-shadow-xs/sm`).
- **Semantic Palette (WCAG 2.2 AA Contrast):** Primary `#2563eb` / `#1d4ed8`, Success `#047857`, Warning `#b45309`, Danger `#b91c1c`, Ink `#0f172a` / `#334155`.
- **Rhythm & Density:** Uniform `38px` input/select/button height (`32px` compact `btn-nb-sm`), `10px` card radius, `16px` compact card padding, `tabular-nums` for all metrics, `2.25rem` right padding on native selects to prevent text/arrow collisions.
- **Anti-Overflow Rules:** `min-width: 0` on shell, flex/grid columns, and card wrappers; `overflow-wrap: anywhere` restricted to `.nb-url-cell`; `overflow-x: clip` on root document; high-contrast `2px` border checkboxes with visible focus rings.
- **Navigation & Mobile Parity:** Customer Workspace sidebar hides platform internals; Workspace mobile More sheet includes `Support Tickets`; Master Admin Console sidebar & mobile bottom sheet share full capability-gated parity across all 6 V2 groups.
