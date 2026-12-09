# Portal — Plan (Admin panel, user panel, shared backend)

Scope: everything under `portal/` — `portal/admin/` (single backend, REST API, Admin panel), `portal/website/` (user panel for Lawyer, Law Firm and Client) and `portal/packages/platform/` (shared rules, migrations, views). The mobile app has its own plan: [../mobile/PLAN.md](../mobile/PLAN.md).

Last reviewed: 9 December 2026. **This file is a living document** — see §8 for the update rule. It is a plan, not evidence of completion or acceptance. Where it says what exists, the basis is the code and [STATUS.md](STATUS.md).

## 1. What the portal must deliver (PRD basis)

The PRD specifies three responsive web panels: **Super Admin**, **Lawyer/Law Firm** and **Client**, on a Laravel/PHP REST backend. In this repository that is:

| PRD surface | Where it lives | Notes |
| --- | --- | --- |
| Backend and REST API | `portal/admin` `/api/v1` | Single backend (ADR-003). Used by Website and mobile |
| Super Admin panel | `portal/admin` | Own login, own cookies |
| Lawyer / Law Firm panel | `portal/website` | Thin Blade client; token in session; no database |
| Client panel | `portal/website` | Same app, client account type |
| Shared rules and schema | `portal/packages/platform` | Single source of migrations (run from `admin/` only) |

Requirement families covered (IDs from the PRD notes): **PL-01..PL-08** shared platform, **SA-01..SA-05** Super Admin, **LW-01..LW-06** Lawyer, **CL-01..CL-03** Client, **TX-01..TX-03** transactions. PL-07 (scanner/GPS) and PL-08 (offline drafts) are mobile-only and appear in the mobile plan.

Exclusions (PRD §13, do not build without written change control): paid corporate plans, client wallet, DSC/Aadhaar eSign, call recording, WhatsApp APIs, SMS, government record retrieval/e-filing, OCR, generative drafting, separate staff apps, full offline replication, E2E-encrypted vaults.

## 2. Principles

1. One backend, many clients; the API contract is the boundary ([../shared/API-CONTRACT.md](../shared/API-CONTRACT.md)).
2. Build blocked integrations (payments, calls, email, push) behind interfaces with simulated drivers, so an owner input changes an adapter, not the flow.
3. Close each milestone with evidence under `docs/evidence/`; a simulated pass is never "accepted".
4. Never invent owner policies, prices, template inventory or provider capabilities ([../shared/RISKS-AND-DECISIONS.md](../shared/RISKS-AND-DECISIONS.md) OI list).
5. Tenant isolation, audit and private storage are checked on every endpoint and file path.

## 3. Milestone map

Fee INR 210,000 over five milestones (amounts before any applicable tax). Payment depends on client verification and acceptance, never on internal status. The development window in the PRD is 58 working days plus 14 calendar days UAT, conditional on written approval, first payment and initial inputs; the re-baselined sequence is in [../shared/MASTER-PLAN.md](../shared/MASTER-PLAN.md).

| # | Share / amount | PRD gate | Portal deliverable | Portal state (9 Dec 2026) |
| --- | --- | --- | --- | --- |
| M1 | 20% / 42,000 | Kickoff advance; payment does not require completed software | Environments, repo, architecture, readiness inputs list | Plan exists; dev started; approval/receipt not evidenced here |
| M2 | 25% / 52,500 | Lawyer/Law Firm complete on web (+ mobile) with required shared workflows | Lawyer panel + Admin approvals/templates/plans + shared backend | Largely built; payments/calls/push blocked or deferred |
| M3 | 20% / 42,000 | Client complete on web (+ mobile) incl. lawyer/document/payment links | Client panel, directory, booking, applications | Partly built; not audited |
| M4 | 25% / 52,500 | Admin + cross-module integrations + deployment deliverables | Super Admin finance/reports/support/audit; production deploy; handover | Admin core built; finance, real integrations, deploy not done |
| M5 | 10% / 21,000 | Successful 14-day UAT and written acceptance | Frozen candidate, UAT support, fixes, acceptance | Not started |

## 4. Milestones in detail

Backlog IDs refer to [BACKLOG.md](BACKLOG.md) (portal) or [../mobile/BACKLOG.md](../mobile/BACKLOG.md). `M2-nn` packages are defined in [../milestones/MILESTONE-02-LAWYER-DEVELOPMENT-PLAN.md](../../milestones/MILESTONE-02-LAWYER-DEVELOPMENT-PLAN.md).

### M1 — Kickoff and readiness

- **Objective:** a stable base to build on and an agreed list of inputs the owner must supply.
- **In scope:** Laravel apps and shared package in one repo; local runtime (Laragon, MySQL, Mailpit, scanner); CI definition; architecture decisions (ADR-001..004); input checklist ([../milestones/MILESTONE-01-KICKOFF-PLAN.md](../../milestones/MILESTONE-01-KICKOFF-PLAN.md)).
- **Work packages:** BASE-01..05, DEV-RUN, WEB-02.
- **Dependencies:** written PRD approval, first payment, initial inputs (owner/client — not evidenced here).
- **Acceptance:** documented environments; repo with history; CI run green; inputs list issued with dates asked.
- **Evidence:** `docs/evidence/m1/` (CI run link/log, input-list issue date).
- **Current state:** local runtime verified; **no commits and no remote CI run yet** (BASE-01/02).
- **Exit checklist:** [ ] first commit [ ] CI green on clean checkout [ ] secret scan clean [ ] inputs list issued.

### M2 — Lawyer / Law Firm (web + shared backend)

- **Objective:** a Lawyer or Law Firm can register, be approved, run a practice and prepare, sign and export documents, with every shared Admin/Client dependency those flows need.
- **In scope (requirements):**
  - PL-01 accounts and recovery; PL-02 files and sharing; PL-03 editor, dictation (web), PDF; PL-04 signature images; PL-05 notifications and sync; PL-06 chat (calls deferred, see below).
  - LW-01 dashboard/profile/availability; LW-02 cases, clients, fees; LW-03 hearings, meetings, team, tasks; LW-04 lawsuit drafts; LW-05 property deed; LW-06 consultation desk and earnings.
  - Required shared Admin: SA-01 approvals/accounts, SA-02 template catalogue, SA-03 plans/subscriptions. Required shared Client: client linking, shares, private drafts basics.
  - TX-01..03 booking, per-page export entitlement, settlement/payout (real flow needs ICICI).
- **Work packages:** M2-01..M2-23 (status in [STATUS.md](STATUS.md)); open backlog: API-01..07, WEB-01..02, RT-01, PUSH-01..03, SEC-01..02, TPL-01..02, PAY-*, CALL-*.
- **Dependencies (owner-blocked):** ICICI product/sandbox, plan prices, booking/cancel/refund/completion and tax policies, reviewed UP format inventory, email provider, TURN, push accounts (OI list).
- **Acceptance criteria (condensed from PRD §11 groups 1–9):**
  1. Activation: link expiry/resend/single use/one ID; independent and junior review, correction, rejection, suspension; seats, invitation cancel, reactivation, downgrade; clerk denied finance.
  2. Privacy: cross-tenant and cross-client denial via UI/API/search/attachments/exports; assignment removal; sharing and revocation.
  3. Practice work: matters, client links, uploads accept/reject, hearings, tasks, reminder de-duplication, private notes, shares, support.
  4. Drafts: save/reopen, versions, Hindi/Latin PDFs, canonical pagination, dictation fallbacks on supported browsers.
  5. Signatures and deed: placement on selected/all pages, consent record, new version after edit; one reviewed deed validated.
  6. Payments: three paid output categories, tax/rate, repeat retrieval, refund, duplicate events, seat/plan rules.
  7. Booking/settlement: competing slots, late payment, cancel/no-show, refund, completion, net release, payout outcomes, reconciliation.
  8. Chat: persistence, membership, revocation (calls only when enabled).
  9. Audit/operations: actor/time/IP logs, alerts, restore, account deletion.
- **Evidence:** automated test run output, per-journey screenshots/logs in `docs/evidence/m2/`, parity matrix ([../../evidence/PARITY-MATRIX.md](../../evidence/PARITY-MATRIX.md)).
- **Current state:** Admin 134 and Website 12 automated tests pass; payments simulated; calls deferred; push absent; real formats absent. See [STATUS.md](STATUS.md).
- **Exit checklist:** [ ] all M2 rows Verified or covered by a **written** resolution deferring payments/calls [ ] release gates 1–5 for Lawyer scope [ ] demo script rehearsed on staging (M2-23) [ ] owner inputs recorded with dates.

### M3 — Client (web + shared backend)

- **Objective:** a Client registers by email, manages their account and private work, finds and contacts lawyers, books and pays for consultations, and uses guided applications and private drafts.
- **In scope:** CL-01 dashboard/profile/shared records/support; CL-02 directory, contact, booking; CL-03 applications and private drafts; client sides of TX-01/TX-02; PL-06 chat and calls for clients; PL-04 for client documents.
- **Work packages:** CLI-01..05, CLI-02 (web gaps), PAY-* client checkout, CALL-02..04, RT-01.
- **Dependencies:** D-12 one-app-or-two decision, ICICI sandbox for real checkout, TURN.
- **Acceptance criteria:** every CL journey passes on web with evidence; cross-client denial; booking against real or provider-sandbox payment; client has no subscription or wallet (excluded); lawyer/document links verified end to end.
- **Evidence:** `docs/evidence/m3/` Client UAT script results (CLI-04).
- **Current state:** Client web partly built (dashboard, profile, shared-with-me, directory, booking simulated, support); not audited (CLI-01).
- **Exit checklist:** [ ] CLI-01 audit done and gaps ticketed [ ] gaps closed [ ] UAT script executed [ ] payments verified or deferral approved in writing.

### M4 — Super Admin, integrations, deployment

- **Objective:** staff can run the platform and the whole system is deployed with the handover deliverables.
- **In scope:** SA-01 dashboard/accounts/approvals; SA-02 template catalogue and pricing; SA-03 plans/subscription oversight; SA-04 transactions, refunds, settlement, reports; SA-05 support, settings, audit; real ICICI, email, push, TURN integrations; production hosting, backups, monitoring; documentation and training.
- **Work packages:** ADM-01..05, PAY-10..15, PAY-20..23, PAY-30, TPL-01..02, OPS-01..08, SEC-01..07, REL-06, DOC-01, PUSH-03.
- **Dependencies:** hosting and domain access, email/push accounts, ICICI production credentials, signed template inventory, retention/deletion policy, owner approval of staff capabilities.
- **Acceptance criteria:** every SA journey passes; refund/settlement exception paths work and are audited; restore drill passes; worker-failure tests pass; no open high/critical defects; production-like staging deploy and rollback rehearsed; handover pack complete (see PRD §11 handover list).
- **Evidence:** `docs/evidence/m4/` (restore drill, deploy log, security checklist, reconciliation report).
- **Current state:** Admin core built (approvals, catalogue, plans, support, audit, health, backup record, format import); finance and exception screens and all real integrations not done; no production deployment.
- **Exit checklist:** [ ] OPS/SEC items verified [ ] staging rehearsal [ ] real-provider evidence or written deferral [ ] handover pack.

### M5 — UAT and acceptance

- **Objective:** written client acceptance after 14 calendar days of UAT.
- **In scope:** frozen release candidate with release notes; test credentials and instructions; scenario/input/expected/actual/severity/retest log; consolidated feedback, scoped fixes, retests; change control for new features.
- **Work packages:** UAT-01..04, DOC-01.
- **Dependencies:** client availability; M2–M4 complete; devices and provider sandboxes agreed.
- **Acceptance criteria:** all release-blocking defects closed and retested; written acceptance; handover completed.
- **Evidence:** `docs/evidence/m5/` UAT log, defect list with retest status, signed acceptance (client-held).
- **Current state:** not started.
- **Exit checklist:** [ ] RC frozen [ ] UAT start/end recorded in writing [ ] blockers closed [ ] acceptance received.

## 5. Sequencing inside the portal

1. Foundation first: BASE, API contract (API-01..07), WEB-01.
2. Parallel with owner waits: RT-01, PUSH-01/02, SEC-01/02, CLI-01, TPL import tooling.
3. After owner inputs: PAY (P5) → CALL (P6) → ADM finance screens → hardening (P8) → release (P9) → UAT (P10).
4. Phase gates and dates: [../shared/MASTER-PLAN.md](../shared/MASTER-PLAN.md).

## 6. Change control

Extra formats, jurisdictions, screens, integration endpoints, financial rules, reports or operating commitments need written assessment and agreement. Record each change and any changed release sequence in [../shared/RISKS-AND-DECISIONS.md](../shared/RISKS-AND-DECISIONS.md).

## 7. Related documents

[ARCHITECTURE.md](ARCHITECTURE.md) · [PACKAGES-AND-MODULES.md](PACKAGES-AND-MODULES.md) · [STATUS.md](STATUS.md) · [PENDING.md](PENDING.md) · [BACKLOG.md](BACKLOG.md) · [TESTING.md](TESTING.md) · [RELEASE.md](RELEASE.md)

## 8. How this file is kept current

- Change a milestone's state, scope or acceptance → edit its section here **and** [STATUS.md](STATUS.md) / [PENDING.md](PENDING.md) in the same change.
- A new requirement or change request → add it to §4 and the backlog; record the decision log entry.
- Update "Last reviewed" at every edit. Never mark an item `Accepted` unless the client has accepted it in writing.
