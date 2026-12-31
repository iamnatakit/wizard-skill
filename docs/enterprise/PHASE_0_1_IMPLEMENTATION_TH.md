# WIZARD SKILL Enterprise Phase 0–1
Baseline `f2dd1d8f25b45764117e81a2b13c64e5f8bbb6f1`, branch `feature/enterprise-ci-db`, 31 Dec 2026.

## Implemented
- Enterprise CI on push/PR, read-only permissions, PHP 8.3 test matrix SQLite in memory and MySQL 8.0 isolated DB; frontend build transferred only to test jobs; Node QR tests/catalog; composer audit locked and npm audit high/critical (no silent pass).
- PHPUnit default no longer forces SQLite; test bootstrap rejects production/non-isolated database before RefreshDatabase. Tests use array mail/session/cache, sync queue, HTTP prevents unmocked requests.
- Schema regression test verifies actual selected driver and DB, 25 tables, important commerce columns and seeded defaults. Existing 66 test methods retained (67 total with regression).
- Content readiness CI and production release gate; no third-party content fetched, no ownership asserted. Baseline 1,010 records / 30 categories, 1,046 expected private artifacts absent in Git.
- Plesk readiness guide and environment template, no real secrets/deployment.
- Application business source left unchanged. Phase 2 AI/access/security and Phase 3 payment blockers remain.

## Test and release status
Local node catalog and syntax checks, negative content release gate and static structural checks should be run before pushing. PHP/Composer unavailable in local environment; dependencies unavailable offline. GitHub CI must be checked against exact feature head before creating PR. CI successful does not imply production-ready: private content rights/manifest and payload missing; staging not inspected. No main merge, production deploy or real provider calls.

## CI round 1 and remediation
Run 52942434053: frontend PASS; SQLite PASS; MySQL 50 passed, 17 failed; Composer scan 91 advisories / 16 packages, npm scan 3 vulnerabilities (1 critical, 2 high). No PR created.
- Identified a likely cross-database cause: singleton Eloquent models guard id, so firstOrCreate(id=1) can allocate a different id after MySQL AUTO_INCREMENT advances. Apply narrowly scoped unguarded creation for fixed server-side id=1 in AiSetting, AnalyticsSetting, ShopSetting; regression test advances sequence and verifies stable id=1.
- npm audit fix (no force, lockfile only) updates axios 1.20.0 -> 1.23.0, follow-redirects 1.16.1 -> 1.16.3, Vite 6.4.4 -> 6.4.6. Local clean install, build, both QR tests and npm audit pass (0 vulnerabilities). Remote CI still required.
- Temporary artifact-only Composer resolution job on this feature branch attempts compatible security updates for reported packages with PHP 8.2; no commits by runner, no scripts/plugins or dependency installation by that job. Review candidate and retest before PR; do not weaken audit gates.

## CI round 2: dependency resolution
Run 52942778232: patched npm audit PASS (PHP original lock still failed); resolver job on PHP 8.2 generated composer.lock-only candidate and composer audit passed. Artifact ID 18320706136, ZIP digest SHA-256 f3051acccd288f00734c5dc64c6479c336ef438b7ab3b1779967abc82b7e9b7b verified locally. Candidate inspected: same manifest content hash, no removed packages, 1 added transitive package, Laravel 12.70.0 -> 12.78.0 remains in ^12 and PHP ^8.2; Symfony 7.4.28 and related patches. Adopt candidate lock for final CI; temporary resolver job removed. No advisory exclusions, no force upgrade, no security gate weakening. Source model repair and singleton regression supplement Phase 1.
