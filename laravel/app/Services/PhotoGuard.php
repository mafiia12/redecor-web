<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Client;
use App\Models\Image;
use App\Models\ProjectImage;
use App\Models\Service;
use App\Models\SiteImage;
use App\Models\TeamMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Photos are plain files that the web server sends by itself, so hiding a page does not close the address of its photos.
 * A photo that leaves the site therefore moves to a new address, and one that nothing uses is deleted after a while.
 */
class PhotoGuard
{
    /** Longer than the nightly backups are kept, so each of them still finds its photos. */
    public const KEEP_DAYS = Backup::KEEP_DATABASE + 1;

    /** Photos that the database does not know wait here, in the private folder, until KEEP_DAYS are over. */
    public const PARKED = 'parked-photos';

    /** Places outside projects and clients that show a photo. */
    private const PLACES = [[SiteImage::class, 'image_id'], [Category::class, 'image_id'], [Service::class, 'image_id'], [Service::class, 'hero_image_id'], [TeamMember::class, 'image_id']];

    /** Something that showed these photos was hidden, changed or deleted. Those no visitor can meet any more move. */
    public function release(iterable $ids): void
    {
        $ids = collect($ids)->filter()->unique()->values();
        if ($ids->isNotEmpty()) {
            DB::afterCommit(fn () => Image::findMany($ids->diff($this->shown($ids)))->each->changeAddress());
        }
    }

    /**
     * A project or client without approval was deleted, or lost these photos. They also leave the other places that use them:
     * nothing would tie them to the missing approval any more, and those places would begin to show them.
     */
    public function dropFromPlaces(iterable $ids): void
    {
        $ids = collect($ids)->filter()->diff($this->owned(collect($ids)));
        foreach (self::PLACES as [$model, $column]) {
            $model::whereIn($column, $ids)->get()->each(fn ($row) => $row instanceof SiteImage ? $row->delete() : $row->update([$column => null]));
        }
    }

    /** The photos of projects and the logos of clients, or those of them in $ids. With $open only what visitors may see. */
    private function owned(?Collection $ids = null, bool $open = false): Collection
    {
        $photos = ProjectImage::query()->when($open, fn ($q) => $q->whereHas('project', fn ($p) => $p->publiclyVisible()));
        $logos = Client::whereNotNull('logo_image_id')->when($open, fn ($q) => $q->publiclyVisible());

        return $photos->when($ids, fn ($q) => $q->whereIn('image_id', $ids))->pluck('image_id')
            ->merge($logos->when($ids, fn ($q) => $q->whereIn('logo_image_id', $ids))->pluck('logo_image_id'))->unique();
    }

    /** Photos and logos that wait for an approval. No place on the site may show them, whoever put them there. */
    public function closed(?Collection $ids = null): Collection
    {
        return $this->owned($ids)->diff($this->owned($ids, open: true));
    }

    /** Which of these photos a visitor can meet. The same rule as SiteData::mayShow. */
    private function shown(Collection $ids): Collection
    {
        $placed = collect(self::PLACES)->flatMap(fn ($place) => $place[0]::whereIn($place[1], $ids)
            ->when($place[0] !== SiteImage::class, fn ($q) => $q->where('is_visible', true))->pluck($place[1]));

        return $placed->diff($this->closed($ids))->merge($this->owned($ids, open: true));
    }

    /** Notes which photos nothing uses, and deletes those that have been unused for long enough. */
    public function nightly(): int
    {
        $this->reconnect();
        // Not the newest ones: an upload writes its files first and its row in the database after them.
        $this->park(olderThan: 86400);
        $disk = Storage::disk('local');
        foreach ($disk->directories(self::PARKED) as $dir) {
            if (filemtime($disk->path($dir)) < now()->subDays(self::KEEP_DAYS)->getTimestamp()) {
                $disk->deleteDirectory($dir);
            }
        }
        $used = function (Builder $q) {
            foreach ([...self::PLACES, [ProjectImage::class, 'image_id'], [Client::class, 'logo_image_id']] as [$model, $column]) {
                $q->orWhereIn('id', $model::whereNotNull($column)->select($column));
            }
        };
        Image::whereNotNull('unused_since')->where($used)->update(['unused_since' => null]);
        Image::whereNull('unused_since')->whereNot($used)->update(['unused_since' => now()]);
        $old = Image::where('unused_since', '<', now()->subDays(self::KEEP_DAYS))->get();
        $old->each->delete();
        if ($old->isNotEmpty()) {
            AuditLog::record('unused-photos-deleted', 'Image', ['count' => $old->count()]);
        }

        return $old->count();
    }

    /**
     * Files of photos that the database does not know, such as those added after a backup that was just put back.
     * Nobody can hide or delete them from the panel, so they leave the web folder. An undo brings them back.
     */
    public function park(int $olderThan = 0): void
    {
        $disk = Storage::disk('public');
        $known = Image::pluck('key')->flip();
        foreach ($disk->directories() as $key) {
            if (! preg_match('/^[0-9a-f]{32}$/', $key) || $known->has($key) || ($olderThan && filemtime($disk->path($key)) > now()->getTimestamp() - $olderThan)) {
                continue;
            }
            $to = Storage::disk('local')->path(self::PARKED.'/'.$key);
            File::ensureDirectoryExists(dirname($to), 0750);
            if (File::moveDirectory($disk->path($key), $to, overwrite: true)) {
                touch($to, now()->getTimestamp());
            }
        }
    }

    private function unpark(string $key): bool
    {
        $from = Storage::disk('local')->path(self::PARKED.'/'.$key);

        return is_dir($from) && File::moveDirectory($from, Storage::disk('public')->path($key));
    }

    /** A database that was put back may name an address that a photo has left since. Follows it to where the files are. */
    public function reconnect(): void
    {
        $moves = [];
        foreach (explode("\n", (string) Storage::disk('local')->get(Image::MOVES)) as $line) {
            [$from, $to] = explode(' ', trim($line)) + ['', ''];
            $moves[$from] = $to;
        }
        $disk = Storage::disk('public');
        foreach (Image::lazyById() as $image) {
            $key = $image->key;
            for ($hop = 0; ! ($found = $disk->directoryExists($key) || $this->unpark($key)) && isset($moves[$key]) && $hop < 100; $hop++) {
                $key = $moves[$key];
            }
            if ($found && $key !== $image->key) {
                $image->update(['key' => $key]);
            }
        }
    }
}
