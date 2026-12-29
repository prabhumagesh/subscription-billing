<?php
namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('usage', fn (Request $r) =>
            Limit::perMinute(120)->by(hash('sha256', $r->header('X-Api-Key') ?: $r->ip())));
    }
}
