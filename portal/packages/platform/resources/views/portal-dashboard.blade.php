@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
@php($u = auth()->user())
<div class="dash-head">
  <div>
    <h2>Hello, {{ $u->name }}</h2>
    <p class="dash-sub"><span class="id-pill">{{ $u->public_id ?? 'Identity issued after email verification' }}</span></p>
  </div>
  @if($u->email_verified_at && $u->account_status === 'active')
  <div class="dash-quick">
    @if($u->account_type === 'client')
      <a class="button secondary small" href="/lawyers"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 4a7 7 0 1 0 0 14a7 7 0 0 0 0-14zM20 20l-4.2-4.2"/></svg><span>Find a lawyer</span></a>
      <a class="button secondary small" href="/shared-with-me"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 13l2-8h12l2 8v7H4zM4 13h5l1 2h4l1-2h5"/></svg><span>Shared with me</span></a>
      <a class="button secondary small" href="/messages"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg><span>Messages</span></a>
    @else
      <a class="button secondary small" href="/practices"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8h18v12H3zM8 8V5h8v3M3 13h18"/></svg><span>Practices</span></a>
      @if($u->account_type === 'lawyer')
        <a class="button secondary small" href="/availability"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h14v18H5zM9 12l2 2 4-4"/></svg><span>Availability</span></a>
        <a class="button secondary small" href="/profile"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18v14H3zM8 11a2 2 0 1 0 0-4a2 2 0 0 0 0 4zM5 16a3 3 0 0 1 6 0M14 9h4M14 13h4"/></svg><span>Public profile</span></a>
      @endif
      <a class="button secondary small" href="/messages"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/></svg><span>Messages</span></a>
    @endif
  </div>
  @endif
</div>

<div class="status-grid compact-tiles">
  <article><span>ACCOUNT</span><strong>{{ $u->account_status }}</strong></article>
  <article><span>EMAIL</span><strong>{{ $u->email_verified_at ? 'Verified' : 'Awaiting verification' }}</strong></article>
  @if($u->account_type === 'lawyer')
    <article><span>PROFESSIONAL REVIEW</span><strong>{{ str_replace('_',' ', $application->status ?? 'Not submitted') }}</strong></article>
    <article><span>PUBLIC PROFILE</span><strong>{{ $profile?->published ? 'Published' : str_replace('_',' ', $profile->status ?? 'Not started') }}</strong></article>
  @endif
</div>

@if(($onboarding ?? null) && (($onboarding['done'] ?? 0) < ($onboarding['total'] ?? 0) || ! ($onboarding['visible'] ?? true)))@include('platform::partials.onboarding')@endif

@if(!$u->email_verified_at)
  <section class="card compact-card"><h3>Verify your email</h3><p>Open the email to activate your basic account. Your mobile number is not verified by that link.</p><form method="post" action="/verification/resend" class="actions">@csrf<button class="small">Resend verification</button><a href="/dashboard">Refresh status</a></form></section>
@elseif($u->account_status !== 'active')
  <div class="notice">Protected actions are unavailable in your current account state.</div>
@elseif($u->account_type === 'client')
  <div class="status-grid compact-tiles">
    <article><span>PRACTICE LINKS TO CONFIRM</span><strong>{{ $client['links'] }}</strong></article>
    <article><span>SHARED UPDATES</span><strong>{{ $client['updates'] }}</strong></article>
    <article><span>SHARED FILES</span><strong>{{ $client['files'] }}</strong></article>
    <article><span>DOCUMENTS TO CONFIRM</span><strong>{{ $client['confirmations'] }}</strong></article>
  </div>
  <div class="dash-grid">
    <section class="card compact-card">
      <div class="card-head"><h3>Hearings (next 3 days)</h3><a class="card-link" href="/hearings">View all hearings →</a></div>
      @forelse(($recentHearings ?? collect()) as $h)
        <div class="dash-row">
          <span class="time-pill">{{ \Illuminate\Support\Carbon::parse($h->starts_at)->timezone($tz)->format('D d M, H:i') }} IST</span>
          <div class="dash-row-body"><strong>{{ $h->title }}</strong> · {{ $h->reference }}<small>{{ $h->court }}@if($h->venue) · {{ $h->venue }}@endif</small></div>
        </div>
      @empty
        <p class="muted" style="margin:4px 0 0">No hearings in the next 3 days.</p>
      @endforelse
    </section>
    @if(($meetings ?? collect())->isNotEmpty())
      <section class="card compact-card">
        <div class="card-head"><h3>Your next calls</h3><a class="card-link" href="/bookings">All bookings →</a></div>
        @foreach($meetings as $m)
          <div class="dash-row-stack">
            <p class="hearing-compact"><strong>{{ \Illuminate\Support\Carbon::parse($m->starts_at, 'UTC')->timezone($tz)->format('D d M H:i') }} IST</strong> · {{ ucfirst($m->mode) }} · {{ $m->with_name }}</p>
            @include('platform::partials.meet-link', ['url' => $m->meet_url, 'with' => $m->with_name])
          </div>
        @endforeach
      </section>
    @else
      <section class="card compact-card">
        <div class="card-head"><h3>Quick links</h3></div>
        <div class="quick-list">
          <a href="/shared-with-me">Practice links, shared updates and documents to confirm →</a>
          <a href="/files">My files and submissions →</a>
          <a href="/bookings">My consultations &amp; bookings →</a>
          <a href="/support">Support desk →</a>
        </div>
      </section>
    @endif
  </div>
@else
  @if($u->account_type === 'lawyer')<div class="notice compact-notice">Professional actions require approved credentials, active practice membership and a verified eligible plan.</div>@endif
  <div class="dash-grid">
    <section class="card compact-card" id="hearings">
      <div class="card-head"><h3>Hearings (next 3 days)</h3><a class="card-link" href="/hearings">View all hearings →</a></div>
      @forelse(($recentHearings ?? collect()) as $h)
        <div class="dash-row">
          <span class="time-pill">{{ \Illuminate\Support\Carbon::parse($h->starts_at)->timezone($tz)->format('D d M, H:i') }} IST</span>
          <div class="dash-row-body"><a href="/practices/{{ $h->practice_id }}/cases/{{ $h->legal_case_id }}">{{ $h->title }} · {{ $h->reference }}</a><small>{{ $h->court }}@if($h->venue) · {{ $h->venue }}@endif</small></div>
        </div>
      @empty
        <p class="muted" style="margin:4px 0 0">No hearings in the next 3 days.</p>
      @endforelse
    </section>
    @if(($meetings ?? collect())->isNotEmpty())
      <section class="card compact-card">
        <div class="card-head"><h3>Your next calls</h3><a class="card-link" href="/bookings">All bookings →</a></div>
        @foreach($meetings as $m)
          <div class="dash-row-stack">
            <p class="hearing-compact"><strong>{{ \Illuminate\Support\Carbon::parse($m->starts_at, 'UTC')->timezone($tz)->format('D d M H:i') }} IST</strong> · {{ ucfirst($m->mode) }} · {{ $m->with_name }}</p>
            @include('platform::partials.meet-link', ['url' => $m->meet_url, 'with' => $m->with_name])
          </div>
        @endforeach
      </section>
    @else
      <section class="card compact-card">
        <div class="card-head"><h3>Practice workspace</h3><a class="card-link" href="/practices">Open practices →</a></div>
        <div class="quick-list">
          <a href="/practices">Cases, clients and team →</a>
          @if($u->account_type === 'lawyer')<a href="/availability">Manage consultation availability →</a><a href="/bookings">Consultation desk →</a><a href="/signatures">Signature images →</a>@endif
          <a href="/files">My files →</a>
          <a href="/support">Support →</a>
        </div>
      </section>
    @endif
  </div>

  @foreach($practices as $row)
    <section class="card compact-card">
      <div class="card-head">
        <div><h3><a href="/practices/{{ $row['id'] }}">{{ $row['name'] }}</a></h3><p class="muted" style="margin:0">{{ str_replace('_',' ',$row['role']) }} · {{ $row['plan'] }}</p></div>
        <a class="card-link" href="/practices/{{ $row['id'] }}/cases">Cases →</a>
      </div>
      <div class="status-grid compact-tiles">
        <article><span>TODAY</span><strong>{{ $row['today']->count() }}</strong></article>
        <article><span>HEARINGS (7 DAYS)</span><strong>{{ $row['hearings']->count() }}</strong></article>
        <article><span>MY OPEN TASKS</span><strong>{{ $row['tasks']->count() }}</strong></article>
        <article><span>CLIENT REQUESTS (30 DAYS)</span><strong>{{ $row['requests'] }}</strong></article>
        @if(!is_null($row['outstanding']))<article><span>OUTSTANDING MANUAL FEES</span><strong>INR {{ \HighEpsilon\Platform\Support\Money::format($row['outstanding']) }}</strong></article>@endif
      </div>
      @foreach($row['today'] as $event)<p class="hearing-compact">Today {{ \Illuminate\Support\Carbon::parse($event->starts_at)->timezone($tz)->format('H:i') }} IST · {{ $event->type }} · {{ $event->title }} ({{ $event->reference }})</p>@endforeach
      @foreach($row['tasks'] as $task)<p class="hearing-compact">Task due {{ \Illuminate\Support\Carbon::parse($task->deadline)->timezone($tz)->format('d M H:i') }} IST · {{ $task->title }}</p>@endforeach
    </section>
  @endforeach

  @if($u->account_type === 'lawyer')
    @if($application?->review_reason)<section class="card compact-card"><h3>Review feedback</h3><p>{{ $application->review_reason }}</p><small>Application {{ $application->reference }}</small></section>@endif
    @if(!$application || $application->status === 'more_information')
      <section class="card compact-card" id="professional-details"><h3>Professional details</h3>
      @if($application?->status === 'more_information')<p><strong>Admin asked for more information.</strong> Add any new document under Supporting credentials first, then check these details and press Resubmit. Your application is not reviewed again until you do.</p>@endif
      <form method="post" action="/lawyer/application" class="compact-form">@csrf
        <div class="grid-2">@foreach(['bar_council'=>'Bar Council','enrolment_number'=>'Enrolment number','practice_name'=>'Practice / firm name','city'=>'City'] as $field=>$label)<label>{{ $label }}<input name="{{ $field }}" required maxlength="255" value="{{ old($field, $application?->$field) }}"></label>@endforeach</div>
        <div class="actions"><button>{{ $application ? 'Resubmit to Admin' : 'Submit professional details' }} →</button></div>
      </form></section>
    @endif
    @if($application)
      <section class="card compact-card" id="credentials">
        <div class="card-head"><h3>Supporting credentials</h3><a class="card-link" href="/dashboard">Refresh scan status</a></div>
        <p class="muted">PDF, JPEG or PNG. Development limit: {{ config('credentials.max_kilobytes') }} KB. Files must pass scanning before review.</p>
        @foreach($files as $file)<p class="hearing-compact">{{ $file->original_name }} · revision {{ $file->revision }} · <span class="badge">{{ str_replace('_',' ',$file->scan_status) }}</span> @if($file->scan_status === 'clean')<a href="/credentials/{{ $file->id }}/download">Download</a>@endif</p>@endforeach
        @if(in_array($application->status,['submitted','more_information']))
          <form method="post" action="/lawyer/credentials" enctype="multipart/form-data" class="compact-form">@csrf<div class="grid-2"><label>Credential file<input type="file" name="credential" required accept=".pdf,.jpg,.jpeg,.png"></label><div class="filter-actions"><button class="small">Upload for safety scan →</button></div></div></form>
        @endif
      </section>
    @endif
  @endif
@endif
@endsection
