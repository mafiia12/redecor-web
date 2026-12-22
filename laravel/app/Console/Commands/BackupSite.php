<?php

namespace App\Console\Commands;

use App\Services\Backup;
use Illuminate\Console\Command;

class BackupSite extends Command
{
    protected $signature = 'redecor:backup {--full : Photos, attachments and documents too}';

    protected $description = 'Save the database (or everything) to storage/app/backups';

    public function handle(Backup $backup): int
    {
        $path = $this->option('full') ? $backup->full() : $backup->database();
        $this->info($path.' ('.number_format(filesize($path) / 1048576, 1).' MB)');

        return self::SUCCESS;
    }
}
