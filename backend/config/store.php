<?php

// Store-level settings that must never be hard-coded (CLAUDE.md §2).
// Admin-editable settings move to the `settings` table in a later phase.
return [
    'name' => env('STORE_NAME', env('APP_NAME', 'Store')),
    'currency' => env('STORE_CURRENCY', 'BDT'),
    'currency_symbol' => env('STORE_CURRENCY_SYMBOL', '৳'),
    // Stored timestamps are UTC (config/app.php). This is for display only.
    'display_timezone' => env('STORE_DISPLAY_TIMEZONE', 'Asia/Dhaka'),
    // Public storefront origin, used for links in emails (e.g. password reset).
    'storefront_url' => rtrim((string) env('STOREFRONT_URL', 'http://localhost:3000'), '/'),
];
