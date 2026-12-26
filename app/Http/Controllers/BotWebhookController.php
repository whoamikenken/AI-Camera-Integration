<?php

namespace App\Http\Controllers;

use App\Models\BotIntegration;
use App\Services\Bots\BotCommandRouter;
use App\Services\Bots\BotDriverManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BotWebhookController extends Controller
{
    public function __construct(
        private readonly BotDriverManager $driverManager,
        private readonly BotCommandRouter $router,
    ) {
    }

    public function handle(Request $request, string $platform): JsonResponse
    {
        $normalizedPlatform = strtolower(trim($platform));
        if (! in_array($normalizedPlatform, BotIntegration::PLATFORMS, true)) {
            return response()->json([
                'ok' => false,
                'message' => 'Unsupported bot platform.',
            ], 404);
        }

        $driver = $this->driverManager->driver($normalizedPlatform);

        $integrations = BotIntegration::query()
            ->active()
            ->forPlatform($normalizedPlatform)
            ->orderByRaw('CASE WHEN organization_id IS NULL THEN 1 ELSE 0 END, organization_id DESC')
            ->get();

        $matchedIntegration = null;
        foreach ($integrations as $integration) {
            if ($driver->verifyRequest($request, $integration)) {
                $matchedIntegration = $integration;
                break;
            }
        }

        if ($matchedIntegration === null) {
            return response()->json([
                'ok' => false,
                'message' => 'Invalid signature.',
            ], 401);
        }

        $inbound = $driver->parseInbound($request);

        if ($inbound->isPing) {
            return response()->json(['type' => 1], 200);
        }

        if ($inbound->eventType === 'webhook_ping') {
            return response()->json([
                'status' => 0,
                'status_message' => 'ok',
            ], 200);
        }

        if ($inbound->eventType === 'ignored') {
            return response()->json(['ok' => true], 200);
        }

        $replyText = $this->router->handle($matchedIntegration, $inbound);

        if ($normalizedPlatform === BotIntegration::PLATFORM_DISCORD) {
            return response()->json([
                'type' => 4,
                'data' => [
                    'content' => $replyText,
                    'flags' => 64,
                ],
            ], 200);
        }

        try {
            $driver->reply($matchedIntegration, $inbound, $replyText);
        } catch (\Throwable $e) {
            Log::warning("BotWebhookController: Failed to send {$normalizedPlatform} reply: {$e->getMessage()}");
        }

        return response()->json(['ok' => true], 200);
    }
}
