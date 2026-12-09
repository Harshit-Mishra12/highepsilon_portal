# ADR-003: Admin is the single backend; Website is a thin API client

- Status: Accepted by the user on 7 December 2026 ("making the Admin project the single backend. The Website becomes a thin front end ... The Android and iOS apps call the same API, so every rule lives in one place for all three").
- Supersedes: the parts of [ADR-001](ADR-001-SEPARATE-LARAVEL-APPLICATIONS.md) that made `website/` the schema, queue and scheduler owner, and the Website broadcasting part of [ADR-002](ADR-002-REALTIME-CHAT-LARAVEL-REVERB.md).

## Decision

The two Laravel projects stay separate (ADR-001 still holds for keys, cookies, hosts and login scopes), but their roles change:

| Concern | Owner |
| --- | --- |
| Database connection, migrations (from `packages/platform/database/migrations`) | `admin/` |
| Business rules, policies, audits, notifications, PDFs | `packages/platform` code, executed in `admin/` |
| Queue worker, scheduler (`platform:send-reminders`), Reverb, broadcasting auth | `admin/` |
| Staff admin panel (session login, `/`) and staff JSON (`/api/admin/v1`) | `admin/` |
| Public REST API for Website, Android and iOS (`/api/v1`) | `admin/` |
| Pages for the public, Lawyers and Clients | `website/`, rendered from Blade views in `packages/platform` |

The Website has **no database connection**, no migrations, no queue, no scheduler and no broadcasting. Its session (file driver by default) only holds the signed-in user's API token (`backend.token`), the cached user summary and the CSRF token. A test fails if any Website request issues a database query.

## API shape

- Authentication: Laravel Sanctum personal access tokens. `POST /api/v1/auth/login` and `/auth/register` return `{token, expires_at, user}`; `GET /auth/me`, `POST /auth/logout`. Tokens expire after `workspace.token_days` (default 30). Only Lawyer, Client and practice staff accounts may obtain tokens; Admin accounts are refused. Closed accounts lose the presented token and get 401.
- Password reset, closing an account and changing a password revoke tokens (all, or all but the current one).
- The existing controllers are reused. `PageResponse` turns their results into a JSON envelope:
  - a page: `{"__page":"view","view":"platform::…","data":{…typed…},"user":{…},"chrome":{…}}`, keeping the HTTP status. `data` uses `ViewData` tags (`o` model/object, `a` associative array, `c` collection, `p` paginator, `d` date) so the Website rebuilds the same view variables.
  - a redirect: `{"__page":"redirect","to":"/website/path","flash":{…}}`.
  - validation errors: Laravel's standard 422 JSON. Files, PDFs and plain JSON pass through unchanged.
  On API requests the page view is not rendered on the backend; emails, PDFs and partials still render normally.
- `X-Om-Page: 1` marks a browser page or form request from the Website. AJAX and mobile calls omit it and get JSON where a controller offers it (chat send, polling).
- `GET /api/v1/chrome` (public) returns the layout data (settings, counters, official links).
- Signed email links are generated relative and point to the Website host (`Links::signed`). The Website forwards them to the API path, where `signed:relative` verifies the signature, so one link works for browser and API.
- Broadcasting auth is at `/api/v1/broadcasting/auth` with a bearer token.

## Website request flow

1. Home, login, register and password forms are local Blade pages.
2. Login and registration call the API, then store the token in the session (`BackendGuard::signIn`, session id regenerated).
3. Every other path goes to `ProxyController`, which forwards method, query, form fields and uploaded files to `BACKEND_API_URL` with the bearer token, the page header, the client IP (`X-Forwarded-For`) and User-Agent. The response is rendered from the envelope (only `platform::*` views), turned into a redirect with flash data, mapped back to form errors (422), or streamed through (downloads).
4. A 401 signs the visitor out locally. A backend outage shows 503.

Admin must trust the Website's forwarded client IP only from known proxies: set `TRUSTED_PROXIES` in `admin/.env` (default `127.0.0.1,::1`).

## Consequences

- Rules live once, in the backend; the mobile apps will call the same `/api/v1` endpoints with bearer tokens.
- Every Website page costs one extra HTTP hop. Layout data for guests is cached on the Website.
- The envelope is designed for the Website's Blade views. Mobile clients can read the same `data` but will want stable, documented resource shapes; adding dedicated JSON resources for the apps is part of the mobile work.
- Payment, booking, calls, MFA and push are still deferred; they will be added to the backend API when built.
- Not yet verified: a hosted deployment with separate hosts and TLS, a live Reverb process, and the outdated cross-app Playwright spec (`tests/browser/specs/separate-applications.spec.js` still assumes the Website had its own database).
