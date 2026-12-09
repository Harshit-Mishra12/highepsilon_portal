# 03 — API Contract

Base: `/api/v1` on `portal/admin/`. Source of routes: `portal/admin/routes/api.php`. Auth: Laravel Sanctum bearer token from `POST /auth/login`.

## 1. Conventions (as built)

| Topic | Behaviour |
| --- | --- |
| Auth | `Authorization: Bearer <token>`; token issued by `/auth/login` (`device_name` required); revoked by `/auth/logout`, device sign-out, or a 401 |
| Gates | `auth:sanctum` then `ActiveAccount` (blocks closed/suspended accounts) for almost everything |
| Page envelope | Page endpoints return `{ __page, data, user, chrome, view, flash }`; redirects return `{ __page: "redirect", to, flash }`. Mobile decodes this in `src/api.ts` |
| Pagination | Lists return `{ items, page, lastPage, total }` and accept `?page=` |
| Errors | 401 unauthenticated, 403 role/permission, 404 hidden or missing, 409 revision conflict, 422 validation `{ message, errors: {field: [..]} }`, 429 throttled, `status 0` is a client-side "no network" |
| Idempotency | Files: `upload_key`. Drafts: `change_key` plus `base_revision`. Chat sends carry a client key. Payments use a reference. A retry with the same key must not create a second record |
| Throttles | Per route, e.g. login 5/min, register 6/min, uploads 20/min, chat send 30/min, draft save 60/min |
| Signed links | Email verification, team setup, account-deletion confirm use `signed:relative` |
| Realtime | `Broadcast::routes` authorises private channels with the same bearer token and eligibility rules |

## 2. Endpoint catalogue (current)

| Domain | Endpoints |
| --- | --- |
| Auth & session | `POST /auth/login`, `POST /auth/register`, `GET /auth/me`, `POST /auth/logout`, `GET /chrome`, `POST /verification/resend`, `POST /forgot-password`, `POST /reset-password`, `GET /email/verify/{id}/{hash}` |
| Security | `GET /security`, `POST /security/mfa/{start,confirm,cancel,disable,recovery}`, `POST /security/sessions/{others,all}` |
| Account | `GET /account`, `POST /account/{name,password,email,deletion,deletion/cancel}`, public `GET/POST /account-deletion` and confirm, `GET /account/email/verify/{id}/{hash}` |
| Dashboard & notices | `GET /dashboard`, `GET /notifications`, `GET /notifications/{id}`, `POST /notifications/read-all` |
| Lawyer onboarding | `POST /lawyer/application`, `POST /lawyer/credentials`, `GET /credentials/{id}/download`, `GET /applications/{id}/credentials` |
| Directory & profile | `GET /lawyers`, `GET /lawyers/{publicId}`, `GET/POST /profile`, `POST /profile/{submit,visibility}`, `GET/POST /availability`, `POST /availability/{id}/cancel` |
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
| Payments (simulated) | `GET /payments/{ref}`, `POST /payments/{ref}/simulate`, `GET /payments/{ref}/receipt`, public `POST /payments/webhook` (provider signature) |
| Bookings & earnings | `GET /bookings`, `POST /slots/{slot}/book`, `POST /bookings/{b}/{respond,cancel}`, `GET /earnings`, `POST /earnings/{beneficiary,withdraw}` |

## 3. Known contract weaknesses

1. **Envelope mirrors Blade views.** Field names and nesting follow view variables, so a web refactor can break mobile. Mobile reads shapes such as `data.groups`, `data.team`, `data.current[groupId]`.
2. **No machine-readable spec.** There is no OpenAPI file and no contract tests.
3. **No API version negotiation or deprecation policy** beyond the `/v1` prefix.
4. **Redirect envelopes** are used for create actions (the new id is parsed from `redirect`). This is fragile.
5. **Error format** is Laravel's default for 422 but not uniform for 403/404 messages.

## 4. Target contract (plan)

| ID | Work | Acceptance |
| --- | --- | --- |
| API-01 | Write an OpenAPI 3.1 file for every endpoint above (generated skeleton, then hand-corrected) at `docs/api/openapi.yaml` | Validates with a linter in CI; every route in `api.php` appears exactly once |
| API-02 | Introduce explicit JSON resource classes for the 12 screens mobile uses most (dashboard, cases, case detail, drafts, files, chat, practice, team, groups, bookings, earnings, plans) and return them alongside the envelope under `resource` | Mobile switches to `resource`; the Blade-shaped `data` is frozen then removed in a later version |
| API-03 | Contract tests: for each documented endpoint, assert status codes, required keys and types with fixtures | CI fails on drift |
| API-04 | Create-endpoints return `{ id, location }` instead of requiring redirect parsing | Mobile no longer parses redirects |
| API-05 | One error shape `{ message, code, errors? }` for 4xx | Mobile `ApiError` maps `code` |
| API-06 | Deprecation policy: additive changes allowed in `v1`; breaking changes need `v2` and a mobile minimum-version check at `GET /chrome` | Documented here and implemented |
| API-07 | Minimum-supported-app-version gate returned by `/chrome` | Old app versions get a clear update prompt |

## 5. Planned endpoints (not built)

| Area | Endpoints (proposed) | Backlog |
| --- | --- | --- |
| Push | `POST /devices` (register token), `DELETE /devices/{id}`, notification preferences | PUSH-01..03 |
| Calls | `POST /bookings/{b}/call/start`, `GET /bookings/{b}/call/credentials` (TURN), `POST .../call/end` | CALL-01..04 |
| Payments (real) | Gateway-specific order create, capture, refund, payout; webhook signature per ICICI docs | PAY-10..15 |
| Admin finance | Refund, hold/release, payout exception screens (Admin web; API only if mobile needs it) | PAY-20..23 |
| Sync | `POST /drafts/sync` batch (optional optimisation over per-draft save) | MOB-OFF-3 |
| Health | `GET /health` for load balancer, no private data | OPS-04 |

Rule for every new endpoint: authorise first, validate, make retries idempotent, audit sensitive actions, throttle, document in OpenAPI, add a feature test and a cross-tenant negative test.
