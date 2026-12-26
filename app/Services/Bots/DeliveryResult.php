<?php

namespace App\Services\Bots;

readonly class DeliveryResult
{
    public function __construct(
        public bool $ok,
        public ?int $statusCode = null,
        public ?string $error = null,
        public bool $blockedBot = false,
        public ?int $retryAfterSeconds = null,
        public ?string $resolvedChatId = null,
    ) {
    }
}
