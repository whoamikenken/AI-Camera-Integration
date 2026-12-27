<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('personnel')) {
            Schema::table('personnel', function (Blueprint $table) {
                if (! Schema::hasColumn('personnel', 'biometric_consent_at')) {
                    $table->timestamp('biometric_consent_at')->nullable();
                }
                if (! Schema::hasColumn('personnel', 'biometric_consent_version')) {
                    $table->string('biometric_consent_version', 64)->nullable();
                }
            });
        }

        if (Schema::hasTable('visitors')) {
            Schema::table('visitors', function (Blueprint $table) {
                if (! Schema::hasColumn('visitors', 'biometric_consent_at')) {
                    $table->timestamp('biometric_consent_at')->nullable();
                }
                if (! Schema::hasColumn('visitors', 'biometric_consent_version')) {
                    $table->string('biometric_consent_version', 64)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('personnel')) {
            Schema::table('personnel', function (Blueprint $table) {
                $cols = array_filter(
                    ['biometric_consent_at', 'biometric_consent_version'],
                    fn (string $col) => Schema::hasColumn('personnel', $col)
                );
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('visitors')) {
            Schema::table('visitors', function (Blueprint $table) {
                $cols = array_filter(
                    ['biometric_consent_at', 'biometric_consent_version'],
                    fn (string $col) => Schema::hasColumn('visitors', $col)
                );
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
