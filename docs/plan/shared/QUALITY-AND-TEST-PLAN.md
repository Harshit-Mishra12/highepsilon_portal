# 08 — Quality and Test Plan

## 1. Definition of Done (every slice)

Adapted from the PRD plan (section 21). A slice is done only when all apply:

1. Requirement mapped (PRD id or backlog id) and owner rules respected; no invented policy.
2. Server validation and authorisation on **every** path: HTTP, socket auth, file download.
3. Happy, error, pending, revoked and retry states work.
4. Retried and concurrent operations preserve the invariants in [04](DATA-MODEL.md) §2.
5. Automated tests added: feature test, cross-tenant negative test, and for mobile a typecheck plus emulator or device check recorded.
6. No private payload in logs or notifications; audit event written for sensitive actions.
7. Documentation updated: OpenAPI, this plan's backlog row, STATUS.
8. Demonstrated on staging (or Laragon until staging exists) with evidence in `docs/evidence/`.
9. Owner/provider-gated live actions remain disabled until prerequisites are evidenced.

Mobile acceptance means actual Android/iOS behaviour, not browser screenshots.

## 2. Test pyramid

| Layer | Tool | Scope | Where |
| --- | --- | --- | --- |
| Unit and feature (PHP) | `php artisan test` in `portal/admin/` | Rules, API, policy, concurrency, jobs | `portal/admin/tests/Feature`, `portal/packages/platform/src/Testing` |
| Thin-client feature (PHP) | `php artisan test` in `portal/website/` | Blade client behaviour against a faked API | `portal/website/tests` |
| Contract | OpenAPI + contract tests (API-03) | Shape stability for mobile | `portal/admin/tests/Contract` (planned) |
| Browser end-to-end | Playwright (`tests/browser`, Laragon config) | Cross-app journeys with real local mail and services, synthetic records | `tests/browser` |
| Mobile static | `npx tsc --noEmit`, `npx expo lint` | Types and lint | `mobile/` |
| Mobile runtime | Emulator now; physical Android and iOS later | Journeys, permissions, offline | `docs/evidence/` |
| Non-functional | Load, soak, restore, failure injection | Chat, reads, queue, backup | SEC-01, SEC-02, SEC-07, RT-01 |

Run order and rules: run Admin and Website suites **one at a time**; never concurrently with browser tests against the same test DB. Tests use isolated databases; never point test migrations at the development or production database.

## 3. Commands (from repo root)

```powershell
cd admin;   php artisan test            # backend, 134 tests as of 9 Dec 2026
cd website; php artisan test            # thin client, 12 tests
cd mobile;  npx tsc --noEmit; npx expo lint
php tools/check-local.php               # local dependency diagnostics
sh tools/refresh-platform.sh            # after editing portal/packages/platform
```

## 4. Release gates (from the PRD plan, section 22)

| Gate | Passes when |
| --- | --- |
| Scope | Governing PRD/inventory/acceptance ownership recorded |
| Feasibility | Risky provider, document, mobile and realtime paths validated, or the affected-feature decision is recorded |
| Foundation | Tenant, role and seat isolation proven before tenant data expands (met for current scope; keep tests green) |
| Document | Canonical pagination, versioning, signature and quote relationship proven before charging exports |
| Finance | Verified provider path, concurrency, idempotency, reconciliation and approved policies before live money |
| Product | All required role and surface journeys and admin exceptions pass with evidence |
| Operations | Restore, rollback, monitoring, ownership and store/provider prerequisites ready |
| Acceptance | Complete candidate, UAT, blocker retests, written acceptance, handover |

External failure never justifies claiming completion, operating a wallet substitute, adding unapproved paid speech or store billing, bypassing entitlement, or weakening agreed security.

## 5. Mobile verification matrix (template)

Rows are journeys, columns are surfaces. Fill with evidence links.

| Journey | Web | Android emulator | Android device | iOS device |
| --- | --- | --- | --- | --- |
| Sign in / out / token expiry | | | | |
| Register and verify email | | | | |
| Lawyer application and credentials | | | | |
| Practice, team, seats | | | | |
| Clients and link confirmation | | | | |
| Cases, tasks, hearings, fees | | | | |
| Files, sharing, revoke, submit | | | | |
| Scanner and GPS photo | n/a | ✔ (9 Dec, no real GPS) | | |
| Drafts, editor, revisions, fork | | ✔ | | |
| Signature image and final PDF | | partial | | |
| Offline drafts: keep, edit, sync | n/a | ✔ edit+sync | | |
| Offline conflict, restart, expiry | n/a | | | |
| Chat private and group | | ✔ | | |
| Dictation | ✔ | n/a (Expo Go) | | |
| Booking, checkout, receipts | simulated | simulated | | |
| Calls | | | | |
| Push | n/a | | | |

## 6. Security test list (SEC-03 input)

Authentication (brute force, token theft, fixation, MFA bypass), authorisation (IDOR across practices, role escalation, revoked share, removed chat member), uploads (type spoofing, oversize, scan bypass, path traversal), injection (SQL, HTML into PDF, template placeholders), CSRF on Blade, signed-link tampering and expiry, rate limits, webhook replay and forgery, sensitive data in logs, headers and TLS, dependency vulnerabilities, backup confidentiality, mobile storage (SecureStore, offline files), deep-link abuse.

## 6a. Failure-injection list (SEC-01 input)

Queue worker down, scan job throws, Reverb down (polling fallback), mail provider down, DB deadlock, disk full on storage, clock skew on signed links, duplicate webhook, mobile killed mid-upload, double-tap on every action.

## 7. Defect policy

Severity 1 (data loss, tenant leak, money error, security): stop and fix before anything else; add a regression test. Severity 2: fix in current phase. Severity 3: backlog. A defect in an area marked `Verified` reopens that status until the regression test passes.

## 8. Evidence rules

Evidence lives in `docs/evidence/YYYY-MM-DD-<id>/` with: what was run, build or commit id, device or emulator model and OS, steps, result, screenshots or logs, and any limitation (for example, "emulator without Play services: GPS not read"). No evidence, no `Verified`.
