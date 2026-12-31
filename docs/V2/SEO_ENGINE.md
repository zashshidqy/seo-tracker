# SEO TRACKER V2 — Unified Native SEO Engine

- **Single Unified Engine:** Serves both Own Websites/Articles and Competitor Websites/Pages (`UnifiedCompetitorAnalysisService`), differentiated strictly by ownership, permissions, and crawl policy.
- **SSRF-Hardened Crawl Pipeline:** `SafeHttpFetcher` -> `DestinationValidator` -> `IpSafetyClassifier` (public IPs only, blocks private/loopback/metadata) -> `RobotsPolicyService` -> redirect chain & loop guard (`max_redirects = 5`, configurable).
- **Deterministic Rule Engine (18 Rules):** Technical (5), Metadata (4), Content (3), Keyword (5, optional — never requires Yoast Focus Keyphrase), Image & Link (4). Scored deterministically by `SeoScoringService` (`v1.0`); AI outputs never alter SEO Score.
- **Automatic On-Demand Article Audit (`OnDemandArticleAuditService`):**
  - Triggered asynchronously when opening `GET /articles/{article}`.
  - Atomic deduplication via `Cache::lock` on tenant-scoped `dedup_key` (`5` concurrent viewers = `1` job).
  - Respects configurable TTL freshness, `content_fingerprint`, rules/crawler version changes, and global/per-workspace concurrency caps.
  - Preserves last completed snapshot while updating or after failures (15-min failure cooldown).
