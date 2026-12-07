<?php

use App\Providers\AppApiServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\CommunityServiceProvider;
use App\Providers\HikeCommunityServiceProvider;
use App\Providers\MobileServiceProvider;
use App\Providers\NotificationServiceProvider;
use App\Providers\OpenDataServiceProvider;
use App\Providers\PerformanceServiceProvider;
use App\Providers\SafetyServiceProvider;
use App\Providers\SeoServiceProvider;

return [
    AppServiceProvider::class,
    MobileServiceProvider::class,
    CommunityServiceProvider::class,
    PerformanceServiceProvider::class,
    NotificationServiceProvider::class,
    SeoServiceProvider::class,
    SafetyServiceProvider::class,
    HikeCommunityServiceProvider::class,
    OpenDataServiceProvider::class,
    AppApiServiceProvider::class,
];
