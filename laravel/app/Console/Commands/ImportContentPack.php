<?php

namespace App\Console\Commands;

use App\Services\ContentPack;
use Illuminate\Console\Command;

class ImportContentPack extends Command
{
    protected $signature = 'redecor:import-content {dir? : Folder holding pack.json (default: content-pack)} {--step= : Only this part, counted from 0. Lets the installer work in short requests}';

    protected $description = 'Load the company projects, photos and client logos as unpublished content';

    public function handle(): int
    {
        $pack = new ContentPack($this->argument('dir') ?: ContentPack::defaultDir());
        if ($this->option('step') !== null) {
            $this->line(json_encode(['label' => $pack->run((int) $this->option('step')), 'steps' => $pack->steps()]));

            return self::SUCCESS;
        }
        $bar = $this->output->createProgressBar($pack->steps());
        $pack->runAll(fn () => $bar->advance());
        $bar->finish();
        $this->newLine();
        $this->info('Loaded. Everything is unpublished: approve and publish it from the admin panel.');

        return self::SUCCESS;
    }
}
