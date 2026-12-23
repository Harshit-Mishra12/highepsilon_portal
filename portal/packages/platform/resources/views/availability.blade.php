@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>Consultation availability</h2><p class="muted">Times are entered and shown in IST. Overlapping availability is rejected.</p>
@if(\HighEpsilon\Platform\Api\Chrome::payments() === 'none')<div class="notice">Online booking and payment are not enabled yet. Slots are visible on your published profile but cannot be booked until the payment provider is integrated.</div>@else<div class="notice">Clients can book open slots from your published public profile. Payments are simulated for testing.</div>@endif
@if($approved)<form method="post" action="/availability" class="card">@csrf<h3>Add availability</h3><label>Date<input type="date" name="date" required></label><label>Start time (IST)<input type="time" name="start" required></label><label>Duration (minutes)<input type="number" name="duration" min="15" max="240" value="30" required></label>
<label>Mode<select name="mode">@foreach($modes as $key => $label)<option value="{{ $key }}" @disabled(!empty($draft['consultation_modes']) && !in_array($key, $draft['consultation_modes'], true))>{{ $label }}</option>@endforeach</select></label>
<label>Fee for this slot (INR)<input name="fee" inputmode="decimal" value="{{ isset($draft['consultation_fee_minor']) ? \HighEpsilon\Platform\Support\Money::format($draft['consultation_fee_minor']) : '' }}" required></label><button>Add slot</button></form>
<form method="post" action="/availability/bulk" class="card" id="bulk-availability-form">@csrf<h3>Add multiple time slots (up to 90 days)</h3><p class="hint">Generate recurring consultation slots across a date range (e.g. next 30 or 60 days). Overlapping slots are skipped automatically.</p>
<div class="actions"><button type="button" class="secondary small" data-bulk-days="30">Next 30 days</button><button type="button" class="secondary small" data-bulk-days="60">Next 60 days</button></div>
<div class="grid-2"><label>From date<input type="date" name="start_date" id="bulk-start-date" value="{{ now($tz)->format('Y-m-d') }}" required></label><label>To date<input type="date" name="end_date" id="bulk-end-date" value="{{ now($tz)->addDays(29)->format('Y-m-d') }}" required></label></div>
<fieldset><legend>Days of week</legend><div class="actions">@foreach([1=>'Mon',2=>'Tue',3=>'Wed',4=>'Thu',5=>'Fri',6=>'Sat',0=>'Sun'] as $dNum => $dLabel)<label><span><input type="checkbox" name="days[]" value="{{ $dNum }}" checked> {{ $dLabel }}</span></label>@endforeach</div></fieldset>
<div class="grid-2"><label>Start time (IST)<input type="time" name="window_start" value="10:00" required></label><label>End time (IST)<input type="time" name="window_end" value="13:00" required></label></div>
<div class="grid-2"><label>Slot duration (minutes)<input type="number" name="duration" min="15" max="240" value="30" required></label><label>Mode<select name="mode">@foreach($modes as $key => $label)<option value="{{ $key }}" @disabled(!empty($draft['consultation_modes']) && !in_array($key, $draft['consultation_modes'], true))>{{ $label }}</option>@endforeach</select></label></div>
<label>Fee per slot (INR)<input name="fee" inputmode="decimal" value="{{ isset($draft['consultation_fee_minor']) ? \HighEpsilon\Platform\Support\Money::format($draft['consultation_fee_minor']) : '' }}" required></label><button>Add multiple slots</button></form>
<script>(function(){var f=document.getElementById('bulk-availability-form');if(!f)return;f.querySelectorAll('[data-bulk-days]').forEach(function(b){b.addEventListener('click',function(){var n=parseInt(b.dataset.bulkDays,10),s=document.getElementById('bulk-start-date'),e=document.getElementById('bulk-end-date'),base=s.value?new Date(s.value+'T00:00:00'):new Date();base.setDate(base.getDate()+n-1);e.value=base.toISOString().slice(0,10);});});})();</script>@else<div class="notice">Credential approval is required before adding availability.</div>@endif
<div class="card"><h3>Upcoming slots</h3>
<form method="get" action="/availability" class="actions" style="margin-bottom:14px;flex-wrap:wrap">
<label>From date<input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}"></label>
<label>To date<input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}"></label>
<button>Filter</button><a href="/availability">Clear</a>
</form>
@forelse($slots as $slot)
@php($slotStart = \Illuminate\Support\Carbon::parse($slot->starts_at)->timezone($tz))
@php($slotEnd = \Illuminate\Support\Carbon::parse($slot->ends_at)->timezone($tz))
@php($slotMins = max(15, (int) $slotStart->diffInMinutes($slotEnd)))
<div class="row-block">
<p>{{ $slotStart->format('D d M Y H:i') }}–{{ $slotEnd->format('H:i') }} IST · {{ $modes[$slot->mode] ?? $slot->mode }} · INR {{ \HighEpsilon\Platform\Support\Money::format($slot->fee_minor) }} · <span class="badge">{{ $slot->status }}</span></p>
@if($slot->status === 'open')<div class="actions"><form method="post" action="/availability/{{ $slot->id }}/cancel">@csrf<button class="secondary">Withdraw slot</button></form></div>
<details style="margin-top:6px"><summary>Edit date / time</summary><form method="post" action="/availability/{{ $slot->id }}/edit" class="grid-2" style="margin-top:8px">@csrf
<label>Date<input type="date" name="date" value="{{ $slotStart->format('Y-m-d') }}" required></label>
<label>Start time (IST)<input type="time" name="start" value="{{ $slotStart->format('H:i') }}" required></label>
<label>Duration (minutes)<input type="number" name="duration" min="15" max="240" value="{{ $slotMins }}" required></label>
<div><button class="small">Save slot time</button></div></form></details>@endif
</div>
@empty<p>{{ !empty(array_filter($filters ?? [])) ? 'No slots match these dates.' : 'No upcoming availability.' }}</p>@endforelse</div>
@endsection
