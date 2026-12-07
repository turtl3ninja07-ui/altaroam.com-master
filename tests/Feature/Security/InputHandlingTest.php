<?php

use App\Admin\Support\MediaUploader;
use App\Models\Media;
use App\Models\NewsletterSubscriber;
use App\Models\Refuge;
use App\Models\User;
use App\Services\Ai\AiException;
use App\Services\Ai\SafeUrl;
use App\Services\Imports\Csv;
use App\Services\Imports\RefugeCsv;
use App\Support\Community\Html;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');
});

afterEach(fn () => SafeUrl::resolveUsing(null));

it('refuses SVG uploads in the admin media library', function () {
    $this->actingAs(User::factory()->create(['role' => 'editor']));
    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

    $this->post(route('admin.media.store'), ['files' => [$svg]])->assertSessionHasErrors('files.0');
    expect(Media::count())->toBe(0);
});

it('never stores an upload under an executable or scriptable extension', function () {
    $txtAsHtml = UploadedFile::fake()->createWithContent('page.html', 'plain words only');
    $txtAsPhp = UploadedFile::fake()->createWithContent('shell.phtml', 'plain words only');
    $gpxAsXml = UploadedFile::fake()->createWithContent('track.xml', '<?xml version="1.0"?><gpx version="1.1"></gpx>');

    expect(MediaUploader::extension($txtAsHtml))->toBeIn(['txt', 'bin'])
        ->and(MediaUploader::extension($txtAsPhp))->toBeIn(['txt', 'bin'])
        ->and(MediaUploader::extension($gpxAsXml))->toBeIn(['txt', 'bin'])
        ->and(MediaUploader::extension(UploadedFile::fake()->createWithContent('track.gpx', '<gpx/>')))->toBe('gpx')
        ->and(MediaUploader::extension(UploadedFile::fake()->image('photo.JPEG')))->toBe('jpg');

    $media = MediaUploader::store(UploadedFile::fake()->createWithContent('evil.html', 'plain words only'));
    expect($media->path)->toMatch('/\.(txt|bin)$/');
});

it('strips handlers and script URLs that the legacy regex cleaner missed', function () {
    $html = Html::render('<p>Hi <img/src=x/onerror=alert(1)> <a href="java&#115;cript:alert(1)">x</a> <a href="https://ok.example">ok</a> '
        .'<span style="background:url(javascript:alert(1))">s</span> <a href=" javascript:alert(2)">y</a></p>');

    expect($html)->not->toContain('onerror')->not->toContain('javascript')->not->toContain('java&#115;cript')
        ->toContain('href="https://ok.example"')->toContain('Hi');
    // Untouched markup keeps its exact output
    expect(trim(Html::render('<p>Καλημέρα <strong>βουνό</strong></p>')))->toBe('<p>Καλημέρα <strong>βουνό</strong></p>');
});

it('escapes guide source text before printing it as HTML', function () {
    expect(Html::clean('<p onclick="x()">Πηγή <a href="javascript:alert(1)">link</a></p>'))
        ->not->toContain('onclick')->not->toContain('javascript');
});

it('neutralizes spreadsheet formulas in CSV exports and restores them on import', function () {
    $csv = Csv::build(['a', 'b', 'c', 'd'], [['=HYPERLINK("http://evil")', '+1+1', '-12.5', '@SUM(A1)']]);

    expect($csv)->toContain("'=HYPERLINK")->toContain("'+1+1")->toContain(',-12.5,')->toContain("'@SUM(A1)");
    expect(Csv::rows($csv)[0])->toBe(['a' => '=HYPERLINK("http://evil")', 'b' => '+1+1', 'c' => '-12.5', 'd' => '@SUM(A1)']);
});

it('escapes formulas in the refuge and newsletter exports', function () {
    $this->actingAs(User::factory()->create(['role' => 'editor']));
    Refuge::create(['title' => '=cmd|calc', 'slug' => 'r', 'status' => 'published']);
    NewsletterSubscriber::create(['email' => 'a@example.com', 'source' => '=1+2', 'subscribed_at' => now()]);

    expect(app(RefugeCsv::class)->export())->toContain("'=cmd|calc");
    expect($this->get(route('admin.newsletter.export'))->streamedContent())->toContain("'=1+2");
});

it('validates the newsletter source field', function () {
    $this->post(route('newsletter.store'), ['email' => 'x@example.com', 'source' => ['array']])->assertSessionHasErrors('source');
    $this->post(route('newsletter.store'), ['email' => 'x@example.com', 'source' => '=HYPERLINK()'])->assertSessionHasErrors('source');
    $this->post(route('newsletter.store'), ['email' => 'x@example.com', 'source' => 'home'])->assertSessionHasNoErrors();
    expect(NewsletterSubscriber::first()->source)->toBe('home');
});

it('blocks SSRF to private, link-local, CGNAT and NAT64 addresses', function (string $ip) {
    SafeUrl::resolveUsing(fn () => [$ip]);
    expect(fn () => SafeUrl::assert('https://looks-public.example/'))->toThrow(AiException::class);
})->with(['127.0.0.1', '10.0.0.5', '169.254.169.254', '192.168.1.1', '100.64.0.1', '::1', 'fd00::1', '::ffff:127.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::1']);

it('rejects non-http schemes and credentials in fetched URLs', function (string $url) {
    SafeUrl::resolveUsing(fn () => ['93.184.216.34']);
    expect(fn () => SafeUrl::assert($url))->toThrow(AiException::class);
})->with(['file:///etc/passwd', 'gopher://example.com/', 'ftp://example.com/', 'http://user:pass@example.com/', 'http://localhost/']);

it('allows public addresses', function () {
    SafeUrl::resolveUsing(fn () => ['93.184.216.34']);
    SafeUrl::assert('https://example.com/about');
    expect(true)->toBeTrue();
});
