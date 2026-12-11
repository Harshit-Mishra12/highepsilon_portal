@extends('platform::layout')
@section('content')
<h2>Checkout</h2>
@if($simulated)<div class="notice">PAYMENT SIMULATOR — this is not a real payment page and no money moves. It sends the same kind of signed confirmation a real provider would, so the whole flow can be shown.</div>@endif
<section class="card"><p><strong>Order</strong> {{ $order->provider_ref }} · {{ ucfirst($order->purpose) }}</p>
@if($order->purpose === 'export')<p>Final PDF of “{{ $snapshot['title'] }}” (revision {{ $snapshot['revision'] }}): {{ $snapshot['pages'] }} page(s) × INR {{ \HighEpsilon\Platform\Support\Money::format($snapshot['rate_minor']) }} per page</p>@elseif($order->purpose === 'plan')<p>{{ $snapshot['plan'] }} · {{ ucfirst($snapshot['term']) }} · {{ $snapshot['lawyer_seats'] }} lawyer seat(s)</p>@else<p>{{ ucfirst($snapshot['mode']) }} consultation · {{ \Illuminate\Support\Carbon::parse($snapshot['starts_at'], 'UTC')->timezone(config('workspace.display_timezone'))->format('D d M Y H:i') }} IST</p><p class="hint">{{ $snapshot['terms'] }}</p>@endif
<table><tbody><tr><td>Amount</td><td>INR {{ \HighEpsilon\Platform\Support\Money::format($order->base_minor) }}</td></tr><tr><td>Tax ({{ $taxPercent }}%, simulated)</td><td>INR {{ \HighEpsilon\Platform\Support\Money::format($order->tax_minor) }}</td></tr><tr><th>Total</th><th>INR {{ \HighEpsilon\Platform\Support\Money::format($order->amount_minor) }}</th></tr></tbody></table>
@if($order->expires_at)<p class="hint">This reservation is held until {{ \Illuminate\Support\Carbon::parse($order->expires_at, 'UTC')->timezone(config('workspace.display_timezone'))->format('H:i') }} IST.</p>@endif</section>
@if($order->status === 'created' && $simulated)<section class="card"><h3>Choose how to pay</h3>
<div class="pay-methods"><label><input type="radio" name="pay-method" value="UPI" checked> UPI</label><label><input type="radio" name="pay-method" value="Card"> Debit / credit card</label><label><input type="radio" name="pay-method" value="Net banking"> Net banking</label></div>
<p class="hint">Demo only: no UPI ID, card or bank details are asked for.</p>
<form method="post" action="/payments/{{ $order->provider_ref }}/simulate" class="actions" id="pay-form">@csrf<button name="outcome" value="success">Pay INR {{ \HighEpsilon\Platform\Support\Money::format($order->amount_minor) }}</button><button name="outcome" value="failure" class="secondary">Simulate failed payment</button><button name="outcome" value="abandon" class="secondary">Leave without paying</button></form></section>
@include('platform::partials.payment-modal')
@else<p>This order is <strong>{{ $order->status }}</strong>. <a href="/payments/{{ $order->provider_ref }}/receipt">View receipt</a></p>@endif
@endsection
