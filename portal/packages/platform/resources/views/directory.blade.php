@extends('platform::layout')
@section('content')
<div class="dash-head">
  <div>
    <h2>Find a lawyer</h2>
    <p class="dash-sub">Browsing is free. Profiles show administrator-approved fields the lawyer consented to publish. Experience is self-declared.</p>
  </div>
  <span class="id-pill">{{ $profiles->total() }} {{ $profiles->total() === 1 ? 'lawyer' : 'lawyers' }}</span>
</div>

<form method="get" class="card filter-card"><div class="filter-grid">
  <label>Lawyer name<input type="search" name="name" maxlength="100" placeholder="e.g. Harish Pandey" value="{{ $filters['name'] ?? '' }}"></label>
  @foreach(['city'=>'City','district'=>'District','area'=>'Legal area','language'=>'Language','court'=>'Court level'] as $key=>$label)
    <label>{{ $label }}<input name="{{ $key }}" value="{{ $filters[$key] ?? '' }}"></label>
  @endforeach
  <label>Mode<select name="mode"><option value="">Any</option>@foreach($modes as $key=>$label)<option value="{{ $key }}" @selected(($filters['mode'] ?? '')===$key)>{{ $label }}</option>@endforeach</select></label>
  <div class="filter-actions"><button class="small">Search</button>@if(array_filter($filters ?? []))<a href="/lawyers">Clear</a>@endif</div>
</div></form>

@if($profiles->isEmpty())
  <div class="card compact-card"><p class="muted" style="margin:0">No published profiles match these filters.</p></div>
@else
  <div class="lawyer-grid">
    @foreach($profiles as $profile)
      <article class="card lawyer-card">
        <div class="lawyer-card-head">
          <span class="messenger-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($profile['display_name'], 0, 1)) }}</span>
          <div class="lawyer-card-title">
            <h3>{{ $profile['display_name'] }}</h3>
            <p>{{ $profile['city'] }}, {{ $profile['district'] }}</p>
          </div>
          @isset($profile['consultation_fee_minor'])
            <span class="fee-pill">from INR {{ \HighEpsilon\Platform\Support\Money::format($profile['consultation_fee_minor']) }}</span>
          @endisset
        </div>
        <div class="area-tags">
          @foreach($profile['legal_areas'] as $area)<span class="area-pill">{{ $area }}</span>@endforeach
        </div>
        <p class="lawyer-meta"><strong>Languages:</strong> {{ implode(', ', $profile['languages']) }} · <strong>Experience:</strong> {{ $profile['experience_years'] }} years (self-declared)</p>
        @if(!empty($profile['courts']))<p class="lawyer-meta"><strong>Courts:</strong> {{ implode(', ', $profile['courts']) }}</p>@endif
        <div class="lawyer-card-foot">
          <span class="hint">{{ collect($profile['consultation_modes'] ?? [])->map(fn ($m) => ucfirst($m))->implode(' · ') }}</span>
          <a class="button small" href="/lawyers/{{ $profile['public_id'] }}">View profile →</a>
        </div>
      </article>
    @endforeach
  </div>
@endif

@include('platform::partials.pager', ['pager' => $profiles])
@endsection
