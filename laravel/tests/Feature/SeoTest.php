<?php

namespace Tests\Feature;

use App\Models\Redirect;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SeoTest extends TestCase
{
    public function test_each_page_has_one_h1_a_title_a_description_a_canonical_and_both_languages(): void
    {
        $this->live($this->project('Open House'));
        foreach (['/', '/projects', '/projects/category/hospitality', '/projects/open-house', '/services', '/services/fit-out', '/about', '/contact', '/privacy'] as $page) {
            foreach (['' => 'en', '/ar' => 'ar'] as $prefix => $lang) {
                $path = rtrim($prefix.$page, '/') ?: '/';
                $html = $this->get($path)->assertOk()->content();
                $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html), "one h1 on {$path}");
                $head = str_replace('localhost/"', 'localhost"', strstr($html, '</head>', true));
                preg_match('#<title>(.*?)</title>#u', $head, $title);
                preg_match('#<meta name="description" content="([^"]*)#u', $head, $description);
                $this->assertLessThanOrEqual(70, mb_strlen(html_entity_decode($title[1])), $title[1]);
                $this->assertGreaterThan(8, mb_strlen($title[1]), $path);
                $this->assertGreaterThan(40, mb_strlen($description[1]), $path);
                $this->assertTrue(str_contains($head, '<link rel="canonical" href="'.rtrim(url($path), '/').'"'), "canonical on {$path}");
                $en = rtrim(url($page), '/');
                $ar = rtrim(url('/ar'.$page), '/');
                foreach (['en' => $en, 'ar' => $ar, 'x-default' => $en] as $code => $href) {
                    $this->assertTrue(str_contains($head, "hreflang=\"{$code}\" href=\"{$href}\""), "{$path} {$code}");
                }
                preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $m);
                $this->assertIsArray(json_decode($m[1] ?? '', true)['@graph'] ?? null, "schema on {$path}");
                $this->assertTrue(str_contains($head, 'property="og:image"'), "share image on {$path}");
                $this->assertFalse(str_contains($head, 'noindex'), "{$path} can be indexed");
            }
        }
    }

    public function test_only_the_main_address_is_indexed(): void
    {
        $this->get('/robots.txt')->assertSee('Sitemap:')->assertSee('Disallow: /admin');
        $this->assertNull($this->get('/')->headers->get('X-Robots-Tag'));
        $this->get('http://staging.example.test/robots.txt')->assertSee('Disallow: /')->assertDontSee('Sitemap:');
        $this->assertStringContainsString('noindex', $this->get('http://staging.example.test/')->headers->get('X-Robots-Tag'));
    }

    public function test_the_sitemap_is_valid_and_lists_only_pages_that_open(): void
    {
        $this->live($this->project('Open House'));
        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->content());
        $this->assertGreaterThan(20, count($xml->url));
        foreach ($xml->url as $row) {
            $this->get((string) $row->loc)->assertOk();
        }
    }

    public function test_old_addresses_are_sent_to_their_new_page(): void
    {
        foreach (Redirect::all() as $row) {
            $response = $this->get($row->from_path)->assertStatus(301);
            $target = $response->headers->get('Location');
            $path = parse_url($target, PHP_URL_PATH) ?: '/';
            $this->get($path)->assertOk();
        }
        $this->get('/service')->assertRedirect(url('/services'));
        // The test client removes the last slash, so this one request is made by hand.
        $slash = app(Kernel::class)->handle(Request::create('/projects/?type=retail'));
        $this->assertSame([301, url('/projects').'?type=retail'], [$slash->getStatusCode(), $slash->headers->get('Location')]);
        $this->get('/no-such-page')->assertNotFound();
        $this->get('/ar/no-such-page')->assertNotFound()->assertSee('dir="rtl"', false);
    }

    public function test_a_redirect_keeps_the_query_and_cannot_point_to_itself(): void
    {
        Redirect::create(['from_path' => '/spring', 'to_path' => '/services/fit-out#supply']);
        $this->get('/spring?utm=a')->assertRedirect(url('/services/fit-out').'?utm=a#supply');

        $this->expectException(ValidationException::class);
        Redirect::create(['from_path' => '/loop', 'to_path' => '/loop/']);
    }

    public function test_security_headers_are_present(): void
    {
        $r = $this->get('/');
        $r->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Referrer-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $r->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $r->headers->get('Content-Security-Policy'));
    }

    public function test_an_old_arabic_address_can_be_redirected(): void
    {
        Redirect::create(['from_path' => '/خدماتنا', 'to_path' => '/ar/services', 'code' => 301, 'is_active' => true]);
        $this->get('/%D8%AE%D8%AF%D9%85%D8%A7%D8%AA%D9%86%D8%A7')->assertRedirect(url('/ar/services'));

        // The test client drops a slash at the end, so these two go to the kernel themselves.
        $to = fn (string $path) => app(Kernel::class)->handle(Request::create('http://localhost'.$path))->headers->get('Location');
        $this->assertSame(url('/ar/services'), $to('/%D8%AE%D8%AF%D9%85%D8%A7%D8%AA%D9%86%D8%A7/'));
        $this->assertSame('http://localhost/%D8%B9%D9%86%D8%A7', $to('/%D8%B9%D9%86%D8%A7/'));
    }

    public function test_an_extra_slash_never_leads_to_another_site(): void
    {
        foreach (['//evil.test/x/', '/%2Fevil.test/', '//evil.test//'] as $path) {
            $to = app(Kernel::class)->handle(Request::create('http://localhost'.$path))->headers->get('Location');
            $this->assertTrue($to === null || parse_url($to, PHP_URL_HOST) === 'localhost', "{$path} leads to {$to}");
        }
    }
}
