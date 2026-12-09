@extends('platform::layout')
@section('shell','landing')
@section('content')
<section class="hero">
  <div class="wrap hero-grid">
    <div>
      <p class="kicker">Practice management for Indian lawyers and their clients</p>
      <h1>Legal work,<br><em>thoughtfully organised.</em></h1>
      <p class="lead">One private workspace for your cases, hearings, drafts, documents and client conversations, with every record shared only by your choice.</p>
      <div class="cta">
        <a class="button large" href="/register/lawyer">Register as a lawyer</a>
        <a class="button large ghost" href="/register/client">I am a client</a>
      </div>
      <p class="fineprint">Free basic account · Lawyer credentials are reviewed before professional features open</p>
    </div>
    <div class="hero-panel" aria-hidden="true">
      <div class="mock-head"><span></span><span></span><span></span></div>
      <div class="mock-body">
        <p class="mock-label">Upcoming</p>
        <div class="mock-row"><strong>21 Dec</strong><span>First hearing · Civil Judge, Lucknow</span></div>
        <div class="mock-row"><strong>23 Dec</strong><span>Client meeting · Draft review</span></div>
        <div class="mock-row"><strong>04 Jan</strong><span>Arguments · District Court</span></div>
        <p class="mock-label">Drafts</p>
        <div class="mock-row"><strong>Rev 3</strong><span>Sale deed · हिन्दी / English</span></div>
        <div class="mock-row"><strong>Signed</strong><span>Rent agreement · final PDF</span></div>
      </div>
    </div>
  </div>
</section>

<section class="band">
  <div class="wrap">
    <p class="section-kicker">What the workspace covers</p>
    <h2 class="section-title">Everything a practice handles, in one place</h2>
    <div class="feature-grid">
      <article><span class="feature-icon">§</span><h3>Cases and hearings</h3><p>Case records, parties, next dates and a calendar of hearings and meetings, with reminders for the people assigned.</p></article>
      <article><span class="feature-icon">¶</span><h3>Drafting</h3><p>Prepare deeds and documents from formats in Hindi and English, keep every revision, and produce a final PDF.</p></article>
      <article><span class="feature-icon">✓</span><h3>Signatures</h3><p>Place your signature on a draft, preview the stamped page, and issue a final copy that never changes after download.</p></article>
      <article><span class="feature-icon">⌂</span><h3>Secure files</h3><p>Uploads are scanned before anyone can open them, and stay private until you share a specific file.</p></article>
      <article><span class="feature-icon">✉</span><h3>Client portal</h3><p>Share selected updates and files with a confirmed client, and talk in one conversation instead of scattered messages.</p></article>
      <article><span class="feature-icon">⚖</span><h3>Your team</h3><p>Invite associates and clerks with roles. Each person sees only the cases they are assigned, never your private notes or fees.</p></article>
    </div>
  </div>
</section>

<section class="band alt">
  <div class="wrap two-col">
    <div>
      <p class="section-kicker">For lawyers and law firms</p>
      <h2 class="section-title">From registration to your first case</h2>
      <ol class="steps">
        <li><strong>Create your account</strong><span>Your name, mobile number and email address.</span></li>
        <li><strong>Verify your email</strong><span>This activates your basic account.</span></li>
        <li><strong>Submit your credentials</strong><span>Your enrolment details are reviewed by our team.</span></li>
        <li><strong>Open your practice</strong><span>Add clients and cases, and invite your team.</span></li>
      </ol>
      <a class="button" href="/register/lawyer">Start as a lawyer</a>
    </div>
    <div>
      <p class="section-kicker">For clients</p>
      <h2 class="section-title">Know where your matter stands</h2>
      <p class="muted">Create a free account, find a lawyer, and receive the updates, files and documents your lawyer chooses to share with you. Review a draft and confirm it from your own portal.</p>
      <ul class="checks"><li>Private by default</li><li>Updates shared by your lawyer</li><li>Documents ready to download</li></ul>
      <div class="cta"><a class="button ghost" href="/register/client">Create a client account</a><a class="text-link" href="/lawyers">Find a lawyer →</a></div>
    </div>
  </div>
</section>

<section class="band closing">
  <div class="wrap closing-inner">
    <h2>Private by design. Permission by purpose.</h2>
    <p>Nothing in your workspace is visible to anyone else until you decide it should be.</p>
    <a class="button large light" href="/register/lawyer">Create your account</a>
  </div>
</section>
@endsection
