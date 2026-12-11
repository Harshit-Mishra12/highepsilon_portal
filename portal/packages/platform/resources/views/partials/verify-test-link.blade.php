{{-- TESTING AID (remove before release): shows the verification link under the status notice. Fed by Chrome::verifyLink(), local env only. --}}
@php($testLink = \HighEpsilon\Platform\Api\Chrome::verifyLink())
@if($testLink)<div class="notice" role="note"><strong>Testing only:</strong> verification link (will be removed later) — <a href="{{ $testLink }}">{{ $testLink }}</a></div>@endif
