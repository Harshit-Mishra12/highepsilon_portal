@extends('platform::layout')
@section('content')
<h2>Platform overview</h2><p class="muted">Counts only. Payments, subscriptions billing and consultation transactions appear here once the payment provider is integrated.</p>
<div class="status-grid">@foreach($stats as $label => $value)<article><span>{{ strtoupper($label) }}</span><strong>{{ $value }}</strong></article>@endforeach</div>
@endsection
