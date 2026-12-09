# Portal — Architecture

Cross-system view (context diagram, hard rules, realtime, security posture): [../shared/ARCHITECTURE.md](../shared/ARCHITECTURE.md). Code layout and module map: [PACKAGES-AND-MODULES.md](PACKAGES-AND-MODULES.md). This file covers the portal specifically. Last reviewed 9 December 2026; update it when any of the decisions below change (and add an ADR in `docs/architecture/`).

## 1. Components

```mermaid
flowchart LR
  subgraph Portal["portal/ (one git repo folder)"]
    ADM["admin/<br/>Backend + Admin panel + /api/v1"]
    WEB["website/<br/>Lawyer, Law firm, Client panel (thin)"]
    PKG["packages/platform<br/>rules, migrations, views"]
    ST[("storage/<br/>private files")]
  end
  DB[("MySQL")]
  MOB["mobile/ (separate)"]
  WEB -- "HTTPS + bearer token" --> ADM
  MOB -- "HTTPS + bearer token" --> ADM
  ADM --> DB
  ADM --> ST
  PKG -. loaded by .-> ADM
  PKG -. views loaded by .-> WEB
```

| Component | Responsibility | Must not |
| --- | --- | --- |
| `portal/admin` | Database, migrations, queues, scheduler, Reverb, REST API, Admin panel, file store, audit | Render Lawyer/Client pages itself (the website does) |
| `portal/website` | Render panels from API data; keep only the user's API token in its session; relay form posts | Open a database connection; hold business rules |
| `portal/packages/platform` | Business rules, controllers shared by API and Blade, models, payments interface, document engine, migrations | Have its own web server; contain app-specific routes |

## 2. Decisions that shape the portal

| Decision | Source | Consequence |
| --- | --- | --- |
| Separate Laravel apps for Admin and website | ADR-001 | Different app keys, cookies, login scopes, routes |
| Admin is the single backend and API | ADR-003 | Migrations/queues/scheduler/Reverb run from `portal/admin` only |
| Realtime chat on Laravel Reverb with polling fallback | ADR-002 | `BROADCAST_CONNECTION=reverb` plus `reverb:start`; otherwise polling |
| `portal/` folder groups admin, website, packages, storage | ADR-004 | One git repo; separate run commands (`tools/run-*.ps1`) |
| Path-repository package, copied not symlinked | composer.json | After package edits run `sh tools/refresh-platform.sh` |

## 3. Request flow (user panel)

1. Browser → `website` route (session cookie of the website).
2. `website` calls `BACKEND_API_URL` with `Authorization: Bearer <token>` and receives a **page envelope** `{__page, data, user, chrome, view, flash}` or a redirect envelope.
3. `website` renders the shared Blade view with that data, or follows the redirect.
4. Form posts are relayed to the API; validation errors come back as 422 and are shown on the page.

Debt: envelopes mirror Blade views, so mobile depends on their shape. Target: versioned JSON resources and OpenAPI (API-01..03).

## 4. Data and files

- One MySQL schema, migrated only from `portal/admin`. Invariants: [../shared/DATA-MODEL.md](../shared/DATA-MODEL.md).
- Private files under `portal/storage/private` (dev) or private object storage (production, S3 per PRD); short-lived signed links; malware scan gate before a file becomes available.
- Audit events are append-only (DB triggers; privilege to be confirmed on the real server, OPS-05).

## 5. Background work

| Job | Trigger | Notes |
| --- | --- | --- |
| Credential and file scanning | Upload | Fails closed: files stay private/unavailable |
| Notifications and email | Domain events | De-duplicated, bounded retries |
| Reminders | `schedule:work` every minute | `platform:send-reminders` |
| Slot reservation expiry | Every minute | `platform:expire-reservations` |
| Reconciliation (planned) | Scheduled | PAY-30 |

Local runs use synchronous queues; production runs a supervised worker (OPS-07).

## 6. Integrations (all behind interfaces)

| Integration | Interface | Status |
| --- | --- | --- |
| ICICI payments | `Payments\Gateway` | `SimulatedGateway` only; real adapter blocked (OI-1) |
| Email | Laravel mail | Mailpit locally; production provider blocked (OI-6) |
| Push (FCM/APNs) | Sender abstraction (planned PUSH-02) | Not built |
| WebRTC TURN | Call session model (planned CALL-01) | Not built; TURN blocked (OI-7) |
| Malware scanner | `ScanStoredFile`, `ScanCredential` jobs | ClamAV portable locally |

## 7. Deployment topology (target)

Two Laravel sites (backend+Admin, website) on separate hosts or vhosts, MySQL (RDS in the PRD), private object storage, queue worker, scheduler, Reverb process, TURN, SES email. Details and gaps: [RELEASE.md](RELEASE.md).

## 8. Security controls specific to the portal

Throttled sign-in, optional MFA, device sign-out, signed email links, per-route throttles, closed-account block, deletion lifecycle, tenant checks on every query, private storage, audit trail. Test list: [../shared/QUALITY-AND-TEST-PLAN.md](../shared/QUALITY-AND-TEST-PLAN.md) §6.

## 9. Open architecture work

API-01..07 (contract), OPS-05 (audit triggers on real DB), OPS-07 (process supervision), PUSH/CALL adapters, move the browser test harness to the thin-website model (WEB-01).
