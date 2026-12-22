<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Enquiry;
use App\Models\Image;
use App\Models\Office;
use App\Models\Project;
use App\Models\Service;
use App\Models\SiteDocument;
use App\Models\User;
use App\Services\Backup;
use App\Services\LegacyImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Tests\MakesContent;
use Tests\TestCase;

class LegacyImportTest extends TestCase
{
    use MakesContent;

    private string $dir;

    private PDO $old;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/rd-legacy-'.bin2hex(random_bytes(4));
        File::makeDirectory($this->dir);
        $this->old = new PDO('sqlite:'.$this->dir.'/redecor.db', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->old->exec(file_get_contents(base_path('tests/fixtures/legacy-schema.sql')));
        $this->fillOldSite();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function add(string $table, array $row): void
    {
        // The old code always wrote every column, so blank ones are filled in the same way here.
        foreach ($this->old->query("PRAGMA table_info(\"{$table}\")")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            if ($c['notnull'] && ! $c['pk'] && ! array_key_exists($c['name'], $row)) {
                $row[$c['name']] = match (true) {
                    str_starts_with($c['type'], 'DATETIME') => '2026-10-05 09:30:00.123456', in_array($c['type'], ['INTEGER', 'BOOLEAN'], true) => 0, default => ''
                };
            }
        }
        $cols = implode(',', array_map(fn ($c) => "\"{$c}\"", array_keys($row)));
        $this->old->prepare("INSERT INTO \"{$table}\" ({$cols}) VALUES (".implode(',', array_fill(0, count($row), '?')).')')->execute(array_values($row));
    }

    private function photo(int $id): string
    {
        $key = str_pad(dechex($id), 32, 'a', STR_PAD_LEFT);
        File::ensureDirectoryExists("{$this->dir}/uploads/{$key}");
        foreach ([480, 960] as $w) {
            imagewebp(imagecreatetruecolor($w, (int) ($w / 1.5)), "{$this->dir}/uploads/{$key}/{$w}.webp");
        }
        $this->add('images', ['id' => $id, 'key' => $key, 'width' => 960, 'height' => 640, 'widths' => '480,960', 'color' => '#112233', 'sha256' => hash('sha256', "p{$id}")]);

        return $key;
    }

    private function fillOldSite(): void
    {
        foreach (range(1, 7) as $id) {
            $this->photo($id);
        }
        $this->add('users', ['id' => 1, 'email' => 'Boss@Example.test', 'password_hash' => 'x', 'role' => 'editor']);
        $this->add('clients', ['id' => 1, 'name' => 'Delta Hotels', 'logo_image_id' => 1, 'published' => 1]);
        $this->add('clients', ['id' => 2, 'name' => '[Client name]', 'published' => 1]);
        $this->add('projects', ['id' => 1, 'slug' => 'delta-lobby', 'title_en' => 'Delta Lobby', 'title_ar' => 'بهو دلتا', 'country' => 'eg', 'type' => 'hospitality', 'year' => 2025, 'area_m2' => 420.5, 'client_name' => 'Delta Hotels', 'logo_image_id' => 1, 'published' => 1, 'story_en' => "First part.\n\n## The site\n\nSecond part.", 'details_en' => "Area: 420 m²\nDuration: 5 months"]);
        $this->add('projects', ['id' => 2, 'slug' => 'river-office', 'title_en' => 'River Office', 'country' => 'eg', 'type' => 'office', 'published' => 1]);
        $this->add('projects', ['id' => 3, 'slug' => 'project-name-01', 'title_en' => '[Project name 01]', 'country' => 'eg', 'type' => 'office', 'published' => 1]);
        $this->add('projects', ['id' => 4, 'slug' => 'test-project-9', 'title_en' => 'Test nine', 'country' => 'eg', 'type' => 'office', 'published' => 1]);
        $this->add('project_images', ['id' => 1, 'project_id' => 1, 'image_id' => 2, 'is_cover' => 1, 'kind' => 'executed', 'alt_en' => 'Lobby desk', 'focal_x' => 0.25, 'focal_y' => 0.5]);
        $this->add('project_images', ['id' => 2, 'project_id' => 1, 'image_id' => 3, 'kind' => 'render', 'sort_order' => 1]);
        $this->add('project_images', ['id' => 3, 'project_id' => 2, 'image_id' => 4, 'is_cover' => 1]);
        foreach ([[1, 'project', 1, 'client_permission_to_publish', 'pending'], [2, 'project', 1, 'client_permission_to_publish', 'approved'], [3, 'client', 1, 'logo_usage_permission', 'revoked'], [4, 'project', 2, 'client_permission_to_publish', 'approved']] as [$id, $type, $subject, $approval, $status]) {
            $this->add('approvals', ['id' => $id, 'subject_type' => $type, 'subject_id' => $subject, 'approval_type' => $approval, 'status' => $status, 'recorded_by' => 'boss@example.test', 'created_at' => "2026-10-0{$id} 08:00:00.000000", 'evidence_file' => $id === 2 ? str_repeat('e', 32) : null, 'evidence_filename' => $id === 2 ? 'letter.pdf' : null]);
        }
        $this->add('site_images', ['slot' => 'about-hero', 'image_id' => 5, 'alt_en' => 'Team at work']);
        $this->add('site_images', ['slot' => 'service-contracting', 'image_id' => 6]);
        $this->add('site_images', ['slot' => 'service-fitout-d1', 'image_id' => 7]);
        $this->add('offices', ['country' => 'eg', 'phone' => '+20 10 11111111', 'hours_en' => 'Sun to Thu, 9 to 5', 'hours_ar' => '[ساعات العمل]']);
        $this->add('testimonials', ['author' => 'H. Delta', 'quote_en' => 'On time.', 'approved' => 0, 'published' => 1]);
        $this->add('site_documents', ['slot' => 'company-profile', 'key' => str_repeat('d', 32), 'filename' => 'Profile.pdf', 'size' => 8, 'published' => 1]);
        $this->add('enquiries', ['id' => 12, 'name' => 'منى', 'phone' => '+20 100 000 0000', 'country' => 'eg', 'service' => 'fitout', 'status' => 'quoted', 'notify_status' => 'failed', 'message' => 'شقة ٢٠٠ متر', 'lang' => 'ar', 'contact_method' => 'phone', 'assigned_to_id' => 1, 'next_follow_up' => '2026-12-30', 'created_at' => now()->subDay()->format('Y-m-d H:i:s')]);
        $this->add('enquiries', ['id' => 13, 'name' => 'Old one', 'phone' => '1', 'country' => 'eg', 'service' => 'supply', 'status' => 'closed', 'notify_status' => 'legacy', 'contact_method' => 'phone', 'lang' => 'en']);
        $this->add('enquiry_events', ['enquiry_id' => 12, 'user_email' => 'boss@example.test', 'kind' => 'note', 'note' => 'Called twice']);
        $this->add('enquiry_attachments', ['enquiry_id' => 12, 'stored_name' => str_repeat('b', 32), 'original_name' => 'plan.pdf', 'size' => 9, 'detected_type' => 'pdf', 'sha256' => str_repeat('0', 64), 'scan_status' => 'clean']);
        $this->add('enquiry_attachments', ['enquiry_id' => 12, 'stored_name' => str_repeat('c', 32), 'original_name' => 'bad.pdf', 'size' => 9, 'detected_type' => 'pdf', 'sha256' => str_repeat('1', 64), 'scan_status' => 'infected']);
        $this->add('audit_log', ['id' => 1, 'user_email' => 'boss@example.test', 'action' => 'publish', 'entity' => 'project', 'entity_id' => '1']);
        $this->add('analytics_daily', ['day' => '2026-10-05', 'name' => 'page_view', 'path' => '/', 'lang' => 'en', 'count' => 31]);
        foreach (['uploads/docs/'.str_repeat('d', 32).'.pdf' => '%PDF-1.7', 'attachments/evidence/'.str_repeat('e', 32) => 'evidence', 'attachments/attachments/'.str_repeat('b', 32) => 'plan file', 'attachments/attachments/'.str_repeat('c', 32) => 'malware!!'] as $path => $content) {
            File::ensureDirectoryExists(dirname("{$this->dir}/{$path}"));
            File::put("{$this->dir}/{$path}", $content);
        }
    }

    private function import(bool $apply = true): array
    {
        return (new LegacyImport("{$this->dir}/redecor.db", "{$this->dir}/uploads", "{$this->dir}/attachments"))->run($apply);
    }

    public function test_a_trial_run_reports_everything_and_writes_nothing(): void
    {
        $audit = AuditLog::count();
        $backups = count(Backup::all());

        $result = $this->import(false);

        $this->assertSame(2, $result['counts']['projects']);
        $this->assertSame(2, $result['counts']['enquiries']);
        $this->assertSame([0, 0, 0, $audit], [Project::count(), Enquiry::count(), Image::count(), AuditLog::count()]);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles('enquiries'));
        $this->assertCount($backups, Backup::all());
    }

    public function test_real_projects_arrive_with_photos_approvals_and_the_right_category(): void
    {
        $this->import();

        $p = Project::with('photos.image')->where('slug', 'delta-lobby')->firstOrFail();
        $this->assertSame(['بهو دلتا', 2025, 420.5, 'approved', true], [$p->title_ar, $p->year, $p->area_m2, $p->publish_permission, $p->published]);
        $this->assertSame(['hospitality'], $p->categories->pluck('slug')->all());
        $this->assertSame('Delta Hotels', $p->client->name);
        $this->assertSame(['executed', 'render'], $p->photos->pluck('kind')->all());
        $this->assertSame(['Lobby desk', 0.25], [$p->cover()->alt_en, (float) $p->cover()->focal_x]);
        Storage::disk('public')->assertExists($p->cover()->image->path(960));
        $this->assertDatabaseMissing('projects', ['slug' => 'project-name-01']);
        $this->assertDatabaseMissing('projects', ['slug' => 'test-project-9']);

        $row = Approval::where('evidence_filename', 'letter.pdf')->firstOrFail();
        $this->assertSame('2026-10-02', $row->created_at->toDateString());
        Storage::disk('local')->assertExists('evidence/'.$row->evidence_file);
    }

    public function test_a_photo_without_a_kind_keeps_its_project_in_draft(): void
    {
        $result = $this->import();

        $p = Project::where('slug', 'river-office')->firstOrFail();
        $this->assertSame(['approved', false, 'render'], [$p->publish_permission, $p->published, $p->photos->first()->kind]);
        $this->assertStringContainsString('راجعها', $p->internal_note);
        $this->assertStringContainsString('river-office', implode(' ', $result['notes']));
    }

    public function test_a_revoked_logo_stays_hidden_and_placeholders_stay_behind(): void
    {
        $this->import();

        $c = Client::firstOrFail();
        $this->assertSame([1, 'Delta Hotels', 'revoked', false], [Client::count(), $c->name, $c->logo_permission, $c->published]);
    }

    public function test_enquiries_keep_their_history_and_are_never_mailed_again(): void
    {
        $this->import();

        $e = Enquiry::where('reference', 'OLD-000012')->firstOrFail();
        $this->assertSame(['fit-out', 'quoted', 'previous', '2026-12-30'], [$e->service, $e->status, $e->notify_status, $e->next_follow_up->toDateString()]);
        $this->assertSame('boss@example.test', $e->assignee->email);
        $this->assertSame('Called twice', $e->events->first()->note);
        $this->assertSame(['plan.pdf'], $e->attachments->pluck('original_name')->all());
        $this->assertSame('plan file', Storage::disk('local')->get($e->attachments->first()->storagePath()));
        $this->assertSame('contacted', Enquiry::where('reference', 'OLD-000013')->value('status'));
    }

    public function test_people_offices_site_photos_documents_and_history(): void
    {
        $result = $this->import();

        $this->assertSame('editor', User::where('email', 'boss@example.test')->value('role'));
        $eg = Office::where('country', 'eg')->firstOrFail();
        $this->assertSame(['+20 100 660 2371', 'Sun to Thu, 9 to 5', ''], [$eg->phone, $eg->hours_en, $eg->hours_ar]);
        $this->assertStringContainsString('+20 10 11111111', implode(' ', $result['notes']));
        $this->assertDatabaseHas('site_images', ['slot' => 'about-hero', 'alt_en' => 'Team at work']);
        $this->assertNotNull(Service::where('slug', 'construction')->value('image_id'));
        $this->assertStringContainsString('service-fitout-d1', implode(' ', $result['notes']));
        $this->assertDatabaseHas('testimonials', ['author' => 'H. Delta', 'published' => false]);
        Storage::disk('local')->assertExists('documents/'.SiteDocument::firstOrFail()->stored_name);
        $this->assertDatabaseHas('analytics_daily', ['path' => '/', 'count' => 31]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'publish', 'entity' => 'project']);
    }

    public function test_running_it_twice_changes_nothing(): void
    {
        $tables = ['users', 'clients', 'projects', 'project_images', 'images', 'approvals', 'enquiries', 'enquiry_events', 'enquiry_attachments', 'testimonials', 'site_documents', 'analytics_daily'];
        $sizes = fn () => array_map(fn ($t) => DB::table($t)->count(), array_combine($tables, $tables));
        $this->import();
        $before = $sizes();
        Project::where('slug', 'delta-lobby')->update(['title_ar' => 'اسم اتعدل']);

        $this->import();

        $this->assertSame($before, $sizes());
        $this->assertSame('اسم اتعدل', Project::where('slug', 'delta-lobby')->value('title_ar'));
        $this->assertTrue(Project::where('slug', 'delta-lobby')->first()->published);
        $this->assertSame(1, AuditLog::where(['action' => 'publish', 'entity' => 'project'])->count());
    }

    public function test_a_database_from_before_the_later_updates_still_comes_over(): void
    {
        foreach (['project_images' => ['kind', 'focal_x', 'focal_y', 'alt_en', 'alt_ar', 'quality_warnings', 'quality_override_by', 'quality_override_at'], 'users' => ['role'], 'projects' => ['tagline_en', 'tagline_ar']] as $table => $columns) {
            foreach ($columns as $c) {
                $this->old->exec("ALTER TABLE {$table} DROP COLUMN {$c}");
            }
        }
        $this->old->exec('DROP TABLE approvals');

        $this->import();

        $p = Project::where('slug', 'delta-lobby')->firstOrFail();
        $this->assertSame([2, false, 'none'], [$p->photos()->count(), $p->published, $p->permission()]);
        $this->assertSame('admin', User::where('email', 'boss@example.test')->value('role'));
    }

    public function test_a_wrong_file_is_refused(): void
    {
        File::put($this->dir.'/not.db', 'hello');
        $this->artisan('redecor:import-legacy', ['database' => $this->dir.'/not.db'])->expectsOutputToContain('Not a SQLite database')->assertFailed();
        $this->expectException(RuntimeException::class);
        new LegacyImport($this->dir.'/missing.db', '', '');
    }
}
