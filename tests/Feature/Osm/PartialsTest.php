<?php

use App\Models\ProtectedArea;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\RoutePoi;
use App\Models\WaterPoint;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
    $this->route = Route::create(['title' => 'Μπάφι κυκλική', 'slug' => 'bafi', 'status' => 'published', 'published_at' => now()]);
    $this->refuge = Refuge::create(['title' => 'Καταφύγιο Μπάφι', 'slug' => 'katafygio-bafi', 'status' => 'published', 'mountain' => 'Πάρνηθα']);
    $this->refuge->setTranslation('en', 'title', 'Bafi Refuge');
});

it('renders nothing on the route page without OSM data', function () {
    $this->get('/routes/bafi')->assertOk()->assertDontSee('ar-v3-nature', false)->assertDontSee('OpenStreetMap contributors');
    $this->get('/en/routes/bafi')->assertOk()->assertDontSee('ar-v3-nature', false);
});

it('shows peaks, water points and protected areas with OSM attribution', function () {
    RoutePoi::create(['route_id' => $this->route->id, 'type' => 'peak', 'name' => 'Όρνιο', 'name_en' => 'Ornio', 'ele' => 1350,
        'lat' => 38.176, 'lng' => 23.7118, 'distance_along_m' => 1228, 'distance_from_track_m' => 9, 'osm_type' => 'node', 'osm_id' => 7001]);
    RoutePoi::create(['route_id' => $this->route->id, 'type' => 'viewpoint', 'lat' => 38.179, 'lng' => 23.7181,
        'distance_along_m' => 1872, 'distance_from_track_m' => 5, 'osm_type' => 'node', 'osm_id' => 7003]);
    WaterPoint::create(['route_id' => $this->route->id, 'title' => 'Βρύση πόσιμου νερού', 'point_type' => 'drinking_water', 'latitude' => 38.1701, 'longitude' => 23.7003,
        'status' => 'published', 'source' => 'osm', 'osm_type' => 'node', 'osm_id' => 6002, 'sort' => 28]);
    WaterPoint::create(['route_id' => $this->route->id, 'title' => 'Κρυφή πηγή', 'point_type' => 'spring', 'status' => 'pending', 'source' => 'app']);
    $area = ProtectedArea::create(['name' => 'Εθνικός Δρυμός Πάρνηθας', 'name_en' => 'Parnitha National Park', 'kind' => 'national_park',
        'osm_type' => 'way', 'osm_id' => 11001, 'min_lat' => 38.16, 'min_lng' => 23.69, 'max_lat' => 38.19, 'max_lng' => 23.73]);
    DB::table('protected_area_route')->insert(['protected_area_id' => $area->id, 'route_id' => $this->route->id, 'matched_by' => 'track']);

    $this->get('/routes/bafi')
        ->assertOk()
        ->assertSee('id="nature"', false)
        ->assertSee('Κατά μήκος της διαδρομής')
        ->assertSee('Εθνικός Δρυμός Πάρνηθας')
        ->assertSeeInOrder(['Όρνιο', 'Κορυφή', '1.350 μ.', '1,2 χλμ.', 'Θέα', '1,9 χλμ.'])
        ->assertSee('Βρύση πόσιμου νερού')
        ->assertDontSee('Κρυφή πηγή')
        ->assertSee('https://www.openstreetmap.org/copyright', false)
        ->assertSee('© OpenStreetMap contributors');

    $this->get('/en/routes/bafi')
        ->assertOk()
        ->assertSee('Along the route')
        ->assertSee('Parnitha National Park')
        ->assertSeeInOrder(['Ornio', 'Peak', '1.2 km'])
        ->assertSee('Drinking water')
        ->assertDontSee('Βρύση πόσιμου νερού')
        ->assertSee('© OpenStreetMap contributors');
});

it('shows manual water points without OSM attribution', function () {
    WaterPoint::create(['route_id' => $this->route->id, 'title' => 'Βρύση στο πάρκινγκ', 'point_type' => 'fountain', 'latitude' => 38.17, 'longitude' => 23.7, 'status' => 'published']);

    $this->get('/routes/bafi')->assertOk()->assertSee('Βρύση στο πάρκινγκ')->assertSee('ar-v3-nature', false)->assertDontSee('OpenStreetMap contributors');
});

it('renders the refuge location only with coordinates', function () {
    $this->get('/katafygia/katafygio-bafi')->assertOk()->assertDontSee('alt-refuge-location', false)->assertDontSee('ar-map', false);

    $this->refuge->forceFill(['latitude' => 38.17825, 'longitude' => 23.71543, 'coordinates_source' => 'osm', 'osm_type' => 'node', 'osm_id' => 2010101010])->save();

    $this->get('/katafygia/katafygio-bafi')
        ->assertOk()
        ->assertSee('alt-refuge-location', false)
        ->assertSee('Τοποθεσία')
        ->assertSee('38.17825, 23.71543')
        ->assertDontSee('openstreetmap.org/export/embed', false)
        ->assertSee('arMap(', false)
        ->assertSee('\u0022type\u0022:\u0022refuge\u0022', false)->assertSee('aria-label="Χάρτης: Καταφύγιο Μπάφι"', false)
        ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=38.178250,23.715430', false)
        ->assertSee('https://maps.apple.com/?ll=38.178250,23.715430', false)
        ->assertSee('geo:38.178250,23.715430', false)
        ->assertSee('Η θέση προέρχεται από το OpenStreetMap.')
        ->assertSee('https://www.openstreetmap.org/copyright', false);

    $this->get('/en/refuges/katafygio-bafi')
        ->assertOk()
        ->assertSee('Location')
        ->assertSee('Open in')
        ->assertSee('Position taken from OpenStreetMap.')
        ->assertSee('Bafi%20Refuge', false);
});
