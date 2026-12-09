@extends('platform::layout')
@section('content')
<h2>Public profile reviews</h2><p class="muted">Only consented, reviewed revisions of approved active lawyers are published.</p>
<div class="actions">@foreach(['pending_review'=>'Pending review','published'=>'Published','changes_requested'=>'Changes requested','draft'=>'Unsubmitted drafts'] as $key=>$label)<a href="/profiles?status={{ $key }}" @if($status===$key) aria-current="page" @endif>{{ $label }}</a>@endforeach</div>
@forelse($profiles as $profile)<article class="card"><h3>{{ $profile->name }}</h3><p>{{ $profile->public_id }} · revision {{ $profile->revision }} · account {{ $profile->account_status }}</p><span class="badge">{{ str_replace('_',' ',$profile->status) }}</span><p><a href="/profiles/{{ $profile->id }}">Open →</a></p></article>@empty<div class="card">No profiles in this state.</div>@endforelse
@include('platform::partials.pager', ['pager' => $profiles])
@endsection
