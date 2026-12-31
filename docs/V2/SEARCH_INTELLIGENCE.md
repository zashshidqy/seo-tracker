# SEO TRACKER V2 — Search Intelligence Consolidation

## GSC Query + Page Pipeline (Fixed in V2)
- Added `GscDimensionPreset::QueryPagePerformance` (`['query', 'page']`) to:
  - `app/Enums/GscDimensionPreset.php`
  - `GscConnectionService::triggerWebsiteSync()` (manual/onboarding sync)
  - `DispatchScheduledGscSyncCommand::defaultPresets()` (daily `02:30` cron)
- Refactored `KeywordInventoryService::syncForWebsite()` to stream `GscPerformanceRow` via `chunkById(500, ...)` instead of unbounded `->get()` in memory, automatically populating `keyword_page_appearances` ("Own Pages") without requiring Yoast Focus Keyphrase.

## SERP & Domain Classification (Fixed in V2)
- Modular adapters (`SerperSerpProvider`, `SerpApiSerpProvider`) behind `SerpProviderRegistry` & quota-enforced `SerpRequestService`.
- Honest separation: `SERP Organic Position` (exact snapshot for specific `country/language/device/location/provider`) is strictly separated from `GSC Average Position`.
- Full UI parity in `resources/views/keyword-inventory/show.blade.php`:
  - Renders all 9 filter chips (`All`, `Own Website`, `Direct Competitors`, `Marketplace`, `Directory`, `Social`, `News`, `Gov/Edu`, `Sponsored`) with live counts.
  - Displays true `domain_group` badges (never mislabeling marketplaces as Sponsored or all external domains as generic Competitor).
  - Explicit `Include Marketplaces` / `Hide Marketplaces` toggle on `Direct Competitors` view.
- **Known Provider Limits (Honest):** Serper.dev only returns `organic` array (no ads) and does not support `mobile` device parameter (`ConfiguredSerpProvider` honestly rejects non-desktop contexts on Serper). Local DB has `0` SERP providers configured (`Requires Configuration` per environment).
