@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<p style="margin:0 0 10px"><a href="/lawyers">← Back to lawyers</a></p>

<div class="dash-head">
  <div class="lawyer-card-head">
    <span class="messenger-avatar" style="width:48px;height:48px;font-size:18px" aria-hidden="true">{{ mb_strtoupper(mb_substr($profile['display_name'], 0, 1)) }}</span>
    <div>
      <h2>{{ $profile['display_name'] }}</h2>
      <p class="dash-sub"><span>{{ $profile['city'] }}, {{ $profile['district'] }}</span> · <span class="id-pill">{{ $publicId }}</span></p>
    </div>
  </div>
  <span class="fee-pill">from INR {{ \HighEpsilon\Platform\Support\Money::format($profile['consultation_fee_minor']) }}</span>
</div>

<div class="dash-grid">
  <section class="card compact-card">
    <h3>Professional profile</h3>
    <div class="area-tags" style="margin-bottom:12px">
      @foreach($profile['legal_areas'] as $area)<span class="area-pill">{{ $area }}</span>@endforeach
    </div>
    <dl class="profile-facts">
      <div><dt>Courts</dt><dd>{{ implode(', ', $profile['courts']) }}</dd></div>
      <div><dt>Languages</dt><dd>{{ implode(', ', $profile['languages']) }}</dd></div>
      <div><dt>Experience</dt><dd>{{ $profile['experience_years'] }} years (self-declared)</dd></div>
      <div><dt>Qualifications</dt><dd>{{ $profile['qualifications'] }}</dd></div>
      <div><dt>Consultation</dt><dd>{{ collect($profile['consultation_modes'])->map(fn ($m) => $modes[$m] ?? $m)->implode(', ') }}</dd></div>
      @if($profile['office_address'])<div><dt>Office address</dt><dd class="prewrap">{{ $profile['office_address'] }}</dd></div>@endif
    </dl>
    @if($profile['practice_summary'])
      <hr class="card-sep">
      <p class="prewrap" style="margin:0;color:var(--text);font-size:14px;line-height:1.55">{{ $profile['practice_summary'] }}</p>
    @endif
  </section>

  <section class="card compact-card">
    <h3>Upcoming availability (IST)</h3>
    @if($bookable)
      <div class="notice compact-notice">PAYMENT SIMULATOR — booking uses a simulated payment; no real money moves. Prices add {{ config('workspace.simulated_tax_percent') }}% simulated tax.</div>
    @elseif(\HighEpsilon\Platform\Api\Chrome::payments() !== 'none')
      <p class="hint">Sign in with a verified Client account to book.</p>
    @else
      <p class="hint">Online booking and payment are not yet enabled.</p>
    @endif
    @forelse($slots as $slot)
      @php($sStart = \Illuminate\Support\Carbon::parse($slot->starts_at)->timezone($tz))
      <div class="pub-slot">
        <div>
          <strong>{{ $sStart->format('D d M Y · H:i') }} IST</strong>
          <small>{{ $modes[$slot->mode] ?? $slot->mode }} · INR {{ \HighEpsilon\Platform\Support\Money::format($slot->fee_minor) }}</small>
        </div>
        @if($bookable)
          <form method="post" action="/slots/{{ $slot->id }}/book" style="margin:0">@csrf<button class="small">Book and pay</button></form>
        @endif
      </div>
    @empty
      <p class="muted" style="margin:0">No published availability.</p>
    @endforelse
  </section>
</div>
@endsection
