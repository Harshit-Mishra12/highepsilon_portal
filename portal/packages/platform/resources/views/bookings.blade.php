@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<div class="dash-head">
  <div>
    <h2>{{ $role === 'lawyer' ? 'Consultation desk' : 'My bookings' }}</h2>
    @if($role === 'lawyer')<p class="dash-sub">Upcoming confirmed: <strong>{{ $upcoming }}</strong></p>@endif
  </div>
  <div class="dash-quick">
    @if($role === 'lawyer')<a class="button secondary small" href="/availability">Manage time slots →</a>@else<a class="button secondary small" href="/lawyers">Find a lawyer →</a>@endif
  </div>
</div>
@if($enabled)<div class="notice compact-notice">PAYMENT SIMULATOR — bookings here use simulated payments only.</div>@endif
<form method="get" action="/bookings" class="card filter-card"><div class="filter-grid">
<label>When<select name="when"><option value="">All</option><option value="upcoming" @selected(($filters['when'] ?? '') === 'upcoming')>Upcoming</option><option value="past" @selected(($filters['when'] ?? '') === 'past')>Past</option></select></label>
<label>Slot date<input type="date" name="date" value="{{ $filters['date'] ?? '' }}"></label>
<label>Status<select name="status"><option value="">All</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>@endforeach</select></label>
<label>Mode<select name="mode"><option value="">All</option>@foreach($modes as $mode)<option value="{{ $mode }}" @selected(($filters['mode'] ?? '') === $mode)>{{ ucfirst(str_replace('_', ' ', $mode)) }}</option>@endforeach</select></label>
<div class="filter-actions"><button class="small">Filter</button><a href="/bookings">Clear</a></div></div></form>
@forelse($bookings as $b)
@php($other = $role === 'lawyer' ? $b->client_name : $b->lawyer_name)
@php($booked = in_array($b->status, \HighEpsilon\Platform\Support\Chat::BOOKED, true))
<article class="card booking">
<header class="booking-head"><div><h3>{{ \Illuminate\Support\Carbon::parse($b->starts_at, 'UTC')->timezone($tz)->format('D d M Y H:i') }} IST · {{ ucfirst($b->mode) }}</h3>
<p>{{ $role === 'lawyer' ? 'Client: '.$b->client_name : 'Lawyer: '.$b->lawyer_name }}</p></div>
<div class="booking-tags"><span class="tag {{ $b->status }}">{{ str_replace('_', ' ', $b->status) }}</span>@if($b->payment_status)<span>payment {{ $b->payment_status }}</span>@endif<strong>INR {{ \HighEpsilon\Platform\Support\Money::format($b->fee_minor + $b->tax_minor) }}</strong></div></header>
@if($b->meet_url)@include('platform::partials.meet-link', ['url' => $b->meet_url, 'with' => $other])@endif
@if($b->status === 'pending_payment')<p class="hint">Held until {{ \Illuminate\Support\Carbon::parse($b->reservation_expires_at, 'UTC')->timezone($tz)->format('H:i') }} IST. <a href="/payments/{{ $b->provider_ref }}">Continue to payment</a></p>@endif
@if($b->status === 'confirmed')
@php($mine = $role === 'lawyer' ? $b->lawyer_response : $b->client_response)
@if($b->ends_at <= now()->utc()->toDateTimeString() && ! $mine)<form method="post" action="/bookings/{{ $b->id }}/respond" class="actions">@csrf<span>Did the consultation take place?</span><button name="response" value="completed">Yes, completed</button><button name="response" value="no_show" class="secondary">The other side did not attend</button><button name="response" value="dispute" class="secondary">There is a problem</button></form>@elseif($mine)<p class="hint">Your response: {{ str_replace('_', ' ', $mine) }}. Waiting for the other side.</p>@endif
@endif
@if($role === 'lawyer' && $booked)
@if(! $practice)<p class="hint"><a href="/practices">Create your practice</a> to add this person as a client.</p>
@elseif($b->client_link === 'linked')<p class="hint">Already your client · <a href="/practices/{{ $practice }}/cases">Open cases</a></p>
@elseif($b->client_link === 'pending')<p class="hint">Added to your clients · waiting for them to confirm the link.</p>@endif
@endif
@if($b->status === 'needs_resolution')<p class="hint">An administrator will decide this booking. Earnings stay on hold meanwhile.</p>@endif
@if($booked || $b->provider_ref)<div class="booking-actions">
@if($booked && $b->contact_phone)<span class="phone-pill">📞 {{ $b->contact_phone }}</span>@endif
@if($booked)<form method="post" action="/messages/booking/{{ $b->id }}">@csrf<button class="secondary small">Message</button></form>@include('platform::partials.whatsapp-contact', ['phone' => $b->contact_phone, 'label' => 'WhatsApp'])@endif
@if(! $b->meet_url && $b->meet_allowed && $meet)<form method="post" action="/bookings/{{ $b->id }}/meet-link">@csrf<button class="small">Create Google Meet link</button></form>@endif
@if($role === 'lawyer' && $booked && $practice && ! $b->client_link)<form method="post" action="/bookings/{{ $b->id }}/add-client">@csrf<button class="small">Add as my client</button></form>@endif
@if($role === 'lawyer' && $meet && $b->meet_url)<form method="post" action="/bookings/{{ $b->id }}/meet-link">@csrf<input type="hidden" name="replace" value="1"><button class="secondary small">Get a new link</button></form>@endif
@if($b->provider_ref)<a class="receipt" href="/payments/{{ $b->provider_ref }}/receipt">Receipt</a>@endif
</div>@endif
@if($b->status === 'confirmed' && $b->starts_at > now()->utc()->toDateTimeString())<details class="booking-cancel"><summary>Cancel this booking</summary><form method="post" action="/bookings/{{ $b->id }}/cancel">@csrf<input name="reason" placeholder="Reason for cancelling" aria-label="Reason for cancelling" required minlength="5" maxlength="200"><button class="secondary small">Cancel and request refund</button></form></details>@endif
</article>
@empty<p>{{ array_filter($filters) ? 'No bookings match these filters.' : 'No bookings yet.' }}</p>@endforelse
@include('platform::partials.pager', ['pager' => $bookings])
@endsection
