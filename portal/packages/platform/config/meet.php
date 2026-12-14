<?php

// ADR-005: one Google Meet link per lawyer and client. none (default) | google | simulator (never in production).
return [
    'driver' => env('MEET_DRIVER', 'none'),
    'client_id' => env('GOOGLE_MEET_CLIENT_ID'),
    'client_secret' => env('GOOGLE_MEET_CLIENT_SECRET'),
    'refresh_token' => env('GOOGLE_MEET_REFRESH_TOKEN'),
];
