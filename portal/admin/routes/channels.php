<?php

use HighEpsilon\Platform\Support\Chat;
use Illuminate\Support\Facades\Broadcast;

// Membership is recomputed on every subscription: revoked links, assignments or memberships are refused immediately.
Broadcast::channel('conversation.{id}', fn ($user, int $id) => Chat::access($user, $id) !== null);
