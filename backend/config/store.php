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
    // Order references look like ORD-7K3Q9M. Letters/digits only, up to 8 characters.
    'order_prefix' => substr((string) preg_replace('/[^A-Z0-9]/', '', strtoupper((string) env('STORE_ORDER_PREFIX', 'ORD'))), 0, 8) ?: 'ORD',
    // Theme for a fresh install (docs/THEME_SYSTEM.md). Changed later in Appearance → Themes.
    'default_theme' => env('STORE_DEFAULT_THEME', 'baby'),
    // Shared secret the storefront uses for on-demand revalidation after Appearance → Publish.
    'revalidate_url' => env('STOREFRONT_REVALIDATE_URL'),
    'revalidate_secret' => env('STOREFRONT_REVALIDATE_SECRET'),
    'storefront_url' => rtrim((string) env('STOREFRONT_URL', 'http://localhost:3000'), '/'),
];
