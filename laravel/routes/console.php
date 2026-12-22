<?php

use App\Services\Backup;
use App\Services\EnquiryMailer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// One cron line runs all of this: * * * * * php artisan schedule:run
Schedule::call(fn () => Cache::forever('scheduler_last_run', now()->toIso8601String()))->everyMinute()->name('heartbeat');
Schedule::call(fn () => app(EnquiryMailer::class)->retryPending())->everyFiveMinutes()->name('retry-enquiry-mail')->withoutOverlapping();
Schedule::call(fn () => app(EnquiryMailer::class)->digest())->dailyAt(config('redecor.digest_at'))->name('enquiry-digest');
Schedule::call(fn () => app(Backup::class)->nightly())->dailyAt('02:30')->name('nightly-backup')->withoutOverlapping();
// Called in this process, because some hosts do not let PHP start another one.
Schedule::call(fn () => Artisan::call('auth:clear-resets'))->daily()->name('clear-old-resets');
