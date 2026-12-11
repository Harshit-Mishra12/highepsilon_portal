<?php

namespace HighEpsilon\Platform\Push;

/** One push provider. Implementations must send only the reference payload they are given. */
interface Sender
{
    /** @param  array{title: string, body: string, data: array<string, scalar>}  $message
     *  @return bool false when the provider reports the token as no longer valid (the caller revokes it) */
    public function send(string $platform, string $token, array $message): bool;
}
