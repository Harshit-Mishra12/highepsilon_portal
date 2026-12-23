@extends('platform::layout')
@section('content')
<div class="card">
  <p class="section-kicker">Legal</p>
  <h2>Privacy Policy</h2>
  <p class="muted">Effective date: 23 December 2026 · HighEpsilon (<a href="https://highepsilon.com">https://highepsilon.com</a>)</p>
  <p>HighEpsilon provides a private practice-management workspace for Indian lawyers, law firms, practice staff, and clients. This Privacy Policy explains what information we collect, how we use and protect it, and the choices available to you.</p>
</div>

<div class="card">
  <h3>1. Information We Collect</h3>
  <ul>
    <li><strong>Account &amp; Profile Details:</strong> Name, email address, mobile number, account role (lawyer, client, or practice staff), and sign-in security settings.</li>
    <li><strong>Lawyer Verification Credentials:</strong> Bar Council enrolment details and supporting documents submitted for professional review.</li>
    <li><strong>Workspace &amp; Matter Records:</strong> Cases, hearing dates, drafts, signatures, uploaded files, notes, and messages you create or share within the platform.</li>
    <li><strong>Technical &amp; Audit Data:</strong> Session tokens, IP/request metadata needed for security, and an immutable audit trail of key account and workspace actions.</li>
  </ul>
</div>

<div class="card">
  <h3>2. How We Use Information</h3>
  <ul>
    <li>To provide, maintain, and secure the Lawyer, Client, and Admin portals.</li>
    <li>To verify email addresses, review lawyer credentials, and enforce role-based access controls.</li>
    <li>To scan uploaded files for malware before making them available for download.</li>
    <li>To send essential account, hearing, and workspace notifications and respond to support requests.</li>
  </ul>
</div>

<div class="card">
  <h3>3. Private by Design &amp; Controlled Sharing</h3>
  <p>Your workspace records are private by default. Case updates, drafts, and files are shared with clients or practice team members only when you explicitly choose to share or assign them. Practice staff only see matters assigned to them, never your private notes or fee records unless permitted. We do not sell your personal data.</p>
</div>

<div class="card">
  <h3>4. Storage, Security &amp; Account Deletion</h3>
  <p>Uploaded credentials and matter files are stored outside public web roots and scanned prior to access. You may request deletion of your account at any time through <a href="/account">Account settings</a> (when signed in) or via the <a href="/account-deletion">Account deletion request page</a>.</p>
</div>

<div class="card">
  <h3>5. Contact &amp; Updates</h3>
  <p>If you have questions about this Privacy Policy or your data, please reach out through <a href="/support">Support</a>. We may update this policy from time to time and will post the revised version at <a href="/privacy">/privacy</a>.</p>
</div>
@endsection
