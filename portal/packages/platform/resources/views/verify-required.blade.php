@extends('platform::layout')
@section('content')
<h2>Verify your email</h2>
<div class="card"><h3>This page is available after email verification</h3>
<p>Open the verification email we sent to <strong>{{ auth()->user()->email }}</strong> and follow the link to activate your account. Then come back to {{ $path }}.</p>
<form method="post" action="/verification/resend">@csrf<button>Resend verification email</button></form>
<p><a href="{{ '/'.ltrim($path, '/') }}">Refresh status</a> · <a href="/dashboard">Back to dashboard</a></p></div>
@endsection
