<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/dashboard';

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/master.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/fc_route.php'));
                 Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/fc_registration.php'));

            // Isolated LDAP user-creation POC (off unless LDAP_POC_ENABLED=true).
            Route::middleware('web')
                ->group(base_path('routes/ldap_poc.php'));

            // "Activate your Gyan account" (off unless GYAN_ACTIVATION_ENABLED=true).
            Route::middleware('web')
                ->group(base_path('routes/gyan.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Brute-force / account-lockout protection for authentication endpoints
        // (CWE-307). Keyed by the submitted identifier + client IP so distinct
        // users on a shared network never lock each other out. Generous enough
        // for genuine users; returns HTTP 429 once automated guessing exceeds it.
        // Limit is read from LOGIN_RATE_LIMIT env var (default 6 for production).
        RateLimiter::for('login', function (Request $request) {
            $identifier = strtolower(trim((string) (
                $request->input('username')
                ?: $request->input('reg_name')
                ?: $request->input('mobile_number')
                ?: ''
            )));

            $limit = (int) env('LOGIN_RATE_LIMIT', 6);
            return Limit::perMinute($limit)->by($identifier.'|'.$request->ip());
        });

        // My Groups SMS / email (PR #334 F-005). A NAMED limiter: its cache key is
        // md5(name . key), so it keeps its own counter. The unnamed throttle:5,60 it
        // replaces keyed on the user alone and shared that counter with every other
        // unnamed throttle in the app, which let interleaved requests reset it.
        RateLimiter::for('my-groups-message', function (Request $request) {
            return Limit::perHour(max(1, (int) config('my_groups.messages_per_hour', 5)))
                ->by('user:' . ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });
    }
}
