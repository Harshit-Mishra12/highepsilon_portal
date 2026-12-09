# Om Epsilon

Development has started against the [Milestone 2 execution plan](docs/milestones/MILESTONE-02-LAWYER-DEVELOPMENT-PLAN.md). This repository currently contains the first account/review foundation, not a completed Lawyer module.

## Current implementation

- Laravel 12 / PHP 8.2-compatible backend with pinned Composer dependencies and MySQL migrations.
- React web entry points at `/lawyer`, `/client` and `/admin`, sharing components and same-origin session/CSRF-protected JSON operations.
- Lawyer/Client registration, expiring signed single-use activation, permanent identity issuance, login/logout and queued verification/recovery notifications.
- Professional detail submissions and immutable revision snapshots, private credential uploads, queued ClamAV scanning, controlled clean-file retrieval, reviewer decisions and audit references.
- Approval requires current-revision clean credentials; missing scanner/credentials cannot silently pass. Correction/rejection preserves identity/application reference.
- Practice access checks active email-verified account, membership, Lawyer role, approved credentials and valid verified plan/seat capacity. No production plan grant or public administrative registration endpoint exists.
- MySQL feature tests, frontend production build and CI configuration.

## Run locally

Requirements: compatible PHP 8.2+ with PDO MySQL, mbstring, intl, fileinfo, GD and XML; Composer; MySQL; Node 20.19+ and npm. Laravel 12 was selected to match the installed PHP 8.2 environment; upgrade PHP/framework together before the selected release's support ends. Do not change global runtimes silently.

1. In `backend`, run `composer install`. Copy `.env.example` to `.env` only if no local environment exists. Configure an isolated MySQL database and restricted database account; do not point tests at development or production data.
2. Run `php artisan key:generate` on a newly created environment, then `php artisan migrate`. Never regenerate an existing deployment key as a routine setup step.
3. In `web`, run `npm ci` and `npm run build`.
4. In `backend`, run `php artisan serve --host=127.0.0.1 --port=8000`.
5. Open `http://127.0.0.1:8000/lawyer`, `/client` or `/admin`.

The current machine has separate development/test databases and a restricted local MySQL account configured in ignored `.env` and `.env.testing` files. Credentials were not committed or printed. Do not copy those files into reports.

## Mail and credential scanning

Configure a local SMTP catcher on the configured host/port (default example `127.0.0.1:1025`) or an approved SMTP service. Then run:

```powershell
php artisan queue:work --tries=3 --timeout=90
```

Do not select the log mailer for verification/recovery: it would write sensitive links into logs. Without SMTP/worker configuration registration queues email but does not establish delivery.

Configure `CLAMSCAN_BINARY` to an operator-controlled, updated ClamAV executable. Uploaded files stay private and cannot be read/approved until their scan status is clean. With no scanner configured they remain unavailable. To retry after provisioning the scanner, use an authorised server-side queue operation; scanner retry UI/operations are follow-up work. The 10 MB credential limit is a development setting, not a claimed owner-approved production limit.

Provision an individual Admin through authorised server access:

```powershell
php artisan app:create-admin administrator@example.test --name="Platform Administrator"
```

The command prompts for a hidden password; no shared/default administrator credentials are shipped. It does not represent external identity verification.

## Verification

Configure an **isolated** test database using ignored `.env.testing`, or use explicit CI environment variables. The test suite uses migration/transaction fixtures; never supply real project data.

```powershell
# backend
php artisan test
php vendor/bin/pint --test
composer audit
# web
npm ci
npm run build
npm run test:e2e
```

Tests use explicit synthetic approval/clean-file/payment fixtures where needed to verify denied and permitted transitions. They do not certify a live scanner, merchant account, financial integration or email delivery. CI is defined in `.github/workflows/ci.yml`; hosted CI execution is not asserted until the repository is connected and a run completes.

The browser test starts its own Laravel test server on port 8001, uses the isolated `_test` database, creates a synthetic Client and exercises actual CSRF/session/signed-link behaviour. Windows uses installed Edge; other platforms require `npx playwright install chromium`. Run it after backend migrations/tests and a frontend build. It does not test real SMTP delivery or native mobile products.

## Next work

Atomic team invitations/seat reservations; professional practice onboarding; verified plan billing; file/share services and case records; tasks/calendar; templates/editor/PDF/signatures; provider financial flow; communication; native apps/capture/offline drafts; support/deletion and full lifecycle/security verification. See [implementation status](docs/development/STATUS.md) for actual completed and outstanding work.

No native application, bank integration, public deployment or Milestone 2 completion is claimed by this foundation. Source approval/version, business policies, legal inventory, merchant capabilities and platform accounts remain documented inputs.
