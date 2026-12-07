<?php

require_once __DIR__.'/MobileTestHelpers.php';

use App\Models\Organization;
use App\Models\TrailReport;
use App\Models\WaterPoint;
use App\Models\WaterReport;

beforeEach(function () {
    config(['mobile.site_url' => 'https://altaroam.com']);
});

it('returns route 3093 exactly as the legacy snapshot', function () {
    seedFixtureRoute3093();
    $expected = collect(mobileFixture('routes.json')['items'])->firstWhere('id', 3093);

    $response = $this->getJson(MOBILE_BASE.'/routes/3093', mobileHeaders());

    $response->assertOk();
    expect($response->json())->toBe($expected);
    // REST encoding: escaped slashes and unicode, `access` is [] when empty
    expect($response->getContent())->toContain('"permalink":"https:\/\/altaroam.com\/routes\/vyzitsa-milies-kykliki-diadromi\/"')
        ->toContain('"title":'.json_encode('Βυζίτσα – Μηλιές (Κυκλική Διαδρομή)'))
        ->toContain('"title":"\\u0392\\u03c5')
        ->toContain('"access":[]');
});

it('appends field intelligence: access, published reports, water points, maintainer', function () {
    $org = Organization::forceCreate(['id' => 3356, 'title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published']);
    $route = mobileRoute([
        'start_lat' => 37.5541057, 'start_lng' => 22.0806241, 'parking_name' => 'Στεμνίτσα', 'parking_lat' => 37.5, 'access_road' => 'Άσφαλτος',
        'managed_by_organization_id' => $org->id,
    ]);
    $reporter = mobileUser(['display_name' => 'Reporter']);
    TrailReport::create(['route_id' => $route->id, 'user_id' => $reporter->id, 'categories' => ['landslide'], 'moderation_status' => 'published']);
    TrailReport::create(['route_id' => $route->id, 'user_id' => $reporter->id, 'categories' => ['mud'], 'moderation_status' => 'pending']);
    $point = WaterPoint::create(['route_id' => $route->id, 'title' => 'Βρύση', 'latitude' => 37.1, 'longitude' => 22.1, 'point_type' => 'spring']);
    WaterReport::create(['water_point_id' => $point->id, 'user_id' => $reporter->id, 'status' => 'yes', 'moderation_status' => 'published']);

    $json = $this->getJson(MOBILE_BASE.'/routes/'.$route->id, mobileHeaders())->assertOk()->json();

    expect($json['coordinates'])->toBe(['latitude' => 37.5541057, 'longitude' => 22.0806241])
        ->and($json['access'])->toBe(['parking_name' => 'Στεμνίτσα', 'parking_latitude' => 37.5, 'road_condition' => 'Άσφαλτος'])
        ->and($json['field_reports']['count'])->toBe(1)
        ->and($json['field_reports']['latest']['severity'])->toBe('serious')
        ->and($json['field_reports']['latest']['category_labels'])->toBe(['Κατολίσθηση'])
        ->and($json['last_field_report_at'])->toBe($json['field_reports']['latest']['created_at'])
        ->and($json['water_points'][0]['name'])->toBe('Βρύση')
        ->and($json['water_points'][0]['latest_confirmation']['status'])->toBe('yes')
        ->and($json['maintainer'])->toBe(['id' => 3356, 'name' => 'Καλλιστώ', 'url' => 'https://altaroam.com/ecosystem/callisto/']);

    $intel = $this->getJson(MOBILE_BASE.'/routes/'.$route->id.'/intelligence', mobileHeaders())->assertOk()->json();
    expect(array_keys($intel))->toBe(['route_id', 'generated_at', 'latest_report', 'reports', 'serious_unresolved_count', 'water_points', 'access', 'weather', 'weather_note'])
        ->and($intel['serious_unresolved_count'])->toBe(1)
        ->and($intel['access'])->toBe(['parking_name' => 'Στεμνίτσα', 'road_condition' => 'Άσφαλτος']);
});

it('lists, paginates and finds nearby routes', function () {
    $near = mobileRoute(['start_lat' => 37.55, 'start_lng' => 22.08]);
    mobileRoute(['start_lat' => 40.6, 'start_lng' => 22.9]);
    mobileRoute(['status' => 'pending', 'start_lat' => 37.55, 'start_lng' => 22.08]);

    $list = $this->getJson(MOBILE_BASE.'/routes?per_page=1&page=2', mobileHeaders())->assertOk();
    expect(array_keys($list->json()))->toBe(['items', 'page', 'per_page', 'total', 'total_pages', 'generated_at', 'site'])
        ->and($list->json('total'))->toBe(2)->and($list->json('total_pages'))->toBe(2)->and($list->json('items'))->toHaveCount(1);

    $nearby = $this->getJson(MOBILE_BASE.'/routes/nearby?lat=37.56&lng=22.08&radius=25&_ar=1', mobileHeaders())->assertOk();
    expect(collect($nearby->json('items'))->pluck('id')->all())->toBe([$near->id])
        ->and($nearby->json('items.0.distance_from_user_km'))->toBe(1.1)
        ->and($nearby->json('radius_km'))->toBe(25);

    mobileError($this->getJson(MOBILE_BASE.'/routes/nearby?lat=95&lng=0', mobileHeaders()), 400, 'altaroam_coordinates');
});
