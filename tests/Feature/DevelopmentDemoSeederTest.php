<?php

namespace Tests\Feature;

use Database\Seeders\CompleteSystemDemoSeeder;
use Database\Seeders\DevelopmentDemoSeeder;
use Database\Seeders\DummyDataSeeder;
use Database\Seeders\EmployeeWithPictureDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DevelopmentDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $originalEnv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalEnv = (string) $this->app['env'];
    }

    protected function tearDown(): void
    {
        $this->app['env'] = $this->originalEnv;
        parent::tearDown();
    }

    public function test_development_demo_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->assertTrue(app()->isProduction());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Refusing to execute demo seeder [DevelopmentDemoSeeder] in the production environment.');

        (new DevelopmentDemoSeeder())->run();
    }

    public function test_legacy_demo_seeders_also_refuse_to_run_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->assertTrue(app()->isProduction());

        foreach ([
            DummyDataSeeder::class,
            CompleteSystemDemoSeeder::class,
            EmployeeWithPictureDemoSeeder::class,
        ] as $seederClass) {
            $threw = false;
            try {
                (new $seederClass())->run();
            } catch (RuntimeException $e) {
                $threw = true;
                $this->assertStringContainsString('production environment', $e->getMessage());
            }

            $this->assertTrue($threw, "{$seederClass} must throw RuntimeException in production.");
        }
    }

    public function test_assert_not_production_allows_non_production_environments(): void
    {
        $this->app['env'] = 'testing';
        $this->assertFalse(app()->isProduction());

        DevelopmentDemoSeeder::assertNotProduction(DevelopmentDemoSeeder::class);
        $this->assertTrue(true);
    }
}
