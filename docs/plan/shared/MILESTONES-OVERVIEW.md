# Milestones overview (shared)

Per-side detail: [../portal/PLAN.md](../portal/PLAN.md) and [../mobile/PLAN.md](../mobile/PLAN.md); status: [../portal/STATUS.md](../portal/STATUS.md) and [../mobile/STATUS.md](../mobile/STATUS.md). This file keeps the commercial summary only.

Status date: 9 December 2026. Statuses use the vocabulary in [README](../README.md). **Nothing here is client-accepted.** Milestone payment terms are in the PRD; do not infer receipt or approval from this file.

## 1. Commercial milestones (PRD alignment)

| # | Share | Deliverable | Current position |
| --- | --- | --- | --- |
| M1 | 20% (advance) | Kickoff and readiness; payment does not require completed software | Plan exists ([MILESTONE-01](../../milestones/MILESTONE-01-KICKOFF-PLAN.md)); approval and receipt not evidenced here |
| M2 | 25% | Complete Lawyer module on web, Android and iOS with required shared Admin/Client dependencies | Web and Admin largely built; Android app substantially built and emulator-checked; iOS not built or tested; payments, calls, push deferred or blocked |
| M3 | 20% | Client module on web, Android and iOS | Client web partly built; Client mobile journeys partly built; not audited |
| M4 | 25% | Admin, integrations, deployment deliverables | Admin core built; finance, real integrations, production deploy not done |
| M5 | 10% | Successful UAT and written acceptance | Not started |

Required shared Lawyer dependencies cannot be deferred to M3/M4 without an authorised written resolution. Payments and calls were deferred by the user for the web-first phase; that deferral must be converted into a written resolution before M2 is presented as complete.

## 2. M2 work-package status (M2-01..23)

Basis: [M2-GAP-ANALYSIS](../../milestones/M2-GAP-ANALYSIS.md) updated with the 9 December mobile work.

| Package | Status | Open items |
| --- | --- | --- |
| M2-01 Bootstrap and early proofs | Built | ICICI, TURN, native proofs pending; CI not run remotely |
| M2-02 Identity and approval | Verified (automated) web/API; mobile sign-in built | MFA screens on mobile |
| M2-03 Practice, roles, plans, seats | Built | Paid activation, renewal need payments |
| M2-04 Files and sharing | Verified (automated); mobile upload built | Gallery picker on device |
| M2-05 Dashboard, profile, availability | Built | Booking snapshot needs booking |
| M2-06 Cases, clients, fees | Built (web, mobile) | — |
| M2-07 Hearings, meetings, tasks | Built (web, mobile) | Device regression |
| M2-08 Template catalogue | Built (engine + labelled samples) | Real UP inventory (owner) |
| M2-09 Editor, versions, PDF | Verified (automated); mobile editor Verified (emulator) | Paid export rights need plans |
| M2-10 Dictation | Web done | Native dictation needs dev build |
| M2-11 Signature images | Built web and mobile | Camera/gallery real-photo check |
| M2-12 Lawsuits and deeds | Verified (automated) | — |
| M2-13 Collections, paid plans | Deferred (decision) | Needs ICICI |
| M2-14 Booking and completion | Simulated | Real flow needs ICICI and policies |
| M2-15 Settlement and payouts | Simulated | Real flow needs ICICI |
| M2-16 Chat | Built web and mobile incl. firm groups | Live Reverb run; attachment on emulator |
| M2-17 Calls | Deferred (decision) | Paid booking, TURN |
| M2-18 Scanner and GPS | Verified (emulator) | Real GPS fix, device, auto edge detection (not built) |
| M2-19 Offline drafts | Verified (emulator, edit+sync) | Conflict and restart/expiry on device |
| M2-20 Notifications, support, lifecycle | Mostly built | Push, integration/backup status surfacing |
| M2-21 Surface parity | In progress | Matrix built: [PARITY-MATRIX](../../evidence/PARITY-MATRIX.md). Mobile Support and Availability built 9 Dec; Profile, Security, Account deletion, Credentials still missing on mobile |
| M2-22 Security and concurrency | Partial | Worker failure, restore tests |
| M2-23 Demo and verification | Not started | Needs client |

## 3. Test status snapshot

Admin 134 passed (981 assertions), Website 12 passed (68), `tsc` clean, `expo lint` 0 errors (3 warnings), as of 9 December 2026. Emulator: Pixel 5 API 30 under Expo Go (could not start on 9 Dec: only 1.6 GB free on C:, so Support/Availability screens are typecheck/lint only). No physical device, no iOS, no remote CI run.

## 4. Definition of "M2 ready to present"

All of the following, with evidence archived under `docs/evidence/` (to be created):

1. Parity matrix green for Lawyer on web, Android (emulator and one physical device) and iOS.
2. Payments, booking, settlement and calls either implemented and verified, or covered by a **written** authorised resolution deferring them.
3. Release gates 1–5 in [08](QUALITY-AND-TEST-PLAN.md) passed for the Lawyer scope.
4. Open owner inputs recorded with dates asked.
5. Demo script rehearsed on staging (M2-23).

## 5. M3 / M4 / M5 readiness summary

| Milestone | Biggest gaps |
| --- | --- |
| M3 Client | Audit of every Client journey on web and mobile; calls; Client-side booking against real payments; decision on one app vs two (D-12) |
| M4 Admin/integrations/deploy | Finance and exception screens; real ICICI, email, push, TURN; backups and monitoring; production deploy and rollback; store submissions |
| M5 UAT | A complete candidate, test script, 14-day UAT window, defect SLA, written acceptance, handover |
