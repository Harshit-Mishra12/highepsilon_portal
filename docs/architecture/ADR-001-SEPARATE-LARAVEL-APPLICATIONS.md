# ADR-001 — Separate Laravel Admin and website applications

Status: implemented foundation architecture, following the user's explicit instruction on 7 December 2026.

## Decision

The Admin panel and website/portal are **two separate Laravel projects**, both using Blade server-rendered pages. Each has its own `composer.json`, lockfile, `artisan`, bootstrap, routes, configuration, application key, cookie name, views and public directory.

| Project | Purpose | Local development URL |
| --- | --- | --- |
| `website/` | Public website and Lawyer/Client portal; shared public-account/API workflows | `http://127.0.0.1:8000` |
| `admin/` | Restricted standalone Admin review and operations | `http://127.0.0.1:8002` |
| `packages/platform/` | Shared PHP business code, models, jobs, notifications, migrations and layout/auth views | Composer package; not a third web application |

This supersedes earlier React web recommendations and the previous combined `backend/` + `web/` structure. It does not change the original PRD files or imply that their historic technology wording has been silently edited. React Native mobile products remain in scope and have not yet been implemented.

The table lists the original Artisan preview ports. The current user-approved local profile uses Laragon Apache on **8080 (Website)** and **8082 (Admin)**; see [Laragon configuration](../development/LARAGON-LOCAL-SETUP.md). The user chose a fresh Laragon database, with original standalone MySQL files preserved and unimported. Local job execution is synchronous; production queue requirements are unchanged.

## Data and security

- Both apps use one authoritative development business database. Sharing data is necessary for Admin decisions to appear in the portal; do not create divergent copies of user/application records.
- Schema changes have one source in the shared package. Since [ADR-003](ADR-003-ADMIN-SINGLE-BACKEND-API.md) migrations run only from `admin/`, and the Website has no database connection; it reaches data only through the Admin REST API.
- Each app has a different `APP_KEY` and session cookie (`highepsilon_website_session` / `highepsilon_admin_session`). Do not copy keys between them or use a shared cookie.
- Website login accepts Lawyer/Client accounts and exposes no Admin review/decision endpoints. Admin accepts Admin accounts, exposes no public registration and contains no Lawyer submission routes.
- Surface middleware also rejects the wrong account type on authenticated routes; hiding navigation is not the security boundary. Recovery is scoped to the appropriate account surface.
- Both apps currently use the same private credential disk at repository-level `storage/private`, outside both public roots. It was preserved from the original website storage. Separate-host deployments will require an approved shared private storage integration; a local path is not a distributed storage service.
- Development DB credentials remain in ignored files. Website/Admin unit suites have separate isolated test databases. Cross-app browser tests deliberately use the Website test database for both test servers with synthetic records.
- Public verification/recovery notifications are processed by the Admin queue worker (ADR-003); links point to the Website host for public accounts and to Admin for staff. Configure the correct URLs when deploying.

## Shared package delivery

Both apps require the local Composer path package `highepsilon/platform` using a mirrored install. Build from the repository with the sibling package available. After changing shared package sources locally, run `composer reinstall highepsilon/platform` in **each** app so their vendor mirrors are current. Run independent Composer processes sequentially for a given app; do not modify a vendor tree while its tests/server are running.

App-specific routes/controllers/views remain inside the appropriate project. Shared code has the namespace `HighEpsilon\Platform`; it must not register broad routes into both apps automatically. The former Website `App\...` job compatibility subclasses were removed with ADR-003; drain any queue that still holds such jobs before deploying.

## Preservation and remaining work

Previous React source/build and superseded tests were preserved under `archive/` and are inactive. They are not deployed, used for active tests or installed by current CI. Development still requires provider/policy inputs, SMTP/ClamAV configuration and the remaining Milestone 2 features. Splitting the foundation does not complete the milestone.

Technical reference: [Laravel package development](https://laravel.com/php/docs/packages) describes Composer packages/providers; the two-app boundaries and controls here are project engineering decisions, verified by app-specific and cross-app tests.
