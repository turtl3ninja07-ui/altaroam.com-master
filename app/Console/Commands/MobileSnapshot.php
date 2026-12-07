<?php

namespace App\Console\Commands;

use App\Mobile\SnapshotGenerator;
use App\Mobile\Urls;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('altaroam:mobile-snapshot')]
#[Description('Regenerate the PWA feeds uploads/altaroam-mobile/{routes,content}.{json,js}')]
class MobileSnapshot extends Command
{
    public function handle(SnapshotGenerator $generator): int
    {
        if (! $generator->write()) {
            $this->error('Could not write the mobile snapshot files.');

            return self::FAILURE;
        }
        foreach (['routes.json', 'routes.js', 'content.json', 'content.js'] as $file) {
            $this->line('  '.Urls::snapshot($file));
        }
        $this->info('Mobile snapshot regenerated.');

        return self::SUCCESS;
    }
}
