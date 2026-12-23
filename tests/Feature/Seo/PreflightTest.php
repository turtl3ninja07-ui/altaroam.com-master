<?php

use Illuminate\Support\Facades\Artisan;

require_once __DIR__.'/SeoFixtures.php';

it('reports failures in the testing environment and exits non-zero', function () {
    $this->withoutVite();
    seoFixtures($this);

    $exit = Artisan::call('altaroam:preflight', ['--json' => true, '--skip-ssl' => true, '--sample' => 3]);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $checks = collect($report['checks'])->keyBy('check');

    expect($exit)->toBe(1)
        ->and($report['ok'])->toBeFalse()
        ->and($checks['APP_ENV']['status'])->toBe('fail')
        ->and($checks['Mail mailer']['status'])->toBe('fail')
        ->and($checks['robots.txt']['status'])->toBe('pass')
        ->and($checks['sitemap.xml']['status'])->toBe('pass')
        ->and($checks['llms.txt']['status'])->toBe('pass')
        ->and($checks['llms-full.txt']['status'])->toBe('pass')
        ->and($checks['Public pages 200']['status'])->toBe('pass')
        ->and($checks)->toHaveKeys(['APP_DEBUG', 'APP_URL https', 'Site gate off', 'CONTACT_EMAIL', 'Storage link', 'Redirects', 'GPX files', 'Old PWA removed from public/app']);
});

it('prints a table without --json', function () {
    $this->artisan('altaroam:preflight', ['--skip-ssl' => true, '--skip-pages' => true])
        ->expectsOutputToContain('AltaRoam pre-launch check')
        ->assertExitCode(1);
});
