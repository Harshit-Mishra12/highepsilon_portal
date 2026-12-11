@extends('platform::layout')
@section('content')
@php($me = auth()->user())
<h2>Plans &amp; pricing</h2>
<p class="muted">Browsing lawyers is free for everyone. Plans are bought by a lawyer's practice and decide how many lawyer seats it can use. Clients pay only for the consultations they book.</p>
@if($simulated)<div class="notice">SAMPLE PLANS — these prices are placeholders and payments are simulated (no real money). Prices exclude {{ $tax }}% simulated tax.</div>@endif
<div class="plan-grid">
@forelse($plans as $plan)
  <article class="plan-card @if($loop->index === 1) featured @endif">
    @if($loop->index === 1)<span class="badge">Most chosen</span>@endif
    <h3>{{ $plan->name }}</h3>
    <div class="price">INR {{ \HighEpsilon\Platform\Support\Money::format($plan->price_minor) }} <small>/ {{ $plan->term === 'yearly' ? 'year' : 'month' }}</small></div>
    <ul><li>{{ $plan->lawyer_seats }} lawyer seat{{ $plan->lawyer_seats > 1 ? 's' : '' }}</li><li>Cases, clients, files and drafts</li><li>Client chat and consultations</li></ul>
    <div class="actions">
      @if(! $me)<a class="button" href="/register/lawyer">Start as a lawyer</a>
      @elseif($me->account_type === 'lawyer' && $me->email_verified_at)<a class="button" href="/practices">Choose a practice to subscribe</a>
      @elseif($me->account_type === 'lawyer')<span class="muted">Verify your email to subscribe.</span>
      @else<a class="button secondary" href="/lawyers">Find a lawyer</a>@endif
    </div>
  </article>
@empty
  <p>No plans are offered at the moment.</p>
@endforelse
</div>
@guest<p class="muted">Already registered? <a href="/login">Sign in</a> to subscribe.</p>@endguest
@if($me && $me->account_type === 'lawyer')<p class="muted">Subscribe from <strong>Practices → your practice → Plan &amp; billing</strong>. Only a practice's firm administrator can purchase.</p>@endif
@endsection
