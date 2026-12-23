<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ImportLog;
use App\Models\Project;
use App\Models\ProjectImage;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Many project photos at once. The file name says where each one goes:
 *   <project-slug>__<nn>__<render|executed>[__cover].<jpg|jpeg|png|webp>
 * A CSV (filename,project_slug,order,kind,is_cover,alt_en,alt_ar) can say it instead for the files it lists.
 */
class BulkPhotos
{
    public const MAX_FILES = 500;

    private const NAME = '/^(?<slug>[a-z0-9][a-z0-9\-]*)__(?<nn>\d{1,3})__(?<kind>render|executed)(?<cover>__cover)?\.(?:jpe?g|png|webp)$/i';

    public function __construct(private readonly ImageStore $store) {}

    /**
     * Uploaded photos and ZIP files become one list. ZIPs are unpacked into $dir. Inside a ZIP the name keeps its
     * folder, because "villa/1.jpg" and "office/1.jpg" are two photos.
     *
     * @param  list<array{name: string, path: string}>  $uploads
     * @return list<array{name: string, path: string}>
     */
    public function expand(array $uploads, string $dir): array
    {
        $files = [];
        foreach ($uploads as ['name' => $name, 'path' => $path]) {
            if (! str_ends_with(strtolower($name), '.zip')) {
                $files[] = ['name' => $name, 'path' => $path];

                continue;
            }
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                throw new RuntimeException(__('admin.bulk.bad_zip', ['name' => $name]));
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += $zip->statIndex($i)['size'];
            }
            if ($zip->numFiles > self::MAX_FILES || $total > 2 * 1024 ** 3) {
                throw new RuntimeException(__('admin.bulk.big_zip', ['name' => $name]));
            }
            File::ensureDirectoryExists($dir);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = str_replace('\\', '/', $zip->getNameIndex($i));
                $base = basename($entry);
                if (str_ends_with($entry, '/') || str_starts_with($base, '.') || ! preg_match('/\.(jpe?g|png|webp)$/i', $base)) {
                    continue;
                }
                // The name inside the ZIP is never used as a path.
                $target = $dir.'/'.bin2hex(random_bytes(8));
                $in = $zip->getStreamIndex($i);
                file_put_contents($target, $in);
                $files[] = ['name' => $entry, 'path' => $target];
            }
        }
        if (count($files) > self::MAX_FILES) {
            throw new RuntimeException(__('admin.bulk.too_many', ['n' => self::MAX_FILES]));
        }

        return $files;
    }

    /** @return array<string, array<string, string>> */
    public function mapping(?string $path): array
    {
        if (! $path) {
            return [];
        }
        if (! mb_check_encoding(file_get_contents($path), 'UTF-8')) {
            throw new RuntimeException(__('admin.import.bad_csv'));
        }
        $in = fopen($path, 'rb');
        // Excel separates with ; where the comma is the decimal sign.
        $first = (string) fgets($in);
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($in);
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), fgetcsv($in, separator: $separator, escape: '') ?: []);
        $out = [];
        while (($cells = fgetcsv($in, separator: $separator, escape: '')) !== false) {
            $row = [];
            foreach ($header as $i => $h) {
                $row[$h] = trim((string) ($cells[$i] ?? ''));
            }
            if (($row['filename'] ?? '') !== '') {
                $out[self::key($row['filename'])] = $row;
            }
        }
        fclose($in);

        return $out;
    }

    /**
     * Decides what would happen to every file. Writes nothing.
     *
     * @param  list<array{name: string, path: string}>  $files
     */
    public function plan(array $files, array $mapping = [], bool $override = false): array
    {
        $projects = Project::with('photos.image')->get()->keyBy('slug');
        $names = array_count_values(array_map(fn ($f) => self::key($f['name']), $files));
        // A CSV may name a photo without its folder, as long as only one photo has that name.
        $loose = array_count_values(array_map(fn ($f) => basename(self::key($f['name'])), $files));
        $seen = [];
        $plan = [];
        foreach ($files as ['name' => $name, 'path' => $path]) {
            $row = ['file' => $name, 'path' => $path, 'slug' => '', 'project' => '', 'order' => null, 'kind' => '', 'cover' => false, 'alt_en' => '', 'alt_ar' => '', 'warnings' => [], 'action' => 'reject', 'reason' => ''];
            $key = self::key($name);
            $base = basename($key);
            $m = $mapping[$key] ?? (isset($names[$base]) ? null : ($mapping[$base] ?? null));
            if ($m && (isset($mapping[$key]) ? $names[$key] : $loose[$base]) > 1) {
                $plan[] = ['reason' => __('admin.bulk.two_fit', ['name' => $m['filename']])] + $row;

                continue;
            }
            if ($m) {
                $row = array_merge($row, [
                    'slug' => $m['project_slug'] ?? '', 'order' => ctype_digit($m['order'] ?? '') ? (int) $m['order'] : null, 'kind' => strtolower($m['kind'] ?? ''),
                    'cover' => in_array(strtolower($m['is_cover'] ?? ''), ['1', 'true', 'yes', 'y', 'cover'], true), 'alt_en' => $m['alt_en'] ?? '', 'alt_ar' => $m['alt_ar'] ?? '',
                ]);
            } elseif (preg_match(self::NAME, basename($name), $hit)) {
                $row = array_merge($row, ['slug' => strtolower($hit['slug']), 'order' => (int) $hit['nn'], 'kind' => strtolower($hit['kind']), 'cover' => ($hit['cover'] ?? '') !== '']);
            } else {
                $plan[] = ['reason' => __('admin.bulk.bad_name')] + $row;

                continue;
            }
            $project = $projects->get($row['slug']);
            $sha = hash_file('sha256', $path);
            if (! in_array($row['kind'], ProjectImage::KINDS, true)) {
                $row['reason'] = __('admin.bulk.bad_kind');
            } elseif (! $project) {
                $row['reason'] = __('admin.bulk.no_project', ['slug' => $row['slug']]);
            } elseif (max(mb_strlen($row['alt_en']), mb_strlen($row['alt_ar'])) > 300) {
                $row['reason'] = __('admin.bulk.long_alt', ['n' => 300]);
            } elseif (isset($seen[$sha])) {
                [$row['action'], $row['reason']] = ['skip', __('admin.bulk.same_as', ['name' => $seen[$sha]])];
            } elseif ($project->photos->contains(fn ($p) => $p->image->sha256 === $sha)) {
                [$row['action'], $row['reason']] = ['skip', __('admin.bulk.already')];
            } else {
                $seen[$sha] = $name;
                $info = @getimagesize($path);
                $row['warnings'] = $info ? $this->store->qualityWarnings($info[0], $info[1], $row['cover']) : [];
                if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
                    $row['reason'] = __('admin.image_type');
                } elseif ($row['warnings'] && ! $override) {
                    $row['reason'] = __('admin.bulk.weak').' '.implode('، ', array_map(fn ($w) => __("admin.quality.{$w}"), $row['warnings']));
                } else {
                    $row['action'] = 'create';
                }
            }
            $row['project'] = $project?->title_en ?? '';
            $plan[] = $row;
        }

        return $plan;
    }

    /** Attaches the photos that passed. A photo that fails is reported and the rest go on. */
    public function apply(array $plan, string $label, bool $override = false): array
    {
        $done = 0;
        $backup = '';
        if (in_array('create', array_column($plan, 'action'), true)) {
            $backup = basename(app(Backup::class)->database('before-photos'));
        }
        foreach ($plan as &$row) {
            if ($row['action'] !== 'create') {
                continue;
            }
            try {
                $project = Project::where('slug', $row['slug'])->firstOrFail();
                $image = $this->store->fromPath($row['path'], basename($row['file']));
                if ($project->photos()->where('image_id', $image->id)->exists()) {
                    [$row['action'], $row['reason']] = ['skip', __('admin.bulk.already')];

                    continue;
                }
                $isCover = $row['cover'] || ! $project->photos()->exists();
                if ($isCover) {
                    $project->photos()->update(['is_cover' => false]);
                }
                $project->photos()->create([
                    'image_id' => $image->id, 'kind' => $row['kind'], 'is_cover' => $isCover, 'sort_order' => ($row['order'] ?? 99) * 10, 'alt_en' => $row['alt_en'], 'alt_ar' => $row['alt_ar'],
                    'quality_warnings' => $row['warnings'] ? implode(',', $row['warnings']) : null,
                    'quality_override_by' => $row['warnings'] && $override ? auth()->user()?->email : null, 'quality_override_at' => $row['warnings'] && $override ? now() : null,
                ]);
                $done++;
            } catch (Throwable $e) {
                report($e);
                [$row['action'], $row['reason']] = ['reject', $e instanceof RuntimeException ? $e->getMessage() : __('admin.image_broken')];
            }
        }
        unset($row);
        $count = array_count_values(array_column($plan, 'action'));
        ImportLog::create([
            'user_email' => auth()->user()?->email ?? 'system', 'kind' => 'images', 'filename' => mb_substr($label, 0, 255), 'backup_file' => $backup,
            'created' => $done, 'skipped' => $count['skip'] ?? 0, 'errors' => $count['reject'] ?? 0,
        ]);
        AuditLog::record('bulk-photos', 'ProjectImage', ['added' => $done]);

        return $plan;
    }

    /** File names are compared without upper and lower case, and with one kind of slash. */
    private static function key(string $name): string
    {
        return mb_strtolower(ltrim(str_replace('\\', '/', $name), './'));
    }
}
