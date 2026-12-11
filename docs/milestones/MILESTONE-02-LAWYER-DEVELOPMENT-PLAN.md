# HighEpsilon — Milestone 2: Lawyer and Law Firm Software Development Plan

> **Current user-authorised architecture (7 December 2026):** Admin and website/portal are separate Laravel projects using Blade, with a shared PHP package for business rules/migrations. This supersedes earlier React web and combined-backend layout recommendations in this plan. Apply `website/`, `admin/` and `packages/platform/` per [ADR-001](../architecture/ADR-001-SEPARATE-LARAVEL-APPLICATIONS.md). Mobile React Native scope remains unchanged.

| Field | Value |
| --- | --- |
| Plan version | 1.0 — final developer execution plan |
| Prepared | 7 December 2026 |
| Project directory | `C:\Work\Laravel\lawyer-legal` |
| Milestone | Second Milestone — Lawyer and Law Firm Module |
| Payment | **25% of ₹2,10,000 = ₹52,500**; tax/payment administration follows the signed agreement |
| Contractual completion basis | Lawyer/Law Firm Module developed and verified by the client across its web panel, Android app and iOS app, including shared functionality required for the included workflows |
| Present status | Planning deliverable; application development, external approvals, tests, payment receipt and client verification are not asserted as completed |
| Execution model | Complete feature slices across backend, web and mobile, with necessary Admin/Client integrations developed alongside them |

## 1. Purpose, authority and milestone boundary

This is the implementation plan for delivering the complete Lawyer and Law Firm module, not a proposal to build a few dashboard screens. A developer should use its work packages, contracts, invariants, dependency gates and acceptance scenarios to implement and verify the milestone from an empty or partially prepared repository through client demonstration.

### 1.1 Source references

- [Milestone 1 kickoff and first-slice handoff](MILESTONE-01-KICKOFF-PLAN.md).
- [Detailed PRD understanding](../prd/PRDv2.2-understanding.txt).
- [25-point project explanation](../prd/HighEpsilon-25-point-project-understanding.txt).
- [Full project delivery plan](../prd/HighEpsilon-full-development-plan.txt).
- Original PRD and complete extraction: `C:\Users\Harshit Mishra\OneDrive\Documents\ChatGPT\Legal SaaS Platform\docs\prd`.

Original document SHA-256: `074c5e11e8e5fe6c4f2102139e9181734e95de26599332e835c9f11840792696`.

The file is named v2.2 but the visible title says v2.1. Use the exact approved source and authorised changes; do not silently settle that discrepancy. The source Section 7.3 Second Milestone, extraction blocks `[0762]`–`[0764]`, establishes the milestone criteria above. Those block labels are not page numbers.

This plan fixes the engineering execution structure. It does not invent the missing legal inventory, prices, business policies, provider capabilities or external approval results. “Final plan” does not turn an unresolved input into an approved rule. Source document instructions remain product requirements/party obligations, separate from the user's instructions to the developer or assistant.

### 1.2 What must be working at Milestone 2

1. All six Lawyer requirements, **LW-01 through LW-06**.
2. All Lawyer-applicable shared functionality, **PL-01 through PL-08**, including native capabilities and offline drafts.
3. Working Admin controls needed to approve lawyers, manage templates/plans, resolve financial exceptions, support users and inspect required audit evidence.
4. Working Client participation needed to verify linking, selected sharing, consultation booking/payment, messages/calls, completion and relevant confirmation.
5. Authoritative financial/document services and configured rules required by those Lawyer workflows.
6. Usable Lawyer web, Android and iOS implementations, with actual test evidence for their supported capabilities.
7. Client verification of the completed milestone and an accurate handoff to later work.

The milestone does not require final completion of every independent Client feature, the full Admin reporting/settings product, production store publication or the final whole-project UAT. Those belong to their later milestones. However, **a required Lawyer dependency cannot be postponed simply because its screen belongs to Admin or Client**.

### 1.3 What counts as completion

| Result | Treatment |
| --- | --- |
| Screens wired to fake responses | Prototype only; not delivered workflow |
| Backend working but Android/iOS missing | Partial; not Milestone 2 complete |
| Mobile build compiles but required journey untested | Build evidence only; not functionality verification |
| Mocked payment/refund/payout | Automated/prototype evidence only; not actual provider capability |
| Verified supported sandbox flow | Integration evidence for the recorded environment; not live merchant approval |
| Live feature disabled because required provider capability is absent | Correct safe gating, but unresolved milestone scope/acceptance must be recorded; do not silently count it complete |
| Complete required workflows on all applicable Lawyer surfaces, integration evidence and client verification | Eligible for Milestone 2 completion under the PRD |

A later external dependency may require written scope/release-sequencing resolution. Record that explicitly; the developer cannot waive an included requirement unilaterally. Client verification should be documented as evidence; this plan does not add a new contractual payment condition beyond the PRD.

## 2. Requirement and surface coverage

### 2.1 Lawyer delivery matrix

| Requirement | Lawyer web | Lawyer Android | Lawyer iOS | Required integration |
| --- | --- | --- | --- | --- |
| LW-01 dashboard, profile, availability | Complete | Complete | Complete | Approval, consent, plan, directory and booking snapshots |
| LW-02 cases, clients and fees | Complete | Complete | Complete | Files, assignments, selected Client shares, manual fee outputs |
| LW-03 calendar, team, tasks | Complete | Complete | Complete | Seats/roles, reminders, official links and eligible calls |
| LW-04 lawsuit/case drafts | Complete | Complete | Complete | Templates, editor, dictation capability, versioned PDF/signature/shares |
| LW-05 property deeds | Complete | Complete | Complete | Approved formats, validation, lawyer review and Client confirmation |
| LW-06 consultation desk/earnings | Complete | Complete | Complete | Booking, Client completion, provider release/refund/payout and bank verification |

### 2.2 Shared and supporting requirement allocation

| PRD ID | Milestone 2 implementation scope | Later boundary |
| --- | --- | --- |
| PL-01 | Lawyer/staff auth, Client/Admin auth needed for integration, approval, recovery, sessions, MFA where enabled, deletion request and applicable lifecycle controls | Finish any independent Client presentation in M3; no bypass of shared policies |
| PL-02 | Private files/workspaces/case permissions, selected share/revoke, safe uploads and controlled downloads | Complete remaining Client-only organisation UI in M3 |
| PL-03 | Full Lawyer editor, native/tested web dictation, canonical PDF/version pipeline | Full Client application catalogue/custom workflow presentation in M3 |
| PL-04 | Own-signature capture/cleanup/placement/version consent for Lawyer output and required counterpart confirmation | Remaining independent Client authoring presentation in M3 |
| PL-05 | Lawyer workflow notices, email/push/in-app, device refresh, reminders and manual WhatsApp | Additional Client-only event presentation in M3 |
| PL-06 | Lawyer private/support/firm groups, permitted attachments and eligible calls, with real Client counterpart | Full Client dashboard/navigation polish in M3; no deferred Lawyer communication path |
| PL-07 | Full Lawyer mobile scanning/GPS and private upload integration | Full Client capture product delivery in M3 |
| PL-08 | Full bounded Lawyer Android/iOS cache/sync/conflict lifecycle | No Client/web offline replication is in scope |
| SA-01 | Working independent/junior review, reasons/history, suspension/reactivation and affected booking exceptions | Full platform dashboard polish/overview in M4 |
| SA-02 | Working reviewed template mapping/version/publication and applicable rate configuration | Remaining Admin catalogue/report polish in M4 |
| SA-03 | Working plans, verified paid terms, seat capacity/reservations, expiry/downgrade and billing evidence | Remaining Admin overview/report presentation in M4 |
| SA-04 | Working payment detail/refund approval/release/payout exception/reconciliation operations used by Lawyer workflows | Broader included reporting presentation in M4 |
| SA-05 | Necessary support/status/policy/official-link configuration, granular staff rights and audit inspection | Complete remaining Admin settings/overview and approved placements in M4 |
| LW-01 | Full Lawyer dashboard/profile/availability | None deferred |
| LW-02 | Full case/client/manual fee records | None deferred |
| LW-03 | Full calendar/team/tasks | None deferred |
| LW-04 | Full lawsuit draft/case preparation | None deferred |
| LW-05 | Full approved deed workflow | None deferred |
| LW-06 | Full consultation/earnings workflow | None deferred |
| CL-01 | Verified counterpart account, own selected shared records/files/support, messages and relevant history | Complete Client module in M3 |
| CL-02 | Eligible profile/slot/fee selection, checkout, booking/call and completion counterpart needed for LW-06 | Remaining full directory/filter/profile-PDF product presentation in M3 |
| CL-03 | Any explicit Client review/confirmation/share needed for supplied Lawyer workflows | Independent Client application/private-authoring product in M3 |
| TX-01 | Working timed reservation, verified collection, completion and exception rules | No deferral of Lawyer-dependent financial semantics |
| TX-02 | Working shared version/access/quote/entitlement foundation and included Lawyer exports; protect chargeable file sharing | Full Client paid-export journeys/category UI in M3 |
| TX-03 | Working provider-held allocation, fees, release, beneficiary, withdrawals and reconciliation | No deferral of Lawyer-dependent settlement semantics |

Use this matrix in the delivery backlog. For each requirement track the exact stories, surfaces, dependencies and evidence. Shared components developed here must be reused in M3/M4 rather than reimplemented with conflicting rules.

### 2.3 Counterpart implementation rule

Use real restricted Admin/Client screens and authorised APIs for integration, not direct database edits presented as user journeys. A narrow counterpart flow is sufficient where that is all the Lawyer dependency needs. A full M3/M4 product is not required here.

Prepare Client web and native counterpart paths needed for the agreed call/device matrix so Lawyer web/Android/iOS calls can be exercised against actual supported clients. Where a test uses only one counterpart surface, record that limitation and schedule remaining required cross-product coverage. Never label all combinations passed from one browser-only demo.

## 3. Entry conditions and dependency controls

### 3.1 Inspect rather than assume

At plan preparation the inspected project root contained references and milestone plans, not an application implementation. Reinspect before execution. Reuse verified Milestone 1 post-kickoff foundation work if it exists; otherwise implement it under M2-01–M2-03. **Milestone 1 payment does not prove that foundation software exists.**

Confirm written source approval, kickoff advance receipt and usable starting inputs according to the PRD. Record facts with authorised evidence; creating this plan does not satisfy them.

### 3.2 Input register

| Input/decision | Responsible source | Needed before | Behaviour while missing |
| --- | --- | --- | --- |
| Governing revision, signed inventory, approved changes | Owner/coordinator | Scope baseline and acceptance | Record conflict; no invented scope |
| Named team, calendar, device/build access | Delivery lead/owner | Resource-loaded dates/native verification | Estimate from actual capacity; track missing platform access |
| Credential checklist/constraints/public fields/consent | Owner/legal reviewer | Approval/publication acceptance | Implement permitted structure; block unsupported publication |
| Plan prices, terms, seats, trial, downgrade and included exports | Owner | Production entitlement and billing acceptance | Synthetic isolated fixtures for tests only; unconfigured production stays blocked |
| Legal templates/source samples/fields/witness/unit rules | Owner/legal team | Template/deed/PDF acceptance | Request representative samples immediately; no arbitrary format substitute |
| ICICI product/docs/authenticated webhooks/sandbox/beneficiary/hold/release/payout | Owner/provider | Financial integration acceptance | Continue independent work; block affected integration/live actions |
| Tax/rounding, fee formula, cancellation/reschedule/no-response/refund/hold/payout policy | Owner | Financial rule acceptance | Track explicit configuration gaps; never ship guessed financial defaults |
| Product/platform mobile payment route | Owner with current store review | Native purchase UI/submission | Existing-entitlement use only where approved; no unapproved purchase prompts |
| Email, push, hosting/storage/TLS/signalling/TURN accounts/cost ownership | Owner/DevOps | External/staging/native integration | Approved local test equivalents remain visibly non-production |
| English/Hindi/Hinglish samples and quality/latency/device matrix | Owner/QA | Speech acceptance | Record actual provisional tests; no guaranteed engine support |
| File/page/capture/cache/expiry/retention/deletion policy | Owner | Affected lifecycle acceptance/live enablement | Use explicit test parameters; do not declare production policy approved |
| Chat/group/support relationships and professional publication/contact rules | Owner | Communication/directory acceptance | Restrict unconfigured paths; no global conversations |

Each unresolved entry needs a real owner, needed-before task/gate, status, affected surfaces and evidence. Distinguish `NOT_IMPLEMENTED`, `IMPLEMENTED_NOT_VERIFIED`, `BLOCKED_INPUT`, `VERIFIED_SANDBOX` and `VERIFIED_FOR_RECORDED_ENVIRONMENT`. Production activation is a separate state.

Missing later inputs do not stop all coding. They do stop unsupported business rules, production actions and claims of complete affected acceptance. Resolve provider/store/inventory issues early rather than during the final milestone demo.

## 4. Architecture and implementation conventions

### 4.1 Deployment boundaries

Use the PRD stack with a modular Laravel business API, React web products, separate React Native Lawyer/Client products, MySQL/RDS, private S3 files, Node/Socket.io persisted chat/signalling and WebRTC/STUN/TURN. Lawyer offline data uses encrypted SQLite with OS-secured keys.

Recommended layout, adapted to inspected code:

```text
backend/                 Laravel APIs, policies, domain actions, jobs, migrations/tests
web/admin/               Required Admin controls; remaining product grows in M4
web/lawyer/              Complete Lawyer/Firm web product
web/client/              Required counterpart flows; remaining product grows in M3
mobile/lawyer/           Complete Lawyer Android/iOS product
mobile/client/           Required native counterpart flows for integrated validation
services/realtime/       Socket.io message/signalling service
infrastructure/          Reproducible environment/deployment configuration
docs/                    Requirements, decisions, API, tests and milestone evidence
```

This is a recommendation, not permission to relocate or overwrite existing work. Share deliberate API/schema/UI utilities while preserving separate product permissions and application identifiers. Do not add unrelated microservices or paid infrastructure by default.

### 4.2 Business-rule ownership

- Laravel owns account/approval/membership, tenant/record access, plans/entitlements, versions, bookings and financial transitions.
- Node authenticates sessions and enforces current authoritative membership/booking permissions; it cannot trust caller-supplied role/room membership.
- Browsers and apps submit intent; they do not calculate authoritative payments, approve their own credentials or decide their own export rights.
- Background jobs perform slow rendering, notices, reconciliation and retries using scoped records, current eligibility and duplicate-safe transitions.
- Native bridges expose supported speech/camera/location/cache capabilities. OS/browser limitations are explicit product states.

### 4.3 Coding and delivery standards

1. Use versioned API contracts, validated request inputs, scoped queries/resources and action-level policies. Avoid unrestricted mass assignment of owner, role, tenant, paid status or review fields.
2. Keep controllers thin; place coordinated writes/transitions in named domain actions/services with clear transactions and audit responsibility. Avoid a generic service layer that merely duplicates framework calls.
3. Version schema migrations and lockfiles. Validate compatible supported runtime/library versions at implementation time; this plan does not prescribe an unverified latest version.
4. Use MySQL constraints/transactions/locks for concurrent correctness. A cache lock alone is not the source of financial truth.
5. Use exact money representations and explicit currency; store approved calculation/rounding inputs with the transaction. Server times should be consistent (recommended UTC), with user-facing time zones explicit and GPS capture visibly IST as required.
6. Use stable client operation IDs for retryable creates, draft changes, messages and bank intents. Different legitimate business actions must not collide on one deduplication key.
7. Dispatch side effects after committed state. Use durable outbound intent/outbox records for critical provider work so a process crash cannot lose a payment/release/payout instruction; retries remain safe.
8. Logs contain references, status and safe diagnostics, not document/chat bodies, passwords, verification secrets, raw tokens or full bank details.
9. Apply reviewable feature changes with appropriate tests, documentation and staging evidence. Do not claim feature completion merely because code compiles.

### 4.4 Feature definition of done

A task is complete only when its approved behaviour, applicable web/native UI, API validation/permissions, failure/retry states, audits/notifications and relevant tests are implemented; it is integrated with dependencies and demonstrated on staging/internal builds. External limitations and remaining blockers are explicit. See Section 12 for milestone-wide acceptance.

## 5. Data model and invariants

Finalise concrete names in the architecture record before migrations; these logical groups define required relationships without mandating a table for every noun.

| Domain | Data to model | Required invariants |
| --- | --- | --- |
| Identity | Users, verification/recovery, sessions/devices, permanent Lawyer/Client IDs | Single issuance, secure secrets, revocable online access; role ID is never a password |
| Review | Application references, submitted credential versions, files and decisions | Approval changes professional state without creating a second identity; reason/history retained |
| Practice | Practices, memberships, roles/grants, invitations and seat reservations | Independent sign-up grants no firm access; owner/senior/junior seats plus reserved invitations stay within capacity |
| Plans | Versioned plan terms, subscriptions, paid orders/receipts and entitlements | Paid term only from verified source; downgrade/expiry preserve required history/commitments |
| Practice clients/cases | Internal clients, confirmed portal links, cases, parties, assignments/status history/private notes | Internal record is not portal identity; link does not grant the entire matter |
| Work/calendar | Hearings, meetings, tasks, reminders/supersession state | Valid assignee/current permission, practice-entered hearing source, no duplicate stale reminder |
| Manual fees | Fee records, receipts/invoice snapshots and corrections | Label manual source; distinct from subscriptions and provider consultation ledger |
| Files/shares | Asset metadata/storage refs, owner/source, validated status, grants/revocations, access events | Private/quarantined until permitted; recipient access checked each retrieval; audit semantics explicit |
| Templates | Catalogue, jurisdiction/audience, immutable published revisions, field schema/review evidence | Only reviewed versions publish; retirement does not break old paid records |
| Drafts | Draft/workspace/case refs, revisions, structured values, printable text, private notes, base revision | Immutable reviewed revisions, optimistic concurrency, notes excluded from printable output |
| Output/signatures | Render inputs/profile, artifacts/hashes/page counts, own-signature asset/consent/placements | Exact version binding; edit creates new unsigned revision; no automatic signature reuse |
| Capture | Scan/GPS asset/source, device time/location/accuracy, server receipt, local pending ref | Imported upload cannot claim new GPS capture; preserve stamped saved image |
| Booking | Availability, checkout reservations, bookings/price-time-terms snapshots, responses/exceptions | No conflicting active reservation/booking for one lawyer's overlapping time; late payment is exception |
| Finance | Orders/attempts/events, allocations, fees, ledger postings, beneficiaries, release/refund/payout intents and reservations | No duplicate effect/overdraw; unknown provider state stays unresolved; record adjustments instead of rewriting history |
| Realtime | Conversations/memberships, messages/attachments, read acknowledgements, technical call sessions | Current authorisation for history/send/join; no stored call media; call state is not completion |
| Operations | Notices/outbox/jobs, support tickets, audit, retention/deletion cases | Restricted staff scope, privacy-safe events, recoverable jobs and auditable lifecycle |
| Offline | Device cache metadata, secure local drafts, base revision and change IDs | Bounded authorised draft text/form values only; no queued finance/signature replay |

Minimum indexing/constraint review: identity uniqueness, credential application references, tenant plus common case/date/assignee filters, membership/seat state, draft revision uniqueness, active reservation/overlap protection, original provider event/operation references, stable message/change IDs and audit lookup fields. Enforce owner/tenant consistency across related records, not just on the top-level route.

## 6. Ordered implementation work packages

Every package includes code, applicable UI, tests, documentation and evidence. A package with a forward integration dependency may be developed provisionally, but cannot be marked fully verified until that integration passes.

### M2-01 — Bootstrap, reuse foundation work and run early proofs

**Owner:** lead/platform engineers. **Dependencies:** source/start baseline and workspace access. **Coverage:** all domains' foundation.

- Inspect repository/instructions/status; preserve current work and inventory Milestone 1 F-01–F-10 evidence if any. Do not duplicate already verified work.
- Establish compatible pinned Laravel/MySQL/React/native/Node builds, configuration templates, synthetic fixtures, CI and staging; keep secrets outside Git.
- Build Lawyer Android/iOS shells immediately and verify macOS/Xcode/signing access; start required Client counterpart shells too.
- Define API/schema/policy contracts, design components, server error envelope and safe structured diagnostics.
- Run early bounded proofs for full ICICI path, Hindi canonical PDF/signatures, native speech/camera/GPS/encrypted SQLite, authenticated TURN calls and two-device draft conflicts. Record actual versus mocked results.
- Establish requirement/permission/decision/build/device matrices and named task ownership.

**Acceptance:** reproducible setup/build evidence exists; high-risk findings have owners and affected tasks; no unavailable integration is claimed operational. First native builds are not postponed to the final package.

### M2-02 — Identity, lawyer approval and protected account access

**Owner:** backend with Admin/web/mobile owners. **Dependencies:** M2-01. **Coverage:** PL-01, SA-01, foundational CL-01/LW-01.

- Implement secure Lawyer/Client registration with email/mobile/password, email verification/resend/recovery, expiry/single use/rate limits and stable once-issued IDs.
- Separate basic activation, professional review, membership and financial entitlement. Clients activate without a manual approval queue; phones are not verified by email activation.
- Implement individual invited staff setup and junior credential submission/review; applicant corrections/rejection retain identity/application history.
- Build Admin queue/details/controlled credential views/approve/reject/request information, reasons, stale-state protection, suspension/reactivation and safe notices.
- Add secure sessions/logout/revocation and MFA where enabled; status/support and allowed browsing remain distinct from professional endpoints.
- Deliver these journeys on Lawyer web/Android/iOS and required Admin/Client counterparts; no public admin self-registration.

**Acceptance:** valid/expired/reused links, concurrent activation, correction/rejection/reapproval, suspension and direct privilege-escalation attempts pass the expected permission tests with unchanged identities.

### M2-03 — Practice membership, roles, plans and seat enforcement

**Owner:** backend/lead plus team UI owners. **Dependencies:** M2-02; paid-term integration M2-13 before final verification. **Coverage:** SA-03, LW-03, PL-01/02.

- Implement independent practice and firm membership model with firm administrator, senior/junior lawyer, clerk/accountant and explicit action grants.
- Invite individual users; reserve lawyer seats atomically. Count lawyer owner in capacity; clerks/accountants consume no lawyer seat or lawyer power.
- Require separate junior approval and valid reserved capacity at activation. Make resend/accept/cancel safe under duplicate and competing requests.
- Enforce capacity on invitation/approval/activation/reactivation and block downgrade below used plus reserved capacity. Deactivation/cancellation releases capacity while preserving history.
- Implement plan version/term/expiry and used/reserved/available display, upgrade feedback and permitted renewal flow. Verified payment activates paid terms after M2-13.
- Preserve history and pre-existing paid commitments on expiry; distinguish new restricted work from historical/commitment access.
- Deny clerk financial ledger/refund/withdrawal access and default accountant payout/refund/unrelated-case access through every endpoint.

**Acceptance:** competing invitations cannot oversubscribe; changing role labels cannot bypass approval; expired/downgraded plans and reactivation obey approved rules. Local synthetic entitlement fixtures never activate production plans.

### M2-04 — Private files, workspaces, selected sharing and audit

**Owner:** backend plus web/mobile file owners. **Dependencies:** M2-02/03; export entitlement M2-13 where applicable. **Coverage:** PL-02, SA-05, LW-02 and counterpart CL-01.

- Implement Practice Workspace/My Files/Case Files/Shared With Me as role permits, file owner/source/date/scope/tags and supported preview.
- Validate content/type/size, malware/quarantine state and safe processing. A failed/unavailable required safety check cannot quietly publish an unchecked upload.
- Store private assets with scoped references; controlled short-lived retrieval rechecks current access and export entitlement where applicable.
- Link assets only to authorised cases; expose explicit recipient-confirmed share/revoke for selected records. Client uploads remain private until permitted submission.
- Keep private notes, other Client records and credential documents out of generic shares/search results/attachment pickers.
- Audit successful upload/download/export/delete with actor/record/server time/observed IP and permitted credential access/sharing. Distinguish issued URL from an observed successful server-delivery event; define the controlled access path accordingly.
- Show progress, unsupported/rejected files, retry, pending upload, revoked/expired link and missing preview states.

**Acceptance:** cross-tenant/Client file IDs and direct links fail; revocation stops future portal retrieval, retries do not duplicate accepted files, and external downloaded copies are honestly outside recall/tracking.

### M2-05 — Lawyer dashboard, public profile and availability

**Owner:** Lawyer web/mobile with backend. **Dependencies:** M2-02/03; aggregates integrate M2-06/07/14/15. **Coverage:** LW-01.

- Dashboard: today's meetings, upcoming hearings, tasks, client requests, outstanding fees and plan state, all filtered by current permission.
- Profile: name/contact/address/city/district, languages/legal areas/court/practice, qualifications/self-declared experience, consultation fee/modes.
- Separate editable private fields and reviewed/public data; capture publication consent and preview. Material credential changes require re-review before publication.
- Visibility changes stop new eligible public discovery while preserving existing booking obligations under policy; suspension removes eligible search/booking and queues affected paid commitments.
- Availability calendar supports approved dates/times/duration/mode/fee, conflict validation and clear timezone. Preserve existing booking snapshots when new prices/availability change.
- Support manual existing Google Meet link/venue through meeting/booking workflows; no automated meeting/calendar integration.

**Acceptance:** published fields are consented/approved only, dashboard totals never leak another practice, and profile/time/fee edits do not silently mutate a confirmed booking.

### M2-06 — Cases, internal clients, linking and manual legal fees

**Owner:** backend and Lawyer UI owners. **Dependencies:** M2-03/04. **Coverage:** LW-02 and counterpart CL-01.

- Implement case reference/number/title/type/court/parties/status/next date/assignee/notes, identifier search/status-date-assignee filters and closed/inactive history.
- Case detail: Overview, Files, Activity, Fees and Client-Visible Updates; private notes are separately stored/scoped and excluded from printable/shared output by default.
- Maintain internal practice clients with contact and linked case/meeting/shared-document history; do not require portal registration to record an internal client.
- Confirm correct active verified Client ID before portal linking; explicit selected grants only. Handle incorrect/stale recipient/link attempts without exposing another account's records.
- Implement manual fees, due amounts, manual receipt/payment entries and relevant invoice/receipt output with source labels and approved correction/audit behaviour.
- Keep manual case fees, provider consultation money and SaaS billing distinct in storage/UI/permissions.

**Acceptance:** create/filter/close matter, link a Client, share one file/update, confirm Client sees only that grant; test assignee removal/private-note denial and manual-vs-provider source labels.

### M2-07 — Hearings, meetings, team assignments and tasks

**Owner:** backend/Lawyer UI. **Dependencies:** M2-03/06; reminder/channel integration M2-20. **Coverage:** LW-03, PL-05.

- Implement practice calendar and authorised list views for hearings, meetings, tasks and deadlines.
- Hearing fields include linked case/date/time and visible practice-entered source. Official e-Courts/e-Filing links are approved external URLs; no retrieval/filing promise.
- Meetings retain permitted venue/existing external URL; eligible consultations link to M2-17 calls.
- Tasks capture title/case/assignee/priority/status/deadline; eligible seniors assign and current assignees update permitted progress.
- Validate schedule conflicts and membership; deleting/changing events supersedes reminders atomically and prevents duplicate stale notices.
- Remove assignment-based access when reassigned/deactivated; revoke related active subscriptions/caches on the next applicable checks, not by deleting history.

**Acceptance:** calendar filters/permissions, valid/invalid assignees, changed deadlines, one reminder per configured event/channel, cancelled superseded reminders and immediate online reassignment denial work across Lawyer surfaces.

### M2-08 — Reviewed template catalogue and configuration

**Owner:** backend/Admin template UI with legal reviewer. **Dependencies:** approved samples/inventory, M2-04; renderer proof M2-01. **Coverage:** SA-02, PL-03, LW-04/05.

- Implement title/category/department/court/application type/state/district/audience, usage guidance, field mapping/validation and attachment requirements using supported form fields.
- Store immutable published revision and legal review evidence/reviewer/date. Lawyer-only deed audience is enforced in APIs as well as pickers.
- Preview representative sample before publish; reject unresolved placeholders/missing required mappings/unsupported fields.
- Publish/retire/version without modifying existing draft/paid artifacts; eligible draft migration duplicates to a current template rather than silently replacing its source revision.
- Map all Lawyer formats expressly included in the signed inventory, not just one demo. One reviewed deed validates the engine; additional included deeds still require implementation.
- Keep rate/category configuration ready for M2-13 and Client export extension; no unrestricted layout builder or invented unlimited format commitment.

**Acceptance:** reviewed application/lawsuit/deed templates render approved samples; retired originals remain retrievable under original access/entitlement and unreviewed versions cannot publish.

### M2-09 — Shared editor, immutable versions and canonical PDF

**Owner:** backend/rendering plus Lawyer web/mobile editor owners. **Dependencies:** M2-04/08; M2-11 signatures and M2-13 entitlements before final export verification. **Coverage:** PL-03, LW-04/05.

- Implement title, supported paragraphs/headings/basic formatting, structured fields and attachments/references. Use a documented editor representation shared by web/native and server; sanitise unsupported/unsafe markup.
- Save/reopen authorised revisions with base-revision checks, visible save failure and preservation of unsaved user text. A text/template change creates a new version.
- Keep internal preparation notes separate from printable body. Reused case values are explicit draft inputs, not a live link that changes previously reviewed documents.
- Render canonical server output with pinned fonts/page size/page breaks; preview and final PDF use the same version/render profile. Verify Hindi/Latin shaping and long-content pagination.
- Bind template revision/content/structured values/render configuration/page count to immutable output metadata; attach signature state and final artifact hash without overwriting paid output.
- Implement finalise/download/print and repeat retrieval with server-side access/plan entitlement, including direct URLs/print sources and external share pathways.
- Keep draft preview distinct from entitled final output so protected chargeable files cannot be retrieved through a raw preview URL. Review remains usable; do not promise screenshot prevention.
- Expose queued render progress/failure/retry; failed rendering cannot be treated as finalised or accurately quoted.

**Acceptance:** web/native reopen the same saved content, concurrent changes preserve versions, exact canonical pages are used and repeated final download returns the original entitled artifact. Corrupt/encrypted unsupported source PDFs are resolved before any page quote.

### M2-10 — English, Hindi and Hinglish dictation

**Owner:** native/web engineers with QA. **Dependencies:** M2-09 editor contract and approved sample/device targets. **Coverage:** PL-03.

- iOS uses the PRD's Apple Speech/SFSpeechRecognizer pathway, Android uses SpeechRecognizer and web uses supported SpeechRecognition/prefixed implementations with capability checks.
- Expose mode selection, recording/processing state, start/stop, editable transcript review and explicit insertion into the selected field/editor.
- Handle denied permissions, unavailable languages/recognizer, interruptions/network errors and unsupported browser state without losing typed content.
- Detect/report actual offline support; native invocation alone is not proof of offline operation. Hinglish is mixed-speech testing, not a guaranteed universal language mode.
- Explain OS/browser service processing/network use; do not routinely upload/retain raw audio in HighEpsilon. Do not silently add a paid speech service.

**Acceptance:** approved English/Hindi/mixed samples and denial/unavailable/network/manual-fallback cases are recorded per device/browser/OS; user-corrected text survives save/reopen.

### M2-11 — Own-signature image cleanup and confirmed placement

**Owner:** image/rendering backend plus web/native UI. **Dependencies:** M2-04/09; camera integration M2-18. **Coverage:** PL-04.

- Capture own handwritten signature on mobile or choose a permitted image; validate and safely remove background with transparent preview/crop/retake/cancel.
- Let user move/place on selected pages or all pages, inspect each intended placement, adjust/omit and confirm together. Use canonical page coordinates so viewer scaling cannot shift output positions.
- Warn on off-page/required-content overlap using supported placement rules; test page dimensions/orientation.
- Store private signature/image artifacts and consent/actor/server time/version-or-hash/placement records. A confirmation authorises only the reviewed document/version/placements.
- Editing signed content creates a new unsigned revision and preserves the older controlled version; never automatically reapply another party's or a prior signature.
- Label Signature Image as visual imprint. No DSC/Aadhaar eSign/OTP/witness identity assurance.

**Acceptance:** transparent result, selected/all-page placement, cancellation, version edit and explicit reconfirmation match preview/output across web/Android/iOS; no access to another user's signature asset.

### M2-12 — Complete lawsuit drafting and property deeds

**Owner:** Lawyer UI/backend with legal reviewer. **Dependencies:** M2-06/08–11/13. **Coverage:** LW-04, LW-05.

- Lawsuits: blank/approved format, matter/title/parties/relief or prayer/body/attachments, editable typed/dictated full draft, case-data reuse and private preparation notes.
- Deeds: approved state/district/type combinations; party relationship/address/contact/required identity; village/locality/tehsil/district/khata-khasra-gata-plot identifiers; area/unit/description and four separate boundaries.
- Deed terms: consideration/payment, possession/rights/declarations, witness names/addresses/required details and attachment list; enter repeated values once and populate consistently.
- Validate format-specific required fields, units/witness/attachment rules. Record lawyer review and Client detail confirmation against the selected version with actor/source/evidence as approved.
- Preview/correct/export/print with revision/date/preparing lawyer and review/draft-use notices. An edit requires renewed relevant review/confirmation; no document can inherit an unrelated approval.
- Client counterpart must be sufficient for the approved confirmation method; do not label a lawyer's unverified checkbox as independently confirmed Client consent.
- No title verification, official registration, stamp-duty/court-fee calculation, generative pleadings or legal-validity certification.

**Acceptance:** every included Lawyer format has sample-output evidence; one reviewed deed exercise proves long/repeated values/boundaries/witness validation and version-specific review/confirmation.

### M2-13 — Verified collections, paid plans and export entitlements

**Owner:** backend/payment lead, required Admin and counterpart UI. **Dependencies:** approved provider/specifications/rates/store route, M2-03/08/09. **Coverage:** SA-03/04, TX-02 and shared finance.

- Implement provider adapter against actual supplied ICICI documentation; separate sandbox/live credentials/config and visible test environments. Verify webhook authenticity/status, original order/amount/currency and supported transaction type.
- Create orders/price snapshots/attempts/receipts and duplicate-safe provider event ingestion. A browser return URL or mobile success callback cannot activate a plan or paid export.
- Paid plan purchase/renewal activates approved term/seat entitlement only after verified outcome. Do not add recurring bank mandates/auto-renewal semantics not supplied by scope/policy.
- Implement exact-version export entitlement and quote infrastructure for approved application/public-profile/supplied-record categories; included Lawyer exports use active applicable plan rather than Client per-page charge.
- Keep original uploads/directory browsing free; source attachments count only if rendered into chargeable output. Profile exports use consented published fields; supplied records are authorised existing sources, not government retrieval.
- Persist rate/page count/tax/amount/currency/version/hash; pending attempt shows status rather than starting another charge. Requote changed content; repeat retrieval uses original entitlement.
- Refund event updates original order/right according to approved rules; historical/paid commitments remain governed by the specified access policy.
- Build operational transaction detail/status/reconciliation controls now. Correct unknowns through authenticated provider query/evidence, never guessed success.

**Acceptance:** authentic sandbox plan activation/renewal and relevant export-right workflows pass with duplicate/late/pending/failure/refund tests; M2-03/M2-09 final checks are integrated. Full independent Client export catalogue/UI remains M3 work, explicitly tracked.

### M2-14 — Directory counterpart, timed booking and completion

**Owner:** backend/Lawyer UI with narrow Client counterpart. **Dependencies:** M2-05/13; approved booking policy. **Coverage:** TX-01, LW-06, required CL-02.

- Expose only approved active consented eligible Lawyer fields and available modes/fees; provide a real Client selection/slot/terms/checkout path sufficient for the Lawyer journey.
- Validate minimum notice/timezone/mode and atomically reserve available time for the configured checkout interval. Protect overlapping time ranges, not only identical slot IDs.
- Snapshot fee/tax/time/mode/cancellation/refund terms. Confirm only verified provider success plus valid unexpired available reservation; unpaid expiry releases capacity.
- Handle payment received after expiry or schedule invalidation as paid exception for reconciliation/refund; never reassign it to an unrelated slot automatically or sell a slot twice.
- Lawyer sees assigned confirmed details and permitted Client contact, can save manual venue/existing meeting link and later join eligible calls.
- Collect Lawyer and Client completion responses after the scheduled session. Matching completion is release eligibility; cancellation/no-show/disagreement/absent confirmation enters authorised review under approved deadlines/policy.
- Keep booking, provider payment, attendance/completion, call and refund/release state independent. Include issue-report/support route and original receipt/reference.

**Acceptance:** two competing Clients, timed expiry/late success, both participant responses, no-response/dispute and suspended Lawyer paid-booking exception paths are demonstrated with real counterpart UI and verified sandbox payment.

### M2-15 — Held allocation, fee, earnings, refunds and bank payouts

**Owner:** payment/backend lead with authorised Admin finance and Lawyer UI. **Dependencies:** M2-13/14, complete approved provider pathway/financial policy. **Coverage:** TX-03, SA-04, LW-06.

- Implement traceable financial ledger/postings and provider references; recommended balanced accounting records distinguish gross/platform fee/held/available/reserved/paid-out values without creating a client wallet.
- Provider retains funds under its approved hold/delayed-settlement arrangement. Release only on eligible completion or an authorised recorded resolution, net of approved fee/adjustments.
- Freeze release while disputed/refund-pending; authorised refund approval and actual provider success are separate. Refund original payment and track policy-supported amounts/fees; settled corrections require approved manual reconciliation.
- Implement provider-supported beneficiary onboarding, masked verified destination, ownership and eligible withdrawal requests.
- Reserve requested balance atomically. Confirmed payout settles reservation permanently; verified failure releases it. Timeout/unknown/conflicting status stays reserved/pending until provider resolution.
- Use durable outbound intents/idempotency and state queries; prevent duplicate release/refund/payout and overdraw under concurrent requests/retries/crashes.
- Expose restricted finance exceptions with original event/intents/reference/status/actor/reason/amount/time; accountant status alone cannot approve or withdraw.
- Keep live paid consultation checkout disabled without approved hold/release/payout support. Record milestone blockers or written sequencing changes; do not build an internal custody substitute.

**Acceptance:** supported sandbox complete collection→held→release→earnings→withdrawal→bank outcome plus refund/duplicate/failure/unknown/concurrent-withdrawal cases reconcile to provider evidence. Call duration/unilateral completion cannot unlock funds.

### M2-16 — Persistent private, support and firm-group chat

**Owner:** realtime/backend and web/native UI. **Dependencies:** M2-02–04/06/14; approved relationship/membership policy. **Coverage:** PL-06.

- Create conversations only for confirmed booking/explicit linked practice relationships, assigned support context or authorised internal firm groups.
- Firm administrators manage active eligible member groups, including authorised clerks/accountants within fixed role boundaries.
- Persist text with sender/server time/stable message ID; protect history/send/read/attachment access with current relationship/member/source-file permission.
- Share existing files or validated uploads without leaking private notes or bypassing paid PDF entitlement. Model any required explicit recipient grant deliberately; a message does not silently authorise unrelated records.
- Add unread/delivery/read indicators from actual acknowledgements, visible unsent/failure/retry states and duplicate-safe replay.
- Remove a member/assignment/share with effect on future retrieval/delivery and active socket rooms. History follows current authorisation/retention, not an implicit permanent copy grant.

**Acceptance:** persistent web/native messaging and permitted attachments survive reconnect without duplicates; removed members/support outsiders/other Clients cannot read or receive future protected content.

### M2-17 — Booking-authorised one-to-one audio/video

**Owner:** realtime/native/web with DevOps. **Dependencies:** M2-14/16; TLS/STUN/TURN and device access. **Coverage:** PL-06, LW-06.

- Authenticated eligible Client and assigned Lawyer join only their confirmed paid online booking; recheck approval/account/membership/booking eligibility on connect/reconnect.
- Secure signalling and authenticated limited-lifetime TURN access; caller-supplied room/booking IDs do not grant membership.
- Implement ringing/connecting/connected/reconnecting/ended/missed/failed states with accept/decline/end, mute and camera controls, participant identity and technical duration.
- Test denied camera/mic, no answer, unavailable user, background OS/browser limits, network switching and restrictive-network relay fallback.
- Persist technical status/timing only; no media recording or group calls. Call-ended events never directly authorise financial completion/release.
- Keep permitted manual external meeting links/venue arrangements as specified, without automated Meet/calendar integration.

**Acceptance:** Lawyer web/Android/iOS call evidence against real supported counterparts includes denied outsiders/reconnect/relay cases; background ringing and unsupported capability limitations are honestly labelled.

### M2-18 — Lawyer mobile scanner and GPS photo capture

**Owner:** native engineers plus file backend. **Dependencies:** M2-04, approved file/page/quality/retention limits. **Coverage:** PL-07.

- Scanner detects corners where possible and permits manual crop/rotate/retake/cancel, add/reorder/remove pages, PDF preview and private save/upload.
- GPS mode uses newly captured mobile camera image and current usable device-reported location. Burn latitude/longitude/date/IST time into pixels, preserve saved stamped version and record accuracy/source.
- Distinguish device capture time from server receipt; imported photos are ordinary uploads and cannot acquire a new-capture authenticity label.
- Denied/unavailable/stale location gives clear retry or ordinary scan/upload route without a GPS claim; explain manipulable device time/location and accuracy limits.
- Handle local pending capture/upload failures/restart/retry with ownership, sensitive-local-file protection and approved cleanup; do not describe these pending uploads as full file-library offline replication.
- No OCR, government verification, fraud alerts, guaranteed physical presence or spoof-detection service.

**Acceptance:** physical Android/iOS multipage PDF and stamped-photo output, denied permissions, bad location, upload failure and retry preserve the intended reviewed asset and privacy scope.

### M2-19 — Bounded encrypted offline Lawyer drafts

**Owner:** native/offline backend engineers. **Dependencies:** M2-02/03/09/11 and approved cache/session/retention/conflict policy. **Coverage:** PL-08.

- Make an authorised saved active draft available offline with needed text/form values only; no unrelated cases/full libraries or Client/web offline capability.
- Store encrypted SQLite data with keys in the OS secure store, explicit cache limits/expiry and separate local-copy removal versus server deletion.
- Persist local edits and stable operation IDs/base server revision through interruption/restart; show saved locally/pending/synced/failed and last successful sync.
- Recheck account/credential/membership/assignment/plan before online read or accepting sync. Revoked/expired access blocks upload; purge local data on logout/removal/next applicable revocation check and enforce offline expiry.
- Compare base/current revision atomically. On conflict keep both and offer authorised server version or local-as-new-draft choice; never silently replace someone else's revision.
- Duplicate-safe retries return existing accepted revision for the same change ID; background sync is best effort under OS constraints, not guaranteed while closed.
- Changed draft must get online canonical preview/entitlement and fresh signature confirmation. Never queue/replay bank operations, final exports or previously confirmed signatures.
- Native speech may work offline only if actually supported. Disconnected remote revocation cannot be immediate; disclose and test the boundary.

**Acceptance:** both native platforms pass restart/retry/concurrent web-mobile conflict/expired access/logout/reconnect denial/local removal scenarios with no data overwrite, duplicate version or unauthorised final output.

### M2-20 — Notifications, support, account lifecycle and operating controls

**Owner:** backend/native/web with authorised support staff. **Dependencies:** implemented business events plus approved channels/policies. **Coverage:** PL-01/05, SA-05 and Lawyer lifecycle.

- Complete in-app notices and FCM/APNs delivery for approved account/review/booking/reminder/financial/support events; email activation/recovery and verified-email changes.
- Deduplicate queued events, cap retries and cancel superseded reminders; provider delivery failures cannot alter booking/payment/document state.
- Keep push/default external-share text free of private case/payment details. WhatsApp is user-reviewed external app/browser handoff only with permitted file/link entitlement and fallback; no delivery/read guarantees/API/SMS.
- Provide Lawyer-owned support ticket submission/history, restricted assigned staff reply/resolve and needed support chat/status access. No unrestricted support document access.
- Complete mobile deletion initiation and verified web request route with expected timing/approved exceptions; revoke sessions, eligible data, shares/socket access and applicable local caches under approved retention.
- Preserve required financial/audit/provider references and other parties' rights under the retention policy; do not cascade-delete live ledgers or shared practice history blindly.
- Implement document/action audit inspection and integration/backup failure visibility needed for this milestone, with privacy-safe retention and restricted roles.

**Acceptance:** actual configured notices plus fallback/failure, safe external share/cancel, support isolation, changed-email verification, deletion identity check/retention/revocation and cache cleanup are demonstrated.

### M2-21 — Close Lawyer web/Android/iOS parity and integrated dependencies

**Owner:** lead with every surface owner/QA. **Dependencies:** M2-01–M2-20 integrated as applicable. **Coverage:** complete milestone.

- Maintain story × Lawyer web × Android × iOS × Admin/Client dependency matrix. Mark unavailable capabilities with tested fallback and PRD basis, not arbitrary omission.
- Verify all six Lawyer modules and shared screens, navigation, validation/status/retry/permission feedback, responsive layouts, Hindi/Latin text and permitted print/export handling.
- Review role-specific experiences for owner/senior/junior/clerk/accountant and suspension/expired-plan paths on applicable products.
- Replace all production-path mock responses, hidden hard-coded user IDs, direct database demo shortcuts and unconfigured positive eligibility assumptions.
- Re-run integrated paid-plan/export, real counterpart share/confirmation, booking/call/completion/settlement and offline workflows after merges.
- Record build/API/schema versions and compatible update/reconnect behaviour; mobile releases may coexist with a newer backend during later milestones.

**Acceptance:** complete reproducible Lawyer journeys work across recorded supported surfaces and dependencies, with no unexplained blank/mock/broken route or hidden missing platform.

### M2-22 — Security, concurrency, resilience and operational verification

**Owner:** QA/security-minded lead/DevOps with feature owners. **Dependencies:** continuous from initial packages; final regression after M2-21.

- Exercise cross-tenant/Client direct IDs/search/report/export/file/socket paths, unapproved role escalation, revoked memberships/shares and sensitive credential/signature access.
- Run MySQL concurrency tests for identities, seat transitions, overlapping reservation/expiry callbacks, final revision locking and withdrawal reservations.
- Test worker crash/retry/duplicate/out-of-order/timeout behaviour for notifications, rendering and provider intents; reconcile uncertain financial states without releasing reservations by guess.
- Validate malicious/unsupported uploads, unsafe markup/image processing, privacy-safe errors/logs, session protections and protected credentials/storage/cache keys.
- Test approved load/file/page limits and representative query/render/TURN capacity, with measured results rather than an invented SLA.
- Rehearse backups/restoration and versioned staging deployment; verify no secret/test data leakage. Restore must not replay financial events blindly or replace current provider truth with an old local snapshot.
- Retest affected regression after fixes and record each result/defect/severity/retest evidence. Required feature failures and external blockers remain visible.

**Acceptance:** Section 11 scenarios and agreed matrix pass; no open isolation/data-loss/financial-integrity/release-blocking defect; operational evidence and accepted non-blocking issues are recorded.

### M2-23 — Client demonstration, milestone verification and handoff

**Owner:** delivery lead/QA with client representative. **Dependencies:** required package/gate completion and Section 12 checklist.

- Prepare staging Lawyer web and installable Lawyer Android/iOS builds plus real scoped Admin/Client counterparts, approved sample data and scenario instructions.
- Run Section 13 demonstrations across all required Lawyer surfaces; keep environment/device/build/provider limitations explicit.
- Collect client verification findings; correct and retest defects against approved scope. Track new features through change control.
- Produce milestone evidence/verification record, scope traceability, artifact/build IDs, compatibility/provider test results, unresolved external dependencies and written sequencing decisions if any.
- Document shared API/schema/permissions, template review evidence, financial/reconciliation procedures, offline/cache rules and operational setup needed by M3/M4.
- Record completion/payment status only from authorised business evidence; payment is due under the PRD's completed-and-client-verified condition, not merely from publishing this plan.
- Hand over remaining independent Client work to M3 and remaining Admin/deployment to M4; final 14-calendar-day whole-project UAT remains M5 process.

**Acceptance:** client verification is accurately evidenced for the complete required module on web/Android/iOS, or milestone remains explicitly incomplete/subject to an authorised written resolution. No silent unilateral scope reduction.

## 7. API, realtime and native contracts

### 7.1 API contract inventory

Publish the implemented contract as OpenAPI plus native/realtime notes. Use a versioned boundary such as `/api/v1`; final route spelling follows the codebase convention. The following operations and checks are required, not permission to expose every field of a database model.

| Contract group | Operations | Authority checks and important response data |
| --- | --- | --- |
| Authentication | Register/verify/resend/login/logout/recovery/current account, changed email, MFA where enabled | Account/verification/session, safe role/review/membership/plan summary; no tokens in logs |
| Lawyer review | Own submit/resubmit/status; Admin list/details/decision/suspend/reactivate | Applicant versus reviewer, valid transition/reason, unchanged identity and credential-access audit |
| Practice/team | Context/members/invites/cancel/deactivate/reactivate/assign roles | Current practice admin capability, approval and atomic seat capacity; used/reserved/available |
| Plans | List applicable approved terms/order/renew/status/history | Access, verified provider outcome, term/price snapshot and capacity compatibility |
| Profile/availability | Read/edit/preview/consent/visibility, slots create/update/list | Editable versus reviewed public fields, conflicts/booking obligations, timezone/mode/fee |
| Cases/clients | Create/update/filter/close, internal clients, confirmed portal link, assignment/history | Tenant + action + case assignment + recipient confirmation; private fields excluded by serializer |
| Calendar/tasks | Hearings/meetings/tasks create/update/status/reminders | Case/member permission, valid assignee, revision/superseded reminder controls |
| Manual fees | Record/update through approved corrections, invoices/receipts | Explicit financial-record scope, source/manual label, no gateway-verification spoof |
| Files/shares | Upload/validate/status/preview/download/delete, selected grant/revoke | Owner/tenant/record grant, validation, entitlement where relevant, controlled access/audit |
| Templates | Published catalogue/schema; authorised draft/map/review/publish/retire | Audience/jurisdiction/current review, immutable revision, no hidden unrestricted builder |
| Drafts | Create/get/revise/list versions/review/duplicate/render/preview/finalise | Current assignment/ownership/plan, base revision, canonical artifact/ref/status |
| Signatures | Own upload/capture cleanup/preview/confirm placements | Own session/image, explicit consent and content revision/page geometry |
| Deeds | Structured inputs/validation, lawyer review/Client confirmation | Permitted lawyer audience, exact reviewed version and actual confirmation evidence |
| Quote/export | Quote/order/status/receipt/download/print/share | Locked output category/version/pages/rate/tax/currency and valid access/right |
| Booking | Eligible counterpart selection, reserve/checkout/status/details/change/outcome/issues | Slot overlap/expiry/payment verification, original terms, permitted participants/policy |
| Finance | Earnings/beneficiary/withdraw/status; Admin refund/release/reconciliation | Beneficiary ownership, available reservation, authorised finance actor, provider refs/state |
| Conversations | Eligible create/list/history/send/attachments/members/read ack | Current relationship/tenant/group membership and source-file/share entitlement |
| Calls | Eligible join/token/signalling/status/end | Exact booking/participants, current authorisation, technical-only metadata |
| Capture/sync | Capture upload metadata; authorised cache download/change submit/conflict resolution | Valid owner/source, device/server time distinction, base revision/change ID and eligibility |
| Support/notice/lifecycle | Own tickets/replies/notifications/device tokens/delete request/status | Requester/assigned staff, safe contents, verified deletion/retention/revocation |

Cross-cutting contract rules:

- Paginate authorised data after correct query scoping; filter/sort parameters cannot escape tenant policies.
- Treat IDs as references, not secrets or access grants. Never rely on obscure UUIDs to provide isolation.
- Return consistent validation/unauthenticated/forbidden/conflict/expired/rate-limited outcomes with safe user messages and traceable request IDs.
- Current capability flags help UI presentation only; every write/read/download/socket action still checks server authority.
- Revision-dependent edits include a base revision; return an explicit conflict rather than accepting last-write-wins silently.
- Retryable commands use operation ID/idempotency key bound to actor/action and canonical request digest; reusing a key with different intent is rejected, not applied as an unrelated action.
- Callback ingestion authenticates the provider and maps original order/amount/currency/product; browser success is not a callback.
- Long jobs return a status reference; job completion cannot manufacture entitlement or bypass a newly revoked permission.

### 7.2 Realtime contract

Document message, membership, acknowledgement and call-signalling event schemas. Authenticate the connection, authorise each sensitive event, scope rooms to the permitted conversation/booking and handle session/membership changes on active connections. Stable message IDs provide safe acknowledgement/retry; server timestamps are authoritative for persisted messages. Push receipts and WebSocket delivery/read acknowledgements are different evidence.

On logout/suspension/removal, stop future authorised events and evict invalid subscriptions where connected. Reconnect must reauthenticate/recheck eligibility. A disconnected app follows expiry/reconnect rules; no instantaneous remote cleanup claim.

### 7.3 Native contract

Document bridge permissions/lifecycle and supported outputs for speech, camera/scanner, GPS stamping, secure key storage, encrypted SQLite and push. Test foreground/background transitions, cancelled permission prompts, OS process death, revoked permission and unsupported capability. Native output still passes API file/access/version validation. Native speech capability does not imply supported offline dictation on every language/device.

## 8. State machines and critical correctness algorithms

Concrete labels may differ, but independent states and transitions must remain distinguishable in code, UI and audit.

### 8.1 Separate state machines

| Area | States/decisions to represent | Forbidden shortcut |
| --- | --- | --- |
| Basic account | Unverified, active, suspended, deletion requested/closed per policy | Email verification grants all professional permissions |
| Professional review | Draft/submitted, pending, more information, approved, rejected | Invitation/plan purchase approves credentials |
| Membership | Invited/reserved, pending approval, active, deactivated/cancelled | A role label alone grants firm membership |
| Subscription | Unconfigured/pending payment, active, expired; renewal/downgrade under approved terms | A local UI payment-success flag activates a term |
| Draft/output | Editable revision, render pending/failed/previewed, reviewed, signature confirmed where used, final artifact | Signed/paid content overwritten in place |
| Export right | None, order pending, granted via verified payment or applicable plan/share right, refunded/restricted under policy | Preview URL doubles as unlocked final export |
| Reservation/booking | Available, reserved with expiry, confirmed, completed/cancelled/under review | Late paid event silently steals a newly sold time |
| Provider payment | Created/pending, verified succeeded/failed, unresolved/reconciled | Browser redirect establishes success |
| Completion | Lawyer response, Client response, matching eligible or exception/resolution | Call connected/ended proves service completion |
| Allocation/refund/release | Provider-held, disputed/frozen, release pending/confirmed, refund approved/pending/confirmed or unresolved | Admin approval is shown as completed provider refund |
| Withdrawal | Requested/reserved, provider pending, succeeded, verified failed, unknown/reconciling | Timeout frees money for a second withdrawal |
| Call | Ringing/connecting/connected/reconnecting/ended/missed/failed | Technical duration triggers payout |
| Offline | Cached/local edit/pending sync/synced/conflict/rejected/purged | Saving locally is shown as synced or finalised |

### 8.2 Seat transitions

1. Lock the authoritative practice/seat-capacity record in a transaction; read effective approved plan and occupied/reserved memberships.
2. Validate actor/role/invitation state and count the lawyer owner, seniors and juniors. Non-lawyer staff do not count and cannot inherit lawyer privileges.
3. Reserve capacity and create invitation atomically. Resends do not reserve another seat.
4. Acceptance/approval/activation converts the same reservation into occupied capacity without counting twice; every entry path rechecks eligibility/capacity.
5. Cancellation/deactivation/rejection handling follows the approved reservation policy and releases once where applicable, preserving history. Concurrent cancellation and activation cannot both win inconsistently.
6. Downgrade/reactivation checks the same locked state. Tests use competing MySQL transactions, not only sequential browser clicks.

### 8.3 Booking and overlapping time

1. Validate eligible Client/Lawyer/profile/plan/mode/time under current rules and snapshot the quote/terms.
2. Serialise availability/reservation changes for the relevant Lawyer time range using a reviewed transaction/locking strategy; different slot IDs with overlapping intervals must still conflict.
3. Recheck active bookings/unexpired reservations and insert one timed reservation atomically. Use server time and approved timezone/calendar handling.
4. Checkout attempt references that reservation and immutable order. Release unpaid expiry safely against a competing callback.
5. On authenticated verified success, lock related reservation/order/booking and apply exactly one allowed transition. Validate original amount/currency and actual reservation state.
6. If reservation is no longer valid/available, record a paid exception; do not fabricate confirmation, rebook without consent or overwrite another booking.
7. Provider-status reconciliation handles delayed/reordered events. Do not regress a verified terminal event merely because an older callback arrives later.

### 8.4 Document version, signature and output

1. Authorise selected template/workspace/case and save an immutable content revision with validated editor/structured input and render profile.
2. Render canonical pages; persist page dimensions/count and a stable content/render digest. Preview points to that precise revision.
3. Signature consent references the content revision/digest, own image and canonical page placements. Background cleanup failure requires correction/cancel, not an invisible bad signature.
4. Prepare the reviewed output artifact, signature state and page count before finalising its quote/entitlement. Keep content digest, signature consent reference and final artifact hash distinct to avoid a circular hash definition.
5. Atomically confirm version/right and final artifact. If anything affecting the reviewed output changes during checkout/rendering, preserve original order/artifact and create the required new revision/decision; never silently substitute files.
6. Serve repeat retrieval of the identical entitled artifact after access checks. A permitted share can carry a valid source output right under approved rules; do not invent a new per-page charge for a Client merely receiving an authorised Lawyer share.
7. Any changed signed content becomes unsigned and requires fresh confirmation as applicable. A renderer upgrade cannot mutate historical paid output.

### 8.5 Provider events, ledger and withdrawals

1. Persist authenticated event/reference and duplicate key before coordinated financial effects; validate original order/product/amount/currency.
2. Use transaction-protected state/ledger postings with unique business operation references. Store calculation/fee/tax snapshots and reconcile amounts exactly.
3. Commit critical outbound intent durably; a worker performs the provider request with supported idempotency/reference. A crash after provider success is resolved through the same reference/status query, not a blind new payout.
4. Release needs eligible completion or authorised resolution and no dispute/refund freeze. Refund eligibility/approval/provider outcome remain separate.
5. Lock available balance and create withdrawal reservation atomically; concurrent accepted requests cannot exceed eligible funds.
6. Success settles reservation once, verified failure releases once, and unknown/conflicting outcome stays reserved for reconciliation. Provider balances/references and local ledger are compared before resolution.
7. Corrections append linked accounting adjustments/reconciliation evidence rather than editing old confirmed history. Retention/deletion cannot erase the link needed to reconcile provider actions.

### 8.6 Offline revision reconciliation

1. Cache only an authorised active draft with base server revision, secure session/cache expiry, supported text/form data and stable device/draft identity.
2. Save local edits transactionally and keep one stable change ID for retry of the same operation. Restart must recover pending changes without claiming they were uploaded.
3. Reconnect authenticates and rechecks account/approval/membership/assignment/plan. Expired/revoked users cannot upload local work through a bypass endpoint; apply approved local purge rules.
4. Submit base revision and change ID. In a server transaction, a previously accepted identical operation returns its existing result. Different payload under reused ID is rejected.
5. If base matches current, create the new draft revision once. Otherwise return conflict metadata without replacing either version.
6. User may keep server or, while eligible, save local content as a new draft through an explicit authorised operation. That resulting draft must repeat online preview/entitlement/signature checks.
7. Local-copy removal and logout cleanup do not delete server records. No payment, final PDF, signature confirmation or bank request enters the offline queue.

### 8.7 Access revocation and derived references

Revoke current API/query/share access, relevant active socket rooms and any controlled download token/session authority. Review indirect references in chat attachments, rendered exports, notification links and search results so another route cannot revive a revoked grant. A protected object ID or old message is not a permanent access token.

Private S3 assets must not remain publicly accessible or have long-lived unrevocable URLs presented as immediate revocation. Define the controlled access/token lifetime strategy and its observed-download audit semantics. Already downloaded external copies and disconnected device caches have the PRD's explicit limits; do not claim impossible recall or real-time monitoring.

## 9. Delivery sequence, ownership and schedule control

### 9.1 Internal delivery batches

These are engineering checkpoints, not new payment milestones. A batch cannot hide a required forward dependency.

| Batch | Work packages | Demonstration/exit |
| --- | --- | --- |
| A — Prove the foundation | M2-01–03 plus early provider/PDF/native/realtime/offline proofs | Auth/approval/tenant/seat checks and first native builds, with external blockers identified |
| B — Run a practice | M2-04–07, notice foundations | Case/client/link/share/manual fee/hearing/task/role journey across working Lawyer surfaces |
| C — Produce reviewed documents | M2-08–12 with M2-13 entitlement integration | Reviewed Hindi/English lawsuit/deed/signature/immutable export and repeat retrieval |
| D — Conduct and settle consultations | M2-13–17, Client/Admin counterpart integration | Real timed booking, verified sandbox payment, calls/chat, completion/refund/release/payout evidence |
| E — Complete native/lifecycle work | M2-18–20; editor/cache integration starts earlier | Scanner/GPS and restart/conflict/offline expiry/deletion/notifications on physical Android/iOS |
| F — Verify the full milestone | M2-21–23 | Complete surface coverage, regression/security/recovery evidence and client verification |

Start M2-13/provider work and M2-18/19 native proofs in Batch A; batches describe integration completion, not a reason to postpone risk discovery. Web/mobile work follows stable API contracts concurrently where actual staffing permits.

### 9.2 Resource-loaded planning

For every package record named owner, backend/web/native/realtime/QA effort, dependencies, external lead time, review/retest effort and evidence target. Estimate from actual staffing and inventory; do not assign the full-project 58 working days exclusively to Milestone 2 or invent a fixed number of M2 days without that estimate.

The PRD's 58 working days includes all development/internal tests/module demos/deployment preparation; 14 consecutive calendar days UAT is additional. Publication/provider dates remain external. Milestone 2 contains much shared foundation work and must leave an explicitly estimated path to M3/M4. If that exceeds capacity, record and agree the revised sequencing/resources rather than compressing required QA to zero.

Required capability coverage: technical/backend lead, web delivery, React Native/native build access, realtime/DevOps, QA and timely product/legal/provider decisions. Roles may be shared but their hours cannot be counted twice. This plan neither hires staff nor assumes a particular team is already available.

### 9.3 Gate checks

| Gate | Must be true before proceeding through acceptance |
| --- | --- |
| G1 foundation | Auth/approval/tenant/role/seat policies and native setup proven |
| G2 practice | Assigned records/files/shares/manual fees/calendar work with restricted Client visibility |
| G3 documents | Reviewed formats, canonical page/version/signature relationship and actual export entitlement verified |
| G4 financial | Approved policy plus supported provider sandbox pathway, safe state transitions, concurrency and reconciliation evidence |
| G5 communication/native | Membership-restricted chat/calls/TURN, scanner/GPS/offline lifecycle verified on required devices |
| G6 integrated candidate | Complete Lawyer web/Android/iOS and required Admin/Client counterparts, no unacknowledged mocks/gaps |
| G7 milestone verification | Required tests/demos pass, blockers resolved or explicitly handled by authorised written change, client verification recorded |

Independent work may continue around a blocked gate. A required feature does not become accepted merely because its live switch is correctly disabled. Business authority decides any written scope/sequence change.

## 10. Verification strategy and evidence format

Test throughout implementation, then run the integrated candidate once dependencies converge. Use tests that establish business behaviour and failure invariants rather than duplicating implementation line by line.

| Layer | Required verification |
| --- | --- |
| Focused unit tests | Approved fee/tax rounding, entitlement decisions, state transitions, revision/placement computations |
| Laravel/MySQL integration | Policies, scoped queries, validation, seat/reservation/withdrawal concurrency, provider-event idempotency and transactions |
| Provider sandbox/contract | Actual webhook/status verification, full supported hold/release/refund/payout outcomes and reference reconciliation |
| Browser journeys | Lawyer/Admin/Client counterpart workflows, direct routes, responsive design and tested speech fallback |
| Native journeys | Lawyer Android/iOS physical-device speech/camera/GPS/cache/call/push/lifecycle; counterpart native path where required |
| Document fixtures/legal review | Hindi/Latin long text, approved formats, exact pagination/signature geometry; legal acceptance separate from image comparison |
| Security/recovery | Cross-tenant/Client/socket/file leakage, unsafe uploads, logs/secrets, interrupted jobs, app restart and backup restoration |
| Capacity | Agreed workload/page/file/concurrency/TURN targets with measured results, no invented guarantee |

For each scenario record:

```text
Scenario ID and PRD IDs
Build/commit + API/schema/artifact versions
Environment + browser/OS/device + participant surfaces
Approved/synthetic sample data classification
Steps, expected result and actual result
Automated result and/or controlled screenshots/log references
Provider sandbox/live/mock classification and references where relevant
Defect severity, owner, fix/retest result and reviewer
```

Use safe references rather than real private legal documents or secrets in test reports. Default data: two isolated practices; approved/pending/rejected/suspended lawyers; owner/senior/junior/clerk/accountant; linked and unrelated Clients; approved template versions; synthetic bank/provider data. Build these as reproducible test fixtures.

## 11. Milestone 2 acceptance scenarios

Run shared workflows on Lawyer web/Android/iOS wherever available; run native-only scenarios on both physical native platforms. Record supported browser/device and counterpart combinations, including capability-denied fallback results. The matrix below is the minimum detailed baseline, supplemented by approved format/device inventory and exact business policies.

| ID | Scenario | Expected acceptance result |
| --- | --- | --- |
| M2-AC-01 | Lawyer and Client registration/verification | Stable applicable identity once; Client has no manual approval queue; Lawyer professional state remains separate |
| M2-AC-02 | Expired/used/tampered/resend link and concurrent activation | No duplicate identity/activation; safe feedback, limits and recovery |
| M2-AC-03 | Credential submit/correction/rejection/later approval | Same identity/reference with review evidence and permitted transitions |
| M2-AC-04 | Unauthorised credential reviewer/download | Denied; permitted review view is controlled/audited |
| M2-AC-05 | Account suspension/reactivation | Protected professional access/publication stopped; identity/history retained and affected bookings reviewed |
| M2-AC-06 | Invite junior before approval or exceed seat capacity | Capacity reserved safely; no premature professional access or oversubscription |
| M2-AC-07 | Concurrent invite/accept/cancel/approve/reactivate | Capacity and membership state remain consistent under real competing transactions |
| M2-AC-08 | Paid plan activation/renewal/expiry/downgrade | Verified terms and seats; historical/paid commitments preserved; excess-capacity downgrade blocked |
| M2-AC-09 | Clerk/accountant/ordinary support privilege attempts | Unrelated lawyer/ledger/refund/payout/case access denied according to fixed role boundaries |
| M2-AC-10 | Practice A requests B data via UI/API/search/report/export/file/socket | No cross-tenant disclosure, counts or protected record mutation |
| M2-AC-11 | One Client requests another Client's private/shared history | Denied regardless of guessed IDs or linking |
| M2-AC-12 | Profile consent/publish/material credential change | Only eligible approved public fields; reviewed changes cannot bypass approval |
| M2-AC-13 | Profile visibility/suspension with existing paid bookings | New eligibility changes correctly while commitments/exceptions remain controlled |
| M2-AC-14 | Fee/time/mode availability edits after booking | New bookings use new approved inputs; original booking retains recorded snapshot |
| M2-AC-15 | Dashboard totals under owner/junior/clerk scopes | Correct authorised counts and no unrelated financial/private data |
| M2-AC-16 | Create/edit/filter/close case and reopen history | Required fields/filtering work; closed/inactive record/history preserved |
| M2-AC-17 | Internal client before portal linking | Internal record works without creating portal privileges |
| M2-AC-18 | Link correct/incorrect/unverified Client ID | Recipient confirmation and eligible verified ID required; no automatic full-case grant |
| M2-AC-19 | Share one update/file and revoke it | Only selected material visible; future portal retrieval stops on revocation |
| M2-AC-20 | Private notes and preparation text through output/search/chat | Remain excluded unless expressly permitted; no accidental printable/share leakage |
| M2-AC-21 | Allowed/unsupported/malicious uploads and processing failure | Only validated accepted files readable; clear rejection/retry, no unsafe bypass |
| M2-AC-22 | Private direct URL, expired access and already-downloaded copy | Portal access enforced; external-copy revocation limits accurately explained |
| M2-AC-23 | Manual fee/invoice/receipt versus provider transaction | Source labelled and accounting streams separated; correct permissions/history |
| M2-AC-24 | Hearing/meeting/task creation with official link | Valid scoped data and practice-entered date source; no government retrieval claim |
| M2-AC-25 | Assignment removal/deactivation/invalid assignee | Associated future access blocked and invalid assignments rejected |
| M2-AC-26 | Reminder create/reschedule/cancel/retry | One configured notice per applicable event/channel; no superseded reminder |
| M2-AC-27 | Publish template with missing review/field/placeholder | Rejected until review/schema valid; approved versions immutable |
| M2-AC-28 | Retire/update template with existing draft/final artifact | Old controlled records remain usable; new eligible copy/migration is explicit |
| M2-AC-29 | Editor save/reopen and conflicting web/native changes | Supported content retained with visible conflict; no silent overwrite |
| M2-AC-30 | Hindi/English/long fields/page breaks/canonical preview | Approved sample renders correctly and final page count/output match preview version |
| M2-AC-31 | English/Hindi/Hinglish dictation samples by supported engine | Actual capability/quality recorded; editable transcript can be corrected and saved |
| M2-AC-32 | Speech permission/network/engine/language failure | Typed content preserved and manual fallback works without paid service substitution |
| M2-AC-33 | Signature capture/upload/background cleanup failure | Own-image handling/transparent preview/crop/retake/cancel are usable and private |
| M2-AC-34 | Selected/all-page signature positions | Confirmed canonical positions match exported pages with bounds/overlap feedback |
| M2-AC-35 | Edit signed content or reuse image in another draft | New unsigned version and fresh explicit consent; old artifact retained |
| M2-AC-36 | Lawsuit draft/case-data reuse/private preparation notes | Editable full draft with correct approved sections; notes outside final print |
| M2-AC-37 | Deed repeated parties/property/boundaries/witness/unit rules | Approved format values populate consistently; missing/invalid required values blocked |
| M2-AC-38 | Lawyer review/Client confirmation then deed edit | Evidence binds exact version; altered details cannot inherit unrelated confirmation |
| M2-AC-39 | Included Lawyer export with active/expired/unapproved access | Correct plan/approval/action right enforced on finalise/download/print/direct links |
| M2-AC-40 | Locked page quote, changed version and repeat retrieval | Original artifact/order immutable; new version repriced as applicable; same entitled file repeatable |
| M2-AC-41 | Shared paid/included output and chargeable attachment source | Original valid right and explicit share respected; no entitlement bypass or invented double charge |
| M2-AC-42 | Forged redirect, wrong amount/currency/order, duplicate callback | No false payment/plan/export grant or duplicate ledger effect |
| M2-AC-43 | Pending/failed/expired/retried checkout and confirmed refund | Status visible; safe retry only after prior status handling; rights reflect approved refund policy |
| M2-AC-44 | Two Clients reserve same/overlapping Lawyer times | At most one eligible reservation/booking; no different-ID overlap bypass |
| M2-AC-45 | Expiry racing payment callback and late verified success | No double booking; late/invalid reservation payment goes to reconciliation/refund exception |
| M2-AC-46 | Eligible confirmed booking details/call/manual venue | Only assigned participants see sensitive details and eligible join action |
| M2-AC-47 | Matching completion versus absent/disputed/no-show outcome | Matching response eligible; exceptions reviewed; no unilateral automatic release |
| M2-AC-48 | Call connects/ends without completion agreement | Technical state retained, no automatic financial release |
| M2-AC-49 | Held funds, approved fee and eligible release | Actual supported provider path and local ledger reconcile; gross/held/available distinguished |
| M2-AC-50 | Dispute/refund pending, refund approval/provider failure | Release frozen; approval distinct from actual outcome; original payment referenced |
| M2-AC-51 | Beneficiary incomplete/wrong owner/unverified destination | Withdrawal blocked; masked verified destination and onboarding status shown |
| M2-AC-52 | Concurrent/duplicate withdrawals above available balance | Reservation atomic; no overdraw/duplicate accepted bank effect |
| M2-AC-53 | Payout success/verified failure/unknown/timeout/crash | Settle once, release only verified failure, unknown remains reserved/reconciled |
| M2-AC-54 | Provider event duplication/reordering/retry and settled correction | Original refs/idempotency preserved; no backwards state or edited financial history |
| M2-AC-55 | Private/firm/support chat creation and persistence | Relationship/tenant/staff scope enforced with correct sender/server time |
| M2-AC-56 | Failed send/reconnect/duplicate message/acknowledgement | Visible unsent/retry and one persisted message; read indicators reflect actual acknowledgement |
| M2-AC-57 | Removed group member/revoked file/support outsider | Future history/delivery/attachment access denied on active and reconnected paths |
| M2-AC-58 | Web/Android/iOS eligible call with real counterpart | Join/accept/decline/end/mute/camera/identity/status work on recorded matrix |
| M2-AC-59 | Wrong booking, revoked user, denied mic/camera, no answer | Unauthorised join denied; controlled failure/fallback, no media retention |
| M2-AC-60 | Network switch/reconnect/restrictive TURN relay/background limit | Supported reconnect/relay demonstrated; ringing limitations accurately reported |
| M2-AC-61 | Scanner crop/rotate/reorder/add/remove/preview/save | Reviewed multipage PDF preserved privately on both native platforms; no OCR claim |
| M2-AC-62 | Fresh GPS photo versus imported image | New capture stamps device coords/date/IST and accuracy; imports not relabelled as evidence |
| M2-AC-63 | Denied/stale/unavailable location and pending upload retry | Clear retry/ordinary route, no false location claim, asset retained safely per policy |
| M2-AC-64 | Cached draft edit offline/app restart/retry | Encrypted supported text/form values retained with honest local/sync states |
| M2-AC-65 | Concurrent server/native revision and duplicated sync | Both versions preserved, visible permitted choice, one accepted revision per change ID |
| M2-AC-66 | Offline expiry/logout/removal/revocation/reconnect | Applicable local cleanup and online rejection; server draft not accidentally deleted |
| M2-AC-67 | Attempt offline payment/final export/signature replay | Blocked; changed content needs online preview/right/fresh signature confirmation |
| M2-AC-68 | Push/in-app/email/WhatsApp cancellation/failure/retry | Safe text, deduplicated applicable notices, no false delivery or underlying state mutation |
| M2-AC-69 | Support ticket/reply/status and account/email/deletion request | Requester/staff isolation, verified lifecycle/retention and applicable session/cache cleanup |
| M2-AC-70 | Upload/download/export/delete and sensitive action audit | Actor/record/server time/IP as applicable, reported device time distinguished, no private contents/secrets |
| M2-AC-71 | Worker interruption/renderer outage/restore/compatible redeploy | Safe recovery/retry, retained original artifacts, no duplicated finance or lost confirmed data |
| M2-AC-72 | Full Lawyer surface/role matrix plus capacity/config review | Required web/Android/iOS evidence, no hidden mock/unsupported live activation, agreed limits measured |

Additional format/device cases extend these scenarios, not replace them. Requirements omitted from an early slice remain tracked until their full milestone criteria pass.

## 12. Milestone completion and acceptance gates

### 12.1 Feature completion

- [ ] LW-01 dashboard/profile/consent/availability complete on Lawyer web, Android and iOS.
- [ ] LW-02 cases/clients/linking/sharing/manual fees complete on all three.
- [ ] LW-03 calendar/hearings/meetings/team/roles/tasks complete on all three.
- [ ] LW-04 editable lawsuit/case draft/version/review/PDF workflow complete on all three.
- [ ] LW-05 all included Lawyer deed formats and exact-version review/Client confirmation complete on all three.
- [ ] LW-06 consultation desk, completion/exception, earnings and supported withdrawals complete on all three.
- [ ] PL-01–PL-08 Lawyer scope, including speech fallback, signatures, notices, chat/calls, native capture and offline drafts, verified on applicable surfaces.
- [ ] Essential Admin approval/template/plan/finance/support/audit tools and real Client counterpart paths operate without direct database demo shortcuts.
- [ ] Shared TX rules required by Lawyer workflows use verified provider-supported semantics and actual test evidence.

### 12.2 Quality and evidence

- [ ] Required M2-AC scenarios and approved device/browser/format matrix have results and retests.
- [ ] No open release-blocking isolation, privilege, data-loss, document-integrity or financial-integrity issue.
- [ ] Failed required functionality remains a defect/blocker; scope changes use written agreement.
- [ ] Verified sandbox, mock, unavailable provider and approved live activation states are not conflated.
- [ ] External dependencies and their impact on required acceptance are resolved or explicitly handled through authorised written change; safe disabling alone is not blanket milestone acceptance.
- [ ] Staging web URL, installable Android/iOS artifacts, build/API/schema versions and review credentials are available through appropriate secure channels.
- [ ] Setup/API/permission/template/provider/offline/audit/restore documentation and evidence are accessible to the next developer.
- [ ] Client verification of complete required scope is recorded accurately; non-blocking known issues have owners and agreed treatment.

### 12.3 Contractual separation

- Milestone 2 payment is ₹52,500 under the PRD's development-and-client-verification condition; this document does not certify that condition has been met.
- App-store publication/deployment completion remains M4 deliverables. Internal native builds are still required to verify M2, subject to the agreed test/distribution route.
- The final additional 14-calendar-day whole-project UAT and written acceptance remain the later UAT process. Do not begin or consume that period merely by demonstrating M2.
- Backend, approval, Client counterpart and Admin dependencies developed now are part of integrated delivery; later milestones do not permit deferral of a dependency needed to make LW-01–LW-06 operational.

## 13. Client demonstration script

Prepare synthetic representative data for Practice A/B, independent Lawyer, owner/senior/junior/clerk/accountant, linked/unrelated Clients, reviewed formats and supported provider sandbox. Identify devices/builds before starting.

1. **Access and practice:** register/verify Lawyer and Client, demonstrate credential correction/approval, show unchanged ID; invite junior with seat reservation and deny pending professional access. Show clerk/accountant restrictions and one cross-tenant denial.
2. **Profile:** update consented profile and availability/fee, preview eligible public fields; show a material credential change requiring review and an existing booking snapshot remaining unchanged.
3. **Matter:** create case/internal Client, assign team/task/hearing, link verified Client and share one selected item. Open Client counterpart to prove private notes and unshared records remain hidden; revoke the grant.
4. **Fees/calendar:** enter manual fee/receipt, produce relevant output with manual label, change a deadline and show corrected reminder state and approved external court link.
5. **Lawsuit:** use reviewed format/case values, type/dictate/correct, save/reopen on another Lawyer surface, keep preparation notes private and preview canonical Hindi/English pages.
6. **Signature/deed:** capture/select own image, clean background and confirm selected/all-page placement. Produce reviewed deed with repeated fields/boundaries/witness validation and version-specific Client confirmation. Edit to show unsigned/new-review behaviour.
7. **Exports:** verify included active-plan output, same-artifact repeat retrieval and denied unentitled/direct-link access. Show locked version/page/right metadata without exposing credentials.
8. **Booking/communication:** Client selects slot/terms and makes verified sandbox payment, Lawyer receives confirmed booking; conduct permitted chat/file share and audio/video, show denied unrelated participant. Demonstrate completion responses remain separate from call duration.
9. **Settlement:** show matching completion versus dispute/refund exception, provider-supported release/net earnings, beneficiary and withdrawal; show failed/unknown status remaining safely reconcilable with original references.
10. **Native/offline:** scan multipage PDF/GPS fresh capture on Android/iOS; edit cached draft offline, restart, create server conflict, reconcile explicitly and show online-only final/signature/finance restriction plus logout cleanup.
11. **Operations:** demonstrate safe notices/WhatsApp handoff/cancel, own support history, deletion request/retention policy, document audit and relevant recovery evidence.
12. **Coverage review:** present all six Lawyer rows across web/Android/iOS, applicable shared scenarios, tested counterpart/device/provider environments, defects/retests and remaining authorised follow-ups.

The demonstration may use multiple sessions; every required Lawyer surface needs evidence rather than a single web walkthrough with assumed native parity. A provider outage/dependency encountered during the demo is recorded and retested, not hidden behind a fake success screen.

## 14. Execution artifacts and milestone handoff

Create/maintain these artifacts during implementation. Listing them here does not assert they already exist.

| Artifact | Suggested location | Contents |
| --- | --- | --- |
| Requirement/surface matrix | `docs/requirements/REQUIREMENTS-MATRIX.csv` | 25 source IDs, M2 stories, backend/surfaces, dependencies, tests/evidence and later residual scope |
| Permission/decision registers | `docs/requirements/` | Current roles/record/plan rules and owner decisions with evidence |
| Architecture/API contracts | `docs/architecture/` and `docs/api/` | Auth/tenancy/schema, OpenAPI, socket/native/sync contracts and compatibility decisions |
| Build/device/provider matrix | `docs/testing/M2-COMPATIBILITY.md` | Actual builds/devices/OS/browser/speech/network/call/provider environment results |
| Scenario/defect evidence | `docs/testing/milestone-02/` | M2-AC results, safe references, defects, fixes and retests |
| Template/output inventory | `docs/templates/` | Exact signed inventory links, mapped revisions, sample review and output evidence |
| Operations notes | `docs/operations/` | Environments/workers/TURN/backup/restore/financial reconciliation/cache/audit guidance and cost owners |
| Verification record | `docs/milestones/M2-VERIFICATION-RECORD.md` | Actual delivered scope/builds, scenario results, client verification, exceptions and next milestone handoff |

Verification record template:

```markdown
# Milestone 2 — Verification Record

## Candidate
- Exact approved PRD/source/change references:
- Web URL and build/commit:
- Android artifact/version and tested devices:
- iOS artifact/version and tested devices:
- API/schema/realtime/native contract versions:
- Admin/Client counterpart builds:
- Provider sandbox/live/mock classification:

## Coverage and evidence
| Requirement/story | Lawyer web | Android | iOS | Shared dependencies | Evidence |
| --- | --- | --- | --- | --- | --- |

## Verification
- Required scenarios and retest report:
- Defects/blockers and owners:
- External limitations/approved sequencing changes:
- Client verification outcome, representative and date:
- Unresolved items and their explicit acceptance impact:

## Business status
- Milestone completion evidence confirmed by authorised representative:
- ₹52,500 payment status/reference: UNVERIFIED until authorised evidence exists.

## Handoff
- Shared work delivered for reuse in M3/M4:
- Remaining Client/Admin/deployment scope:
- Compatibility/operating instructions and next owners:
- Whole-project UAT remains scheduled at complete release handover.
```

Keep real approval/payment/credential evidence access-controlled and reference it safely. Do not commit live secrets or private legal sample records with this documentation.

## 15. Residual scope after Milestone 2

| Later work | What may remain | What cannot be deferred from M2 |
| --- | --- | --- |
| Milestone 3 Client product | Complete Client dashboard/navigation, all directory/filter/product presentation, application/private-draft/paid-export journeys and full Client mobile capture | Client participation needed to prove Lawyer linking/share/confirmation/booking/call/completion and permissions |
| Milestone 4 Admin/deployment | Remaining complete dashboards/reports/settings, authorised promotional placement UI, production web deployment and separate app publication deliverables | Required review/template/plan/refund/payout/support/audit controls used by Lawyer workflows |
| Milestone 5 final UAT | Complete-release 14-calendar-day feedback/fix/retest/written acceptance and final handover | M2's own verification, security/concurrency/device checks and defect correction |

Update the remaining backlog with exact scope, owner and dependencies. Preserve backward compatibility and shared component tests as Client/Admin features expand. Completion of M2 does not authorise later scope expansion or change the payment schedule.

## 16. Engineering guardrails and change handling

- Do not implement a platform wallet/custody substitute when ICICI capability is missing.
- Do not treat phone collection as verified, approval as a new ID, or a purchased plan as professional approval.
- Do not grant broad Client case access from linking, hide clerk financial denial only in UI, or use public file URLs to simplify chat.
- Do not overwrite signed/paid artifacts, silently merge offline conflicts or replay old signatures/bank actions.
- Do not claim guaranteed Hinglish/offline speech, GPS authenticity, fraud detection or background call ringing.
- Do not add OCR/AI legal advice/generative pleadings/translation/government retrieval/e-filing/regulated signing/call recording/group calls/WhatsApp API/SMS/advanced accounting unless separately approved scope changes actually authorise them.
- Do not add store billing, a paid speech replacement, a new gateway or recurring billing model implicitly. Review approved product/platform routes and current policies at implementation/submission.
- Distinguish defects against approved behaviour from new requests. Record impact on scope/cost/time/release sequencing and obtain the applicable written agreement before changed delivery.
- Do not spend the entire 58-working-day project allowance on M2 by assumption or substitute a prototype for actual platform verification.

## 17. Technical reference checks

Project requirements and commercial terms come from the supplied PRD. Technical links below are supporting implementation references consulted during planning; validate the selected versions/platforms when coding. They do not establish ICICI merchant capability, legal approval or app-store acceptance.

- [Laravel database transactions](https://laravel.com/php/docs/database): framework transaction facilities support the coordinated writes recommended here; the seat/slot/ledger designs still require domain-specific constraints and concurrency tests.
- [Laravel queues](https://laravel.com/php/docs/queues): use appropriate transaction-aware job dispatch/retry configuration; durable critical outbound intent and reconciliation remain explicit engineering responsibilities.
- [Apple SFSpeechRecognizer](https://developer.apple.com/documentation/speech/sfspeechrecognizer): reference for the PRD's iOS recognizer path; current sample applications may use different newer APIs and must not silently change the supported platform plan.
- [Android SpeechRecognizer](https://developer.android.com/reference/android/speech/SpeechRecognizer): check actual recognizer/on-device availability and platform lifecycle rather than assuming every device/language works offline.
- [Apple review guidelines](https://developer.apple.com/app-store/review/guidelines/) and [Google Play payment policy](https://support.google.com/googleplay/android-developer/answer/9858738?hl=en): recheck the approved route by product/platform before enabling purchase prompts or submission. No universal external-checkout exception is assumed.

## 18. Developer start instructions

1. Read the source references and inspect the actual repository; record implemented versus planned foundation work.
2. Establish the approved source/start/owner/dependency baseline; resolve real blockers while continuing independent authorised tasks.
3. Execute M2-01 and the early provider/PDF/native/realtime/offline proofs. Resource-load the whole M2 backlog and remaining project timeline.
4. Deliver M2-02–M2-04 as the first protected end-to-end foundation; verify identity, approval, roles, seats and private access before expanding data.
5. Progress through the batches with web/Android/iOS integration and QA continuously; finish forward dependencies before marking packages verified.
6. Close M2-21–M2-23 against actual scenario/device/provider evidence and client verification. The deliverable is the complete operational Lawyer/Firm module on all three required surfaces, with its shared dependencies working.
