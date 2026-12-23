@extends('platform::layout')
@section('content')
@php($v = fn ($key, $default = '') => old($key, is_array($draft[$key] ?? null) ? implode(', ', $draft[$key]) : ($draft[$key] ?? $default)))
<h2>Public profile</h2><p class="muted">You edit a private draft. Only an administrator-approved revision you consented to publish appears in the directory.</p>
@if($onboarding ?? null)@include('platform::partials.onboarding')@endif
<div class="status-grid"><article><span>DRAFT STATUS</span><strong>{{ str_replace('_',' ', $profile->status ?? 'not started') }}</strong></article><article><span>PUBLISHED</span><strong>{{ $published ? 'Revision '.$profile->published_revision.($profile->visible ? '' : ' (hidden)') : 'Not published' }}</strong></article><article><span>CREDENTIALS</span><strong>{{ $approved ? 'Approved' : 'Not approved' }}</strong></article></div>
@if($profile?->review_reason)<div class="notice">Latest review note: {{ $profile->review_reason }}</div>@endif
@if(!$approved)<div class="notice">You can prepare a draft, but publication requires approved credentials.</div>@endif
<form method="post" action="/profile" class="card compact-form">@csrf<input type="hidden" name="revision" value="{{ $profile->revision ?? '' }}">
<div class="grid-2">
<label>Name shown publicly<input name="display_name" value="{{ $v('display_name', auth()->user()->name) }}" required maxlength="150"></label>
<label>Public contact number (optional, shown only if published)<input name="public_phone" value="{{ $v('public_phone') }}" maxlength="30"></label>
</div>
<div class="grid-2">
<label>City<input name="city" value="{{ $v('city') }}" required></label>
<label>District<input name="district" value="{{ $v('district') }}" required></label>
</div>
<div class="grid-2">
<label>Languages (comma separated)<input name="languages" value="{{ $v('languages') }}" required></label>
<label>Years of experience (self-declared)<input type="number" name="experience_years" min="0" max="70" value="{{ $v('experience_years') }}" required></label>
</div>
<div class="grid-2">
<label>Legal areas (comma separated)<input name="legal_areas" value="{{ $v('legal_areas') }}" required></label>
<label>Courts / court levels (comma separated)<input name="courts" value="{{ $v('courts') }}" required></label>
</div>
<div class="grid-2">
<label>Office address (optional)<textarea name="office_address" rows="2" maxlength="500">{{ $v('office_address') }}</textarea></label>
<label>Qualifications<textarea name="qualifications" rows="2" required maxlength="1000">{{ $v('qualifications') }}</textarea></label>
</div>
<label>Practice summary<textarea name="practice_summary" rows="3" maxlength="3000">{{ $v('practice_summary') }}</textarea></label>
<div class="grid-2">
<fieldset><legend>Consultation modes</legend><div class="compact-checks">@foreach($modes as $key => $label)<label><span><input type="checkbox" name="consultation_modes[]" value="{{ $key }}" @checked(in_array($key, old('consultation_modes', $draft['consultation_modes'] ?? []), true))> {{ $label }}</span></label>@endforeach</div></fieldset>
<div><label>Default consultation fee (INR, before any approved tax)<input name="consultation_fee" inputmode="decimal" value="{{ old('consultation_fee', isset($draft['consultation_fee_minor']) ? \HighEpsilon\Platform\Support\Money::format($draft['consultation_fee_minor']) : '') }}" required></label>
<p class="hint" style="margin-top:6px">Fee changes apply to new availability only. Existing slots and bookings keep their recorded fee.</p></div>
</div>
<div class="actions"><button @disabled($profile?->status === 'pending_review')>Save private draft</button></div></form>
@if($profile && in_array($profile->status, ['draft','changes_requested']) && $approved)<form method="post" action="/profile/submit" class="card" id="submit">@csrf<input type="hidden" name="revision" value="{{ $profile->revision }}"><h3>Submit for publication</h3><label><span><input type="checkbox" name="publication_consent" value="1" required> I consent to publishing the fields above in the public directory, including my self-declared experience.</span></label><button>Submit for review</button></form>@endif
@if($published)<form method="post" action="/profile/visibility" class="card">@csrf<input type="hidden" name="visible" value="{{ $profile->visible ? 0 : 1 }}"><h3>Directory visibility</h3><p>Hiding stops new directory discovery; existing commitments remain.</p><button class="secondary">{{ $profile->visible ? 'Hide from directory' : 'Show in directory' }}</button> <a href="/lawyers/{{ auth()->user()->public_id }}">View public page</a></form>@endif
<p><a href="/availability">Manage availability →</a></p>
@endsection
