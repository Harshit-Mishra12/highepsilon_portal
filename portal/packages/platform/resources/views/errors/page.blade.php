{{-- One friendly page for every error, in both apps. Self-contained so it still works when something else is broken. --}}
@php
    $status = isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500;
    [$title, $text] = match (true) {
        $status === 401 => ['Please sign in', 'Sign in to continue.'],
        $status === 403 => ['You can’t do this yet', 'Your account does not have permission for this.'],
        $status === 404 => ['Page not found', 'This page does not exist, or you do not have access to it.'],
        $status === 409 => ['That couldn’t be done', 'Something changed since you opened the page. Go back, refresh and try again.'],
        $status === 419 => ['This page expired', 'It was open for too long. Go back, refresh the page and try again.'],
        $status === 429 => ['Too many attempts', 'Please wait a minute, then try again.'],
        $status === 503 => ['Service unavailable', 'The service is temporarily unavailable. Please try again shortly.'],
        $status >= 500 => ['Something went wrong', 'The problem is on our side. Please try again in a moment.'],
        default => ['That couldn’t be done', 'The request could not be completed. Go back and try again.'],
    };
    // Show the reason written by the app. Framework wording and server faults stay hidden.
    $reason = isset($exception) ? trim($exception->getMessage()) : '';
    if (in_array($status, [403, 409, 422, 503], true) && ! in_array($reason, ['', 'Forbidden', 'This action is unauthorized.', 'Service Unavailable'], true)) {
        $text = $reason;
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>HighEpsilon — {{ $title }}</title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f5f4ee;color:#101c2e;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;padding:24px;box-sizing:border-box}
main{background:#fff;border:1px solid #e4e1d8;border-top:4px solid #b08d4f;border-radius:12px;max-width:480px;width:100%;padding:32px;box-sizing:border-box}
h1{font-size:1.5rem;margin:0 0 12px}
p{line-height:1.6;margin:0 0 24px}
a{display:inline-block;padding:10px 18px;border-radius:8px;border:1px solid #101c2e;text-decoration:none;color:#101c2e;margin:0 8px 8px 0}
a.primary{background:#101c2e;color:#fff}
</style>
</head>
<body>
<main role="alert">
<h1>{{ $title }}</h1>
<p>{{ $text }}</p>
@if($status === 401)<a class="primary" href="{{ url('/login') }}">Sign in</a>@else<a class="primary" href="{{ url()->previous() }}">Go back</a><a href="{{ url('/dashboard') }}">Go to dashboard</a>@endif
</main>
</body>
</html>
