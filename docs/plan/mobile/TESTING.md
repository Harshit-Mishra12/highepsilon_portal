# Mobile — Testing

General rules (Definition of Done, release gates, security list, defect policy, evidence rules): [../shared/QUALITY-AND-TEST-PLAN.md](../shared/QUALITY-AND-TEST-PLAN.md). This file is the mobile layer. Update it when a command, device or scenario changes.

## 1. Commands

```powershell
cd mobile; npx tsc --noEmit      # type check
cd mobile; npx eslint src App.tsx  # lint (0 errors required)
powershell -File tools/run-mobile.ps1 -Android   # run against the local backend on an emulator
```

Unit tests run with `cd mobile; npm test` (Jest via jest-expo, 29 tests: `offline.ts` encryption/queue/conflict/expiry/purge, `api.ts` decode/error mapping/date parsing). There is no automated UI test suite; screens are checked on the emulator (see STATUS). The portal side guards the screen data contract with `portal/admin/tests/Feature/MobileContractTest.php`.

## 2. Evidence levels

| Level | Meaning | May be called |
| --- | --- | --- |
| Typecheck/lint | Code compiles | "Built" |
| Emulator | Android emulator with Expo Go | "Verified (emulator)" — partial |
| Device | Real phone, release-like build | "Verified (device)" |
| Client | Client accepted in writing | "Accepted (client)" |

## 3. Device matrix (to be agreed with the client, OI-9)

| Device | OS | Role | Status |
| --- | --- | --- | --- |
| Pixel 5 emulator | Android 11 (API 30), no Play services | Development | In use (cannot start 9 Dec: low disk) |
| Physical Android (mid-range) | Agreed version | Primary Android check | Not available |
| Physical Android (low-end) | Agreed version | Performance, memory | Not available |
| iPhone | Agreed iOS | Primary iOS check | Not available (needs macOS/Xcode) |

## 4. Scenario sets

### 4.1 Offline drafts (PL-08)

| # | Scenario | Result |
| --- | --- | --- |
| 1 | Keep a draft offline; read it with the server stopped | Emulator pass |
| 2 | Edit offline; queue; sync after reconnect; revision incremented | Emulator pass |
| 3 | Conflict: server changed meanwhile → "use server" | Not run |
| 4 | Conflict → "save mine as new draft" | Not run |
| 5 | Restart app; copy still present and decryptable | Not run |
| 6 | Expiry after the configured days purges the copy | Not run |
| 7 | Sign-out purges all copies | Not run |
| 8 | 401 purges all copies | Not run |
| 9 | Access revoked on server → sync reports revoked, copy removed | Not run |
| 10 | Copy limit enforced (provisional 5) | Not run |
| 11 | No payment/export/signature reuse offline | Not run |

### 4.2 Capture (PL-07, PL-04)

Multi-page scan and PDF (emulator pass); crop; GPS permission denied; accuracy poor; stale fix; real GPS fix (device only); signature from camera, from gallery, background-removal review, placement on selected/all pages, consent record, new version after edit.

### 4.3 Dictation (PL-03)

English, Hindi and mixed speech on each target OS; permission denied; recognizer unavailable; network loss; existing text preserved; consent shown. Blocked until MOB-DEV and OI-9.

### 4.4 Network and lifecycle

Airplane mode on every screen (clear message, no crash); slow network (timeouts at 20 s); app background/foreground; token expiry; backend 5xx; API older/newer than app (API-07).

### 4.5 Security

Token and offline key only in SecureStore; no secrets or document text in logs; deep links do not bypass auth; sign-out clears state; no private facts in push text.

## 5. Parity

The role × journey × surface matrix is [../../evidence/PARITY-MATRIX.md](../../evidence/PARITY-MATRIX.md). Every cell needs evidence before the milestone is presented.

## 6. Evidence storage

`docs/evidence/<milestone>/mobile/` with device model, OS, build id, date, scenario, result and screenshot or recording. Never include real personal data.

## 7. Backlog item

| ID | Work | Size | Depends | Acceptance | Status |
| --- | --- | --- | --- | --- | --- |
| MOB-TEST | Unit tests for `offline.ts` and `api.ts` (Jest), run in CI | M | — | Tests green in CI; encryption round-trip, queue, conflict and purge covered | Verified (automated) locally, 29 tests; not yet wired into CI |
