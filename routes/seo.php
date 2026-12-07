<?php

use App\Http\Controllers\SeoController;
use Illuminate\Support\Facades\Route;

/*
| Crawler files. Loaded without the web group (no session, no site gate), so
| robots.txt is reachable on the gated staging site and says "Disallow: /".
*/
Route::get('robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('sitemap.xml', [SeoController::class, 'sitemapIndex'])->name('seo.sitemap');
Route::get('sitemaps/{type}.xml', [SeoController::class, 'sitemap'])->where('type', '[a-z]+')->name('seo.sitemap.type');
Route::get('llms.txt', [SeoController::class, 'llms'])->name('seo.llms');
Route::get('llms-full.txt', [SeoController::class, 'llmsFull'])->name('seo.llms_full');

// Legacy Rank Math sitemap URLs
Route::get('sitemap_index.xml', fn () => redirect('/sitemap.xml', 301));
Route::get('{file}', fn () => redirect('/sitemap.xml', 301))->where('file', '[a-z_]+-sitemap\d*\.xml');
