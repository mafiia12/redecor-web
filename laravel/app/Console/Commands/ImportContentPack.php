<?php

namespace App\Console\Commands;

use App\Services\ContentPack;
use Illuminate\Console\Command;

class ImportContentPack extends Command
{
    protected $signature = 'redecor:import-content {dir? : Folder holding pack.json (default: content-pack)}';

    protected $description = 'Load the company projects, photos and client logos as unpublished content';

    public function handle(): int
    {
        $pack = new ContentPack($this->argument('dir') ?: ContentPack::defaultDir());
        $bar = $this->output->createProgressBar($pack->steps());
        $pack->runAll(fn () => $bar->advance());
        $bar->finish();
        $this->newLine();
        $this->info('Loaded. Everything is unpublished: approve and publish it from the admin panel.');

        return self::SUCCESS;
    }
}
