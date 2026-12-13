<?php

// Store-level settings that must never be hard-coded (CLAUDE.md §2).
// Admin-editable settings move to the `settings` table in a later phase.
return [
    'name' => env('STORE_NAME', env('APP_NAME', 'Store')),
    'currency' => env('STORE_CURRENCY', 'BDT'),
    // Stored timestamps are UTC (config/app.php). This is for display only.
    'display_timezone' => env('STORE_DISPLAY_TIMEZONE', 'Asia/Dhaka'),
];
