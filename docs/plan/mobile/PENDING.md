# Mobile — Pending work

Updated 9 December 2026. Everything still open for the mobile app. IDs → [BACKLOG.md](BACKLOG.md) (portal IDs → [../portal/BACKLOG.md](../portal/BACKLOG.md)). Remove a line only when its row is verified and [STATUS.md](STATUS.md) is updated.

## 1. Can start now

| Item | Milestone |
| --- | --- |
| Run TalkBack and VoiceOver on physical devices, and extend the large-font / small-phone check to the screens not yet covered, including sign-in and iOS Dynamic Type ([DESIGN-SYSTEM.md](DESIGN-SYSTEM.md) §6) | M2 |
| Device-check what is still unexercised: credential file upload, profile submit/publish, slot withdraw, deletion request, forgot-password, MFA (needs MFA enabled in config) | M2 |
| MOB-OFF-1/2 verify offline conflict, restart, expiry and purge paths | M2 |
| MOB-SIG, MOB-CHAT-ATT checks | M2 |
| MOB-RT with RT-01/02 (realtime client with polling fallback) | M2 |
| MOB-PUSH after PUSH-01/02 (fake sender first) | M2 |
| API-01/03 so mobile is protected from web changes | M2 |
| CLI-01 Client audit (shared with portal) | M3 |

## 2. Needs a development build or a physical device

MOB-DEV (dev client), MOB-DICT (native dictation), MOB-GPS (real GPS fix), physical-device pass of every Lawyer journey.

## 3. Blocked on the owner

| Input | Blocks |
| --- | --- |
| OI-9 speech samples and device matrix | MOB-DICT, MOB-PARITY cells |
| OI-11 Apple and Google developer accounts; macOS/Xcode | MOB-IOS, MOB-REL, REL-01..05 |
| OI-6 push provider accounts | PUSH-03, MOB-PUSH live |
| OI-7 TURN service | MOB-CALL |
| OI-1 ICICI and store-policy review of payment routes | Real checkout on mobile |
| OI-12 offline limits (provisional 5 copies / 7 days) | Final PL-08 policy |
| D-12 one app or two products | MOB-CLIENT, MOB-LANG, store listings |

## 4. Known limits and debts

| Item | Note |
| --- | --- |
| Expo Go cannot do Play-services location or native dictation | Need a development build |
| Offline store uses encrypted files, not SQLite | Recorded deviation D-11 |
| Screens depend on API page envelopes | API-02 resources will reduce coupling |
| Automatic page-edge detection not built | Only if the PRD requires it (MOB-SCAN-2) |
| Only one real device class tested (emulator) | Device matrix needed (OI-9) |
