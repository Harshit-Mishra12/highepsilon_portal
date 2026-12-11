# 02 — Packages and Modules

## 1. Repository map

```
portal/                      ONE repo folder for the web side (admin + user panel + shared code)
  admin/                     Laravel — single backend, Admin panel, /api/v1
  website/                   Laravel — user panel (Lawyer/Client/Law firm), thin Blade client, no database
  packages/platform/         Shared PHP package (highepsilon/platform)
  storage/                   Private uploads, local setup, scanner (git-ignored)
mobile/                      Expo (SDK 58) React Native app, API client only
archive/                     Inactive React web source (do not extend)
docs/                        prd/, architecture/, milestones/, development/, plan/
tests/browser/               Playwright specs (Laragon config)
tools/                       run-*.ps1 commands, check-local.php, provision-local-admin.php, refresh-platform.sh
infrastructure/              laragon/ local runtime profile
.github/workflows/           ci.yml (not yet run remotely)
```


## 2. `portal/packages/platform/src` module map

| Module | Contents | Owner of |
| --- | --- | --- |
| `Http/Controllers` | Account, AccountSettings, BrowserAccount, Booking, Chat, Credential, Dictation, Draft, Earnings, File, LawyerApplication, Notice, Payment, Portal, Practice, Profile, Security, Support, TeamSetup, Workspace | Request handling shared by API and Blade |
| `Http/Middleware` | `ActiveAccount` and others | Account state gates |
| `Api` | `Api`, `AuthController`, `Chrome`, `Links`, `PageViewFactory`, `ViewData`, `Middleware/{ApiAccount,PageResponse}` | Page-envelope API layer, sign-in for tokens |
| `Documents` | `TemplateEngine`, `Templates`, `Html` (sanitiser), `PdfRenderer`, `SignatureImage` | Canonical PDF pipeline |
| `Payments` | `Gateway`, `Payments`, `Settlement`, `SimulatedGateway` | Charges, ledger, settlement; real gateway slot |
| `Services` | `TeamService` | Seats and team rules |
| `Jobs` | `ScanStoredFile`, `ScanCredential` | Virus scan gate |
| `Notifications`, `Events` | In-app and email notices, domain events | Notification fan-out |
| `Models`, `Support`, `Database`, `Console`, `Testing` | Eloquent models, `PracticeAccess`, `Audit`, helpers, commands (e.g. format import, sample plans), test helpers | Shared rules |
| `resources/views` | Blade views shared by Website and Admin (e.g. `platform::groups`) | UI shared by web surfaces |
| `database/migrations` | 15 migrations: users, cache, jobs, foundation, credentials, practice workspace, account controls, files/profiles/operations, documents, communication/lifecycle, tokens, two-step sign-in, operations controls, simulated payments, capture meta | Schema, applied from `portal/admin/` only |

### Where new code goes

| You are adding… | Put it in |
| --- | --- |
| A business rule used by API and web | `portal/packages/platform/src/Services` or the owning controller; never in `portal/website/` |
| An endpoint | Route in `portal/admin/routes/api.php`, handler in `portal/packages/platform` (or an Admin-only controller in `portal/admin/app/Http/Controllers`) |
| A table or column | New migration in `portal/packages/platform/database/migrations`; run from `portal/admin/`; never edit an applied migration |
| A staff-only screen | `portal/admin/` controller and view |
| A Lawyer/Client web page | `portal/website/` Blade view calling the API |
| A mobile screen | `mobile/src/screens`, registered in `mobile/App.tsx`, using only `src/api.ts` |
| A provider integration | Behind an interface in `Payments/` or a new `Integrations/` namespace, with a simulated implementation for tests |

After editing the package: `sh tools/refresh-platform.sh`.

## 3. Mobile modules (`mobile/src`)

| File | Responsibility |
| --- | --- |
| `api.ts` | Network layer, envelope decode, `ApiError`, multipart upload |
| `auth.tsx` | Auth context; sign-out purges offline copies and token |
| `usePage.ts` | Load-and-reload hook for page endpoints |
| `ui.tsx` | Design primitives (Screen, Card, Button, Field, Chips, Notice…) |
| `files.ts` | Open/share downloaded files |
| `offline.ts` | Encrypted offline draft store, queue, sync, conflict helpers |
| `pdf.ts` | Dependency-free JPEG-pages-to-PDF writer for scans |
| `screens/*` | Dashboard, Lawyers, LawyerDetail, Plans, Practices, Clients, Cases, CaseDetail, Calendar, Fees, Drafts, DraftCreate, DraftEdit, DraftSign, Signatures, Files, SharedWithMe, Messages, Conversation, Groups, Team, Billing, Bookings, Checkout, Receipt, Earnings, Notifications, Scanner, OfflineDrafts, Account, Login, Register |

## 4. Third-party libraries

**Backend:** Laravel (admin, website), Laravel Sanctum (tokens), Laravel Reverb (websockets), queue/cache tables on MySQL, ClamAV (portable, local) for scanning, a server-side HTML-to-PDF renderer in `PdfRenderer` with pinned fonts for Hindi canonical output, Playwright for browser tests.

**Mobile (Expo SDK 58):** `expo-secure-store`, `expo-file-system` (new `File/Directory/Paths` API), `expo-image-picker`, `expo-sharing`, `expo-location`, `expo-image-manipulator`, `react-native-view-shot`, `expo-crypto`, `@noble/ciphers`, React Navigation.

Rules: add Expo packages only with `npx expo install <pkg>`; check the matching `docs.expo.dev/versions/v58.0.0/` page before using an API (Expo changes between SDKs). Prefer Expo modules over third-party libraries. Anything with native code beyond Expo Go requires a development build.

## 5. Planned additions (no code yet)

| Package / module | Purpose | Backlog |
| --- | --- | --- |
| `expo-notifications` + device-token table | Push | PUSH-01..03 |
| `expo-speech-recognition` or equivalent (dev build) | Native dictation | MOB-DICT |
| WebRTC client + TURN server config | Calls | CALL-01..04 |
| `Integrations/Icici` implementing `Payments\Gateway` | Real payments | PAY-10..15 |
| `Integrations/Mail`, `Integrations/Push` | Production email and push | OPS-02, PUSH-01 |
| OpenAPI document + contract tests | API stability | API-01..03 |
| `expo-dev-client` + EAS profiles | Dev and release builds | MOB-DEV, REL-03 |

## 6. Dependency hygiene

- Lockfiles committed (`composer.lock`, `package-lock.json`).
- Monthly: `composer audit`, `npm audit`, `npx expo-doctor`.
- Pin the Expo SDK until a planned upgrade slice; upgrades are their own slice with full regression.
