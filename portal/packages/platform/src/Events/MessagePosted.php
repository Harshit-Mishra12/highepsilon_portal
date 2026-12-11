<?php

namespace HighEpsilon\Platform\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Queue\SerializesModels;

/** Carries only identifiers: clients fetch the message through the authorised HTTP endpoint, so no content travels over the socket. */
class MessagePosted implements ShouldBroadcast
{
    use SerializesModels;

    public function __construct(public int $conversationId, public int $messageId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('conversation.'.$this->conversationId)];
    }

    public function broadcastAs(): string
    {
        return 'message.posted';
    }

    public function broadcastWith(): array
    {
        return ['conversation' => $this->conversationId, 'message' => $this->messageId];
    }
}
