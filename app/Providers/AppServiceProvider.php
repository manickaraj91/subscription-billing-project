<?php

namespace App\Providers;

use App\Events\SubscriptionPlanChanged;
use App\Events\UsageAggregationCompleted;
use App\Listeners\InvalidateMerchantDashboardCache;
use App\Services\UrlValidation\HttpUrlValidationProvider;
use App\Services\UrlValidation\UrlValidationProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UrlValidationProvider::class, HttpUrlValidationProvider::class);
    }

    public function boot(): void
    {
        RateLimiter::for('api', fn(Request $request) => Limit::perMinute(10000)->by($request->ip()));
        RateLimiter::for('auth', fn(Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('usage-ingest', function (Request $request) {
            $token = $request->bearerToken();
            $key = $token !== null ? 'key:' . hash('sha256', $token) : 'ip:' . $request->ip();

            return Limit::perMinute(config('usage.rate_limit_per_minute'))->by($key);
        });

        Event::listen(
            [UsageAggregationCompleted::class, SubscriptionPlanChanged::class],
            InvalidateMerchantDashboardCache::class,
        );
    }
}
