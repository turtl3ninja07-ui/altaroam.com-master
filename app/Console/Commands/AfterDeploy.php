<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Runs from composer's post-install-cmd, so every Forge deploy (git pull →
 * composer install → …) restarts the queue workers on the new code even when
 * the Forge deploy script itself has no `queue:restart`. Never fails the
 * install, and does nothing outside production.
 */
#[Signature('altaroam:after-deploy')]
#[Description('Restart the queue workers after a production deploy (called by composer install)')]
class AfterDeploy extends Command
{
    public function handle(): int
    {
        if (! $this->laravel->isProduction()) {
            return self::SUCCESS;
        }

        try {
            $this->call('queue:restart');
        } catch (Throwable $e) {
            $this->warn('queue:restart failed: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
