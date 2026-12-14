# HighEpsilon — plan and seat scenarios (Chambers and Firm)

Manual walkthroughs for practices with more than one lawyer. Solo is covered in [TEST-SCENARIOS.md](TEST-SCENARIOS.md). Payments are simulated, so no money moves.

Works on the live site (https://highepsilon.com, admin https://admin.highepsilon.com) and locally (http://127.0.0.1:8080, admin http://127.0.0.1:8082). Paths below are added to whichever address you use.

## Plans used

| Plan | Price | With 18% simulated tax | Lawyer seats |
|---|---|---|---|
| Chambers | ₹2,499 per month | ₹2,948.82 | 3 |
| Firm | ₹24,999 per year | ₹29,498.82 | 10 |

Prices and seats were confirmed by the owner on 14 December 2026. If Admin publishes new ones, the amounts above change too.

Only lawyers use a seat (firm administrator, senior lawyer, junior lawyer). Clerks and accountants are free.

## Accounts

| Name in the steps | Account | Note |
|---|---|---|
| Owner | **New.** Register as a lawyer with your own email, such as `yourname+owner@gmail.com` | Verify the email, submit credentials, then Admin approves |
| Trainee | **New.** `yourname+trainee@gmail.com` | Verify and submit credentials, but Admin does **not** approve yet |
| Accountant | **New email, not registered.** `yourname+accounts@gmail.com` | Created from the invitation email |
| Senior | `imran.khan@advocates.example.test` | Existing sample account |
| Junior | `pooja.singh@advocates.example.test` | Existing sample account |
| Extra | `sanjay.gupta@advocates.example.test` | Existing sample account |
| Clerk | `sandeep.awasthi@advocates.example.test` | Existing sample account |
| Admin | your admin login | |

Passwords for the sample accounts are in `docs/testing/CREDENTIALS.local.md`. Sample accounts cannot receive email: they accept invitations from **My practices** (`/practices`) after signing in.

## Scenario A — Buying Chambers

| No. | Who | Steps | Expected result |
|---|---|---|---|
| A1 | Owner | `/practices` → **Create an independent practice**, name `Test Chambers`. | Practice opens with "No current entitlement". |
| A2 | Owner | **Team & seats** → invite Senior as senior lawyer. | Refused: the practice needs an active plan. |
| A3 | Owner | **Plan & billing** → Chambers → **Pay for this plan**. | Checkout shows ₹2,948.82. |
| A4 | Owner | Click **Simulate failed payment**. | Payment is marked failed. Still no plan. |
| A5 | Owner | Buy Chambers again and click **Pay**. | Status Active, 3 seats, expires in one month. |
| A6 | Admin | Open **Transactions** and **Audit**. | One failed and one paid order. |

## Scenario B — Filling the seats

| No. | Who | Steps | Expected result |
|---|---|---|---|
| B1 | Owner | **Team & seats** → invite Senior (senior lawyer). | Used 1, Reserved 1. |
| B2 | Owner | Invite Trainee (junior lawyer). | Used 1, Reserved 2. |
| B3 | Owner | Invite Extra (junior lawyer). | Refused: "No lawyer seats available." |
| B4 | Owner | Invite Clerk (clerk). | Accepted. Seat numbers do not change. |
| B5 | Owner | Invite Senior a second time. | Refused: already pending. |
| B6 | Owner | **Plan & billing**, look at Solo. | Button says **Not enough seats**. |
| B7 | Senior | `/practices` → **Accept eligible invitation**. | Test Chambers appears in My practices. |
| B8 | Clerk | Same as B7. | Same. |
| B9 | Trainee | Same as B7. | Not added. Invitation shows "awaiting_approval" and keeps its seat. |
| B10 | Admin | Approve the Trainee's credentials. | Approved. |
| B11 | Trainee | Accept the invitation again. | Trainee is now a member. Used 3, Reserved 0. |
| B12 | Owner | Invite Accountant (accountant), tick fee-record access. | Accepted. No seat used. |
| B13 | Accountant | Open the link in the email, create the account, verify it, sign in, accept. | Accountant is a member. |

## Scenario C — What each role can see

Setup, as Owner: **Clients** → add `Test Client` → **Cases** → create case `TC-001`.

| No. | Who | Steps | Expected result |
|---|---|---|---|
| C1 | Senior, Trainee, Clerk | Open **Cases**. | TC-001 is not listed. |
| C2 | Owner | Open TC-001 → **Assign to case** for Senior. | Senior gets a notification and can open the case. |
| C3 | Senior | Open TC-001 → assign Trainee and Clerk. | Both can open it. |
| C4 | Trainee | Try to assign or remove someone, or add a task. | Not allowed. |
| C5 | Senior | Open the fee records for TC-001. | Allowed. |
| C6 | Trainee, Clerk | Open the fee records. | Not allowed. |
| C7 | Trainee | Open **Drafts**. | Allowed. |
| C8 | Clerk | Open the practice menu. | No **Drafts** tab. |
| C9 | Senior, Trainee, Clerk | Open the practice menu. | No **Team & seats** or **Plan & billing**. |
| C10 | Senior | Open **Cases**. | No **Create case** (firm administrator only). |
| C11 | Owner | **Team chat** → **New group** with Senior as a member → send a message. | Senior sees it. Trainee does not see the group. |

## Scenario D — Removing and replacing a lawyer

| No. | Who | Steps | Expected result |
|---|---|---|---|
| D1 | Owner | **Team & seats** → **Deactivate member** on the Trainee. | Used 2. |
| D2 | Trainee | Refresh TC-001. | Can no longer open it. |
| D3 | Owner | Invite Extra (junior lawyer). | Accepted: the seat is free again. |
| D4 | Owner | **Reactivate member** on the Trainee. | Refused: no lawyer seat available. |
| D5 | Owner | **Cancel invitation** for Extra, then reactivate the Trainee. | Reactivated. The Trainee must be assigned to TC-001 again. |

## Scenario E — Upgrading to Firm

| No. | Who | Steps | Expected result |
|---|---|---|---|
| E1 | Owner | **Plan & billing** → Firm → **Pay**. | Checkout shows ₹29,498.82. 10 seats. End date is the old date plus one year. |
| E2 | Owner | Invite Extra and let them accept. | Used 4. |
| E3 | Owner | Look at Chambers in **Plan & billing**. | **Not enough seats** (4 lawyers, 3 seats). |
| E4 | Owner | Deactivate Extra, then buy Chambers. | Payment succeeds. See the open decision below. |
| E5 | Owner | Buy Chambers once more. | Renewal: one more month is added. |
| E6 | Admin | Open **Practices** and **Plans** → withdraw Chambers. | Chambers leaves `/plans`; Test Chambers keeps its term. Offer it again afterwards. |

**Cleanup:** deactivate the sample accounts in Test Chambers when you finish.

## Open decision: downgrades and upgrades part-way through a term

At E4 the seats drop from 10 to 3 **at once**, and the month bought is added **after** the Firm end date. The year of 10 seats already paid for is lost. In the other direction, an upgrade raises the seats for all the time already remaining. There is no pro-rata charge or refund. This must be decided before real money is taken.

## Not testable by hand

Plan expiry cannot be forced from the screens. It is covered by `portal/admin/tests/Feature/ChambersFirmScenariosTest.php`, along with the seat limits and role access above:

```powershell
cd portal/admin; php artisan test --filter=ChambersFirmScenariosTest
```
