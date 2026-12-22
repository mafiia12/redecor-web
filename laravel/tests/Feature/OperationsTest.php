<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Service;
use App\Services\Backup;
use App\Services\Readiness;
use Database\Seeders\BaseContentSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\MakesContent;

/** Backups replace whole tables, so these tests empty the database instead of rolling back. */
class OperationsTest extends BaseTestCase
{
    use DatabaseTruncation, MakesContent;

    protected string $seeder = BaseContentSeeder::class;

    protected bool $seed = true;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir().'/rd-ops-'.getmypid();
        File::ensureDirectoryExists($this->storage.'/app/public');
        File::ensureDirectoryExists($this->storage.'/app/private');
        $this->app->useStoragePath($this->storage);
        config(['filesystems.disks.public.root' => $this->storage.'/app/public', 'filesystems.disks.local.root' => $this->storage.'/app/private']);
        app('filesystem')->forgetDisk(['public', 'local']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    public function test_a_full_backup_brings_back_the_database_and_the_photos(): void
    {
        $project = $this->project("Quote's \\ \"Villa\"; -- end", ['story_ar' => "سطر أول\n-- end\nسطر 😀"]);
        $photo = $project->cover()->image;
        $backup = app(Backup::class)->full();
        $this->assertStringNotContainsString(public_path(), $backup);

        File::deleteDirectory($this->storage.'/app/public');
        Project::query()->delete();
        Service::query()->update(['name_ar' => 'x']);
        $before = app(Backup::class)->restore($backup);

        $this->assertFileExists($before);
        $back = Project::sole();
        $this->assertSame([$project->title_en, $project->story_ar], [$back->title_en, $back->story_ar]);
        $this->assertNotSame('x', Service::first()->name_ar);
        $this->assertFileExists($this->storage.'/app/public/'.$photo->path(480));
    }

    public function test_only_the_files_listed_as_backups_can_be_opened(): void
    {
        $name = basename(app(Backup::class)->database());
        $this->assertNotNull(Backup::find($name));
        foreach (['../../.env', '/etc/passwd', $name.'/../../x', 'db-1.sql', ''] as $bad) {
            $this->assertNull(Backup::find($bad), $bad);
        }
        $this->as($this->user('editor'))->get('/admin/files/backups/'.$name)->assertForbidden();
        $this->as($this->user())->get('/admin/files/backups/'.$name)->assertOk()->assertDownload($name);
    }

    public function test_old_nightly_backups_are_removed(): void
    {
        File::ensureDirectoryExists(Backup::dir());
        foreach (range(10, 40) as $d) {
            touch(Backup::dir()."/db-202601{$d}-020000-nightly.sql.gz");
        }
        app(Backup::class)->nightly();
        $this->assertLessThan(20, count(File::glob(Backup::dir().'/db-*')));
    }

    public function test_readiness_reports_what_is_missing(): void
    {
        $this->project('Half Done', ['title_ar' => '']);
        $row = collect(Readiness::rows())->firstWhere('name', 'Half Done');
        $this->assertContains('title_ar', $row['missing']);
        $this->assertContains('permission', $row['missing']);
        $this->assertFalse($row['ready']);
        $this->assertArrayHasKey('cron', Readiness::system());
    }

    public function test_the_health_address_answers_and_visits_are_counted_without_personal_data(): void
    {
        $this->get('/up')->assertOk();
        $this->postJson('/api/hit', ['name' => 'pageview', 'path' => '/projects', 'lang' => 'en'])->assertNoContent();
        $this->postJson('/api/hit', ['name' => 'pageview', 'path' => '/projects', 'lang' => 'en'])->assertNoContent();
        $this->postJson('/api/hit', ['name' => 'pageview', 'path' => '/x', 'lang' => 'en'], ['User-Agent' => 'Googlebot/2.1'])->assertNoContent();
        $this->postJson('/api/hit', ['name' => 'other', 'path' => '/projects', 'lang' => 'en'])->assertUnprocessable();
        $row = (array) DB::table('analytics_daily')->sole();
        $this->assertSame(2, $row['count']);
        $this->assertSame([], array_intersect(array_keys($row), ['ip', 'user_agent', 'session', 'visitor']));
    }

    public function test_the_first_administrator_is_created_from_the_command_line(): void
    {
        $this->artisan('redecor:create-admin', ['email' => 'Owner@example.test', '--name' => 'Owner'])->expectsQuestion('Password (12 characters or more)', 'weak')->assertFailed();
        $this->artisan('redecor:create-admin', ['email' => 'Owner@example.test', '--name' => 'Owner'])->expectsQuestion('Password (12 characters or more)', self::PASSWORD)->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'owner@example.test', 'role' => 'admin']);
    }
}
