# Portal — Status

Updated 21 December 2026. Status vocabulary: `Not started`, `In progress`, `Built`, `Verified (automated)`, `Verified (device)`, `Accepted (client)`, `Blocked (owner)`, `Deferred (decision)`. Only the client can set `Accepted`. Nothing here is client-accepted or evidence of payment. Update this file in the same change as the work.

## Worker restart correction — 21 December 2026

Built locally: removed the hourly queue-worker exit, retained an explicit 128 MB memory guard, raised the database retry window to 120 seconds above the 90-second timeout, enabled direct signal delivery through gosu with a 120-second Docker stop grace period, and limited eager Blade compilation to web containers. Deployment and live queue/memory verification remain pending. This is not evidence of a full project performance audit.

## 1. Milestone summary

14 December 2026: automatic Google Meet link per lawyer and client is `Built` and automated-tested with the simulator and a faked Google API. A real Google account was connected locally, real links were created and the owner reported a working two-device call; the live site was configured the same day and `meet:check` passed there, with no live booking yet. The refresh token expires around 21 December 2026 until the OAuth app is published. PRD in-app calls (PL-06) are still not built. See [GOOGLE-MEET-PLAN.md](GOOGLE-MEET-PLAN.md).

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
| M2-16 Chat | Built (practice, firm group and confirmed booking) | Booking chat attaches only the sender’s own personal files; live Reverb load run (RT-01) |
| M2-17 Calls | Deferred (decision) | Paid booking, TURN |
| M2-20 Notifications, support, lifecycle | Built (push backend, status panel) | Live push provider (OI-6); mobile app registering tokens |
| M2-21 Surface parity | In progress | [Matrix](../../evidence/PARITY-MATRIX.md) |
| M2-22 Security and concurrency | Verified (automated, local) | Worker-failure and backup/restore tests done locally; not run on a real server |
| M2-23 Demo and verification | Not started | Needs client |

(M2-18 scanner/GPS and M2-19 offline drafts are mobile: [../mobile/STATUS.md](../mobile/STATUS.md).)

## 3. Super Admin (SA) capabilities

| Requirement | Status | Gap |
| --- | --- | --- |
| SA-01 Dashboard, accounts, approvals | Built | Dashboard now shows a system-status panel (to staff who may see health); full operations dashboard with alerts is ADM-01 |
| SA-02 Template catalogue and pricing | Built (samples) | Real inventory, legal-review records (TPL-01/02) |
| SA-03 Plans and subscription oversight | Built; `ADMIN_PLAN_ASSIGNMENT` off by default | Real billing (PAY-*), OI-10 |
| SA-04 Transactions, refunds, settlement, reports | Built (simulated ledger) | Screens for refunds, payouts, internal reconciliation and CSV reports built 9 Dec 2026. Bank-side reconciliation and real refunds/payouts blocked on ICICI (OI-1) |
| SA-05 Support, settings, audit | Built | SLA fields (ADM-03), deletion processing (ADM-04) |

## 4. Client (CL) capabilities on web

| Requirement | Status | Gap |
| --- | --- | --- |
| CL-01 Dashboard, profile, shared records, support | Built | Audit (CLI-01) |
| CL-02 Directory, contact, booking | Built (simulated payment) | Real payment, calls |
| CL-03 Applications and private drafts | Partly built (web) | Client web drafting built 11 Dec 2026. Missing: attachment upload on the draft, share with lawyer, client signature placement, mobile screens |

## 5. Verification snapshot

| Check | Result | Date |
| --- | --- | --- |
| `portal/admin` `php artisan test` | 163 passed (1827 assertions), incl. mobile contract, API contract, push, worker-failure, backup, broadcast-auth and finance tests | 9 Dec 2026 |
| `portal/website` `php artisan test` | 12 passed (68 assertions) | 9 Dec 2026 |
| `php tools/check-local.php` | All OK (Mailpit was already listening on 1025/8025 when checked; it was not started by the assistant) | 9 Dec 2026 |
| Laragon sites 8080/8082, `artisan serve` 8000/8002 | 200 responses | 9 Dec 2026 |
| Remote CI | Not run | — |
| Playwright browser specs (`tests/browser`) | 2 passed, rewritten for thin Website + Admin backend | 9 Dec 2026 |
| Reverb soak (`tests/load`) | 150 sockets x 20 messages: 3000/3000 delivered, 0 missed; local single-threaded server | 9 Dec 2026 |
| Backup then restore-check (local) | 63 tables, 32 files verified in 10.4 s | 9 Dec 2026 |

## 6. Change log (newest first)

- 12 Dec 2026 (owner decision, testing phase): Admin plan assignment is switched on for the live site (`ADMIN_PLAN_ASSIGNMENT=true`). Turn it off before real users unless the owner approves it as policy.
- 12 Dec 2026 (owner decision, testing phase): the payment simulator is switched on for the live site (`ALLOW_SIMULATED_PAYMENTS=true`); no money moves and any signed-in user can complete a fake payment. Turn it off before real users.
- 12 Dec 2026 (alert testing): every email and alert case is now driven by `NotificationMatrixTest`. Fixed: alert keys were unique across all users, so a shared alert (chat message, hearing change) reached only the first recipient; linking a client by Client ID and sharing a case update alerted nobody; refunding a late booking payment debited the lawyer's held balance and cancelled the other Client's slot. Admin suite 184 passed, Website suite 16 passed, local mail and chat flows 7/7. Real delivery of the new alerts on live and mobile push are not tested.

- 12 Dec 2026 (PRD alerts, booking chat, WhatsApp): email, in-app and push alerts added for lawyer application decisions, hearing/meeting added, changed or cancelled, case assignment, task assignment (was in-app only) and withdrawal paid/failed; suspension and reactivation are emailed. A confirmed booking now opens a private chat between that Client and lawyer without a practice link or plan (PL-06); it closes if no confirmed, completed or disputed booking remains. WhatsApp buttons on a published lawyer number (public profile) and on confirmed bookings (CL-02), with fixed generic text. New `POST /api/v1/messages/booking/{booking}`; new migration on `conversations`. Admin suite 180 passed, Website suite 16 passed. Not checked in a browser; not deployed. Mobile app has no button for booking chat yet.

- 11 Dec 2026 (live data) — the local sample data was copied to the live server with the owner's approval: 56 accounts, 279 files, import reported OK; the live database was empty beforehand and a backup was written first. Checked on live: the admin, one lawyer and one client sample account are present, active and verified, and the public lawyer list matches local. Sign-in itself not tested by the assistant. Before real users: remove the sample accounts (shared password), change the admin password, restore upload scanning.

- 11 Dec 2026 (owner decision, testing phase): ClamAV removed from the production stack to free server memory; `UPLOAD_SCANNING=false` accepts uploads without a malware check. Code default remains scan-and-fail-closed. Scanning must be restored before real users upload files.

- 11 Dec 2026 (instant chat and flow tests): Production now runs a Reverb container, reached through the website domain, so web chat is instant. Fixed: all rate limits shared one counter per visitor, so signing up and verifying blocked "forgot password"; each route now has its own. New end-to-end flows (`tests/browser/playwright.flows.config.js`, local mail inbox and real Reverb) pass 7/7: client and Lawyer verification email, password reset, team invitation, notice email, two-way chat with notification, outsider refused. The production Apache WebSocket rule was checked with a local Apache. Admin suite 177 passed, Website suite 16 passed. Real delivery through Brevo and Firebase is still untested.
- 11 Dec 2026 (mail and push providers): Brevo is the SMTP default for production; Firebase Cloud Messaging sender (queued) and browser notifications added (`PUSH_DRIVER=fcm`). Admin suite 174 passed, Website suite 16 passed. Firebase project `highepsilon` created with a web app and web push key. Brevo has highepsilon.com authenticated (DNS added at GoDaddy) and the sender no-reply@highepsilon.com. Not yet connected: no Brevo SMTP key or Firebase service-account key on the server, nothing sent or delivered for real, mobile app does not register for push. Not deployed.

- 11 Dec 2026 (first deployment): commit 850bb8d deployed with Coolify to https://highepsilon.com and https://admin.highepsilon.com. Public pages, Admin sign-in page and API answered 200 over HTTPS. Still to do: SMTP settings, first Admin account, scheduled backup; signed-in flows not checked on the server.

- 11 Dec 2026 (client applications): clients now have **My documents** on the web: pick a published client format (filter by state, department, type) or write a blank application, save, preview, see pages/rate/tax/total, pay (simulator) and download. New `/api/v1/my-documents` endpoints. Earlier "Built" status for CL-03 was wrong: only lawyers could draft before this.

- 11 Dec 2026: deployment setup added (Docker images, Coolify compose stack, CI deploy check); Website lock file fixed to the renamed `highepsilon/platform` package; Laravel patched for six advisories. Not yet deployed.

- 11 Dec 2026 (rename) — the project is now **HighEpsilon** everywhere: screens, emails, PDFs, PHP namespace `HighEpsilon\Platform`, Composer packages `highepsilon/*`, session cookie names (everyone signs in again on the web), mobile app name/slug, docs and file names. Deliberately unchanged: existing local database names (`om_epsilon_*`), existing logins `admin@om-epsilon.test` and `*@omepsilon.example.test`, the signed PRD file `Om_Epsilon-Signed-D.docx`, the repository folder, the Ω logo mark and `archive/`. The local dev database's stored class name was updated (66 sign-in tokens, all resolve). Admin suite 167 passed, Website suite 15 passed, mobile typecheck and lint without errors. Any other install must run `composer install` again and update `personal_access_tokens.tokenable_type`. Mobile not run on a device.

- 10 Dec 2026 (signature on drafts) — bug fix: a confirmed signature placement is now announced on the draft page and pre-selected for the final PDF (the list used to default to “Without signature image”); the same default applies in the mobile app. A deed now lists what it is still waiting for (lawyer review, Client confirmation). Also fixed: an empty red box on the signature page (`hidden` was overridden by CSS). Admin suite 167 passed, Website suite 15 passed, mobile typecheck and lint without errors; place → review → signed final PDF checked in a browser on the `_test` database. Mobile change not run on a device.

- 10 Dec 2026 (error pages) — every error in both apps now shows a plain-language page with Go back / dashboard buttons (also for unexpected crashes with debug on; details stay in the log). On the Website a refused button (403/409/422/429) keeps the user on the page and shows the reason. The "no active plan" message now says what to do. Also fixed: Team & seats crashed on the Website because the view queried a database itself. Admin suite 167 passed, Website suite 15 passed; team page, refused action and 404 checked in a browser on the `_test` database.

- 10 Dec 2026 (later) — bug fix: a plan with fewer lawyer seats than the practice already uses can no longer be paid for (button disabled with the reason, checkout answers 409, no order created). Previously the simulated payment was taken and then marked for refund. Admin suite 167 passed, Website suite 13 passed; a fitting plan bought successfully in a browser on the `_test` database.

- 10 Dec 2026 (later) — Website header, sidebar and tab title read "Lawyer Portal" or "Client Portal" according to the signed-in account; visitors and practice staff still see "Lawyer & Client Portal". Admin suite 167 passed, Website suite 13 passed.

- 10 Dec 2026 (later) — drafts: every gap that stops a final PDF is now named (including optional fields the document text uses, repeating-group rows and unknown placeholders), listed above the form with links and marked on each field; the refusal message names them too. Admin suite 166 passed, Website suite 13 passed; clicked through in a browser on throwaway servers and the `_test` database.

- 10 Dec 2026 — lawyer consultation desk (`/bookings`) has When, slot date, status and mode filters, and an "Add as my client" button that creates the client record and sends a link request the Client must confirm (`POST /bookings/{booking}/add-client`). Admin 164 and website 13 tests passed.
- 10 Dec 2026 — bug fix: a refused form action (409/422, e.g. "Produce final PDF" with required details missing) now returns the Website user to the page with the reason instead of an error page; the draft page also lists the missing details above that button. Website suite 13 passed, draft tests 6 passed. Not clicked through in a browser.

- 10 Dec 2026 — simulated checkout now shows a payment window (processing steps, then success or failure) for plan purchase, per-page PDF export and consultation booking. `SIMULATOR_AUTOPAY` now defaults to off (and was set off in the local Admin `.env`). Checked in the local browser; admin 163 and website 12 tests passed.
- 10 Dec 2026 — fixed the Website crash on the draft page-count screen (view ran a backend-only permission check; the controller now passes the membership) and raw `@include` text on the files and earnings pages. Checked in the local browser; `portal/admin` tests 163 passed.
- 9 Dec 2026 (later) — Admin backend work for M2: push device tokens and fake sender; OpenAPI file and uniform error `code`; scan-job failure handling, `platform:rescan-files`; `platform:backup` and `platform:restore-check`; system-status panel and new health checks; finance screens (refunds, payouts with reconcile/retry/hold, internal reconciliation, CSV reports); live Reverb soak; Playwright rewrite. Migrations `2026_12_13_000001`, `2026_12_14_000001` (applied to the local development database).
- 9 Dec 2026 — folder restructure to `portal/` (ADR-004); separate run commands; plan restructured into `shared/`, `portal/`, `mobile/`.

## Lawyer hearings on the dashboard, 14 December 2026

- The lawyer/staff dashboard lists hearings from every case the viewer may see, with filters for period, practice and a search (case, court, venue); 10 per page (`Dashboard::hearings`, `partials/hearings.blade.php`).
- "Availability" (consultation slots) is now in the lawyer sidebar; its notice now says booking works when simulated payments are on.
- Verified: Admin 190 and Website 16 tests pass; dashboard and Availability checked on the local Website.

## Chambers scenario run, 14 December 2026 (local)

- Automated browser run of the Chambers walkthrough with a newly registered owner: plan purchase, invitations, client link, case, assignment, hearing, sharing, chat, client submission, refusal checks and one consultation all passed (23/23). Not run on the live site.
- Fixed: the practice overview still said live billing was not integrated while simulated payment was on.

## Lawyer "Getting listed" steps, 14 December 2026

- The lawyer dashboard and public profile page show seven steps from email verification to appearing in Find a lawyer: who acts, the state of each, and what to do next, including Admin's reason when more information or changes are asked for. Rules in `Support/LawyerOnboarding`; `GET /api/v1/dashboard` and `/profile` return the same data as `onboarding`.
- Verified locally: Admin 212 and Website 16 tests pass; a browser walk of a new lawyer showed the expected step after each action, at desktop and 375 px. Not checked on the live site.
