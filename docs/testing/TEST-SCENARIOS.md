# HighEpsilon — manual test scenarios

Reusable end-to-end walkthroughs for the **local** setup. All people and records are synthetic, and every payment is simulated (no money moves).

| Sr. No. | Scenario | Lawyer / firm | Client | Covers | Status |
|---|---|---|---|---|---|
| 1 | [Land boundary application](#scenario-1--land-boundary-application) | Adv. Anita Verma, Verma Law Chambers | Rajesh Kumar | Page rate, firm plan, PDF payment, file sharing | Run in browser on 10 Dec 2026 |
| 2 | [Security deposit not returned](#scenario-2--security-deposit-not-returned) | Adv. Imran Khan, Khan Legal Services | Neha Agarwal | Consultation booking, plan renewal, client link, case, PDF payment | Run in browser on 10 Dec 2026: all steps passed |

Chambers and Firm (several lawyers, seats, roles, upgrades): [TEST-SCENARIOS-PLANS.md](TEST-SCENARIOS-PLANS.md).

## Before you start

| What | Address |
|---|---|
| Admin panel | http://127.0.0.1:8082 |
| Lawyer and client website | http://127.0.0.1:8080 |

- Logins are in `docs/testing/CREDENTIALS.local.md` (kept out of git).
- Use a normal window for the lawyer and an incognito window for the client.
- `SIMULATOR_AUTOPAY` must be `false` in `portal/admin/.env`, otherwise the checkout page and payment window are skipped.

### How every payment looks

1. Checkout page shows the amount and tax. Choose **UPI**, **Debit / credit card** or **Net banking**.
2. Click **Pay**.
3. A window shows: connecting to the gateway → processing → confirming with the bank.
4. **Payment successful**, with a reference number and a button to continue.

To test a failure, click **Simulate failed payment** instead.

---

## Scenario 1 — Land boundary application

**Story:** Rajesh's neighbour built a wall on his land. His lawyer, Anita, prepares an application to the Tehsildar asking for the boundary to be measured, pays the per-page fee and sends him the PDF.

| Role | Login email |
|---|---|
| Admin | `admin@om-epsilon.test` |
| Lawyer | `anita.verma@advocates.example.test` |
| Client | `rajesh.kumar@mail.example.test` |

Case: **DEMO-100, Property boundary dispute** (already exists).

| Sr. No. | Who | Steps | Expected result |
|---|---|---|---|
| 1.1 | Admin | Open **Page rates**. Category **Applications**, rate **20**, click **Save a new rate version**. | New rate version is listed. |
| 1.2 | Anita | Open http://127.0.0.1:8080/practices/2/billing. Only if no plan is active: buy **Chambers** and click **Pay**. | Firm plan is active. |
| 1.3 | Anita | Open http://127.0.0.1:8080/practices/2/drafts/create. Type **Application**, format **SYNTHETIC SAMPLE — Application to district office**, case **DEMO-100**, title `Boundary request - Rajesh`. Click **Create draft**. | Draft opens. |
| 1.4 | Anita | Fill in the details from the table below and click **Save as new revision**. | A new revision is saved. |
| 1.5 | Anita | Click **Check page count**. | Shows **1** page. |
| 1.6 | Anita | Go back to the draft and click **Produce final PDF**. | Checkout shows ₹20 + ₹3.60 tax = **₹23.60**. |
| 1.7 | Anita | Click **Pay**, then **Back to your document**. | Payment successful. |
| 1.8 | Anita | Click **Produce final PDF** again, then **Add to case files** under **Final outputs**. | PDF is in the case files. |
| 1.9 | Anita | Open http://127.0.0.1:8080/practices/2/cases/2. Under **Case files**, tick **Share only this file with Rajesh Kumar** and click **Share file with Client**. | File shows as shared. |
| 1.10 | Rajesh | Open http://127.0.0.1:8080/files. Under **Shared With Me**, click **Preview** or **Download**. | The PDF opens. |
| 1.11 | Admin | Open **Transactions**. | A **Document export** of ₹23.60 paid by Anita. |
| 1.12 | Admin | Open **Audit** and filter "Action starts with" = `document.exported`. | Shows who made the PDF and when. |

**Details for step 1.4**

| Field | Value |
|---|---|
| Addressed to (office) | The Tehsildar, Sadar, Lucknow |
| Applicant name | Rajesh Kumar |
| Applicant address | 12 Gandhi Nagar, Lucknow |
| Subject | Request for measurement of land boundary |
| Request | My neighbour has built a wall on my land. Please measure the boundary. |
| Language note | English (do not leave empty) |
| Date | Today |

**Running it again:** create a new draft (step 1.3). A revision that is already paid for is not charged again.

---

## Scenario 2 — Security deposit not returned

**Story:** Neha's landlord will not return her deposit. She books a consultation with Imran. Imran's firm plan has expired, so he renews it, takes her case and prepares an application for her. This goes through **all three payments**.

| Role | Login email |
|---|---|
| Client | `neha.agarwal@mail.example.test` |
| Lawyer | `imran.khan@advocates.example.test` |
| Admin | `admin@om-epsilon.test` |

Neha's Client ID: `CLI-01M9A7Z6PC76QN2SBQ7DW8J2P6`

| Sr. No. | Who | Steps | Expected result |
|---|---|---|---|
| 2.1 | Neha | Open http://127.0.0.1:8080/lawyers/LAW-01M9A7Z3KTAMR4YX5M5K20P918, pick a time and click **Book and pay**. | Checkout opens. |
| 2.2 | Neha | Click **Pay**, then **View my bookings**. | **Payment 1** succeeds; consultation is confirmed. |
| 2.3 | Imran | Open http://127.0.0.1:8080/practices/5/billing and choose **Solo**. | Checkout shows **₹1,178.82**. |
| 2.4 | Imran | Click **Pay**, then **View your plan**. | **Payment 2** succeeds; plan is active. |
| 2.5 | Imran | Open http://127.0.0.1:8080/practices/5/clients. Client name `Neha Agarwal`, click **Add client record**. | Client record is created. |
| 2.6 | Imran | Paste Neha's Client ID into **Verified Client ID**, tick the box, click **Request portal link**. | Link is requested. |
| 2.7 | Neha | Open http://127.0.0.1:8080/shared-with-me and click **Confirm this practice link**. | Neha is linked to the firm. |
| 2.8 | Imran | Open http://127.0.0.1:8080/practices/5/cases, fill **Create case** from the first table below, click **Create case**. | Case opens. |
| 2.9 | Imran | Open http://127.0.0.1:8080/practices/5/drafts/create. Type **Application**, format **SYNTHETIC SAMPLE**, case **KLS-001**, title `Deposit refund application`. Click **Create draft**. | Draft opens. |
| 2.10 | Imran | Fill in the second table below, click **Save as new revision**, then **Produce final PDF**. | Checkout shows the per-page price plus 18% tax (₹29.50 for 1 page at ₹25). |
| 2.11 | Imran | Click **Pay**, then **Back to your document**. | **Payment 3** succeeds. |
| 2.12 | Imran | Click **Produce final PDF** again, then **Add to case files**. | PDF is in the case files. |
| 2.13 | Imran | Open the case, tick the share box on the PDF under **Case files**, click **Share file with Client**. | File shows as shared. |
| 2.14 | Neha | Open http://127.0.0.1:8080/files and open the PDF. | The PDF opens. |
| 2.15 | Admin | Check **Transactions**, **Practices** and **Audit**. | Three new payments; Khan Legal Services is **Active**; steps are recorded. |

**Case details for step 2.8**

| Field | Value |
|---|---|
| Client | Neha Agarwal |
| Reference | KLS-001 |
| Title | Security deposit not returned |
| Case type | Civil |
| Court | District Court, Lucknow |
| Parties | Neha Agarwal v. Ramesh Gupta |
| Status | active |

**Application details for step 2.10**

| Field | Value |
|---|---|
| Addressed to (office) | The Rent Authority, Lucknow |
| Applicant name | Neha Agarwal |
| Applicant address | 45 Indira Nagar, Lucknow |
| Subject | Refund of security deposit |
| Request | My landlord has not returned my deposit of Rs 50,000. Please direct them to refund it. |
| Language note | English |
| Date | Today |

**Running it again:** skip steps 2.3–2.7 once the plan is active and Neha is linked, and use a new case reference that is not taken yet (KLS-002 is used by a test run with Amit Tiwari, so continue from KLS-003). Step 2.1 needs an open time slot; if none is left, Imran can add one at http://127.0.0.1:8080/availability.
