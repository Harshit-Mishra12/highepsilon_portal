@extends('platform::layout')
@section('content')
<h2>Per-page rates</h2>
<div class="notice">Configuration only. These versions are stored for the checkout that is not integrated yet. No rate or tax value is pre-filled: enter only figures the owner has approved. Earlier versions are never edited.</div>
<form method="post">@csrf
<label>Category<select name="category">@foreach($categories as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
<label>Rate per canonical page (INR)<input name="amount" required inputmode="decimal" placeholder="0.00"></label>
<label>Approved tax percentage (leave empty until the owner approves the tax rule)<input name="tax_percent" inputmode="decimal"></label>
<label>Effective from<input type="date" name="effective_from" required value="{{ now()->timezone(config('workspace.display_timezone'))->toDateString() }}"></label>
<label>Note (source of approval)<textarea name="note" maxlength="1000"></textarea></label>
<button>Save a new rate version</button></form>
<h3>Versions</h3>
@forelse($rates as $rate)<article class="card"><p><strong>{{ $categories[$rate->category] ?? $rate->category }}</strong> · INR {{ \HighEpsilon\Platform\Support\Money::format($rate->rate_minor) }} per page · tax {{ $rate->tax_percent === null ? 'not approved yet' : rtrim(rtrim($rate->tax_percent, '0'), '.').'%' }} · from {{ $rate->effective_from }}</p><p class="hint">Saved {{ \Illuminate\Support\Carbon::parse($rate->created_at, 'UTC')->timezone(config('workspace.display_timezone'))->format('d M Y H:i') }} IST by {{ $rate->author }}@if($rate->note) · {{ $rate->note }}@endif</p></article>@empty<p class="hint">No rate has been configured.</p>@endforelse
@endsection
