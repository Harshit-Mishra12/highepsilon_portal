# Portal — release and operations

Last reviewed: 21 December 2026.

## 1. Environments

| Env | Purpose | Data | Status |
| --- | --- | --- | --- |
| Local (Laragon) | Daily development. Apache serves Website on 8080 and Admin on 8082; MySQL on 3307 in the current setup (3306 in older notes; check `LARAGON-LOCAL-SETUP.md`); Mailpit 1025/8025; portable ClamAV | Synthetic only | Working |
| CI | Clean-checkout tests | Ephemeral test DB | Configured, not yet run remotely |
| Staging | Production-like rehearsal, demos, UAT | Synthetic or anonymised | Not created (OPS-01) |
| Production | Live | Real | Not created; live money and live provider actions stay disabled until approved |

After a reboot locally: start Laragon Apache (`httpd.exe`) and MySQL, then confirm with `php tools/check-local.php`. Local queues run synchronously; production uses queue workers. The updated Coolify worker runs continuously with a 128 MB Laravel memory guard, a 90-second job timeout, a 120-second database retry window and a 120-second Docker stop grace period. Redeploy/recreate the worker on each release. These local changes require an image rebuild and live verification; see `docs/deployment/COOLIFY.md`.

## 2. CI pipeline (target)

1. Checkout, set up PHP and Node with caches.
2. `composer install` for `portal/admin/`, `portal/website/`; refresh platform mirror.
3. `php artisan test` for each app (isolated DB).
4. OpenAPI lint and contract tests (API-01/03).
5. Mobile: `npm ci`, `npx tsc --noEmit`, `npx expo lint`, `npx expo-doctor`.
6. Security: `composer audit`, `npm audit` (SEC-04).
7. On tag: build artefacts (EAS) and deploy to staging.

## 3. Deployment (target)

Current deployment setup (11 Dec 2026): `Dockerfile` + `docker-compose.yml` for Coolify, guide in [docs/deployment/COOLIFY.md](../../deployment/COOLIFY.md). Prepared and checked in CI; this is not evidence of a live deployment.

- Single backend deployed from `portal/admin/` with the shared package installed; `portal/website/` deployed as a separate Laravel app pointing to the backend via `BACKEND_API_URL`.
- Order: put app in maintenance if the migration is breaking → pull release → `composer install --no-dev` → `php artisan migrate --force` (from `portal/admin/` only) → clear and warm caches → restart queue workers and Reverb → health check → lift maintenance.
- Rollback: previous release directory kept; forward-only migrations are made backward-compatible for one release (expand/contract); database restore as last resort (SEC-02 proves it).
- Process management: queue workers, `schedule:work` (or cron `schedule:run`), and `reverb:start` run under a supervisor (OPS-07).

## 4. Configuration and secrets

- Secrets only in environment, never in the repository. Ignored files: `.env`, `.env.testing`, `portal/storage/local-setup/LOCAL-ACCESS.txt`.
- Never overwrite an existing `.env`. Rotate any secret that was ever shared in chat or logs.
- Provider credentials (ICICI, email, push, TURN) are stored per environment and are absent until the owner supplies them; features depending on them stay disabled.

## 5. Observability

| Signal | Source | Alert (OPS-03) |
| --- | --- | --- |
| Errors | Laravel logs → aggregator | Error rate spike |
| Queue depth and failed jobs | `jobs`, `failed_jobs`, heartbeats | Depth above threshold, any failed scan job |
| Scheduler heartbeat | Admin system health page | Missed heartbeat |
| Backups | Backup heartbeat | Missed or failed backup |
| Realtime | Reverb process, connection counts | Process down |
| Payments | Reconciliation job | Any mismatch |
| Certificates and disk | Host monitor | 14 days to expiry, 80% disk |

Logs must not contain private message text, document text, tokens or full personal data (SEC-06).

## 6. Backups and recovery

Database: scheduled dumps plus binary log or snapshot per host capability; file storage: versioned or replicated copy. Targets (to be set with the owner): recovery point objective and recovery time objective. Quarterly restore drill; the first one is SEC-02.

## 8. Operational runbooks to write (DOC-01)

Deploy and rollback; restore from backup; queue stuck; scan service down; Reverb down; payment mismatch; failed payout; account deletion request; support escalation; key rotation; incident response with communication template.

## 9. Ownership

Each runbook and alert has a named owner and a backup. Until staffing is confirmed, the owner field is `TBD (owner to assign)` and is a tracked risk (R-08).
