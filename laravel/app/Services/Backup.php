<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * Database and file backups written in plain PHP, because shared hosting does not promise mysqldump.
 * They live in storage/app/backups, outside the web folder. Download them from the panel and keep a copy elsewhere.
 */
class Backup
{
    private const END = ";\n-- end\n";

    public const KEEP_DATABASE = 14;

    public const KEEP_FULL = 2;

    public static function dir(): string
    {
        $dir = config('redecor.backup_dir') ?: storage_path('app/backups');
        File::ensureDirectoryExists($dir, 0750);

        return $dir;
    }

    /** @return array<int, array{name: string, size: int, time: int}> newest first */
    public static function all(): array
    {
        return collect(File::glob(self::dir().'/*.{sql.gz,zip}', GLOB_BRACE))
            ->map(fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)])
            ->sortByDesc('time')->values()->all();
    }

    /** Full path of a backup by its file name, or null. The name comes from a browser, so nothing else is accepted. */
    public static function find(string $name): ?string
    {
        return preg_match('/^[A-Za-z0-9._-]+\.(sql\.gz|zip)$/', $name) && is_file(self::dir().'/'.$name) ? self::dir().'/'.$name : null;
    }

    /** Copies every table of this site's own database into one compressed file. */
    public function database(string $reason = 'manual'): string
    {
        $path = self::dir().'/db-'.now()->format('Ymd-His').'-'.substr(bin2hex(random_bytes(3)), 0, 4).'-'.str($reason)->slug().'.sql.gz';
        $out = gzopen($path.'.part', 'wb6');
        if (! $out) {
            throw new RuntimeException('Cannot write to '.self::dir());
        }
        $pdo = DB::connection()->getPdo();
        try {
            // One consistent picture of all tables, even while visitors use the site.
            if (DB::transactionLevel() === 0) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }
            DB::transaction(function () use ($out, $pdo) {
                gzwrite($out, "-- RE DECOR & MORE database backup, ".now()->toIso8601String()."\n");
                foreach (["SET NAMES utf8mb4", "SET time_zone = '+00:00'", 'SET FOREIGN_KEY_CHECKS = 0'] as $sql) {
                    gzwrite($out, $sql.self::END);
                }
                foreach ($this->tables() as $table) {
                    $create = (array) DB::selectOne("SHOW CREATE TABLE `{$table}`");
                    gzwrite($out, "DROP TABLE IF EXISTS `{$table}`".self::END.$create['Create Table'].self::END);
                    if (in_array($table, ['sessions', 'cache', 'cache_locks'], true)) {
                        continue;
                    }
                    $batch = [];
                    foreach (DB::table($table)->useWritePdo()->cursor() as $row) {
                        $row = (array) $row;
                        $batch[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? $v : $pdo->quote((string) $v)), $row)).')';
                        if (count($batch) === 100) {
                            $this->insert($out, $table, array_keys($row), $batch);
                            $batch = [];
                        }
                    }
                    if ($batch) {
                        $this->insert($out, $table, array_keys($row), $batch);
                    }
                }
                gzwrite($out, 'SET FOREIGN_KEY_CHECKS = 1'.self::END);
            });
        } finally {
            gzclose($out);
        }
        rename($path.'.part', $path);
        @chmod($path, 0640);

        return $path;
    }

    /** Database plus every uploaded photo, private attachment and document, in one ZIP. */
    public function full(string $reason = 'manual'): string
    {
        $dump = $this->database($reason);
        $path = self::dir().'/full-'.now()->format('Ymd-His').'-'.substr(bin2hex(random_bytes(3)), 0, 4).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Cannot create '.$path);
        }
        $zip->addFile($dump, 'database.sql.gz');
        foreach (['public', 'private'] as $disk) {
            $root = storage_path("app/{$disk}");
            foreach (is_dir($root) ? File::allFiles($root) : [] as $file) {
                $name = "{$disk}/".str_replace('\\', '/', $file->getRelativePathname());
                if (str_contains($name, 'livewire-tmp')) {
                    continue;
                }
                $zip->addFile($file->getPathname(), $name);
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
        }
        if (! $zip->close()) {
            throw new RuntimeException('The backup could not be finished. Is there enough disk space?');
        }
        unlink($dump);
        @chmod($path, 0640);

        return $path;
    }

    public function nightly(): void
    {
        $this->database('nightly');
        if (now()->isFriday()) {
            $this->full('weekly');
        }
        $this->prune();
    }

    public function prune(): void
    {
        foreach (['db-*.sql.gz' => self::KEEP_DATABASE, 'full-*.zip' => self::KEEP_FULL] as $pattern => $keep) {
            $files = File::glob(self::dir().'/'.$pattern);
            rsort($files);
            File::delete(array_slice($files, $keep));
        }
    }

    /** Puts a backup back. The current state is saved first, so a wrong choice can be undone. */
    public function restore(string $path): string
    {
        $before = $this->database('before-restore');
        if (str_ends_with($path, '.zip')) {
            $zip = new ZipArchive;
            if ($zip->open($path) !== true || $zip->locateName('database.sql.gz') === false) {
                throw new RuntimeException('This ZIP is not a backup made by this site.');
            }
            $tmp = self::dir().'/restore-'.bin2hex(random_bytes(6));
            File::ensureDirectoryExists($tmp);
            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    if (str_contains($name, '..') || ! preg_match('#^(database\.sql\.gz|public/|private/)#', $name)) {
                        throw new RuntimeException('Unexpected file in the backup: '.$name);
                    }
                }
                $zip->extractTo($tmp);
                $zip->close();
                $this->load($tmp.'/database.sql.gz');
                foreach (['public', 'private'] as $disk) {
                    if (is_dir("{$tmp}/{$disk}")) {
                        File::copyDirectory("{$tmp}/{$disk}", storage_path("app/{$disk}"));
                    }
                }
            } finally {
                File::deleteDirectory($tmp);
            }
        } else {
            $this->load($path);
        }

        return $before;
    }

    private function load(string $file): void
    {
        $in = gzopen($file, 'rb');
        if (! $in) {
            throw new RuntimeException('Cannot read '.$file);
        }
        $sql = '';
        try {
            while (! gzeof($in)) {
                $line = gzgets($in);
                if ($line === "-- end\n") {
                    DB::unprepared(rtrim($sql, ";\n"));
                    $sql = '';
                } elseif ($sql !== '' || ! str_starts_with($line, '-- ')) {
                    $sql .= $line;
                }
            }
        } finally {
            gzclose($in);
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        if (trim($sql) !== '') {
            throw new RuntimeException('The backup file is cut short.');
        }
    }

    /** @return string[] */
    private function tables(): array
    {
        return array_map(fn ($r) => array_values((array) $r)[0], DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
    }

    private function insert($out, string $table, array $columns, array $rows): void
    {
        gzwrite($out, "INSERT INTO `{$table}` (`".implode('`,`', $columns).'`) VALUES '.implode(',', $rows).self::END);
    }
}
