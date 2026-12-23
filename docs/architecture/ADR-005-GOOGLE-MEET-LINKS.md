# ADR-005: Automatic Google Meet links per lawyer and client

Date: 14 December 2026. Status: implemented in the web portal and API. Needs Google credentials before real links can be created.

## Decision (user request)

The platform creates a Google Meet link itself. There is **one link per lawyer and client pair**, reused for every later online
consultation between the two. A link that has ever belonged to a pair is never given to another pair.

## PRD difference: needs the owner's written approval

PRDv2.2 excludes automated Meet creation (paragraph 0845) and asks for in-app WebRTC calls (PL-06). This feature does not
build PL-06 and does not replace it on paper. Get written approval before offering it to real users.

## How it works

- `meet_links` stores each link. Unique on the URL (no reuse across pairs, ever) and on (lawyer, client, current).
- Creation: queued when an online booking is confirmed; the **Create** button on the booking covers older bookings and failures.
- Who sees it: only the booking's own lawyer and client, on an online booking that is confirmed, completed or under resolution,
  while both accounts are active. `POST /api/v1/bookings/{id}/meet-link`.
- Replacement: the lawyer can issue a new link. The old one is kept as retired.
- Google: `spaces.create` with `accessType: OPEN`, from **one platform Google account**, so nobody has to be admitted by a host.

## Limits

- With `OPEN`, anyone who is given the link can join. The platform controls who is shown the link, not who opens it.
  Hiding a link in the portal (cancelled booking, replaced link) does not close the Meet room.
- No call status or duration is recorded. A call never completes a booking or releases money.
- Audio calls are the same link with the camera off.
- The mobile app shows Join and lawyer send-link controls (14 December 2026; emulator-checked with the simulator, not yet published to phones).

## Settings (Admin application only)

| Variable | Value |
|---|---|
| `MEET_DRIVER` | `none` (default), `google`, or `simulator` (never in production; its links are not real meetings) |
| `GOOGLE_MEET_CLIENT_ID`, `GOOGLE_MEET_CLIENT_SECRET` | OAuth client of type **Desktop app** |
| `GOOGLE_MEET_REFRESH_TOKEN` | From `php artisan meet:authorize` |

## Google setup

1. Google Cloud console: create a project and enable **Google Meet REST API**.
2. Configure the OAuth consent screen with scope `https://www.googleapis.com/auth/meetings.space.created`.
3. Create an OAuth client of type **Desktop app**.
4. Set the client ID and secret, run `php artisan meet:authorize`, sign in with the platform's Google account and follow the prompt.
5. Set the refresh token and `MEET_DRIVER=google`, then run `php artisan meet:check`.

Checked on 14 December 2026: a personal `@gmail.com` account can create spaces.
The scope is classed **sensitive**, and a consent screen left in "Testing" issues refresh tokens that expire after about 7 days,
so publish it and complete Google's verification before real use.

Update, 14 December 2026: no one has to press a button. A failed creation is retried up to five times, and opening the bookings page prepares a missing link for any confirmed online consultation still ahead. The button stays as a last resort.

Update, 14 December 2026: a lawyer can send a meeting link from a conversation (`POST /messages/{id}/meet`). A chat with exactly one lawyer and one client uses that pair's link; a firm group, or a practice-client chat with more people, has its own link (`conversations.meet_url`). Clerks and clients cannot send one. A member removed from a group keeps any link they saw until the lawyer sends a new one, and the old link is not switched off at Google.

Update, 14 December 2026 (user request): phone consultations get the link too; in-person ones do not. The link is shown in a highlighted box on the booking card and under "Your next calls" on the lawyer's and client's dashboard, and is written in the in-app notification to both (and therefore in push or email notices when those are enabled).
