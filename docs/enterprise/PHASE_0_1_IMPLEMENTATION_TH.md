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
