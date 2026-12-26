<?php

namespace App\Services\Bots;

use App\Models\BotIntegration;
use App\Models\UserBotSubscription;
use Illuminate\Http\Request;

interface BotPlatformDriver
{
    public function platform(): string;

    public function verifyRequest(Request $request, BotIntegration $integration): bool;

    public function parseInbound(Request $request): InboundMessage;

    public function reply(BotIntegration $integration, InboundMessage $inbound, string $message): void;

    public function sendDirect(BotIntegration $integration, UserBotSubscription $subscription, AlertPayload $payload): DeliveryResult;

    public function registerWebhook(BotIntegration $integration): void;
}
