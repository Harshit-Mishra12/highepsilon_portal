<?php

namespace HighEpsilon\Platform\Api;

use Illuminate\Support\Facades\URL;

/**
 * Emailed signed links point at the Website, which forwards them to the backend API unchanged. The signature covers the
 * relative API path (no host), so it stays valid across the two applications.
 */
final class Links
{
    public const API_PREFIX = '/api/v1';

    public static function signed(string $route, array $parameters, \DateTimeInterface $expires): string
    {
        $relative = URL::temporarySignedRoute($route, $expires, $parameters, absolute: false);

        return rtrim(config('platform.website_url'), '/').self::websitePath($relative);
    }

    public static function websitePath(string $apiPath): string
    {
        return str_starts_with($apiPath, self::API_PREFIX.'/') ? substr($apiPath, strlen(self::API_PREFIX)) : $apiPath;
    }
}
