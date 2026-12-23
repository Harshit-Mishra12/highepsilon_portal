@extends('platform::layout')
@section('content')
<div id="chat" class="messenger-shell" data-conversation="{{ $conversation->id }}" data-last="{{ $messages->last()['id'] ?? 0 }}" @if($realtime) data-key="{{ $realtime['key'] }}" data-host="{{ $realtime['host'] }}" data-port="{{ $realtime['port'] }}" data-scheme="{{ $realtime['scheme'] }}" @endif>
  <header class="messenger-head">
    <div class="messenger-peer">
      <a href="/messages" class="messenger-back" title="All messages" aria-label="Back to messages">←</a>
      <span class="messenger-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($conversation->title, 0, 1)) }}</span>
      <div class="messenger-meta">
        <h2>{{ $conversation->title }}</h2>
        <p>{{ $practice }} · {{ $members->implode(', ') }} · <span id="chat-state" aria-live="polite">@if($realtime) Connecting… @else Periodic sync @endif</span></p>
      </div>
    </div>
    @if($meet ?? false)
      <form method="post" action="/messages/{{ $conversation->id }}/meet" class="messenger-meet">@csrf
        <input type="hidden" name="client_message_id" value="{{ \Illuminate\Support\Str::uuid() }}">
        <button class="secondary small">Send Google Meet link</button>
        @if(auth()->user()->account_type === 'lawyer')<button class="secondary small" name="replace" value="1" title="Generate a fresh meeting link">Send a new link</button>@endif
      </form>
    @endif
  </header>

  <div class="chat-log messenger-log" id="chat-log" aria-live="polite">
    @foreach($messages as $message)
      <div class="chat-message @if($message['mine']) mine @endif" data-id="{{ $message['id'] }}">
        <small>{{ $message['sender'] }} · {{ $message['at'] }} IST</small>
        @if($message['body'])<div class="prewrap">{!! preg_replace('~https://meet\.(google\.com|example\.test)/[a-z0-9-]+~', '<a href="$0" target="_blank" rel="noopener noreferrer">$0</a>', e($message['body'])) !!}</div>@endif
        @if($message['file'])<a class="chat-file" href="{{ $message['file']['url'] }}">📎 {{ $message['file']['name'] }}</a>@endif
      </div>
    @endforeach
  </div>

  <form method="post" action="/messages/{{ $conversation->id }}" id="chat-form" class="messenger-foot">@csrf
    <input type="hidden" name="client_message_id" value="{{ \Illuminate\Support\Str::uuid() }}">
    @if($files->isNotEmpty())
      <select name="stored_file_id" class="messenger-attach" title="Attach a scanned file (shared with all conversation members)" aria-label="Attach a scanned file">
        <option value="">📎 Attach file…</option>
        @foreach($files as $file)<option value="{{ $file->id }}">{{ $file->original_name }}</option>@endforeach
      </select>
    @endif
    <textarea name="body" id="chat-body" maxlength="5000" rows="1" placeholder="Type a message… (Enter to send, Shift+Enter for new line)" aria-label="Message"></textarea>
    <button class="messenger-send">Send</button>
  </form>
</div>
<script src="{{ asset('js/chat.js') }}" defer></script>
@endsection
