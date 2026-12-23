@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>Consultation availability</h2><p class="muted">Times are entered and shown in IST. Overlapping availability is rejected.</p>
@if(\HighEpsilon\Platform\Api\Chrome::payments() === 'none')<div class="notice">Online booking and payment are not enabled yet. Slots are visible on your published profile but cannot be booked until the payment provider is integrated.</div>@else<div class="notice">Clients can book open slots from your published public profile. Payments are simulated for testing.</div>@endif
@if($approved)<section class="card" id="availability-add-card">
<div class="slot-card-head">
<div><h3>Add time slots</h3><p class="muted">Schedule a single slot or generate recurring slots for up to 90 days.</p></div>
<div class="slot-tabs" role="tablist" aria-label="Slot mode">
<button type="button" role="tab" aria-selected="true" class="slot-tab is-active" data-slot-tab="bulk">Multiple slots (up to 90 days)</button>
<button type="button" role="tab" aria-selected="false" class="slot-tab" data-slot-tab="single">Single slot</button>
</div>
</div>
<form method="post" action="/availability/bulk" id="bulk-availability-form" class="compact-form" data-slot-panel="bulk">@csrf
<div class="slot-presets"><span class="hint">Quick range:</span><button type="button" class="secondary small" data-bulk-days="30">Next 30 days</button><button type="button" class="secondary small" data-bulk-days="60">Next 60 days</button></div>
<div class="grid-2"><label>From date<input type="date" name="start_date" id="bulk-start-date" value="{{ now($tz)->format('Y-m-d') }}" required></label><label>To date<input type="date" name="end_date" id="bulk-end-date" value="{{ now($tz)->addDays(29)->format('Y-m-d') }}" required></label></div>
<fieldset><legend>Days of week</legend><div class="weekday-pills">@foreach([1=>'Mon',2=>'Tue',3=>'Wed',4=>'Thu',5=>'Fri',6=>'Sat',0=>'Sun'] as $dNum => $dLabel)<label class="weekday-pill"><input type="checkbox" name="days[]" value="{{ $dNum }}" checked><span>{{ $dLabel }}</span></label>@endforeach</div></fieldset>
<div class="grid-2"><label>Start time (IST)<input type="time" name="window_start" value="10:00" required></label><label>End time (IST)<input type="time" name="window_end" value="13:00" required></label></div>
<div class="grid-2"><label>Slot duration (minutes)<input type="number" name="duration" min="15" max="240" value="30" required></label><label>Mode<select name="mode">@foreach($modes as $key => $label)<option value="{{ $key }}" @disabled(!empty($draft['consultation_modes']) && !in_array($key, $draft['consultation_modes'], true))>{{ $label }}</option>@endforeach</select></label></div>
<label>Fee per slot (INR)<input name="fee" inputmode="decimal" value="{{ isset($draft['consultation_fee_minor']) ? \HighEpsilon\Platform\Support\Money::format($draft['consultation_fee_minor']) : '' }}" required></label>
<p class="hint">Overlapping slots are skipped automatically. The fee is fixed per slot.</p>
<div class="actions"><button>Add multiple slots</button></div></form>
<form method="post" action="/availability" id="single-availability-form" class="compact-form" data-slot-panel="single" hidden>@csrf
<div class="grid-2"><label>Date<input type="date" name="date" required></label><label>Start time (IST)<input type="time" name="start" required></label></div>
<div class="grid-2"><label>Duration (minutes)<input type="number" name="duration" min="15" max="240" value="30" required></label><label>Mode<select name="mode">@foreach($modes as $key => $label)<option value="{{ $key }}" @disabled(!empty($draft['consultation_modes']) && !in_array($key, $draft['consultation_modes'], true))>{{ $label }}</option>@endforeach</select></label></div>
<label>Fee for this slot (INR)<input name="fee" inputmode="decimal" value="{{ isset($draft['consultation_fee_minor']) ? \HighEpsilon\Platform\Support\Money::format($draft['consultation_fee_minor']) : '' }}" required></label>
<div class="actions"><button>Add slot</button></div></form>
</section>
<script>(function(){var card=document.getElementById('availability-add-card');if(!card)return;var tabs=card.querySelectorAll('[data-slot-tab]'),panels=card.querySelectorAll('[data-slot-panel]');tabs.forEach(function(tab){tab.addEventListener('click',function(){var target=tab.dataset.slotTab;tabs.forEach(function(t){var active=t.dataset.slotTab===target;t.setAttribute('aria-selected',active?'true':'false');t.classList.toggle('is-active',active);});panels.forEach(function(p){p.hidden=p.dataset.slotPanel!==target;});});});var f=document.getElementById('bulk-availability-form');if(f){f.querySelectorAll('[data-bulk-days]').forEach(function(b){b.addEventListener('click',function(){var n=parseInt(b.dataset.bulkDays,10),s=document.getElementById('bulk-start-date'),e=document.getElementById('bulk-end-date'),base=s.value?new Date(s.value+'T00:00:00'):new Date();base.setDate(base.getDate()+n-1);e.value=base.toISOString().slice(0,10);});});}})();</script>@else<div class="notice">Credential approval is required before adding availability.</div>@endif
<section class="card"><h3>Upcoming slots</h3>
<form method="get" action="/availability" class="filters">
<label>From date<input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}"></label>
<label>To date<input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}"></label>
<button>Filter</button>@if(!empty(array_filter($filters ?? [])))<a href="/availability">Clear</a>@endif
</form>
@forelse($slots as $slot)
@php($slotStart = \Illuminate\Support\Carbon::parse($slot->starts_at)->timezone($tz))
@php($slotEnd = \Illuminate\Support\Carbon::parse($slot->ends_at)->timezone($tz))
@php($slotMins = max(15, (int) $slotStart->diffInMinutes($slotEnd)))
<article class="slot-item">
<div class="slot-item-head">
<div><strong>{{ $slotStart->format('D d M Y · H:i') }}–{{ $slotEnd->format('H:i') }} IST</strong><p class="muted">{{ $modes[$slot->mode] ?? $slot->mode }} · INR {{ \HighEpsilon\Platform\Support\Money::format($slot->fee_minor) }}</p></div>
<span class="badge">{{ $slot->status }}</span>
</div>
@if($slot->status === 'open')<div class="slot-item-actions">
<form method="post" action="/availability/{{ $slot->id }}/cancel">@csrf<button class="secondary small">Withdraw slot</button></form>
<details class="slot-edit"><summary>Edit date / time</summary><form method="post" action="/availability/{{ $slot->id }}/edit" class="grid-2">@csrf
<label>Date<input type="date" name="date" value="{{ $slotStart->format('Y-m-d') }}" required></label>
<label>Start time (IST)<input type="time" name="start" value="{{ $slotStart->format('H:i') }}" required></label>
<label>Duration (minutes)<input type="number" name="duration" min="15" max="240" value="{{ $slotMins }}" required></label>
<div class="actions"><button class="small">Save slot time</button></div></form></details>
</div>@endif
</article>
@empty<p class="muted">{{ !empty(array_filter($filters ?? [])) ? 'No slots match these dates.' : 'No upcoming availability.' }}</p>@endforelse
@include('platform::partials.pager', ['pager' => $slots])</section>
@endsection
