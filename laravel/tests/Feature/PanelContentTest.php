<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings;
use App\Filament\Pages\Texts;
use App\Filament\RelationManagers\ApprovalsRelationManager;
use App\Filament\Resources\Clients\Pages\CreateClient;
use App\Filament\Resources\Clients\Pages\ListClients;
use App\Filament\Resources\Documents\Pages\ManageDocuments;
use App\Filament\Resources\PreviewLinks\Pages\ManagePreviewLinks;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\RelationManagers\PhotosRelationManager;
use App\Filament\Resources\Redirects\Pages\ManageRedirects;
use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\SiteImages\Pages\ManageSiteImages;
use App\Filament\Resources\Testimonials\Pages\ManageTestimonials;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Client;
use App\Models\CopyOverride;
use App\Models\PreviewLink;
use App\Models\Project;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\Setting;
use App\Models\SiteDocument;
use App\Models\SiteImage;
use App\Models\Testimonial;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PanelContentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->as($this->user('editor'));
    }

    private const APPROVAL = ['approval_type' => 'client_permission_to_publish', 'status' => 'approved', 'approved_by_name' => 'Eng. Hany', 'approval_date' => '2026-12-01', 'evidence_note' => 'Email'];

    private function photos(Project $project)
    {
        return Livewire::test(PhotosRelationManager::class, ['ownerRecord' => $project, 'pageClass' => EditProject::class]);
    }

    public function test_a_project_goes_from_an_empty_form_to_the_public_site_without_a_programmer(): void
    {
        Livewire::test(CreateProject::class)->fillForm([
            'title_ar' => 'كافيه النخيل', 'title_en' => 'Palm Cafe', 'categories' => [Category::where('slug', 'hospitality')->value('id')], 'type' => 'hospitality', 'country' => 'eg', 'tagline_ar' => 'قهوة تحت النخل', 'tagline_en' => 'Coffee under palms',
        ])->call('create')->assertHasNoFormErrors();
        $project = Project::where('slug', 'palm-cafe')->sole();

        $this->photos($project)->callAction(TestAction::make('add')->table(), ['files' => [$this->drop($this->jpeg(1700, 1100), 'plan.jpg')], 'kind' => 'render', 'alt_ar' => 'تصميم', 'alt_en' => 'Design', 'override' => true])->assertHasNoActionErrors();
        $this->photos($project)->callAction(TestAction::make('add')->table(), ['files' => [$this->drop($this->jpeg(1800, 1100, 30), 'site.jpg')], 'kind' => 'executed', 'alt_ar' => 'تنفيذ', 'alt_en' => 'Built', 'override' => false])->assertHasNoActionErrors();
        $this->assertSame(['render', 'executed'], $project->photos()->pluck('kind')->all());
        $this->assertTrue($project->photos()->first()->is_cover);

        Livewire::test(EditProject::class, ['record' => $project->id])->callAction('publish');
        $this->assertFalse($project->fresh()->published, 'no approval, no publishing');

        Livewire::test(EditProject::class, ['record' => $project->id])->callAction('approval', self::APPROVAL)->assertHasNoActionErrors()->callAction('publish');
        $this->assertTrue($project->fresh()->published);
        auth()->logout();
        $this->get('/ar/projects/palm-cafe')->assertOk()->assertSee('كافيه النخيل')->assertSee('قهوة تحت النخل');
    }

    public function test_a_small_photo_is_refused_unless_someone_takes_responsibility(): void
    {
        $project = $this->project(photos: 1);
        $send = fn (bool $override) => $this->photos($project)->callAction(TestAction::make('add')->table(), ['files' => [$this->drop($this->jpeg(700, 500, 44), 's.jpg')], 'kind' => 'render', 'override' => $override]);
        $send(false);
        $this->assertSame(1, $project->photos()->count());
        $send(true);
        $photo = $project->photos()->get()->last();
        $this->assertSame(['small', auth()->user()->email], [$photo->quality_warnings, $photo->quality_override_by]);
    }

    public function test_a_photo_without_a_kind_or_a_file_that_is_not_a_photo_is_refused(): void
    {
        $project = $this->project(photos: 0);
        $this->photos($project)->callAction(TestAction::make('add')->table(), ['files' => [$this->drop($this->jpeg(), 'a.jpg')], 'kind' => null])->assertHasActionErrors(['kind']);
        $this->photos($project)->callAction(TestAction::make('add')->table(), ['files' => [UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;')], 'kind' => 'render', 'override' => true]);
        $this->assertSame(0, $project->photos()->count());
    }

    public function test_choosing_a_cover_moves_it_and_the_focal_point_is_saved(): void
    {
        $project = $this->project(photos: 3);
        $last = $project->photos->last();
        $this->photos($project)->callAction(TestAction::make('cover')->table($last));
        $this->assertSame([$last->id], $project->photos()->where('is_cover', true)->pluck('id')->all());
        $this->photos($project)->callAction(TestAction::make('edit')->table($last), ['kind' => 'render', 'focal_x' => 0.2, 'focal_y' => 0.8, 'alt_ar' => 'جديد', 'alt_en' => 'New'])->assertHasNoActionErrors();
        $this->assertSame('20% 80%', $last->fresh()->position());
    }

    public function test_the_approval_register_only_grows_and_keeps_evidence_private(): void
    {
        $project = $this->project();
        $list = fn () => Livewire::test(ApprovalsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => EditProject::class]);
        $pdf = tempnam(sys_get_temp_dir(), 'rd').'.pdf';
        file_put_contents($pdf, "%PDF-1.7\n%%EOF");
        $list()->callAction(TestAction::make('record')->table(), self::APPROVAL + ['evidence' => $this->drop($pdf, 'letter.pdf')])->assertHasNoActionErrors();
        $row = Approval::sole();
        Storage::disk('local')->assertExists('evidence/'.$row->evidence_file);
        $this->assertFalse($row->update(['status' => 'rejected']));
        $this->assertFalse($row->delete());
        $this->assertSame('approved', Approval::sole()->status);
        $this->get('/admin/files/evidence/'.$row->id)->assertOk()->assertDownload('letter.pdf');
        $this->assertTrue(AuditLog::where('action', 'download')->exists());
        $this->as($this->user('viewer'))->get('/admin/files/evidence/'.$row->id)->assertForbidden();
    }

    public function test_an_approval_needs_a_name(): void
    {
        $project = $this->project();
        Livewire::test(EditProject::class, ['record' => $project->id])->callAction('approval', ['approved_by_name' => ''] + self::APPROVAL)->assertHasActionErrors(['approved_by_name']);
        $this->assertSame('none', $project->fresh()->permission());
    }

    public function test_many_projects_can_be_approved_and_published_in_one_step_and_the_rest_stay_hidden(): void
    {
        [$a, $b, $c] = [$this->project('A one'), $this->project('B two'), $this->project('C three')];
        Livewire::test(ListProjects::class)->selectTableRecords([$a->id, $b->id])->callAction(TestAction::make('approve')->table()->bulk(), self::APPROVAL + ['publish' => true])->assertHasNoActionErrors();
        $this->assertSame([true, true, false], [$a->fresh()->published, $b->fresh()->published, $c->fresh()->published]);
        Livewire::test(ListProjects::class)->selectTableRecords([$b->id, $c->id])->callAction(TestAction::make('publish')->table()->bulk());
        $this->assertFalse($c->fresh()->published);
        Livewire::test(ListProjects::class)->selectTableRecords([$a->id, $b->id])->callAction(TestAction::make('unpublish')->table()->bulk());
        $this->assertSame(0, Project::where('published', true)->count());
    }

    public function test_client_logos_are_added_approved_and_published(): void
    {
        Livewire::test(CreateClient::class)->fillForm(['name' => 'Delta Foods', 'name_ar' => 'دلتا فودز', 'logo_image_id' => [$this->drop($this->jpeg(400, 200), 'logo.jpg')]])->call('create')->assertHasNoFormErrors();
        $client = Client::sole();
        $this->assertNotNull($client->logo);
        Livewire::test(ListClients::class)->selectTableRecords([$client->id])->callAction(TestAction::make('approve')->table()->bulk(), ['approval_type' => 'logo_usage_permission', 'publish' => true] + self::APPROVAL)->assertHasNoActionErrors();
        $this->assertTrue($client->fresh()->published);
    }

    public function test_a_service_page_is_edited_with_its_sections(): void
    {
        $service = Service::where('slug', 'fit-out')->sole();
        Livewire::test(EditService::class, ['record' => $service->id])->fillForm(['tagline_ar' => 'سطر جديد', 'image_id' => [$this->drop($this->jpeg(1700, 1100, 77), 'f.jpg')]])->call('save')->assertHasNoFormErrors();
        $fresh = $service->fresh();
        $this->assertSame('سطر جديد', $fresh->tagline_ar);
        $this->assertNotNull($fresh->image);
        $this->assertSame(['included', 'supply'], array_column($fresh->sections, 'anchor'));
        // Saving again without touching the photo keeps it.
        Livewire::test(EditService::class, ['record' => $service->id])->fillForm(['tagline_en' => 'Again'])->call('save')->assertHasNoFormErrors();
        $this->assertSame($fresh->image_id, $service->fresh()->image_id);
    }

    public function test_site_photos_documents_texts_testimonials_and_preview_links(): void
    {
        Livewire::test(ManageSiteImages::class)->callAction('create', ['slot' => 'home-hero', 'image_id' => [$this->drop($this->jpeg(2500, 1500), 'hero.jpg')], 'alt_ar' => 'غلاف', 'alt_en' => 'Cover'])->assertHasNoActionErrors();
        $this->assertSame('home-hero', SiteImage::sole()->slot);
        $this->get('/')->assertSee(SiteImage::sole()->image->key);

        $pdf = tempnam(sys_get_temp_dir(), 'rd').'.pdf';
        file_put_contents($pdf, "%PDF-1.7\n%%EOF");
        Livewire::test(ManageDocuments::class)->callAction('upload', ['slot' => 'company-profile', 'file' => $this->drop($pdf, 'profile.pdf')])->assertHasNoActionErrors();
        $doc = SiteDocument::sole();
        $this->get('/documents/company-profile')->assertNotFound();
        Livewire::test(ManageDocuments::class)->callAction(TestAction::make('toggle')->table($doc));
        $this->get('/documents/company-profile')->assertOk()->assertDownload('profile.pdf');

        Livewire::test(Texts::class)->searchTable('home.pair_title')->callAction(TestAction::make('edit')->table('home.pair_title'), ['ar' => 'من الورق للحقيقة', 'en' => 'From render to reality'])->assertHasNoActionErrors();
        $this->assertSame(['من الورق للحقيقة', ''], [CopyOverride::sole()->value_ar, CopyOverride::sole()->value_en]);
        Livewire::test(Texts::class)->filterTable('changed', 1)->callAction(TestAction::make('reset')->table('home.pair_title'));
        $this->assertSame(0, CopyOverride::count());

        $quote = ['quote_ar' => 'شغل ممتاز', 'quote_en' => 'Great work', 'author' => 'N. Fathy'];
        Livewire::test(ManageTestimonials::class)->callAction('create', $quote + ['approved' => false, 'published' => true]);
        $this->assertFalse((bool) Testimonial::first()?->published);

        Livewire::test(ManagePreviewLinks::class)->callAction('issue', ['label' => 'Designer', 'days' => 7])->assertNotified();
        $this->assertStringNotContainsString(PreviewLink::sole()->token_hash, AuditLog::all()->toJson());
    }

    public function test_settings_and_redirects_are_for_administrators_and_are_validated(): void
    {
        $this->as($this->user());
        Livewire::test(Settings::class)->fillForm(['whatsapp' => '01006602371'])->call('save')->assertHasFormErrors(['whatsapp']);
        Livewire::test(Settings::class)->fillForm(['social' => ['behance' => 'https://evil.test/Redecor']])->call('save')->assertHasFormErrors(['social.behance']);
        Livewire::test(Settings::class)->fillForm(['whatsapp' => '201119927929', 'show_team' => false, 'faq' => [['q_ar' => 'س', 'a_ar' => 'ج', 'q_en' => '', 'a_en' => '']]])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['201119927929', false, 'س'], [Setting::get('whatsapp'), Setting::get('show_team'), Setting::get('faq')[0]['q_ar']]);
        $this->assertSame('https://www.behance.net/Redecor', Setting::get('social')['behance']);

        Livewire::test(ManageRedirects::class)->callAction('create', ['from_path' => '/old', 'to_path' => 'javascript:alert(1)', 'code' => 301, 'is_active' => true])->assertHasActionErrors(['to_path']);
        Livewire::test(ManageRedirects::class)->callAction('create', ['from_path' => '/old', 'to_path' => '/projects', 'code' => 301, 'is_active' => true])->assertHasNoActionErrors();
        $this->assertTrue(Redirect::where('from_path', '/old')->exists());
        $this->get('/old')->assertRedirect(url('/projects'));
    }

    public function test_a_viewer_sees_no_buttons_that_change_something(): void
    {
        $project = $this->project();
        $this->as($this->user('viewer'));
        Livewire::test(ListProjects::class)->assertOk()->assertActionHidden('create')->assertActionHidden(TestAction::make('publish')->table($project))->assertActionHidden(TestAction::make('edit')->table($project));
        Livewire::test(ManagePreviewLinks::class)->assertActionHidden('issue');
        Livewire::test(Texts::class)->searchTable('home.h1')->assertActionHidden(TestAction::make('edit')->table('home.h1'));
    }

    public function test_two_projects_with_the_same_name_get_their_own_addresses(): void
    {
        $this->as($this->user('editor'));
        $data = ['title_en' => 'Blue Hall', 'categories' => [Category::first()->id], 'type' => 'office', 'country' => 'eg'];
        Livewire::test(CreateProject::class)->fillForm($data)->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateProject::class)->fillForm($data)->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateProject::class)->fillForm(['title_en' => '***'] + $data)->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateProject::class)->fillForm(['title_en' => str_repeat('long ', 39)] + $data)->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateProject::class)->fillForm(['title_en' => str_repeat('long ', 39)] + $data)->call('create')->assertHasNoFormErrors();
        $slugs = Project::orderBy('id')->pluck('slug')->all();
        $this->assertSame(['blue-hall', 'blue-hall-2', 'project'], array_slice($slugs, 0, 3));
        $this->assertCount(5, array_unique($slugs));
        $this->assertLessThanOrEqual(120, max(array_map('strlen', $slugs)));

        $first = Project::first();
        $first->update(['title_en' => 'Green Hall']);
        $this->assertSame('blue-hall', $first->fresh()->slug, 'a new name does not break the address');
    }

    public function test_a_redirect_that_would_trap_visitors_or_hide_the_panel_is_refused(): void
    {
        $this->as($this->user());
        $try = fn (array $data) => Livewire::test(ManageRedirects::class)->callAction('create', $data + ['code' => 301, 'is_active' => true]);
        $try(['from_path' => '/one', 'to_path' => '/two'])->assertHasNoActionErrors();
        $try(['from_path' => '/two', 'to_path' => '/three'])->assertHasNoActionErrors();
        foreach (['/three' => '/one', '/three/' => '/one#top', '/same' => '/same/?x=1', '/round' => url('/round')] as $from => $to) {
            $try(['from_path' => $from, 'to_path' => $to])->assertHasActionErrors(['to_path']);
        }
        // The address with and without "www" is one site, and an old number leads to the list of projects.
        config(['app.url' => 'https://www.redecor.test']);
        foreach (['/four' => 'https://redecor.test/four', '/five' => 'https://WWW.Redecor.test/five', '/projects' => '/projects/3', '/ar/projects' => '/ar/projects/12'] as $from => $to) {
            $try(['from_path' => $from, 'to_path' => $to])->assertHasActionErrors(['to_path']);
        }
        foreach (['/', '//', '/ar/', '/admin', '/admin/projects', '/media/x', '/livewire/update', '/up', '/one/', '/one?x=1', 'https://example.test/one'] as $from) {
            $try(['from_path' => $from, 'to_path' => '/about'])->assertHasActionErrors(['from_path']);
        }
        $this->assertSame(2, Redirect::whereIn('from_path', ['/one', '/two', '/three', '/same', '/round', '/four', '/five', '/projects', '/', '/ar', '/up'])->count());

        $two = Redirect::where('from_path', '/two')->sole();
        Livewire::test(ManageRedirects::class)->callAction(TestAction::make('edit')->table($two), ['to_path' => '/one'])->assertHasActionErrors(['to_path']);
        Livewire::test(ManageRedirects::class)->callAction(TestAction::make('edit')->table($two), ['to_path' => '/about'])->assertHasNoActionErrors();
        $this->expectException(ValidationException::class);
        Redirect::create(['from_path' => '/about', 'to_path' => '/one']);
    }

    public function test_a_project_without_photos_or_a_client_without_a_logo_is_not_called_published(): void
    {
        $this->as($this->user('editor'));
        $empty = $this->project('Empty Hall', photos: 0);
        $full = $this->project('Full Hall');
        Livewire::test(ListProjects::class)->selectTableRecords([$empty->id, $full->id])->callAction(TestAction::make('approve')->table()->bulk(), self::APPROVAL + ['publish' => true])->assertHasNoActionErrors();
        $this->assertSame([false, true], [$empty->fresh()->published, $full->fresh()->published]);
        Livewire::test(EditProject::class, ['record' => $empty->id])->callAction('publish')->assertNotified(__('admin.needs_photos'));
        Livewire::test(ListProjects::class)->selectTableRecords([$empty->id])->callAction(TestAction::make('publish')->table()->bulk());
        $this->assertFalse($empty->fresh()->published);

        $client = Client::create(['name' => 'Harbour Bank']);
        Livewire::test(ListClients::class)->selectTableRecords([$client->id])->callAction(TestAction::make('approve')->table()->bulk(), ['approval_type' => 'logo_usage_permission', 'publish' => true] + self::APPROVAL);
        $this->assertFalse((bool) $client->fresh()->published);
        $this->assertNotSame('admin.needs_photos', __('admin.needs_photos'));
    }
}
