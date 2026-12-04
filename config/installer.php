<?php

return [
    // Treat the application as installed even without storage/installed.lock
    // (test suites, or apps installed before the installer existed).
    'assume_installed' => (bool) env('DK_INSTALLED', false),

    // Optional token asked by the web installer before step 1 (spec 07 §6).
    'token' => env('DK_INSTALL_TOKEN'),

    // Migrations run per web request (keeps shared-hosting time limits).
    'migrations_per_request' => 8,
];
