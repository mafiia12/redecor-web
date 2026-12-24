<?php

namespace Tests\Feature;

use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\RelationManagers\PhotosRelationManager;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Client;
use App\Models\Image;
use App\Models\Service;
use App\Models\Setting;
use App\Models\SiteImage;
use App\Models\TeamMember;
use App\Services\ImageStore;
use App\Services\PhotoGuard;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** A photo that left the site must not stay open at the address people or search engines saved. */
class WithdrawnPhotosTest extends TestCase
{
    private function assertMoved(string $path, Image $image): void
    {
        Storage::disk('public')->assertMissing($path);
        $this->assertNotSame($path, $image->fresh()->path($image->widths[0]));
        Storage::disk('public')->assertExists($image->fresh()->path($image->widths[0]));
    }

    public function test_the_old_address_of_a_photo_closes_when_its_project_is_withdrawn(): void
    {
        $project = $this->live($this->project('Nile Hall'));
        $image = $project->photos[0]->image;
        $path = $image->path(480);
        $this->get('/media/'.$path)->assertOk();

        Approval::record($project, 'client_permission_to_publish', 'revoked');
        $this->get('/media/'.$path)->assertNotFound();
        $this->assertMoved($path, $image);

        $this->live($project->fresh());
        $this->get('/projects/nile-hall')->assertOk()->assertSee($image->fresh()->path(480));
    }

    public function test_hiding_a_project_from_the_list_closes_its_photos_too(): void
    {
        $project = $this->live($this->project('Nile Hall'));
        $path = $project->photos[0]->image->path(480);
        $this->as($this->user('editor'));
        Livewire::test(ListProjects::class)->selectTableRecords([$project->id])->callAction(TestAction::make('unpublish')->table()->bulk());
        $this->assertMoved($path, $project->photos[0]->image);
    }

    public function test_a_photo_that_another_open_page_shows_keeps_its_address(): void
    {
        $a = $this->live($this->project('Nile Hall'));
        $b = $this->live($this->project('River Hall', photos: 1));
        $shared = $a->photos[0]->image;
        $b->photos()->create(['image_id' => $shared->id, 'kind' => 'render', 'sort_order' => 9]);
        $path = $shared->path(480);
        $a->update(['published' => false]);
        Storage::disk('public')->assertExists($path);
        $b->fresh()->update(['published' => false]);
        $this->assertMoved($path, $shared);
    }

    public function test_photos_removed_with_their_project_or_replaced_are_closed_and_deleted_after_a_while(): void
    {
        $project = $this->live($this->project('Nile Hall', photos: 3));
        [$one, $two] = [$project->photos[1]->image, $project->photos[2]->image];
        [$first, $second] = [$one->path(480), $two->path(480)];
        $project->photos[1]->delete();
        $this->assertMoved($first, $one);
        $project->fresh()->delete();
        $this->assertMoved($second, $two);

        $client = $this->live($this->client());
        $logo = $client->logo;
        $old = $logo->path($logo->widths[0]);
        $client->update(['logo_image_id' => $this->image(33, 300, 200)->id]);
        $this->assertMoved($old, $logo);

        app(PhotoGuard::class)->nightly();
        $this->travel(10)->days();
        app(PhotoGuard::class)->nightly();
        $this->assertNotNull($one->fresh(), 'kept as long as the nightly backups');
        $this->travel(10)->days();
        $gone = $one->fresh()->key;
        app(PhotoGuard::class)->nightly();
        $this->assertNull($one->fresh());
        $this->assertNull($logo->fresh());
        $this->assertFalse(Storage::disk('public')->directoryExists($gone));
        $this->assertNotNull($client->fresh()->logo, 'a photo in use is never deleted');
    }

    public function test_a_photo_that_is_used_again_is_not_deleted(): void
    {
        $image = $this->image(45);
        app(PhotoGuard::class)->nightly();
        $this->travel(20)->days();
        SiteImage::create(['slot' => 'about', 'image_id' => $image->id]);
        app(PhotoGuard::class)->nightly();
        $this->assertNotNull($image->fresh());
        SiteImage::query()->delete();
        app(PhotoGuard::class)->nightly();
        $this->assertNotNull($image->fresh(), 'the days are counted from the last use');
    }

    public function test_deleting_a_project_that_was_not_approved_does_not_open_its_photo_elsewhere(): void
    {
        $project = $this->project('Secret Hall');
        $image = $project->photos[0]->image;
        SiteImage::updateOrCreate(['slot' => 'home-hero'], ['image_id' => $image->id]);
        Category::first()->update(['image_id' => $image->id]);
        Service::first()->update(['image_id' => $image->id, 'hero_image_id' => $image->id]);
        $this->get('/')->assertOk()->assertDontSee($image->key);

        $project->delete();
        foreach (['/', '/services', '/projects'] as $page) {
            $this->get($page)->assertOk()->assertDontSee($image->fresh()->key);
        }
    }

    public function test_sending_a_photo_again_repairs_missing_files(): void
    {
        $file = $this->jpeg(900, 600, 77);
        $image = app(ImageStore::class)->fromPath($file, 'a.jpg');
        Storage::disk('public')->deleteDirectory($image->key);
        $again = app(ImageStore::class)->fromPath($file, 'a.jpg');
        $this->assertSame($image->id, $again->id);
        foreach ($again->widths as $w) {
            Storage::disk('public')->assertExists($again->path($w));
        }
    }

    public function test_changes_to_photos_are_in_the_log(): void
    {
        $this->as($this->user('editor'));
        $project = $this->project('Nile Hall');
        $table = fn () => Livewire::test(PhotosRelationManager::class, ['ownerRecord' => $project, 'pageClass' => EditProject::class]);
        $photo = $project->photos[1];
        $table()->callAction(TestAction::make('edit')->table($photo), ['kind' => 'render', 'alt_en' => 'New words']);
        $table()->callAction(TestAction::make('delete')->table($photo));
        $table()->callAction(TestAction::make('add')->table(), ['files' => [$this->drop($this->jpeg(1700, 1100, 201), 'x.jpg')], 'kind' => 'executed', 'override' => true])->assertHasNoActionErrors();

        $log = AuditLog::where('entity', 'ProjectImage')->orderBy('id')->get();
        $this->assertSame(['update', 'delete', 'photos-added'], $log->pluck('action')->all());
        $this->assertSame('New words', $log[0]->changes['alt_en']);
        $this->assertSame([$project->id, $project->id], [$log[1]->changes['project_id'], $log[2]->changes['project_id']]);
        $this->assertSame(1, $log[2]->changes['added']);
    }

    public function test_a_database_put_back_by_hand_finds_photos_that_moved_twice_since(): void
    {
        $project = $this->live($this->project('Nile Hall'));
        $image = $project->photos[0]->image;
        $saved = $image->key;
        $project->update(['published' => false]);
        $this->live($project->fresh())->update(['published' => false]);
        $now = $image->fresh()->key;
        $lost = $this->image(210);
        Storage::disk('public')->deleteDirectory($lost->key);

        DB::table('images')->where('id', $image->id)->update(['key' => $saved]);
        app(PhotoGuard::class)->nightly();
        $this->assertSame($now, $image->fresh()->key);
        $this->assertSame($lost->key, $lost->fresh()->key);
        Storage::disk('local')->assertExists('photo-moves.log');
    }

    public function test_a_logo_leaves_every_place_when_its_client_says_no(): void
    {
        $client = $this->client();
        $logo = $client->logo;
        SiteImage::updateOrCreate(['slot' => 'home-hero'], ['image_id' => $logo->id]);
        Service::first()->update(['image_id' => $logo->id]);
        $this->get('/')->assertOk()->assertDontSee($logo->key);

        $this->live($client);
        $this->get('/')->assertOk()->assertSee($logo->refresh()->key);
        $path = $logo->path($logo->widths[0]);
        Approval::record($client->fresh(), Client::REQUIRED_APPROVAL, 'revoked');
        $this->assertMoved($path, $logo);
        foreach (['/', '/ar', '/services', '/clients'] as $page) {
            $this->get($page)->assertOk()->assertDontSee($logo->fresh()->key);
        }

        SiteImage::updateOrCreate(['slot' => 'home-services'], ['image_id' => $logo->id]);
        $client->fresh()->update(['logo_image_id' => null]);
        $this->get('/')->assertOk()->assertDontSee($logo->fresh()->key);
        $this->assertSame([0, null], [SiteImage::where('image_id', $logo->id)->count(), Service::first()->image_id]);
    }

    public function test_a_photo_that_an_approved_project_shows_stays_open_when_it_is_also_a_logo(): void
    {
        $project = $this->live($this->project('Nile Hall'));
        $image = $project->photos[0]->image;
        $client = $this->client();
        $client->update(['logo_image_id' => $image->id]);
        SiteImage::updateOrCreate(['slot' => 'home-hero'], ['image_id' => $image->id]);
        $client->delete();
        $this->assertSame($image->key, $image->fresh()->key);
        $this->get('/')->assertOk()->assertSee($image->key);
    }

    public function test_the_team_does_not_show_a_photo_of_a_hidden_project(): void
    {
        Setting::put('show_team', true);
        $project = $this->project('Secret Hall');
        TeamMember::create(['name_en' => 'Mona Adel', 'name_ar' => 'منى عادل', 'image_id' => $project->photos[0]->image_id, 'is_visible' => true]);
        $this->get('/about')->assertOk()->assertSee('Mona Adel')->assertDontSee($project->photos[0]->image->key);
        $this->live($project);
        $this->get('/about')->assertOk()->assertSee($project->photos[0]->image->fresh()->key);
    }

    public function test_a_deleted_client_does_not_stay_as_text_on_a_project(): void
    {
        foreach (['Harbour Bank', 'بنك الميناء', 'HARBOUR bank, Cairo'] as $i => $text) {
            $client = $this->client();
            $project = $this->live($this->project("Open House {$i}", ['client_id' => $client->id, 'client_name' => $text]));
            $client->delete();
            $this->assertSame(['', null], [$project->fresh()->client_name, $project->fresh()->client_id]);
            $this->get("/ar/projects/open-house-{$i}")->assertOk()->assertDontSee($text);
        }
    }
}
