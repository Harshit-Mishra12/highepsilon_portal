# Portal backlog (admin + website + backend)

Each row is a slice small enough to finish, test and demonstrate. IDs are stable; reference them in commits and status updates. Size: **S** ≤ 1 wd, **M** 2–3 wd, **L** 4–6 wd. Mobile slices (`MOB-*`) are in [../mobile/BACKLOG.md](../mobile/BACKLOG.md). Every slice must meet the Definition of Done in [../shared/QUALITY-AND-TEST-PLAN.md](../shared/QUALITY-AND-TEST-PLAN.md) §1. Backend work that the mobile app depends on (API, PUSH, RT, PAY, CALL) is tracked here and referenced from mobile rows.

## P0 — Baseline and hygiene

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| BASE-01 | Create the initial commit(s) in logical groups, define branch/PR policy and `.gitignore` review. **Needs the user's explicit go-ahead.** | S | user | `git log` shows history; ignored files (`.env`, secrets, `portal/storage/local-setup`) not tracked | Not started |
| BASE-02 | Run `.github/workflows/ci.yml` on a remote | S | BASE-01, remote repo | Green run on clean checkout; failures fixed | Not started |
| BASE-03 | Secret and PII scan of tracked files and logs | S | BASE-01 | Scanner report clean or issues resolved | Not started |
| BASE-04 | Fix doc drift: update `M2-GAP-ANALYSIS.md` and `STATUS.md` references to this plan set | S | — | Links resolve; no contradictory status | Not started |
| BASE-05 | Create `docs/evidence/` convention (dated folders, screenshots, logs) | S | — | README with naming rule | Not started |

## P1 — API contract

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| API-01 | OpenAPI file for all `/api/v1` routes | M | — | Linter passes; every route documented once | Built (automated): `docs/api/openapi.json` generated from routes, drift test; no external linter run, no field schemas |
| API-02 | JSON resources for 12 mobile screens, returned as `resource` | L | API-01 | Mobile reads `resource`; old `data` untouched | Not started |
| API-03 | Contract tests per endpoint (status, keys, types) | M | API-01 | CI fails on drift | In progress: mobile page keys (`MobileContractTest`); every route's 401 shape, error codes and OpenAPI drift (`ApiContractTest`); field-level checks for other endpoints not done |
| API-04 | Create endpoints return `{id, location}` | S | API-02 | No redirect parsing in mobile | Not started |
| API-05 | Uniform 4xx error shape with `code` | M | API-03 | Tests assert shape | Verified (automated); mobile does not read `code` yet |
| API-06 | Deprecation and versioning policy in docs and code | S | API-01 | Documented; tested | Not started |
| API-07 | Minimum app version gate in `/chrome` | S | API-06 | Old build sees update prompt | Not started |

## P2 — Lawyer app completion

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| DEV-RUN | Separate run commands for Admin/backend, Website, Mobile (`tools/run-*.ps1`, [RUNNING](../../development/RUNNING.md)) | S | — | Each starts alone; Website reaches backend | Verified (local: admin 200, API 401 unauthenticated, web 200) |
| WEB-01 | Rewrite cross-app Playwright spec for the thin Website | M | — | Spec runs on Laragon config | Verified (automated, 9 Dec 2026): 2 specs pass on throwaway servers and the Admin `_test` DB (not on the Laragon Apache config) |
| WEB-02 | Signed-in manual browser pass on Laragon | S | — | Checklist signed with screenshots | Not started |

## P3 — Realtime and push

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| RT-01 | Run live Reverb with browser and app clients; soak with N concurrent chats | M | — | Latency and drop stats recorded; fallback polling proven | Built and run once (9 Dec 2026, local): 150 real WebSockets x 20 messages, 3000/3000 delivered, 0 missed. Not done: a browser or phone client, polling-fallback proof, a production-like server (the local PHP server is single-threaded, so latency numbers are not representative) |
| RT-02 | Mobile websocket client using bearer-authorised channels, with polling fallback | M | RT-01 | Message appears without refresh; revoked member loses channel | Not started |
| RT-03 | Presence/typing only if required by PRD | S | PRD check | Decision logged | Not started |
| PUSH-01 | `device_tokens` table, register/revoke endpoints | M | DM-01 | Token lifecycle tested; revoke on sign-out | Verified (automated); mobile app does not register a token yet |
| PUSH-02 | Sender abstraction with fake sender for tests; payload carries references only | M | PUSH-01 | No private text in payloads; tests assert | Verified (automated); driver `none` by default, no live provider |
| PUSH-03 | Live provider integration and preferences | M | OI-6 | Delivered to a real device; preferences honoured | In progress (11 Dec 2026): Firebase sender and web push built, tested against a faked Google API; Firebase project created but its server key is not set on the server, no real delivery, preferences not built |

## P4 — Client parity

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| CLI-01 | Audit every Client journey in the PRD on web and mobile | M | — | Gap list with evidence | Not started |
| CLI-02 | Close Client web gaps | M | CLI-01 | Journeys pass | Not started |
| CLI-03 | Close Client mobile gaps | L | CLI-01 | Journeys pass on emulator | Not started |
| CLI-04 | Client UAT script | S | CLI-01 | Script reviewed by owner | Not started |
| CLI-05 | Decide one app or two products (PRD wording) and apply | S | D-12 | Decision logged; build config matches | Not started |

## P5 — Payments and finance

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| PAY-01 | Audit simulated plan, export, booking, settlement flows; list every invariant and gap | M | — | Report and added tests | Not started |
| PAY-10 | `Payments\Gateway` contract finalised from ICICI docs | M | OI-1 | Contract reviewed | Blocked (owner) |
| PAY-11 | ICICI adapter: order, capture, status | L | PAY-10, sandbox | Sandbox transactions pass | Blocked (owner) |
| PAY-12 | Webhook verification, replay protection, idempotent event handling | M | PAY-11 | Replay and tamper tests | Blocked (owner) |
| PAY-13 | Hold, release and payout (if capability confirmed) | L | PAY-11, OI-1 | Verified path or written alternative | Blocked (owner) |
| PAY-14 | Refund flow incl. export-order refunds | M | PAY-11, OI-4 | Policy-conformant tests | Blocked (owner) |
| PAY-15 | Tax and rounding rule implementation | S | OI-5 | Table-driven tests | Blocked (owner) |
| PAY-20 | Admin refund screen | M | PAY-14 | Capability-gated, audited | Built (simulated): `/refunds` queue; approve, reject, send are the existing audited steps. Real provider refunds blocked (PAY-14) |
| PAY-21 | Admin settlement and payout exception screen | M | PAY-13 | Retry, hold, manual resolution audited | Built (simulated): `/payouts` with reconcile (+note), retry, hold/release; all audited. Real provider behaviour blocked (PAY-13) |
| PAY-22 | Admin reconciliation view | M | PAY-30 | Mismatches listed | Built for internal consistency only (`/reconciliation`, 12 checks). Comparison with the bank statement blocked (OI-1) |
| PAY-23 | Plan pricing and policy configuration screens use owner-approved values | S | OI-3, OI-4 | No invented values | Blocked (owner) |
| PAY-30 | Scheduled reconciliation job with alerts | M | PAY-11 | Drift detected in a seeded test | Blocked (owner) |

## P6 — Calls

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| CALL-01 | Call session model and endpoints tied to paid booking | M | PAY-11, DM-02 | Only booked parties can start; time window enforced | Not started |
| CALL-02 | WebRTC client on web and mobile with TURN credentials | L | OI-7, MOB-DEV | Two-device call over TURN | Blocked (owner) |
| CALL-03 | Failure states: permission denied, network change, one side drops | M | CALL-02 | Recorded scenarios | Not started |
| CALL-04 | Call usage recording for completion/settlement | S | CALL-01 | Completion rule per owner policy | Blocked (owner) |
| OPS-08 | TURN server provisioning and monitoring | M | OI-7 | Relay verified from restrictive network | Blocked (owner) |

## P7 — Admin operations and templates

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| ADM-01 | Operations dashboard: integrations, queues, backups, scheduler heartbeat | M | OPS-03 | Reflects real state | Not started |
| ADM-02 | Reporting: accounts, practices, orders, ledger exports | M | — | CSV exports audited | Verified (automated): `/reports` CSV for accounts, practices, orders, refunds, payouts, ledger; capability-gated, audited, formula-safe. No summary reports or charts |
| ADM-03 | Support workflow: SLA fields and assignment rules | S | — | Rules tested | Not started |
| ADM-04 | Deletion processing against retention policy | M | OI-8, DM-05 | Purge jobs tested | Blocked (owner) |
| ADM-05 | Staff capability review: least privilege matrix | S | — | Matrix and tests | Not started |
| TPL-01 | Import the signed UP format inventory and reviewed formats | M | OI-2 | Catalogue coverage report 100% of supplied inventory | Blocked (owner) |
| TPL-02 | Record legal review per published template version | S | OI-2 | Review reference stored; samples refused in production | Blocked (owner) |
| OPS-02 | Production email provider, SPF/DKIM, bounce handling | M | OI-6 | Deliverability test | Blocked (owner) |
| OPS-03 | Monitoring and alerting (errors, queue depth, failed jobs, disk, cert expiry) | M | OPS-01 | Test alert received | Not started |
| OPS-04 | `/health` endpoint | S | — | No private data; used by monitor | Not started |

## P8 — Hardening and security

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| SEC-01 | Worker-failure tests: scan job fails, queue stalls, retry storms | M | — | System degrades safely; files stay quarantined | Verified (automated): scan jobs back off, end `scanner_unavailable` (unreadable) after the last try, `platform:rescan-files` requeues, health shows backlog and stalled queue. Real ClamAV crash not induced |
| SEC-02 | Backup and restore test of DB and file storage | M | OPS-06 | Restored copy passes smoke tests; time recorded | Verified on local Laragon: `platform:backup` then `platform:restore-check` into a scratch DB, 63 tables and 32 files matched, 10.4 s. Not run on a real server or with production-size data |
| SEC-03 | OWASP ASVS-style checklist pass for API and web | L | — | Findings fixed or accepted in writing | Not started |
| SEC-04 | Dependency audits (`composer audit`, `npm audit`, `expo-doctor`) | S | — | No high/critical unaddressed | Not started |
| SEC-05 | Rate-limit and abuse review | S | — | Table of limits justified | Not started |
| SEC-06 | Log and notification PII review | S | — | No private payloads | Not started |
| SEC-07 | Load test of key read paths and chat | M | RT-01 | Targets defined and met | Not started |
| OPS-05 | Confirm audit-trigger DB privilege on the real server | S | OPS-01 | Triggers present on staging | Not started |
| OPS-06 | Backups scheduled, retention set, restore runbook | M | OPS-01 | Runbook executed once | Not started |
| OPS-07 | Queue worker supervisor, scheduler, Reverb under a process manager | M | OPS-01 | Survives reboot and crash | Not started |

## P9 — Release

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| OPS-01 | Staging environment mirroring production | L | host | Deploy from CI; migrations run from `portal/admin/` | Not started |
| REL-01 | EAS profiles (development, preview, production) and signing | M | OI-11 | Builds reproducible | Not started |
| REL-02 | Store accounts, bundle ids, app signing | S | OI-11 | Accounts ready | Blocked (owner) |
| REL-03 | Release builds for Android and iOS | M | REL-01 | Installable artefacts | Not started |
| REL-04 | Store listings, privacy policy, data-safety forms, review notes | M | — | Drafts reviewed against current store policy pages | Not started |
| REL-05 | Submission and review handling | M | REL-03, REL-04 | Submitted; outcomes tracked honestly | Blocked (owner) |
| REL-06 | Production deploy, rollback rehearsal, cut-over checklist | M | OPS-01..07 | Rollback tested | Not started |
| DOC-01 | Operator, support and training documentation; handover pack | M | — | Reviewed by owner | Not started |

## P10 — UAT

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| UAT-01 | Complete candidate frozen with release notes | S | P9 | Tagged build | Not started |
| UAT-02 | 14-day UAT with defect triage SLA | L | UAT-01 | Defect log; blockers retested | Not started |
| UAT-03 | Written acceptance | S | UAT-02 | Signed statement | Not started |
| UAT-04 | Handover and post-acceptance support terms | S | UAT-03 | Pack delivered | Not started |

## Count

75 slices in this file. Update this count when rows are added or removed.
