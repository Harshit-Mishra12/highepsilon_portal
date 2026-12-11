<?php

return [
    // Development processing limit; production owner-approved constraints remain a release input.
    'max_kilobytes' => (int) env('CREDENTIAL_MAX_KB', 10240),
    // false = uploads are accepted without a malware check. Must be an explicit choice; the default is to scan.
    'scanning' => (bool) env('UPLOAD_SCANNING', true),
    'scanner_binary' => env('CLAMSCAN_BINARY'),
    'scanner_database' => env('CLAMAV_DATABASE_DIRECTORY'),
];
