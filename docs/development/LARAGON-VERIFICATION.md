# Laragon verification — implemented foundation

Date: 7 December 2026. Scope: the software built so far, not acceptance of the entire Milestone 2.

## Verified runtime

| Component | Verified result |
| --- | --- |
| Laragon Apache | Valid custom vhosts, loopback-only Website 8080 and Admin 8082, separate Laravel public roots |
| PHP | Laragon PHP 8.3.30 with required extensions; pages, tests and CLI diagnostics ran |
| MySQL | Laragon MySQL 8.4.3, restricted app account, fresh development schema and isolated unit-test schemas |
| Email | Mailpit SMTP 1025 and local inbox/API 8025, actual captured activation/recovery mail |
| Job execution | Local-only synchronous execution; no persistent background worker required |
| Scanner | Portable ClamAV 1.5.5, upstream ZIP SHA-256 verified, signed daily/main/bytecode definitions downloaded and tested |
| Credentials | Real benign image upload passed scanning; controlled Admin download and exact-revision review succeeded |

Original MySQL 9.2 files at `C:\ProgramData\MySQL\data` were preserved and not imported. The user explicitly chose a fresh Laragon database after Windows blocked original-store access. The user explicitly approved the individual local-development Admin account; generated access details stay in ignored `portal/storage/local-setup/LOCAL-ACCESS.txt`.

## Passing checks

- Website PHP suite: **15 tests / 53 assertions**.
- Admin PHP suite: **11 tests / 39 assertions**.
- Total PHP coverage: **26 tests / 92 assertions**, executed against isolated test databases on Laragon PHP/MySQL.
- PHP formatting checks passed for affected package/app tests and setup tools.
- Apache configuration syntax passed and Website/home, Lawyer registration and Admin login returned HTTP 200.
- Local diagnostic passed database/table access, both sites, SMTP/Mailpit, scanner executable and real benign-fixture scanning.
- **Two live Edge browser scenarios passed** through Apache, MySQL, Mailpit and the actual scanner in the local profile.

### Live scenario 1

Website home → Client registration → CSRF rejection without token → actual verification email in Mailpit → signed activation link → reused-link rejection → active account → logout → actual recovery email → password reset → successful new-password login. Admin rejects Client credentials and accepts the approved local Admin account. Website exposes no Admin routes and Admin exposes no public registration. Sessions remain independent in the same browser, mobile width does not overflow and Website logout does not terminate Admin login.

### Live scenario 2

Clearly labelled **synthetic local QA Lawyer** → actual activation email → professional-detail revision → benign PNG credential upload → real scanner clean result → restricted Admin queue/detail → private no-store credential download → version-specific approval → unchanged Lawyer identity/status visible in the portal. The account has no actual legal-professional validation or paid practice entitlement; it is a local integration fixture, not a public/production Lawyer.

## Defect found and corrected

Admin HTML form submissions send `revision` as text. Laravel's integer validation does not cast that input automatically. A strict database-integer versus string comparison wrongly returned HTTP 409 for a valid current revision. The shared decision action now converts the validated revision to integer before comparison. The regression test sends a string current revision and verifies success, while a string stale revision still fails. The real browser approval flow passed after the fix.

Removed external Google Fonts imports from active CSS so local pages do not wait for an unrelated external font service. Framework fallback fonts remain available without internet.

## Operational notes and limits

- Use http://127.0.0.1:8080/ and http://127.0.0.1:8082/login with Apache/MySQL/Mailpit running in Laragon. Original Artisan ports are an alternate profile, not required for these URLs.
- Access/setup files, environment secrets, software downloads, definitions, private credentials and local logs are ignored by Git and outside public roots.
- No remote email delivery, hosted CI execution, public deployment, external professional approval or bank/provider capability is certified here.
- Keep scanner definitions current. A clean result is not a guarantee against all malicious content; failed/unavailable scanning remains fail-closed.
- Local synchronous jobs are a development convenience; production still needs proper queued workers/retries/monitoring.
- Synthetic QA accounts/files are deliberately labelled and must never be migrated as real production professional approvals.
- Remaining cases, documents/PDF/signatures, financial integrations, communication, native products and other planned milestone functions are still pending.

See [local setup](LARAGON-LOCAL-SETUP.md), [current status](STATUS.md) and [Milestone 2 execution plan](../milestones/MILESTONE-02-LAWYER-DEVELOPMENT-PLAN.md).
