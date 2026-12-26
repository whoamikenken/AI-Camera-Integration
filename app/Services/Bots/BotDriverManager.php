<?php

namespace App\Services\Bots;

use InvalidArgumentException;

class BotDriverManager
{
    public function driver(string $platform): BotPlatformDriver
    {
        $normalized = strtolower(trim($platform));
        $driverClass = config("bots.drivers.{$normalized}");

        if (! is_string($driverClass) || $driverClass === '' || (! class_exists($driverClass) && ! app()->bound($driverClass))) {
            throw new InvalidArgumentException("Unsupported bot platform driver: {$platform}");
        }

        $instance = app()->make($driverClass);

        if (! $instance instanceof BotPlatformDriver) {
            throw new InvalidArgumentException("Configured driver for [{$platform}] must implement BotPlatformDriver.");
        }

        return $instance;
    }
}
