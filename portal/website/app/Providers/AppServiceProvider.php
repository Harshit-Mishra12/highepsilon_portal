<?php

namespace App\Providers;

use App\Backend\Backend;
use App\Backend\BackendGuard;
use HighEpsilon\Platform\Api\Chrome;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // The Website has no database: the signed-in user is whoever owns the backend token kept in the session.
        Auth::extend('backend', fn ($app) => new BackendGuard($app['session.store']));

        $this->app->terminating(fn () => Chrome::set(null));

        // Layout data comes from the last API page response, or the public backend settings for pages the Website renders itself.
        View::composer('platform::layout', function () {
            if (! Chrome::isSet()) {
                Chrome::set(session('backend.chrome') ?? Cache::remember('backend.public-chrome', 300, function () {
                    try {
                        return Backend::call('GET', '/chrome')->json() ?: Chrome::EMPTY;
                    } catch (\Throwable) {
                        return Chrome::EMPTY;
                    }
                }));
            }
        });
    }
}
