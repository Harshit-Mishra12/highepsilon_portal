@extends('platform::layout')
@section('content')
<h2>{{ $title }}</h2>
<div class="notice">Save these recovery codes now in a safe place. Each works once if you lose your phone. They will not be shown again.</div>
<section class="card"><div class="grid-2">@foreach($codes as $code)<code style="font-size:16px;padding:8px 10px">{{ $code }}</code>@endforeach</div></section>
<p><a class="button" href="/security">Back to sign-in security</a></p>
@endsection
