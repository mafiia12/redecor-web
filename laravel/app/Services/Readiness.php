<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Project;
use App\Models\SiteImage;
use Illuminate\Support\Facades\Cache;

/** What is still missing before launch, item by item. */
class Readiness
{
    /** @return array<int, array<string, mixed>> */
    public static function rows(): array
    {
        $projects = Project::where('is_test', false)->ordered()->with('photos')->get()->map(function (Project $p) {
            $done = $p->completeness();

            return [
                'kind' => 'project', 'id' => $p->id, 'slug' => $p->slug, 'name' => $p->title_en, 'name_ar' => $p->title_ar,
                'photos' => $p->photos->count(), 'renders' => $p->photos->where('kind', 'render')->count(), 'executed' => $p->photos->where('kind', 'executed')->count(),
                'permission' => $p->permission(), 'published' => $p->published, 'percent' => $done['percent'], 'missing' => $done['missing'],
                // Year and scope are welcome, but a page can go live without them.
                'ready' => ! array_intersect($done['missing'], ['title_ar', 'tagline_en', 'tagline_ar', 'cover', 'alt_text', 'permission']),
            ];
        });
        $clients = Client::orderBy('sort_order')->get()->map(function (Client $c) {
            $missing = array_keys(array_filter(['logo' => ! $c->logo_image_id, 'name_ar' => $c->name_ar === '', 'permission' => $c->permission() !== 'approved']));

            return [
                'kind' => 'client', 'id' => $c->id, 'slug' => '', 'name' => $c->name, 'name_ar' => $c->name_ar, 'photos' => $c->logo_image_id ? 1 : 0, 'renders' => 0, 'executed' => 0,
                'permission' => $c->permission(), 'published' => $c->published, 'percent' => (int) round(100 * (3 - count($missing)) / 3), 'missing' => $missing,
                'ready' => ! array_intersect($missing, ['logo', 'permission']),
            ];
        });

        return $projects->concat($clients)->all();
    }

    /** @return array<string, array{ok: bool, detail: string}> state of the machine rather than of the content */
    public static function system(): array
    {
        $cron = Cache::get('scheduler_last_run');
        $cronOk = $cron && now()->diffInMinutes($cron, true) < 10;
        $backups = Backup::all();
        $hero = SiteImage::where('slot', 'home-hero')->value('image_id');
        $heroWaits = app(PhotoGuard::class)->closed(collect([$hero]))->isNotEmpty();

        return [
            'cron' => ['ok' => (bool) $cronOk, 'detail' => $cron ? now()->parse($cron)->diffForHumans() : ''],
            'mail' => ['ok' => app(EnquiryMailer::class)->configured(), 'detail' => implode(', ', config('redecor.notify_to'))],
            'backup' => ['ok' => $backups && time() - $backups[0]['time'] < 172800, 'detail' => $backups ? now()->createFromTimestamp($backups[0]['time'])->diffForHumans() : ''],
            'debug_off' => ['ok' => ! config('app.debug'), 'detail' => ''],
            'https' => ['ok' => str_starts_with((string) config('app.url'), 'https://'), 'detail' => (string) config('app.url')],
            'installer_gone' => ['ok' => ! is_file(public_path('install.php')), 'detail' => ''],
            'media_link' => ['ok' => is_dir(public_path('media')), 'detail' => ''],
            'release' => ['ok' => true, 'detail' => implode(' ', array_filter([Release::info()['version'] ?? null, substr(Release::info()['commit'] ?? '', 0, 7)]))],
            'approvals' => ['ok' => (bool) config('redecor.enforce_approvals'), 'detail' => ''],
            'home_hero' => ['ok' => $hero && ! $heroWaits, 'detail' => $heroWaits ? __('admin.needs_approval') : ''],
            'virus_scan' => ['ok' => filled(config('redecor.clamav_socket')), 'detail' => ''],
        ];
    }
}
