<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Optional message to a Slack, Teams or Discord webhook when something needs a person. Holds no visitor data and never fails the request. */
class OpsAlert
{
    /** One alert per kind every 15 minutes. */
    public static function send(string $kind, string $message): bool
    {
        $url = (string) config('redecor.alert_webhook_url');
        if (! str_starts_with($url, 'https://')) {
            return false;
        }
        try {
            if (! Cache::add('alert:'.$kind, 1, now()->addMinutes(15))) {
                return false;
            }
            $text = '['.config('app.name').'] '.$kind.': '.$message;

            return Http::timeout(6)->connectTimeout(3)->post($url, ['text' => $text, 'content' => $text])->successful();
        } catch (Throwable $e) {
            Log::warning('Alert webhook failed: '.class_basename($e));

            return false;
        }
    }
}
