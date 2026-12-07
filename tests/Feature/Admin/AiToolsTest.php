<?php

use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Route;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

function admin_ai_gpx(): string
{
    $xml = '<?xml version="1.0"?><gpx version="1.1" creator="test" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>';
    for ($i = 0; $i < 30; $i++) {
        $xml .= '<trkpt lat="'.(40.770 - $i * 0.0005).'" lon="'.(21.400 - $i * 0.0004).'"><ele>'.(700 + $i * 12).'</ele></trkpt>';
    }

    return $xml.'</trkseg></trk></gpx>';
}

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Sleep::fake();
    Storage::fake('uploads');
    Storage::fake('local');
    config(['services.ai.provider' => null, 'services.openai.key' => null, 'services.gemini.key' => null, 'services.ai.osm_enabled' => true]);
    $this->editor = User::factory()->create(['role' => 'editor']);
    $this->actingAs($this->editor);
});

it('says so when no AI key is configured', function () {
    $this->get(route('admin.ai.ecosystem'))->assertOk()->assertSee('API key missing')->assertSee('OPENAI_API_KEY');
    $this->get(route('admin.ai.routes'))->assertOk()->assertSee('API key missing')->assertSee('GEMINI_API_KEY');

    $this->post(route('admin.ai.ecosystem.scan'), ['url' => 'https://example.org'])->assertRedirect()
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'API key'));
});

it('is forbidden for members', function () {
    $this->actingAs(User::factory()->create(['role' => 'member']))
        ->get(route('admin.ai.routes'))->assertForbidden();
});

it('creates a draft organization from a reviewed AI scan', function () {
    OrganizationType::create(['name' => 'Σύλλογος', 'slug' => 'club']);
    Cache::put('ar_eco_ai_'.$this->editor->id, ['profile' => ['title' => ['value' => 'Ορειβατικός Σύλλογος', 'confidence' => 90, 'source_url' => 'https://os.example']], 'pages' => ['https://os.example'], 'website' => 'https://os.example'], 3600);

    $this->get(route('admin.ai.ecosystem', ['step' => 'review']))->assertOk()->assertSee('Ορειβατικός Σύλλογος')->assertSee('Σελίδες που αναλύθηκαν');

    $this->post(route('admin.ai.ecosystem.create'), [
        'include' => ['title', 'profile_type', 'subtitle', 'website_url', 'projects', 'focus_keywords'],
        'value' => [
            'title' => 'Ορειβατικός Σύλλογος', 'profile_type' => 'club', 'subtitle' => 'Σύλλογος βουνού', 'website_url' => 'https://os.example',
            'focus_keywords' => 'Ορειβασία, Μονοπάτια', 'location' => 'not included',
            'projects' => json_encode([['title' => 'Σήμανση', 'description' => 'Σήμανση μονοπατιών', 'url' => 'https://os.example/p']]),
        ],
    ])->assertRedirect();

    $org = Organization::firstOrFail();
    expect($org->status)->toBe('draft')
        ->and($org->dashboard_status)->toBe('draft')
        ->and($org->subtitle)->toBe('Σύλλογος βουνού')
        ->and($org->location)->toBeNull()
        ->and($org->focus_keywords)->toBe(['Ορειβασία', 'Μονοπάτια'])
        ->and($org->projects[0]['text'])->toBe('Σήμανση μονοπατιών')
        ->and($org->types->pluck('slug')->all())->toBe(['club'])
        ->and($org->ai_import['source'])->toBe('https://os.example');

    $this->post(route('admin.ai.ecosystem.create'), ['include' => [], 'value' => []])->assertSessionHas('error');
});

it('analyzes a GPX and creates a draft route from the fields', function () {
    Http::fake([
        'nominatim.openstreetmap.org/*' => Http::response(['address' => ['city' => 'Φλώρινα', 'state_district' => 'Περιφερειακή Ενότητα Φλώρινας', 'country' => 'Ελλάς']]),
        'overpass*' => Http::response(['elements' => []]),
        '*overpass*' => Http::response(['elements' => []]),
    ]);

    $response = $this->postJson(route('admin.ai.routes.analyze'), [
        'activity' => 'hiking',
        'gpx_file' => UploadedFile::fake()->createWithContent('florina.gpx', admin_ai_gpx()),
    ])->assertOk()->assertJsonStructure(['token', 'fields' => ['distance', 'difficulty_key'], 'stats' => ['distance_km']]);

    $data = $response->json();
    expect($data['has_api_key'])->toBeFalse();

    // Generating without a key is refused with a readable message
    $this->postJson(route('admin.ai.routes.generate'), ['analysis_token' => $data['token']])->assertStatus(502)->assertJsonStructure(['message']);

    $this->post(route('admin.ai.routes.create'), [
        'token' => $data['token'],
        'fields' => array_merge(array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $data['fields']), ['route_title' => 'Κυκλική πεζοπορική διαδρομή Φλώρινα', 'overview' => 'Σύντομη.']),
        'stats' => ['distance_km' => $data['stats']['distance_km'], 'ascent_m' => $data['stats']['ascent_m']],
        'needs_verification' => ['Σήμανση'],
    ])->assertRedirect();

    $route = Route::firstOrFail();
    expect($route->status)->toBe('draft')
        ->and($route->slug)->toBe('kykliki-pezoporiki-diadromi-florina')
        ->and($route->primary_activity)->toBe('hiking')
        ->and($route->distance_km)->toBeGreaterThan(0)
        ->and($route->meta['trail_intelligence']['needs_verification'])->toBe(['Σήμανση'])
        ->and($route->gpx)->not->toBeNull();
});

it('rejects a non-GPX upload', function () {
    $this->postJson(route('admin.ai.routes.analyze'), [
        'activity' => 'hiking', 'gpx_file' => UploadedFile::fake()->createWithContent('x.txt', 'hello'),
    ])->assertStatus(400)->assertJsonStructure(['message']);
});
