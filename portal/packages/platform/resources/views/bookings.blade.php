@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>{{ $role === 'lawyer' ? 'Consultation desk' : 'My bookings' }}</h2>
@if($enabled)<div class="notice">PAYMENT SIMULATOR — bookings here use simulated payments only.</div>@endif
@forelse($bookings as $b)
<article class="card"><h3>{{ \Illuminate\Support\Carbon::parse($b->starts_at, 'UTC')->timezone($tz)->format('D d M Y H:i') }} IST · {{ ucfirst($b->mode) }}</h3>
<p>{{ $role === 'lawyer' ? 'Client: '.$b->client_name : 'Lawyer: '.$b->lawyer_name }} · <strong>{{ str_replace('_', ' ', $b->status) }}</strong>@if($b->payment_status) · payment {{ $b->payment_status }}@endif · INR {{ \OmEpsilon\Platform\Support\Money::format($b->fee_minor + $b->tax_minor) }}</p>
@if($b->status === 'pending_payment')<p class="hint">Held until {{ \Illuminate\Support\Carbon::parse($b->reservation_expires_at, 'UTC')->timezone($tz)->format('H:i') }} IST. <a href="/payments/{{ $b->provider_ref }}">Continue to payment</a></p>@endif
@if($b->status === 'confirmed')
@php($mine = $role === 'lawyer' ? $b->lawyer_response : $b->client_response)
@if($b->ends_at <= now()->utc()->toDateTimeString() && ! $mine)<form method="post" action="/bookings/{{ $b->id }}/respond" class="actions">@csrf<span>Did the consultation take place?</span><button name="response" value="completed">Yes, completed</button><button name="response" value="no_show" class="secondary">The other side did not attend</button><button name="response" value="dispute" class="secondary">There is a problem</button></form>@elseif($mine)<p class="hint">Your response: {{ str_replace('_', ' ', $mine) }}. Waiting for the other side.</p>@endif
@if($b->starts_at > now()->utc()->toDateTimeString())<form method="post" action="/bookings/{{ $b->id }}/cancel" class="actions">@csrf<input name="reason" placeholder="Reason for cancelling" required minlength="5" maxlength="200"><button class="secondary">Cancel and request refund</button></form>@endif
@endif
@if($b->status === 'needs_resolution')<p class="hint">An administrator will decide this booking. Earnings stay on hold meanwhile.</p>@endif
@if($b->provider_ref)<p><a href="/payments/{{ $b->provider_ref }}/receipt">Receipt</a></p>@endif</article>
@empty<p>No bookings yet.</p>@endforelse
@include('platform::partials.pager', ['pager' => $bookings])
@endsection
