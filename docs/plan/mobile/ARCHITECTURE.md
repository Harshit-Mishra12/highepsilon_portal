# Mobile — Architecture

Cross-system view: [../shared/ARCHITECTURE.md](../shared/ARCHITECTURE.md) and the API rules in [../shared/API-CONTRACT.md](../shared/API-CONTRACT.md). Last reviewed 9 December 2026; update when a decision below changes and record deviations in [../shared/RISKS-AND-DECISIONS.md](../shared/RISKS-AND-DECISIONS.md).

## 1. Position in the system

```mermaid
flowchart LR
  APP["mobile/ Expo app"] -- "HTTPS /api/v1 + bearer" --> API["portal/admin API"]
  APP -. "websocket (planned)" .-> RV["Reverb"]
  APP -. "push (planned)" .-> PUSH["FCM / APNs"]
  APP -. "WebRTC (planned)" .-> TURN["TURN"]
  APP --- SEC[("SecureStore: token + offline key")]
  APP --- FS[("App file store: encrypted offline drafts")]
```

The app owns no business rules. It renders what the API returns and queues only the offline edits the PRD allows (PL-08).

## 2. Stack

Expo SDK 58, React Native 0.88, React 19, TypeScript; React Navigation (stack + bottom tabs); `expo-secure-store`, `expo-file-system` (File/Directory/Paths), `expo-image-picker`, `expo-location`, `expo-image-manipulator`, `react-native-view-shot`, `expo-crypto`, `@noble/ciphers`, `expo-document-picker`, `expo-sharing`. Deviations from the repo's own `mobile/AGENTS.md` (Expo Router suggested) are deliberate: D-12.

## 3. Layers

| Layer | Files | Rule |
| --- | --- | --- |
| Network | `src/api.ts` | The only network code: `request`, `page`, `act`, `upload`, `decode`, `dt`; `ApiError` (`status 0` = no network); base URL from `EXPO_PUBLIC_API_URL` or `extra.apiUrl` |
| Session | `src/auth.tsx` | Token in SecureStore; cleared on sign-out and on a 401; offline data purged with it |
| Data hook | `src/usePage.ts` | Loads a page endpoint and reloads on path change |
| UI kit | `src/ui.tsx` | `Screen`, `Card`, `Button`, `Field`, `Chips`, `Pager`, `Notice` |
| Screens | `src/screens/*` | One file per journey; no business rules |
| Offline | `src/offline.ts` | Encrypted drafts (XChaCha20-Poly1305), key in SecureStore; statuses saved/pending/synced/failed/conflict; sync reuses server idempotency (`change_key`) and conflict semantics (409 on `base_revision` mismatch, `/fork` for "(my version)") |
| Capture | `Scanner.tsx`, `SigThumb.tsx`, `DraftSign.tsx` | Camera/gallery/GPS; images processed on device, uploaded through the file API |

## 4. API usage rules

1. Every write that can be retried carries an idempotency key (`upload_key`, `change_key`, chat send key, payment ref).
2. Treat unknown fields as additive; never depend on field order; handle `409`, `422`, `401`, `403`, network failure (`status 0`) explicitly.
3. Tokens expire (`API_TOKEN_DAYS`); a 401 signs the user out and purges local data.
4. Supported API window and minimum app version come from `/chrome` once API-07 exists.

## 5. Offline (PL-08) design

- Scope: Lawyer-only; draft text and form values only; provisional limits 5 copies / 7 days (D-11, OI-12).
- Storage: encrypted files rather than SQLite/SQLCipher (recorded deviation, D-11).
- Never offline: payments, final exports, signature reuse, anything outside drafts.
- Purged on: sign-out, 401, account closure, expiry, revoked access found at sync.
- Open: conflict, restart and expiry verified on a device (MOB-OFF-1/2).

## 6. Security

Token and offline key only in SecureStore; no secrets or document text in logs; no private facts in notification text; screenshots of sensitive screens are a product decision still open; certificate pinning not planned (decision to record if required).

## 7. Native capabilities and limits

| Capability | Status | Constraint |
| --- | --- | --- |
| Camera, gallery, image manipulation | Built | Real-photo checks pending (MOB-SIG) |
| GPS photo | Built | Emulator has no Play services; real fix needs a device (MOB-GPS) |
| Dictation | Not built | Needs a development build (MOB-DEV) and speech samples (OI-9) |
| Push | Not built | Needs PUSH-01..03 and provider accounts (OI-6) |
| WebRTC | Not built | Needs TURN (OI-7) and a dev build |
| Biometric unlock | Not planned | Out of PRD unless added by change control |

## 8. Builds and environments

Local: `tools/run-mobile.ps1 -Android` (Expo Go on emulator). Development client and EAS profiles are planned (MOB-DEV, REL-01); see [RELEASE.md](RELEASE.md).
