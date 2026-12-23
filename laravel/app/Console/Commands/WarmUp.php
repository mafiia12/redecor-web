<?php

namespace App\Console\Commands;

use App\Services\PhotoGuard;
use App\Services\Release;
use Illuminate\Console\Command;

class WarmUp extends Command
{
    protected $signature = 'redecor:warm';

    protected $description = 'Clear old caches and prepare routes, views and the panel for speed. Run it after every update';

    public function handle(): int
    {
        // The settings in .env are not cached, so an edit to that file works at once.
        foreach (['optimize:clear', 'route:cache', 'view:cache', 'event:cache', 'filament:optimize'] as $command) {
            if ($this->callSilently($command) !== self::SUCCESS) {
                $this->error("{$command} failed.");

                return self::FAILURE;
            }
        }
        Release::linkMedia();
        app(PhotoGuard::class)->reconnect();
        $this->info('Ready.');

        return self::SUCCESS;
    }
}
