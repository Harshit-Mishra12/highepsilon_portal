@extends('platform::layout')
@section('shell','auth')
@section('content')
@php($titles = ['login'=>'Welcome back','register'=>'Create your account','forgot'=>'Recover your account','reset'=>'Set a new password'])
<h2>{{ $titles[$mode] }}</h2><p class="muted">{{ config('platform.surface') === 'admin' ? 'Sign in with your individually provisioned administrative account.' : 'Your records stay private until you choose to share them.' }}</p>
<form method="post" action="{{ ['login'=>'/login','register'=>'/register','forgot'=>'/forgot-password','reset'=>'/reset-password'][$mode] }}">@csrf
@if($mode === 'register')<input type="hidden" name="account_type" value="{{ $type }}"><label>Full name<input name="name" required maxlength="150" value="{{ old('name') }}" autocomplete="name"></label><label>Mobile number<input name="mobile" required maxlength="30" value="{{ old('mobile') }}" autocomplete="tel"></label>@endif
<label>Email address<input type="email" name="email" required value="{{ old('email', request('email')) }}" autocomplete="email"></label>
@if($mode !== 'forgot')<label>Password<input type="password" name="password" required minlength="{{ $mode === 'login' ? 1 : \HighEpsilon\Platform\Support\PasswordPolicy::min() }}" autocomplete="{{ $mode === 'login' ? 'current-password' : 'new-password' }}"></label>@endif
@if($mode === 'login' && $errors->has('code'))<label>Authentication code<input name="code" inputmode="numeric" autocomplete="one-time-code" autofocus maxlength="40" required></label><p class="hint">Open your authenticator app for the current 6-digit code, or use one of your recovery codes. Enter your password again above.</p>@endif
@if(in_array($mode, ['register','reset']))<label>Confirm password<input type="password" name="password_confirmation" required minlength="{{ \HighEpsilon\Platform\Support\PasswordPolicy::min() }}" autocomplete="new-password"></label><p class="hint">{{ \HighEpsilon\Platform\Support\PasswordPolicy::hint() }}</p>@endif
@if($mode === 'reset')<input type="hidden" name="token" value="{{ $token }}">@endif
<button>{{ ['login'=>'Sign in','register'=>'Create account','forgot'=>'Send recovery email','reset'=>'Reset password'][$mode] }} →</button></form>
<div class="actions">@if($mode === 'login')<a href="/forgot-password">Forgot password?</a>@else<a href="/login">Back to sign in</a>@endif</div>
@endsection
