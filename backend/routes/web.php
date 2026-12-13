<?php

use Illuminate\Support\Facades\Route;

// This Laravel app serves the API and the admin panel only; the public
// storefront is the Next.js app in /frontend.
Route::redirect('/', '/admin');
