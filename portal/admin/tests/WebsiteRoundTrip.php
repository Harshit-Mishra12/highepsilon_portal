<?php

namespace Tests;

use HighEpsilon\Platform\Api\Api;
use HighEpsilon\Platform\Api\Chrome;
use HighEpsilon\Platform\Api\ViewData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;

/**
 * Drives the backend API the way the Website does: a Website path is sent to /api/v1 with the page header, and the
 * returned envelope is turned back into what the browser would get (rendered shared view, redirect with flash message,
 * or "back with errors"). Tests therefore cover the API, the page-data serialisation and the shared views together.
 * Paths that already start with /api/ are sent unchanged (raw API behaviour).
 */
trait WebsiteRoundTrip
{
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        if (str_starts_with($path, '/api/') || preg_match('#^https?://#', $uri)) {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        }
        $page = ! str_contains((string) ($server['HTTP_ACCEPT'] ?? ''), 'json');
        if ($page) {
            $server['HTTP_X_OM_PAGE'] = '1';
        }
        $response = parent::call($method, '/api/v1'.$uri, $parameters, $cookies, $files, $server, $content);

        return $page ? $this->asWebsite($response, $path, (array) (parse_url($uri, PHP_URL_QUERY) ? $this->queryOf($uri) : [])) : $response;
    }

    private function queryOf(string $uri): array
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);

        return $query;
    }

    private function asWebsite(TestResponse $response, string $path, array $query): TestResponse
    {
        $json = str_contains((string) $response->headers->get('Content-Type'), 'json') ? json_decode($response->getContent(), true) : null;
        $session = $this->app['session.store'];
        if (is_array($json) && isset($json['__page'])) {
            Chrome::set($json['chrome'] ?? null);
            if ($json['__page'] === 'redirect') {
                if ($json['flash'] ?? null) {
                    $session->flash('status', $json['flash']);
                }

                return TestResponse::fromBaseResponse(new RedirectResponse(url($json['to'])));
            }
            $surface = config('platform.surface');
            config(['platform.surface' => 'website']);
            try {
                view()->share('errors', $session->get('errors') ?: new ViewErrorBag);
                $html = view($json['view'], ViewData::import($json['data'], $path, $query))->render();
            } finally {
                config(['platform.surface' => $surface]);
                Chrome::set(null);
            }

            return TestResponse::fromBaseResponse(new Response($html, $response->getStatusCode()));
        }
        if ($response->getStatusCode() === 422 && is_array($json) && isset($json['errors'])) {
            $session->put('errors', (new ViewErrorBag)->put('default', new MessageBag($json['errors'])));

            return TestResponse::fromBaseResponse(new RedirectResponse(url('/')));
        }

        return $response;
    }

    protected function pageHeader(): array
    {
        return [Api::PAGE_HEADER => '1'];
    }
}
