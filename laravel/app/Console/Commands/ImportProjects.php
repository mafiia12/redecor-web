<?php

namespace App\Console\Commands;

use App\Services\ProjectImporter;
use Illuminate\Console\Command;

class ImportProjects extends Command
{
    protected $signature = 'redecor:import-projects {file} {--update : Change existing projects too} {--apply : Write, instead of only reporting}';

    protected $description = 'Projects from Excel, CSV or JSON. Reports only, unless --apply is given';

    public function handle(ProjectImporter $importer): int
    {
        $rows = $importer->read($this->argument('file'), basename($this->argument('file')));
        $plan = $this->option('apply')
            ? $importer->apply($rows, (bool) $this->option('update'), basename($this->argument('file')))['plan']
            : $importer->plan($rows, (bool) $this->option('update'));
        $this->table(['Row', 'Slug', 'Action', 'Notes'], array_map(fn ($r) => [$r['row'], $r['slug'], $r['action'], implode('; ', [...$r['errors'], ...$r['notes']])], $plan));

        return in_array('error', array_column($plan, 'action'), true) ? self::FAILURE : self::SUCCESS;
    }
}
