<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessBotWebhookCommandJob;
use App\Models\BotIntegration;
use App\Services\Bots\AdminBotNotificationService;
use App\Services\Bots\BotCommandRouter;
use App\Services\Bots\BotDriverManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        if ($normalizedPlatform === BotIntegration::PLATFORM_DISCORD) {
            $replyText = $this->router->handle($matchedIntegration, $inbound);

            if (in_array(strtolower((string) $inbound->command), ['verify', 'mute', 'unmute', 'unlink'], true)) {
                AdminBotNotificationService::invalidateSubscriptionsCache();
            }

            return response()->json([
                'type' => 4,
                'data' => [
                    'content' => $replyText,
                    'flags' => 64,
                ],
            ], 200);
        }

        ProcessBotWebhookCommandJob::dispatch(
            $matchedIntegration->id,
            $normalizedPlatform,
            ProcessBotWebhookCommandJob::serializeInbound($inbound),
        );

        return response()->json(['ok' => true], 200);
    }
}
