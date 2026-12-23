@extends('platform::layout')
@section('content')
<div class="dash-head">
  <div>
    <h2>Account</h2>
    <p class="dash-sub">{{ $user->email }} · <span class="badge">{{ $user->account_type }}</span> · <span class="id-pill">{{ $user->public_id }}</span></p>
  </div>
  @if(in_array($user->account_type, ['lawyer','staff','client']))
    <div class="dash-quick"><a class="button secondary small" href="/signatures">Manage signature images →</a></div>
  @endif
</div>

<div class="dash-grid">
  <section class="card compact-card">
    <h3>Display name</h3>
    <form method="post" action="/account/name" class="compact-form">@csrf
      <div class="grid-2"><label>Name<input name="name" required maxlength="150" value="{{ old('name', $user->name) }}"></label><div class="filter-actions"><button class="small">Save name</button></div></div>
    </form>
    <hr class="card-sep">
    <h3>Email address</h3>
    @if($user->pending_email)<p class="hint">Waiting for confirmation of {{ $user->pending_email }}. Your current address stays active until then.</p>@endif
    <form method="post" action="/account/email" class="compact-form">@csrf
      <div class="grid-2"><label>New email<input type="email" name="email" required maxlength="190"></label><label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label></div>
      <div class="actions"><button class="small">Send confirmation link</button></div>
    </form>
  </section>

  <section class="card compact-card">
    <h3>Change password</h3>
    <form method="post" action="/account/password" class="compact-form">@csrf
      <label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
      <div class="grid-2"><label>New password (min {{ \HighEpsilon\Platform\Support\PasswordPolicy::min() }} chars)<input type="password" name="password" required autocomplete="new-password"></label><label>Repeat new password<input type="password" name="password_confirmation" required autocomplete="new-password"></label></div>
      <div class="actions"><button class="small">Change password</button></div>
    </form>
  </section>
</div>

<details class="card compact-card" @if(($deletion && in_array($deletion->status, ['requested','verified'])) || $errors->hasAny(['reason','current_password','confirm_deletion'])) open @endif>
  <summary>Delete account</summary>
  <div style="margin-top:10px">
    @if($policy)<p class="prewrap">{{ $policy }}</p>@else<p class="hint">The data-retention policy has not been published yet; requests are recorded and processed once it is.</p>@endif
    @if($deletion && in_array($deletion->status, ['requested','verified']))
      <p>Deletion request {{ $deletion->status }} on {{ \Illuminate\Support\Carbon::parse($deletion->created_at, 'UTC')->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST.</p>
      <form method="post" action="/account/deletion/cancel">@csrf<button class="secondary small">Withdraw request</button></form>
    @else
      @if($deletion)<p class="hint">Last request: {{ $deletion->status }}@if($deletion->resolution) — {{ $deletion->resolution }}@endif</p>@endif
      <form method="post" action="/account/deletion" class="compact-form">@csrf
        <div class="grid-2"><label>Reason (optional)<textarea name="reason" rows="2" maxlength="2000"></textarea></label><label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label></div>
        <label><span><input type="checkbox" name="confirm_deletion" value="1" required> I want my account deleted under the published policy.</span></label>
        <div class="actions"><button class="secondary small">Request deletion</button></div>
      </form>
    @endif
  </div>
</details>
@endsection
