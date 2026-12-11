<?php

namespace HighEpsilon\Platform\Api;

use Illuminate\Http\Request;

final class Api
{
    /** The Website marks ordinary page navigation and form posts; AJAX and mobile calls omit the header and receive data. */
    public const PAGE_HEADER = 'X-Om-Page';

    public static function isPage(Request $request): bool
    {
        return $request->headers->has(self::PAGE_HEADER);
    }

    public static function user(?object $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'account_type' => $user->account_type,
            'account_status' => $user->account_status, 'public_id' => $user->public_id, 'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'pending_email' => $user->pending_email] : null;
    }
}
