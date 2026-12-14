# 10 — Risks, Owner Inputs and Decisions

## 1. Owner-blocked inputs (OI)

None of these is recorded as received. Each blocks the listed work. Track "asked on" and "received on" here.

| ID | Input needed from the owner | Blocks | Asked on | Received on |
| --- | --- | --- | --- | --- |
| OI-1 | ICICI documentation, sandbox access, confirmation of hold/release/payout capability | PAY-10..14, PAY-30, CALL-01 | — | — |
| OI-2 | Signed Uttar Pradesh format inventory and at least one legally reviewed deed format | TPL-01, TPL-02 | — | — |
| OI-3 | Trial and downgrade terms (prices and seats confirmed 14 Dec 2026: Solo ₹999/month 1 seat, Chambers ₹2,499/month 3, Firm ₹24,999/year 10) | PAY-23, paid plan activation | — | — |
| OI-4 | Booking, cancellation, refund and completion policies | PAY-14, PAY-23, CALL-04 | — | — |
| OI-5 | Tax and rounding rules | PAY-15 | — | — |
| OI-6 | Email, push provider accounts | OPS-02, PUSH-03 | — | — |
| OI-7 | TURN service account or hosting decision | CALL-02, OPS-08 | — | — |
| OI-8 | Data-retention policy for account deletion | ADM-04, DM-05 | — | — |
| OI-9 | Speech samples and target device matrix | MOB-DICT, MOB-PARITY | — | — |
| OI-10 | Decision on `ADMIN_PLAN_ASSIGNMENT` | Admin plan assignment behaviour | — | — |
| OI-11 | Apple and Google developer accounts; macOS/Xcode access | MOB-IOS, REL-01..05 | — | — |
| OI-12 | Offline policy: copies limit and days (provisional 5 copies / 7 days) and cache limits | Offline policy finalisation | — | — |
| OI-13 | Production hosting and domain, SSL | OPS-01, REL-06 | — | — |
| OI-14 | Written resolution on deferring payments/calls from M2 | M2 presentation | — | — |

Action: send one consolidated request list to the owner and record dates here. The critical path depends on OI-1, OI-3, OI-4, OI-5, OI-7.

## 2. Risk register

Likelihood and impact: L/M/H. Score is a sort aid, not a measurement.

| ID | Risk | L | I | Mitigation | Trigger | Owner |
| --- | --- | --- | --- | --- | --- | --- |
| R-01 | Repository has no commits: no history, review or recovery; a disk loss would lose everything | M | H | BASE-01 as the first action, plus off-machine remote | Any further delay | Lead |
| R-02 | ICICI capability differs from the PRD assumption (hold/release/payout) | M | H | Early capability proof; keep `Gateway` interface; written alternative if unsupported; never operate a wallet substitute | Docs arrive | Lead |
| R-03 | Owner inputs arrive late and compress verification | H | H | Consolidated request now; build behind interfaces; protect hardening and UAT reserve | An input is 5 wd late | Lead |
| R-04 | Blade-shaped API breaks mobile on web refactors | M | M | API-01..05 | A view change breaks mobile | Lead |
| R-05 | Expo Go limits (no native dictation, no Play-services location) hide real device defects | H | M | MOB-DEV, physical device testing | First device test | Mobile |
| R-06 | iOS cannot be built without macOS/Xcode and an Apple account | H | H | OI-11; plan a cloud build service; schedule early iOS smoke test | No Apple access by P3 | Lead |
| R-07 | Store review rejects (payments, privacy, permissions) | M | H | Pre-check against current policies; clear review notes; minimal permissions | Rejection | Lead |
| R-08 | No named owners for operations (alerts, backups, runbooks) | M | M | Assign in OPS-01 | Staging goes live | Owner |
| R-09 | Real-time under load unproven (Reverb) | M | M | RT-01 soak, polling fallback | Latency over target | Backend |
| R-10 | Legal text risk: synthetic samples mistaken for reviewed formats | L | H | Watermark, refuse outside local/testing, TPL-02 review record | Any production template without review | Lead |
| R-11 | Offline store holds sensitive text on a lost phone | M | H | Encrypted at rest, key in SecureStore, 7-day expiry, sign-out purge, device lock recommended; revocation limits disclosed | Policy change | Mobile |
| R-12 | Audit-log DB triggers need privileges not available on the host | M | M | OPS-05 early on staging | Host restricted | Backend |
| R-13 | Scope creep from unspecified PRD items (e.g. automatic scan edge detection) | M | M | Check PRD wording before building; log decision | New request | Lead |
| R-14 | Key-person dependency (single engineer) | H | H | Docs in this folder, runbooks, small slices, commits | Absence | Owner |
| R-15 | Financial rounding or tax errors | L | H | Table-driven tests after OI-5; reconciliation | Mismatch | Backend |
| R-16 | Dependency drift (Expo SDK, Laravel) | M | M | Pin; monthly audit; upgrades as own slices | Audit failure | Lead |

## 3. Decision log

| ID | Date | Decision | Source |
| --- | --- | --- | --- |
| D-01 | 7 Dec 2026 | Separate Laravel projects `portal/admin/` and `portal/website/`, shared `portal/packages/platform/`; React web archived | ADR-001 |
| D-02 | 7 Dec 2026 | Realtime chat uses Laravel Reverb (PRD named Node/Socket.io) | ADR-002 |
| D-03 | 7 Dec 2026 | Admin is the single backend; Website is a thin client with no database | ADR-003 |
| D-04 | 7 Dec 2026 | Web and Admin first, apps afterwards | User |
| D-05 | 7 Dec 2026 | Payments skipped for now; plan checkout, booking, settlement, calls deferred | User |
| D-06 | 7 Dec 2026 | Templates: engine plus labelled synthetic samples, watermarked, refused outside local/testing | User/Engineering |
| D-07 | 7 Dec 2026 | Fresh Laragon database authorised; original MySQL files preserved; no claim of imported older data | User |
| D-08 | Dec 2026 | Mobile gaps chosen for build: team management, hearings and fees, drafts and PDF, signatures, mobile chat | User |
| D-09 | 9 Dec 2026 | Ignore Railway/SenaPrep material in this project | User |
| D-10 | 9 Dec 2026 | Finish Milestone 2 without asking, test all cases, check in the emulator | User |
| D-11 | 9 Dec 2026 | Offline drafts use encrypted files, not encrypted SQLite (SQLCipher needs a dev build). Provisional limits 5 copies / 7 days | Engineering, pending OI-12 |
| D-12 | 9 Dec 2026 | Mobile uses React Navigation, not Expo Router (earlier decision). One Expo codebase serves Lawyer and Client today; PRD wording on "two app products" to be settled in CLI-05 | Engineering, pending decision |
| D-13 | 9 Dec 2026 | Scanner: manual rotate/trim/retake; no automatic edge detection until the PRD is checked (MOB-SCAN-2) | Engineering |
| D-14 | 9 Dec 2026 | Plan set adopted in `docs/plan/` as the delivery roadmap | User request |

## 4. How to add a decision

One row: next id, date, what was decided, who decided. If it changes structure, also write `docs/architecture/ADR-00N-*.md` and link it. If it changes scope or money, it needs written owner approval before the plan treats it as final.
