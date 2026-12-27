<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('status_page_id')->constrained('status_pages')->cascadeOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->timestamp('scheduled_start_at');
            $table->timestamp('scheduled_end_at');
            $table->string('timezone', 64)->default('UTC');
            $table->string('status', 20)->default('scheduled');
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            $table->index(['status_page_id', 'is_public', 'status'], 'mw_page_public_status_idx');
            $table->index(['scheduled_start_at', 'scheduled_end_at'], 'mw_schedule_window_idx');
        });

        Schema::create('maintenance_window_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('maintenance_window_id')->constrained('maintenance_windows')->cascadeOnDelete();
            $table->foreignId('status_page_service_id')->constrained('status_page_services')->cascadeOnDelete();

            $table->unique(
                ['maintenance_window_id', 'status_page_service_id'],
                'mw_service_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_window_service');
        Schema::dropIfExists('maintenance_windows');
    }
};
