<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class Redirect extends Model
{
    use Audited;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'code' => 'integer', 'hits' => 'integer'];

    public static function clean(string $path): string
    {
        // Browsers send Arabic addresses encoded. People type and read them as they are.
        return '/'.trim(rawurldecode(parse_url($path, PHP_URL_PATH) ?: ''), '/');
    }

    /** What is wrong with a redirect. The form and the model ask the same question, so neither lets a trap in. */
    public static function problem(string $field, string $from, string $to, ?int $id = null): ?string
    {
        $from = static::clean($from);
        $others = static::when($id, fn ($q) => $q->whereKeyNot($id));
        if ($field === 'from_path') {
            return match (true) {
                (bool) preg_match('#^/((ar|up)?$|(admin|livewire|media)($|[/-]))#i', $from) => __('admin.redirect_reserved'),
                $others->where('from_path', $from)->exists() => __('admin.redirect_taken'),
                default => null,
            };
        }
        if (! preg_match('#^(/(?!/)|https://)#', $to)) {
            return __('admin.redirect_target');
        }
        // Follow the visitor. Coming back to the start would send the browser round in circles.
        $next = $others->where('is_active', true)->pluck('to_path', 'from_path');
        for ($hop = 0, $at = static::local($to); $at !== null; $at = isset($next[$at]) ? static::local($next[$at]) : null) {
            if ($at === $from || ++$hop > 10) {
                return __('admin.redirect_loop');
            }
        }

        return null;
    }

    /** The address on this site that a target leads to, or null when it leaves the site. */
    private static function local(string $target): ?string
    {
        $host = parse_url($target, PHP_URL_HOST);
        if ($host !== null && ! in_array(bare_host($host), [bare_host(parse_url((string) config('app.url'), PHP_URL_HOST)), bare_host(config('redecor.primary_host'))], true)) {
            return null;
        }

        // The very first site numbered its projects. SiteController::project sends those to the list.
        return preg_replace('#^((/ar)?/projects)/\d+$#', '$1', static::clean($target));
    }

    protected static function booted(): void
    {
        static::saving(function (Redirect $r) {
            $r->from_path = static::clean($r->from_path);
            foreach (['from_path', 'to_path'] as $field) {
                if ($problem = static::problem($field, $r->from_path, $r->to_path, $r->id)) {
                    throw ValidationException::withMessages([$field => $problem]);
                }
            }
        });
        static::saved(fn () => Cache::forget('redirects'));
        static::deleted(fn () => Cache::forget('redirects'));
    }
}
