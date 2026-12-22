<?php

namespace App\Models\Concerns;

/** Reads `{field}_{locale}` and falls back to English when the Arabic text is still empty. */
trait Bilingual
{
    public function t(string $field, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $value = trim((string) $this->getAttribute("{$field}_{$locale}"));

        return $value !== '' ? $value : trim((string) $this->getAttribute("{$field}_en"));
    }
}
