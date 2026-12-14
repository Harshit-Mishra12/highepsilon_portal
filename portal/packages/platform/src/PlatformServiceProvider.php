<?php

namespace HighEpsilon\Platform;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/credentials.php', 'credentials');
        $this->mergeConfigFrom(__DIR__.'/../config/workspace.php', 'workspace');
        $this->mergeConfigFrom(__DIR__.'/../config/meet.php', 'meet');
        // Friendly error pages for both apps: Laravel looks in "<view path>/errors" before using its own bare ones.
        config(['view.paths' => [...config('view.paths', []), __DIR__.'/../resources/views']]);
        $this->callAfterResolving(ExceptionHandler::class, fn ($handler) => $handler->renderable($this->crashPage(...)));
    }

    /** An unexpected crash in a browser shows the same friendly page, even with debug on; the details stay in the log. */
    private function crashPage(\Throwable $e, Request $request)
    {
        if ($request->expectsJson() || $request->is('api/*') || $e instanceof HttpExceptionInterface || $e instanceof HttpResponseException
            || $e instanceof ValidationException || $e instanceof AuthenticationException) {
            return null;
        }

        return response()->view('platform::errors.page', ['exception' => new HttpException(500)], 500);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'platform');
        if ($this->app->runningInConsole() && config('platform.surface') !== 'website') { // database commands run on the backend only
            $this->commands([Console\SendReminders::class, Console\ExpireReservations::class, Console\DemoConsultation::class, Console\DemoData::class, Console\SeedSamplePlans::class, Console\SeedSampleTemplates::class, Console\DemoPractice::class, Console\RecordBackup::class, Console\HealthCheck::class, Console\ImportFormats::class, Console\OpenApi::class, Console\RescanFiles::class, Console\Backup::class, Console\RestoreCheck::class, Console\MeetAuthorize::class, Console\MeetCheck::class]);
        }
    }
}
