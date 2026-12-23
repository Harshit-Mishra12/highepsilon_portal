@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>Hello, {{ auth()->user()->name }}</h2><p class="muted">{{ auth()->user()->public_id ?? 'Identity issued after email verification' }}</p>
@if(($meetings ?? collect())->isNotEmpty())<section class="card"><h3>Your next calls</h3>
@foreach($meetings as $m)<p><strong>{{ \Illuminate\Support\Carbon::parse($m->starts_at, 'UTC')->timezone($tz)->format('D d M H:i') }} IST</strong> · {{ ucfirst($m->mode) }} · {{ $m->with_name }}</p>
@include('platform::partials.meet-link', ['url' => $m->meet_url, 'with' => $m->with_name])@endforeach
<p><a href="/bookings">All bookings →</a></p></section>@endif
<div class="status-grid"><article><span>ACCOUNT</span><strong>{{ auth()->user()->account_status }}</strong></article><article><span>EMAIL</span><strong>{{ auth()->user()->email_verified_at ? 'Verified' : 'Awaiting verification' }}</strong></article>@if(auth()->user()->account_type === 'lawyer')<article><span>PROFESSIONAL REVIEW</span><strong>{{ str_replace('_',' ', $application->status ?? 'Not submitted') }}</strong></article><article><span>PUBLIC PROFILE</span><strong>{{ $profile?->published ? 'Published' : str_replace('_',' ', $profile->status ?? 'Not started') }}</strong></article>@endif</div>
@if($onboarding ?? null)@include('platform::partials.onboarding')@endif
@if(!auth()->user()->email_verified_at)<div class="card"><h3>Verify your email</h3><p>Open the email to activate your basic account. Your mobile number is not verified by that link.</p><form method="post" action="/verification/resend">@csrf<button>Resend verification</button></form><a href="/dashboard">Refresh status</a></div>
@elseif(auth()->user()->account_status !== 'active')<div class="notice">Protected actions are unavailable in your current account state.</div>
@elseif(auth()->user()->account_type === 'client')
@if(($recentHearings ?? collect())->isNotEmpty())<section class="card compact-card"><h3>Hearings (next 3 days)</h3>
@foreach($recentHearings as $h)<p class="hearing-compact"><strong>{{ \Illuminate\Support\Carbon::parse($h->starts_at)->timezone($tz)->format('D d M, H:i') }} IST</strong> · {{ $h->title }} · {{ $h->reference }} ({{ $h->court }}@if($h->venue), {{ $h->venue }}@endif)</p>@endforeach
</section>@endif
<div class="status-grid"><article><span>PRACTICE LINKS TO CONFIRM</span><strong>{{ $client['links'] }}</strong></article><article><span>SHARED UPDATES</span><strong>{{ $client['updates'] }}</strong></article><article><span>SHARED FILES</span><strong>{{ $client['files'] }}</strong></article><article><span>DOCUMENTS TO CONFIRM</span><strong>{{ $client['confirmations'] }}</strong></article></div>
<div class="card"><h3>Your account</h3><p><a href="/shared-with-me">Practice links, shared updates and documents to confirm →</a></p><p><a href="/files">My files and submissions →</a></p><p><a href="/messages">Messages →</a></p><p><a href="/lawyers">Find a lawyer →</a></p><p><a href="/support">Support →</a></p></div>
@else
@if(auth()->user()->account_type === 'lawyer')<div class="notice">Professional actions require approved credentials, active practice membership and a verified eligible plan.</div>@endif
@if(($recentHearings ?? collect())->isNotEmpty() && ! request()->hasAny(['when', 'practice', 'q']))<section class="card compact-card"><h3>Hearings (next 3 days)</h3>
@foreach($recentHearings as $h)<p class="hearing-compact"><strong>{{ \Illuminate\Support\Carbon::parse($h->starts_at)->timezone($tz)->format('D d M, H:i') }} IST</strong> · <a href="/practices/{{ $h->practice_id }}/cases/{{ $h->legal_case_id }}">{{ $h->title }} · {{ $h->reference }}</a> · {{ $h->court }}@if($h->venue) ({{ $h->venue }})@endif</p>@endforeach
</section>@endif
@include('platform::partials.hearings')
@foreach($practices as $row)<section class="card"><h3><a href="/practices/{{ $row['id'] }}">{{ $row['name'] }}</a></h3><p class="muted">{{ str_replace('_',' ',$row['role']) }} · {{ $row['plan'] }}</p>
<div class="status-grid"><article><span>TODAY</span><strong>{{ $row['today']->count() }}</strong></article><article><span>HEARINGS (7 DAYS)</span><strong>{{ $row['hearings']->count() }}</strong></article><article><span>MY OPEN TASKS</span><strong>{{ $row['tasks']->count() }}</strong></article><article><span>CLIENT REQUESTS (30 DAYS)</span><strong>{{ $row['requests'] }}</strong></article>@if(!is_null($row['outstanding']))<article><span>OUTSTANDING MANUAL FEES</span><strong>INR {{ \HighEpsilon\Platform\Support\Money::format($row['outstanding']) }}</strong></article>@endif</div>
@foreach($row['today'] as $event)<p>Today {{ \Illuminate\Support\Carbon::parse($event->starts_at)->timezone($tz)->format('H:i') }} IST · {{ $event->type }} · {{ $event->title }} ({{ $event->reference }})</p>@endforeach
@foreach($row['tasks'] as $task)<p>Task due {{ \Illuminate\Support\Carbon::parse($task->deadline)->timezone($tz)->format('d M H:i') }} IST · {{ $task->title }}</p>@endforeach
</section>@endforeach
<div class="card"><h3>Practice workspace</h3><p><a href="/practices">Open practices, cases, clients and team →</a></p>@if(auth()->user()->account_type === 'lawyer')<p><a href="/profile">Public profile →</a> · <a href="/availability">Availability →</a> · <a href="/signatures">Signature images →</a></p>@endif<p><a href="/files">My files →</a> · <a href="/messages">Messages →</a> · <a href="/support">Support →</a></p></div>
@if(auth()->user()->account_type === 'lawyer')
@if($application?->review_reason)<div class="card"><h3>Review feedback</h3><p>{{ $application->review_reason }}</p><small>Application {{ $application->reference }}</small></div>@endif
@if(!$application || $application->status === 'more_information')<div class="card" id="professional-details"><h3>Professional details</h3>@if($application?->status === 'more_information')<p><strong>Admin asked for more information.</strong> Add any new document under Supporting credentials first, then check these details and press Resubmit. Your application is not reviewed again until you do.</p>@endif<form method="post" action="/lawyer/application">@csrf
@foreach(['bar_council'=>'Bar Council','enrolment_number'=>'Enrolment number','practice_name'=>'Practice / firm name','city'=>'City'] as $field=>$label)<label>{{ $label }}<input name="{{ $field }}" required maxlength="255" value="{{ old($field, $application?->$field) }}"></label>@endforeach<button>{{ $application ? 'Resubmit to Admin' : 'Submit professional details' }} →</button></form></div>@endif
@if($application)<div class="card" id="credentials"><h3>Supporting credentials</h3><p class="muted">PDF, JPEG or PNG. Development limit: {{ config('credentials.max_kilobytes') }} KB. Files must pass scanning before review.</p>@foreach($files as $file)<p>{{ $file->original_name }} · revision {{ $file->revision }} · {{ str_replace('_',' ',$file->scan_status) }} @if($file->scan_status === 'clean')<a href="/credentials/{{ $file->id }}/download">Download</a>@endif</p>@endforeach
@if(in_array($application->status,['submitted','more_information']))<form method="post" action="/lawyer/credentials" enctype="multipart/form-data">@csrf<label>Credential file<input type="file" name="credential" required accept=".pdf,.jpg,.jpeg,.png"></label><button>Upload for safety scan →</button></form>@endif<a href="/dashboard">Refresh scan status</a></div>@endif
@endif
@endif
@endsection
