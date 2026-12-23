# Mobile — Status

Updated 9 December 2026. Vocabulary: `Not started`, `In progress`, `Built`, `Verified (automated)`, `Verified (device)`, `Accepted (client)`, `Blocked (owner)`, `Deferred (decision)`. **Verified (device)** means a real device; emulator checks are labelled "emulator". iOS has not been built or tested. Update this file in the same change as the work.

## 14 December 2026: web parity and emulator pass (local API, simulated Meet and payments)

Added: Google Meet buttons and lawyer send-link, booking filters, "Your next calls", WhatsApp links, client "My documents" (CL-03), deep links from alerts.

Verified (emulator, Android 11):
- Client: sign-in, Home, Meet join, bookings and filters, book and pay, chat send and link, alerts, lawyer page, My documents (format, fill, save, preview, failed and successful payment, final PDF), file upload, submit and withdraw, support ticket, confirm a shared draft.
- Lawyer: sign-in, Home, bookings and new link, chat send and Meet link, alerts, client, case, task, hearing, case file and share, shared update, fee record, draft (create, fill, revision, preview, review, client request, final PDF, add to case). Team chat groups, Team & seats, Plan & billing, Signature images, Scanner, Account and Security were opened only.

Fixed: a mistyped booking date replaced the whole page; submitting a file to a practice always failed (recipient confirmation not sent); "Record my lawyer review" never appeared.

Automated: typecheck clean, lint 0 errors (14 warnings in tests), 38 unit tests pass; 65 API scenarios pass.

Not verified: physical device, iOS, deed draft, offline drafts and signature/scan capture in this pass. Push notifications are not built.

Known limit: on long screens (for example a case) the result message appears at the top, out of view of the button pressed.

## 1. Milestone summary

| Milestone | State | Notes |
| --- | --- | --- |
| M1 Foundation and feasibility | In progress | Emulator only; dev build, physical device, iOS not proven |
| M2 Lawyer app | In progress | Most screens built; emulator-verified journeys listed below |
| M3 Client app | In progress | Reachable through the shared app; no audit |
| M4 Store delivery | Not started | Needs owner accounts |
| M5 UAT | Not started | |

## 2. M2 mobile packages

| Package | Status | Open items |
| --- | --- | --- |
| M2-02 Identity (sign in, register, forgot password, account settings, security/MFA, deletion) | Built; Security and Account settings render on emulator | Forgot-password and MFA enrol/disable flows not exercised on a device (MFA is off in local config); deletion flow covered by backend contract test only |
| M2-03 Profile, credentials, availability | Profile load and save-draft, Credentials status, add-slot verified (emulator) | Credential file upload, profile submit/publish, slot withdraw on device |
| M2-17 Support | Verified (emulator): ticket create and reply | Staff reply visible on mobile |
| M2-04 Files and sharing | Built | Gallery picker on device |
| M2-06 Cases, clients, fees | Built | Device regression |
| M2-07 Hearings, meetings, tasks | Built | Device regression |
| M2-09 Editor, versions, PDF | Verified (emulator) | Physical device |
| M2-10 Dictation | Not started | Dev build (MOB-DEV), samples (OI-9) |
| M2-11 Signature images | Built | Camera/gallery real-photo check (MOB-SIG) |
| M2-16 Chat incl. firm groups | Built; groups verified (emulator) | Attachment on device (MOB-CHAT-ATT); live Reverb |
| M2-18 Scanner and GPS | Verified (emulator) | Real GPS fix on a device (MOB-GPS); auto edge detection not built |
| M2-19 Offline drafts | Verified (emulator: keep, edit offline, sync) | Conflict, restart, expiry, purge (MOB-OFF-1/2) |
| M2-20 Notifications | Built (in-app) | Push (PUSH-*, MOB-PUSH) |
| M2-21 Surface parity | In progress | [Matrix](../../evidence/PARITY-MATRIX.md) |

## 3. Screens (as of 9 Dec 2026, `mobile/src/screens`)

Built: Login, Register, Dashboard, Practices, Team, Groups, Clients, Cases, CaseDetail, Fees, Calendar, Files, SharedWithMe, Drafts, DraftCreate, DraftEdit, DraftSign, Signatures, Scanner, OfflineDrafts, Messages, Conversation, Notifications, Lawyers, LawyerDetail, Bookings, Earnings, Billing, Plans, Checkout, Receipt, Account, **Support, SupportTicket, Availability, Profile, Credentials, AccountSettings, Security, ForgotPassword** (added 9 Dec; Support, Availability, Profile, Credentials, Security and AccountSettings opened and exercised on the Android emulator; ForgotPassword not yet opened on a device).

Missing (backlog): Client-specific journeys (MOB-CLIENT), language selector (MOB-LANG), calls (MOB-CALL), push (MOB-PUSH).

## 4. Verification snapshot

| Check | Result | Date |
| --- | --- | --- |
| `npx tsc --noEmit` | Clean | 9 Dec 2026 |
| `npx eslint src` | 0 errors, 10 warnings (all in test files) | 9 Dec 2026 |
| `npm test` (Jest, jest-expo) | 29 passed: encrypted store round-trip, queue, conflict, expiry/copy limits, purge, API decode/error mapping, date parsing | 9 Dec 2026 |
| Android emulator Pixel 5 API 30 (Expo Go) | Offline edit+sync, groups, scanner/GPS stamp, signature, editor verified earlier; 9 Dec: Profile, Credentials, Availability (add slot), Support (create, reply), Account settings, Security opened against the live backend | 9 Dec 2026 |
| Physical Android | Not tested | — |
| iOS | Not built or tested | — |
| Dev build (`expo-dev-client`) | Not built | — |

## Phone preview, 14 December 2026 (EAS Update, Expo Go)

Published to the Expo project `@highepsilon/highepsilon` (moved from `@harshit_expo` the same day at the owner's request; the old project still exists there) (branch `preview`, runtime `exposdk:58.0.0`, API = live). `expo-doctor` 20/20, `tsc` clean, Jest 29 passed; the published Android and iOS manifests download. **Not yet opened on a phone or emulator.** Packages were aligned to SDK 58 and `expo-updates`/`expo-font` added. Tooling now needs Node 22.13+. QR: [highepsilon-expo-qr.png](../../evidence/highepsilon-expo-qr.png) (points at this one update; a newer publish needs a new QR, or open it from Expo Go's project list).

## 5. Change log (newest first)

- 9 Dec 2026 — UI/UX redesign: design tokens and component library (`theme.ts`, `ui.tsx`), five-tab navigation, redesigned Login, Home, Account, Practice, Consults and Messages; header-gap and duplicate-title fixes. See [DESIGN-SYSTEM.md](DESIGN-SYSTEM.md). Checked on the emulator only.
- 9 Dec 2026 — Second pass: Cases, CaseDetail, Clients, Drafts, DraftCreate, Calendar, Files, SharedWithMe, Lawyers, LawyerDetail, Notifications, Fees, Earnings, Billing, Plans, Checkout, Receipt, Signatures, Team, Groups, OfflineDrafts, Conversation (chat bubbles and composer), Support, SupportTicket, Availability, Credentials and Register converted to the component set (new `CardTitle`, `Meta`, `Line`, `FormCard`, `Detail`, pressable `Card`). Emulator-checked: Files, Practice, Cases, CaseDetail, Team, Billing, Conversation (sent a message). Not individually screenshotted: the others. Third pass (same day): DraftEdit, DraftSign, Scanner, Profile, Security, AccountSettings and ForgotPassword converted too, so no screen uses the old inline styles. Emulator-checked: Security, Account settings, Profile, DraftEdit, DraftSign, Scanner (idle state; the capture/page-list UI was not exercised) and Drafts. ForgotPassword is converted but was not opened.
- 9 Dec 2026 — Large-font and small-phone pass on the emulator (360 × 640 dp, 1.3× and 2.0×) plus an accessibility-tree check; fixes listed in [DESIGN-SYSTEM.md](DESIGN-SYSTEM.md) §6. No real TalkBack/VoiceOver run. Testing sent two chat messages to the local demo database.

- 9 Dec 2026 — Profile, Credentials, Account settings, Security (MFA, devices), Forgot password screens; Jest suite (29 tests); selected-state for multi-select chips; fixed "Invalid Date" for ISO timestamps in `dt()` (found on the emulator, regression test added).

- 9 Dec 2026 — Support and Availability screens; `EXPO_PUBLIC_API_URL` support; `tools/run-mobile.ps1`; mobile declared an independent project; plan restructured.
- 9 Dec 2026 — Offline drafts (keep, queue, sync, conflict buttons) and firm group chat management built.

## Emulator run, 12 December 2026 (Expo Go, Pixel 5 API 30, local backend)

Passed (emulator): register and verify (lawyer, client), professional details, credential upload, Admin "more information" rounds and approval, practice, failed and successful simulated plan payment, client link by Client ID (wrong ID refused), case, share file and update, chat both ways with a file attachment, client opens the file. API failure and permission cases: 21 passed.

Fixed in this run: file upload failed on Android in Expo Go; client link request was sent without a Client ID; no way to share a case file; screens kept stale data after returning; alerts did not open their page; no Message button on bookings; sign-up timed out at 20 seconds. The app now uses the live API by default (`app.json`).

Not yet exercised: signed-in use against the live server, booking Message button, signature and scanner uploads, dev build, physical device, iOS.

## Hearings on the app dashboard, 14 December 2026

- Lawyer Home shows the same filterable hearings list (`src/HearingsSection.tsx`) and a "Consultation availability" shortcut.
- Type check, 29 tests and lint (0 errors) pass. Not yet checked on the emulator or a device. It needs the matching backend change deployed to show on the live server.

## Lawyer "Getting listed" steps, 14 December 2026

- Lawyer Home shows the same seven steps as the web portal (`src/OnboardingSteps.tsx`), with a button to the screen for the next action. Type check, lint and 38 tests pass. Not yet checked on the emulator or a device; it needs the backend change deployed to show on the live server.
