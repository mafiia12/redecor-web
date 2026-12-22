<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Client;
use App\Models\Project;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TeamMember;
use App\Models\Testimonial;
use App\Support\Seo;
use App\Support\SiteData;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class SiteController extends Controller
{
    public function home()
    {
        $projects = Project::visible()->ordered()->with(['photos.image', 'categories'])->get()->filter(fn ($p) => $p->cover());
        $featured = $projects->where('featured', true);
        $selected = ($featured->isNotEmpty() ? $featured : $projects)->values();
        $pair = SiteData::homePair();
        $hero = SiteData::slot('home-hero');

        return view('site.home', [
            'seo' => Seo::page(copy_text('home.title'), copy_text('home.description'), 'home')->withImage($hero?->image),
            'hero' => $hero,
            'heroMobile' => SiteData::slot('home-hero-mobile'),
            'heroFallback' => $selected->first()?->cover(),
            'pair' => $pair,
            // The pair already tells that project's story, so the grid starts with the next ones.
            'projects' => $selected->reject(fn ($p) => $pair && $p->id === $pair['project']->id)->take(5)->values(),
            'clients' => Setting::get('show_clients_on_home') ? Client::visible()->with('logo')->orderBy('sort_order')->limit(8)->get() : collect(),
        ]);
    }

    public function projects(Request $request)
    {
        $filters = $this->filters($request);
        $all = Project::visible()->ordered()->with(['photos.image', 'categories'])->get();
        $found = $this->applyFilters($all, $filters);

        $seo = Seo::page(copy_text('projects.meta_title'), copy_text('projects.description'), 'projects')
            ->withImage($all->first()?->cover()?->image)
            ->withCrumbs([[copy_text('nav.home'), lroute('home')], [copy_text('nav.projects'), lroute('projects')]]);
        if (array_filter($filters)) {
            $seo->noindex();
        }

        return view('site.projects', [
            'seo' => $seo, 'category' => null, 'filters' => $filters, 'projects' => $found, 'total' => $all->count(),
            'countries' => $all->pluck('country')->unique()->values(), 'types' => $all->pluck('type')->unique()->values(),
        ]);
    }

    public function category(Request $request, string $category)
    {
        $category = Category::where('slug', $category)->where('is_visible', true)->firstOrFail();
        $filters = $this->filters($request);
        $all = $category->projects()->visible()->ordered()->with(['photos.image', 'categories'])->get();

        $seo = Seo::page(copy_text('projects.category_meta', ['category' => $category->t('name')]), copy_text('projects.category_description', ['intro' => $category->t('intro')]), 'projects.category', ['category' => $category->slug])
            ->withImage(SiteData::categoryImage($category))
            ->withCrumbs([[copy_text('nav.home'), lroute('home')], [copy_text('nav.projects'), lroute('projects')], [$category->t('name'), $category->url()]]);
        if (array_filter($filters) || $all->isEmpty()) {
            $seo->noindex();
        }

        return view('site.projects', [
            'seo' => $seo, 'category' => $category, 'filters' => $filters, 'projects' => $this->applyFilters($all, $filters), 'total' => $all->count(),
            'countries' => $all->pluck('country')->unique()->values(), 'types' => $all->pluck('type')->unique()->values(),
        ]);
    }

    public function project(Request $request, string $project)
    {
        // The very first site used numbers here (/projects/3).
        if (ctype_digit($project)) {
            return redirect()->to(lroute('projects'), 301);
        }
        $model = Project::visible()->where('slug', $project)->with(['photos.image', 'categories', 'services', 'client'])->firstOrFail();
        $primary = $model->categories->first();

        $list = Project::visible()->ordered()->get(['id', 'slug', 'title_en', 'title_ar']);
        $at = $list->search(fn ($p) => $p->id === $model->id);
        $next = $list->count() > 1 ? $list[($at + 1) % $list->count()]->load('photos.image') : null;
        $previous = $list->count() > 2 ? $list[($at - 1 + $list->count()) % $list->count()] : null;
        $related = Project::visible()->ordered()->whereKeyNot($model->id)
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $model->categories->pluck('id')))
            ->with(['photos.image', 'categories'])->limit(12)->get()
            ->sortByDesc(fn ($p) => ($p->type === $model->type) * 2 + ($p->country === $model->country))
            ->reject(fn ($p) => $p->id === $next?->id)->take(3)->values();

        $description = $model->t('seo_description') ?: $model->t('tagline') ?: $model->t('summary');
        if (mb_strlen($description) < 60) {
            $facts = comma([$model->t('scope'), __("site.types.{$model->type}"), $model->place()]);
            $description = trim(rtrim($description, '.').'. '.copy_text('project.meta_facts', ['title' => $model->t('title'), 'facts' => $facts]), '. ').'.';
        }
        $crumbs = [[copy_text('nav.home'), lroute('home')], [copy_text('nav.projects'), lroute('projects')]];
        if ($primary) {
            $crumbs[] = [$primary->t('name'), $primary->url()];
        }
        $crumbs[] = [$model->t('title'), $model->url()];

        $seo = Seo::page($model->t('seo_title') ?: $model->t('title').' | '.copy_text('brand'), $description, 'projects.show', ['project' => $model->slug])
            ->withImage($model->cover()?->image)
            ->withCrumbs($crumbs)
            ->withSchema(array_filter([
                '@type' => 'CreativeWork', 'name' => $model->t('title'), 'description' => $description, 'url' => $model->url(),
                'inLanguage' => app()->getLocale(), 'creator' => ['@id' => url('/').'#organization'],
                'locationCreated' => ['@type' => 'Place', 'name' => $model->place()],
                'dateCreated' => $model->year ? (string) $model->year : null,
                'image' => $model->photos->take(6)->map(fn ($p) => url($p->image->url(1600)))->values()->all(),
            ]));

        return view('site.project', compact('seo', 'model', 'primary', 'next', 'previous', 'related'));
    }

    public function services()
    {
        return view('site.services', [
            'seo' => Seo::page(copy_text('services.meta_title'), copy_text('services.description'), 'services')
                ->withCrumbs([[copy_text('nav.home'), lroute('home')], [copy_text('nav.services'), lroute('services')]]),
        ]);
    }

    public function service(string $service)
    {
        $model = Service::where('slug', $service)->where('is_visible', true)->with(['image', 'heroImage'])->firstOrFail();
        $image = collect([$model->heroImage, $model->image])->first(fn ($i) => SiteData::mayShow($i));

        return view('site.service', [
            'model' => $model,
            'image' => $image,
            'related' => $model->projects()->visible()->ordered()->with(['photos.image', 'categories'])->limit(3)->get()->filter(fn ($p) => $p->cover()),
            'seo' => Seo::page($model->t('seo_title') ?: $model->t('name').' | '.copy_text('brand'), $model->t('seo_description') ?: $model->t('body'), 'services.show', ['service' => $model->slug])
                ->withImage($image)
                ->withCrumbs([[copy_text('nav.home'), lroute('home')], [copy_text('nav.services'), lroute('services')], [$model->t('name'), $model->url()]])
                ->withSchema(['@type' => 'Service', 'name' => $model->t('name'), 'description' => $model->t('body'), 'url' => $model->url(), 'provider' => ['@id' => url('/').'#organization'], 'areaServed' => ['EG', 'QA', 'SA']]),
        ]);
    }

    public function clients()
    {
        $clients = Client::visible()->with('logo')->orderBy('sort_order')->get();
        $seo = Seo::page(copy_text('clients.meta_title'), copy_text('clients.description'), 'clients')
            ->withCrumbs([[copy_text('nav.home'), lroute('home')], [copy_text('nav.clients'), lroute('clients')]]);

        return view('site.clients', [
            'seo' => $clients->isEmpty() ? $seo->noindex() : $seo,
            'clients' => $clients,
            'testimonials' => Testimonial::visible()->get(),
        ]);
    }

    public function about()
    {
        $faq = collect(Setting::get('faq') ?? [])->filter(fn ($f) => filled($f['q_'.app()->getLocale()] ?? null) && filled($f['a_'.app()->getLocale()] ?? null))->values();
        $seo = Seo::page(copy_text('about.meta_title'), copy_text('about.description'), 'about')
            ->withImage(SiteData::slot('about-wide')?->image)
            ->withCrumbs([[copy_text('nav.home'), lroute('home')], [copy_text('nav.about'), lroute('about')]]);
        if ($faq->isNotEmpty()) {
            $l = app()->getLocale();
            $seo->withSchema(['@type' => 'FAQPage', 'mainEntity' => $faq->map(fn ($f) => ['@type' => 'Question', 'name' => $f["q_{$l}"], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f["a_{$l}"]]])->all()]);
        }

        return view('site.about', [
            'seo' => $seo,
            'team' => Setting::get('show_team') ? TeamMember::where('is_visible', true)->orderBy('sort_order')->with('image')->get() : collect(),
            'faq' => $faq,
        ]);
    }

    public function contact(Request $request)
    {
        $project = $request->filled('project') ? Project::visible()->where('slug', (string) $request->query('project'))->first() : null;
        $seo = Seo::page(copy_text('contact.meta_title'), copy_text('contact.description'), 'contact')
            ->withCrumbs([[copy_text('nav.home'), lroute('home')], [copy_text('nav.contact'), lroute('contact')]]);

        return view('site.contact', [
            'seo' => $seo, 'about' => $project,
            'chosenService' => in_array($request->query('service'), config('redecor.enquiry.services'), true) ? $request->query('service') : null,
        ]);
    }

    public function privacy()
    {
        return view('site.privacy', [
            'seo' => Seo::page(copy_text('privacy.meta_title'), copy_text('privacy.description'), 'privacy')
                ->withCrumbs([[copy_text('nav.home'), lroute('home')], [copy_text('privacy.title'), lroute('privacy')]]),
        ]);
    }

    private function filters(Request $request): array
    {
        $country = $request->query('country');
        $type = $request->query('type');

        return [
            'q' => mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60),
            'country' => in_array($country, config('redecor.countries'), true) ? $country : '',
            'type' => in_array($type, config('redecor.types'), true) ? $type : '',
        ];
    }

    private function applyFilters(Collection $projects, array $f): Collection
    {
        $needle = $this->fold($f['q']);

        return $projects
            ->when($f['country'], fn ($c) => $c->where('country', $f['country']))
            ->when($f['type'], fn ($c) => $c->where('type', $f['type']))
            ->when($needle !== '', fn ($c) => $c->filter(function (Project $p) use ($needle) {
                $hay = [$p->title_en, $p->title_ar, $p->city_en, $p->city_ar];
                foreach (['en', 'ar'] as $l) {
                    $hay[] = __("site.types.{$p->type}", [], $l);
                    $hay[] = __("site.countries.{$p->country}", [], $l);
                }

                return str_contains($this->fold(implode(' ', $hay)), $needle);
            }))
            ->filter(fn ($p) => $p->cover())->values();
    }

    /** Makes أ/إ/آ, ة/ه, ى/ي and accents match when people type them differently. */
    private function fold(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', '’' => "'", 'é' => 'e']);

        return trim(preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $text));
    }
}
