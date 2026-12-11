@extends('platform::layout')
@section('content')
<h2>Delete a HighEpsilon account</h2>
@if($policy)<p class="prewrap">{{ $policy }}</p>@else<p class="hint">The data-retention policy has not been published yet; requests are recorded and processed once it is.</p>@endif
@if($mode === 'confirm')
<form method="post" action="{{ $action }}" class="card">@csrf<label>Reason (optional)<textarea name="reason" maxlength="2000"></textarea></label><label><span><input type="checkbox" name="confirm_deletion" value="1" required> I confirm I want this account deleted.</span></label><button>Confirm deletion request</button></form>
@else
<p>Signed in? Use <a href="/account">Account settings</a>. Otherwise enter the account email; we send a confirmation link to that address and nothing happens until it is confirmed.</p>
<form method="post" action="/account-deletion" class="card">@csrf<label>Account email<input type="email" name="email" required maxlength="190"></label><button>Send confirmation link</button></form>
@endif
@endsection
