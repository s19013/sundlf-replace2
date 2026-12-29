<?php

namespace App\Providers;

use App\Service\Authenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Authenticated::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 登録するとログイン状態になりユーザーが毎回変わるため、ユーザーではなくIPアドレスで数える
        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));
    }
}
