@extends('platform::layout')
@section('content')
<h2>System health</h2>
<p class="muted">Status of the services this platform depends on. Nothing here shows secrets, file contents or job payloads.</p>
<div class="notice {{ $overall === 'ok' ? 'success' : ($overall === 'fail' ? 'error' : '') }}">Overall: <strong>{{ ['ok' => 'All checks passed', 'warn' => 'Needs attention', 'fail' => 'Something is failing'][$overall] }}</strong></div>
@foreach($checks as $check)<article class="card"><h3>{{ $check['name'] }} <span class="badge">{{ strtoupper($check['status']) }}</span></h3><p>{{ $check['detail'] }}</p></article>@endforeach
<h3>Recent failed jobs</h3>
@forelse($failed as $job)<p>{{ \Illuminate\Support\Carbon::parse($job['failed_at'], 'UTC')->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST · {{ $job['job'] }} · queue {{ $job['queue'] }}</p>@empty<p class="hint">No failed jobs are recorded.</p>@endforelse
<h3>Dictation compatibility (last 30 days)</h3>
<p class="hint">Reports are anonymous: browser, platform, language and outcome only. No audio or transcript is ever sent.</p>
@forelse($dictation as $row)<p>{{ $row->outcome }} · {{ $row->language }}{{ $row->mode === 'hinglish' ? ' (Hinglish)' : '' }} · {{ $row->browser ?? 'unknown browser' }} on {{ $row->platform ?? 'unknown' }} · {{ $row->total }}</p>@empty<p class="hint">No dictation reports yet.</p>@endforelse
<p class="hint">Run <code>php artisan platform:health</code> for the same checks on the command line, and <code>php artisan platform:record-backup</code> after each backup.</p>
@endsection
