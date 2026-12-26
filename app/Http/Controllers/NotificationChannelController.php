<?php

namespace App\Http\Controllers;

use App\Models\NotificationChannel;
use App\Services\ExternalNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class NotificationChannelController extends Controller
{
    public function __construct(private readonly ExternalNotificationService $externalService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $channels = NotificationChannel::query()
            ->when($request->user()?->organization_id, fn ($q, $orgId) => $q->where(function ($sub) use ($orgId) {
                $sub->where('organization_id', $orgId)->orWhereNull('organization_id');
            }))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (NotificationChannel $c) => $c->toSafeArray())
            ->values();

        return response()->json([
            'success' => true,
            'data' => $channels,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateChannel($request);
        $config = $this->buildConfig($validated['driver'], $validated['config'] ?? []);

        $channel = NotificationChannel::create([
            'organization_id' => $request->user()?->organization_id,
            'name' => $validated['name'],
            'driver' => $validated['driver'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'config' => $config,
            'categories' => $this->normalizeCategories($validated['categories'] ?? ['all']),
            'min_level' => $validated['min_level'] ?? 'info',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Notification channel created successfully.',
            'data' => $channel->toSafeArray(),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $channel = NotificationChannel::findOrFail($id);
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

        $channel->fill([
            'name' => $validated['name'] ?? $channel->name,
            'driver' => $driver,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $channel->is_active,
            'config' => $this->buildConfig($driver, $incomingConfig),
            'categories' => array_key_exists('categories', $validated)
                ? $this->normalizeCategories($validated['categories'])
                : $channel->categories,
            'min_level' => $validated['min_level'] ?? $channel->min_level,
        ]);
        $channel->save();

        return response()->json([
            'success' => true,
            'message' => 'Notification channel updated successfully.',
            'data' => $channel->toSafeArray(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $channel = NotificationChannel::findOrFail($id);
        $channel->delete();

        return response()->json([
            'success' => true,
            'message' => 'Notification channel deleted.',
        ]);
    }

    public function test(Request $request, int $id): JsonResponse
    {
        $channel = NotificationChannel::findOrFail($id);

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

        return response()->json([
            'success' => true,
            'message' => 'Test notification delivered successfully.',
            'data' => $channel->fresh()->toSafeArray(),
        ]);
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
