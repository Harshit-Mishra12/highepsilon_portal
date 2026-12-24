@if(($onboarding ?? null) && (($onboarding['done'] ?? 0) < ($onboarding['total'] ?? 0) || ! ($onboarding['visible'] ?? true)))
@php($labels = ['done' => 'Done', 'current' => 'Do this now', 'waiting' => 'Waiting', 'attention' => 'Needs attention', 'todo' => 'Later'])
<section class="card journey compact-card" aria-labelledby="journey-title">
<div class="card-head">
  <div>
    <p class="journey-count">Getting listed · {{ $onboarding['done'] }} of {{ $onboarding['total'] }} steps done</p>
    <h3 id="journey-title" style="margin:0">{{ $onboarding['headline'] }}</h3>
  </div>
  @if($onboarding['action'])<a class="button small" href="{{ $onboarding['action']['web'] }}">{{ $onboarding['action']['label'] }} →</a>@endif
</div>
<div class="journey-bar" role="progressbar" aria-valuenow="{{ $onboarding['done'] }}" aria-valuemin="0" aria-valuemax="{{ $onboarding['total'] }}" aria-label="Steps done"><span style="width:{{ (int) round($onboarding['done'] / $onboarding['total'] * 100) }}%"></span></div>
<p class="muted" style="margin:0">{{ $onboarding['hint'] }}</p>
<details @if(!$onboarding['visible']) open @endif><summary>All steps</summary><ol>
@foreach($onboarding['steps'] as $i => $step)
<li class="journey-{{ $step['state'] }}" @if(!in_array($step['state'], ['done', 'todo'], true)) aria-current="step" @endif><span class="journey-dot" aria-hidden="true">{{ $step['state'] === 'done' ? '✓' : $i + 1 }}</span>
<span class="journey-title">{{ $step['title'] }}<small>{{ $step['by'] === 'admin' ? 'Admin' : 'You' }}</small></span><span class="journey-state">{{ $labels[$step['state']] }}</span></li>
@endforeach
</ol></details>
</section>
@endif
