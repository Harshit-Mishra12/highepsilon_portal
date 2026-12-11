# Laragon local development profile

Configured on 7 December 2026 at the user's request. The user explicitly chose a **fresh Laragon database while preserving the original standalone MySQL files**.

## Open the applications

| Application | URL |
| --- | --- |
| Website / Lawyer / Client | http://127.0.0.1:8080/ |
| Standalone Admin | http://127.0.0.1:8082/login |
| Mailpit local inbox | http://127.0.0.1:8025/ |

Start Apache, MySQL and Mailpit in Laragon. These URLs use Apache directly; separate Artisan web-server terminals are not required. Existing Artisan listeners on 8000/8002 are not the preferred Laragon profile.

Local Admin email is `admin@om-epsilon.test`. Its generated password is in `portal/storage/local-setup/LOCAL-ACCESS.txt`, outside both public roots and ignored by Git. This account was created only after explicit user approval. No password is included in source or documentation; never reuse this local account in production.

## Backend and thin client (ADR-003)

Admin on 8082 is the single backend: it holds the database connection and serves the REST API at `http://127.0.0.1:8082/api/v1`. The Website on 8080 has no database; `BACKEND_API_URL=http://127.0.0.1:8082/api/v1` in `portal/website/.env` points it at the API. Run `php artisan migrate`, `schedule:work` and (optionally) `reverb:start` from `portal/admin/`. On 7 December 2026 the development database was migrated from `portal/admin/` and a synthetic client account was registered and verified through the Website as a live check.

## Database boundary

Laragon MySQL 8.4.3 listens on **3307** (changed 8 December 2026 because the standalone MySQL 9.2 Windows service `MySQL` holds 3306 and needs administrator rights to stop; `my.ini` was backed up as `my.ini.bak-20261208`, and it also sets `log_bin_trust_function_creators=1` so the audit-log triggers can be created). `DB_PORT=3307` in `portal/admin/.env` and `portal/admin/.env.testing`. If Laragon's own MySQL toggle fails, start `mysqld.exe --defaults-file=...\my.ini` from `C:\laragonin\mysql\mysql-8.4.3-winx64`. It initially contained only its system databases. Fresh development and isolated test databases were created using the existing project database names and scoped application credentials, without granting the app global database privileges.

The original standalone MySQL 9.2 store remains at `C:\ProgramData\MySQL\data`. It was not imported, replaced or deleted. Do not point MySQL 8.4 directly at that directory. Any future recovery must use a supported logical export/import through the original server, with Windows permissions handled by the user. Earlier development records are not represented as present in this fresh Laragon database.

## Apache configuration

Custom vhosts are installed at `C:\laragon\etc\apache2\sites-enabled\highepsilon.conf`; the project copy is `infrastructure/laragon/highepsilon.conf`.

- Loopback-only ports 8080 and 8082.
- Independent public roots: `portal/website/public` and `portal/admin/public`.
- Directory listing disabled; Laravel's `.htaccess` handles routing.
- Private files, `.env`, the shared package and local access records are outside public roots.
- Per-project access logs omit request URLs/query strings/bodies to avoid routine logging of verification/recovery secrets. Error logs remain private under ignored `portal/storage/local-setup`.
- Distinct app keys and session cookies were retained.

Both apps run inside the same Apache PHP module process. To stop one app's `.env` values (including APP_KEY) leaking into the other through `putenv()`, both `bootstrap/app.php` files call `Env::disablePutenv()`; without it, signed links (email verification, team invitations) can fail at random.

Apache configuration passed `httpd -t`. Laragon launched Apache as a console process, not the Windows service `Apache2.4`; use Laragon Reload/Stop–Start when changing its configuration. During setup only the verified Laragon Apache executable was restarted after syntax validation. Other services were not stopped.

## Email and queue behaviour

Both ignored local `.env` files use SMTP at `127.0.0.1:1025`, captured by Mailpit. No external email delivery is configured. Real verification and recovery email paths are tested through Mailpit, not by forcing email-verified flags in the development database.

The local profile uses synchronous jobs so registration/recovery works without a persistent background worker. Production examples remain database-queued and still require proper workers, monitored retries and service configuration. Do not use the log mailer for verification/recovery secrets. Keep Mailpit running while testing email-dependent features.

## Checks

From the repository root, in a PHP-enabled terminal:

```powershell
php tools/check-local.php
```

Run each project's PHPUnit suite from its own folder with isolated `.env.testing`. Do not run these tests against the fresh development database.

The real Laragon browser check is:

```powershell
cd tests/browser
npx playwright test --config=playwright.laragon.config.js
```

It deliberately creates synthetic local Client records, captures actual local mail, follows real verification/recovery links, and uses the operator-approved local Admin credentials. It must run only on the loopback Laragon profile. Normal cross-app isolated browser tests remain separate.

## Scope

This profile makes the implemented foundation accessible locally. It does not complete case management, documents, payments, calls/chat, mobile apps or the rest of Milestone 2. Scanner installation/definition-update results are tracked separately; a missing or unusable scanner must continue blocking credential approval/download.

## Scanner configuration

Official portable ClamAV 1.5.5 was downloaded from the Cisco-Talos release, with SHA-256 `90169f5e551010bfbd0208b50d9b2fa8988ef396cccbd46b0cc8cae03e22a4a4` verified against upstream asset metadata. FreshClam downloaded and tested signed daily/main/bytecode definitions. The local apps specify `CLAMSCAN_BINARY` and `CLAMAV_DATABASE_DIRECTORY`; a real benign fixture scan passed. This is operational verification, not a guarantee that every malicious document can be detected.

Refresh definitions periodically from the project root:

```powershell
& 'portal/storage/tools/clamav-1.5.5/clamav-1.5.5.win.x64/freshclam.exe' --config-file=portal/storage/tools/freshclam.conf --quiet
```

No scheduled updater or Windows service was installed. Keep definitions current and retain fail-closed behaviour on unavailable/failed scanning. Software and definition files stay outside public roots and Git. The protected original standalone database files were not used as Laragon's data directory.

References: [official ClamAV downloads](https://www.clamav.net/downloads), [Laragon custom virtual-host guidance](https://laragon.org/docs/pretty-urls).
