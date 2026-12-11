# 03 — API Contract

Base: `/api/v1` on `portal/admin/`. Source of routes: `portal/admin/routes/api.php`. Auth: Laravel Sanctum bearer token from `POST /auth/login`.

## 1. Conventions (as built)

| Topic | Behaviour |
| --- | --- |
| Auth | `Authorization: Bearer <token>`; token issued by `/auth/login` (`device_name` required); revoked by `/auth/logout`, device sign-out, or a 401 |
| Gates | `auth:sanctum` then `ActiveAccount` (blocks closed/suspended accounts) for almost everything |
| Page envelope | Page endpoints return `{ __page, data, user, chrome, view, flash }`; redirects return `{ __page: "redirect", to, flash }`. Mobile decodes this in `src/api.ts` |
| Pagination | Lists return `{ items, page, lastPage, total }` and accept `?page=` |
| Errors | Every 4xx/5xx JSON answer under `/api/v1` is `{ message, code, errors? }` (`errors` only for 422). `code` is one of `bad_request`, `unauthenticated` (401), `forbidden` (403), `not_found` (404), `method_not_allowed`, `conflict` (409, e.g. revision conflict), `gone`, `too_large`, `session_expired`, `validation_failed` (422), `too_many_requests` (429), `server_error` (5xx). Added 9 Dec 2026 (API-05); `status 0` is a client-side "no network" |
| Idempotency | Files: `upload_key`. Drafts: `change_key` plus `base_revision`. Chat sends carry a client key. Payments use a reference. A retry with the same key must not create a second record |
| Throttles | Per route, e.g. login 5/min, register 6/min, uploads 20/min, chat send 30/min, draft save 60/min |
| Signed links | Email verification, team setup, account-deletion confirm use `signed:relative` |
| Realtime | `POST /api/v1/broadcasting/auth` authorises private channel `private-conversation.{id}` with the same bearer token and eligibility rules; membership is recomputed on every call (tested) |
| Machine-readable spec | `docs/api/openapi.json` (OpenAPI 3.0.3) is generated from the route table by `php artisan platform:openapi` and checked by `ApiContractTest`; the test fails when a route is added, removed or renamed without regenerating. Request-body fields are not in it yet: they stay in this document |

## 2. Endpoint catalogue (current)

| Domain | Endpoints |
| --- | --- |
| Auth & session | `POST /auth/login`, `POST /auth/register`, `GET /auth/me`, `POST /auth/logout`, `GET /chrome`, `POST /verification/resend`, `POST /forgot-password`, `POST /reset-password`, `GET /email/verify/{id}/{hash}` |
| Security | `GET /security`, `POST /security/mfa/{start,confirm,cancel,disable,recovery}`, `POST /security/sessions/{others,all}` |
| Account | `GET /account`, `POST /account/{name,password,email,deletion,deletion/cancel}`, public `GET/POST /account-deletion` and confirm, `GET /account/email/verify/{id}/{hash}` |
| Dashboard & notices | `GET /dashboard`, `GET /notifications`, `GET /notifications/{id}`, `POST /notifications/read-all` |
| Lawyer onboarding | `POST /lawyer/application`, `POST /lawyer/credentials`, `GET /credentials/{id}/download`, `GET /applications/{id}/credentials` |
| Directory & profile | `GET /lawyers` (optional filters `name`, `city`, `district`, `area`, `language`, `court`, `mode`; `name` is a partial, case-insensitive match on the published name), `GET /lawyers/{publicId}`, `GET/POST /profile`, `POST /profile/{submit,visibility}`, `GET/POST /availability`, `POST /availability/{id}/cancel` |
| Plans & billing | `GET /plans`, `GET /practices/{p}/billing`, `POST /practices/{p}/billing/checkout` |
| Practices & team | `GET/POST /practices`, `GET /practices/{p}`, `GET /practices/{p}/team`, `POST .../team/invitations`, `.../invitations/{i}/cancel`, `.../team/members/{user}`, `POST /team-invitations/{i}/accept`, public `GET/POST /team/setup/{i}/{hash}` |
| Clients | `GET/POST /practices/{p}/clients`, `POST .../clients/{c}/link`, `POST /client-links/{c}/confirm`, `GET /shared-with-me` |
| Cases | `GET/POST /practices/{p}/cases`, `GET/POST .../cases/{case}`, `.../assignments`, `.../updates`, `.../updates/{u}/revoke`, `.../fees` (+ `GET .../fees/{entry}/output`), `.../tasks`, `.../tasks/{t}`, `.../events`, `.../events/{e}` (+`/cancel`), `GET /practices/{p}/calendar` |
| Files | `GET/POST /files`, `GET /files/{id}`, `POST /files/{id}/{delete,submit}`, `POST /file-shares/{s}/withdraw`, `GET/POST /practices/{p}/files`, `POST .../cases/{case}/files`, `.../files/{file}/share`, `POST /practices/{p}/file-shares/{s}/revoke`. Upload accepts `capture_source` (`scan`/`gps_photo`), `captured_at`, `latitude`, `longitude`, `accuracy_m` (lawyer accounts only) |
| Drafts & PDF | `GET/POST /practices/{p}/drafts`, `GET /drafts/create`, `GET/POST /drafts/{id}`, `POST .../fork`, `.../migrate`, `GET .../revisions/{r}/{pages,preview}`, `POST .../revisions/{r}/{review,request-confirmation,finalise}`, `GET/POST .../revisions/{r}/sign` (+`sign/preview`), `GET .../outputs/{o}`, `POST .../outputs/{o}/case-file` |
| Signatures | `GET/POST /signatures`, `GET /signatures/{id}/image`, `POST /signatures/{id}/delete` |
| Client confirmation | `GET /confirmations/{id}/preview`, `POST /confirmations/{id}` |
| Dictation | `POST /dictation/report` |
| Chat | `GET /messages`, `POST /messages/start/{client}`, `GET/POST /messages/{id}`, `GET /messages/{id}/poll`, `GET /messages/{id}/files/{message}`, `GET/POST /practices/{p}/groups`, `POST .../groups/{g}/members` |
| Support | `GET/POST /support`, `GET/POST /support/{id}` |
| Push devices | `POST /devices` `{ token, platform: android\|ios, app_version? }` registers or moves a push token to the caller; `POST /devices/revoke` `{ token }`; sign-out (`POST /auth/logout`) and revoking the API token delete that token's devices. A push carries only `{ type: "notice", notice_id }` and a generic title; the app then reads the notice |
| Payments (simulated) | `GET /payments/{ref}`, `POST /payments/{ref}/simulate`, `GET /payments/{ref}/receipt`, public `POST /payments/webhook` (provider signature) |
| Bookings & earnings | `GET /bookings`, `POST /slots/{slot}/book`, `POST /bookings/{b}/{respond,cancel}`, `GET /earnings`, `POST /earnings/{beneficiary,withdraw}` |

## 3. Known contract weaknesses

1. **Envelope mirrors Blade views.** Field names and nesting follow view variables, so a web refactor can break mobile. Mobile reads shapes such as `data.groups`, `data.team`, `data.current[groupId]`.
2. ~~No machine-readable spec.~~ Done for routes (`docs/api/openapi.json`, generated). Still open: request/response field schemas; contract tests cover the mobile-facing pages (`MobileContractTest`) and, for every route, the 401 shape (`ApiContractTest`), not every field.
3. **No API version negotiation or deprecation policy** beyond the `/v1` prefix.
4. **Redirect envelopes** are used for create actions (the new id is parsed from `redirect`). This is fragile.
5. ~~Error format not uniform.~~ Fixed (API-05): every error carries `code`. The mobile app does not read `code` yet; it still keys on the HTTP status.

## 4. Target contract (plan)

| ID | Work | Acceptance |
| --- | --- | --- |
| API-01 | **Routes done (generated 3.0.3 file, drift-checked).** Original aim: write an OpenAPI 3.1 file for every endpoint above (generated skeleton, then hand-corrected) at `docs/api/openapi.yaml` | Validates with a linter in CI; every route in `api.php` appears exactly once |
| API-02 | Introduce explicit JSON resource classes for the 12 screens mobile uses most (dashboard, cases, case detail, drafts, files, chat, practice, team, groups, bookings, earnings, plans) and return them alongside the envelope under `resource` | Mobile switches to `resource`; the Blade-shaped `data` is frozen then removed in a later version |
| API-03 | **Partly done** (all routes' 401 shape, error codes, mobile page keys). Contract tests: for each documented endpoint, assert status codes, required keys and types with fixtures | CI fails on drift |
| API-04 | Create-endpoints return `{ id, location }` instead of requiring redirect parsing | Mobile no longer parses redirects |
| API-05 | **Server side done 9 Dec 2026.** One error shape `{ message, code, errors? }` for 4xx | Mobile `ApiError` maps `code` (mobile change not made) |
| API-06 | Deprecation policy: additive changes allowed in `v1`; breaking changes need `v2` and a mobile minimum-version check at `GET /chrome` | Documented here and implemented |
| API-07 | Minimum-supported-app-version gate returned by `/chrome` | Old app versions get a clear update prompt |

## 5. Planned endpoints (not built)

| Area | Endpoints (proposed) | Backlog |
| --- | --- | --- |
| Push | notification preferences; a live provider. (`POST /devices` and `/devices/revoke` are built, see §2) | PUSH-03 |
| Calls | `POST /bookings/{b}/call/start`, `GET /bookings/{b}/call/credentials` (TURN), `POST .../call/end` | CALL-01..04 |
| Payments (real) | Gateway-specific order create, capture, refund, payout; webhook signature per ICICI docs | PAY-10..15 |
| Admin finance | Built as Admin web screens, not API: `/refunds`, `/payouts` (reconcile, retry, hold), `/reconciliation`, `/reports` (CSV). API only if mobile needs it | PAY-20..22, ADM-02 |
| Sync | `POST /drafts/sync` batch (optional optimisation over per-draft save) | MOB-OFF-3 |
| Health | `GET /health` for load balancer, no private data | OPS-04 |

Rule for every new endpoint: authorise first, validate, make retries idempotent, audit sensitive actions, throttle, document in OpenAPI, add a feature test and a cross-tenant negative test.
