# WIZARD SKILL Enterprise Phase 2 – Private AI Skill Studio
Baseline: PR #1 feature/enterprise-ci-db (477943bddd846979cb5d027e43cac560076404b6).
Stacked branch feature/enterprise-ai-studio; base PR #1 branch, not main. No content release, merge or deployment.

## Implementation
- Private Skill CRUD (archive delete); immutable append-only encrypted instructions, version conflict detection, restore creates a new revision. Title/description are current metadata, not versioned. Admin all, active sales own, members/guests blocked. Existing role model retained; no new RBAC role administration.
- Studio Builder generates a draft; owner explicitly saves. Playground can use a private skill or custom system instructions. No external catalog/RAG/provider tools; no automatic publication.
- Intent routing via simple deterministic lexical rules, not an ML classifier; private keyword forces local Ollama. It is not DLP. Auto provider routing: general Gemini, analysis Claude, generation/builder OpenAI, private Ollama. Manual choice allowed except detected private.
- Fixed provider endpoint adapters: OpenAI Chat Completions, Gemini generateContent, Anthropic Messages, loopback Ollama chat. Default mock; live requires global flag, model, remote key (Ollama enable) AND per-run checkbox. Missing settings use explicitly labeled mock. No automatic external retry/fallback on errors. Actual provider compatibility not verified by real requests.
- Quota per active staff per day via atomic increment; 25 default; rate throttle, bounded input and output; logs metadata only, no prompt/response. Request timeout 25s, no redirects and no arbitrary URLs or tools. Token counts mock estimated, live provider usage. Cost microUSD is estimate from operator-supplied USD/million-token rates, null if unavailable; no billing integration or invoice reconciliation. Ollama infrastructure cost unknown. Model pricing not embedded.
- Audit uses existing audit_logs. Skill instructions encrypted at rest via APP_KEY; protect key and backups. No content release approval, no production deployment. No external credential retrieval.
- Plesk: PHP 8.3, MySQL 8, existing Laravel Vite build; migration additive; no new packages/queues/services. Ollama loopback needs local daemon; shared hosting may not permit it; mock remains usable. Never expose port or configure remote URL automatically. Review APP_KEY backup, PHP time limits, private .env, HTTPS, config cache, role access and isolated staging before launch.
- Routes under /admin/studio with existing session auth/CSRF, JSON content negotiation for tested endpoints. Existing catalog untouched; release gate not bypassed. New views enter the public path inventory used by the gate; rights manifest remains pending.

## Schema
studio_skills (owner -> users); studio_versions (skill -> studio_skills, created_by -> users, unique skill/version); studio_runs (user -> users, optional version -> studio_versions); studio_daily_usage (user/day composite key). Restrict deletes of user/skill/version with audit-related history; archive instead of physical delete. Migration rollback drops new tables only; do not run rollback on production data without backup.

## Testing
CI existing SQLite/MySQL 8 PHP8.3 test matrix, frontend build, QR and catalog, dependency audit. Added StudioTest: role/ownership, encryption/append-only versions, conflict, restore/archive, mock routing, quotas, metadata-only audit, fake adapters, no live opt-in, missing credentials, failure redaction, validation, escaped output. No real API call. Branch and PR CI evidence must be checked independently; not asserted here before runs complete.
