@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>Payment receipt</h2>
@if($simulated)<div class="notice">SIMULATED PAYMENT — not a tax invoice and no money moved.</div>@endif
<section class="card"><p><strong>Reference</strong> {{ $order->provider_ref }}</p><p><strong>Status</strong> {{ $order->status }}@if($order->note) · {{ $order->note }}@endif</p>
<table><tbody><tr><td>Amount</td><td>INR {{ \HighEpsilon\Platform\Support\Money::format($order->base_minor) }}</td></tr><tr><td>Tax</td><td>INR {{ \HighEpsilon\Platform\Support\Money::format($order->tax_minor) }}</td></tr><tr><th>Total</th><th>INR {{ \HighEpsilon\Platform\Support\Money::format($order->amount_minor) }}</th></tr></tbody></table>
<p>Created {{ \Illuminate\Support\Carbon::parse($order->created_at, 'UTC')->timezone($tz)->format('d M Y H:i') }} IST @if($order->paid_at)· Paid {{ \Illuminate\Support\Carbon::parse($order->paid_at, 'UTC')->timezone($tz)->format('d M Y H:i') }} IST @endif</p>
@if($order->purpose === 'export')<p><strong>Document export</strong> {{ $snapshot['pages'] }} page(s) × INR {{ \HighEpsilon\Platform\Support\Money::format($snapshot['rate_minor']) }} · {{ $snapshot['title'] }}@if($order->status === 'paid') · <a href="{{ $snapshot['return'] }}">Back to the draft to prepare the PDF</a>@endif</p>@endif
@if($booking)<p><strong>Consultation</strong> {{ \Illuminate\Support\Carbon::parse($booking->starts_at, 'UTC')->timezone($tz)->format('D d M Y H:i') }} IST · booking status {{ $booking->status }}</p>@endif
@if($refund)<p><strong>Refund</strong> {{ $refund->status }} · INR {{ \HighEpsilon\Platform\Support\Money::format($refund->amount_minor) }}</p>@endif
@if($order->status === 'created')<p><a class="button" href="/payments/{{ $order->provider_ref }}">Continue to checkout</a></p>@endif</section>
@endsection
