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
    // Storefront endpoint called for on-demand revalidation after Appearance → Publish.
    'revalidate_url' => env('STOREFRONT_REVALIDATE_URL'),
    // Server-to-server secret shared with the Next.js storefront (never sent to browsers).
    // Used both ways: Laravel → storefront revalidation, and storefront → Laravel draft reads
    // while an editor is previewing. Must be at least 32 characters; empty disables both.
    'storefront_secret' => env('STOREFRONT_SECRET', env('STOREFRONT_REVALIDATE_SECRET')),
    'storefront_url' => rtrim((string) env('STOREFRONT_URL', 'http://localhost:3000'), '/'),
];
