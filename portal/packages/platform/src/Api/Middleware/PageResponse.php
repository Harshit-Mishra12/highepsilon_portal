<?php

namespace HighEpsilon\Platform\Api\Middleware;

use Closure;
use HighEpsilon\Platform\Api\Api;
use HighEpsilon\Platform\Api\Chrome;
use HighEpsilon\Platform\Api\Links;
use HighEpsilon\Platform\Api\PageViewFactory;
use HighEpsilon\Platform\Api\ViewData;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Turns the shared controllers' page results into JSON envelopes, so one backend serves the Website and API clients:
 *  - a view becomes {"__page":"view","view":name,"data":typed page data}
 *  - a redirect becomes {"__page":"redirect","to":website path,"flash":message}
 * Data, file and error responses pass through unchanged. Every envelope carries the current user and layout data.
 */
class PageResponse
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json'); // errors and validation always answer as JSON
        $views = app('view');
        $pages = new PageViewFactory($views->getEngineResolver(), $views->getFinder(), $views->getDispatcher());
        $pages->setContainer(app());
        $this->swap($pages);
        try {
            $response = $next($request);
        } finally {
            $this->swap($views);
        }
        $user = $request->user();
        if ($response instanceof RedirectResponse) {
            $flash = $response->getSession()?->get('status');
            $response->getSession()?->forget('status');

            return response()->json(['__page' => 'redirect', 'to' => $this->path($response->getTargetUrl()), 'flash' => $flash,
                'user' => Api::user($user), 'chrome' => Chrome::forUser($user)], 200, ['Cache-Control' => 'no-store']);
        }
        $original = $response->original ?? null;
        if ($original instanceof View) {
            return response()->json(['__page' => 'view', 'view' => $original->name(), 'data' => ViewData::export($original->getData()),
                'user' => Api::user($user), 'chrome' => Chrome::forUser($user)], $response->getStatusCode(), ['Cache-Control' => 'no-store']);
        }

        return $response;
    }

    private function swap(Factory $factory): void
    {
        app()->instance('view', $factory);
        \Illuminate\Support\Facades\View::clearResolvedInstance('view');
        app()->forgetInstance(ResponseFactory::class);
    }

    /** Redirect targets are Website paths. Absolute URLs on our own hosts are reduced to path and query. */
    private function path(string $url): string
    {
        $parts = parse_url($url);
        $own = array_filter([parse_url(config('app.url'), PHP_URL_HOST), parse_url(config('platform.website_url'), PHP_URL_HOST),
            parse_url(config('platform.admin_url'), PHP_URL_HOST), request()->getHost()]);
        if (isset($parts['host']) && ! in_array($parts['host'], $own, true)) {
            return $url;
        }

        return Links::websitePath(($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''));
    }
}
