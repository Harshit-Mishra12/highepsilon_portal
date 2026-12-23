@extends('platform::layout')
@section('content')
@include('platform::workspace-nav')
@php($tz = config('workspace.display_timezone'))
<div class="dash-head"><div><h2>Plan &amp; billing</h2><p class="dash-sub">Practice seat capacity and subscription history</p></div></div>
@if($enabled)<div class="notice compact-notice">PAYMENT SIMULATOR — no real money moves. Prices include {{ $tax }}% simulated tax. This stands in for the approved provider until its access is supplied.</div>@else<div class="notice compact-notice">Online payments are not enabled yet. They need approved provider access.</div>@endif

<section class="card compact-card"><h3>Current plan</h3>
@if($capacity['state'] === 'none')<p class="muted" style="margin:0">No plan has been paid for this practice yet.</p>
@else<div class="status-grid compact-tiles"><article><span>STATUS</span><strong>{{ ucfirst($capacity['state']) }}</strong></article><article><span>LAWYER SEATS</span><strong>{{ $capacity['seats'] }}</strong></article><article><span>IN USE / RESERVED</span><strong>{{ $capacity['used'] }} / {{ $capacity['reserved'] }}</strong></article><article><span>EXPIRES (IST)</span><strong>{{ \Illuminate\Support\Carbon::parse($capacity['expires_at'], 'UTC')->timezone($tz)->format('d M Y') }}</strong></article></div>@endif</section>

@if($plans->isNotEmpty())@php($needed = $capacity['used'] + $capacity['reserved'])<section class="card compact-card"><h3>Choose a plan</h3>
<p class="muted">Your practice needs <strong>{{ $needed }} lawyer seat(s)</strong>: {{ $capacity['used'] }} in use{{ $capacity['reserved'] ? ' and '.$capacity['reserved'].' reserved for pending invitations' : '' }}.</p>
@foreach($plans as $plan)<form method="post" action="/practices/{{ $practice }}/billing/checkout" class="pub-slot" style="margin:0">@csrf<input type="hidden" name="plan_id" value="{{ $plan->id }}"><div><strong>{{ $plan->name }} · {{ ucfirst($plan->term) }}</strong><small>{{ $plan->lawyer_seats }} lawyer seat(s) · INR {{ \HighEpsilon\Platform\Support\Money::format($plan->price_minor) }} + tax</small></div>@if($plan->lawyer_seats < $needed)<button disabled>Not enough seats</button>@else<button class="small">Pay for this plan</button>@endif</form>@endforeach
@if($plans->contains(fn ($plan) => $plan->lawyer_seats < $needed))<p class="hint" style="margin-top:8px">To use a smaller plan, first free a seat under <a href="/practices/{{ $practice }}/team">Team &amp; seats</a>.</p>@endif</section>@elseif($enabled)<p class="hint">No active plans exist yet. An Admin creates them under Plans.</p>@endif

<div class="dash-grid">
  <section class="card compact-card"><h3>Payments</h3>@forelse($orders as $order)<div class="dash-row"><span class="time-pill">INR {{ \HighEpsilon\Platform\Support\Money::format($order->amount_minor) }}</span><div class="dash-row-body"><a href="/payments/{{ $order->provider_ref }}/receipt">{{ $order->provider_ref }}</a><small>{{ $order->status }} · {{ \Illuminate\Support\Carbon::parse($order->created_at, 'UTC')->timezone($tz)->format('d M Y H:i') }}</small></div></div>@empty<p class="muted" style="margin:0">No payments yet.</p>@endforelse</section>
  <section class="card compact-card"><h3>Plan history</h3>@forelse($history as $row)<div class="dash-row"><span class="time-pill">{{ ucfirst($row->action) }}</span><div class="dash-row-body"><strong>{{ $row->lawyer_seats }} seat(s)</strong> · until {{ \Illuminate\Support\Carbon::parse($row->expires_at, 'UTC')->timezone($tz)->format('d M Y') }}<small>{{ $row->source }} · {{ $row->payment_reference }}</small></div></div>@empty<p class="muted" style="margin:0">No history.</p>@endforelse</section>
</div>
@endsection
