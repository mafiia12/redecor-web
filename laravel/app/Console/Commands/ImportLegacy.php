<?php

namespace App\Console\Commands;

use App\Services\LegacyImport;
use Illuminate\Console\Command;

class ImportLegacy extends Command
{
    protected $signature = 'redecor:import-legacy
        {database : SQLite file of the previous version (redecor.db)}
        {--media= : Its upload folder (default: "uploads" beside the database)}
        {--private= : Its private files folder (default: "attachments" beside the database)}
        {--apply : Write the data. Without this it only reports}';

    protected $description = 'Bring real projects, clients, enquiries and history over from the previous website';

    public function handle(): int
    {
        $database = $this->argument('database');
        $folder = dirname($database);
        try {
            $result = (new LegacyImport($database, $this->option('media') ?: "{$folder}/uploads", $this->option('private') ?: "{$folder}/attachments"))->run($this->option('apply'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->table(['Item', 'Count'], collect($result['counts'])->map(fn ($n, $what) => [$what, $n])->values());
        foreach ($result['notes'] as $note) {
            $this->line('- '.$note);
        }
        $this->newLine();
        $this->info($this->option('apply') ? "Imported. Backup taken first: {$result['backup']}" : 'Nothing was written. Run it again with --apply to import.');

        return self::SUCCESS;
    }
}
