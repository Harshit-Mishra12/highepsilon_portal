@extends('platform::layout')
@section('content')
<h2>Subscription plan versions</h2><div class="notice">Plan versions are drafts until you offer them. Purchases work only through the payment simulator for now; real collection needs approved provider access. Published versions cannot be edited: add a new version and withdraw the old one.</div>
@foreach($plans as $plan)<article class="card"><h3>{{ $plan->name }} · version {{ $plan->id }}</h3><p>{{ $plan->term }} · INR {{ \HighEpsilon\Platform\Support\Money::format($plan->price_minor) }} · {{ $plan->lawyer_seats }} lawyer seats · {{ $plan->active ? 'Offered for purchase' : 'Draft' }}</p><form method="post" action="/plans/{{ $plan->id }}/{{ $plan->active ? 'deactivate' : 'activate' }}" class="actions">@csrf<button class="secondary">{{ $plan->active ? 'Withdraw' : 'Offer for purchase' }}</button></form></article>@endforeach
@include('platform::partials.pager', ['pager' => $plans])
<h3>Create a new immutable draft version</h3><form method="post">@csrf<label>Plan name<input name="name" required maxlength="150"></label><label>Term<select name="term"><option>monthly</option><option>yearly</option></select></label><label>Price (INR)<input name="amount" required inputmode="decimal"></label><label>Lawyer seats<input type="number" name="lawyer_seats" required min="1"></label><button>Save draft version</button></form>
@endsection
