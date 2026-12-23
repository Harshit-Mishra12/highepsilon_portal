@extends('platform::layout')
@section('content')
<p><a href="/dashboard">← Back to Dashboard</a></p>
<h2>All hearings</h2>
@include('platform::partials.hearings')
@endsection
