# HighEpsilon — separate Laravel applications

The Admin panel and website are separate Laravel projects with Blade pages, as requested. The source of truth for this change is [ADR-001](docs/architecture/ADR-001-SEPARATE-LARAVEL-APPLICATIONS.md); it supersedes earlier React web recommendations. Native mobile products remain planned React Native apps.

## Current Laragon profile

Keep Apache, MySQL and Mailpit running in Laragon. Open the Website at **http://127.0.0.1:8080/** and Admin at **http://127.0.0.1:8082/login**. No Artisan web-server terminal is required for these Apache URLs.

Local Admin access is in the ignored file `portal/storage/local-setup/LOCAL-ACCESS.txt`; Mailpit is at http://127.0.0.1:8025/. The user approved a fresh Laragon database, leaving the original standalone MySQL files preserved and unimported. Local synchronous jobs deliver mail through Mailpit without a persistent worker. The portable credential scanner and signed definitions are installed under ignored `portal/storage/tools`.

Run `php tools/check-local.php` to check the local database, both sites, SMTP and a benign credential scan. See [Laragon setup](docs/development/LARAGON-LOCAL-SETUP.md) for configuration, service requirements and the original database boundary. The manual Artisan instructions below remain an alternative developer profile.

## Projects

- `portal/website/`: public website and Lawyer/Client portal, own Composer/Artisan/routes/views/public root.
- `portal/admin/`: standalone Admin application, own Composer/Artisan/routes/views/public root.
- `portal/packages/platform/`: shared PHP business rules and schema; no independent web server.
- `archive/`: inactive prior React implementation and historic documentation/tests, preserved for reference.
- `tests/browser/`: browser test harness, not an application frontend.

Both Laravel apps share authoritative business records and private credentials, but have different app keys, session cookies and route/account boundaries. Website Admin routes and Admin public registration are not exposed.

## Run commands (separate terminals)

One shared backend, three independent clients: `powershell -File tools/run-admin.ps1` (Admin + API, 8002), `tools/run-web.ps1` (Lawyer/Client/Law-firm website, 8000), `tools/run-mobile.ps1 -Android` (Expo). Details in [RUNNING](docs/development/RUNNING.md).

## Setup and run

Use PHP 8.2-compatible Laravel 12, Composer and MySQL. The current machine's development credentials and separate isolated unit-test database credentials were preserved in ignored environment files. Never overwrite them with examples or use test migrations on real project data.

For a new checkout, install dependencies separately in `portal/website/` and `portal/admin/` with `composer install`. Create each `.env` from its own example, configure the database and private storage in `portal/admin/.env` only (the Website has no database; it needs `BACKEND_API_URL`), and generate a **different** key in each new environment using `php artisan key:generate`. Never regenerate an existing deployment key as routine setup. Configure distinct session cookies as the examples show.

`portal/admin/` is the single backend (database, migrations, queues, scheduler, Reverb and the REST API at `/api/v1`); `portal/website/` is a thin client with no database that calls the API with the signed-in user's token. See [ADR-003](docs/architecture/ADR-003-ADMIN-SINGLE-BACKEND-API.md).

From `portal/admin/`:

```powershell
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8002 --no-reload
```

From `portal/website/`, in another terminal (set `BACKEND_API_URL=http://127.0.0.1:8002/api/v1` in `portal/website/.env`):

```powershell
php artisan serve --host=127.0.0.1 --port=8000 --no-reload
```

Open the website at `http://127.0.0.1:8000/` and Admin at `http://127.0.0.1:8002/login`. On Laragon the Website (8080) uses `BACKEND_API_URL=http://127.0.0.1:8082/api/v1`. No React build is needed. Provision an individual administrator from **portal/admin/** using `php artisan app:create-admin administrator@example.test`; the password is entered at a hidden prompt, with no shipped default credentials.

## Shared package changes

Edit business rules/migrations in `portal/packages/platform/`. After source changes run `sh tools/refresh-platform.sh` (it runs `composer reinstall highepsilon/platform` in each app, one after the other) to refresh the vendor mirrors. App-specific routes/controllers/views remain separate. Do not run concurrent Composer operations against the same app. Schema migrations have a single source and are run only from `portal/admin/`.

## Mail, scanner and queues

Configure SMTP/local mail catcher and run `php artisan queue:work --tries=3 --timeout=90` from `portal/admin/`. Do not use the log mailer for verification/recovery links. Real delivery is not verified merely by queueing notifications.

Configure `CLAMSCAN_BINARY` to an updated trusted executable. Missing/failed scanning keeps credentials private/unavailable and blocks approval. Scanner retry operations and production policy configuration remain pending. The 10 MB limit is a provisional development setting. Both projects require the same approved private file store; local development uses root `portal/storage/private`, outside both public roots.

## Tests

Run `php artisan test` from each project's own directory. Admin uses its isolated test database; the Website suite fakes the API and fails on any database query. These tests migrate/transactionally reset synthetic fixtures; never point them at the development/production database.

For cross-app browser verification, after preparing test schemas:

```powershell
# tests/browser
npm ci
# Non-Windows machines: npx playwright install chromium
npm test
```

The harness starts Website on 8001 and Admin on 8003 in the testing environment. **Outdated:** its specs still assume the Website had its own database and must be rewritten for ADR-003 before use. It deliberately shares the Website `_test` database between those test servers to exercise cross-app account/session behaviour. Windows uses installed Edge. Backend unit suites must not run concurrently against that browser integration database.

CI configuration checks both Composer projects and cross-app browser behaviour; remote CI execution is not asserted until an actual run succeeds. Scanner/approval/payment fixtures are explicitly synthetic and do not prove real provider capability.

## Scheduler, realtime and samples

- Reminders: `php artisan schedule:work` (or a cron running `schedule:run`) in `portal/admin/` runs `platform:send-reminders` every minute.
- Realtime chat (ADR-002): set `BROADCAST_CONNECTION=reverb` and run `php artisan reverb:start` in `portal/admin/` (broadcast auth: `/api/v1/broadcasting/auth`). With any other value chat works by polling.
- Operations (run from `portal/admin/`): `php artisan platform:health` prints the same checks as the Admin "System health" page; `php artisan platform:record-backup [--failed] [--note=...]` records the result of each backup (the page warns after 26 hours); `php artisan platform:import-formats file.json --as=<admin email> [--dry-run]` loads a supplied format inventory as unreviewed drafts (never published).
- Optional switches in `portal/admin/.env`: `MFA_ENABLED=true` offers two-step sign-in (authenticator app, recovery codes); `ADMIN_PLAN_ASSIGNMENT=true` lets authorised Admins record a plan term by hand against a payment reference verified elsewhere (owner approval required, default off); `API_TOKEN_DAYS` sets token lifetime.
- Audit log protection: migration `2026_12_10_000002` adds MySQL triggers that refuse updates/deletes on `audit_events`. If the database user lacks the privilege (error 1419 with binary logging), ask the DBA to create them or set `log_bin_trust_function_creators=1`; System health shows "Audit log protection" as a warning until they exist.
- Payment simulator (local/testing only): `PAYMENTS_DRIVER=simulated` in `portal/admin/.env` turns on plan billing (`/practices/{id}/billing`), consultation booking, completion, refunds, earnings and payouts against a clearly labelled fake provider; `SIMULATOR_AUTOPAY=true` (default) makes every checkout succeed by itself, `false` shows success/failure buttons. Fee 10% and tax 18% are simulation values (`SIMULATED_PLATFORM_FEE_PERCENT`, `SIMULATED_TAX_PERCENT`), not owner policy. `php artisan platform:demo-consultation <lawyer email>` opens a demo slot; `platform:expire-reservations` (scheduled every minute) frees unpaid slots. Refused outside local/testing. Real ICICI access replaces `SimulatedGateway` behind `Payments\Gateway` without changing the flow.
- Synthetic document formats (local/testing only, watermarked, never legally reviewed): `php artisan platform:seed-sample-templates` in `portal/admin/`.
- Local demo plan (local/testing only, no payment): after an approved Lawyer creates a practice on the Website, run `php artisan platform:demo-practice lawyer@example.test` in `portal/admin/`. The practice is labelled as a demo and refused outside local/testing.

## Milestone status

Website and Admin work for Milestone 2 is implemented except items deferred by the user (payments, plan activation, booking, settlement, calls). Native apps, push, MFA and owner policy inputs are still pending. See [current status](docs/development/STATUS.md), the [gap analysis](docs/milestones/M2-GAP-ANALYSIS.md) and the [Milestone 2 plan](docs/milestones/MILESTONE-02-LAWYER-DEVELOPMENT-PLAN.md). No full milestone completion or public deployment is claimed.
