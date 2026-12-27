<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('muster_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('emergency_event_id')->constrained('emergency_events')->cascadeOnDelete();
            $table->string('subject_type', 32); // employee, visitor
            $table->unsignedBigInteger('subject_id');
            $table->string('status', 24)->default('unaccounted'); // unaccounted, accounted, missing, exempt
            $table->foreignId('accounted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accounted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(
                ['emergency_event_id', 'subject_type', 'subject_id'],
                'muster_checkins_event_subject_unique'
            );
            $table->index(['emergency_event_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('muster_checkins');
    }
};
