<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Canonical non-production demo data seeder for the Intelligent AI Camera Hub.
 *
 * Consolidates the legacy demo seeders behind a single, production-safe entry point:
 *   1. DummyDataSeeder              - Organizational structure, workforce, biometrics, leave & visitors
 *   2. CompleteSystemDemoSeeder     - Access groups, device alerts, MQTT commands, bulk campaigns,
 *                                     regularization requests, access logs, and notifications
 *   3. EmployeeWithPictureDemoSeeder - 30-day attendance history, punches, and leave data for pictured staff
 *
 * Usage (non-production environments only):
 *   php artisan db:seed --class=DevelopmentDemoSeeder
 *
 * @throws RuntimeException Always refused when app()->isProduction() is true.
 */
class DevelopmentDemoSeeder extends Seeder
{
    /**
     * Guard against accidental execution in production environments.
     *
     * @throws RuntimeException
     */
    public static function assertNotProduction(string $seederClass = self::class): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(
                sprintf(
                    'Refusing to execute demo seeder [%s] in the production environment.',
                    class_basename($seederClass)
                )
            );
        }
    }

    /**
     * Run all consolidated non-production demo seeders in deterministic order.
     *
     * @throws RuntimeException
     */
    public function run(): void
    {
        self::assertNotProduction(static::class);

        $this->command?->info('=====================================================');
        $this->command?->info('  Intelligent AI Camera Hub: Development Demo Seeder');
        $this->command?->info('=====================================================');

        $this->call([
            DummyDataSeeder::class,
            CompleteSystemDemoSeeder::class,
            EmployeeWithPictureDemoSeeder::class,
        ]);
    }
}
