# 04 — Data Model and Invariants

Schema lives in 15 migrations under `portal/packages/platform/database/migrations` and is applied from `portal/admin/`. This file is a **conceptual** map. Before relying on a column name, read the migration; this document was written from code structure and controller queries, not from a schema dump.

## 1. Entity groups

| Group | Main tables (as used by the code) | Notes |
| --- | --- | --- |
| Identity | `users`, `personal_access_tokens`, password resets, two-step sign-in fields | `account_type`: `lawyer`, `client`, `staff`, `admin`; `account_status` |
| Lawyer onboarding | applications, credentials (private), review decisions | Approval gate before a lawyer can practise |
| Tenancy | `practices`, `memberships` (role, status, permissions JSON), `team_invitations` (reserves a seat) | Roles: `firm_administrator`, `senior_lawyer`, `junior_lawyer`, `clerk`, `accountant` |
| Practice records | clients, client links (confirmed by the client), `legal_cases`, assignments, shared updates, tasks, events, fee entries | Case access depends on role and assignment |
| Files | `stored_files` (incl. `capture_meta` json), file shares, scan status | Private, scan-gated, audited |
| Documents | templates and template versions, drafts, `draft_revisions` (immutable), confirmations, signatures, signature applications, final outputs | Output binds content, template, render settings, page count, signature state and digest |
| Communication | `conversations` (types `practice_client`, `firm_group`), `conversation_members` (`active`), messages, attachments | Access is evaluated live |
| Operations | support tickets and replies, notifications, deletion requests, audit log, settings, heartbeats | Audit supports filters and export |
| Money (simulated) | plans, plan assignments and history, orders, payments, ledger, bookings, slots, beneficiaries, payouts | Real gateway not connected |
| Platform | `jobs`, `cache` | Database queue and cache |

## 2. Invariants that tests must keep protecting

1. A user only sees rows of practices where they hold an **active** membership, and of cases they are assigned to or their role permits.
2. A client sees only what a lawyer explicitly shared and the client's link confirmed; revocation takes effect immediately.
3. A draft revision is never updated in place. A save creates revision *n+1* only if `base_revision` equals the current revision; otherwise 409.
4. The same `change_key` or `upload_key` yields one record.
5. A deed needs a lawyer review plus the linked client's confirmation of the **exact** revision digest; a new revision supersedes pending requests.
6. A final output is bound to its revision, template version and signature state; a later change cannot alter a paid or finalised artifact.
7. Seats: used plus reserved never exceed plan capacity; cancelling an invitation releases the seat; downgrade is guarded.
8. A closed or deletion-processed account cannot sign in or be reached by tokens.
9. Chat membership removal revokes read and send access immediately, including attachments and socket channels.
10. A file is not downloadable until the scan passes; every preview and download is audited.
11. Money amounts are integers in the smallest unit; rounding and tax follow the **owner-approved** rule (not yet received; simulated rule only).
12. Deletion of personal data follows the retention policy (not yet received).

## 3. Planned schema changes

| ID | Change | Needed by |
| --- | --- | --- |
| DM-01 | `device_tokens` (user, platform, token, last_seen, revoked_at) | Push |
| DM-02 | `calls` (booking, started_at, ended_at, status, ice server snapshot id) | Calls |
| DM-03 | Real gateway tables or columns (provider order id, provider event id unique for webhook idempotency, reconciliation status) | Real payments |
| DM-04 | `settlement_exceptions` and refund records with reasons and actors | Admin finance |
| DM-05 | Retention fields and purge job markers once policy arrives | Deletion lifecycle |
| DM-06 | Notification preferences per user and channel | Push, email |
| DM-07 | Template inventory fields for reviewed UP formats once supplied | Templates |

## 4. Migration rules

- Add, never edit, an applied migration.
- Every migration is reversible or documented as one-way with a reason.
- Run against the development DB only on purpose; tests use isolated test databases and never the development database.
- Audit-log triggers need DB privilege on the real server: verify during staging setup (OPS-05).
- Large backfills run as queued jobs, not inside a migration.
