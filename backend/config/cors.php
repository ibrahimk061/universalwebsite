<?php

/*
 * The store's browser code never calls the API directly (the Next.js server
 * does, docs/ARCHITECTURE.md), so cross-origin browser calls are allowed
 * only from the storefront itself, not from any site.
 */
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter([rtrim((string) env('STOREFRONT_URL', 'http://localhost:3000'), '/')])),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 3600,
    'supports_credentials' => false,
];
