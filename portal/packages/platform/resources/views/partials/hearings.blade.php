@if($hearings)
@php($tz = config('workspace.display_timezone'))
@php($f = $hearings['filters'])
<section class="card" id="hearings"><h3>Hearings</h3>
<form method="get" action="/dashboard" class="filters">
<label>When<select name="when">@foreach($hearings['periods'] as $key => $label)<option value="{{ $key }}" @selected($f['when'] === $key)>{{ $label }}</option>@endforeach</select></label>
@if(count($hearings['practices']) > 1)<label>Practice<select name="practice"><option value="">All practices</option>@foreach($hearings['practices'] as $practice)<option value="{{ $practice->id }}" @selected((int) $f['practice'] === (int) $practice->id)>{{ $practice->name }}</option>@endforeach</select></label>@endif
<label>Search<input type="search" name="q" maxlength="100" value="{{ $f['q'] }}" placeholder="Case, court or venue"></label>
<button>Apply</button>@if($f['when'] !== 'upcoming' || $f['practice'] || $f['q'] !== '')<a href="/dashboard">Clear</a>@endif
</form>
@forelse($hearings['list'] as $event)<article class="hearing-row"><strong>{{ \Illuminate\Support\Carbon::parse($event->starts_at)->timezone($tz)->format('D d M Y, H:i') }} IST</strong>
<a href="/practices/{{ $event->practice_id }}/cases/{{ $event->legal_case_id }}">{{ $event->title }} · {{ $event->reference }} — {{ $event->case_title }}</a>
<span class="muted">{{ $event->court }}@if($event->venue) · {{ $event->venue }}@endif · {{ $event->practice_name }}</span></article>
@empty<p class="muted">No hearings match. Add a hearing from a case page.</p>@endforelse
@include('platform::partials.pager', ['pager' => $hearings['list']])
</section>
@endif
