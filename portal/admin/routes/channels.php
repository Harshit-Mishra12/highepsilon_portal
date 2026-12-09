<?php

use Illuminate\Support\Facades\Broadcast;
use OmEpsilon\Platform\Support\Chat;

// Membership is recomputed on every subscription: revoked links, assignments or memberships are refused immediately.
Broadcast::channel('conversation.{id}', fn ($user, int $id) => Chat::access($user, $id) !== null);
