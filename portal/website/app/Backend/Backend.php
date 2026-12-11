<?php

namespace App\Backend;

use HighEpsilon\Platform\Api\Api;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/**
 * The Website's only way to data: HTTP calls to the backend REST API (the Admin project, ADR-003).
 * The signed-in user's bearer token lives in the Website session; it is never sent to the browser.
 */
final class Backend
{
    public static function base(): string
    {
        return rtrim((string) config('platform.api_url'), '/');
    }

    public static function client(?Request $request = null, bool $page = false): PendingRequest
    {
        $request ??= request();
        $headers = ['Accept' => 'application/json', 'X-Forwarded-For' => (string) $request->ip(), 'X-Forwarded-Proto' => $request->getScheme(),
            'User-Agent' => mb_substr((string) $request->userAgent(), 0, 250) ?: 'highepsilon-website'];
        // Lets the backend answer "back" with the page the visitor came from; browsers that send no Referer fall back to
        // the last page this session showed.
        $referer = $request->headers->get('referer') ?: ($request->hasSession() ? $request->session()->previousUrl() : null);
        if ($referer) {
            $headers['Referer'] = $referer;
        }
        if ($page) {
            $headers[Api::PAGE_HEADER] = '1';
        }
        $client = Http::withHeaders($headers)->timeout((int) config('platform.api_timeout', 60))->connectTimeout(5);
        if ($token = session('backend.token')) {
            $client = $client->withToken($token);
        }

        return $client;
    }

    public static function call(string $method, string $path, array $data = [], ?Request $request = null): Response
    {
        $client = self::client($request);
        $url = self::base().'/'.ltrim($path, '/');

        return strtoupper($method) === 'GET' ? $client->get($url, $data) : $client->asForm()->send(strtoupper($method), $url, ['form_params' => $data]);
    }

    /** Forwards the visitor's request (query, form fields and uploaded files) to the same path on the API. */
    public static function forward(Request $request, bool $page): Response
    {
        $client = self::client($request, $page);
        $url = self::base().'/'.ltrim($request->path(), '/');
        $query = $request->query();
        $method = strtoupper($request->method());
        if ($method === 'GET' || $method === 'HEAD') {
            return $client->get($url, $query);
        }
        $fields = $request->except(['_token', ...array_keys($request->allFiles())]);
        $files = $request->allFiles();
        if ($query) {
            $url .= '?'.http_build_query($query);
        }
        if (! $files) {
            return $client->asForm()->send($method, $url, ['form_params' => $fields]);
        }
        $parts = [];
        foreach (self::flatten($fields) as $name => $value) {
            $parts[] = ['name' => $name, 'contents' => (string) $value];
        }
        foreach (self::flatten($files) as $name => $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $parts[] = ['name' => $name, 'contents' => fopen($file->getRealPath(), 'r'), 'filename' => $file->getClientOriginalName(),
                    'headers' => ['Content-Type' => $file->getClientMimeType()]];
            }
        }

        return $client->asMultipart()->send($method, $url, ['multipart' => $parts]);
    }

    /** ['values' => ['a' => [0 => 'x']]] becomes ['values[a][0]' => 'x']. */
    private static function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';
            if (is_array($value)) {
                $out += self::flatten($value, $name);
            } elseif ($value !== null) {
                $out[$name] = is_bool($value) ? (int) $value : $value;
            }
        }

        return $out;
    }
}
