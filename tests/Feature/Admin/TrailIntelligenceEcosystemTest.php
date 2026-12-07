<?php

use App\Services\Ai\AiException;
use App\Services\Ai\EcosystemBuilder;
use App\Services\Ai\SafeUrl;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function tie_scalar(string $value, int $confidence = 80, string $source = 'https://partner.example.org/'): array
{
    return ['value' => $value, 'confidence' => $confidence, 'source_url' => $source];
}

function tie_ai_profile(): array
{
    $profile = [];
    foreach (EcosystemBuilder::scalarKeys() as $key) {
        $profile[$key] = tie_scalar('');
    }
    $profile['title'] = tie_scalar('Ορειβατικός Σύλλογος Παραδείγματος', 95);
    $profile['profile_type'] = tie_scalar('club');
    $profile['category'] = tie_scalar('Hiking');
    $profile['since'] = tie_scalar('1985', 60, 'https://partner.example.org/about');
    $profile['projects'] = [['title' => 'Σήμανση μονοπατιών', 'description' => 'Σήμανση 40 km μονοπατιών.', 'url' => '', 'source_url' => 'https://partner.example.org/projects', 'confidence' => 70]];
    $profile['timeline'] = [['title' => 'Ίδρυση', 'description' => 'Ίδρυση του συλλόγου.', 'year' => '1985', 'source_url' => 'https://partner.example.org/about', 'confidence' => 60]];
    $profile['achievements'] = [];

    return $profile;
}

beforeEach(function () {
    Http::preventStrayRequests();
    SafeUrl::resolveUsing(fn (string $host) => match ($host) {
        'partner.example.org' => ['93.184.216.34'],
        'evil.example.org' => ['10.1.2.3'],
        default => [],
    });
    config(['services.ai.provider' => null, 'services.openai.key' => 'sk-test', 'services.gemini.key' => null]);
});

afterEach(fn () => SafeUrl::resolveUsing(null));

it('rejects non-public URLs', function (string $url, string $message) {
    expect(fn () => SafeUrl::assert($url))->toThrow(AiException::class, $message);
})->with([
    'localhost' => ['http://localhost/admin', 'Το URL δεν επιτρέπεται.'],
    'private ip' => ['http://10.0.0.1/', 'Το URL οδηγεί σε ιδιωτικό δίκτυο.'],
    'loopback ip' => ['http://127.0.0.1:8080/', 'Το URL οδηγεί σε ιδιωτικό δίκτυο.'],
    'link local' => ['http://169.254.169.254/latest/meta-data', 'Το URL οδηγεί σε ιδιωτικό δίκτυο.'],
    'ipv6 loopback' => ['http://[::1]/', 'Το URL οδηγεί σε ιδιωτικό δίκτυο.'],
    '.local' => ['https://printer.local/', 'Το URL δεν επιτρέπεται.'],
    '.internal' => ['https://db.internal/', 'Το URL δεν επιτρέπεται.'],
    'private dns' => ['https://evil.example.org/', 'Το URL οδηγεί σε ιδιωτικό δίκτυο.'],
    'ftp' => ['ftp://partner.example.org/', 'Επιτρέπονται μόνο HTTP/HTTPS URLs.'],
    'garbage' => ['not a url', 'Βάλε ένα έγκυρο URL με https://.'],
]);

it('accepts public URLs', function () {
    SafeUrl::assert('https://partner.example.org/about');
    SafeUrl::assert('http://93.184.216.34/');
})->throwsNoExceptions();

it('re-checks every redirect hop', function () {
    Http::fake(['partner.example.org/*' => Http::response('', 302, ['Location' => 'http://10.0.0.5/secret'])]);

    SafeUrl::fetch('https://partner.example.org/go');
})->throws(AiException::class, 'Το URL οδηγεί σε ιδιωτικό δίκτυο.');

it('limits redirects and response size', function () {
    Http::fake(['partner.example.org/loop' => Http::response('', 301, ['Location' => '/loop'])]);
    expect(fn () => SafeUrl::fetch('https://partner.example.org/loop', ['max_redirects' => 3]))
        ->toThrow(AiException::class, 'Πάρα πολλές ανακατευθύνσεις.');

    Http::fake(['partner.example.org/big' => Http::response(str_repeat('x', 5000), 200, ['Content-Type' => 'text/html'])]);
    expect(strlen(SafeUrl::fetch('https://partner.example.org/big', ['max_bytes' => 1000])['body']))->toBe(1000);
});

it('scans a website and normalizes the AI profile', function () {
    $home = '<html><head><title>Σύλλογος</title><meta property="og:image" content="/img/cover.jpg"></head><body>'
        .'<script>alert(1)</script><h1>Καλώς ήρθατε</h1><img src="/img/logo.png" alt="Logo">'
        .'<a href="/about">Σχετικά με εμάς</a> <a href="/projects">Έργα</a> <a href="https://other.example.com/about">Άλλο</a> <a href="mailto:x@y.z">mail</a> <a href="/shop">Shop</a>'
        .'</body></html>';
    Http::fake([
        'partner.example.org/about' => Http::response('<html><title>About</title><body>Ιδρύθηκε το 1985.</body></html>', 200, ['Content-Type' => 'text/html; charset=utf-8']),
        'partner.example.org/projects' => Http::response('<html><body>Σήμανση μονοπατιών.</body></html>', 200, ['Content-Type' => 'text/html']),
        'partner.example.org/*' => Http::response($home, 200, ['Content-Type' => 'text/html; charset=utf-8']),
        'api.openai.com/*' => Http::response(['output' => [['content' => [['type' => 'output_text', 'text' => json_encode(tie_ai_profile(), JSON_UNESCAPED_UNICODE)]]]]]),
    ]);

    $builder = app(EcosystemBuilder::class);
    $r = $builder->scan('https://partner.example.org/', 42);

    expect($r['pages'])->toBe(['https://partner.example.org/', 'https://partner.example.org/about', 'https://partner.example.org/projects'])
        ->and($r['profile']['title'])->toBe(['value' => 'Ορειβατικός Σύλλογος Παραδείγματος', 'confidence' => 95, 'source_url' => 'https://partner.example.org/'])
        ->and($r['profile']['category']['value'])->toBe('hiking')
        ->and($r['profile']['projects'][0])->toBe(['title' => 'Σήμανση μονοπατιών', 'text' => 'Σήμανση 40 km μονοπατιών.', 'url' => '', 'source_url' => 'https://partner.example.org/projects', 'confidence' => 70])
        ->and($r['profile']['timeline'][0]['text'])->toBe('Ίδρυση του συλλόγου.')
        ->and($r['profile']['timeline'][0])->not->toHaveKey('description')
        ->and($r['profile'])->toHaveKeys(array_keys(EcosystemBuilder::FIELDS))
        ->and($builder->evidence(42))->toMatchArray(['pages' => $r['pages'], 'website' => 'https://partner.example.org/'])
        ->and($builder->evidence(43))->toBeNull();

    Http::assertSent(function (Request $req) {
        if (! str_contains($req->url(), 'api.openai.com')) {
            return false;
        }
        $evidence = json_decode($req['input'], true);

        return $req['text']['format']['name'] === 'ecosystem_profile'
            && $req['text']['format']['schema']['additionalProperties'] === false
            && $req['instructions'] === EcosystemBuilder::INSTRUCTIONS
            && count($evidence) === 3
            && ! str_contains($evidence[0]['text'], 'alert(1)')
            && $evidence[0]['images'] === ['https://partner.example.org/img/cover.jpg', 'https://partner.example.org/img/logo.png'];
    });
    Http::assertSent(fn (Request $req) => str_contains($req->url(), 'partner.example.org') && str_starts_with($req->header('User-Agent')[0], 'AltaRoam EcoSystem Builder/1.0'));
});

it('uses the Gemini ecosystem chain and falls back on 404', function () {
    config(['services.openai.key' => null, 'services.gemini.key' => 'g-test', 'services.gemini.model' => 'gemini-2.5-flash']);
    Http::fake([
        'partner.example.org/*' => Http::response('<html><body>Σύλλογος</body></html>', 200, ['Content-Type' => 'text/html']),
        '*/models/gemini-3.6-flash:generateContent' => Http::response(['error' => ['message' => 'models/gemini-3.6-flash is not found']], 404),
        '*/models/gemini-3.5-flash:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => "```json\n".json_encode(tie_ai_profile())."\n```"]]]]]]),
    ]);

    $r = app(EcosystemBuilder::class)->scan('https://partner.example.org/', 1);

    expect($r['profile']['profile_type']['value'])->toBe('club');
    Http::assertSent(fn (Request $req) => str_contains($req->url(), 'gemini-3.5-flash')
        && str_contains($req['contents'][0]['parts'][0]['text'], "\nJSON schema:\n")
        && str_contains($req['contents'][0]['parts'][0]['text'], "\nWebsite evidence:\n")
        && $req->header('x-goog-api-key')[0] === 'g-test');
    Http::assertNotSent(fn (Request $req) => str_contains($req->url(), 'gemini-2.5-flash'));
});

it('refuses private URLs before any network call', function () {
    Http::fake();

    expect(fn () => app(EcosystemBuilder::class)->scan('http://localhost/', 1))->toThrow(AiException::class)
        ->and(fn () => app(EcosystemBuilder::class)->scan('http://10.0.0.1/', 1))->toThrow(AiException::class);
    Http::assertNothingSent();
});
