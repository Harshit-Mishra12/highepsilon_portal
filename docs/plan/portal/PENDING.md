# Portal — Pending work

Updated 9 December 2026. Everything still open for the portal, grouped by what blocks it. Remove a line only when its backlog row is `Verified`/`Accepted` and [STATUS.md](STATUS.md) is updated. IDs → [BACKLOG.md](BACKLOG.md).

## 1. Can start now (nothing external blocks)

| Item | Why | Milestone |
| --- | --- | --- |
| BASE-01 first commit and branch policy (needs the user's go-ahead) | No history, nothing recoverable or reviewable | M1 |
| API-01 OpenAPI, API-03 contract tests, API-02/05 resources and errors | Protect mobile from web changes | M2 |
| WEB-01 rewrite Playwright spec for thin website; WEB-02 manual browser pass | Browser tests outdated | M2 |
| RT-01 live Reverb run and soak | Chat unproven live | M2 |
| SEC-01 worker-failure tests, SEC-02 backup/restore test | Remaining M2-22 | M2 |
| CLI-01 Client journey audit | Reveals M3 gaps early | M3 |
| PUSH-01/02 device tokens and fake sender | Build before provider exists | M2/M4 |
| ADM-01 operations dashboard, ADM-03 support SLA fields | Admin gaps | M4 |
| Fix Mailpit local service (not running) | Local mail diagnostics fail | M1 |

## 2. Blocked on the owner or client (do not invent values)

| Input (see [../shared/RISKS-AND-DECISIONS.md](../shared/RISKS-AND-DECISIONS.md)) | Blocks |
| --- | --- |
| OI-1 ICICI documentation, sandbox, capability | PAY-10..14, PAY-30, CALL-01 |
| OI-2 Signed UP format inventory and reviewed deed | TPL-01, TPL-02 |
| OI-3 Plan prices, seats, trials | PAY-23, paid activation |
| OI-4 Booking, cancellation, refund, completion policies | PAY-14, PAY-23, CALL-04 |
| OI-5 Tax and rounding rules | PAY-15 |
| OI-6 Email and push accounts | OPS-02, PUSH-03 |
| OI-7 TURN service | CALL-02, OPS-08 |
| OI-8 Retention policy for deletion | ADM-04 |
| OI-10 `ADMIN_PLAN_ASSIGNMENT` decision | Admin plan assignment |
| OI-13 Production hosting, domain, SSL | OPS-01, REL-06 |
| OI-14 Written resolution on deferring payments/calls from M2 | M2 presentation |
| D-12 one app or two products | CLI-05 |

## 3. Later phases (depend on the above)

PAY-* real payments → CALL-* calls → ADM finance screens (PAY-20..23) → SEC-03..07 hardening → OPS-01..08 → REL-06 deploy → DOC-01 → UAT-01..04.

## 4. Known defects and debts

| Item | Severity | Tracking |
| --- | --- | --- |
| API returns page envelopes that mirror Blade views | Medium | API-01..03 |
| Audit-log triggers need DB privilege on the real server | Medium | OPS-05 |
| No commits, no remote CI | High (process) | BASE-01/02 |
| `tests/browser` specs predate ADR-003 | Low | WEB-01 |
| Prior notes in older docs say `admin/`, `website/` (now `portal/...`) | Low | ADR-004 note |
