<?php

use App\Models\Action;
use App\Models\Guide;
use App\Models\HazardAlert;
use App\Models\Organization;
use Illuminate\Support\Facades\Cache;

require_once __DIR__.'/AppApiHelpers.php';
require_once __DIR__.'/../Discovery/DiscoveryFixtures.php';

beforeEach(function () {
    Cache::flush();
    discoveryRoute(8201, 'vikos', 39.9, 20.7, ['title' => 'Φαράγγι του Βίκου']);
    discoveryRoute(8202, 'zagori', 39.85, 20.75, ['title' => 'Γεφύρια Ζαγορίου']);
    discoveryRefuge('astraka', 39.97, 20.79, ['title' => 'Καταφύγιο Αστράκας']);
    Guide::create(['title' => 'Οδηγός για το Βίκο', 'slug' => 'vikos-guide', 'status' => 'published', 'published_at' => now(), 'category' => 'general']);
    Action::create(['title' => 'Καθαρισμός στο Βίκο', 'slug' => 'vikos-clean', 'status' => 'published', 'published_at' => now(), 'type' => 'upcoming']);
    Organization::create(['title' => 'Σύλλογος Βίκου', 'slug' => 'vikos-club', 'status' => 'published', 'home_featured' => true]);
});

it('returns the home feed', function () {
    HazardAlert::create(['type' => 'fire_risk', 'severity' => 'danger', 'status' => 'published', 'title' => 'Κίνδυνος πυρκαγιάς']);
    HazardAlert::create(['type' => 'snow', 'severity' => 'info', 'status' => 'draft', 'title' => 'Πρόχειρο']);

    $data = $this->getJson(APP_API.'/home')->assertOk()
        ->assertJsonStructure(['data' => ['featured_routes', 'latest_routes', 'refuges', 'collections', 'latest_action', 'partners', 'upcoming_events', 'active_alerts_count', 'copy']])
        ->assertJsonPath('data.active_alerts_count', 1)
        ->assertJsonPath('data.latest_action.slug', 'vikos-clean')
        ->assertJsonPath('data.partners.0.slug', 'vikos-club')
        ->json('data');

    expect($data['featured_routes'])->toHaveCount(2)
        ->and(collect($data['latest_routes'])->pluck('id')->all())->toBe([8201, 8202]);
});

it('searches every kind of content grouped', function () {
    $this->getJson(APP_API.'/search?q='.urlencode('Βίκο'))->assertOk()
        ->assertJsonPath('data.routes.total', 1)
        ->assertJsonPath('data.routes.items.0.id', 8201)
        ->assertJsonPath('data.guides.items.0.slug', 'vikos-guide')
        ->assertJsonPath('data.actions.items.0.slug', 'vikos-clean')
        ->assertJsonPath('data.organizations.items.0.slug', 'vikos-club')
        ->assertJsonPath('data.refuges.total', 0);

    $this->getJson(APP_API.'/search?q='.urlencode('Αστράκα'))->assertOk()->assertJsonPath('data.refuges.items.0.slug', 'astraka');
    $this->getJson(APP_API.'/search')->assertUnprocessable()->assertJsonValidationErrors('q');
});
