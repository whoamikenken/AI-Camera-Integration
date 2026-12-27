<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Camera Gateway Driver
    |--------------------------------------------------------------------------
    |
    | Controls which CameraGatewayInterface implementation is bound in the
    | container: "mqtt" for production hardware transport, or "fake" for
    | deterministic testing without a live broker.
    |
    */

    'gateway_driver' => env('CAMERA_GATEWAY_DRIVER', env('APP_ENV') === 'testing' ? 'fake' : 'mqtt'),

    /*
    |--------------------------------------------------------------------------
    | Synchronous Personnel Import in Request
    |--------------------------------------------------------------------------
    |
    | When enabled, POST /api/devices/{device}/import-personnel runs inline
    | unless the caller explicitly requests async mode. Production defaults
    | to false so imports always execute on the background queue.
    |
    */

    'sync_import_in_request' => (bool) env('CAMERA_SYNC_IMPORT_IN_REQUEST', env('APP_ENV') === 'testing'),

    /*
    |--------------------------------------------------------------------------
    | Preserve Telemetry Access Logs on Employee Delete
    |--------------------------------------------------------------------------
    |
    | Access logs are immutable compliance audit records by default in
    | production. Set to false only in test environments where legacy
    | cascade assertions expect telemetry cleanup.
    |
    */

    'preserve_telemetry_on_employee_delete' => (bool) env('CAMERA_PRESERVE_TELEMETRY_ON_DELETE', env('APP_ENV') !== 'testing'),

    /*
    |--------------------------------------------------------------------------
    | Bulk Fleet Dispatch Inter-Device Delay (Microseconds)
    |--------------------------------------------------------------------------
    |
    | Throttle delay between downlink MQTT commands in bulk fleet campaigns
    | to prevent broker congestion.
    |
    */

    'bulk_dispatch_delay_us' => (int) env('CAMERA_BULK_DISPATCH_DELAY_US', env('APP_ENV') === 'testing' ? 0 : 50000),

];
