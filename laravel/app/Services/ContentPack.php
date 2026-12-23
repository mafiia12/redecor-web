<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Client;
use App\Models\Image;
use App\Models\ImportLog;
use App\Models\Project;
use App\Models\ProjectImage;
use App\Models\Service;
use App\Models\Setting;
use App\Models\SiteImage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Loads the company's own projects, photos and client logos from a folder that ships with the release
 * (never from git). Everything arrives unpublished and unapproved. Rows that already exist are left alone.
 */
class ContentPack
{
    private array $pack;

    public function __construct(private readonly string $dir)
    {
        $file = $dir.'/pack.json';
        if (! is_file($file)) {
            throw new RuntimeException('pack.json not found in '.$dir);
        }
        $this->pack = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function defaultDir(): string
    {
        return base_path('content-pack');
    }

    public static function available(): bool
    {
        return is_file(self::defaultDir().'/pack.json');
    }

    public function steps(): int
    {
        return count($this->pack['projects']) + 1;
    }

    /** One project (or, last, the clients and site images) at a time, so shared hosting never times out. */
    public function run(int $step): string
    {
        $project = $this->pack['projects'][$step] ?? null;

        return $project ? $this->project($project) : $this->finish();
    }

    public function runAll(?callable $each = null): void
    {
        $this->clients();
        for ($i = 0; $i < $this->steps(); $i++) {
            $label = $this->run($i);
            $each && $each($i, $label);
        }
    }

    private function project(array $row): string
    {
        $this->clients();
        if (Project::where('slug', $row['slug'])->exists()) {
            return $row['title_en'];
        }

        DB::transaction(function () use ($row) {
            $clientId = $row['client'] ? Client::where('name', $row['client'])->value('id') : null;
            $project = Project::create(Arr::except($row, ['categories', 'services', 'photos', 'client']) + [
                'client_id' => $clientId,
                'client_name' => $clientId ? '' : ($row['client'] ?? ''),
                'published' => false,
            ]);
            $project->categories()->sync(Category::whereIn('slug', $row['categories'])->pluck('id'));
            $project->services()->sync(Service::whereIn('slug', $row['services'])->pluck('id'));

            $used = [];
            foreach ($row['photos'] as $photo) {
                $image = $this->image($photo['image']);
                if (isset($used[$image->id])) {
                    continue;
                }
                $used[$image->id] = true;
                $warnings = app(ImageStore::class)->qualityWarnings($image->width, $image->height, $photo['is_cover']);
                $project->photos()->create(Arr::except($photo, ['image']) + [
                    'image_id' => $image->id, 'quality_warnings' => $warnings ? implode(',', $warnings) : null,
                ]);
            }
        });

        return $row['title_en'];
    }

    private function clients(): void
    {
        if (Client::exists()) {
            return;
        }
        // All of them or none: a half list would look finished the next time.
        DB::transaction(function () {
            foreach ($this->pack['clients'] as $row) {
                Client::create(Arr::except($row, ['image']) + ['logo_image_id' => $this->image($row['image'])->id, 'published' => false]);
            }
        });
    }

    private function finish(): string
    {
        foreach ($this->pack['site_images'] ?? [] as $slot => $row) {
            if ($photo = $this->photo($row)) {
                SiteImage::firstOrCreate(['slot' => $slot], [
                    'image_id' => $photo->image_id, 'alt_en' => $row['alt_en'] ?? '', 'alt_ar' => $row['alt_ar'] ?? '',
                    'focal_x' => $row['focal_x'] ?? null, 'focal_y' => $row['focal_y'] ?? null,
                ]);
            }
        }
        foreach (['categories' => Category::class, 'services' => Service::class] as $group => $model) {
            foreach ($this->pack[$group] ?? [] as $slug => $row) {
                $item = $model::where('slug', $slug)->whereNull('image_id')->first();
                if (! $item) {
                    continue;
                }
                $imageId = isset($row['image']) ? $this->image($row['image'])->id : $this->photo($row)?->image_id;
                if ($imageId) {
                    $item->update(['image_id' => $imageId]);
                }
            }
        }
        if (isset($this->pack['home_pair']) && ! Setting::get('home_pair')['project']) {
            $pair = $this->pack['home_pair'];
            $project = Project::where('slug', $pair['project'])->first();
            if ($project) {
                Setting::put('home_pair', [
                    'project' => $project->id,
                    'render' => $this->photo(['project' => $pair['project'], 'n' => $pair['render']])?->id,
                    'executed' => $this->photo(['project' => $pair['project'], 'n' => $pair['executed']])?->id,
                ]);
            }
        }
        ImportLog::create([
            'user_email' => auth()->user()?->email ?? 'installer', 'kind' => 'content-pack', 'filename' => 'pack.json',
            'created' => Project::count(),
        ]);
        AuditLog::record('import', 'ContentPack', ['projects' => Project::count(), 'photos' => ProjectImage::count(), 'clients' => Client::count()]);

        return 'site images';
    }

    private function photo(array $row): ?ProjectImage
    {
        return ProjectImage::whereRelation('project', 'slug', $row['project'])->orderBy('sort_order')->skip($row['n'])->first();
    }

    private function image(array $row): Image
    {
        if ($found = Image::where('sha256', $row['sha256'])->first()) {
            return $found;
        }
        $disk = Storage::disk('public');
        foreach ($row['widths'] as $w) {
            $target = "{$row['key']}/{$w}.webp";
            if (! $disk->exists($target)) {
                $stream = fopen("{$this->dir}/media/{$target}", 'rb');
                $disk->writeStream($target, $stream);
                fclose($stream);
            }
        }

        return Image::create($row);
    }
}
