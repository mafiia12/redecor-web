<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Service;
use App\Models\Setting;
use App\Models\SiteImage;
use App\Services\Backup;
use App\Services\PhotoGuard;
use App\Services\Readiness;
use Database\Seeders\BaseContentSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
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

    /** These tests leave rows behind, so the class that runs next starts with a new database. */
    public static function tearDownAfterClass(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDownAfterClass();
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

        // The opening photo counts only when visitors would really see it.
        $project = $this->project('Cover Hall');
        SiteImage::updateOrCreate(['slot' => 'home-hero'], ['image_id' => $project->photos[0]->image_id]);
        $this->assertFalse(Readiness::system()['home_hero']['ok']);
        $this->live($project);
        $this->assertTrue(Readiness::system()['home_hero']['ok']);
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

    /** Writes a changed copy of a backup, the way a broken download or a full disk would. */
    private function changed(string $backup, \Closure $change): string
    {
        $copy = Backup::dir().'/db-changed.sql.gz';
        file_put_contents($copy, gzencode($change(gzdecode(file_get_contents($backup)))));

        return $copy;
    }

    public function test_a_damaged_backup_is_refused_before_anything_changes(): void
    {
        $this->project('Old Hall', photos: 0);
        $backup = app(Backup::class)->database();
        $this->project('New Hall', photos: 0);
        $half = Backup::dir().'/db-half.sql.gz';
        file_put_contents($half, substr(file_get_contents($backup), 0, (int) (filesize($backup) / 2)));
        $files = [
            $half,
            $this->changed($backup, fn ($sql) => substr($sql, 0, strpos($sql, 'CREATE TABLE `projects`'))),
            $this->changed($backup, fn ($sql) => 'a text file'),
        ];
        foreach ($files as $file) {
            try {
                app(Backup::class)->restore($file);
                $this->fail('A damaged file was accepted.');
            } catch (RuntimeException $e) {
                $this->assertSame(RuntimeException::class, $e::class, $e->getMessage());
            }
            $this->assertSame(['New Hall', 'Old Hall'], Project::orderBy('title_en')->pluck('title_en')->all());
        }
    }

    public function test_a_restore_that_stops_half_way_puts_the_site_back(): void
    {
        $this->project('Old Hall', photos: 0);
        $backup = app(Backup::class)->database();
        $this->project('New Hall', photos: 0);
        $bad = $this->changed($backup, fn ($sql) => str_replace('INSERT INTO `services`', 'INSERT INTO `no_such_table`', $sql));
        try {
            app(Backup::class)->restore($bad);
            $this->fail('A broken file was accepted.');
        } catch (RuntimeException $e) {
            $this->assertSame(RuntimeException::class, $e::class, $e->getMessage());
        }
        $this->assertSame(['New Hall', 'Old Hall'], Project::orderBy('title_en')->pluck('title_en')->all());
        $this->assertGreaterThan(0, Service::count());
    }

    public function test_a_backup_from_an_older_version_gets_the_tables_of_this_version(): void
    {
        $before = Schema::getColumnListing('projects');
        $all = Schema::getTableListing(schemaQualified: false);
        Artisan::call('migrate:rollback', ['--step' => 3]);
        $this->assertNotEquals([$before, $all], [Schema::getColumnListing('projects'), Schema::getTableListing(schemaQualified: false)], 'the later migrations add tables');
        $backup = app(Backup::class)->database();
        Artisan::call('migrate');
        DB::statement('CREATE TABLE IF NOT EXISTS of_another_program (id int)');

        app(Backup::class)->restore($backup);

        $this->assertSame($before, Schema::getColumnListing('projects'));
        $this->assertEqualsCanonicalizing([...$all, 'of_another_program'], Schema::getTableListing(schemaQualified: false));
        DB::statement('DROP TABLE of_another_program');
    }

    public function test_the_site_reads_the_restored_texts_at_once(): void
    {
        Setting::put('org_name', 'Before');
        $backup = app(Backup::class)->database();
        Setting::put('org_name', 'After');
        $this->assertSame('After', Setting::get('org_name'));
        app(Backup::class)->restore($backup);
        $this->assertSame('Before', Setting::get('org_name'));
    }

    public function test_a_database_backup_finds_photos_that_moved_after_it_was_made(): void
    {
        $project = $this->live($this->project('Nile Hall'));
        $image = $project->photos[0]->image;
        $backup = app(Backup::class)->database();
        $project->update(['published' => false]);
        $this->assertNotSame($image->key, $image->fresh()->key);

        app(Backup::class)->restore($backup);
        $this->assertTrue($project->fresh()->published);
        $this->assertFileExists($this->storage.'/app/public/'.$image->fresh()->path(480));
    }

    public function test_a_full_backup_keeps_the_list_of_photos_that_moved_since(): void
    {
        [$first, $second] = [$this->image(50), $this->image(60)];
        $first->changeAddress();
        $backup = app(Backup::class)->full();
        $old = $second->key;
        $second->changeAddress();
        app(Backup::class)->restore($backup);

        $this->assertSame($old, $second->fresh()->key);
        $this->get('/media/'.$second->fresh()->path(480))->assertOk();
        $this->get("/media/{$second->key}/480.webp")->assertNotFound();
        $list = file_get_contents($this->storage.'/app/private/photo-moves.log');
        $this->assertStringContainsString($first->key, $list);
        $this->assertStringContainsString("{$old} {$second->key}", $list);
    }

    public function test_photos_added_after_a_backup_are_closed_when_it_is_put_back_and_open_again_after_an_undo(): void
    {
        $backup = app(Backup::class)->database();
        $image = $this->live($this->project('Later Studio', photos: 1))->photos[0]->image;
        $this->get('/media/'.$image->path(480))->assertOk();

        $before = app(Backup::class)->restore($backup);
        $this->assertSame(0, Project::count());
        $this->assertDirectoryDoesNotExist($this->storage.'/app/public/'.$image->key);
        $this->get('/media/'.$image->path(480))->assertNotFound();

        $this->travel(10)->days();
        app(PhotoGuard::class)->nightly();
        app(Backup::class)->restore($before);
        $this->get('/media/'.$image->fresh()->path(480))->assertOk();
        $this->get('/projects/later-studio')->assertOk()->assertSee($image->fresh()->path(480));
    }

    public function test_photos_that_the_database_does_not_know_are_closed_at_night_and_deleted_later(): void
    {
        $known = $this->image(40);
        $public = $this->storage.'/app/public/';
        [$old, $fresh] = [str_repeat('a', 32), str_repeat('b', 32)];
        foreach ([$old => now()->subDays(2), $fresh => now()] as $key => $made) {
            File::ensureDirectoryExists($public.$key);
            file_put_contents("{$public}{$key}/480.webp", 'x');
            touch($public.$key, $made->getTimestamp());
        }
        app(PhotoGuard::class)->nightly();
        $this->assertDirectoryDoesNotExist($public.$old);
        $this->assertDirectoryExists($public.$fresh, 'an upload may still be on its way');
        $this->assertDirectoryExists($public.$known->key);
        $this->assertNotEmpty(glob("{$this->storage}/app/private/*/{$old}/480.webp"));

        $this->travel(20)->days();
        app(PhotoGuard::class)->nightly();
        $this->assertEmpty(glob("{$this->storage}/app/private/*/{$old}/480.webp"));
    }
}
