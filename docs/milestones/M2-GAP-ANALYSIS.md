# Milestone 2 — Gap analysis against actual code

Updated: 7 December 2026, after the Website/Admin build. First version: 7 December 2026 (before the build). Basis: the code in `website/`, `admin/` and `packages/platform/`, compared with the [Milestone 2 plan](MILESTONE-02-LAWYER-DEVELOPMENT-PLAN.md) and the [PRD understanding](../prd/PRDv2.2-understanding.txt). Both PHP suites were run fresh and all tests pass: Website 48 tests / 331 assertions, Admin 20 tests / 111 assertions.

Architecture update, same day: Admin became the single backend with a REST API at `/api/v1` and the Website a thin client ([ADR-003](../architecture/ADR-003-ADMIN-SINGLE-BACKEND-API.md)). The feature tests moved to Admin: Admin 61 tests / 446 assertions and Website 10 tests / 50 assertions pass.

This is an engineering assessment. It is not client verification, payment evidence or acceptance. Milestone 2 requires the complete Lawyer module on web, Android and iOS, plus its shared Admin and Client dependencies, verified by the client. That condition is **not met**.

## Scope decisions recorded with the user

- **Web and Admin first.** The user asked to finish the Website and Admin first and to start the apps afterwards.
- **Payments skipped for now.** This also defers:
  - plan checkout and activation;
  - booking and completion;
  - settlement, refunds and payouts;
  - calls, because a call needs a paid booking.
- **Realtime chat uses Laravel Reverb.** The PRD names Node/Socket.io; this deviation is recorded in [ADR-002](../architecture/ADR-002-REALTIME-CHAT-LARAVEL-REVERB.md).
- **Templates use the engine plus labelled synthetic samples.** Samples are watermarked and refused outside local/testing. They are never treated as legally reviewed.

## Work package status

| Package | Status | Notes |
| --- | --- | --- |
| M2-01 Bootstrap and early proofs | Partial | Laravel apps, shared package, Laragon profile, CI configuration (not run remotely). Hindi canonical PDF proven. Mobile shells, ICICI, TURN and native proofs are still pending. |
| M2-02 Identity and approval | Web done | Adds verified email change, password change, deletion requests, and a block on signing in to closed accounts. MFA, token API and mobile screens remain. |
| M2-03 Practice, roles, plans, seats | Partial | Workspace, seats and roles are tested. Paid plan activation/renewal/downgrade is deferred with payments. |
| M2-04 Files and sharing | Web done | Upload with idempotent key, scan gate, My Files / Shared With Me / practice and case files, preview/download audit, share/revoke with recipient confirmation, Client submissions. |
| M2-05 Dashboard, profile, availability | Web done | Booking snapshot depends on booking, which is deferred. |
| M2-06 Cases, clients, fees | Web done | Includes Files and Activity on the case. |
| M2-07 Hearings, meetings, tasks | Web done | Edit/cancel, clash check, reminder planning with supersession, official links. |
| M2-08 Template catalogue | Web done | Admin draft revisions, field schema checks, sample PDF preview, publish with recorded review, retire. The real UP inventory has not been received. |
| M2-09 Editor, versions, PDF | Web done | Sanitised rich text, immutable revisions, conflict fork, canonical PDF. Paid export rights wait for plans. |
| M2-10 Dictation | Web done | Browser Web Speech API with capability, permission and network fallbacks. Native speech is pending with the apps. |
| M2-11 Signature images | Web done | Upload and cleanup, drag/millimetre placement, consent bound to the revision digest. Camera capture on mobile is pending. |
| M2-12 Lawsuits and deeds | Web done | A deed needs a lawyer review plus the linked Client's confirmation of the exact revision. A new revision supersedes pending requests. |
| M2-13 Collections, paid plans | Deferred | By user decision. |
| M2-14 Booking and completion | Deferred | Depends on payments. |
| M2-15 Settlement and payouts | Deferred | Depends on payments. |
| M2-16 Chat | Web done | Practice–Client and firm groups, live eligibility, idempotent sends, attachments, Reverb with polling fallback. A live Reverb process has not been run. |
| M2-17 Calls | Deferred | Needs a paid booking and TURN. |
| M2-18 Scanner and GPS | Not started | Native apps. |
| M2-19 Offline drafts | Not started | Native apps. |
| M2-20 Notifications, support, lifecycle | Mostly done (web) | In-app and email notices, reminders, WhatsApp handoff, support tickets, deletion lifecycle. Push notifications and integration/backup status remain. |
| M2-21 Surface parity | Not started | Mobile surfaces are missing. |
| M2-22 Security and concurrency | Partial | Cross-tenant, idempotency, conflict and revocation tests exist. Worker failure and restore tests remain. |
| M2-23 Demo and verification | Not started | Needs the client. |

## Surface coverage

| Surface | Status |
| --- | --- |
| Lawyer web | Practice workspace, files, profile/availability, drafts/PDF/signatures/dictation, chat, support and account. Payments, booking and calls are deferred. |
| Admin | Capability-based staff, overview, queue, profile review, settings, templates, support, deletion processing, accounts, practices, draft plans and audit. Finance/refund/payout screens are deferred. |
| Client web | Directory, link confirmation, shared updates/files, submissions, deed confirmation, chat, support and account. Booking, checkout and calls are deferred. |
| Lawyer/Client Android and iOS | None. |

## Still needed from the owner

The following inputs are still needed and none are recorded as received:

- A signed Uttar Pradesh format inventory and at least one reviewed deed format.
- ICICI documentation, sandbox access, and confirmation of hold/release/payout capability.
- Plan prices, seats and trial terms.
- Booking, cancellation, refund and completion policies.
- Tax and rounding rules.
- Email, push and TURN accounts.
- A data-retention policy for account deletion.
- Speech samples and the target device matrix.
- Apple and Google developer accounts, plus macOS/Xcode access.

## Recommended next steps

1. Run a signed-in manual browser pass on Laragon. Optionally start `php artisan reverb:start` with `BROADCAST_CONNECTION=reverb` to verify live chat.
2. Start the Lawyer and Client mobile apps against the token-authenticated `/api/v1` (ADR-003). Add stable, documented JSON resources for the app screens, since the current page envelope mirrors the Blade views.
3. Rewrite the cross-app Playwright spec for the thin-client Website.
4. Resume payments (plans, booking, settlement), then calls, once ICICI inputs arrive.


## Update 8 December 2026

PL-01 two-step sign-in and device sign-out (web/API, off by default), PL-03 dictation reporting/consent and page-count check, SA-03 downgrade guard with plan history, SA-05 audit filters/export, System health and backup/scheduler heartbeats, and the format-import command with catalogue coverage are now built and tested (Admin 100 passed/1 skipped, Website 11 passed). Still open: audit-log triggers need database privilege on the real server, the owner decision on `ADMIN_PLAN_ASSIGNMENT`, PL-06 support chat, real reviewed formats, payments, mobile apps and live browser verification.

## Update 8 December 2026 (late) — pagination, plans, mobile, TX-02, PL-06

- **Pagination:** one shared numbered pager (`partials/pager`) on every list in Website and Admin; newly paginated: Find a lawyer, bookings, earnings ledger, My Files and Shared With Me.
- **Plans:** three labelled sample plans (`platform:sample-plans`, local/testing only) and a public `/plans` page for visitors, lawyers and clients. Owner prices are still pending.
- **TX-02 (web/API):** application exports are charged per canonical page at the Admin-published rate (`category_rates`) through the same simulated checkout; one paid order per revision releases the file; no published rate or payments off means no charge. Tax uses the simulated rule until the owner approves tax. Profile-PDF and land-record categories have rates but no charged flow yet. Refund of export orders is not built.
- **PL-06 support chat:** staff can write to a requester only on a ticket assigned to themselves.
- **Mobile (Expo, `mobile/`):** sign-in/register, dashboard, find a lawyer, plans, practices, clients, cases (list, create, detail, tasks, shared updates, case files), My Files and Shared With Me (upload, open, submit, withdraw), booking and simulated checkout, receipts, earnings/payout, plan purchase, client document confirmation. Checked against the live API; not run on an emulator or device. Navigation uses React Navigation, not Expo Router as `mobile/AGENTS.md` recommends.
- **Still not built:** chat and calls on mobile, drafts/editor/signatures/dictation on mobile, scanner, GPS, offline drafts, push, hearings editing on mobile, fee ledger on mobile, real ICICI, live Reverb run, TURN. Owner-blocked inputs unchanged.
- Tests: Admin 131 passed (951 assertions), Website 12 passed.
