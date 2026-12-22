<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Client;
use App\Models\Enquiry;
use App\Models\Image;
use App\Models\ImportLog;
use App\Models\Office;
use App\Models\Project;
use App\Models\Service;
use App\Models\SiteDocument;
use App\Models\SiteImage;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;

/**
 * Moves real data from the previous version (its SQLite file and upload folders) into this one. The old files are
 * only read. Running it again adds what is missing and leaves existing rows alone. Placeholder and test rows stay
 * behind, and an item is only published when it was published before with an approval on record.
 */
class LegacyImport
{
    private const TYPE_CATEGORY = ['retail' => 'commercial-retail', 'industrial' => 'commercial-retail', 'hospitality' => 'hospitality', 'residential' => 'interior-design'];

    private const SERVICE = ['contracting' => 'construction', 'fitout' => 'fit-out', 'pm' => 'project-management'];

    /** Old photo slots that became a service's own photo. */
    private const SERVICE_SLOT = [
        'service-contracting' => ['construction', 'image_id'], 'service-contracting-hero' => ['construction', 'hero_image_id'],
        'service-fitout' => ['fit-out', 'image_id'], 'service-fitout-hero' => ['fit-out', 'hero_image_id'],
        'service-project-management' => ['project-management', 'image_id'], 'service-project-management-hero' => ['project-management', 'hero_image_id'],
    ];

    /** Columns that were added over time, with what a database from before that update means by leaving them out. */
    private const LATER_COLUMNS = [
        'users' => ['role' => 'admin'],
        'images' => ['sha256' => null],
        'projects' => ['tagline_en' => '', 'tagline_ar' => '', 'story_en' => '', 'story_ar' => '', 'details_en' => '', 'details_ar' => '', 'client_name' => '', 'logo_image_id' => null],
        'project_images' => ['kind' => null, 'focal_x' => null, 'focal_y' => null, 'alt_en' => '', 'alt_ar' => '', 'quality_override_by' => null, 'quality_override_at' => null],
        'enquiries' => ['notify_status' => 'legacy', 'notify_attempts' => 0, 'notified_at' => null, 'assigned_to_id' => null, 'next_follow_up' => null, 'source_page' => null],
    ];

    private PDO $old;

    /** @var array<string, int> */
    private array $counts = [];

    /** @var string[] */
    private array $notes = [];

    /** @var string[] files written during this run, removed again if it fails */
    private array $written = [];

    /** @var array<int, Image|null> */
    private array $images = [];

    /** @var array<int, array{int, bool}> old project id => [new id, was published] */
    private array $projects = [];

    private array $clients = [];

    public function __construct(string $database, private readonly string $media, private readonly string $private)
    {
        if (! is_file($database) || file_get_contents($database, length: 15) !== 'SQLite format 3') {
            throw new RuntimeException("Not a SQLite database: {$database}");
        }
        if (! in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException('The PHP extension pdo_sqlite is needed to read the old database. Turn it on for this step only.');
        }
        $this->old = new PDO('sqlite:'.$database, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
        ]);
        if (! $this->has('projects') || ! $this->has('enquiries')) {
            throw new RuntimeException('This is not a database of the previous RE DECOR website.');
        }
    }

    /** Works out the whole import, then keeps it only when $apply is true. @return array{counts: array<string, int>, notes: string[], backup: string} */
    public function run(bool $apply): array
    {
        $backup = $apply ? basename(app(Backup::class)->database('before-legacy-import')) : '';
        DB::beginTransaction();
        try {
            $this->users();
            $this->clients();
            $this->projects();
            $this->approvals();
            $this->siteImages();
            $this->offices();
            $this->testimonials();
            $this->documents();
            $this->enquiries();
            $this->history();
            if ($apply) {
                ImportLog::create([
                    'user_email' => auth()->user()?->email ?? 'system', 'kind' => 'legacy', 'filename' => 'previous version', 'backup_file' => $backup,
                    'created' => array_sum(array_filter($this->counts, fn ($k) => ! str_starts_with($k, 'skipped'), ARRAY_FILTER_USE_KEY)),
                    'skipped' => array_sum(array_filter($this->counts, fn ($k) => str_starts_with($k, 'skipped'), ARRAY_FILTER_USE_KEY)),
                ]);
                AuditLog::record('import', 'LegacyImport', $this->counts);
            }
            $apply ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->removeWritten();
            throw $e;
        }
        if (! $apply) {
            $this->removeWritten();
        }

        return ['counts' => $this->counts, 'notes' => $this->notes, 'backup' => $backup];
    }

    private function users(): void
    {
        foreach ($this->rows('users') as $r) {
            $email = Str::lower(trim($r['email']));
            if (User::where('email', $email)->exists()) {
                $this->count('skipped users (already here)');

                continue;
            }
            // Old passwords use another format and are not carried over: each person sets a new one.
            User::create([
                'name' => Str::before($email, '@'), 'email' => $email, 'password' => Str::random(48),
                'role' => in_array($r['role'], ['admin', 'editor', 'viewer'], true) ? $r['role'] : 'viewer', 'is_active' => true,
            ]);
            $this->count('users');
            $this->notes[] = "User {$email}: needs a new password (Users screen, or \"forgot password\").";
        }
    }

    private function clients(): void
    {
        foreach ($this->rows('clients') as $r) {
            if ($this->placeholder($r['name'])) {
                $this->count('skipped clients (placeholder)');

                continue;
            }
            $client = Client::where('name', $r['name'])->first();
            if ($client) {
                $this->count('skipped clients (already here)');
                if (! $client->logo_image_id && ($logo = $this->image($r['logo_image_id']))) {
                    $client->update(['logo_image_id' => $logo->id]);
                }
            } else {
                $client = Client::create(['name' => $r['name'], 'url' => $r['url'], 'logo_image_id' => $this->image($r['logo_image_id'])?->id, 'published' => false, 'sort_order' => $r['sort_order']]);
                $this->count('clients');
            }
            $this->clients[$r['id']] = [$client->id, (bool) $r['published'] && $client->wasRecentlyCreated];
        }
    }

    private function projects(): void
    {
        $categories = Category::pluck('id', 'slug');
        foreach ($this->rows('projects') as $r) {
            if ($this->placeholder($r['title_en']) || str_starts_with($r['slug'], 'test-project-')) {
                $this->count('skipped projects (placeholder or test)');

                continue;
            }
            if ($known = Project::where('slug', $r['slug'])->first()) {
                $this->projects[$r['id']] = [$known->id, false];
                $this->count('skipped projects (already here)');

                continue;
            }
            $logo = $this->clientByLogo($r['logo_image_id']);
            $project = Project::create([
                'slug' => $r['slug'], 'type' => $r['type'], 'country' => $r['country'], 'year' => $r['year'], 'area_m2' => $r['area_m2'],
                'client_id' => $logo ?? ($r['client_name'] ? Client::where('name', $r['client_name'])->value('id') : null), 'client_name' => $r['client_name'],
                'featured' => (bool) $r['featured'], 'published' => false, 'sort_order' => $r['sort_order'], 'created_at' => $this->time($r['created_at']),
            ] + collect($r)->only(['title_en', 'title_ar', 'summary_en', 'summary_ar', 'city_en', 'city_ar', 'scope_en', 'scope_ar', 'tagline_en', 'tagline_ar', 'story_en', 'story_ar', 'details_en', 'details_ar'])->all());
            $project->categories()->attach($categories[self::TYPE_CATEGORY[$r['type']] ?? 'administrative']);
            $unsure = $this->photos($r['id'], $project);
            if ($unsure) {
                $project->update(['internal_note' => "من النسخة القديمة: {$unsure} صورة مكانش متحدد هي تصميم ولا تنفيذ، ودخلت كتصميم. راجعها قبل النشر."]);
                $this->notes[] = "Project {$r['slug']}: {$unsure} photo(s) had no kind. They came in as renders and the project stays a draft until someone checks them.";
            }
            if ($r['logo_image_id'] && ! $logo) {
                $this->notes[] = "Project {$r['slug']}: its client logo belongs to no client in the list, so it was not copied.";
            }
            $this->projects[$r['id']] = [$project->id, (bool) $r['published'] && ! $unsure];
            $this->count('projects');
        }
    }

    /** @return int how many photos had no recorded kind */
    private function photos(int $oldId, Project $project): int
    {
        $unsure = 0;
        foreach ($this->rows('project_images', 'project_id = '.$oldId, 'sort_order, id') as $r) {
            $image = $this->image($r['image_id']);
            if (! $image || $project->photos()->where('image_id', $image->id)->exists()) {
                continue;
            }
            $kind = $r['kind'] ?? ($r['is_render'] ? 'render' : null);
            $unsure += $kind === null ? 1 : 0;
            $project->photos()->create([
                'image_id' => $image->id, 'kind' => $kind ?? 'render', 'is_cover' => (bool) $r['is_cover'], 'caption_en' => $r['caption_en'], 'caption_ar' => $r['caption_ar'],
                'alt_en' => $r['alt_en'] ?? '', 'alt_ar' => $r['alt_ar'] ?? '', 'focal_x' => $r['focal_x'] ?? null, 'focal_y' => $r['focal_y'] ?? null, 'sort_order' => $r['sort_order'],
                'quality_warnings' => implode(',', app(ImageStore::class)->qualityWarnings($image->width, $image->height, (bool) $r['is_cover'])) ?: null,
                'quality_override_by' => $r['quality_override_by'] ?? null, 'quality_override_at' => $this->time($r['quality_override_at'] ?? null),
            ]);
            $this->count('photos');
        }

        return $unsure;
    }

    /** The register is copied row by row with its original dates. The newest row then decides what may be public. */
    private function approvals(): void
    {
        $maps = ['project' => $this->projects, 'client' => $this->clients];
        foreach ($this->rows('approvals') as $r) {
            $subject = $maps[$r['subject_type']][$r['subject_id']][0] ?? null;
            if (! $subject) {
                $this->count('skipped approvals (item not imported)');

                continue;
            }
            $row = ['subject_type' => $r['subject_type'], 'subject_id' => $subject, 'approval_type' => $r['approval_type'], 'status' => $r['status'], 'created_at' => $this->time($r['created_at'])];
            if (Approval::where($row)->exists()) {
                $this->count('skipped approvals (already here)');

                continue;
            }
            $evidence = $r['evidence_file'] ? $this->privateFile('evidence', $r['evidence_file'], 'evidence') : null;
            Approval::create($row + [
                'evidence_file' => $evidence, 'evidence_filename' => $evidence ? $r['evidence_filename'] : null,
            ] + collect($r)->only(['approved_by_name', 'approver_organization', 'approval_date', 'evidence_note', 'recorded_by'])->all());
            $this->count('approvals');
        }
        foreach (['project' => Project::class, 'client' => Client::class] as $type => $model) {
            foreach ($maps[$type] as [$id, $wasPublished]) {
                $status = Approval::where(['subject_type' => $type, 'subject_id' => $id, 'approval_type' => $model::REQUIRED_APPROVAL])->orderByDesc('created_at')->orderByDesc('id')->value('status');
                if (! $status) {
                    continue;
                }
                $item = $model::find($id);
                $item->forceFill([$model::PERMISSION_COLUMN => $status, 'published' => $status === 'approved' && ($wasPublished || $item->published)])->save();
                $wasPublished && $status === 'approved' && $this->count("published {$type}s");
            }
        }
    }

    private function siteImages(): void
    {
        foreach ($this->rows('site_images', order: 'slot') as $r) {
            [$service, $column] = self::SERVICE_SLOT[$r['slot']] ?? [null, null];
            if ($service) {
                $target = Service::where('slug', $service)->whereNull($column)->first();
                $image = $target ? $this->image($r['image_id']) : null;
                $image ? $target->update([$column => $image->id]) : null;
            } elseif (! isset(config('redecor.slots')[$r['slot']])) {
                $this->notes[] = "Site image \"{$r['slot']}\": this place does not exist in the new design, so its photo was not copied.";

                continue;
            } else {
                $image = SiteImage::where('slot', $r['slot'])->exists() ? null : $this->image($r['image_id']);
                $image ? SiteImage::create(['slot' => $r['slot'], 'image_id' => $image->id, 'alt_en' => $r['alt_en'], 'alt_ar' => $r['alt_ar']]) : null;
            }
            $this->count($image ? 'site images' : 'skipped site images (place already filled)');
        }
    }

    private function offices(): void
    {
        foreach ($this->rows('offices', order: 'country') as $r) {
            $office = Office::firstOrNew(['country' => $r['country']]);
            $new = ! $office->exists;
            foreach (['address_en', 'address_ar', 'phone', 'whatsapp', 'email', 'hours_en', 'hours_ar', 'maps_url'] as $field) {
                $value = $this->placeholder($r[$field]) ? '' : trim((string) $r[$field]);
                if ($value === '' || $value === $office->$field) {
                    continue;
                }
                if (blank($office->$field)) {
                    $office->$field = $value;
                } else {
                    $this->notes[] = "Office {$r['country']}: {$field} was \"".Str::limit(str_replace("\n", ' ', $value), 80).'" in the old version. The current value was kept.';
                }
            }
            if ($office->isDirty() && filled($office->address_en)) {
                $office->fill($new ? ['is_visible' => false] : [])->save();
                $this->count('offices filled in');
            }
        }
    }

    private function testimonials(): void
    {
        foreach ($this->rows('testimonials') as $r) {
            if ($this->placeholder($r['author']) || $this->placeholder($r['quote_en']) || Testimonial::where(['author' => $r['author'], 'quote_en' => $r['quote_en']])->exists()) {
                $this->count('skipped testimonials');

                continue;
            }
            Testimonial::create(['approved' => (bool) $r['approved'], 'published' => $r['approved'] && $r['published'], 'created_at' => $this->time($r['created_at'])]
                + collect($r)->only(['quote_en', 'quote_ar', 'author', 'role_en', 'role_ar', 'company', 'approval_note', 'sort_order'])->all());
            $this->count('testimonials');
        }
    }

    private function documents(): void
    {
        foreach ($this->rows('site_documents', order: 'slot') as $r) {
            $source = preg_match('/^[a-f0-9]{32}$/', $r['key']) ? "{$this->media}/docs/{$r['key']}.pdf" : '';
            if (! isset(config('redecor.document_slots')[$r['slot']]) || SiteDocument::where('slot', $r['slot'])->exists() || ! is_file($source)) {
                $this->notes[] = "Document {$r['filename']} was not copied (already replaced, or its file is missing).";

                continue;
            }
            $name = bin2hex(random_bytes(20)).'.pdf';
            $this->copy($source, 'local', 'documents/'.$name);
            SiteDocument::create(['slot' => $r['slot'], 'stored_name' => $name, 'filename' => $r['filename'], 'size' => filesize($source), 'published' => (bool) $r['published']]);
            $this->count('documents');
        }
    }

    private function enquiries(): void
    {
        $emails = collect($this->rows('users'))->pluck('email', 'id')->map(fn ($e) => Str::lower(trim($e)));
        $users = User::pluck('id', 'email');
        foreach ($this->rows('enquiries') as $r) {
            $reference = 'OLD-'.str_pad((string) $r['id'], 6, '0', STR_PAD_LEFT);
            if (Enquiry::where('reference', $reference)->exists()) {
                $this->count('skipped enquiries (already here)');

                continue;
            }
            // "closed" said nothing about the outcome, so it comes in as contacted for someone to settle.
            $closed = $r['status'] === 'closed';
            $enquiry = Enquiry::create([
                'reference' => $reference, 'service' => self::SERVICE[$r['service']] ?? $r['service'], 'status' => $closed ? 'contacted' : $r['status'],
                'assigned_to_id' => $users[$emails[$r['assigned_to_id'] ?? 0] ?? ''] ?? null, 'next_follow_up' => $r['next_follow_up'] ?? null, 'source_page' => $r['source_page'] ?? null,
                // Never e-mailed again: "previous" is not a state the mailer looks for.
                'notify_status' => $r['notify_status'] === 'sent' ? 'sent' : 'previous', 'notify_attempts' => min(255, (int) $r['notify_attempts']), 'notified_at' => $this->time($r['notified_at']),
                'created_at' => $this->time($r['created_at']), 'updated_at' => $this->time($r['created_at']),
            ] + collect($r)->only(['name', 'phone', 'email', 'country', 'project_type', 'area_m2', 'message', 'contact_method', 'lang'])->all());
            foreach ($this->rows('enquiry_events', 'enquiry_id = '.(int) $r['id']) as $e) {
                $enquiry->events()->create(['created_at' => $this->time($e['at'])] + collect($e)->only(['user_email', 'kind', 'from_value', 'to_value', 'note'])->all());
            }
            if ($closed) {
                $enquiry->log('note', note: 'كان "مقفول" في النسخة القديمة من غير نتيجة مسجلة.');
                $this->count('enquiries that were "closed" (now "contacted")');
            }
            foreach ($this->rows('enquiry_attachments', 'enquiry_id = '.(int) $r['id']) as $a) {
                $name = $a['scan_status'] === 'infected' ? null : $this->privateFile('attachments', $a['stored_name'], 'enquiries');
                if (! $name) {
                    $this->notes[] = "Enquiry {$reference}: file \"{$a['original_name']}\" was not copied (missing, or flagged by the virus scanner).";

                    continue;
                }
                $enquiry->attachments()->create([
                    'stored_name' => $name, 'scan_status' => $a['scan_status'] === 'clean' ? 'clean' : 'unscanned', 'created_at' => $this->time($a['created_at']),
                ] + collect($a)->only(['original_name', 'size', 'detected_type', 'sha256'])->all());
                $this->count('enquiry files');
            }
            $this->count('enquiries');
        }
    }

    /** Visit counters, audit log and import log. Remembers how far it got, so a second run adds only newer rows. */
    private function history(): void
    {
        foreach ($this->rows('analytics_daily') as $r) {
            $key = ['day' => $r['day'], 'name' => $r['name'], 'path' => mb_substr($r['path'], 0, 190), 'lang' => $r['lang']];
            $have = DB::table('analytics_daily')->where($key)->value('count');
            if ($have === null || $have < $r['count']) {
                DB::table('analytics_daily')->updateOrInsert($key, ['count' => $r['count']]);
                $this->count('visit counters');
            }
        }
        $done = DB::table('settings')->where('key', 'legacy_import')->value('value');
        $done = $done ? json_decode($done, true) : [];
        foreach ($this->rows('audit_log', 'id > '.(int) ($done['audit_log'] ?? 0)) as $r) {
            DB::table('audit_logs')->insert(['created_at' => $this->time($r['at'])] + collect($r)->only(['user_email', 'action', 'entity', 'entity_id'])->all());
            $done['audit_log'] = $r['id'];
            $this->count('audit log rows');
        }
        foreach ($this->rows('import_log', 'id > '.(int) ($done['import_log'] ?? 0)) as $r) {
            DB::table('import_logs')->insert(['created_at' => $this->time($r['at'])] + collect($r)->only(['user_email', 'kind', 'filename', 'created', 'updated', 'skipped', 'errors'])->all());
            $done['import_log'] = $r['id'];
        }
        DB::table('settings')->updateOrInsert(['key' => 'legacy_import'], ['value' => json_encode($done), 'updated_at' => now()]);
    }

    /** The photo in this version: the same file if it is already stored, otherwise a copy of its ready-made sizes. */
    private function image(?int $oldId): ?Image
    {
        if (! $oldId) {
            return null;
        }
        if (array_key_exists($oldId, $this->images)) {
            return $this->images[$oldId];
        }
        $r = $this->rows('images', 'id = '.$oldId)[0] ?? null;
        if (! $r || ! preg_match('/^[a-f0-9]{32}$/', $r['key'])) {
            return $this->images[$oldId] = null;
        }
        $found = Image::where('key', $r['key'])->when($r['sha256'] ?? null, fn ($q, $sha) => $q->orWhere('sha256', $sha))->first();
        if ($found) {
            return $this->images[$oldId] = $found;
        }
        $widths = array_map('intval', explode(',', $r['widths']));
        foreach ($widths as $w) {
            $file = "{$this->media}/{$r['key']}/{$w}.webp";
            if (! is_file($file) || (@getimagesize($file)['mime'] ?? '') !== 'image/webp') {
                $this->notes[] = "Photo {$r['key']}: {$w}.webp is missing or damaged in the old upload folder, so this photo was not copied.";

                return $this->images[$oldId] = null;
            }
        }
        foreach ($widths as $w) {
            $this->copy("{$this->media}/{$r['key']}/{$w}.webp", 'public', "{$r['key']}/{$w}.webp");
        }
        $this->count('image files');

        return $this->images[$oldId] = Image::create(['key' => $r['key'], 'width' => $r['width'], 'height' => $r['height'], 'widths' => $widths, 'color' => $r['color'], 'sha256' => $r['sha256'] ?? null]);
    }

    private function clientByLogo(?int $oldImage): ?int
    {
        $image = $oldImage ? $this->image($oldImage) : null;

        return $image ? Client::where('logo_image_id', $image->id)->value('id') : null;
    }

    private function privateFile(string $area, string $stored, string $folder): ?string
    {
        $source = preg_match('/^[a-f0-9]{32}$/', $stored) ? "{$this->private}/{$area}/{$stored}" : '';
        if (! is_file($source)) {
            return null;
        }
        $this->copy($source, 'local', "{$folder}/{$stored}.bin");

        return $stored.'.bin';
    }

    private function copy(string $source, string $disk, string $target): void
    {
        if (Storage::disk($disk)->exists($target)) {
            return;
        }
        $stream = fopen($source, 'rb');
        Storage::disk($disk)->writeStream($target, $stream);
        fclose($stream);
        $this->written[] = $disk.'|'.$target;
    }

    private function removeWritten(): void
    {
        foreach ($this->written as $file) {
            [$disk, $path] = explode('|', $file, 2);
            Storage::disk($disk)->delete($path);
            if ($disk === 'public') {
                @rmdir(Storage::disk($disk)->path(dirname($path)));
            }
        }
        $this->written = [];
    }

    private function rows(string $table, string $where = '1 = 1', string $order = 'id'): array
    {
        if (! $this->has($table)) {
            return [];
        }
        $rows = $this->old->query("SELECT * FROM \"{$table}\" WHERE {$where} ORDER BY {$order}")->fetchAll();

        return array_map(fn ($r) => $r + (self::LATER_COLUMNS[$table] ?? []), $rows);
    }

    private function has(string $table): bool
    {
        $q = $this->old->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?");
        $q->execute([$table]);

        return (bool) $q->fetchColumn();
    }

    private function placeholder(?string $text): bool
    {
        return $text !== null && str_contains($text, '[') && str_contains($text, ']');
    }

    private function time(?string $utc): ?Carbon
    {
        return $utc ? Carbon::parse($utc, 'UTC')->setTimezone(config('app.timezone'))->startOfSecond() : null;
    }

    private function count(string $what): void
    {
        $this->counts[$what] = ($this->counts[$what] ?? 0) + 1;
    }
}
