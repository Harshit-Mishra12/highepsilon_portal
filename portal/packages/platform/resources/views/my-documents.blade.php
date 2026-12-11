@extends('platform::layout')
@section('content')
@php($tz = config('workspace.display_timezone'))
<h2>My documents</h2>
<p class="muted">Applications you prepare yourself. Only you can see them.</p>
<p><a class="button" href="/my-documents/create">New application</a></p>
<section class="card">@forelse($drafts as $draft)<p><a href="/my-documents/{{ $draft->id }}"><strong>{{ $draft->title }}</strong></a><br><span class="hint">Last saved {{ \Illuminate\Support\Carbon::parse($draft->updated_at, 'UTC')->timezone($tz)->format('d M Y H:i') }} IST</span></p>@empty<p>You have not started an application yet.</p>@endforelse
{{ $drafts->links() }}</section>
@endsection
