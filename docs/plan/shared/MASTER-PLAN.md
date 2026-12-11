# 05 — Master Plan

Baseline: 9 December 2026. Durations are **working-day (wd) estimates for one engineer-plus-assistant pair**, used to order and size work. They are not promises. The PRD's conditional 58-working-day map ([full development plan](../../prd/HighEpsilon-full-development-plan.txt), section 19) assumes a larger team and early owner inputs; this plan is the re-baselined path from the actual state. Re-estimate at each gate.

## 1. Strategy

1. **Do first what nothing blocks**: version control, API contract, mobile completion, realtime, push scaffolding, parity, security tests.
2. **Build blocked work behind interfaces** (payments, calls, email, push) with simulated implementations, so the day an owner input arrives only an adapter and configuration change.
3. **Close each phase with a gate** that has evidence; do not start dependent phases on unproven foundations.
4. **Keep milestones honest**: commercial milestones depend on client acceptance, not on our internal status.
5. **Protect the verification reserve**: no phase borrows time from hardening, UAT or release.

## 2. Phase overview

```mermaid
gantt
  dateFormat  YYYY-MM-DD
  title Re-baselined path (relative; shift when inputs arrive)
  section Unblocked
  P0 Baseline and hygiene        :p0, 2026-12-10, 2d
  P1 API contract                :p1, after p0, 5d
  P2 Lawyer app completion       :p2, after p0, 8d
  P3 Realtime and push           :p3, after p1, 6d
  P4 Client parity               :p4, after p2, 6d
  section Owner-gated
  P5 Payments (ICICI)            :crit, p5, after p4, 12d
  P6 Calls (TURN)                :crit, p6, after p5, 8d
  section Operate
  P7 Admin ops and templates     :p7, after p3, 8d
  P8 Hardening and security      :crit, p8, after p6, 8d
  P9 Release preparation         :crit, p9, after p8, 6d
  P10 UAT 14 calendar days       :crit, p10, after p9, 14d
```

(The chart is a sequence illustration, not a calendar commitment.)

## 3. Phases, scope, exit gates

| Phase | Scope (backlog IDs in [07](../portal/BACKLOG.md)) | Est. | Blocked by | Exit gate (evidence required) |
| --- | --- | --- | --- | --- |
| **P0 Baseline and hygiene** | BASE-01..05: first commit and branch policy (needs the user's go-ahead), remote CI run, secret scan, plan adoption | 2 wd | User decision on committing/remote | Repository has history; CI green on a clean checkout; no secrets tracked |
| **P1 API contract** | API-01..07 | 5 wd | — | OpenAPI validates; contract tests green; mobile on `resource` for the 12 screens |
| **P2 Lawyer app completion (M2)** | MOB-DEV, MOB-DICT, MOB-OFF-1..2, MOB-SIG, MOB-CHAT-ATT, MOB-GPS, MOB-PARITY, WEB-01..02 | 8 wd | Dev build needs EAS/local toolchain; native dictation needs samples | Parity matrix (M2-21) all green on emulator and one physical Android; offline conflict and restart tests pass on device |
| **P3 Realtime and push** | RT-01..03, PUSH-01..03, DM-01, DM-06 | 6 wd | Push provider account for live sends (build and test with a fake sender first) | Live Reverb soak test result; push token lifecycle tested; fallback polling proven |
| **P4 Client parity (M3 base)** | CLI-01..05 | 6 wd | Decision D-12 on one app vs two | Every Client journey in the PRD passes on web and mobile with evidence |
| **P5 Payments** | PAY-01, PAY-10..15, PAY-20..23, PAY-30, DM-03, DM-04 | 12 wd | **ICICI documentation, sandbox, capability confirmation; plan prices; booking/cancellation/refund/completion policies; tax and rounding rules** | Finance gate: verified provider path, idempotency, reconciliation, approved policies; live money stays disabled until written approval |
| **P6 Calls** | CALL-01..04, DM-02, OPS-08 | 8 wd | P5 (paid booking), TURN account | Two-device call proof over TURN; permission, network-change and failure states tested |
| **P7 Admin ops and templates** | ADM-01..05, TPL-01..02, OPS-02..04 | 8 wd | Reviewed UP format inventory; email account | Admin can run every exception path; templates imported with recorded legal review |
| **P8 Hardening and security** | SEC-01..06, OPS-05..07 | 8 wd | P5/P6 done for money and calls coverage | Restore drill passes; worker-failure tests pass; security checklist signed off internally; no open high or critical defects |
| **P9 Release preparation** | REL-01..06, DOC-01 | 6 wd | Apple and Google developer accounts, macOS/Xcode access, production host | Production-like staging deploy and rollback rehearsed; builds installable; store listings drafted |
| **P10 UAT and acceptance** | UAT-01..04 | 14 calendar days | Client availability | Written acceptance; blocker retests passed; handover pack delivered |

## 4. Critical path

`Owner inputs (ICICI, prices, policies, TURN, accounts) → P5 Payments → P6 Calls → P8 Hardening → P9 Release → P10 UAT`.

Everything else has float and should be done **while waiting**. The single most valuable management action is to chase the owner-blocked list in [10](RISKS-AND-DECISIONS.md) now.

## 5. What can start immediately (no external dependency)

| Order | Work | Why now |
| --- | --- | --- |
| 1 | BASE-01 version control baseline | The repo has no commits; nothing is reviewable or recoverable |
| 2 | API-01, API-03 (OpenAPI and contract tests) | Protects mobile from web changes; cheap |
| 3 | MOB-OFF-1/2, MOB-SIG, MOB-CHAT-ATT | Finish verification of already-built features |
| 4 | RT-01 live Reverb run | M2-16 is unproven live |
| 5 | SEC-01, SEC-02 (worker failure, restore) | Remaining M2-22 items |
| 6 | CLI-01 parity audit | Reveals M3 gaps early |

## 6. Re-planning triggers

Replan in writing (do not silently stretch) when: an owner input is more than five working days late; a gate fails twice; a provider changes capability; a store rejects a build; a defect of high severity is found in a "Verified" area; or scope is added. Record the decision in [10](RISKS-AND-DECISIONS.md).

## 7. Capacity assumptions

One engineer with an AI assistant. Work that needs a second pair of eyes (security review, financial invariants, legal review of templates, iOS builds on macOS) is scheduled at its gate and listed as an external dependency, not assumed free. If more capacity exists, parallelise P3/P4/P7 first; they are the least coupled.
