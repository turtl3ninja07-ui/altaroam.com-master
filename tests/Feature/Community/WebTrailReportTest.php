<?php

use App\Models\Media;
use App\Models\Route;
use App\Models\TrailReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('uploads');

    $this->hiker = User::factory()->create(['role' => 'member', 'display_name' => 'Μαρία Π.']);
    $this->trail = Route::create(['title' => 'Πλατάνι', 'slug' => 'platani', 'status' => 'published', 'published_at' => now()]);
    $this->url = '/routes/platani/reports';
});

it('lists the latest published reports with the mobile category labels', function () {
    TrailReport::create(['route_id' => $this->trail->id, 'user_id' => $this->hiker->id, 'categories' => ['trees', 'mud'], 'comment' => 'Δέντρο στο 2ο χλμ.', 'trail_rating' => 'moderate', 'water_status' => 'yes', 'moderation_status' => 'published']);
    TrailReport::create(['route_id' => $this->trail->id, 'user_id' => $this->hiker->id, 'categories' => ['landslide'], 'comment' => 'Κρυφό σχόλιο', 'moderation_status' => 'pending']);

    $this->get('/routes/platani')
        ->assertOk()
        ->assertSee('Αναφορές πεζοπόρων')
        ->assertSee('Πεσμένα δέντρα')
        ->assertSee('Λάσπη')
        ->assertSee('Δέντρο στο 2ο χλμ.')
        ->assertSee('από Μαρία Π.')
        ->assertDontSee('Κρυφό σχόλιο');

    $this->get('/en/routes/platani')->assertOk()->assertSee('Hiker reports')->assertSee('Fallen trees');
});

it('shows guests a login button instead of the form', function () {
    $this->get('/routes/platani')
        ->assertOk()
        ->assertSee("\$store.auth.open('login')", false)
        ->assertSee('Συνδέσου για να κάνεις αναφορά')
        ->assertDontSee('name="categories[]"', false);

    $this->post($this->url, ['categories' => ['mud']])->assertRedirect(route('home', ['login' => 1]));
    expect(TrailReport::count())->toBe(0);
});

it('stores a logged-in report as pending with photo and location', function () {
    $this->actingAs($this->hiker)->get('/routes/platani')->assertOk()->assertSee('name="categories[]"', false);

    $this->actingAs($this->hiker)->post($this->url, [
        'locale' => 'en',
        'categories' => ['trees', 'marking', 'bogus'],
        'trail_rating' => 'problem', 'marking_rating' => 'bad', 'water_status' => 'no',
        'comment' => '<b>Δέντρο</b> στο μονοπάτι', 'latitude' => '38.704881', 'longitude' => '21.778500',
        'photo' => UploadedFile::fake()->image('tree.jpg', 800, 600),
    ])->assertRedirect()->assertSessionHasErrorsIn('report', ['categories.2']);

    $this->actingAs($this->hiker)->post($this->url, [
        'locale' => 'en',
        'categories' => ['trees', 'marking'],
        'trail_rating' => 'problem', 'marking_rating' => 'bad', 'water_status' => 'no',
        'comment' => '<b>Δέντρο</b> στο μονοπάτι', 'latitude' => '38.704881', 'longitude' => '21.778500',
        'photo' => UploadedFile::fake()->image('tree.jpg', 800, 600),
    ])->assertRedirect('/en/routes/platani#reports')->assertSessionHas('report_status', __('reports.submitted', [], 'en'));

    $report = TrailReport::sole();
    expect($report->moderation_status)->toBe('pending')
        ->and($report->user_id)->toBe($this->hiker->id)
        ->and($report->categories)->toBe(['trees', 'marking'])
        ->and($report->comment)->toBe('Δέντρο στο μονοπάτι')
        ->and($report->severity)->toBe('caution')
        ->and((float) $report->latitude)->toBe(38.704881)
        ->and($report->photo_media_id)->not->toBeNull();

    $media = Media::find($report->photo_media_id);
    expect($media->attached_to_type)->toBe(TrailReport::class)->and($media->disk)->toBe('uploads');
    Storage::disk('uploads')->assertExists($media->path);

    // Pending reports wait in the admin moderation queue, not on the page
    $editor = User::factory()->create(['role' => 'editor']);
    $this->actingAs($editor)->get(route('admin.trail-reports.index', ['status' => 'pending']))->assertOk()->assertSee('Πλατάνι');
});

it('validates the report', function () {
    $this->actingAs($this->hiker)->post($this->url, ['comment' => 'Μόνο σχόλιο'])->assertSessionHasErrorsIn('report', ['categories']);
    $this->actingAs($this->hiker)->post($this->url, ['categories' => ['mud'], 'trail_rating' => 'awful'])->assertSessionHasErrorsIn('report', ['trail_rating']);
    $this->actingAs($this->hiker)->post($this->url, ['categories' => ['mud'], 'photo' => UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf')])->assertSessionHasErrorsIn('report', ['photo']);
    $this->actingAs($this->hiker)->post($this->url, ['categories' => ['mud'], 'photo' => UploadedFile::fake()->image('big.jpg')->size(9000)])->assertSessionHasErrorsIn('report', ['photo']);
    $this->actingAs($this->hiker)->post($this->url, ['categories' => ['mud'], 'latitude' => '120'])->assertSessionHasErrorsIn('report', ['latitude', 'longitude']);

    expect(TrailReport::count())->toBe(0);
});

it('accepts a rating without categories and 404s for unpublished routes', function () {
    $this->actingAs($this->hiker)->post($this->url, ['trail_rating' => 'good'])->assertSessionHasNoErrors();
    expect(TrailReport::sole()->categories)->toBe([]);

    Route::create(['title' => 'Draft', 'slug' => 'draft', 'status' => 'draft']);
    $this->actingAs($this->hiker)->post('/routes/draft/reports', ['trail_rating' => 'good'])->assertNotFound();
});

it('limits reports to 5 per hour per user', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->hiker)->post($this->url, ['categories' => ['mud']])->assertSessionHasNoErrors();
    }
    $this->actingAs($this->hiker)->post($this->url, ['categories' => ['mud']])->assertSessionHasErrorsIn('report', ['report']);
    expect(TrailReport::count())->toBe(5);

    // Another user is not affected
    $other = User::factory()->create();
    $this->actingAs($other)->post($this->url, ['categories' => ['mud']])->assertSessionHasNoErrors();
    expect(TrailReport::count())->toBe(6);
});
