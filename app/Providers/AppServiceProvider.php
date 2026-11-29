<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sign-in is limited per client and per identifier. One bucket alone is
        // wrong for this campus: every student behind the same NAT would share six
        // attempts a minute, while a distributed guess against one NIM would not be
        // slowed down at all.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(6)->by($request->ip()),
            Limit::perMinute(6)->by(Str::lower((string) $request->input('username'))),
        ]);
    }
}
