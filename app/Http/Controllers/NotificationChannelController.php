<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreNotificationChannelRequest;
use App\Http\Responses\ApiResponse;
use App\Models\NotificationChannel;
use App\Models\NotificationChannelDelivery;
use App\Services\ExternalNotificationService;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class NotificationChannelController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(private readonly ExternalNotificationService $externalService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = NotificationChannel::query()
            ->orderByDesc('is_active')
            ->orderBy('name');

        $this->scopeQueryToTenantOrGlobal($query, $request);

        $channels = $query->get()
            ->map(fn (NotificationChannel $c) => $c->toSafeArray())
            ->values();

        return ApiResponse::success($channels);
    }

    public function store(StoreNotificationChannelRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $config = $this->buildConfig($validated['driver'], $validated['config'] ?? []);

        $plainSigningSecret = null;
        if (! empty($validated['signing_secret'])) {
            $plainSigningSecret = trim((string) $validated['signing_secret']);
        } elseif ($validated['driver'] === NotificationChannel::DRIVER_WEBHOOK) {
            $plainSigningSecret = NotificationChannel::generateSigningSecret();
        }

        $channel = NotificationChannel::create([
            'organization_id' => $this->resolveTenantOrganizationId($request),
            'name' => $validated['name'],
            'driver' => $validated['driver'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'config' => $config,
            'signing_secret' => $plainSigningSecret,
            'categories' => $this->normalizeCategories($validated['categories'] ?? ['all']),
            'min_level' => $validated['min_level'] ?? 'info',
            'consecutive_failures' => 0,
        ]);

        if ($plainSigningSecret === null) {
            return ApiResponse::created($channel->toSafeArray(), 'Notification channel created successfully.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Notification channel created successfully.',
            'data' => $channel->toSafeArray(),
            'signing_secret' => $plainSigningSecret,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $channel = $this->findAuthorizedChannel($request, $id);
        $validated = $this->validateChannel($request, $channel);

        $existingConfig = is_array($channel->config) ? $channel->config : [];
        $driver = $validated['driver'] ?? $channel->driver;
        $incomingConfig = $validated['config'] ?? [];

        // Preserve existing secrets if omitted during edit on the same driver
        if ($driver === $channel->driver) {
            if (empty($incomingConfig['webhook_url']) && ! empty($existingConfig['webhook_url'])) {
                $incomingConfig['webhook_url'] = $existingConfig['webhook_url'];
            }
            if (empty($incomingConfig['bot_token']) && ! empty($existingConfig['bot_token'])) {
                $incomingConfig['bot_token'] = $existingConfig['bot_token'];
            }
        }

        $wasActive = (bool) $channel->is_active;
        $nextActive = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $wasActive;

        $attributes = [
            'name' => $validated['name'] ?? $channel->name,
            'driver' => $driver,
            'is_active' => $nextActive,
            'config' => $this->buildConfig($driver, $incomingConfig),
            'categories' => array_key_exists('categories', $validated)
                ? $this->normalizeCategories($validated['categories'])
                : $channel->categories,
            'min_level' => $validated['min_level'] ?? $channel->min_level,
        ];

        // Re-enabling a paused/circuit-broken channel resets consecutive failures
        if (! $wasActive && $nextActive) {
            $attributes['consecutive_failures'] = 0;
        }

        $channel->fill($attributes);
        $channel->save();

        return ApiResponse::success($channel->toSafeArray(), 'Notification channel updated successfully.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $channel = $this->findAuthorizedChannel($request, $id, 'delete');
        $channel->delete();

        return ApiResponse::message('Notification channel deleted.');
    }

    public function test(Request $request, int $id): JsonResponse
    {
        $channel = $this->findAuthorizedChannel($request, $id, 'test');

        $result = $this->externalService->sendToChannel($channel, [
            'title' => 'Test Admin Alert — Intelligent AI Camera Hub',
            'message' => 'This is a live test notification confirming your ' . ucfirst($channel->driver) . ' integration is working properly.',
            'level' => 'info',
            'category' => 'system',
            'meta' => [
                'channel_name' => $channel->name,
                'triggered_by' => $request->user()?->name ?? 'Admin',
            ],
            'timestamp' => now()->toISOString(),
        ]);

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Failed to deliver test notification.',
                'data' => $channel->fresh()->toSafeArray(),
            ], 422);
        }

        return ApiResponse::success($channel->fresh()->toSafeArray(), 'Test notification delivered successfully.');
    }

    public function deliveries(Request $request, int $id): JsonResponse
    {
        $channel = $this->findAuthorizedChannel($request, $id, 'view');
        $perPage = min(max((int) $request->input('per_page', 25), 1), 100);

        $paginator = $channel->deliveries()
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'channel' => $channel->toSafeArray(),
        ]);
    }

    public function replayDelivery(Request $request, int $id, int $deliveryId): JsonResponse
    {
        $channel = $this->findAuthorizedChannel($request, $id);
        $original = $channel->deliveries()->whereKey($deliveryId)->firstOrFail();

        $payload = is_array($original->payload) ? $original->payload : [];
        $result = $this->externalService->sendToChannel($channel, $payload);

        $replayed = $result['delivery_id']
            ? NotificationChannelDelivery::find($result['delivery_id'])
            : null;

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['error'] ?? 'Failed to replay webhook delivery.',
                'data' => $replayed,
                'channel' => $channel->fresh()->toSafeArray(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Webhook delivery replayed successfully.',
            'data' => $replayed,
            'channel' => $channel->fresh()->toSafeArray(),
        ]);
    }

    public function rotateSecret(Request $request, int $id): JsonResponse
    {
        $channel = $this->findAuthorizedChannel($request, $id);
        $newSecret = NotificationChannel::generateSigningSecret();

        $channel->forceFill([
            'signing_secret' => $newSecret,
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Webhook signing secret rotated. Copy and store it now; it will not be shown again.',
            'signing_secret' => $newSecret,
            'data' => $channel->fresh()->toSafeArray(),
        ]);
    }

    private function findAuthorizedChannel(Request $request, int $id, string $ability = 'update'): NotificationChannel
    {
        $channel = NotificationChannel::findOrFail($id);
        $user = $request->user();

        $allowed = $user
            ? Gate::forUser($user)->allows($ability, $channel)
            : $this->canAccessTenantOrg($request, $channel->organization_id, false);

        if (! $allowed) {
            abort(403, 'Forbidden: you do not have access to this notification channel.');
        }

        return $channel;
    }

    private function validateChannel(Request $request, ?NotificationChannel $existing = null): array
    {
        $data = $request->all();
        $driver = $data['driver'] ?? $existing?->driver;
        $sameDriverEdit = $existing !== null && $driver === $existing->driver;
        $existingCfg = is_array($existing?->config) ? $existing->config : [];

        $rules = [
            'name' => [$existing ? 'sometimes' : 'required', 'string', 'max:128'],
            'driver' => [$existing ? 'sometimes' : 'required', 'in:' . implode(',', NotificationChannel::SUPPORTED_DRIVERS)],
            'is_active' => ['sometimes', 'boolean'],
            'signing_secret' => ['nullable', 'string', 'min:16', 'max:255'],
            'categories' => ['sometimes', 'array'],
            'categories.*' => ['string', 'max:40'],
            'min_level' => ['sometimes', 'in:info,warning,error,critical'],
            'config' => ['sometimes', 'array'],
            'config.webhook_url' => ['nullable', 'url', 'max:1000'],
            'config.bot_token' => ['nullable', 'string', 'max:255'],
            'config.chat_id' => ['nullable', 'string', 'max:128'],
            'config.thread_id' => ['nullable', 'string', 'max:64'],
            'config.username' => ['nullable', 'string', 'max:80'],
        ];

        $validator = Validator::make($data, $rules);

        $validator->after(function ($v) use ($driver, $data, $sameDriverEdit, $existingCfg) {
            $cfg = $data['config'] ?? [];

            if ($driver === NotificationChannel::DRIVER_TELEGRAM) {
                $token = trim((string) ($cfg['bot_token'] ?? ($sameDriverEdit ? ($existingCfg['bot_token'] ?? '') : '')));
                $chatId = trim((string) ($cfg['chat_id'] ?? ($sameDriverEdit ? ($existingCfg['chat_id'] ?? '') : '')));

                if ($token === '') {
                    $v->errors()->add('config.bot_token', 'Telegram Bot Token is required (create one via @BotFather).');
                }
                if ($chatId === '') {
                    $v->errors()->add('config.chat_id', 'Telegram Chat ID is required (user, group, or channel ID).');
                }
            } elseif (in_array($driver, [
                NotificationChannel::DRIVER_DISCORD,
                NotificationChannel::DRIVER_SLACK,
                NotificationChannel::DRIVER_TEAMS,
                NotificationChannel::DRIVER_WEBHOOK,
            ], true)) {
                $url = trim((string) ($cfg['webhook_url'] ?? ($sameDriverEdit ? ($existingCfg['webhook_url'] ?? '') : '')));
                if ($url === '') {
                    $v->errors()->add('config.webhook_url', ucfirst($driver) . ' Webhook URL is required.');
                } else {
                    $ssrfError = ExternalNotificationService::validateOutboundUrl($url);
                    if ($ssrfError !== null) {
                        $v->errors()->add('config.webhook_url', $ssrfError);
                    }
                }
            }
        });

        return $validator->validate();
    }

    private function buildConfig(string $driver, array $cfg): array
    {
        if ($driver === NotificationChannel::DRIVER_TELEGRAM) {
            return array_filter([
                'bot_token' => trim((string) ($cfg['bot_token'] ?? '')),
                'chat_id' => trim((string) ($cfg['chat_id'] ?? '')),
                'thread_id' => isset($cfg['thread_id']) && trim((string) $cfg['thread_id']) !== ''
                    ? trim((string) $cfg['thread_id'])
                    : null,
            ], fn ($v) => $v !== null);
        }

        return array_filter([
            'webhook_url' => trim((string) ($cfg['webhook_url'] ?? '')),
            'username' => isset($cfg['username']) && trim((string) $cfg['username']) !== ''
                ? trim((string) $cfg['username'])
                : null,
        ], fn ($v) => $v !== null);
    }

    private function normalizeCategories(array $categories): array
    {
        $clean = array_values(array_unique(array_filter(array_map('strtolower', $categories))));

        return empty($clean) ? ['all'] : $clean;
    }
}
