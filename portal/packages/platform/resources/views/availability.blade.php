@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>Consultation availability</h2><p class="muted">Times are entered and shown in IST. Overlapping availability is rejected.</p>
<div class="notice">Online booking and payment are not enabled yet. Slots are visible on your published profile but cannot be booked until the payment provider is integrated.</div>
@if($approved)<form method="post" action="/availability" class="card">@csrf<h3>Add availability</h3><label>Date<input type="date" name="date" required></label><label>Start time (IST)<input type="time" name="start" required></label><label>Duration (minutes)<input type="number" name="duration" min="15" max="240" value="30" required></label>
<label>Mode<select name="mode">@foreach($modes as $key => $label)<option value="{{ $key }}" @disabled(!empty($draft['consultation_modes']) && !in_array($key, $draft['consultation_modes'], true))>{{ $label }}</option>@endforeach</select></label>
<label>Fee for this slot (INR)<input name="fee" inputmode="decimal" value="{{ isset($draft['consultation_fee_minor']) ? \OmEpsilon\Platform\Support\Money::format($draft['consultation_fee_minor']) : '' }}" required></label><button>Add slot</button></form>@else<div class="notice">Credential approval is required before adding availability.</div>@endif
<div class="card"><h3>Upcoming slots</h3>@forelse($slots as $slot)<p>{{ \Illuminate\Support\Carbon::parse($slot->starts_at)->timezone($tz)->format('D d M Y H:i') }}–{{ \Illuminate\Support\Carbon::parse($slot->ends_at)->timezone($tz)->format('H:i') }} IST · {{ $modes[$slot->mode] ?? $slot->mode }} · INR {{ \OmEpsilon\Platform\Support\Money::format($slot->fee_minor) }} · <span class="badge">{{ $slot->status }}</span></p>@if($slot->status === 'open')<form method="post" action="/availability/{{ $slot->id }}/cancel">@csrf<button class="secondary">Withdraw slot</button></form>@endif @empty<p>No upcoming availability.</p>@endforelse</div>
@endsection
