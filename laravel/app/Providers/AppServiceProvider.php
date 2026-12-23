<?php

namespace App\Providers;

use App\Models;
use App\Policies;
use App\Rules\UncommonPassword;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction() && $this->app->runningUnitTests());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(12)->max(200)->letters()->rules([new UncommonPassword]));

        foreach ([
            Models\Project::class, Models\ProjectImage::class, Models\Category::class, Models\Service::class, Models\Client::class,
            Models\SiteImage::class, Models\SiteDocument::class, Models\Testimonial::class, Models\TeamMember::class, Models\PreviewLink::class, Models\CopyOverride::class,
        ] as $model) {
            Gate::policy($model, Policies\ContentPolicy::class);
        }
        foreach ([Models\Enquiry::class, Models\EnquiryEvent::class, Models\EnquiryAttachment::class, Models\Office::class, Models\Redirect::class, Models\Setting::class] as $model) {
            Gate::policy($model, Policies\AdminPolicy::class);
        }
        Gate::policy(Models\User::class, Policies\UserPolicy::class);
        Gate::policy(Models\Approval::class, Policies\RegisterPolicy::class);
        Gate::policy(Models\ImportLog::class, Policies\RegisterPolicy::class);
        Gate::policy(Models\AuditLog::class, Policies\AuditLogPolicy::class);

        Event::listen(function (Login $e) {
            $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            Models\AuditLog::record('login', 'User', ['email' => $e->user->email]);
        });
        Event::listen(fn (Logout $e) => $e->user ? Models\AuditLog::record('logout', 'User', ['email' => $e->user->email]) : null);
        Event::listen(fn (Failed $e) => Models\AuditLog::record('login-failed', 'User', ['email' => mb_substr((string) ($e->credentials['email'] ?? ''), 0, 120), 'ip' => request()->ip()]));
    }
}
