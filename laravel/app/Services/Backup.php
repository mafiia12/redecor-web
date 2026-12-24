<?php

namespace App\Services;

use App\Models\Image;
use Generator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Database and file backups written in plain PHP, because shared hosting does not promise mysqldump.
 * They live in storage/app/backups, outside the web folder. Download them from the panel and keep a copy elsewhere.
 */
class Backup
{
    private const END = ";\n-- end\n";

    private const LAST = 'SET FOREIGN_KEY_CHECKS = 1';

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
                gzwrite($out, '-- RE DECOR & MORE database backup, '.now()->toIso8601String()."\n");
                foreach (['SET NAMES utf8mb4', "SET time_zone = '+00:00'", 'SET FOREIGN_KEY_CHECKS = 0'] as $sql) {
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
                gzwrite($out, self::LAST.self::END);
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
                if (str_contains($name, 'livewire-tmp') || str_starts_with($name, 'private/'.PhotoGuard::PARKED)) {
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

    /**
     * Puts a backup back. The file is read to its end before anything changes, and the current state is saved first:
     * if a step fails, that state comes back by itself, and after a wrong choice it can be restored by hand.
     */
    public function restore(string $path): string
    {
        $tmp = null;
        try {
            if (str_ends_with($path, '.zip')) {
                $tmp = self::dir().'/restore-'.bin2hex(random_bytes(6));
                $this->unpack($path, $tmp);
            }
            $file = $tmp ? $tmp.'/database.sql.gz' : $path;
            iterator_count($this->statements($file));
            $before = $this->database('before-restore');
            // The list of moved photos is joined, not replaced: the one in use knows the moves made since this backup.
            if ($tmp && is_file($list = "{$tmp}/private/".Image::MOVES)) {
                File::append($list, "\n".Storage::disk('local')->get(Image::MOVES));
            }
            // Photos first. They only add to what is there, so a full disk stops here with the site as it was.
            foreach ($tmp ? ['public', 'private'] : [] as $disk) {
                if (is_dir("{$tmp}/{$disk}") && ! File::copyDirectory("{$tmp}/{$disk}", storage_path("app/{$disk}"))) {
                    throw new RuntimeException(__('admin.restore.files'));
                }
            }
            $failed = null;
            try {
                $this->load($file);
                Artisan::call('migrate', ['--force' => true]);
                app(PhotoGuard::class)->reconnect();
            } catch (Throwable $e) {
                report($e);
                $this->load($before);
                $failed = $e;
            } finally {
                Cache::flush();
            }
            // Photos that this database does not know, such as those added since the backup, must not stay open to visitors.
            rescue(fn () => app(PhotoGuard::class)->park());
            if ($failed) {
                throw new RuntimeException(__('admin.restore.undone'), previous: $failed);
            }
        } finally {
            if ($tmp) {
                File::deleteDirectory($tmp);
            }
        }

        return $before;
    }

    private function unpack(string $path, string $dir): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException(__('admin.restore.not_ours'));
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_contains($name, '..') || ! preg_match('#^(database\.sql\.gz$|public/|private/)#', $name)) {
                throw new RuntimeException(__('admin.restore.not_ours'));
            }
        }
        File::ensureDirectoryExists($dir);
        $done = $zip->locateName('database.sql.gz') !== false && $zip->extractTo($dir);
        $zip->close();
        if (! $done) {
            throw new RuntimeException(__('admin.restore.not_ours'));
        }
    }

    private function load(string $file): void
    {
        try {
            $kept = [];
            foreach ($this->statements($file) as $sql) {
                DB::unprepared($sql);
                if (preg_match('/^CREATE TABLE `(\w+)`/', $sql, $hit)) {
                    $kept[] = $hit[1];
                }
            }
            // Tables this version added after the backup was made. The migrations create them again.
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            foreach (array_diff(array_intersect($this->ownTables(), $this->tables()), $kept) as $table) {
                DB::statement("DROP TABLE `{$table}`");
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /** The statements of a backup file, one by one. A file that is cut short or is something else ends in an exception. */
    private function statements(string $file): Generator
    {
        $in = @gzopen($file, 'rb');
        if (! $in) {
            throw new RuntimeException(__('admin.restore.not_ours'));
        }
        $sql = '';
        $last = '';
        try {
            while (($line = @gzgets($in)) !== false) {
                if ($line === "-- end\n") {
                    yield $last = rtrim($sql, ";\n");
                    $sql = '';
                } elseif ($sql !== '' || ! str_starts_with($line, '-- ')) {
                    $sql .= $line;
                }
            }
        } finally {
            gzclose($in);
        }
        if (trim($sql) !== '' || $last !== self::LAST) {
            throw new RuntimeException(__('admin.restore.cut_short'));
        }
    }

    /** @return string[] the tables made by the migrations of this version, never those of another program */
    private function ownTables(): array
    {
        preg_match_all("/Schema::create\('(\w+)'/", implode('', array_map(file_get_contents(...), File::glob(database_path('migrations/*.php')))), $hits);

        return $hits[1];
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
