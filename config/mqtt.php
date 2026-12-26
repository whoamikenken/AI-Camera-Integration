<?php

return [
    'host' => env('MQTT_HOST', '127.0.0.1'),
    'port' => (int) env('MQTT_PORT', 1883),
    'timeout' => (int) env('MQTT_TIMEOUT', 10),
    'keep_alive' => (int) env('MQTT_KEEP_ALIVE', 60),
    'auth' => filter_var(env('MQTT_AUTH', false), FILTER_VALIDATE_BOOLEAN),
    'username' => env('MQTT_USERNAME', ''),
    'password' => env('MQTT_PASSWORD', ''),
    'base_topic' => env('MQTT_BASE_TOPIC', 'mqtt/face'),
    'public_broker_host' => env('MQTT_PUBLIC_HOST', env('MQTT_HOST', '127.0.0.1')),
    'tls' => [
        'enabled' => filter_var(env('MQTT_TLS', false), FILTER_VALIDATE_BOOLEAN),
        'ca_cert' => env('MQTT_TLS_CA_CERT'),
        'allow_self_signed' => filter_var(env('MQTT_TLS_ALLOW_SELF_SIGNED', false), FILTER_VALIDATE_BOOLEAN),
    ],
];
