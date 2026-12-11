@extends('platform::layout')
@section('content')
<h2>Platform overview</h2><p class="muted">Counts only. Payments, subscriptions billing and consultation transactions appear here once the payment provider is integrated.</p>
<div class="status-grid">@foreach($stats as $label => $value)<article><span>{{ strtoupper($label) }}</span><strong>{{ $value }}</strong></article>@endforeach</div>
@if($health)
<h3>System status</h3>
<div class="notice {{ $health['overall'] === 'ok' ? 'success' : ($health['overall'] === 'fail' ? 'error' : '') }}" data-testid="system-status">{{ ['ok' => 'All checks passed', 'warn' => 'Needs attention', 'fail' => 'Something is failing'][$health['overall']] }}. <a href="/health">Open system health</a></div>
@foreach($health['attention'] as $check)<p><strong>{{ $check['name'] }}</strong> <span class="badge">{{ strtoupper($check['status']) }}</span> {{ $check['detail'] }}</p>@endforeach
@endif
@endsection
