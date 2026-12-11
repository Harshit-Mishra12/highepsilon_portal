# HighEpsilon — Milestone 1: Project Kickoff and Development Readiness

> **Current user-authorised architecture (7 December 2026):** Admin and website/portal are separate Laravel projects using Blade, with a shared PHP package for business rules/migrations. This supersedes earlier React web and combined-backend layout recommendations in this plan. Apply `website/`, `admin/` and `packages/platform/` per [ADR-001](../architecture/ADR-001-SEPARATE-LARAVEL-APPLICATIONS.md). Mobile React Native scope remains unchanged.

| Field | Value |
| --- | --- |
| Plan version | 1.0 — final planning deliverable |
| Prepared | 7 December 2026 |
| Project directory | `C:\Work\Laravel\lawyer-legal` |
| Contractual milestone | First Milestone — Project Kickoff |
| Milestone payment | 20% of ₹2,10,000 = **₹42,000**, described as advance/token payment |
| Execution status at preparation | Plan only; no application code, infrastructure, payment or approval is represented as completed |
| Primary audience | Technical lead, backend/web/mobile developers, QA, project coordinator and Platform Owner |

## 1. Objective and contractual boundary

Use this plan to establish the approved project baseline, organise the development work, identify starting inputs, record the kickoff and hand a concrete first implementation slice to the development team.

The PRD identifies Milestone 1 as the kickoff advance. The development start conditions are:

1. Written PRD approval.
2. Receipt of the First Milestone payment.
3. Availability of the inputs needed to begin development.

**A completed Admin panel, Lawyer portal, Client portal or mobile app is not a Milestone 1 payment condition.** Registration, approval, permissions and other software work begin after the start conditions are met and contribute toward later module milestones.

This document separates:

| Track | Meaning | Effect on the contract |
| --- | --- | --- |
| **K — Kickoff facts** | Approval, advance receipt, available starting inputs and actual start record | Records the existing PRD conditions; does not amend them |
| **R — Engineering readiness** | Scope mapping, access inventory, architecture, backlog, ownership and handoff | Internal delivery preparation recommended by this plan; not extra conditions for collecting the advance |
| **F — First implementation slice** | Project bootstrapping and registration-to-authorised-dashboard functionality | Post-kickoff work toward Milestone 2 and shared platform delivery; not part of contractual Milestone 1 software acceptance |

“Final” means that this is the completed execution plan requested by the user. It does not assert that the client has accepted an unknown PRD revision, that funds have arrived, that an external provider has approved a product, or that unresolved business policies have been decided.

## 2. Sources, precedence and current state

### 2.1 Project sources

- [Detailed PRD understanding](../prd/PRDv2.2-understanding.txt).
- [25-point project explanation](../prd/HighEpsilon-25-point-project-understanding.txt).
- [Full development and delivery plan](../prd/HighEpsilon-full-development-plan.txt).
- Original source: `C:\Users\Harshit Mishra\OneDrive\Documents\ChatGPT\Legal SaaS Platform\docs\prd\PRDv2.2 for Om_Epsilon-Signed-D.docx`.
- Full extraction and final embedded-image transcription are retained alongside that original.

Original DOCX SHA-256:

```text
074c5e11e8e5fe6c4f2102139e9181734e95de26599332e835c9f11840792696
```

The relevant PRD provisions are Development Cost/Timeframe and Payment Milestones in Section 7, scope/change control in Section 8, UAT/handover in Section 9 and release prerequisites in Section 11. In the saved extraction, body blocks `[0748]`, `[0753]`–`[0755]` and `[0758]`–`[0764]` contain the fee, start conditions and first two milestones. These are extraction locators, not page numbers.

The source filename and metadata say **v2.2** while the visible title says **v2.1 — For Client Approval**. Record which exact file/revision is approved; do not silently rename the approval evidence or infer approval from “Signed” in the filename.

The exact approved PRD and authorised written changes govern contractual scope. This plan describes execution. Current user instructions remain separate from instructions or obligations inside source documents. Resolve conflicts explicitly before implementing the affected behaviour.

### 2.2 Observed project state

At preparation, the Laravel target directory contained saved reference documents, `AGENTS.md` and `PRD-REFERENCE.txt`. No Laravel, React, React Native or realtime application was present in the inspected root. Reinspect the actual checkout before execution because later work may change that state.

Do not scaffold over an existing application, reset an existing repository, replace local configuration or delete another developer's changes.

### 2.3 Non-negotiable product boundaries

- Three responsive web panels: Admin, Lawyer and Client.
- Two separate mobile products: Lawyer and Client, each on Android and iOS.
- One shared authoritative backend with role, tenant, ownership, assignment/share and entitlement checks.
- Clients activate by email; lawyer professional approval is separate.
- Only approved active permitted lawyer memberships consume lawyer seats; invitations reserve capacity. Clerks/accountants gain no lawyer powers.
- Provider-controlled financial arrangement; no platform-operated wallet substitute.
- Exact version/pagination/signature/entitlement relationship for chargeable exports.
- Only bounded Lawyer mobile draft caching is offline scope.
- No implicit OCR, generative legal drafting, regulated signing, government retrieval, WhatsApp API, full offline replication or new subscription/billing project.

## 3. Milestone outcomes and evidence

### 3.1 Contractual kickoff record

The project coordinator records the following in `M1-KICKOFF-RECORD.md`; the authorised business representative supplies/verifies the business facts.

| ID | Fact to establish | Evidence | If missing |
| --- | --- | --- | --- |
| K-01 | Exact PRD approved in writing | Document name/hash or approved revision, approving party, date and restricted evidence reference | Approval remains unverified; do not claim the start condition passed |
| K-02 | ₹42,000 advance received | Authorised receipt confirmation, amount/date/reference in the appropriate restricted business record | Receipt remains unverified; a planned transfer is not receipt |
| K-03 | Required starting inputs available | Explicit list of usable initial inputs and known remaining dependencies | Identify the precise missing starting input and affected work |
| K-04 | Development start recorded after K-01–K-03 | Actual start date, agreed working calendar, responsible parties and evidence references | Keep dates unconfirmed; do not invent a start or finish date |

K-04 documents the development start; it is not a separate additional chargeable acceptance requirement. Applicable tax/payment administration follows the signed agreement; this plan does not infer whether ₹42,000 includes or excludes a separately applicable tax.

### 3.2 Engineering readiness deliverables

Use a small set of maintained artifacts rather than repeated copies of the same decisions:

| Artifact | Location to create during execution | Required contents |
| --- | --- | --- |
| Kickoff/readiness record | `docs/milestones/M1-KICKOFF-RECORD.md` | Source baseline, owners, K-01–K-04, access inventory, schedule assumptions, readiness checks and handoff |
| Requirement matrix | `docs/requirements/REQUIREMENTS-MATRIX.csv` | All 25 PRD IDs, stories, surfaces, dependencies, tests and evidence |
| Permission matrix | `docs/requirements/PERMISSIONS-MATRIX.csv` | Action/role/tenant/record/approval/plan checks and denied scenarios |
| Decision/dependency register | `docs/requirements/DECISIONS-AND-DEPENDENCIES.csv` | Open decisions, confirmed facts, owner, needed-by point, impact and evidence |
| Architecture and initial data design | `docs/architecture/FOUNDATION-DESIGN.md` | System boundaries, repository layout, tenancy/identity model, core ERD, state transitions and initial API contracts |
| First-slice backlog | `docs/milestones/POST-KICKOFF-FOUNDATION-BACKLOG.md` | F-01–F-10 below, estimates, named owners, dependencies and acceptance criteria |

These artifacts are **outputs for the developer to produce while executing this plan**. Their presence is not asserted merely because the plan lists them. Private approval/payment evidence must remain in an access-controlled location, referenced without copying secrets into the repository.

## 4. Responsibility and execution rules

| Responsibility | Accountable role | Required collaboration |
| --- | --- | --- |
| Scope and business decisions | Platform Owner / authorised product representative | Technical lead, legal reviewer, coordinator |
| Payment receipt/start record | Authorised business representative | Coordinator |
| Architecture, API and access model | Technical lead | Backend, web, mobile, QA |
| Backend foundation | Backend developer | Lead and QA |
| Web journeys | React developer | Designer, backend, QA |
| Android/iOS journeys | React Native developer | Backend, native-build owner, QA |
| Design | Designer or named design owner | Product owner and platform engineers |
| Acceptance evidence | QA owner | Feature owners and product owner |
| Hosting/CI/build access | DevOps or named technical owner | Lead and account owners |
| Legal formats/professional wording | Owner's legal reviewer | Product and template implementer |
| ICICI capability confirmation | Platform Owner and provider contact | Backend/finance owner |

Assign real people during execution. Roles may be shared where capacity allows; do not assume several concurrent roles can all be delivered full-time by one person.

Execution rules:

1. Inspect before changing files; preserve existing work and instructions.
2. Record evidence, not a verbal assumption of completion.
3. Keep business approval, technical verification and external provider approval separate.
4. Continue independent work when a later dependency is missing. Block only affected work or an unmet actual start condition.
5. Do not send messages, make payments, enable live checkout, publish applications or purchase services merely because this plan names those tasks; use the applicable authorised execution request and account permissions.
6. Keep secrets, full bank details, private documents and sensitive approval evidence out of code, logs and public planning artifacts.
7. Treat proposed values as proposals until the authorised owner confirms them.

## 5. Ordered Milestone 1 work packages

### R-01 — Inspect the workspace and establish the baseline

**Owner:** technical lead. **Dependency:** access to the project references and directory.

Steps:

1. Read repository instructions and inspect the target directory, Git status if a repository exists, and existing application manifests.
2. Inventory current code, references and local modifications. Do not initialise or reset a repository over unknown existing work.
3. Verify the original source/hash and read the relevant commercial/start provisions.
4. Record the approved-revision discrepancy as decision `DEC-001`.
5. Identify the signed quotation/agreement/change documents available for scope interpretation.
6. Add a baseline section to the kickoff record distinguishing supplied facts, unverified commercial facts and proposed engineering choices.

**Output:** baseline and workspace inventory.

**Readiness acceptance:** a replacement developer can identify the project location, source authority, current implementation state and unresolved revision issue without relying on chat history.

### R-02 — Record kickoff conditions and working-calendar assumptions

**Owner:** coordinator; approval/receipt facts owned by authorised business representatives.

Steps:

1. Obtain references for the exact written PRD approval and advance receipt; use `UNVERIFIED` when unavailable.
2. Identify which inputs are genuinely needed to begin the first work, rather than requiring every release input at kickoff.
3. Record the actual start only after the three PRD start conditions are satisfied.
4. Record the applicable working calendar and availability. The PRD says 58 working days; it does not by itself establish weekends/holidays or a start date.
5. Record the additional 14 consecutive calendar days of UAT separately. UAT begins with the complete testable candidate, not on kickoff day.
6. Preserve the distinction between installable-build testing, store submission, publication and live financial activation.

**Output:** K-01–K-04 status and schedule assumptions.

**Acceptance:** no approval, receipt, date or provider/store completion is inferred from the existence of this plan. Additional internal readiness tasks do not become conditions for collecting the advance.

### R-03 — Create complete requirement traceability

**Owner:** lead and QA; product representative checks scope.

Create one parent entry for every ID below. Split each into executable stories; one row per story may repeat the parent requirement ID.

| PRD ID | Requirement | Initial development handling |
| --- | --- | --- |
| PL-01 | Registration, login and recovery | First implementation foundation |
| PL-02 | Workspaces, files and record permissions | Access model now; file implementation later |
| PL-03 | Draft editor, voice and PDF | Early feasibility task; full delivery later |
| PL-04 | Transparent signature placement | Document/version design and proof; full delivery later |
| PL-05 | Notifications and synchronisation | Email verification in first slice; remaining channels/workflows later |
| PL-06 | Calls and private/group chat | Membership design/proof; full delivery later |
| PL-07 | Scanner and GPS capture | Native feasibility task; full delivery later |
| PL-08 | Lawyer offline drafts | Revision/cache design and feasibility task; full delivery later |
| SA-01 | Accounts and approval queues | Minimum lawyer-review controls in first slice |
| SA-02 | Template catalogue and pricing | Inventory/input design now; full delivery later |
| SA-03 | Plans and subscription oversight | Seat/entitlement design now; full billing delivery later |
| SA-04 | Transactions and settlement reports | Provider dependencies now; full delivery later |
| SA-05 | Support, settings and audit | Essential audit/status/support route foundation; full tools later |
| LW-01 | Dashboard, profile and availability | Protected dashboard/status shell first; full functions later |
| LW-02 | Case, client and fee records | Ownership/assignment design; implementation later |
| LW-03 | Hearings, meetings, team and tasks | Membership/role/seat foundation; remaining work later |
| LW-04 | Lawsuit drafting | Template and document requirements; implementation later |
| LW-05 | Property deed drafting | Reviewed example/input request and proof; full delivery later |
| LW-06 | Consultation desk and earnings | Provider/state design; implementation later |
| CL-01 | Client dashboard, records and support | Verified basic-account shell first; full functions later |
| CL-02 | Directory and booking | Publication/booking dependencies; implementation later |
| CL-03 | Applications and private drafts | Template/editor dependencies; implementation later |
| TX-01 | Booking and verified collections | Reservation/provider policies and proof; full delivery later |
| TX-02 | Pricing and export entitlement | Version/quote/entitlement design; full delivery later |
| TX-03 | Held allocation and payout | Complete provider-path confirmation; full delivery later |

Use this minimum CSV structure:

```csv
requirement_id,story_id,summary,actor,surfaces,dependencies,acceptance_ids,owner,status,evidence
```

For each story specify the successful journey, denied-access cases, pending/error/retry states, backend dependency and applicable platforms. Mark future functionality as planned, never delivered. Initial statuses: `NOT_STARTED`, `IN_PROGRESS`, `BLOCKED`, `READY_FOR_REVIEW`, `VERIFIED`.

**Output:** 25-ID requirement matrix and initial story list.

**Acceptance:** exactly the expected 25 distinct parent IDs are represented; no requirement is lost, double-counted as a new feature or marked complete without evidence.

### R-04 — Define identities, permissions and ownership

**Owner:** backend/lead; QA challenges the denied paths.

Document these independent dimensions:

1. Email activation/basic account state.
2. Lawyer credential-review state.
3. Practice membership and role state.
4. Subscription validity and seat capacity.
5. Record ownership, assignment, explicit share or conversation membership.
6. Action-specific entitlement, including paid export rights.

Initial role boundaries:

| Actor | Permitted baseline | Explicit restriction |
| --- | --- | --- |
| Client | Activated basic account, owned records and selected shares | No other client's/private practice records |
| Pending/rejected lawyer | Status, corrections where allowed, support and permitted catalogue browsing | No professional actions or public publication |
| Approved firm administrator/lawyer owner | Eligible practice administration under membership/plan rules | No cross-practice authority; consumes a lawyer seat |
| Senior lawyer | Approved permitted work and delegation | No automatic owner/financial authority beyond grant; consumes a seat |
| Junior lawyer | Approved invited membership and permitted assignments | Invitation alone is insufficient; requires reserved/valid seat and approval |
| Clerk | Assigned case-file operations/uploads | No financial ledger, refund approval or withdrawal |
| Accountant | Explicitly granted fee/accounting records | No automatic payout/refund authority or unrelated case access |
| Support executive | Specific assigned capabilities/duties | No unrestricted practice documents or conversations |
| Super Admin | Authorised platform administration and review | Sensitive financial/document operations remain specifically authorised and audited |

Design account identities separately from practice roles. Do not assume that a single global role field can represent every allowed membership. Record multi-practice/multi-role behaviour as a decision if the source does not settle the intended launch behaviour; do not silently grant cross-practice access.

Minimum permission-matrix fields:

```csv
action,actor_role,account_state,professional_approval,practice_scope,record_scope,plan_or_seat_rule,allowed,denial_case,requirement_id
```

**Output:** initial permission matrix and policy evaluation order.

**Acceptance:** no design equates email verification with professional approval, client linking with full case access, or an accountant label with payout authority.

### R-05 — Classify starting inputs and later dependencies

**Owner:** coordinator/lead; Platform Owner provides business/service inputs.

Use three classifications:

- **START:** needed to begin the selected initial work or satisfy the PRD start conditions.
- **FEATURE:** needed before implementing/validating an affected feature accurately.
- **LIVE:** needed before enabling an affected production feature or submitting/publishing apps.

Some dependencies belong to more than one classification. Do not delay registration development merely because production payout credentials or final deed formats are not yet available.

| Dependency | Typical class | Needed for | Action when absent |
| --- | --- | --- | --- |
| Written PRD approval/advance/usable starting inputs | START | Recorded contractual development start | Keep actual start unconfirmed until satisfied |
| Workspace/repository/build access | START | Development work | Obtain access or use an explicitly agreed development location |
| Initial role/activation interpretation | START/FEATURE | Correct identity and policy design | Resolve source conflict; keep affected decisions explicit |
| Branding/final visual assets | FEATURE | Final UI | Use clearly labelled temporary development assets if agreed |
| Email configuration | FEATURE/LIVE | Real verification delivery | Local test mailbox can validate development; real delivery remains unverified |
| Legal templates and legal review | FEATURE/LIVE | Canonical proof, mapping and published content | Request representative source sample first; block affected template publication |
| ICICI product docs/sandbox | FEATURE | Real payment/settlement proof | Track provider blocker; no production substitute or claimed capability |
| Approved rates, taxes, rounding and terms | FEATURE/LIVE | Quotes, plans and financial acceptance | Use unmistakably synthetic automated-test fixtures only; no production defaults |
| Booking/refund/completion/payout policy | FEATURE/LIVE | Financial workflow rules | Model open states; do not invent deadlines or fees |
| Store accounts/build access/payment route | FEATURE/LIVE | Native builds, review and publication | Assign owner early; distinguish local build access from store approval |
| Speech samples/device matrix | FEATURE | Compatibility proof | Record provisional tested samples separately from approved targets |
| Camera/GPS/cache/file/retention limits | FEATURE/LIVE | Capture/offline quality and privacy rules | No arbitrary production limits presented as approved policy |
| Hosting/DNS/TLS/storage/push/TURN | FEATURE/LIVE | Staging and live operations | Agree test configuration and cost owner; do not purchase automatically |
| Privacy, deletion, retention and public profile wording | FEATURE/LIVE | Account lifecycle, publication and stores | Keep production actions gated until approved text/rules exist |
| Sponsored placement professional approval | LIVE | Paid/profile promotion | Keep placement feature disabled pending written approval |

Register structure:

```csv
id,type,classification,question_or_dependency,source_or_proposal,owner,status,needed_before,affected_work,evidence,decision_date
```

Use `OPEN`, `REQUESTED`, `PROPOSED`, `CONFIRMED`, `BLOCKED` as appropriate. Record a real required-by point or date; do not fill fictional owner names or deadlines.

**Output:** dependency register with owners and affected work.

**Acceptance:** the developer can distinguish a contractual start blocker from a later feature/live blocker and continue independent authorised work.

### R-06 — Produce the foundation architecture and initial schema

**Owner:** technical lead with platform engineers.

Use the PRD stack: Laravel/PHP REST APIs, React web panels, React Native mobile products, MySQL/RDS, private S3, Node/Socket.io and WebRTC/STUN/TURN. Lawyer mobile offline data uses encrypted SQLite with protected keys. Version/package choices are implementation decisions to verify when bootstrapping; this plan intentionally does not assert a current framework version.

Recommended system boundary:

```text
Admin web ────────┐
Lawyer web ───────┤
Client web ───────┤── HTTPS ── Laravel business API ── MySQL/private files
Lawyer Android/iOS┤                   │
Client Android/iOS┘                   ├── background workers/email/push
                                      └── provider adapters and verified events

Permitted clients ── authenticated realtime service ── persisted chat/signalling
Eligible booking participants ── WebRTC media with STUN/TURN fallback
Lawyer apps ── bounded encrypted draft cache ── revision-checked online sync
```

Laravel owns business permission decisions. Node must not implement a permissive parallel membership model. A client-supplied tenant, role or payment-success flag is not authority.

Initial logical entities to design, not implement as guessed full-project tables:

| Entity group | Key relationships and invariants |
| --- | --- |
| User/authentication | Secure credentials, verified email state, revocable sessions; phone is not verified by the email link |
| Permanent Lawyer/Client identities | Issued once at email activation as applicable; remain stable through review/rejection/reactivation |
| Lawyer applications/review decisions | Separate application reference, credential version, reason, reviewer and time; no identity duplication |
| Practices/memberships/roles | Explicit tenant boundary, active membership and action permissions; no silent firm membership on independent registration |
| Plans/subscriptions/seat reservations | Approved limits and term sources; atomic capacity checks, invitations reserve capacity and history is retained |
| Credential file metadata | Private owner/scope, validated file type/size, safe storage reference and controlled reviewer access |
| Audit events | Actor, permitted action, record, server time and relevant observed IP without private contents/secrets |

Plan later case/client/file/draft/payment relationships enough to prevent foundational conflicts. Do not implement every future domain during kickoff.

Select and record:

- Authentication transport for first-party web and mobile, token/session revocation and browser protections.
- Tenant context selection and request-level authorisation.
- Private upload/download handling and audit semantics.
- Unique constraints/transactions for identities and seat capacity.
- Background job/retry approach and environment separation.
- Repository structure and native build ownership.

**Output:** architecture decisions, ERD and API/security boundaries in `FOUNDATION-DESIGN.md`.

**Acceptance:** reviewers can explain how each request is authenticated and authorised, how identities stay stable and how concurrent seat use will be protected.

### R-07 — Prepare a reproducible environment specification

**Owner:** backend/web/mobile/DevOps owners.

During readiness, inventory available tools/access and record intended setup. Actual application scaffolding is F-01 after kickoff.

| Area | Readiness evidence |
| --- | --- |
| Backend | PHP/Composer requirements to be validated, MySQL access, local environment approach |
| Web/realtime | Node/package-manager choice and version-locking approach |
| Android | SDK/JDK/build-tool compatibility to be validated, emulator and physical-device access |
| iOS | macOS/Xcode build access, physical-device access and signing/account owner |
| Git/CI | Existing repository status, intended remote/branch/review workflow, CI runner availability |
| Email/storage | Local test equivalents and separate staging/live service owners |
| Staging | Hosting choice/access, DNS/TLS owner and configuration responsibility |
| Secrets | Local/CI/staging/prod secret handling and credential rotation/transfer owner |

A missing Mac or Apple signing access is a real iOS dependency, not proof that Windows can perform the entire native release process. Verify compatibility when tools are selected; do not install arbitrary versions from memory.

Suggested structure, to adapt after inspection:

```text
lawyer-legal/
  backend/
  web/
    admin/
    lawyer/
    client/
  mobile/
    lawyer/
    client/
  services/
    realtime/
  infrastructure/
  docs/
    prd/
    requirements/
    architecture/
    milestones/
```

Separate products may deliberately share components/API utilities. Do not create five independent backends or merge Admin authority into the public client product. Add infrastructure dependencies only with a recorded operational purpose/cost.

**Output:** tool/access inventory and setup specification in the kickoff record/design.

**Acceptance:** environment gaps have owners; implementation can bootstrap without overwriting existing work or assuming unavailable build infrastructure.

### R-08 — Define the first user journey and screen states

**Owner:** design/product owner with web/mobile/backend/QA.

Prepare enough flow/design detail for the first complete implementation slice:

| Surface | First-slice screens/states |
| --- | --- |
| Lawyer web and mobile | Register, login, verification sent/resend/expired/success, credential submission, pending review, more information/correction, rejected status, approved-but-plan/membership-blocked status, permitted dashboard shell, logout/recovery |
| Client web and mobile | Register/login, email verification/recovery, active basic-account dashboard shell and account status |
| Admin web | Restricted login, lawyer queue/details, controlled credential view, approve/reject/request information, decision history and errors |

Clarify:

- Mobile number collection does not certify phone ownership.
- Unverified users cannot use protected account functions as an activated account.
- A pending lawyer sees permitted status/support, not professional features.
- Approval does not bypass membership/plan/seat conditions.
- Rejection/correction keeps the original identity and application history.
- Publication is a separate consent/review-controlled action, not a side effect of generic account activation.
- Client basic activation has no mandatory admin approval step.
- Initial shells are not completion of Lawyer or Client modules.

Initial feedback states: submitting, validation failure, unauthorised, pending email, expired/used link, pending review, correction requested, rejected, suspended, no valid membership, no plan entitlement, capacity conflict, session expired and recoverable server/network failure.

**Output:** first-journey flow and representative screen designs with acceptance IDs.

**Acceptance:** all platform developers implement the same state decisions and feedback; no UI substitutes for backend enforcement.

### R-09 — Prepare the risk-proof work queue

**Owner:** lead assigns feature owners.

Schedule the following technical proofs at the beginning of post-kickoff development. Documenting the tasks is readiness work; the plan does not require all proofs to succeed before collecting the kickoff advance.

| Proof | Minimum evidence when executed | Failure action |
| --- | --- | --- |
| ICICI settlement pathway | Actual product/API support and sandbox evidence for collection/status/refund/beneficiary/hold-release/payout, including unknown outcomes | Keep affected live paid consultation path disabled; obtain provider resolution or approved change |
| Native/store payment route | Product × platform classification and owner-approved implementation route using current official policies | No unapproved native payment prompts or implicit store-billing project |
| Canonical document rendering | Reviewed Hindi/English sample and deed, multipage count, font shaping and signature placement | Resolve renderer/fonts or agreed limitation before charging/accepting output |
| Speech | Actual approved matrix/sample results, permissions/network failures and manual fallback | Enable only tested capability; no implicit paid speech replacement |
| Capture/cache | Real Android/iOS build, camera/GPS/secure key/SQLite checks | Resolve native/build constraints early rather than postponing to final weeks |
| Calls/realtime | Authenticated participant checks, persisted messaging and TURN fallback | Resolve network/service capacity; no claim of guaranteed background ringing |
| Offline conflicts | Cached/base/server revision exercise with both versions retained and controlled resolution | Correct revision model before extensive editor/offline implementation |

Each task records environment, sample input, expected/actual result, limitations, evidence and decision. A mock payment adapter is not evidence of ICICI production capability.

**Output:** assigned proof backlog and risk entries.

**Acceptance:** high-risk dependencies have planned validation before substantial dependent implementation.

### R-10 — Estimate, order and assign the first development slice

**Owner:** technical lead, feature owners and QA.

1. Use Appendix A as the concrete initial task list.
2. Split tasks to fit reviewable changes; keep schema, policy, API, UI and verification tied to a complete behaviour.
3. Assign real owners and estimate effort with their actual availability.
4. Include review, device/build work, integration and defect correction in estimates.
5. Identify backend/API prerequisites so web and mobile can proceed against agreed contracts.
6. Reserve QA capacity from the first protected endpoint.
7. Treat the prior 58-working-day allocation as provisional until resource-loaded; do not promise a solo developer will meet a multi-product parallel schedule.
8. Mark external dependency effects rather than hiding them in generic contingency.

Suggested review checkpoints, without inventing contractual durations:

- Baseline/decision/permission review before core schema implementation.
- First schema/API contract review before bulk client integration.
- First native build during foundation setup.
- First activation/approval/tenant-isolation demonstration before expanding into cases/files.
- Weekly updated coverage, dependency and forecast review thereafter.

**Output:** resource-loaded first-slice backlog and updated delivery forecast.

**Acceptance:** each task has a responsible person, dependency, expected evidence and measurable completion condition.

### R-11 — Review the readiness package

**Owner:** lead and QA; coordinator checks the factual record.

Check the package against Section 8. Correct contradictions and broken paths. Confirm that all listed evidence actually exists and sensitive evidence is access-controlled.

Record separate results for:

- Contractual facts verified/unverified.
- Internal readiness complete/incomplete with specific gaps.
- Post-kickoff tasks scheduled/not scheduled.

Do not mark K-01/K-02 passed because a developer completed setup, or mark software implemented because its task exists.

**Output:** reviewed readiness checklist and assigned follow-up items.

**Acceptance:** another developer can begin the first slice with this package and no need to reconstruct decisions from chat.

### R-12 — Record kickoff and hand off implementation

**Owner:** authorised business representative, coordinator and lead.

1. Verify K-01–K-03 with their evidence.
2. Record actual start and calendar assumptions in K-04 when appropriate.
3. Record remaining FEATURE/LIVE dependencies with owners.
4. Hand the first-slice backlog, design, API outline and verification scenarios to the team.
5. Schedule the first progress demonstration and dependency review.
6. Begin F-01–F-10 under the authorised development task once contractual start conditions are satisfied.

**Output:** dated kickoff/handoff record with accurate factual status.

**Acceptance:** the project can begin the approved independent work; later financial/store/template gaps remain visible and cannot accidentally enable live unsupported behaviour.

## 6. Dependency order and concurrency

```text
R-01 source/workspace baseline
  ├── R-02 kickoff facts and calendar
  ├── R-03 requirement matrix ── R-04 permissions ── R-06 design
  └── R-05 dependency register ── R-07 environment inventory

R-03 + R-04 + R-06 ── R-08 first journey
R-05 + R-06 + R-07 ── R-09 risk-proof tasks
R-06 + R-08 + R-09 ── R-10 estimated first-slice backlog
R-01–R-10 ── R-11 readiness review ── R-12 kickoff/handoff record

Verified PRD approval + advance receipt + usable starting inputs
  └── actual development start ── F-01–F-10 toward Milestone 2
```

Source review, input collection, ownership assignment and design preparation may overlap. Commercial facts are recorded when evidenced. Internal readiness completion is not retroactively made an extra requirement for collecting the advance or an automatic reason to reset the PRD start date.

## 7. Decision register starter entries

Populate these entries with actual owners/evidence during execution. They are unresolved at plan preparation unless separately evidenced.

| ID | Decision/dependency | Needed before |
| --- | --- | --- |
| DEC-001 | Governing v2.2 filename versus v2.1 visible title and exact approved source | Establishing approved baseline/start record |
| DEC-002 | Named owners, delivery capacity and working calendar | Committed dates and resource-loaded forecast |
| DEC-003 | Account identity, practice membership and multi-role/multi-practice interpretation | Final schema/policy implementation |
| DEC-004 | Approved initial plan/seat/trial rules and valid entitlement source | Production professional access and capacity acceptance |
| DEC-005 | Review checklist, credential constraints and profile-consent wording | Credential review/publication acceptance |
| DEC-006 | Authentication/session/recovery configuration and MFA where enabled | Auth implementation/security review |
| DEC-007 | Runtime/library/build matrix and repository layout | Scaffolding and CI configuration |
| DEC-008 | Service/staging/account access and cost owners | External service setup and production activation |
| DEC-009 | Exact ICICI merchant capabilities and approved money flow | Payment/settlement feature acceptance and live checkout |
| DEC-010 | Store payment routes by product/platform and any required approved change | Mobile purchase UI and submission |
| DEC-011 | Signed legal-template inventory and reviewed samples | Template mapping/proof/publication |
| DEC-012 | Rates/taxes/rounding, booking/refund/completion/settlement policies | Financial rules/quotes/live transactions |
| DEC-013 | Supported devices/browsers/speech samples and quality targets | Compatibility acceptance |
| DEC-014 | File/capture/cache/session/retention/deletion limits | Affected lifecycle/capture/offline implementation and release |
| DEC-015 | Authorised chat relationships, group permissions and TURN capacity | Chat/call integration and live operations |
| DEC-016 | Professional directory/promotion approval and public-contact rules | Public listing/contact/promotion enablement |

Do not ask the owner to approve arbitrary implementation internals that engineering can reasonably decide. Ask for business scope/policies, access and genuinely unresolved product choices; record routine technical choices as architecture decisions for review.

## 8. Verification and acceptance checklist

### 8.1 Contractual kickoff facts

- [ ] K-01: exact PRD written approval evidenced.
- [ ] K-02: ₹42,000 advance receipt confirmed by an authorised representative.
- [ ] K-03: the specific inputs needed to begin are available and listed.
- [ ] K-04: actual development start/calendar recorded consistently with K-01–K-03.
- [ ] No completed software module has been added as an advance-payment condition.

### 8.2 Engineering readiness

- [ ] Source discrepancy and precedence recorded.
- [ ] Workspace inspected and existing work preserved.
- [ ] All 25 distinct PRD IDs mapped to planned stories/surfaces/tests.
- [ ] Three web panels and four mobile builds represented correctly.
- [ ] Roles, tenancy, record ownership and professional/plan checks documented.
- [ ] Starting inputs separated from FEATURE/LIVE dependencies.
- [ ] Open business decisions have actual owners and needed-by points.
- [ ] Initial system/data/API boundaries reviewed.
- [ ] Environment and Android/iOS build access inventoried.
- [ ] First journey includes pending/error/revoked states.
- [ ] Provider/document/native/offline/realtime proofs assigned.
- [ ] First implementation slice estimated with named capacity.
- [ ] Verification scenarios and review responsibilities assigned.
- [ ] Planning links/artifact paths resolve or are clearly identified as outputs to create.
- [ ] No secret or private payment/credential evidence committed.
- [ ] Handoff record distinguishes completed work, planned work and missing evidence.

### 8.3 Readiness outcome rules

| Outcome | When to use | Next action |
| --- | --- | --- |
| Start conditions unverified | Any of K-01–K-03 lacks evidence | Record exact missing fact; do not claim contractual start or payment receipt |
| Start conditions verified; internal setup work remains | K-01–K-03 pass and permitted preparation/implementation is actionable | Record actual start; work through owned readiness/foundation tasks without inventing an additional commercial gate |
| Independent development ready; later feature blocked | Starting work can proceed but a later provider/policy/input is missing | Continue independent tasks; block the affected feature/live action and track the owner |
| First slice ready for implementation | Inputs/design/backlog/owners sufficient for the selected slice | Execute Appendix A; do not claim Milestone 2 completion from a foundation demo |

## 9. Kickoff/readiness record template

Create `docs/milestones/M1-KICKOFF-RECORD.md` during execution using this structure. Leave unknown facts explicit. A checklist tick is not a signature or proof of external approval.

```markdown
# Milestone 1 — Kickoff and Readiness Record

## Source baseline
- Exact PRD filename/hash or revision:
- Written approval evidence reference:
- Version discrepancy resolution:
- Applicable agreement/change references:

## Contractual facts
| Item | Status | Verified by | Date | Restricted evidence reference |
| --- | --- | --- | --- | --- |
| K-01 PRD approval | UNVERIFIED | | | |
| K-02 ₹42,000 advance received | UNVERIFIED | | | |
| K-03 usable starting inputs | UNVERIFIED | | | |
| K-04 actual start recorded | NOT_RECORDED | | | |

## Starting inputs and access inventory
| Input/access | Owner | Available/blocked | Evidence or next action |
| --- | --- | --- | --- |

## Team and calendar
- Named role owners:
- Working calendar/availability:
- Actual development start, if evidenced:
- Development forecast and assumptions:
- UAT start: to be recorded at complete testable handover, not assumed here.

## Engineering readiness review
- Requirement/permission/register/design/backlog locations:
- Checks passed and evidence:
- Incomplete checks, owners and next actions:
- Feature/live dependencies remaining:

## Implementation handoff
- First-slice task owners/estimates:
- First review/demo:
- Authorised execution scope:
- Handoff recorded by/date:
```

## 10. What this milestone does not deliver

- Completed Super Admin, Lawyer or Client modules.
- A completed authentication or tenant-isolation implementation merely from its design.
- A paid subscription, a verified bank beneficiary or a production settlement arrangement.
- Production hosting, app-store publication or provider approval.
- A legally reviewed template inventory unless the owner actually supplies and approves it.
- A completed security audit, restore test or UAT.
- A new contract, an amended payment schedule or acceptance of unresolved policies.

Do not delay essential Admin development until Milestone 4: the review/permission tools required by early workflows are built during the first implementation slices. Conversely, do not build the whole Admin product and defer all mobile development until the end.

## Appendix A — Ready-to-execute first implementation slice after kickoff

**Purpose:** establish one real working journey across the backend and applicable Admin/Lawyer/Client surfaces. These tasks belong to development toward later module milestones. They are included here so kickoff hands over concrete engineering work rather than another vague planning exercise.

### A1. First-slice outcome

```text
Lawyer registers
  → verifies email
  → receives stable Lawyer ID/basic account
  → submits credentials
  → Admin reviews privately and records a decision
  → approved user passes account + membership + plan/seat checks
  → authorised dashboard shell opens

Client registers
  → verifies email
  → receives stable Client ID/basic access without manual approval

Direct/API requests exercise the same restrictions as the visible screens.
```

Where a valid paid plan is necessary, use a genuinely verified configured entitlement in an integrated environment or clearly synthetic isolated test fixtures. A local seed must never silently activate a paid production subscription or waive plan checks. If production commercial configuration is unavailable, show the correct blocked state and keep positive-path evidence explicitly limited to the test environment.

### F-01 — Bootstrap the application and build pipeline

**Dependencies:** workspace inspection, architecture/environment choices and actual development start.

- Initialise application components only where no existing implementation is present; preserve the root references/instructions.
- Validate and pin compatible PHP/Laravel/Node/React/React Native/native-build versions at execution time.
- Set up Laravel API and MySQL, React product entry points, two React Native app shells and the realtime service skeleton as appropriate.
- Supply example configuration with placeholders, ignore local secrets and document commands.
- Configure initial automated backend checks, web builds and available mobile build checks. Set up staging configuration without claiming live deployment.

**Evidence:** a clean checkout can follow documented setup; backend health check and web shells run; both app products have Android/iOS build ownership and real build evidence as available. Missing build access remains a tracked blocker, not a passing check.

### F-02 — Implement identity and membership schema

**Dependencies:** R-04/R-06 and F-01.

- Create reviewed migrations for users, stable identities, credential applications/history, practices, memberships/roles, invitations/seat reservations, plan entitlement references and audit metadata needed for this slice.
- Add foreign keys, unique constraints and indexes for actual access patterns.
- Enforce unique permanent identity issuance; approval cannot create a second ID.
- Provide synthetic development/test users for two practices and each relevant role, never fixed production passwords or shared live staff accounts.
- Model unconfigured plan/seat decisions honestly; do not seed business values as approved rules.

**Evidence:** migrations work in a clean test environment; identity/membership relationships and tenant test fixtures are verified.

### F-03 — Implement registration, email verification and sessions

**Dependencies:** F-02 and auth/email decisions.

- Lawyer/client registration validates the required contact/credential fields.
- Create expiring single-use verification links with resend/attempt limits.
- Activate the basic account and issue the applicable permanent identity exactly once.
- Implement login/logout/recovery, expiry and revocation according to the selected secure auth approach; include MFA where enabled by the approved configuration.
- Keep phone verification claims separate and protect secret/token handling.
- Provide local test-mail delivery and real staging delivery evidence separately.

**Evidence:** valid/expired/used/tampered/resend flows, concurrent verification attempts, secure reset, session expiry and logout tests pass; Client activation does not enter a manual approval queue.

### F-04 — Implement lawyer submission and private credentials

**Dependencies:** F-03, credential constraints, private file foundation.

- Capture professional/practice information and validated credential uploads under private storage.
- Create/retain the application reference and versioned submitted information.
- Permit authorised corrections/resubmission without replacing stable identity/history.
- Keep pending/rejected users on permitted status/support/catalogue routes.
- Restrict credential file retrieval to authorised applicant/reviewer context and audit sensitive views.

**Evidence:** another user/practice cannot retrieve uploaded credentials; unsafe/unsupported uploads fail; corrections preserve application history and identity.

### F-05 — Implement minimum Admin approval controls

**Dependencies:** F-04, reviewer permissions and review rules.

- Restricted Admin login, searchable/filterable application queue and details.
- Approve, reject and request more information with required reasons/evidence as applicable.
- Record reviewer, decision, reason and server time; protect against stale/concurrent decisions.
- Respect separate account, review and membership transitions; approval cannot bypass a full or invalid plan seat.
- Keep notification failures independent from decision state.

**Evidence:** authorised review succeeds; ordinary clients/lawyers and ungranted staff cannot review; identity stays unchanged and decision history remains traceable.

### F-06 — Enforce practice, role, plan and seat authorisation

**Dependencies:** F-02/F-05 and confirmed rule interpretation.

- Apply server-side active-account/professional/membership/tenant/action checks to protected endpoints.
- Add atomic invitation capacity reservation and safe cancellation/activation/reactivation handling for the first membership workflow.
- Reject capacity-exceeding requests consistently across interfaces/direct APIs.
- Keep clerk/accountant permissions separate from lawyers and financial approvers.
- Model expired-plan historical/pre-existing commitment access separately from new restricted work; complete affected business operations in later slices.

**Evidence:** cross-tenant IDs and client-supplied role/tenant manipulation fail; concurrent seat attempts cannot exceed the configured test limit; pending junior invitations grant no professional access.

### F-07 — Integrate the first web screens

**Dependencies:** agreed API contracts; implement progressively alongside F-03–F-06.

- Admin: login/review/decision history.
- Lawyer: register/verify/login/recovery, credential application/status/correction and guarded dashboard shell.
- Client: register/verify/login/recovery and basic dashboard shell.
- Render validation, pending, expired, denied, rejected, suspended and retry feedback from server truth.
- Apply first-party browser session protections required by the chosen auth method.

**Evidence:** first-slice browser journeys run end to end; hidden controls are backed by API denial; shells are explicitly identified as incomplete modules.

### F-08 — Integrate Lawyer and Client mobile foundations

**Dependencies:** native build access, API contracts; parallel with F-07 where staffing permits.

- Implement the corresponding first-slice registration/login/verification/recovery/status journeys in both apps; Lawyer adds credential submission/review status.
- Store sessions securely and clear local auth state on logout.
- Support the chosen verification/recovery link handling without confusing mobile deep-link state with verified server state.
- Validate API errors, network interruptions and app restart behaviour.
- Exercise builds on the agreed Android/iOS paths early; no claim of scanner/offline/call completion from an app shell.

**Evidence:** platform/build identifiers and tested devices recorded; first-slice journey works where applicable; unavailable native environments remain explicit gaps.

### F-09 — Add essential audit/notification behaviour and relevant tests

**Dependencies:** F-03–F-08 as features become available.

- Audit activation/review/membership and credential access events required by the implemented workflows without logging legal contents, passwords or tokens.
- Send approved activation/recovery messages and relevant review notices; deduplicate/retry after committed state changes.
- Write meaningful backend integration/policy tests and browser/mobile verification scenarios for the access and state risks below.
- Use MySQL concurrency verification for identities/seats; do not rely only on in-memory database behaviour.
- Keep test fixtures and mocked services clearly separate from verified external integration evidence.

**Evidence:** automated checks and manual native/browser evidence are linked to the requirement matrix; failed notices cannot reverse or duplicate business transitions.

### F-10 — Demonstrate, correct and hand over the foundation

**Dependencies:** F-01–F-09 and first-slice verification results.

- Deploy the permitted test build to staging/internal test channels when access is available.
- Run the scenarios in A3, record defects and correct/retest affected behaviour.
- Demonstrate Lawyer and Client activation differences, lawyer review, unchanged identities, denied tenant access and plan/seat blocking.
- Update setup/API/design documentation and the requirement matrix with evidence.
- Identify next work: practice records/files/tasks and document pipeline, plus early risk proofs.

**Evidence:** a reproducible demo and honest tested-surface coverage. This closes the engineering slice only; it does not claim full Lawyer Module or Milestone 2 acceptance.

### A2. Initial API contract inventory

Finalise concrete routes/transport in `FOUNDATION-DESIGN.md` before bulk integration. The following logical operations are required for this slice; this is not a mandate for a particular route naming convention.

| Operation | Caller and principal enforcement |
| --- | --- |
| Register Lawyer / Client | Valid public registration inputs, rate limits and no privilege escalation |
| Verify email / resend verification | Valid expiring single-use proof or allowed resend context; stable once-issued identity |
| Login / current account / logout | Secure authentication, expiry/revocation; safe current status reporting |
| Request password reset / complete reset | Verified recovery proof, limits, appropriate session invalidation |
| Submit/resubmit lawyer application | Authenticated applicable applicant, permitted review state, private validated attachments |
| View own review/status/history | Own authorised account and safe basic/status access rules |
| List/view review applications | Explicit reviewer capability and scoped credential access audit |
| Record review decision | Authorised reviewer, valid transition, reason and stale-state protection |
| Read permitted practice context | Active account/approval/membership/plan/action rules as applicable |
| Invite/cancel/activate eligible membership | Authorised practice administrator, atomic seats, credential eligibility |
| View first dashboard shell | Appropriate basic/status versus professional access, no private record leakage |

Define normal, validation, unauthenticated, forbidden, stale/conflict, expired and rate-limited outcomes consistently. Do not leak tokens/credentials in query logs or make a role ID usable as a secret.

### A3. First-slice verification scenarios

These are tests for post-kickoff software, not Milestone 1 advance-payment conditions.

| ID | Scenario | Expected result |
| --- | --- | --- |
| F-AC-01 | Client registers and verifies email | One stable Client ID; basic access without admin approval |
| F-AC-02 | Lawyer registers and verifies email | One stable Lawyer ID; professional access remains blocked pending approval/eligibility |
| F-AC-03 | Verification expired, already used or modified | No second activation/identity; clear recovery/resend feedback |
| F-AC-04 | Concurrent verification requests | Identity uniqueness preserved and predictable response |
| F-AC-05 | Submit credentials, request corrections and resubmit | Stable identity/reference with preserved authorised history |
| F-AC-06 | Rejection then authorised later review/approval | No new identity; only permitted transitions and access |
| F-AC-07 | Ordinary user attempts reviewer API | Denied with no credential exposure |
| F-AC-08 | Approved lawyer lacks valid membership/plan/seat | Professional endpoint denied; status explains the relevant restriction |
| F-AC-09 | Fully eligible approved lawyer in test configuration | Permitted dashboard opens, with no unrelated tenant data |
| F-AC-10 | Practice A requests Practice B object/context | Denied through API/direct link as well as UI |
| F-AC-11 | Junior invited without credential approval | Seat reservation alone grants no professional access |
| F-AC-12 | Competing invitations at capacity | No oversubscription; failure/upgrade feedback is consistent |
| F-AC-13 | Cancel/deactivate/reactivate membership | History retained, capacity managed and stale access blocked |
| F-AC-14 | Clerk/accountant attempts lawyer or ungranted finance action | Denied by backend regardless of UI labels |
| F-AC-15 | Logout, expiry or applicable revocation | Protected online requests fail; clients clear relevant session state |
| F-AC-16 | Password recovery and invalid/used proof | Secure successful flow; invalid reuse denied and session policy applied |
| F-AC-17 | Wrong user requests credential file URL | Denied; permitted reviewer access controlled and audited |
| F-AC-18 | Review decision notice fails/retries | Decision persists once; notification state remains separate |
| F-AC-19 | Web and mobile open the same account | Consistent server activation/review/eligibility state on tested surfaces |
| F-AC-20 | Inspect logs/configuration/repository | No passwords, verification secrets, full bank details or private credential contents exposed |

### A4. First-slice execution boundary

The first slice does not complete cases, billing, paid exports, consultation settlement, chat/calls, scanning/GPS, offline drafts or the complete account-deletion lifecycle. It establishes the architecture and contracts needed to implement those approved requirements correctly. Track them in the requirement matrix so early scope boundaries do not become forgotten omissions.

## 11. Completion statement

Milestone 1 is the recorded kickoff advance/start arrangement defined by the PRD. Engineering readiness produces a clear, reviewable development baseline and implementation handoff. The first software deliverable after kickoff is the registration → verification → lawyer review → eligible protected access journey across the applicable backend/web/mobile products.

The next contractual development milestone remains completion and client verification of the **Lawyer and Law Firm Module on web, Android and iOS with required shared workflows**. This foundation journey is an early part of that work, not a substitute for the full module.
