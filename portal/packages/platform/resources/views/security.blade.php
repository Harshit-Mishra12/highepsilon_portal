@extends('platform::layout')
@section('content')
<h2>Sign-in security</h2>
<p class="muted">Protect your account with a second step and review the devices that are signed in.</p>
@php($tz = config('workspace.display_timezone'))
<section class="card"><h3>Two-step sign-in</h3>
@if($active)
<p><span class="badge">On</span> &nbsp;You will be asked for a code from your authenticator app each time you sign in. {{ $codesLeft }} recovery {{ $codesLeft === 1 ? 'code is' : 'codes are' }} left.</p>
<details><summary>Turn off or replace recovery codes</summary>
<form method="post" action="/security/mfa/disable" class="compact-form">@csrf<div class="grid-2"><label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><label>Code from your app (or a recovery code)<input name="code" required autocomplete="one-time-code" maxlength="40"></label></div><div class="actions"><button class="secondary">Turn off two-step sign-in</button></div></form>
<form method="post" action="/security/mfa/recovery" class="compact-form">@csrf<div class="grid-2"><label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><label>Code from your app (or a recovery code)<input name="code" required autocomplete="one-time-code" maxlength="40"></label></div><div class="actions"><button class="secondary">Create new recovery codes</button></div><p class="hint">Creating new codes makes the old ones stop working.</p></form>
</details>
@elseif($pending)
<p>Add this key to an authenticator app (Google Authenticator, Microsoft Authenticator, Authy or similar) as a time-based account, then enter the 6-digit code it shows.</p>
<p class="card"><strong style="font-family:ui-monospace,Consolas,monospace;font-size:18px;letter-spacing:.08em">{{ $secret }}</strong></p>
<p class="hint">Some apps also accept this setup link: <code>{{ $uri }}</code></p>
<form method="post" action="/security/mfa/confirm">@csrf<label>6-digit code<input name="code" inputmode="numeric" required autocomplete="one-time-code" maxlength="12"></label><div class="actions"><button>Confirm and turn on</button></div></form>
<form method="post" action="/security/mfa/cancel">@csrf<button class="secondary">Cancel setup</button></form>
@elseif($offered)
<p>Two-step sign-in is <strong>off</strong>. Turn it on to require a code from your phone in addition to your password.</p>
<form method="post" action="/security/mfa/start">@csrf<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><div class="actions"><button>Set up two-step sign-in</button></div></form>
@else
<p class="hint">Two-step sign-in has not been enabled for this service yet.</p>
@endif
</section>
<section class="card"><h3>Signed-in devices</h3>
@forelse($devices as $device)
<p>{{ $device['name'] }}@if($device['current']) <span class="badge">This device</span>@endif · @if($device['last_used_at'])last used {{ \Illuminate\Support\Carbon::parse($device['last_used_at'], 'UTC')->timezone($tz)->format('d M Y H:i') }} IST @else not used yet @endif @if($device['expires_at'])· expires {{ \Illuminate\Support\Carbon::parse($device['expires_at'], 'UTC')->timezone($tz)->format('d M Y') }}@endif</p>
@empty<p class="hint">No active sign-ins were found.</p>@endforelse
<form method="post" action="/security/sessions/others">@csrf<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><div class="actions"><button class="secondary">Sign out other devices</button></div></form>
<form method="post" action="/security/sessions/all">@csrf<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><div class="actions"><button class="secondary">Sign out everywhere, including this device</button></div></form>
<p class="hint">Changing your password also signs out your other devices.</p>
</section>
@endsection
