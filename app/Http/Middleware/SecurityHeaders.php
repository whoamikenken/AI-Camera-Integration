<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Handle an incoming request and add defensive HTTP security headers.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');

        if ($request->isSecure() || app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $isProd = app()->environment('production');

        $scriptSrc = ["'self'", "'unsafe-inline'"];
        if (! $isProd) {
            $scriptSrc[] = "'unsafe-eval'";
            $host = $request->getHost();
            $scriptSrc[] = "http://{$host}:*";
            $scriptSrc[] = "https://{$host}:*";
            $scriptSrc[] = 'http://localhost:*';
            $scriptSrc[] = 'http://127.0.0.1:*';
            $scriptSrc[] = 'https://camera-dev.8gategames.com';
        }
        $scriptSrc[] = "'wasm-unsafe-eval'";
        $scriptSrc[] = 'https://static.cloudflareinsights.com';

        $workerSrc = ["'self'", 'blob:'];

        $styleSrc = ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'];
        if (! $isProd) {
            $host = $request->getHost();
            $styleSrc[] = "http://{$host}:*";
            $styleSrc[] = "https://{$host}:*";
            $styleSrc[] = 'http://localhost:*';
            $styleSrc[] = 'http://127.0.0.1:*';
            $styleSrc[] = 'https://camera-dev.8gategames.com';
        }

        $imgSrc = ["'self'", 'data:', 'blob:'];
        if (! $isProd) {
            $host = $request->getHost();
            $imgSrc[] = "http://{$host}:*";
            $imgSrc[] = "https://{$host}:*";
            $imgSrc[] = 'https://camera-dev.8gategames.com';
        }
        $s3Url = config('filesystems.disks.s3.url');
        if (! empty($s3Url)) {
            $imgSrc[] = $s3Url;
        }
        $s3Endpoint = config('filesystems.disks.s3.endpoint');
        if (! empty($s3Endpoint)) {
            $imgSrc[] = $s3Endpoint;
        }

        $fontSrc = ["'self'", 'data:', 'https://fonts.gstatic.com'];

        $connectSrc = [
            "'self'",
            'https://cloudflareinsights.com',
            'wss://ai-camera.philyra.cloud',
            'https://ai-camera.philyra.cloud',
            'ws://ai-camera.philyra.cloud',
            'http://ai-camera.philyra.cloud',
            'wss://ai-camera-api.philyra.cloud',
            'https://ai-camera-api.philyra.cloud',
            'ws://ai-camera-api.philyra.cloud',
            'http://ai-camera-api.philyra.cloud',
            'wss://*.philyra.cloud',
            'https://*.philyra.cloud',
            'ws://*.philyra.cloud',
            'http://*.philyra.cloud',
        ];
        $hosts = array_values(array_filter(array_unique([
            config('broadcasting.connections.reverb.options.host'),
            config('broadcasting.connections.reverb.options.public_host'),
            $request->getHost(),
        ]), static fn ($h) => is_string($h) && trim($h) !== ''));

        $ports = array_values(array_filter(array_unique([
            config('broadcasting.connections.reverb.options.port'),
            config('broadcasting.connections.reverb.options.public_port', 8080),
        ]), static fn ($p) => $p !== null && $p !== '' && (int) $p > 0));

        foreach ($hosts as $host) {
            $host = trim($host);
            $connectSrc[] = "ws://{$host}";
            $connectSrc[] = "wss://{$host}";

            foreach ($ports as $port) {
                $portInt = (int) $port;
                $connectSrc[] = "ws://{$host}:{$portInt}";
                $connectSrc[] = "wss://{$host}:{$portInt}";
            }
        }

        if (! $request->is('api/*') && ! $request->expectsJson()) {
            foreach ($this->getRegisteredDeviceOrigins() as $origin) {
                $connectSrc[] = $origin;
            }
        }

        if (! $isProd) {
            $host = $request->getHost();
            $connectSrc[] = 'ws://localhost:*';
            $connectSrc[] = 'wss://localhost:*';
            $connectSrc[] = 'ws://127.0.0.1:*';
            $connectSrc[] = 'wss://camera-dev.8gategames.com';
            $connectSrc[] = 'https://camera-dev.8gategames.com';
            $connectSrc[] = "http://{$host}:*";
            $connectSrc[] = "https://{$host}:*";
            $connectSrc[] = "ws://{$host}:*";
            $connectSrc[] = "wss://{$host}:*";
        }

        $mediaSrc = [
            "'self'",
            'blob:',
            'data:',
            'https://ai-camera.philyra.cloud',
            'https://ai-camera-api.philyra.cloud',
            'https://*.philyra.cloud',
        ];

        $cspDirectives = [
            "default-src 'self'",
            'script-src '.implode(' ', array_unique($scriptSrc)),
            'worker-src '.implode(' ', array_unique($workerSrc)),
            'style-src '.implode(' ', array_unique($styleSrc)),
            'img-src '.implode(' ', array_unique($imgSrc)),
            'font-src '.implode(' ', array_unique($fontSrc)),
            'media-src '.implode(' ', array_unique($mediaSrc)),
            'connect-src '.implode(' ', array_unique($connectSrc)),
            "frame-ancestors 'none'",
        ];

        $csp = implode('; ', $cspDirectives).';';

        $response->headers->set('Content-Security-Policy', $csp);

        return $response;
    }

    /**
     * Dynamically collect registered active Device ws/wss origins for CSP connect-src
     * without ever introducing bare 'ws:' or 'wss:' wildcards.
     *
     * @return array<int, string>
     */
    protected function getRegisteredDeviceOrigins(): array
    {
        try {
            return Cache::remember('csp_active_device_origins', 30, function (): array {
                if (! Schema::hasTable('devices')) {
                    return [];
                }

                $origins = [];
                $devices = Device::where('is_active', true)->get(['ip_address', 'port', 'scheme']);

                foreach ($devices as $device) {
                    $raw = trim((string) $device->ip_address);
                    if ($raw === '') {
                        continue;
                    }

                    $cleaned = preg_replace('#^(https?|wss?)://#i', '', rtrim($raw, '/'));
                    $authority = explode('/', (string) $cleaned, 2)[0];
                    if ($authority === '' || preg_match('/[\s;]/', $authority)) {
                        continue;
                    }

                    $host = '';
                    $inlinePort = 0;

                    if (str_starts_with($authority, '[')) {
                        $closePos = strpos($authority, ']');
                        if ($closePos === false) {
                            continue;
                        }

                        $innerHost = substr($authority, 1, $closePos - 1);
                        if ($innerHost === '' || filter_var($innerHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                            continue;
                        }

                        $afterBracket = substr($authority, $closePos + 1);
                        if ($afterBracket !== '') {
                            if (! preg_match('/^:(\d+)$/', $afterBracket, $portMatch)) {
                                continue;
                            }
                            $inlinePort = (int) $portMatch[1];
                        }

                        $host = "[{$innerHost}]";
                    } elseif (filter_var($authority, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                        $host = "[{$authority}]";
                    } else {
                        $parts = explode(':', $authority, 2);
                        $host = $parts[0];
                        if ($host === '' || str_contains($host, '[') || str_contains($host, ']')) {
                            continue;
                        }
                        if (isset($parts[1]) && $parts[1] !== '') {
                            if (! ctype_digit($parts[1])) {
                                continue;
                            }
                            $inlinePort = (int) $parts[1];
                        }
                    }

                    $origins[] = "ws://{$host}";
                    $origins[] = "wss://{$host}";

                    $ports = [];
                    $devicePort = (int) ($device->port ?? 0);
                    if ($devicePort > 0 && $devicePort <= 65535) {
                        $ports[] = $devicePort;
                    }
                    if ($inlinePort > 0 && $inlinePort <= 65535) {
                        $ports[] = $inlinePort;
                    }

                    foreach (array_unique($ports) as $port) {
                        $origins[] = "ws://{$host}:{$port}";
                        $origins[] = "wss://{$host}:{$port}";
                    }
                }

                return array_values(array_unique($origins));
            });
        } catch (\Throwable) {
            return [];
        }
    }
}
