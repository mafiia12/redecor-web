<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Category;
use App\Models\Client;
use App\Models\CopyOverride;
use App\Models\Image;
use App\Models\Office;
use App\Models\PreviewLink;
use App\Models\Service;
use App\Models\Setting;
use App\Models\SiteImage;
use App\Models\Testimonial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    private const PAGES = ['', '/projects', '/services', '/about', '/contact', '/privacy', '/clients'];

    public function test_every_page_opens_in_both_languages_on_an_empty_site(): void
    {
        foreach (self::PAGES as $page) {
            $this->get($page ?: '/')->assertOk()->assertSee('<html lang="en" dir="ltr"', false);
            $this->get('/ar'.$page)->assertOk()->assertSee('<html lang="ar" dir="rtl"', false);
        }
        foreach (Category::pluck('slug') as $slug) {
            $this->get("/projects/category/{$slug}")->assertOk();
            $this->get("/ar/projects/category/{$slug}")->assertOk();
        }
    }

    public function test_the_four_services_and_the_four_project_groups_are_the_ones_in_the_sketch(): void
    {
        $this->assertSame(['Construction', 'Fit-out', 'Design & Technical', 'Project Management'], Service::orderBy('sort_order')->pluck('name_en')->all());
        $this->assertSame(['Commercial & Retail', 'Interior Design', 'Administrative', 'Hospitality'], Category::orderBy('sort_order')->pluck('name_en')->all());
        $this->get('/services/fit-out')->assertOk()->assertSee('id="supply"', false)->assertSee('Procurement and supply');
    }

    public function test_an_unapproved_project_is_nowhere_on_the_public_site(): void
    {
        $project = $this->project('Secret Tower');
        SiteImage::create(['slot' => 'home-hero', 'image_id' => $project->cover()->image_id]);
        $file = $project->cover()->image->key;

        foreach (['/', '/projects', '/projects/category/hospitality', '/services', '/sitemap.xml'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('Secret Tower')->assertDontSee($file)->assertDontSee('secret-tower');
        }
        $this->get('/projects/secret-tower')->assertNotFound();
        $this->get('/ar/projects/secret-tower')->assertNotFound();
    }

    public function test_an_approved_project_shows_design_and_execution_as_separate_parts(): void
    {
        $project = $this->live($this->project('Open House', photos: 4));

        $this->get('/projects')->assertSee('Open House');
        $this->get('/projects/category/hospitality')->assertSee('Open House');
        $this->get('/projects/open-house')->assertOk()->assertSee('id="design"', false)->assertSee('id="execution"', false)->assertSee('Photo 0');
        $this->get('/ar/projects/open-house')->assertOk()->assertSee('مشروع Open House')->assertSee('صورة 0');
        $this->get('/sitemap.xml')->assertSee('/projects/open-house')->assertSee($project->cover()->image->key);
    }

    public function test_withdrawing_the_approval_takes_the_project_down(): void
    {
        $project = $this->live($this->project('Open House'));
        Approval::record($project, 'client_permission_to_publish', 'revoked');

        $this->assertFalse($project->fresh()->published);
        $this->get('/projects/open-house')->assertNotFound();
    }

    public function test_test_projects_and_placeholders_never_show_even_when_published(): void
    {
        $this->live($this->project('Trial Entry', ['is_test' => true]));
        $this->live($this->project('[Project name 01]'));

        $this->get('/projects')->assertDontSee('Trial Entry')->assertDontSee('[Project name');
        $this->get('/projects/trial-entry')->assertNotFound();
        $this->get('/projects/project-name-01')->assertNotFound();
    }

    public function test_client_logos_need_their_own_permission(): void
    {
        $client = $this->client();
        $this->get('/')->assertDontSee('Harbour Bank');
        $this->get('/clients')->assertOk()->assertDontSee('Harbour Bank');

        $this->live($client);
        $this->get('/clients')->assertSee('Harbour Bank');
        $this->get('/ar/clients')->assertSee('بنك الميناء');
    }

    public function test_approved_projects_and_clients_prove_themselves_on_the_home_page(): void
    {
        $this->live($this->project('Open House'));
        $this->live($this->client());

        $this->get('/')->assertOk()->assertSee('Open House')->assertSee('/projects/open-house')->assertSee('Harbour Bank');
        $this->get('/ar')->assertOk()->assertSee('Open House')->assertSee('بنك الميناء');
        $this->get('/projects')->assertSee('Open House');
        $this->get('/clients')->assertSee('Harbour Bank');
    }

    public function test_home_proof_sections_and_the_explore_button_wait_for_approved_work(): void
    {
        // Nothing approved yet: no empty sections, and the hero asks for a project instead of an empty gallery.
        $this->get('/')->assertOk()
            ->assertDontSee('id="selected-title"', false)
            ->assertDontSee('id="home-clients-title"', false)
            ->assertDontSee('Explore our work')
            ->assertSee('Plan a project');

        $this->live($this->project('Open House'));
        $this->get('/')->assertOk()
            ->assertSee('id="selected-title"', false)
            ->assertDontSee('id="home-clients-title"', false)
            ->assertSee('Explore our work');
    }

    public function test_a_page_reads_its_texts_and_settings_from_the_database_only_once(): void
    {
        config(['cache.default' => 'database']);
        $this->get('/ar')->assertOk();
        DB::enableQueryLog();
        foreach (['/ar', '/ar/projects'] as $page) {
            $this->app->forgetScopedInstances(); // the next visitor
            DB::flushQueryLog();
            $this->get($page)->assertOk();
            $this->assertLessThan(30, count(DB::getQueryLog()), "{$page} asks the database too often");
        }
    }

    public function test_a_list_of_projects_loads_only_their_covers(): void
    {
        $photos = $this->live($this->project('Open House', photos: 6))->photos()->pluck('image_id')->all();
        $loaded = [];
        Event::listen('eloquent.retrieved: '.Image::class, function (Image $image) use (&$loaded) {
            $loaded[] = $image->id;
        });
        $this->get('/projects/category/hospitality')->assertOk()->assertSee('Open House');
        $this->assertSame([$photos[0]], array_values(array_unique(array_intersect($photos, $loaded))), 'a category page');

        // This page also shows one design next to its execution.
        $loaded = [];
        $this->get('/projects')->assertOk()->assertSee('Open House');
        $this->assertEqualsCanonicalizing([$photos[0], $photos[1]], array_unique(array_intersect($photos, $loaded)), 'the projects page');
    }

    public function test_a_service_without_an_approved_photo_borrows_the_cover_of_an_approved_project(): void
    {
        $hidden = $this->project('Hidden Villa');
        Service::where('slug', 'fit-out')->update(['image_id' => $hidden->cover()->image_id, 'hero_image_id' => null]);
        Service::where('slug', '!=', 'fit-out')->update(['image_id' => null, 'hero_image_id' => null]);
        $fallback = $this->live($this->project('Any Office'));
        $used = $this->project('Fitted Shop');
        $used->services()->attach(Service::where('slug', 'fit-out')->value('id'));
        $used = $this->live($used);

        $photo = fn (string $page, string $slug) => preg_match('#href="[^"]*/services/'.$slug.'"[^>]*>\s*<img[^>]*src="[^"]*/media/([0-9a-f]{32})#', $page, $m) ? $m[1] : null;
        $page = $this->get('/')->assertOk()->assertDontSee($hidden->cover()->image->key)->getContent();
        $this->assertSame($used->cover()->image->key, $photo($page, 'fit-out'), 'the project that used the service comes first');
        $this->assertSame($fallback->cover()->image->key, $photo($page, 'construction'));
        $this->assertNull($photo($page, 'design-technical'), 'no photo is shown twice');
        $this->get('/services')->assertOk()->assertSee($used->cover()->image->key);
        $this->get('/services/fit-out')->assertOk()->assertSee($used->cover()->image->key)->assertDontSee($hidden->cover()->image->key);
    }

    public function test_dark_is_the_default_look(): void
    {
        $this->get('/')->assertSee('content="#1E2022"', false)->assertDontSee('data-theme="light"', false);
        $this->assertMatchesRegularExpression('/:root \\{[^}]*color-scheme: dark/s', file_get_contents(public_path('css/site.css')));
    }

    public function test_a_preview_link_shows_drafts_until_it_is_stopped(): void
    {
        $this->project('Draft Villa');
        $this->client();
        [$link, $url] = PreviewLink::issue('designer', 7);

        $this->get('/preview/wrong-token')->assertForbidden();
        $this->get($url)->assertRedirect();
        $page = $this->get('/projects/draft-villa')->assertOk();
        $this->assertStringContainsString('noindex', $page->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->get('/clients')->assertSee('Harbour Bank');

        $link->update(['revoked_at' => now()]);
        $this->get('/projects/draft-villa')->assertNotFound();
        $this->get($url)->assertForbidden();
    }

    public function test_an_expired_preview_link_is_refused(): void
    {
        [, $url] = PreviewLink::issue('designer', 1);
        $this->travel(25)->hours();
        $this->get($url)->assertForbidden();
    }

    public function test_testimonials_show_only_after_approval_and_publishing(): void
    {
        $t = Testimonial::create(['quote_en' => 'They finished on time', 'quote_ar' => 'خلصوا في الميعاد', 'author' => 'H. Samy', 'approved' => false, 'published' => false]);
        $this->get('/clients')->assertDontSee('They finished on time');
        $t->update(['approved' => true, 'approval_note' => 'Email', 'published' => true]);
        $this->assertStringContainsString('They finished on time', $this->get('/clients')->content().$this->get('/')->content().$this->get('/about')->content());
    }

    public function test_changed_texts_replace_the_originals_and_are_escaped(): void
    {
        CopyOverride::create(['key' => 'home.h1', 'value_en' => 'New headline <script>x</script>', 'value_ar' => 'عنوان جديد']);

        $this->get('/')->assertSee('New headline')->assertDontSee('<script>x</script>', false);
        $this->get('/ar')->assertSee('عنوان جديد');
    }

    public function test_only_confirmed_numbers_are_shown(): void
    {
        Setting::put('stats', [['value' => '41', 'label_en' => 'sure thing', 'label_ar' => 'أ', 'confirmed' => true], ['value' => '42', 'label_en' => 'not sure', 'label_ar' => 'ب', 'confirmed' => false]]);
        $this->get('/')->assertSee('sure thing')->assertDontSee('not sure');
    }

    public function test_social_accounts_include_behance_and_an_empty_one_disappears(): void
    {
        $this->get('/')->assertSee('https://www.behance.net/Redecor')->assertSee('tiktok.com');
        Setting::put('social', ['behance' => 'https://www.behance.net/Redecor', 'tiktok' => '']);
        $this->get('/')->assertSee('behance.net')->assertDontSee('tiktok.com');
    }

    public function test_nothing_unfinished_reaches_a_visitor(): void
    {
        foreach (self::PAGES as $page) {
            foreach ([$page ?: '/', '/ar'.$page] as $url) {
                $text = html_entity_decode(strip_tags(preg_replace('#<(script|style).*?</\1>#s', '', $this->get($url)->content())));
                $this->assertDoesNotMatchRegularExpression('/lorem|\[[A-Z][^\]]*\]|TODO|TBD|site\.[a-z_]+\.[a-z_]+/i', $text, $url);
            }
        }
        $this->assertSame(0, Client::where('published', true)->count());
    }

    public function test_a_client_who_did_not_agree_is_not_named_on_the_project_page(): void
    {
        $client = $this->client();
        $project = $this->live($this->project('Open House', ['client_id' => $client->id, 'client_name' => $client->name]));

        $this->get('/projects/open-house')->assertOk()->assertDontSee('Harbour Bank');
        $this->get('/ar/projects/open-house')->assertOk()->assertDontSee('Harbour Bank')->assertDontSee('بنك الميناء');

        $this->live($client);
        $this->get('/projects/open-house')->assertSee('Harbour Bank');

        $project->update(['client_id' => null, 'client_name' => 'A private owner']);
        $this->get('/projects/open-house')->assertSee('A private owner')->assertDontSee('Harbour Bank');
    }

    public function test_a_published_project_without_photos_is_not_counted_or_listed(): void
    {
        $this->live($this->project('Open House'));
        $empty = $this->live($this->project('Empty Shell'));
        $empty->photos()->delete();

        $this->get('/sitemap.xml')->assertDontSee('empty-shell');
        $this->get('/projects/empty-shell')->assertNotFound();
        $this->get('/projects')->assertSee('1 project')->assertDontSee('2 projects');
        $this->assertNull($this->get('/projects/open-house')->viewData('next'));
    }

    public function test_a_hidden_category_or_service_is_not_linked_from_a_project(): void
    {
        $project = $this->project('Open House');
        $project->services()->attach(Service::where('slug', 'fit-out')->value('id'));
        $this->live($project);
        Category::where('slug', 'hospitality')->update(['is_visible' => false]);
        Service::where('slug', 'fit-out')->update(['is_visible' => false]);

        $this->get('/projects/open-house')->assertOk()->assertDontSee('/projects/category/hospitality')->assertDontSee('/services/fit-out');
    }

    public function test_a_project_whose_address_is_a_number_opens(): void
    {
        $this->live($this->project('2020'));
        $this->get('/projects/2020')->assertOk()->assertSee('2020');
        $this->get('/projects/3')->assertRedirect(url('/projects'));
    }

    public function test_addresses_with_lists_instead_of_words_do_not_break_the_page(): void
    {
        foreach (['/contact?project[]=x', '/contact?service[]=x', '/projects?q[]=x&country[]=eg&type[a]=b'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_replaced_words_in_an_edited_text_are_not_replaced_twice(): void
    {
        CopyOverride::create(['key' => 'form.errors.file_type', 'value_en' => ':name was refused, :why.', 'value_ar' => '']);
        CopyOverride::create(['key' => 'clients.visit', 'value_en' => ':n and :name', 'value_ar' => '']);

        $this->assertSame('a :why plan.pdf was refused, too big.', copy_text('form.errors.file_type', ['name' => 'a :why plan.pdf', 'why' => 'too big'], 'en'));
        $this->assertSame('3 and Delta', copy_text('clients.visit', ['n' => 3, 'name' => 'Delta'], 'en'));
    }

    public function test_an_office_without_a_phone_or_email_leaves_no_empty_links(): void
    {
        Office::query()->update(['phone' => '', 'email' => '']);
        $this->get('/')->assertOk()->assertDontSee('href="tel:"', false)->assertDontSee('href="mailto:"', false);
    }

    public function test_a_service_part_without_an_english_title_does_not_break_the_page(): void
    {
        $service = Service::where('slug', 'fit-out')->sole();
        $service->update(['sections' => [['anchor' => 'included', 'title_ar' => 'جزء', 'items' => [['title_ar' => 'بند']]], ['title_ar' => 'جزء تاني']]]);
        foreach (['/services', '/services/fit-out', '/ar/services', '/ar/services/fit-out'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_no_colour_of_the_design_points_to_itself(): void
    {
        preg_match_all('/--([a-z-]+):\s*var\(--([a-z-]+)\)/', file_get_contents(public_path('css/site.css')), $m, PREG_SET_ORDER);
        $this->assertSame([], array_filter($m, fn ($pair) => $pair[1] === $pair[2]), 'such a colour has no value, so its border or text disappears');
    }
}
