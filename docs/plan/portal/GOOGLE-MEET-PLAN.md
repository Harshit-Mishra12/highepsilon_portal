# Google Meet links: plan

Decision and limits: [ADR-005](../../architecture/ADR-005-GOOGLE-MEET-LINKS.md).

## Steps

| # | Step | State |
|---|---|---|
| 1 | `meet_links` table with uniqueness rules | done |
| 2 | Google Meet client, simulator, link service | done |
| 3 | Create on booking confirmation (queued) | done |
| 4 | Join / Create / New link on the bookings page and API | done |
| 5 | `meet:authorize` and `meet:check` commands, deployment settings | done |
| 6 | Automated scenarios and browser check | done (14 Dec 2026, simulator) |
| 7 | Connect a real Google account and test a real call | pending (needs the owner's Google account) |
| 8 | Join button in the mobile apps | not started |

## Scenarios to test

1. Confirming an online booking creates one link; lawyer and client see the same one.
2. A later booking by the same pair shows the same link; no new Google call.
3. Same lawyer with another client: a different link. Same client with another lawyer: a different link.
4. In-person and phone bookings get no link.
5. Unpaid, cancelled and refunded bookings show no link and cannot create one.
6. Another client, another lawyer and signed-out visitors cannot see or create it.
7. Google failing never breaks payment; the Create button recovers later.
8. Pressing Create twice gives one link.
9. A duplicate URL from the provider is never saved for a second pair.
10. Only the lawyer can replace a link; the old one is never reused.
11. Switched off (`none`), or simulator in production: no button, request refused.
12. Suspended account: link hidden.
13. Google client: token and space requests, open access, errors.

## Test record, 14 December 2026

`MeetLinkTest` 14 scenarios; admin suite 204 tests (the only failure, a stale `openapi.json`, fixed by regenerating it and rerunning that test); website suite 16; browser flow `tests/browser/flow-specs/meet.spec.js` passed. All use the simulator or a faked Google API: no real Meet link or call has been tried.
