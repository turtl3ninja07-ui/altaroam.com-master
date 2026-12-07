<?php

namespace App\Admin;

use App\Http\Controllers\Admin\ResourceController;
use Illuminate\Support\Facades\Route;

/** All generic admin resources, keyed by URL slug. */
class Registry
{
    /** @var array<string, class-string<resource>> */
    public const RESOURCES = [
        'routes' => Resources\RouteResource::class,
        'refuges' => Resources\RefugeResource::class,
        'guides' => Resources\GuideResource::class,
        'actions' => Resources\ActionResource::class,
        'organizations' => Resources\OrganizationResource::class,
        'landscapes' => Resources\LandscapeResource::class,
        'pages' => Resources\PageResource::class,
        'route-regions' => Resources\RouteRegionResource::class,
        'route-collections' => Resources\RouteCollectionResource::class,
        'refuge-regions' => Resources\RefugeRegionResource::class,
        'activities' => Resources\ActivityResource::class,
        'action-categories' => Resources\ActionCategoryResource::class,
        'organization-types' => Resources\OrganizationTypeResource::class,
        'organization-categories' => Resources\OrganizationCategoryResource::class,
        'water-points' => Resources\WaterPointResource::class,
        'trail-reports' => Resources\TrailReportResource::class,
        'water-reports' => Resources\WaterReportResource::class,
        'hike-logs' => Resources\HikeLogResource::class,
        'outings' => Resources\OutingResource::class,
        'user-reports' => Resources\UserReportResource::class,
        'emergency-cards' => Resources\EmergencyCardResource::class,
        'hazard-alerts' => Resources\HazardAlertResource::class,
        'users' => Resources\UserResource::class,
        'newsletter' => Resources\NewsletterResource::class,
        'contact-messages' => Resources\ContactMessageResource::class,
        'redirects' => Resources\RedirectResource::class,
        'refuge-requests' => Resources\RefugeRequestResource::class,
        'events' => Resources\EventResource::class,
        'event-registrations' => Resources\EventRegistrationResource::class,
        'partners' => Resources\LocalPartnerResource::class,
        'partner-inquiries' => Resources\PartnerInquiryResource::class,
    ];

    public static function make(string $slug): Resource
    {
        $class = self::RESOURCES[$slug] ?? abort(404);

        return app($class);
    }

    /** Registers index/create/store/edit/update/destroy/action routes named admin.{slug}.* */
    public static function routes(): void
    {
        foreach (self::RESOURCES as $slug => $class) {
            Route::prefix($slug)->name("{$slug}.")->group(function () use ($slug) {
                $c = ResourceController::class;
                Route::get('/', [$c, 'index'])->name('index')->defaults('resource', $slug);
                Route::get('create', [$c, 'create'])->name('create')->defaults('resource', $slug);
                Route::post('/', [$c, 'store'])->name('store')->defaults('resource', $slug);
                Route::get('{id}', [$c, 'edit'])->name('edit')->whereNumber('id')->defaults('resource', $slug);
                Route::put('{id}', [$c, 'update'])->name('update')->whereNumber('id')->defaults('resource', $slug);
                Route::delete('{id}', [$c, 'destroy'])->name('destroy')->whereNumber('id')->defaults('resource', $slug);
                Route::post('{id}/action/{action}', [$c, 'action'])->name('action')->whereNumber('id')->defaults('resource', $slug);
            });
        }
    }
}
