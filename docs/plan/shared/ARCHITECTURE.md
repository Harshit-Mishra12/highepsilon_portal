# 01 — Architecture

Governing ADRs: [ADR-001](../../architecture/ADR-001-SEPARATE-LARAVEL-APPLICATIONS.md) (separate Laravel apps), [ADR-002](../../architecture/ADR-002-REALTIME-CHAT-LARAVEL-REVERB.md) (Reverb realtime), [ADR-003](../../architecture/ADR-003-ADMIN-SINGLE-BACKEND-API.md) (Admin is the single backend).

## 1. System context

```mermaid
flowchart LR
  subgraph Clients
    W[Website<br/>Blade, thin client]
    M[Mobile app<br/>Expo / React Native<br/>Android + iOS]
  end
  subgraph Backend["portal/admin/ (single backend)"]
    API["REST /api/v1<br/>Sanctum bearer"]
    ADM[Admin panel<br/>Blade, staff]
    Q[Queues + scheduler]
    RV[Reverb<br/>websockets]
  end
  PKG["portal/packages/platform<br/>shared rules, migrations,<br/>controllers, documents"]
  DB[(MySQL)]
  FS[(Private file storage)]
  EXT["Providers<br/>ICICI payments, email,<br/>push, TURN, ClamAV"]
  W -->|HTTPS + token| API
  M -->|HTTPS + token| API
  M <-->|wss| RV
  W <-->|wss| RV
  API --> PKG
  ADM --> PKG
  Q --> PKG
  PKG --> DB
  PKG --> FS
  PKG --> EXT
```

## 2. Applications

| Path | Role | Owns | Must not |
| --- | --- | --- | --- |
| `portal/admin/` | Single backend and staff panel | Database, migrations run, queues, scheduler, Reverb, `/api/v1`, Admin Blade UI, Admin-only controllers (governance, templates, operations, transactions, lifecycle) | Trust a client for authorisation |
| `portal/website/` | Public site, Lawyer and Client web | Blade views, the signed-in user's API token in its session, calls `BACKEND_API_URL` | Hold a database, run business rules, share cookies or keys with Admin |
| `mobile/` | Expo app (Lawyer and Client journeys in one codebase today) | Screens, secure token storage, offline draft store, scanner/GPS capture | Store anything beyond the agreed offline scope; bypass server rules |
| `portal/packages/platform/` | Shared library | Models, migrations, controllers shared by API and Blade, document pipeline, payments abstraction, jobs, notifications, API envelope | Contain app-specific routing or secrets |

Rules carried from ADR-001 and ADR-003: keys, cookies, login scopes and routes stay separate between Admin and Website. After any change in `portal/packages/platform/`, refresh both mirrored Composer installs with `sh tools/refresh-platform.sh`. Run migrations, queue workers, `schedule:work` and `reverb:start` from `portal/admin/` only.

## 3. Layers inside the backend

1. **Transport** — routes (`portal/admin/routes/api.php`, Admin web routes), middleware (`ApiAccount`, `PageResponse`, `ActiveAccount`, throttles, signed URLs).
2. **Controllers** — `portal/packages/platform/src/Http/Controllers/*`. They authorise first (`PracticeAccess`, `Access`, `Chat::access`) and then act.
3. **Domain services** — `Services/TeamService`, `Documents/*` (TemplateEngine, PdfRenderer, SignatureImage), `Payments/*` (Gateway, Settlement, SimulatedGateway).
4. **Persistence** — query builder and models over MySQL; immutable revisions; audit rows (`Audit::record`).
5. **Async** — queue jobs (`ScanStoredFile`, `ScanCredential`), scheduled reminders and heartbeats, notifications (`Notifications/*`), events (`Events/*`).

## 4. Cross-cutting design rules (non-negotiable)

| Rule | Why | Where enforced |
| --- | --- | --- |
| Server decides access on every path (HTTP, socket auth, file download) | Tenant isolation and revocation | `PracticeAccess::allows/require`, `Chat::access`, channel auth in `channels.php` |
| Writes that can be retried carry an idempotency key | Flaky mobile networks | `upload_key` (files), `change_key` (drafts), chat send keys, payment refs |
| Optimistic concurrency on editable records | No silent overwrite | `base_revision` on drafts; HTTP 409 on conflict; `/fork` saves a separate copy |
| Immutable history for legal content | Reviewed text must not change after approval | Draft revisions, template versions, output digests, signature consent bound to revision digest |
| Files are private by default and gated by a scan | Malware and leakage | `ScanStoredFile`, stored outside web root, audited preview/download |
| Money moves only through the gateway interface | Provider can change; simulation stays safe | `Payments\Gateway`, `SimulatedGateway`; real ICICI behind owner-supplied docs |
| Audit every sensitive action | Disputes and compliance | `Audit::record`, audit filters and export in Admin |
| No private payload in logs or notifications | Privacy | Notification templates carry references, not content |
| Queued side effects dispatch after commit | No ghost jobs | Laravel after-commit dispatch |

## 5. Realtime

Reverb serves private channels authorised by the same eligibility rules as HTTP. Chat falls back to polling (`/messages/{id}/poll`). A live Reverb process under load has **not** been run yet (see [BACKLOG](../portal/BACKLOG.md) RT-01).

## 6. Mobile architecture

- React Navigation stack plus bottom tabs (the repo `mobile/AGENTS.md` recommends Expo Router; the deviation is deliberate and recorded in [10](RISKS-AND-DECISIONS.md) D-12).
- `src/api.ts` is the only network layer: `request / page / act / upload / dt / decode`, `ApiError` (`status 0` = no network).
- Token in `expo-secure-store`; cleared on sign-out and on a 401.
- Offline drafts: encrypted files (XChaCha20-Poly1305, key in SecureStore) holding only a draft's text and form values; sync reuses server idempotency and conflict semantics. Deviation from the spec's encrypted SQLite is recorded in D-11.
- Expo Go limits what can run (no Play-services location, no native dictation). A development build is required for those; see BACKLOG MOB-DEV.

## 7. Security posture (summary)

Bearer tokens with throttled sign-in, optional two-step sign-in and device sign-out, signed URLs for email links, per-route throttles, closed-account sign-in block, deletion lifecycle, audit. Detailed test coverage and open items are in [08](QUALITY-AND-TEST-PLAN.md).

## 8. Known architecture debts

1. The API returns page envelopes that mirror Blade views. Mobile depends on their shape. Plan: stable, versioned JSON resources and an OpenAPI description ([03](API-CONTRACT.md), API-01..03).
2. Audit-log database triggers need DB privileges that must be confirmed on the real server.
3. No commits exist yet in this repository, so history, CI and review are not in effect (see [10](RISKS-AND-DECISIONS.md) R-01).
