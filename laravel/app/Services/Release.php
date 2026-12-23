<?php

namespace App\Services;

/** What is installed here, and the link that lets the web server send photos without going through PHP. */
class Release
{
    /** @return array{version: string, commit: string, pr: int|null, built_at: string}|array{} */
    public static function info(): array
    {
        $file = base_path('RELEASE.json');

        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    /** Hosts that forbid links still work: MediaController answers instead. */
    public static function linkMedia(): bool
    {
        $link = public_path('media');
        if (is_dir($link)) {
            return true;
        }
        if (is_link($link)) {
            @unlink($link);
        }

        return is_dir(dirname($link)) && ! file_exists($link) && function_exists('symlink') && @symlink(storage_path('app/public'), $link);
    }
}
