# ADR-002: Realtime chat delivery with Laravel Reverb

- Status: Accepted by the user on 7 December 2026 (chat answer "Laravel Reverb (Recommended)").
- Deviation: the PRD names a Node.js/Socket.io realtime service. This ADR replaces that for the Laravel Website. The original PRD wording is unchanged; this is a recorded technical deviation, not a PRD edit.

## Decision

- Messages, membership, read state and attachments live in the shared Laravel package (`conversations`, `conversation_members`, `messages`) and are only reachable through authorised HTTP endpoints on the Website.
- Delivery signals use Laravel broadcasting with the Reverb server (Pusher protocol). The broadcast payload carries identifiers only (`conversation`, `message`); clients fetch content over HTTP, so nothing confidential passes through the socket.
- Private channel `conversation.{id}` is authorised by `Chat::access`, which recomputes eligibility on every subscription (confirmed Client link, active case assignment, active practice membership, active account).
- The browser client (`website/public/js/chat.js`) speaks the Pusher protocol over a native WebSocket (no npm build) and always falls back to HTTP polling (8 s when disconnected, 32 s safety poll when connected).
- Sending is idempotent per sender through `client_message_id`; retries never duplicate.

## Configuration

- `BROADCAST_CONNECTION=reverb` enables live delivery; any other value (including `log` used locally and in tests) leaves chat fully working via polling.
- `REVERB_*` keys were appended to the ignored Website `.env` without changing existing values; `.env.example` lists them empty.
- Run `php artisan reverb:start` in `admin/` to serve sockets (moved from `website/` by [ADR-003](ADR-003-ADMIN-SINGLE-BACKEND-API.md); channel auth is `/api/v1/broadcasting/auth` with a bearer token). Production needs a supervised Reverb process, TLS (`REVERB_SCHEME=https`) behind the proxy, and a queue worker because `MessagePosted` is a queued broadcast.

## Consequences

- One runtime (PHP) instead of an extra Node service; Admin never broadcasts.
- Mobile apps (later milestone) can use any Pusher-protocol client against the same channels and the same HTTP endpoints.
- Not verified yet: a live Reverb process on Laragon and production-like scaling.
