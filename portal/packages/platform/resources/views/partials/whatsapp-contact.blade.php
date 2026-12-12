{{-- Manual WhatsApp contact: opens WhatsApp for a number the viewer is permitted to see, with generic text. The user sends it. --}}
@php($digits = ltrim(preg_replace('/\D+/', '', (string) $phone), '0'))
@if(strlen($digits) >= 10)<a class="button secondary small" target="_blank" rel="noopener noreferrer" href="https://wa.me/{{ strlen($digits) === 10 ? '91'.$digits : $digits }}?text={{ rawurlencode('Hello, I am contacting you through HighEpsilon.') }}">{{ $label }}</a>@endif
