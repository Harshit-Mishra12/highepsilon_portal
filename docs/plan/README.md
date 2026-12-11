# HighEpsilon — Delivery Plan

Created 9 December 2026, restructured the same day into one folder per product side. This is the engineering plan for finishing the project. It is **not** evidence of completed work, client acceptance or payment. Where it states what exists, the basis is the code and `docs/development/STATUS.md`; re-verify before relying on it.

## Structure

```
docs/plan/
├─ README.md            this index and the update rules
├─ portal/              Admin panel + user panel (Lawyer, Law Firm, Client) + shared backend  → portal/
│   PLAN.md             milestones M1–M5 in full (scope, work, acceptance, evidence, exit checklist)
│   ARCHITECTURE.md     components, request flow, data, jobs, integrations, deployment
│   PACKAGES-AND-MODULES.md   repo map and module map
│   STATUS.md           what is built/verified per milestone and requirement
│   PENDING.md          what is left, by blocker
│   BACKLOG.md          every work slice (IDs, size, depends, acceptance, status)
│   TESTING.md          commands, layers, scenario matrix
│   RELEASE.md          environments, CI, deploy, backups, monitoring
├─ mobile/              Expo React Native app (Android + iOS), API client only  → mobile/
│   PLAN.md  ARCHITECTURE.md  STATUS.md  PENDING.md  BACKLOG.md  TESTING.md  RELEASE.md
└─ shared/              what both sides depend on
    ARCHITECTURE.md     system context, hard rules, realtime, security posture, debts
    API-CONTRACT.md     REST conventions, endpoint catalogue, planned changes
    DATA-MODEL.md       entities, invariants
    MASTER-PLAN.md      phases P0–P10, gates, critical path (cross-side order)
    MILESTONES-OVERVIEW.md   commercial milestones and the M2 package overview
    QUALITY-AND-TEST-PLAN.md Definition of Done, test pyramid, release gates, security/failure lists
    RISKS-AND-DECISIONS.md   owner inputs (OI), risks (R), decisions (D)
    WORKING-AGREEMENT.md     how we work, slice template, update rhythm
```

Mobile UI rules: [mobile/DESIGN-SYSTEM.md](mobile/DESIGN-SYSTEM.md).

Start with [portal/PLAN.md](portal/PLAN.md) or [mobile/PLAN.md](mobile/PLAN.md), then that side's PENDING.md for what to do next.

## Source of truth, in order of authority

1. The original supplied PRD (DOCX) in the Legal SaaS Platform workspace. Its metadata says v2.2, its visible title says v2.1; do not silently resolve that.
2. `docs/prd/*` derived understanding and `PRD-REFERENCE.txt`.
3. ADRs in `docs/architecture/` (ADR-004 places admin, website, packages and storage under `portal/`).
4. This plan set.
5. `docs/development/STATUS.md` for what is actually implemented and verified.

## Standing rules

- A plan, a mock or a passing simulated test is not completed software and not acceptance.
- Owner policies, prices, template inventory, provider capabilities and approvals that the PRD leaves open **must not be invented**; they are listed in [shared/RISKS-AND-DECISIONS.md](shared/RISKS-AND-DECISIONS.md) and block what depends on them.
- Missing provider configuration is not permission to bypass verification.
- Never overwrite ignored `.env`/`.env.testing`; never run test migrations against the development or production database.
- Status vocabulary (one for all files): `Not started`, `In progress`, `Built`, `Verified (automated)`, `Verified (device)`, `Accepted (client)`, `Blocked (owner)`, `Deferred (decision)`. Only the client can move something to `Accepted`.

## Keeping the plan alive (mandatory)

The plan must change **in the same commit** as the work it describes.

| When this happens | Update |
| --- | --- |
| A slice changes state | Its row in that side's `BACKLOG.md`, then `STATUS.md`, then remove or add the line in `PENDING.md` |
| A milestone's scope, acceptance or exit checklist changes | That milestone in `PLAN.md` (and `shared/MILESTONES-OVERVIEW.md` if the commercial view changes) |
| A screen, endpoint, table or module is added | `ARCHITECTURE.md` / `PACKAGES-AND-MODULES.md` of that side; `shared/API-CONTRACT.md` or `shared/DATA-MODEL.md` for shared contracts |
| A test suite, command or device result changes | That side's `TESTING.md` and the snapshot in `STATUS.md` |
| A decision is made, an owner input arrives, a risk changes | One line in `shared/RISKS-AND-DECISIONS.md`; an ADR if it changes architecture |
| A deployment, CI or store step changes | That side's `RELEASE.md` |
| A phase gate is reached | Re-baseline dates in `shared/MASTER-PLAN.md` |

Every edited file gets its "Updated"/"Last reviewed" date refreshed. If something is unverified, say so rather than leaving a stale "done".
