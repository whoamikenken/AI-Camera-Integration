<?php

namespace App\Services\Bots;

readonly class InboundMessage
{
    /**
     * @param  array<int, string>  $args
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public string $platform,
        public string $platformUserId,
        public ?string $platformChatId,
        public ?string $platformUsername,
        public string $text,
        public ?string $command,
        public array $args = [],
        public ?string $interactionToken = null,
        public ?string $interactionId = null,
        public bool $isPing = false,
        public string $eventType = 'message',
        public array $rawPayload = [],
    ) {
    }
}
