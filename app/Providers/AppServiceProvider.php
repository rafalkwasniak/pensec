<?php

namespace App\Providers;

use App\Http\Middleware\AuthenticateDevice;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        foreach (['reports' => 'rate_limit_per_minute', 'report-progress' => 'progress_rate_limit_per_minute'] as $name => $limit) {
            RateLimiter::for($name, function (Request $request) use ($limit): Limit {
                $device = $request->attributes->get(AuthenticateDevice::DEVICE_ATTRIBUTE);

                return Limit::perMinute(config("pensec.reports.{$limit}"))
                    ->by($device?->getKey() ?? $request->ip());
            });
        }
    }
}
