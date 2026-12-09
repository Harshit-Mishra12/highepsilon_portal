# Mobile backlog (Expo app)

Same row format and Definition of Done as the portal backlog ([../portal/BACKLOG.md](../portal/BACKLOG.md)). A "Depends" entry that is not a `MOB-*` ID is a backend slice in the portal backlog.

## P2 — Lawyer app completion

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| MOB-DEV | Development build (`expo-dev-client`) for Android; document `eas build --profile development` and local run | M | — | Installable build runs the app; native modules load | Not started |
| MOB-DICT | Native dictation in editor (reporting, consent, fallbacks like web) | L | MOB-DEV, OI-9 | Works on device in Hindi and English; denied-permission and offline states handled | Not started |
| MOB-OFF-1 | Verify offline **conflict** paths on device (use server version, save mine as new draft) | S | — | Both choices tested with evidence | Not started |
| MOB-OFF-2 | Verify restart persistence, expiry purge, sign-out purge, 401 purge | S | — | Scenarios recorded | Not started |
| MOB-OFF-3 | Optional batch sync endpoint | M | API-01 | Only if per-draft sync proves slow; decision logged | Not started |
| MOB-SIG | Signature from camera and gallery on device; placement check | S | MOB-DEV | Captured image appears in final PDF | Not started |
| MOB-CHAT-ATT | Chat attachment on emulator/device | S | — | Upload, scan gate, download, revoke tested | Not started |
| MOB-GPS | Real GPS fix on a physical device; stamp accuracy rules | S | physical device | Fix, stale (>2 min) and low-accuracy (>100 m) rules enforced | Not started |
| MOB-SCAN-2 | Automatic page-edge detection (only if the PRD requires it; else keep manual) | M | PRD check | Decision recorded; if built, tested on varied pages | Not started |
| MOB-MFA | MFA screens and recovery codes on mobile | M | — | Enrol, sign-in with code, disable, recovery | Built; only the "not enabled" state seen on device |
| MOB-PARITY | Build the parity matrix (role × journey × surface) and fill it with evidence | M | — | Matrix in `docs/evidence/`; every Lawyer cell green or tracked | Built ([matrix](../../evidence/PARITY-MATRIX.md)); cells still open |
| MOB-SUPPORT | Support tickets on mobile (create, list, reply) | S | — | Created on device, reply visible on web | Verified (emulator): create and reply |
| MOB-AVAIL | Lawyer availability slots on mobile (add, withdraw) | S | — | Slot added on device appears on web and in booking | Verified (emulator): add slot; withdraw and web/booking visibility not checked |
| MOB-PROFILE | Lawyer profile edit/submit/visibility on mobile | M | — | Edit, submit for review, publish toggle | Built; load and save-draft verified (emulator) |
| MOB-CRED | Credential upload and status on mobile | M | — | Upload, scan gate, status shown | Built; status verified (emulator), upload not |
| MOB-DELETE | Account deletion request on mobile | S | — | Request and confirm flow | Built; backend validation tested, screen not exercised on device |
| MOB-IOS | iOS build and smoke test | L | OI-11 (Apple account, macOS) | Installable build; parity cells for iOS | Blocked (owner) |

## Milestone-linked mobile slices (added 9 Dec 2026)

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| MOB-PUSH | Register device token, handle foreground/background push, deep-link to the referenced screen | M | PUSH-01, PUSH-02, MOB-DEV | Push received on device; tap opens the right screen; payload holds references only | Not started |
| MOB-RT | Realtime chat client with polling fallback | M | RT-01, RT-02 | Message appears live; fallback proven when socket is blocked | Not started |
| MOB-CALL | WebRTC call screen, permissions, reconnect, TURN | L | CALL-01, CALL-02, OI-7, MOB-DEV | Two-device call proof over TURN; failure states shown | Blocked (owner) |
| MOB-CLIENT | Client journeys on mobile from the CLI-01 audit (gaps list) | L | CLI-01, CLI-05 | Every CL journey passes on device | Not started |
| MOB-LANG | Client interface-language selector | S | CLI-05 | Selector persists; strings translated for agreed languages | Not started |
| MOB-REL | Bundle ids, icons, privacy strings, EAS release profile, crash reporting | M | REL-01, OI-11 | Signed release build installs and passes smoke test | Blocked (owner) |
| MOB-TEST | Unit tests for `offline.ts` and `api.ts` (Jest) in CI | M | — | Encryption round-trip, queue, conflict and purge covered | Verified (automated) locally; CI wiring pending |
| MOB-FIX-nn | Mobile defects found in UAT (one row per defect) | — | UAT-02 | Fixed and retested | Not started |

## Count

24 slices in this file. Update this count when rows are added or removed.
