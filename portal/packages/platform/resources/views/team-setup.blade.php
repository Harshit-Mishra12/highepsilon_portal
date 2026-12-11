@extends('platform::layout')
@section('shell','auth')
@section('content')
<h2>Individual staff account</h2><p>Invitation for {{ $record->email }}. Existing accounts should <a href="/login">sign in</a> and open My practices.</p>
<form method="post">@csrf<label>Name<input name="name" required maxlength="150"></label><label>Mobile<input name="mobile" required maxlength="30"></label><label>Password<input type="password" name="password" required minlength="{{ \HighEpsilon\Platform\Support\PasswordPolicy::min() }}" autocomplete="new-password"></label><label>Confirm password<input type="password" name="password_confirmation" required autocomplete="new-password"></label><button>Create staff account</button></form>
@endsection
