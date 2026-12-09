# Mobile — Plan (Expo React Native app, Android and iOS)

Scope: `mobile/`, an independent project that talks only to the backend REST API (`/api/v1`, served by `portal/admin`). It has no database, shares no code with the portal and can move to its own git repository without changing the portal. Portal plan: [../portal/PLAN.md](../portal/PLAN.md).

Last reviewed: 9 December 2026. **This file is a living document** — see §8. It is a plan, not evidence of completion, store publication or acceptance. Actual state: [STATUS.md](STATUS.md).

## 1. What mobile must deliver (PRD basis)

The PRD asks for **separate Lawyer Android/iOS apps and separate Client Android/iOS apps** (React Native, JavaScript), plus the Lawyer-only offline cache. There are no staff mobile apps; Admin and support use the web panel. Today one Expo codebase serves both account types; whether to ship one app or two products is open (decision D-12, backlog CLI-05) and must be settled in writing before store submission.

| Requirement | Mobile scope |
| --- | --- |
| PL-01 | Register, sign in/out, recovery, MFA, account-deletion request, language selector (Client) |
| PL-02 | Files, case files, sharing, upload with progress, retry, preview |
| PL-03 | Draft editor, native dictation (English/Hindi/Hinglish) with fallbacks, PDF preview/download |
| PL-04 | Signature image capture (camera/gallery), placement, consent |
| PL-05 | In-app notifications and FCM/APNs push |
| PL-06 | Private/group chat; one-to-one WebRTC calls (when enabled) |
| PL-07 | Multi-page scanner, crop, PDF assembly, GPS photo with accuracy states |
| PL-08 | **Lawyer** offline drafts: encrypted bounded cache, queued edits, conflict choice, expiry, logout purge |
| LW-01..06 | Lawyer journeys (see M2) |
| CL-01..03, TX-01..03 | Client journeys and payments (see M3) |

Exclusions that apply to mobile (PRD §13): full offline replication, offline payments or final exports, reused signatures offline, native store billing unless separately approved, guaranteed location authenticity, automatic OCR/edge detection unless listed.

## 2. Principles

1. The API contract is the only dependency; never read the database or share backend code.
2. Mobile must tolerate older and newer backends within the supported API version window (API-06, API-07).
3. Anything sensitive stored on the device is encrypted with a key in the OS secure store and is purged on sign-out, 401, account closure and expiry.
4. Verify on real devices before claiming a journey works; Expo Go and emulators are partial evidence only (no Play services location, no native dictation).
5. Payments, calls and push are built behind the same simulated-driver approach as the portal until owner inputs arrive.

## 3. Milestone map

Payment shares match the commercial milestones; mobile work is part of each gate.

| # | PRD gate (mobile part) | Mobile deliverable | Mobile state (9 Dec 2026) |
| --- | --- | --- | --- |
| M1 | Kickoff; feasibility proofs agreed | Toolchain, device matrix, native feasibility list | Expo SDK 58 app runs on emulator; dev build, iOS, physical device not proven |
| M2 | Lawyer/Law Firm on Android and iOS | Lawyer app complete incl. PL-07, PL-08 | Android emulator: substantial; iOS not built; physical device not tested |
| M3 | Client on Android and iOS | Client app complete incl. booking/payments/calls | Partly built; unaudited |
| M4 | Store delivery with owner accounts | Release builds, listings, submissions | Not started (owner accounts needed) |
| M5 | UAT on devices | Installable builds, device UAT, fixes | Not started |

## 4. Milestones in detail

IDs refer to [BACKLOG.md](BACKLOG.md) unless prefixed by a portal area (API, PUSH, RT, PAY, CALL), which are in [../portal/BACKLOG.md](../portal/BACKLOG.md).

### M1 — Foundation and feasibility

- **Objective:** prove the mobile toolchain and the riskiest native capabilities early.
- **In scope:** Expo project, secure token store, API client, navigation; feasibility proofs for dictation, encrypted offline store, camera/GPS, push, WebRTC; target device/OS matrix.
- **Work packages:** MOB-DEV (development build), MOB-PARITY (matrix), OI-9 (speech samples and device matrix input).
- **Acceptance:** app runs against a backend on emulator and one physical device; list of proven/unproven native capabilities agreed with the client.
- **Evidence:** `docs/evidence/m1/mobile-feasibility.md` with device models and results.
- **Current state:** emulator only; encrypted offline store, scanner and GPS stamp proven on emulator; dictation, push, WebRTC unproven.
- **Exit checklist:** [ ] dev build installed on a physical Android [ ] feasibility table filled [ ] device matrix approved.

### M2 — Lawyer app (Android + iOS)

- **Objective:** a Lawyer or Law Firm member can do everything in LW-01..06, PL-01..08 that the PRD places on mobile.
- **Screens built (Android emulator):** sign in/register, dashboard, practices and team, groups chat, clients, cases, case detail, fees, calendar, files, shared-with-me, drafts (create, edit, version, PDF), signature capture and placement, scanner and GPS photo, offline drafts, chat, notifications, lawyer directory/detail, bookings, earnings, billing/plans, checkout/receipt (simulated), support tickets, consultation availability.
- **Open work:** MOB-DICT, MOB-OFF-1/2, MOB-SIG, MOB-CHAT-ATT, MOB-GPS, MOB-MFA, MOB-PROFILE, MOB-CRED, MOB-DELETE, MOB-IOS, MOB-PARITY cells; push (PUSH-01..03 + MOB-PUSH); realtime (RT-02); calls (CALL-02) when enabled.
- **Dependencies:** dev build (MOB-DEV), physical Android and an iPhone with macOS/Xcode (OI-11), speech samples (OI-9), push accounts (OI-6), TURN (OI-7), ICICI for real checkout.
- **Acceptance criteria:**
  1. Every Lawyer journey in the parity matrix passes on Android emulator, one physical Android and one iPhone ([../../evidence/PARITY-MATRIX.md](../../evidence/PARITY-MATRIX.md)).
  2. PL-08: keep offline, edit offline, restart app, sync after reconnect, conflict choice (use server / save mine as new), expiry purge, logout purge, revoked-access refusal. No offline payments, final exports or signature reuse.
  3. PL-07: multi-page scan, crop, PDF; GPS permission denied/inaccurate/stale states shown; real fix on a device.
  4. PL-03: dictation consented, transcript reviewed before insert, fallbacks keep existing text.
  5. PL-04: capture, background removal review, selected/all-page placement, consent record, new unsigned version after edit.
  6. Security: token and offline data not readable outside the app; no secrets in logs.
- **Evidence:** `docs/evidence/m2/mobile/` (device model/OS, build id, screenshots or recordings per journey).
- **Current state:** see [STATUS.md](STATUS.md) §2; offline edit+sync, scanner/GPS, signature, groups verified on emulator; Support and Availability built but device-unchecked.
- **Exit checklist:** [ ] parity matrix Lawyer cells green [ ] physical-device pass [ ] iOS build and pass [ ] push/dictation either verified or deferred in writing.

### M3 — Client app (Android + iOS)

- **Objective:** a Client can use all CL-01..03 and TX journeys on mobile.
- **In scope:** registration and language selector, dashboard, profile, shared-with-me, support, lawyer directory and contact, booking and checkout, receipts, applications and private drafts, chat and calls, notifications.
- **Work packages:** CLI-01 (audit), CLI-03 (mobile gaps), CLI-05 (one app or two), MOB-CALL, PAY-* client checkout, store-policy review for payments (PRD §11.2).
- **Dependencies:** D-12 decision; ICICI; TURN; Apple/Google payment-route review.
- **Acceptance criteria:** each CL journey passes on both platforms; cross-client data denial; booking and refund flows against sandbox; calls only for eligible paid bookings.
- **Evidence:** `docs/evidence/m3/mobile/`.
- **Current state:** Client journeys partly reachable through the shared app; no Client-specific audit or device test.
- **Exit checklist:** [ ] CLI-01 audit [ ] gaps closed [ ] one-vs-two apps decided and applied [ ] payment route approved.

### M4 — Store delivery

- **Objective:** installable, signed, store-ready builds submitted through the owner's accounts.
- **In scope:** bundle ids, names, icons, privacy strings; EAS profiles (development/preview/production); signing; store listings, privacy policy URL, data-safety (Google) and privacy-nutrition (Apple) forms; review notes and test access; phased rollout; crash reporting; minimum-version gate.
- **Work packages:** REL-01..05 ([../portal/BACKLOG.md](../portal/BACKLOG.md)), API-07, MOB-REL (below in backlog).
- **Dependencies:** Play and Apple developer accounts funded by the Platform Owner (OI-11), branding and listing content, public deletion URL and privacy policy.
- **Acceptance criteria:** release builds install and pass smoke test; submissions made; outcomes recorded honestly. Store timing is external — submission is the obligation, publication is not claimed until it happens.
- **Evidence:** `docs/evidence/m4/mobile/` (build ids, submission receipts, review outcomes).
- **Current state:** not started.
- **Exit checklist:** [ ] accounts available [ ] builds signed [ ] listings complete [ ] submissions made.

### M5 — UAT on devices

- **Objective:** client verifies the apps on agreed devices during the 14-day UAT.
- **In scope:** UAT builds (TestFlight/internal testing), scenario log, defect triage, fixes and retests.
- **Work packages:** UAT-01..04 (portal backlog), mobile defects raised as `MOB-FIX-nn`.
- **Acceptance criteria:** release-blocking mobile defects closed and retested; included in the written acceptance.
- **Evidence:** UAT log and retest status in `docs/evidence/m5/`.
- **Current state:** not started.
- **Exit checklist:** [ ] test builds distributed [ ] defect log maintained [ ] retests passed.

## 5. Sequencing

1. Now (no external dependency): MOB-OFF-1/2, MOB-SIG, MOB-CHAT-ATT, finish missing Lawyer screens (MOB-PROFILE, MOB-CRED, MOB-DELETE, MOB-MFA), API-01/03 so mobile is protected from web changes.
2. Needs a dev build or device: MOB-DEV, MOB-DICT, MOB-GPS.
3. Needs owner or accounts: iOS, push, calls, real payments, store work.
4. Client app audit (CLI-01/03) in parallel once Lawyer screens settle.

## 6. Change control

New screens, devices, languages or offline scope beyond PL-08 are changes under the PRD change clause. Record them in [../shared/RISKS-AND-DECISIONS.md](../shared/RISKS-AND-DECISIONS.md). Deviations already recorded: React Navigation instead of Expo Router (D-12), encrypted files instead of SQLite (D-11).

## 7. Related documents

[ARCHITECTURE.md](ARCHITECTURE.md) · [STATUS.md](STATUS.md) · [PENDING.md](PENDING.md) · [BACKLOG.md](BACKLOG.md) · [TESTING.md](TESTING.md) · [RELEASE.md](RELEASE.md)

## 8. How this file is kept current

Edit this file, [STATUS.md](STATUS.md), [PENDING.md](PENDING.md) and the backlog row in the **same change** whenever a screen is added, a milestone's scope or acceptance changes, a device result arrives, or a decision is made. Update "Last reviewed". Only the client can mark something `Accepted`.
