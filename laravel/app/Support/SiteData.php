<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Client;
use App\Models\Image;
use App\Models\Office;
use App\Models\Project;
use App\Models\ProjectImage;
use App\Models\Service;
use App\Models\Setting;
use App\Models\SiteDocument;
use App\Models\SiteImage;
use Illuminate\Support\Collection;

/** Data that several public pages share. Read once per request. */
class SiteData
{
    private static function once(string $key, callable $load): mixed
    {
        $bag = request()->attributes;
        if (! $bag->has("site.{$key}")) {
            $bag->set("site.{$key}", $load());
        }

        return $bag->get("site.{$key}");
    }

    public static function offices(): Collection
    {
        return self::once('offices', fn () => Office::visible()->get());
    }

    public static function categories(): Collection
    {
        return self::once('categories', fn () => Category::where('is_visible', true)->orderBy('sort_order')->with('image')
            ->withCount(['projects as visible_count' => fn ($q) => $q->visible()])->get());
    }

    public static function services(): Collection
    {
        return self::once('services', fn () => Service::where('is_visible', true)->orderBy('sort_order')->with(['image', 'heroImage'])->get());
    }

    public static function profile(): ?SiteDocument
    {
        return self::once('profile', fn () => SiteDocument::public('company-profile'));
    }

    private static function whatsappNumber(): string
    {
        return preg_replace('/\D+/', '', (string) (self::offices()->first()?->field('whatsapp') ?: Setting::get('whatsapp')));
    }

    public static function whatsapp(string $message): string
    {
        return 'https://wa.me/'.self::whatsappNumber().'?text='.rawurlencode($message);
    }

    /** The WhatsApp number as people read it. Egyptian mobiles are grouped the way they are said. */
    public static function whatsappLabel(): string
    {
        return '+'.preg_replace('/^(20)(1\d{2})(\d{3})(\d{4})$/', '$1 $2 $3 $4', self::whatsappNumber());
    }

    /**
     * A photo taken from a client's project obeys that project's approval, wherever it is used.
     * Photos that belong to no project are always allowed.
     */
    public static function mayShow(?Image $image): bool
    {
        if (! $image) {
            return false;
        }
        if (Visibility::previewing()) {
            return true;
        }
        $hidden = self::once('hidden_images', function () {
            $open = ProjectImage::whereHas('project', fn ($q) => $q->publiclyVisible())->pluck('image_id')->flip();

            return ProjectImage::pluck('image_id')->reject(fn ($id) => $open->has($id))->flip();
        });

        return ! $hidden->has($image->id);
    }

    public static function slot(string $slot): ?SiteImage
    {
        $all = self::once('slots', fn () => SiteImage::with('image')->get()->keyBy('slot'));
        $found = $all->get($slot);

        return $found && self::mayShow($found->image) ? $found : null;
    }

    /** The photo for a category box: the one chosen in the panel, or the cover of its first visible project that no other box uses. */
    public static function categoryImage(Category $category): ?Image
    {
        return self::once('category_images', function () {
            $all = self::categories();
            $images = $all->filter(fn ($c) => self::mayShow($c->image))->mapWithKeys(fn ($c) => [$c->id => $c->image]);
            foreach ($all->reject(fn ($c) => $images->has($c->id)) as $c) {
                $covers = $c->projects()->visible()->ordered()->withCover()->limit(12)->get()->map(fn (Project $p) => $p->cover()?->image)->filter();
                $images[$c->id] = $covers->first(fn (Image $i) => ! $images->contains('id', $i->id)) ?? $covers->first();
            }

            return $images;
        })->get($category->id);
    }

    /**
     * The photo for a service: the one chosen in the panel, or the cover of a visible project.
     * A project that used the service comes first, and no two services show the same photo.
     */
    public static function serviceImage(Service $service): ?Image
    {
        return self::once('service_images', function () {
            $all = self::services();
            $images = $all->mapWithKeys(fn ($s) => [$s->id => collect([$s->image, $s->heroImage])->first(fn ($i) => self::mayShow($i))])->filter();
            $empty = $all->reject(fn ($s) => $images->has($s->id));
            if ($empty->isEmpty()) {
                return $images;
            }
            $projects = Project::visible()->ordered()->withCover()->with('services:id')->get()->filter(fn (Project $p) => $p->cover());
            foreach ($empty as $s) {
                $free = $projects->reject(fn (Project $p) => $images->contains('id', $p->cover()->image_id));
                $images[$s->id] = ($free->first(fn (Project $p) => $p->services->contains('id', $s->id)) ?? $free->first())?->cover()->image;
            }

            return $images;
        })->get($service->id);
    }

    /** The design view and the photo of the finished work that the home page puts side by side. */
    public static function homePair(): ?array
    {
        $pair = Setting::get('home_pair') ?? [];
        $project = ($pair['project'] ?? null) ? Project::visible()->with('photos')->find($pair['project']) : null;
        $project ??= Project::visible()->ordered()->with('photos')
            ->whereHas('photos', fn ($q) => $q->where('kind', 'render'))->whereHas('photos', fn ($q) => $q->where('kind', 'executed'))->first();
        if (! $project) {
            return null;
        }
        $render = $project->photos->firstWhere('id', $pair['render'] ?? null) ?? $project->gallery('render')->first();
        $executed = $project->photos->firstWhere('id', $pair['executed'] ?? null) ?? $project->gallery('executed')->first();

        $render?->loadMissing('image');
        $executed?->loadMissing('image');

        return $render && $executed ? compact('project', 'render', 'executed') : null;
    }

    /** Up to five published, approved projects for the home page, featured ones first. Empty until real work is approved. */
    public static function selectedProjects(): Collection
    {
        return self::once('selected_projects', fn () => Project::visible()->ordered()->withCover()->get()
            ->filter(fn (Project $p) => $p->cover())
            ->sortByDesc('featured')->take(5)->values());
    }

    /** Approved client logos for the home page strip. Empty until a logo permission is recorded. */
    public static function homeClients(): Collection
    {
        return self::once('home_clients', fn () => Client::visible()->with('logo')->orderBy('sort_order')->limit(12)->get());
    }

    public static function stats(): array
    {
        return Setting::get('show_stats') ? array_values(array_filter(Setting::get('stats') ?? [], fn ($s) => $s['confirmed'] ?? false)) : [];
    }

    public static function countLabel(string $prefix, int $n): string
    {
        $form = match (true) {
            $n === 1 => 'one', $n === 2 => 'two', $n <= 10 => 'few', default => 'many',
        };

        return copy_text("{$prefix}_{$form}", ['n' => $n]);
    }
}
