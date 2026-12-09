# Portal — Status

Updated 9 December 2026. Status vocabulary: `Not started`, `In progress`, `Built`, `Verified (automated)`, `Verified (device)`, `Accepted (client)`, `Blocked (owner)`, `Deferred (decision)`. Only the client can set `Accepted`. Nothing here is client-accepted or evidence of payment. Update this file in the same change as the work.

## 1. Milestone summary

| Milestone | State | Notes |
| --- | --- | --- |
| M1 Kickoff | In progress | Local runtime verified; no commit history, no remote CI run |
| M2 Lawyer / Law Firm | In progress | Web and Admin largely built and automated-tested; payments simulated, calls deferred, push absent, real formats absent |
| M3 Client | In progress | Client web partly built; not audited |
| M4 Super Admin and deployment | In progress | Admin core built; finance, real integrations, deploy not done |
| M5 UAT | Not started | |

## 2. M2 work packages (portal side)

| Package | Status | Open items |
| --- | --- | --- |
| M2-01 Bootstrap and early proofs | Built | ICICI, TURN proofs pending; CI not run remotely |
| M2-02 Identity and approval | Verified (automated) | MFA optional switch built |
| M2-03 Practice, roles, plans, seats | Built | Paid activation and renewal need payments |
| M2-04 Files and sharing | Verified (automated) | — |
| M2-05 Dashboard, profile, availability | Built | Booking snapshot needs booking |
| M2-06 Cases, clients, fees | Built | — |
| M2-07 Hearings, meetings, tasks | Built | — |
| M2-08 Template catalogue | Built (engine + labelled samples) | Real UP inventory (OI-2) |
| M2-09 Editor, versions, PDF | Verified (automated) | Paid export rights need plans |
| M2-10 Dictation (web) | Built | Browser/device matrix results (OI-9) |
| M2-11 Signature images | Built | — |
| M2-12 Lawsuits and deeds | Verified (automated) | Legal review of formats |
| M2-13 Collections, paid plans | Deferred (decision) | Needs ICICI |
| M2-14 Booking and completion | Built (simulated) | Real flow needs ICICI and policies |
| M2-15 Settlement and payouts | Built (simulated) | Real flow needs ICICI |
| M2-16 Chat | Built | Live Reverb run (RT-01) |
| M2-17 Calls | Deferred (decision) | Paid booking, TURN |
| M2-20 Notifications, support, lifecycle | Mostly built | Push; integration/backup status surfacing |
| M2-21 Surface parity | In progress | [Matrix](../../evidence/PARITY-MATRIX.md) |
| M2-22 Security and concurrency | Partial | Worker failure, restore tests |
| M2-23 Demo and verification | Not started | Needs client |

(M2-18 scanner/GPS and M2-19 offline drafts are mobile: [../mobile/STATUS.md](../mobile/STATUS.md).)

## 3. Super Admin (SA) capabilities

| Requirement | Status | Gap |
| --- | --- | --- |
| SA-01 Dashboard, accounts, approvals | Built | Operations dashboard (ADM-01) |
| SA-02 Template catalogue and pricing | Built (samples) | Real inventory, legal-review records (TPL-01/02) |
| SA-03 Plans and subscription oversight | Built; `ADMIN_PLAN_ASSIGNMENT` off by default | Real billing (PAY-*), OI-10 |
| SA-04 Transactions, refunds, settlement, reports | Built (simulated ledger) | Admin refund/settlement/reconciliation screens, reports (PAY-20..22, ADM-02) |
| SA-05 Support, settings, audit | Built | SLA fields (ADM-03), deletion processing (ADM-04) |

## 4. Client (CL) capabilities on web

| Requirement | Status | Gap |
| --- | --- | --- |
| CL-01 Dashboard, profile, shared records, support | Built | Audit (CLI-01) |
| CL-02 Directory, contact, booking | Built (simulated payment) | Real payment, calls |
| CL-03 Applications and private drafts | Built | Audit |

## 5. Verification snapshot

| Check | Result | Date |
| --- | --- | --- |
| `portal/admin` `php artisan test` | 140 passed (1161 assertions), incl. 6 mobile contract tests | 9 Dec 2026 |
| `portal/website` `php artisan test` | 12 passed (68 assertions) | 9 Dec 2026 |
| `php tools/check-local.php` | OK except Mailpit not running | 9 Dec 2026 |
| Laragon sites 8080/8082, `artisan serve` 8000/8002 | 200 responses | 9 Dec 2026 |
| Remote CI | Not run | — |
| Playwright browser specs | Outdated (pre-ADR-003) | WEB-01 |

## 6. Change log (newest first)

- 9 Dec 2026 — folder restructure to `portal/` (ADR-004); separate run commands; plan restructured into `shared/`, `portal/`, `mobile/`.
