<?php

namespace HighEpsilon\Platform\Support;

use Illuminate\Support\Facades\DB;

/** Owner-configured values. Nothing is invented: an unset key stays empty and its feature shows as unconfigured. */
final class Settings
{
    public const KEYS = [
        'official_ecourts_url' => ['label' => 'Official e-Courts URL', 'type' => 'url'],
        'official_efiling_url' => ['label' => 'Official e-Filing URL', 'type' => 'url'],
        'help_text' => ['label' => 'Help text shown in the portal', 'type' => 'text'],
        'privacy_policy_url' => ['label' => 'Privacy policy URL', 'type' => 'url'],
        'terms_url' => ['label' => 'Terms of use URL', 'type' => 'url'],
        'refund_policy_url' => ['label' => 'Refund policy URL', 'type' => 'url'],
        'deletion_policy_text' => ['label' => 'Account deletion timing and retention exceptions', 'type' => 'text'],
        'support_contact' => ['label' => 'Support contact text', 'type' => 'text'],
    ];

    public static function get(string $key): ?string
    {
        return DB::table('platform_settings')->where('key', $key)->value('value') ?: null;
    }

    public static function officialLinks(): array
    {
        return array_filter(['e-Courts (official site)' => self::get('official_ecourts_url'), 'e-Filing (official site)' => self::get('official_efiling_url')]);
    }
}
