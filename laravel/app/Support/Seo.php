<?php

namespace App\Support;

use App\Models\Image;
use App\Models\Setting;

/** Everything the <head> of a public page needs. */
class Seo
{
    public array $crumbs = [];

    public array $schema = [];

    public ?string $image = null;

    public bool $index = true;

    /** @param array<string, string> $urls address of this page per language */
    public function __construct(public string $title, public string $description, public array $urls) {}

    public static function page(string $title, string $description, string $route, array $params = []): self
    {
        return new self($title, mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $description)), 0, 300, '…'), [
            'en' => lroute($route, $params, 'en'),
            'ar' => lroute($route, $params, 'ar'),
        ]);
    }

    public function withImage(?Image $image): self
    {
        $this->image = $image ? url($image->url(1600)) : null;

        return $this;
    }

    /** @param array<int, array{0: string, 1: string}> $crumbs */
    public function withCrumbs(array $crumbs): self
    {
        $this->crumbs = $crumbs;
        $this->schema[] = [
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($crumbs)->values()->map(fn ($c, $i) => [
                '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1],
            ])->all(),
        ];

        return $this;
    }

    public function withSchema(array $node): self
    {
        $this->schema[] = $node;

        return $this;
    }

    public function noindex(): self
    {
        $this->index = false;

        return $this;
    }

    public function canonical(): string
    {
        return $this->urls[Locale::current()];
    }

    public function jsonLd(): string
    {
        $graph = array_merge([self::organization(), [
            '@type' => 'WebSite', '@id' => url('/').'#website', 'url' => url('/'), 'name' => __('site.brand', [], 'en'),
            'inLanguage' => config('redecor.languages'), 'publisher' => ['@id' => url('/').'#organization'],
        ]], $this->schema);

        return json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    private static function organization(): array
    {
        $office = SiteData::offices()->first();

        return array_filter([
            '@type' => 'GeneralContractor',
            '@id' => url('/').'#organization',
            'name' => __('site.brand', [], 'en'),
            'alternateName' => ['REDECOR', 'Redecor Group', __('site.brand', [], 'ar')],
            'url' => url('/'),
            'logo' => url('/brand/logo-ink.svg'),
            'image' => url('/brand/og-default.png'),
            'email' => $office?->field('email') ?: null,
            'telephone' => $office?->field('phone') ? preg_replace('/\s+/', '', $office->field('phone')) : null,
            'address' => $office ? ['@type' => 'PostalAddress', 'streetAddress' => str_replace("\n", ', ', $office->field('address')), 'addressCountry' => strtoupper($office->country)] : null,
            'areaServed' => ['EG', 'QA', 'SA'],
            'sameAs' => array_values(array_filter(Setting::get('social') ?? [])),
        ]);
    }
}
