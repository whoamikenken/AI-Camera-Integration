<?php

namespace App\Http\Requests;

use App\Models\NotificationChannel;
use App\Services\ExternalNotificationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreNotificationChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:128'],
            'driver' => ['required', 'in:' . implode(',', NotificationChannel::SUPPORTED_DRIVERS)],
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
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $driver = $this->input('driver');
            $cfg = $this->input('config', []);

            if (! is_array($cfg)) {
                $cfg = [];
            }

            if ($driver === NotificationChannel::DRIVER_TELEGRAM) {
                $token = trim((string) ($cfg['bot_token'] ?? ''));
                $chatId = trim((string) ($cfg['chat_id'] ?? ''));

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
                $url = trim((string) ($cfg['webhook_url'] ?? ''));
                if ($url === '') {
                    $v->errors()->add('config.webhook_url', ucfirst((string) $driver) . ' Webhook URL is required.');
                } else {
                    $ssrfError = ExternalNotificationService::validateOutboundUrl($url);
                    if ($ssrfError !== null) {
                        $v->errors()->add('config.webhook_url', $ssrfError);
                    }
                }
            }
        });
    }
}
