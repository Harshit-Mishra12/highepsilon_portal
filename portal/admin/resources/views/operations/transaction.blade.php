@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<p><a href="/transactions">← Transactions</a></p>
<h2>{{ $order->provider_ref }}</h2>
@if($simulated)<div class="notice">SIMULATED PAYMENT — no money moved.</div>@endif
<section class="card"><p><strong>{{ ['plan' => 'Subscription', 'export' => 'Document export'][$order->purpose] ?? 'Consultation' }}</strong> · {{ $order->payer_name }} ({{ $order->payer_email }}) · status <strong>{{ $order->status }}</strong>@if($order->note) · {{ $order->note }}@endif</p>
<p>Amount INR {{ \HighEpsilon\Platform\Support\Money::format($order->base_minor) }} + tax INR {{ \HighEpsilon\Platform\Support\Money::format($order->tax_minor) }} = <strong>INR {{ \HighEpsilon\Platform\Support\Money::format($order->amount_minor) }}</strong> · created {{ \Illuminate\Support\Carbon::parse($order->created_at, 'UTC')->timezone($tz)->format('d M Y H:i') }} IST</p></section>
@if($booking)<section class="card"><h3>Booking #{{ $booking->id }}</h3><p>{{ \Illuminate\Support\Carbon::parse($booking->starts_at, 'UTC')->timezone($tz)->format('D d M Y H:i') }} IST · {{ $booking->mode }} · status <strong>{{ str_replace('_', ' ', $booking->status) }}</strong> · release <strong>{{ $booking->release_state }}</strong></p>
<p>Fee INR {{ \HighEpsilon\Platform\Support\Money::format($booking->fee_minor) }} · platform fee INR {{ \HighEpsilon\Platform\Support\Money::format($booking->platform_fee_minor) }} · lawyer net INR {{ \HighEpsilon\Platform\Support\Money::format($booking->lawyer_net_minor) }}</p>
<p>Client said: {{ $booking->client_response ?? '—' }} · Lawyer said: {{ $booking->lawyer_response ?? '—' }}@if($booking->resolution_note) · Decision note: {{ $booking->resolution_note }}@endif</p>
@if(in_array($booking->status, ['needs_resolution', 'cancelled']))<form method="post" action="/bookings/{{ $booking->id }}/resolve" class="actions">@csrf<input name="note" placeholder="Reason for the decision" required minlength="5" maxlength="500"><button name="decision" value="release">Release earnings to lawyer</button><button name="decision" value="refund" class="secondary">Refund the client</button></form>@endif</section>@endif
<section class="card"><h3>Refund</h3>
@if($refund)<p>Refund {{ $refund->status }} · INR {{ \HighEpsilon\Platform\Support\Money::format($refund->amount_minor) }} · {{ $refund->reason }}@if($refund->provider_ref) · {{ $refund->provider_ref }}@endif</p>
@if($refund->status === 'requested')<form method="post" class="actions">@csrf<button formaction="/refunds/{{ $refund->id }}/approve">Approve refund</button><button formaction="/refunds/{{ $refund->id }}/reject" class="secondary">Reject</button></form>@endif
@if($refund->status === 'approved')<form method="post" action="/refunds/{{ $refund->id }}/process" class="actions">@csrf<button>Send refund to provider</button></form><p class="hint">Approval and the provider refund are separate steps.</p>@endif
@elseif(in_array($order->status, ['paid', 'exception']))<form method="post" action="/transactions/{{ $order->id }}/refund" class="actions">@csrf<input name="reason" placeholder="Reason" required minlength="5" maxlength="200"><button>Request refund</button></form>@else<p>No refund applies to this order.</p>@endif</section>
<section class="card"><h3>Provider events</h3>@forelse($events as $e)<p>{{ $e->provider_event_id }} · {{ $e->type }} · {{ $e->result }}</p>@empty<p>No events.</p>@endforelse</section>
@if($ledger->isNotEmpty())<section class="card"><h3>Ledger</h3>@foreach($ledger as $l)<p>{{ str_replace('_', ' ', $l->kind) }} · {{ $l->bucket }} · {{ $l->amount_minor < 0 ? '-' : '+' }}INR {{ \HighEpsilon\Platform\Support\Money::format(abs($l->amount_minor)) }} · {{ $l->reference }}</p>@endforeach</section>@endif
@endsection
