# Separate Laravel applications — verification record

Date: 7 December 2026. Scope: architectural change requested by the user; complete Milestone 2 remains pending.

## Implemented

- `portal/website/` and `portal/admin/` are distinct Laravel projects with their own Composer manifests, lockfiles, Artisan entry points, routes, views, configuration and public roots.
- Public/Lawyer/Client and Admin pages use Laravel Blade. Previous React source/build/tests are preserved as inactive archive material.
- Shared code/schema is maintained in `portal/packages/platform/`, installed as a local Composer package in each app.
- Existing development business database and private credential files were preserved. Application keys/cookie names are different; per-app unit-test databases are different.
- Login and password recovery are scoped by account type. Authenticated surface middleware enforces the boundary as well as login checks.
- Website registers no Admin review routes. Admin registers no public registration or Lawyer-submission routes.
- Admin review detail/history and queue pagination are rendered server-side. Existing credential scan and approval gates remain enforced.

## Local verification performed

| Check | Result |
| --- | --- |
| Website PHPUnit suite | 15 tests, 53 assertions passed |
| Admin PHPUnit suite | 10 tests, 34 assertions passed |
| Website/Admin PHP formatting | Passed after formatting |
| Shared package PHP formatting | Passed |
| Blade compilation in each app | Passed |
| Cross-app Edge browser scenario | Passed |
| Key/cookie/DB configuration checks | Distinct keys/cookies; shared development DB; isolated unit-test DBs confirmed without printing secrets |

The browser scenario uses actual Blade forms, CSRF and session cookies against two test servers. It verifies registration, signed one-time Client activation, wrong-role login denial in both directions, no Website Admin endpoint, simultaneous independent sessions in the same browser context, mobile-width overflow and that Website logout does not end the Admin session. No captured Website JavaScript error occurred. It uses synthetic accounts and an isolated test database; SMTP delivery and a real scanner are not certified.

## Remaining boundaries

No native apps, financial integration, whole-module completion or public production deployment is claimed. SMTP/scanner services and missing PRD release inputs remain required for their affected features. CI configuration was updated for the two projects and browser harness but was not run on a hosted service. The original PRD remains unchanged; the user's current Laravel architecture instruction is recorded in ADR-001 and takes precedence over older React web recommendations.
