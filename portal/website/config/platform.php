<?php

return ['surface' => 'website', 'login_types' => ['lawyer', 'client', 'staff'], 'title' => 'Lawyer & Client Portal',
    'website_url' => env('WEBSITE_URL', 'http://127.0.0.1:8000'), 'admin_url' => env('ADMIN_URL', 'http://127.0.0.1:8002'),
    // Backend REST API (Admin project, ADR-003). The Website reads and writes all data through it.
    'api_url' => env('BACKEND_API_URL', 'http://127.0.0.1:8082/api/v1'), 'api_timeout' => (int) env('BACKEND_API_TIMEOUT', 60)];
