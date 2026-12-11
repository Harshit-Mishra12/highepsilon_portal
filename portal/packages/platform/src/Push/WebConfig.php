<?php

namespace HighEpsilon\Platform\Push;

/** The public Firebase settings a browser needs (these are not secrets; the service-account key is, and never comes here). */
final class WebConfig
{
    /** @return array{app: array<string, string>, vapid: string}|null */
    public static function get(): ?array
    {
        $raw = trim((string) config('workspace.firebase_web_config'));
        $app = json_decode(str_starts_with($raw, '{') ? $raw : (string) base64_decode($raw, true), true);
        $vapid = trim((string) config('workspace.firebase_vapid_key'));

        return is_array($app) && ! empty($app['apiKey']) && ! empty($app['messagingSenderId']) && $vapid !== ''
            ? ['app' => $app, 'vapid' => $vapid] : null;
    }
}
