<?php

namespace App\Console\Commands;

use App\Services\Backup;
use Illuminate\Console\Command;
use RuntimeException;

class RestoreSite extends Command
{
    protected $signature = 'redecor:restore {file : A file from storage/app/backups, or a full path} {--yes : Do not ask}';

    protected $description = 'Put a backup back in place of the current content';

    public function handle(Backup $backup): int
    {
        $file = Backup::find($this->argument('file')) ?? realpath($this->argument('file'));
        if (! $file) {
            $this->error('Not found. Available: '.implode(', ', array_column(Backup::all(), 'name')));

            return self::FAILURE;
        }
        if (! $this->option('yes') && ! $this->confirm('This replaces the current content of '.config('database.connections.mysql.database').'. Continue?')) {
            return self::FAILURE;
        }
        try {
            $before = $backup->restore($file);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Restored. The previous state is in '.$before);

        return self::SUCCESS;
    }
}
