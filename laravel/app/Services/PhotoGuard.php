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
use Illuminate\Support\Facades\Storage;

/**
 * Photos are plain files that the web server sends by itself, so hiding a page does not close the address of its photos.
 * A photo that leaves the site therefore moves to a new address, and one that nothing uses is deleted after a while.
 */
class PhotoGuard
{
    /** Longer than the nightly backups are kept, so each of them still finds its photos. */
    public const KEEP_DAYS = Backup::KEEP_DATABASE + 1;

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
     * A project without approval was deleted, or lost these photos. They also leave the other places that use them:
     * nothing would tie them to the missing approval any more, and those places would begin to show them.
     */
    public function dropFromPlaces(iterable $ids): void
    {
        $ids = collect($ids)->diff(ProjectImage::whereIn('image_id', $ids)->pluck('image_id'));
        foreach (self::PLACES as [$model, $column]) {
            $model::whereIn($column, $ids)->get()->each(fn ($row) => $row instanceof SiteImage ? $row->delete() : $row->update([$column => null]));
        }
    }

    /** Which of these photos a visitor can meet. The same rule as SiteData::mayShow. */
    private function shown(Collection $ids): Collection
    {
        $open = ProjectImage::whereIn('image_id', $ids)->whereHas('project', fn ($q) => $q->publiclyVisible())->pluck('image_id');
        $closed = ProjectImage::whereIn('image_id', $ids)->pluck('image_id')->diff($open);
        $placed = collect(self::PLACES)->flatMap(fn ($place) => $place[0]::whereIn($place[1], $ids)
            ->when($place[0] !== SiteImage::class, fn ($q) => $q->where('is_visible', true))->pluck($place[1]));

        return $open->merge($placed->diff($closed))->merge(Client::publiclyVisible()->whereIn('logo_image_id', $ids)->pluck('logo_image_id'));
    }

    /** Notes which photos nothing uses, and deletes those that have been unused for long enough. */
    public function nightly(): int
    {
        $this->reconnect();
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
            for ($key = $image->key, $hop = 0; isset($moves[$key]) && ! $disk->directoryExists($key) && $hop < 100; $hop++) {
                $key = $moves[$key];
            }
            if ($key !== $image->key && $disk->directoryExists($key)) {
                $image->update(['key' => $key]);
            }
        }
    }
}
