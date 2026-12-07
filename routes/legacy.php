<?php

use Illuminate\Support\Facades\Route;

/*
| Old WordPress upload URLs (search engines, shared links, and the PWA, which
| hard-codes the routes/content snapshot URLs) → 301 to /storage/uploads.
| Loaded without the web group, so the site gate and sessions don't apply.
*/
Route::get('wp-content/uploads/{path}', fn (string $path) => redirect('/storage/uploads/'.$path, 301)
    ->header('Access-Control-Allow-Origin', '*'))
    ->where('path', '[^?#]+\.[A-Za-z0-9]+')
    ->name('legacy.uploads');
