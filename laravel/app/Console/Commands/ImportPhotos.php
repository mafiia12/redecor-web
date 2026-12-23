<?php

namespace App\Console\Commands;

use App\Services\BulkPhotos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ImportPhotos extends Command
{
    protected $signature = 'redecor:import-photos {folder} {--map= : CSV that says where each file goes} {--override : Accept small photos} {--apply : Write, instead of only reporting}';

    protected $description = 'Attach a folder of photos, with its subfolders, to their projects. Reports only, unless --apply is given';

    public function handle(BulkPhotos $bulk): int
    {
        $files = collect(File::allFiles($this->argument('folder')))->reject(fn ($f) => strtolower($f->getExtension()) === 'csv')->map(fn ($f) => ['name' => $f->getRelativePathname(), 'path' => $f->getPathname()])->values()->all();
        $plan = $bulk->plan($files, $bulk->mapping($this->option('map')), (bool) $this->option('override'));
        if ($this->option('apply')) {
            $plan = $bulk->apply($plan, basename($this->argument('folder')), (bool) $this->option('override'));
        }
        $this->table(['File', 'Project', 'Kind', 'Action', 'Reason'], array_map(fn ($r) => [$r['file'], $r['project'], $r['kind'], $r['action'], $r['reason']], $plan));

        return self::SUCCESS;
    }
}
