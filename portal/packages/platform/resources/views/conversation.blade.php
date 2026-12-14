@extends('platform::layout')
@section('content')
<p><a href="/messages">← Messages</a></p>
<h2>{{ $conversation->title }}</h2><p class="muted">{{ $practice }} · members now: {{ $members->implode(', ') }}</p>
<div id="chat" data-conversation="{{ $conversation->id }}" data-last="{{ $messages->last()['id'] ?? 0 }}" @if($realtime) data-key="{{ $realtime['key'] }}" data-host="{{ $realtime['host'] }}" data-port="{{ $realtime['port'] }}" data-scheme="{{ $realtime['scheme'] }}" @endif>
<p id="chat-state" class="hint" aria-live="polite">@if($realtime) Connecting for live updates… @else Live updates are not configured; new messages are checked periodically. @endif</p>
<div class="chat-log" id="chat-log" aria-live="polite">
@foreach($messages as $message)<div class="chat-message @if($message['mine']) mine @endif" data-id="{{ $message['id'] }}"><small>{{ $message['sender'] }} · {{ $message['at'] }} IST</small>@if($message['body'])<div class="prewrap">{!! preg_replace('~https://meet\.(google\.com|example\.test)/[a-z0-9-]+~', '<a href="$0" target="_blank" rel="noopener noreferrer">$0</a>', e($message['body'])) !!}</div>@endif @if($message['file'])<a href="{{ $message['file']['url'] }}">📎 {{ $message['file']['name'] }}</a>@endif</div>@endforeach
</div>
<form method="post" action="/messages/{{ $conversation->id }}" id="chat-form">@csrf
<input type="hidden" name="client_message_id" value="{{ \Illuminate\Support\Str::uuid() }}">
<label>Message<textarea name="body" id="chat-body" maxlength="5000" rows="3"></textarea></label>
@if($files->isNotEmpty())<label>Attach a scanned file (optional)<select name="stored_file_id"><option value="">No attachment</option>@foreach($files as $file)<option value="{{ $file->id }}">{{ $file->original_name }}</option>@endforeach</select></label><p class="hint">Attaching a file gives every current member of this conversation access to it.</p>@endif
<button>Send</button></form>
@if($meet ?? false)<form method="post" action="/messages/{{ $conversation->id }}/meet" class="actions">@csrf<input type="hidden" name="client_message_id" value="{{ \Illuminate\Support\Str::uuid() }}"><button class="secondary">Send Google Meet link</button><button class="secondary small" name="replace" value="1">Send a new link</button><span class="hint">Sends the meeting link to everyone in this conversation.</span></form>@endif</div>
<script src="{{ asset('js/chat.js') }}" defer></script>
@endsection
