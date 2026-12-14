@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>{{ $role === 'lawyer' ? 'Consultation desk' : 'My bookings' }}</h2>
@if($enabled)<div class="notice">PAYMENT SIMULATOR — bookings here use simulated payments only.</div>@endif
@if($role === 'lawyer')<p class="muted">Every consultation clients have booked with you. Upcoming confirmed: <strong>{{ $upcoming }}</strong> · <a href="/availability">Manage your time slots</a></p>@endif
<form method="get" action="/bookings" class="card"><div class="grid-2">
<label>When<select name="when"><option value="">All</option><option value="upcoming" @selected(($filters['when'] ?? '') === 'upcoming')>Upcoming</option><option value="past" @selected(($filters['when'] ?? '') === 'past')>Past</option></select></label>
<label>Slot date<input type="date" name="date" value="{{ $filters['date'] ?? '' }}"></label>
<label>Status<select name="status"><option value="">All</option>@foreach($statuses as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>@endforeach</select></label>
<label>Mode<select name="mode"><option value="">All</option>@foreach($modes as $mode)<option value="{{ $mode }}" @selected(($filters['mode'] ?? '') === $mode)>{{ ucfirst(str_replace('_', ' ', $mode)) }}</option>@endforeach</select></label>
</div><div class="actions"><button>Filter</button><a href="/bookings">Clear</a></div></form>
@forelse($bookings as $b)
<article class="card"><h3>{{ \Illuminate\Support\Carbon::parse($b->starts_at, 'UTC')->timezone($tz)->format('D d M Y H:i') }} IST · {{ ucfirst($b->mode) }}</h3>
<p>{{ $role === 'lawyer' ? 'Client: '.$b->client_name : 'Lawyer: '.$b->lawyer_name }} · <strong>{{ str_replace('_', ' ', $b->status) }}</strong>@if($b->payment_status) · payment {{ $b->payment_status }}@endif · INR {{ \HighEpsilon\Platform\Support\Money::format($b->fee_minor + $b->tax_minor) }}</p>
@if($b->status === 'pending_payment')<p class="hint">Held until {{ \Illuminate\Support\Carbon::parse($b->reservation_expires_at, 'UTC')->timezone($tz)->format('H:i') }} IST. <a href="/payments/{{ $b->provider_ref }}">Continue to payment</a></p>@endif
@if($b->status === 'confirmed')
@php($mine = $role === 'lawyer' ? $b->lawyer_response : $b->client_response)
@if($b->ends_at <= now()->utc()->toDateTimeString() && ! $mine)<form method="post" action="/bookings/{{ $b->id }}/respond" class="actions">@csrf<span>Did the consultation take place?</span><button name="response" value="completed">Yes, completed</button><button name="response" value="no_show" class="secondary">The other side did not attend</button><button name="response" value="dispute" class="secondary">There is a problem</button></form>@elseif($mine)<p class="hint">Your response: {{ str_replace('_', ' ', $mine) }}. Waiting for the other side.</p>@endif
@if($b->starts_at > now()->utc()->toDateTimeString())<form method="post" action="/bookings/{{ $b->id }}/cancel" class="actions">@csrf<input name="reason" placeholder="Reason for cancelling" required minlength="5" maxlength="200"><button class="secondary">Cancel and request refund</button></form>@endif
@endif
@if($role === 'lawyer' && in_array($b->status, ['confirmed', 'completed', 'needs_resolution']))
@if(! $practice)<p class="hint"><a href="/practices">Create your practice</a> to add this person as a client.</p>
@elseif($b->client_link === 'linked')<p class="hint">Already your client · <a href="/practices/{{ $practice }}/cases">Open cases</a></p>
@elseif($b->client_link === 'pending')<p class="hint">Added to your clients · waiting for them to confirm the link.</p>
@else<form method="post" action="/bookings/{{ $b->id }}/add-client" class="actions">@csrf<button>Add as my client</button></form>@endif
@endif
@if(in_array($b->status, \HighEpsilon\Platform\Support\Chat::BOOKED, true))<div class="actions"><form method="post" action="/messages/booking/{{ $b->id }}">@csrf<button class="secondary small">Message</button></form>@include('platform::partials.whatsapp-contact', ['phone' => $b->contact_phone, 'label' => 'WhatsApp'])</div>@endif
@if($b->meet_url)<div class="actions"><a href="{{ $b->meet_url }}" target="_blank" rel="noopener noreferrer">Join Google Meet</a><span class="hint">Private link for you and {{ $role === 'lawyer' ? $b->client_name : $b->lawyer_name }}; the same for later consultations. Please do not forward it. For audio only, turn your camera off.</span></div>
@if($role === 'lawyer' && $meet)<form method="post" action="/bookings/{{ $b->id }}/meet-link" class="actions">@csrf<input type="hidden" name="replace" value="1"><button class="secondary small">Get a new link</button></form>@endif
@elseif($b->meet_allowed && $meet)<form method="post" action="/bookings/{{ $b->id }}/meet-link" class="actions">@csrf<button class="small">Create Google Meet link</button></form>@endif
@if($b->status === 'needs_resolution')<p class="hint">An administrator will decide this booking. Earnings stay on hold meanwhile.</p>@endif
@if($b->provider_ref)<p><a href="/payments/{{ $b->provider_ref }}/receipt">Receipt</a></p>@endif</article>
@empty<p>{{ array_filter($filters) ? 'No bookings match these filters.' : 'No bookings yet.' }}</p>@endforelse
@include('platform::partials.pager', ['pager' => $bookings])
@endsection
