<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Auth\AdminAccess;
use App\Services\Logging\ServerLog;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One log context per request (request id, customer) for the app API.
        $this->app->scoped(ServerLog::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The Super Admin role has every permission, including ones added later.
        Gate::before(fn ($user) => $user instanceof User && $user->hasRole(AdminAccess::SUPER_ADMIN) ? true : null);

        // @canroute('admin.x.index') ... @endcanroute: shown only to staff who may open that admin route.
        Blade::if('canroute', fn (string $route, string $method = 'GET') => AdminAccess::allows(auth()->user(), $route, $method));

        $this->configureRateLimiting();
    }

    /**
     * Limits for the website's public forms and the staff sign-in API, per
     * network address, so one sender can't flood the inboxes or guess passwords.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('public-forms', fn (Request $request) => [
            Limit::perMinute(5)->by('forms-min:'.$request->ip()),
            Limit::perHour(30)->by('forms-hour:'.$request->ip()),
        ]);

        RateLimiter::for('voucher-check', fn (Request $request) => [
            Limit::perMinute(10)->by('voucher:'.$request->ip()),
            Limit::perHour(60)->by('voucher-hour:'.$request->ip()),
        ]);

        // Admin panel saves and uploads: generous for people, a stop for scripts.
        RateLimiter::for('admin-writes', fn (Request $request) => $request->isMethodSafe()
            ? Limit::none()
            : Limit::perMinute(90)->by('admin-writes:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('staff-login', fn (Request $request) => [
            Limit::perMinute(5)->by('staff-login:'.mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by('staff-login-ip:'.$request->ip()),
        ]);
    }
}
