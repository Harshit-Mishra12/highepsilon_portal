@extends('platform::layout')
@section('content')
<h2>Platform settings</h2><p class="muted">Owner-supplied values only. Leave a field empty until the approved value is available; empty values are shown as not configured.</p>
<form method="post" class="card">@csrf @foreach($keys as $key => $meta)<label>{{ $meta['label'] }}@if($meta['type']==='url')<input type="url" name="{{ $key }}" value="{{ old($key, $values[$key] ?? '') }}">@else<textarea name="{{ $key }}">{{ old($key, $values[$key] ?? '') }}</textarea>@endif</label>@endforeach<button>Save settings</button></form>
@endsection
