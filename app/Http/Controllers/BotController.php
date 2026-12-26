<?php

namespace App\Http\Controllers;

use App\Models\BotIntegration;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\AuditService;
use App\Services\Bots\AlertPayload;
use App\Services\Bots\BotDriverManager;
use App\Services\Bots\BotVerificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BotController extends Controller
{
    public function __construct(
        private readonly BotVerificationService $verificationService,
        private readonly BotDriverManager $driverManager
    ) {
    }

    public function integrations(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isSuperAdmin = $user->hasRole('super-admin');
        $scope = $request->query('scope');
        $requestedOrgParam = $request->query('organization_id');

        if ($scope === 'global') {
            if (! $isSuperAdmin) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Only super-admins can inspect global bot integrations.',
                ], 403);
            }

            $rows = [];
            foreach (BotIntegration::PLATFORMS as $platform) {
                $integration = BotIntegration::query()
                    ->forPlatform($platform)
                    ->whereNull('organization_id')
                    ->first();

                $rows[] = $integration
                    ? $integration->toSafeArray()
                    : BotIntegration::safePlaceholder($platform, null);
            }

            return response()->json([
                'success' => true,
                'data' => $rows,
            ]);
        }

        $targetOrgId = $user->organization_id;
        if ($requestedOrgParam !== null && $requestedOrgParam !== '') {
            $requestedOrgId = (int) $requestedOrgParam;
            if (! $isSuperAdmin && ($user->organization_id === null || $requestedOrgId !== (int) $user->organization_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Cannot access another organization bot integration.',
                ], 403);
            }
            $targetOrgId = $requestedOrgId;
        }

        $rows = [];
        foreach (BotIntegration::PLATFORMS as $platform) {
            $integration = null;
            if ($targetOrgId !== null) {
                $integration = BotIntegration::query()
                    ->forPlatform($platform)
                    ->where('organization_id', $targetOrgId)
                    ->first();
            }

            if ($integration === null) {
                $integration = BotIntegration::query()
                    ->forPlatform($platform)
                    ->whereNull('organization_id')
                    ->first();
            }

            $rows[] = $integration
                ? $integration->toSafeArray()
                : BotIntegration::safePlaceholder($platform, $targetOrgId);
        }

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }

    public function updateIntegration(Request $request, string $platform): JsonResponse
    {
        $normalizedPlatform = strtolower(trim($platform));
        if (! in_array($normalizedPlatform, BotIntegration::PLATFORMS, true)) {
            return response()->json([
                'success' => false,
                'message' => "Unsupported bot platform: {$platform}.",
            ], 422);
        }

        $validated = $request->validate([
            'organization_id' => ['sometimes', 'nullable', 'integer', 'exists:organizations,id'],
            'is_active' => ['sometimes', 'boolean'],
            'bot_username' => ['sometimes', 'nullable', 'string', 'max:128'],
            'credentials' => ['sometimes', 'array'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $isSuperAdmin = $user->hasRole('super-admin');

        $targetOrgId = $request->exists('organization_id')
            ? ($validated['organization_id'] !== null ? (int) $validated['organization_id'] : null)
            : $user->organization_id;

        if (! $isSuperAdmin && ($targetOrgId === null || $user->organization_id === null || $targetOrgId !== (int) $user->organization_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Only super-admins may modify global or other organizations\' bot integrations.',
            ], 403);
        }

        $query = BotIntegration::query()->forPlatform($normalizedPlatform);
        $integration = $targetOrgId === null
            ? $query->whereNull('organization_id')->first()
            : $query->where('organization_id', $targetOrgId)->first();

        $oldSafe = $integration?->toSafeArray();

        $existingCreds = is_array($integration?->credentials) ? $integration->credentials : [];
        $incomingCreds = $validated['credentials'] ?? [];
        $mergedCreds = $this->mergeCredentials($normalizedPlatform, $existingCreds, $incomingCreds);

        $isActive = array_key_exists('is_active', $validated)
            ? (bool) $validated['is_active']
            : (bool) ($integration?->is_active ?? false);

        $botUsername = array_key_exists('bot_username', $validated)
            ? (trim((string) ($validated['bot_username'] ?? '')) ?: null)
            : $integration?->bot_username;

        $candidate = $integration ?? new BotIntegration([
            'organization_id' => $targetOrgId,
            'platform' => $normalizedPlatform,
        ]);

        $candidate->fill([
            'is_active' => $isActive,
            'credentials' => $mergedCreds,
            'bot_username' => $botUsername,
        ]);

        if ($isActive && ! $candidate->hasRequiredCredentials()) {
            return response()->json([
                'success' => false,
                'message' => 'Required bot credentials must be configured before enabling this platform.',
                'errors' => [
                    'is_active' => ['Required credentials are missing or platform is disabled.'],
                ],
            ], 422);
        }

        $candidate->save();

        AuditService::log(
            'bot.integration_updated',
            $candidate,
            "Updated {$normalizedPlatform} bot integration",
            oldValues: $oldSafe,
            newValues: $candidate->toSafeArray(),
            orgId: $targetOrgId
        );

        return response()->json([
            'success' => true,
            'message' => ucfirst($normalizedPlatform) . ' bot integration saved.',
            'data' => $candidate->toSafeArray(),
        ]);
    }

    public function registerWebhook(Request $request, string $platform): JsonResponse
    {
        $normalizedPlatform = strtolower(trim($platform));
        if (! in_array($normalizedPlatform, BotIntegration::PLATFORMS, true)) {
            return response()->json([
                'success' => false,
                'message' => "Unsupported bot platform: {$platform}.",
            ], 422);
        }

        /** @var User $user */
        $user = $request->user();
        $isSuperAdmin = $user->hasRole('super-admin');
        $scope = $request->query('scope', $request->input('scope'));
        $requestedOrgId = $request->query('organization_id', $request->input('organization_id'));

        if ($scope === 'global') {
            if (! $isSuperAdmin) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized.',
                ], 403);
            }
            $integration = BotIntegration::query()
                ->forPlatform($normalizedPlatform)
                ->whereNull('organization_id')
                ->first();
            $orgContext = null;
        } else {
            $orgContext = ($requestedOrgId !== null && $requestedOrgId !== '')
                ? (int) $requestedOrgId
                : $user->organization_id;

            if (! $isSuperAdmin && ($orgContext === null || $user->organization_id === null || $orgContext !== (int) $user->organization_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized.',
                ], 403);
            }

            $integration = $orgContext !== null
                ? BotIntegration::query()->forPlatform($normalizedPlatform)->where('organization_id', $orgContext)->first()
                : null;

            if ($integration === null) {
                $integration = BotIntegration::query()->forPlatform($normalizedPlatform)->whereNull('organization_id')->first();
            }
        }

        if ($integration === null || ! $integration->hasRequiredCredentials()) {
            return response()->json([
                'success' => false,
                'message' => 'Bot credentials must be saved before registering the webhook.',
                'data' => $integration
                    ? $integration->toSafeArray()
                    : BotIntegration::safePlaceholder($normalizedPlatform, $orgContext),
            ], 422);
        }

        try {
            $this->driverManager->driver($normalizedPlatform)->registerWebhook($integration);
        } catch (\Throwable $e) {
            $integration->forceFill([
                'last_webhook_error' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'data' => $integration->fresh()->toSafeArray(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => ucfirst($normalizedPlatform) . ' webhook registered successfully.',
            'data' => $integration->fresh()->toSafeArray(),
        ]);
    }

    public function issueVerificationCode(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $this->verificationService->isEligibleUser($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. An eligible admin role is required to link a bot account.',
            ], 403);
        }

        $validated = $request->validate([
            'platform' => ['required', 'string', 'in:' . implode(',', config('bots.platforms', BotIntegration::PLATFORMS))],
        ]);

        $issued = $this->verificationService->issueCode(
            $user,
            $validated['platform'],
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'data' => $issued,
        ], 201);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canViewAll = $user->hasPermission(['settings.view', 'settings.manage']);

        if (! $canViewAll && ! $this->verificationService->isEligibleUser($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        $query = UserBotSubscription::query()
            ->with('user.roles')
            ->orderByDesc('verified_at');

        if (! $canViewAll) {
            $query->where('user_id', $user->id);
        } elseif (! $user->hasRole('super-admin')) {
            if ($user->organization_id !== null) {
                $orgId = $user->organization_id;
                $query->where(function ($outer) use ($user, $orgId) {
                    $outer->where('user_id', $user->id)
                        ->orWhereHas('user', fn ($q) => $q->where('organization_id', $orgId));
                });
            } else {
                $query->where(function ($outer) use ($user) {
                    $outer->where('user_id', $user->id)
                        ->orWhereHas('user', fn ($q) => $q->whereNull('organization_id'));
                });
            }
        }

        if ($request->filled('status')) {
            $query->where('status', strtolower((string) $request->query('status')));
        }

        if ($request->filled('platform')) {
            $query->where('platform', strtolower((string) $request->query('platform')));
        }

        $data = $query->get()
            ->map(fn (UserBotSubscription $sub) => $sub->toSafeArray())
            ->values();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function updateSubscription(Request $request, int $id): JsonResponse
    {
        $subscription = UserBotSubscription::with('user.roles')->findOrFail($id);

        /** @var User $user */
        $user = $request->user();
        if (! $this->canManageSubscription($user, $subscription)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        $validated = $request->validate([
            'categories' => ['sometimes', 'array'],
            'categories.*' => ['string', 'max:40'],
            'min_level' => ['sometimes', 'string', 'in:info,warning,error,critical'],
            'muted_until' => ['sometimes', 'nullable', 'date'],
            'mute_hours' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:720'],
            'status' => ['sometimes', 'string', 'in:active,revoked'],
        ]);

        if (array_key_exists('status', $validated)) {
            if ($validated['status'] === UserBotSubscription::STATUS_ACTIVE && ! $subscription->isActive()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Revoked subscriptions cannot be reactivated via PATCH. Re-verify via the bot.',
                ], 422);
            }

            if ($validated['status'] === UserBotSubscription::STATUS_REVOKED) {
                $reason = $subscription->user_id === $user->id
                    ? UserBotSubscription::REVOKED_USER_UNLINKED
                    : UserBotSubscription::REVOKED_ADMIN_REVOKED;

                $this->verificationService->revokeSubscription($subscription, $reason, sendNotice: false);
            }
        }

        $updates = [];

        if (array_key_exists('categories', $validated)) {
            $clean = array_values(array_unique(array_filter(array_map(
                fn ($item) => strtolower(trim((string) $item)),
                $validated['categories']
            ))));
            $updates['categories'] = empty($clean) ? ['all'] : $clean;
        }

        if (array_key_exists('min_level', $validated)) {
            $updates['min_level'] = strtolower($validated['min_level']);
        }

        if (array_key_exists('mute_hours', $validated) && $validated['mute_hours'] !== null) {
            $updates['muted_until'] = now()->addHours((int) $validated['mute_hours']);
        } elseif (array_key_exists('muted_until', $validated)) {
            $updates['muted_until'] = $validated['muted_until'] !== null
                ? Carbon::parse($validated['muted_until'])
                : null;
        }

        if (! empty($updates)) {
            $subscription->forceFill($updates)->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Bot subscription updated.',
            'data' => $subscription->fresh('user.roles')->toSafeArray(),
        ]);
    }

    public function destroySubscription(Request $request, int $id): JsonResponse
    {
        $subscription = UserBotSubscription::with('user.roles')->findOrFail($id);

        /** @var User $user */
        $user = $request->user();
        if (! $this->canManageSubscription($user, $subscription)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        $reason = $subscription->user_id === $user->id
            ? UserBotSubscription::REVOKED_USER_UNLINKED
            : UserBotSubscription::REVOKED_ADMIN_REVOKED;

        $this->verificationService->revokeSubscription($subscription, $reason, sendNotice: false);

        return response()->json([
            'success' => true,
            'message' => 'Bot subscription revoked.',
            'data' => $subscription->fresh('user.roles')->toSafeArray(),
        ]);
    }

    public function testSubscription(Request $request, int $id): JsonResponse
    {
        $subscription = UserBotSubscription::with('user.roles')->findOrFail($id);

        /** @var User $user */
        $user = $request->user();
        if (! $this->canManageSubscription($user, $subscription)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        if (! $subscription->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Subscription is revoked and cannot receive test alerts.',
                'data' => $subscription->toSafeArray(),
            ], 422);
        }

        if (! $subscription->user || ! $this->verificationService->isEligibleUser($subscription->user)) {
            return response()->json([
                'success' => false,
                'message' => 'Subscriber account is inactive or lacks an eligible role.',
                'data' => $subscription->toSafeArray(),
            ], 422);
        }

        $integration = BotIntegration::resolveForOrganization(
            $subscription->user->organization_id,
            $subscription->platform
        );

        if ($integration === null || ! $integration->hasRequiredCredentials()) {
            return response()->json([
                'success' => false,
                'message' => 'No active configured bot integration found for ' . $subscription->platform . '.',
                'data' => $subscription->toSafeArray(),
            ], 422);
        }

        $payload = new AlertPayload(
            title: 'Test Admin Bot Alert — Intelligent AI Camera Hub',
            message: 'This is a live test DM confirming your verified ' . ucfirst($subscription->platform) . ' subscription is working.',
            level: 'info',
            category: 'system',
            hubUrl: rtrim((string) config('bots.public_base_url', 'http://localhost:8000'), '/') . '/#settings',
            meta: ['triggered_by' => $user->name],
        );

        $result = $this->driverManager->driver($subscription->platform)->sendDirect(
            $integration,
            $subscription,
            $payload
        );

        $updates = [
            'last_delivery_status' => $result->ok ? 'sent' : 'failed',
            'last_delivery_error' => $result->ok ? null : mb_substr((string) ($result->error ?? 'Delivery failed'), 0, 1000),
        ];

        if ($result->resolvedChatId && $subscription->platform_chat_id !== $result->resolvedChatId) {
            $updates['platform_chat_id'] = $result->resolvedChatId;
        }

        if ($result->ok) {
            $updates['last_notified_at'] = now();
        }

        $subscription->forceFill($updates)->save();

        if ($result->blockedBot) {
            $this->verificationService->revokeSubscription(
                $subscription,
                UserBotSubscription::REVOKED_BLOCKED_BOT,
                sendNotice: false
            );
        }

        if (! $result->ok) {
            return response()->json([
                'success' => false,
                'message' => $result->error ?? 'Failed to deliver test DM.',
                'data' => $subscription->fresh('user.roles')->toSafeArray(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Test DM delivered successfully.',
            'data' => $subscription->fresh('user.roles')->toSafeArray(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $incoming
     * @return array<string, string>
     */
    private function mergeCredentials(string $platform, array $existing, array $incoming): array
    {
        $allowedKeys = match ($platform) {
            BotIntegration::PLATFORM_TELEGRAM => ['bot_token', 'webhook_secret'],
            BotIntegration::PLATFORM_DISCORD => ['application_id', 'public_key', 'bot_token'],
            BotIntegration::PLATFORM_VIBER => ['auth_token'],
            default => [],
        };

        $merged = [];
        foreach ($allowedKeys as $key) {
            $newVal = $incoming[$key] ?? null;
            if (is_string($newVal) && trim($newVal) !== '') {
                $merged[$key] = trim($newVal);
            } elseif (isset($existing[$key]) && is_string($existing[$key]) && trim($existing[$key]) !== '') {
                $merged[$key] = trim($existing[$key]);
            }
        }

        return $merged;
    }

    private function canManageSubscription(User $user, UserBotSubscription $subscription): bool
    {
        if ($subscription->user_id === $user->id) {
            return true;
        }

        if (! $user->hasPermission('settings.manage')) {
            return false;
        }

        if ($user->hasRole('super-admin')) {
            return true;
        }

        return $user->organization_id !== null
            && $subscription->user?->organization_id === $user->organization_id;
    }
}
