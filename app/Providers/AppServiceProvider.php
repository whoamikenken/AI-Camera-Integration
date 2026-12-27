<?php

namespace App\Providers;

use App\Models\Device;
use App\Models\NotificationChannel;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Policies\DevicePolicy;
use App\Policies\NotificationChannelPolicy;
use App\Policies\OvertimeRequestPolicy;
use App\Policies\PayrollRunPolicy;
use App\Policies\PayslipPolicy;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Contracts\CameraGatewayInterface::class, function ($app) {
            return config('camera.gateway_driver', 'mqtt') === 'fake'
                ? new \App\Gateways\FakeCameraGateway()
                : $app->make(\App\Gateways\MqttCameraGateway::class);
        });

        $this->app->alias(\App\Contracts\CameraGatewayInterface::class, 'camera.gateway');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Support\Facades\RateLimiter::for('api', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        \Illuminate\Support\Facades\RateLimiter::for('media', function (\Illuminate\Http\Request $request) {
            if ($request->hasValidSignature()) {
                return \Illuminate\Cache\RateLimiting\Limit::perMinute(1000)->by('media-signed:' . $request->ip());
            }

            $userId = $request->user()?->id ?? auth('sanctum')->id();
            if ($userId) {
                return \Illuminate\Cache\RateLimiting\Limit::perMinute(600)->by('media-user:' . $userId);
            }

            return \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by('media-guest:' . $request->ip());
        });

        RateLimiter::for('bot-webhooks', function (Request $request) {
            return Limit::perMinute((int) config('bots.webhook_rate_limit_per_minute', 120))
                ->by($request->route('platform', 'bot') . '|' . $request->ip());
        });

        RateLimiter::for('bot-platform-outbound', function (object $job) {
            if (config('queue.default') === 'sync' || ($job->job?->getConnectionName() === 'sync')) {
                return Limit::none();
            }

            $platform = strtolower((string) ($job->platform ?? 'telegram'));
            $subscriptionId = (int) ($job->subscriptionId ?? 0);

            return match ($platform) {
                'telegram' => [
                    Limit::perSecond(25)->by('telegram-global'),
                    Limit::perSecond(1)->by('telegram-chat:' . $subscriptionId),
                ],
                'discord' => Limit::perSecond(20)->by('discord-global'),
                'viber' => Limit::perSecond(20)->by('viber-global'),
                default => Limit::perSecond(20)->by($platform . '-global'),
            };
        });

        \App\Models\Employee::observe(\App\Observers\EmployeeObserver::class);
        \App\Models\Personnel::observe(\App\Observers\PersonnelObserver::class);
        \App\Models\SyncTask::observe(\App\Observers\SyncTaskObserver::class);
        \App\Models\Device::observe(\App\Observers\DeviceObserver::class);
        \App\Models\User::observe(\App\Observers\UserObserver::class);
        \App\Models\AccessLog::observe(\App\Observers\AccessLogObserver::class);

        Gate::policy(PayrollRun::class, PayrollRunPolicy::class);
        Gate::policy(Payslip::class, PayslipPolicy::class);
        Gate::policy(OvertimeRequest::class, OvertimeRequestPolicy::class);
        Gate::policy(Device::class, DevicePolicy::class);
        Gate::policy(NotificationChannel::class, NotificationChannelPolicy::class);

        Gate::define('viewApiDocs', function ($user = null) {
            if (config('scramble.public_docs', false) || ! app()->isProduction()) {
                return true;
            }

            return $user !== null && $user->hasRole(['super-admin', 'admin']);
        });

        Scramble::afterOpenApiGenerated(function (OpenApi $openApi) {
            $openApi->secure(
                SecurityScheme::http('bearer')
            );
        });

        if (config('app.disable_vite_hot', false)) {
            \Illuminate\Support\Facades\Vite::useHotFile(storage_path('vite.hot.nonexistent'));
        }
    }
}
