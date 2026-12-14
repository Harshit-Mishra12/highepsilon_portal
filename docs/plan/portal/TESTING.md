# Portal — Testing

General rules (Definition of Done, test pyramid, release gates, security and failure lists, defect policy, evidence rules): [../shared/QUALITY-AND-TEST-PLAN.md](../shared/QUALITY-AND-TEST-PLAN.md). This file is the portal-specific layer. Update it when a suite, command or scenario changes.

## 1. Commands (from repo root)

```powershell
cd portal\admin;   php artisan test      # backend + Admin + API (140 tests, 9 Dec 2026)
cd portal\website; php artisan test      # thin client (12 tests; fails on any database query)
php tools/check-local.php                # local database, sites, SMTP, scanner diagnostics
sh tools/refresh-platform.sh             # after editing portal/packages/platform (composer; needs network)
powershell tools/refresh-platform.ps1    # same, by copying: fast, offline (use this during development)
php artisan platform:openapi             # in portal/admin: regenerate docs/api/openapi.json after any route change
php artisan platform:backup              # in portal/admin: DB + files archive (set MYSQLDUMP_BINARY to a mysqldump matching the server)
cd tests\browser; npx playwright test   # Admin + Website browser spec (rebuilds the Admin *_test database)
cd tests\browser; npx playwright test --config=playwright.flows.config.js   # emails, instant chat, notifications (needs Mailpit; rebuilds the *_test database)
cd tests\load; npm run soak             # live Reverb soak, see tests/load/reverb-soak.mjs header
```

Rules: never point tests at the development or production database; unit suites must not run concurrently with browser tests against the same test database; never overwrite ignored `.env`/`.env.testing`.

Google Meet links: `php artisan test --filter=MeetLinkTest` in `portal/admin` (simulator and faked Google API). A real check needs credentials: `php artisan meet:check`.

## 2. Layers

| Layer | Where | Covers |
| --- | --- | --- |
| Backend feature tests | `portal/admin/tests` | Accounts, practices, files, drafts, payments (simulated), chat, support, API envelopes, permissions |
| Website tests | `portal/website/tests` | Pages render from faked API, sessions, no DB access |
| Contract tests (partial) | API-03 | `MobileContractTest`: page-data keys the mobile Lawyer screens read, profile, support, availability and deletion flows. Full per-endpoint coverage still planned |
| Contract tests | `ApiContractTest` | OpenAPI file matches routes; every protected route answers 401 with `{message, code}`; error codes |
| Failure and recovery | `WorkerFailureTest`, `BackupRestoreTest`, `BroadcastAuthTest` | Scan-job failure, stalled queue, rescan, backup archive, restore-check refusals, private-channel authorisation |
| Browser (Playwright) | `tests/browser` | Rewritten for the thin Website + Admin backend (WEB-01); one spec plus an API error-shape check |
| Load (manual) | `tests/load` | `reverb-soak.mjs`: real WebSockets against Reverb (RT-01) |
| Manual | Laragon sites | Signed-in pass (WEB-02) |

Plan, seat and role cases for Chambers/Firm practices: `ChambersFirmScenariosTest` (automated) and [../../testing/TEST-SCENARIOS-PLANS.md](../../testing/TEST-SCENARIOS-PLANS.md) (manual, not yet run by hand).

## 3. Scenario matrix by milestone

Each scenario needs an automated test or a recorded manual run with evidence. Status here is a pointer, not a claim.

| Milestone | Scenario group (PRD §11) | Automated | Manual | Open |
| --- | --- | --- | --- | --- |
| M2 | 1 Activation, approval, seats | Yes | — | Concurrent seat race stress |
| M2 | 2 Privacy and tenant isolation | Yes | — | Search/report/export sweep (SEC-03) |
| M2 | 3 Practice and client work | Yes | — | — |
| M2 | 4 Drafts and dictation | Drafts yes; dictation no | Browser matrix | Dictation samples (OI-9) |
| M2 | 5 Signatures and deed | Yes | — | Legal review |
| M2 | 6 Document/plan payments | Simulated only | — | Real provider |
| M2 | 7 Booking and settlement | Simulated only | — | Real provider, reconciliation |
| M2 | 8 Chat and calls | Chat yes | Live Reverb | Calls absent |
| M2 | 9 Audit and operations | Partly | — | Restore drill, worker failure |
| M3 | Client journeys | Partly | — | CLI-01 audit |
| M4 | Admin exception paths, reports, restore, deploy rehearsal | Partly | Staging | OPS/SEC items |
| M5 | UAT log | — | Client | All |

## 4. Evidence

Archive under `docs/evidence/<milestone>/` (dated; test output, screenshots, logs). A simulated pass is recorded as simulated. Never store real personal data or secrets.

## 5. Exit rule

A portal slice is done only when its Definition of Done in the shared file is met, its tests pass, and [STATUS.md](STATUS.md) shows the new state.
