<?php

require_once __DIR__.'/MobileTestHelpers.php';

use App\Mobile\SnapshotGenerator;
use App\Models\Action;
use App\Models\ActionCategory;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\OrganizationCategory;
use App\Models\OrganizationType;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('uploads');
    config(['mobile.site_url' => 'https://altaroam.com']);
});

/** Recursively compare the key structure (names + order) of two decoded payloads. */
function keyStructure(mixed $value): mixed
{
    if (! is_array($value)) {
        return get_debug_type($value) === 'null' ? 'null' : 'scalar';
    }
    if (array_is_list($value)) {
        return $value ? [keyStructure($value[0])] : [];
    }

    return array_map(fn ($v) => keyStructure($v), $value);
}

function seedContent(): void
{
    User::find(1) ?? User::factory()->create(['id' => 1, 'display_name' => 'AltaRoam', 'slug' => 'stathisxilitshsgmail-com']);
    $region = RefugeRegion::create(['name' => 'Εύβοια', 'slug' => 'evvoia']);
    Refuge::forceCreate(['id' => 2536, 'title' => 'Καταφύγιο Καστανόλογγος', 'slug' => 'evvoia-ochi-kastanologgos-katafygio-kastanologgos',
        'status' => 'published', 'refuge_region_id' => $region->id, 'mountain' => 'Όχη', 'location' => 'Καστανόλογγος', 'elevation_raw' => '1020',
        'beds_raw' => '25', 'contact_info' => 'Γιοκάλειο Ίδρυμα τηλ. 22240-22472 & 22240-26417']);
    $guide = Guide::forceCreate(['id' => 3454, 'user_id' => 1, 'title' => 'Συναντώντας λύκο', 'slug' => 'likos-sto-vouno', 'status' => 'published',
        'category' => 'general', 'source_mode' => 'external', 'source_external_name' => 'Callisto', 'published_at' => now()]);
    $guide->sections()->create(['position' => 1, 'title' => 'Τι κάνω', 'content' => "<p>Γι' αυτό</p>", 'box_type' => 'tip', 'box_content' => 'Προσοχή']);
    $action = Action::forceCreate(['id' => 3132, 'user_id' => 1, 'title' => 'ΕΝΙΠΕΑΣ: ΔΡΑΣΗ ΤΩΡΑ!', 'slug' => 'ενιπεασ-δραση-τωρα', 'status' => 'published',
        'type' => 'report', 'intro' => 'Δράση', 'cta_url' => 'https://altaroam.com/draseis/']);
    $action->categories()->attach(ActionCategory::create(['name' => 'Hike', 'slug' => 'hike'])->id);
    $org = Organization::forceCreate(['id' => 3356, 'title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published', 'dashboard_status' => 'published',
        'focus_keywords' => ['Άγρια ζωή', 'Βιοποικιλότητα'], 'gallery' => ['https://res.cloudinary.com/x/a.webp']]);
    $org->types()->attach(OrganizationType::create(['name' => 'Οργανισμός', 'slug' => 'organismos'])->id);
    $org->categories()->attach(OrganizationCategory::create(['name' => 'Προστασία Φύσης', 'slug' => 'prostasia-fysis'])->id);
    Organization::forceCreate(['id' => 3999, 'title' => 'Hidden', 'slug' => 'hidden', 'status' => 'published', 'dashboard_status' => 'hidden']);
}

it('writes the four feeds with the legacy format and the fixture key structure', function () {
    seedFixtureRoute3093();
    seedContent();

    $this->artisan('altaroam:mobile-snapshot')->assertSuccessful();

    $disk = Storage::disk('uploads');
    foreach (['routes.json', 'routes.js', 'content.json', 'content.js', '.htaccess'] as $file) {
        $disk->assertExists('altaroam-mobile/'.$file);
    }

    $routesJson = $disk->get('altaroam-mobile/routes.json');
    $routes = json_decode($routesJson, true);
    $fixture = mobileFixture('routes.json');
    expect(keyStructure($routes))->toBe(keyStructure($fixture))
        ->and($routes['feed_version'])->toBe('1.1.2')
        ->and($routes['site'])->toBe('https://altaroam.com/')
        ->and($routes['per_page'])->toBe(1)
        // same bytes as the legacy file for the same route (pretty print, unescaped unicode and slashes)
        ->and($routes['items'][0])->toBe(collect($fixture['items'])->firstWhere('id', 3093))
        ->and($routesJson)->toStartWith("{\n    \"items\": [\n        {\n            \"id\": 3093,")
        ->and($routesJson)->toContain('"title": "Βυζίτσα – Μηλιές (Κυκλική Διαδρομή)"')
        ->and($routesJson)->toContain('"permalink": "https://altaroam.com/routes/vyzitsa-milies-kykliki-diadromi/"');
    expect($disk->get('altaroam-mobile/routes.js'))->toBe('window.__ALTAROAM_MOBILE_ROUTES__ = '.$routesJson.';');

    $contentJson = $disk->get('altaroam-mobile/content.json');
    $content = json_decode($contentJson, true);
    $contentFixture = mobileFixture('content.js');
    expect(array_keys($content))->toBe(array_keys($contentFixture));
    foreach (['refuges', 'guides', 'actions', 'organizations'] as $section) {
        expect(keyStructure($content[$section][0]))->toBe(keyStructure($contentFixture[$section][0]));
    }
    expect($disk->get('altaroam-mobile/content.js'))->toBe('window.__ALTAROAM_MOBILE_CONTENT__ = '.$contentJson.';');

    $refuge = $content['refuges'][0];
    $expectedRefuge = collect($contentFixture['refuges'])->firstWhere('id', 2536);
    expect($refuge)->toBe(array_merge($expectedRefuge, ['modified_at' => $refuge['modified_at']]));

    expect($content['organizations'])->toHaveCount(1)
        ->and($content['organizations'][0]['focus'])->toBe('Άγρια ζωή,Βιοποικιλότητα')
        ->and($content['guides'][0]['sections'][0]['content'])->toBe('Γι’ αυτό')
        ->and($content['actions'][0]['permalink'])->toBe('https://altaroam.com/draseis/%ce%b5%ce%bd%ce%b9%cf%80%ce%b5%ce%b1%cf%83-%ce%b4%cf%81%ce%b1%cf%83%ce%b7-%cf%84%cf%89%cf%81%ce%b1/')
        ->and($content['actions'][0]['categories'])->toBe(['Hike']);

    expect($disk->get('altaroam-mobile/.htaccess'))->toContain('Header always set Access-Control-Allow-Origin "*"');
});

it('regenerates the feeds after a content save', function () {
    config(['mobile.auto_snapshot' => true]);
    mobileRoute(['title' => 'Νέα']);

    app()->terminate();

    Storage::disk('uploads')->assertExists('altaroam-mobile/routes.json');
    expect(json_decode(Storage::disk('uploads')->get('altaroam-mobile/routes.json'), true)['total'])->toBe(1);
});

it('serves the same content object live at GET /content', function () {
    seedContent();
    $live = $this->getJson(MOBILE_BASE.'/content', mobileHeaders())->assertOk()->json();
    $file = (new SnapshotGenerator)->contentData();

    expect(array_keys($live))->toBe(array_keys($file))
        ->and($live['refuges'])->toBe($file['refuges']);
});
