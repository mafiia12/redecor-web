<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Client;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Http\Request;

class SeoController extends Controller
{
    public function sitemap()
    {
        $pages = collect(['home', 'projects', 'services', 'about', 'contact', 'privacy'])->map(fn ($n) => [$n, [], null, []]);
        if (Client::publiclyVisible()->exists()) {
            $pages->push(['clients', [], null, []]);
        }
        $projects = Project::publiclyVisible()->with(['photos.image', 'categories'])->ordered()->get();
        foreach (Category::where('is_visible', true)->orderBy('sort_order')->get() as $c) {
            if ($projects->contains(fn ($p) => $p->categories->contains('id', $c->id))) {
                $pages->push(['projects.category', ['category' => $c->slug], null, []]);
            }
        }
        foreach (Service::where('is_visible', true)->orderBy('sort_order')->get() as $s) {
            $pages->push(['services.show', ['service' => $s->slug], $s->updated_at, []]);
        }
        foreach ($projects as $p) {
            $pages->push(['projects.show', ['project' => $p->slug], $p->updated_at, $p->photos->take(10)->map(fn ($x) => url($x->image->url(1600)))->all()]);
        }

        return response()->view('seo.sitemap', ['pages' => $pages])->header('Content-Type', 'application/xml; charset=utf-8');
    }

    public function robots(Request $request)
    {
        $lines = $request->getHost() === config('redecor.primary_host')
            ? ['User-agent: *', 'Disallow: /admin', 'Disallow: /preview/', '', 'Sitemap: '.route('sitemap')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; charset=utf-8');
    }
}
