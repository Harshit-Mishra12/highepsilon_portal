<?php

namespace HighEpsilon\Platform\Push;

/** Records messages instead of sending them. For tests and local demos; real delivery needs owner-approved provider access (OI-6). */
class FakeSender implements Sender
{
    /** @var list<array{platform: string, token: string, message: array}> */
    public static array $sent = [];

    /** Tokens that this fake reports as expired. */
    public static array $invalid = [];

    public static function reset(): void
    {
        self::$sent = [];
        self::$invalid = [];
    }

    public function send(string $platform, string $token, array $message): bool
    {
        if (in_array($token, self::$invalid, true)) {
            return false;
        }
        self::$sent[] = compact('platform', 'token', 'message');

        return true;
    }
}
