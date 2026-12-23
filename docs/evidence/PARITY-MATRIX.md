# Lawyer surface parity matrix (MOB-PARITY)

Date: 9 December 2026. Built from `admin/routes/api.php` page routes against `website/` (Blade over the API) and `mobile/src/screens`. "Built" = code exists and typechecks; it is **not** device-verified unless stated. iOS is not built or tested in any row.

| Journey | Web | Android app | Notes |
| --- | --- | --- | --- |
| Sign up / sign in / reset | Verified (automated) | Built (sign in, register) | Mobile forgot-password, security/MFA and account screens built (9 Dec); only Security/Account settings seen on emulator, MFA flag off locally |
| Dashboard | Verified (automated) | Built | |
| Notifications | Verified (automated) | Built | No push (OI-6) |
| Practices, team, roles | Verified (automated) | Built | |
| Clients | Verified (automated) | Built | |
| Cases, fees, hearings | Verified (automated) | Built | Device regression pending |
| Calendar, tasks | Verified (automated) | Built | |
| Files, sharing, shared-with-me | Verified (automated) | Built (upload via picker) | Gallery picker not device-checked |
| Drafts: create, edit, versions, PDF | Verified (automated) | Verified (emulator) | |
| Signatures | Verified (automated) | Built | Real photo check pending |
| Offline drafts | n/a | Verified (emulator, edit+sync) | Conflict and restart/expiry unverified |
| Scanner / GPS photo | n/a | Verified (emulator) | Real GPS fix pending |
| Chat 1:1 and firm groups | Verified (automated) | Built; groups verified (emulator) | Live Reverb run pending |
| Bookings, earnings, billing | Simulated | Built (simulator) | Real flow needs ICICI (OI-1) |
| **Support tickets** | Verified (automated) | Built 9 Dec (typecheck, lint) | Not run on a device: emulator would not start (low disk) |
| **Consultation availability** | Verified (automated) | Built 9 Dec (typecheck, lint) | Same |
| Lawyer profile edit / submit | Verified (automated) | **Missing** | Backlog MOB-PROFILE |
| Security (MFA, sessions) | Verified (automated) | **Missing** | Backlog MOB-SEC |
| Account deletion | Verified (automated) | **Missing** | Backlog MOB-DELETE |
| Credential upload / status | Verified (automated) | **Missing** | Backlog MOB-CRED |
| Calls | Deferred | Deferred | Needs TURN (OI-7) |

14 December 2026 emulator pass (Meet links, bookings, chat, alerts, client My documents, cases, drafts): see docs/plan/mobile/STATUS.md.
