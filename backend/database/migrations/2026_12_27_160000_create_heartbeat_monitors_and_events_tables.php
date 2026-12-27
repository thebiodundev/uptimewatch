<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('heartbeat_monitors', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 32)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->char('token_hash', 64)->unique();
            $table->string('token_prefix', 16);
            $table->unsignedInteger('expected_interval_minutes')->default(60);
            $table->unsignedInteger('grace_period_minutes')->default(5);
            $table->boolean('is_active')->default(true);
            $table->string('current_status', 20)->default('pending');
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamp('next_expected_at')->nullable();
            $table->timestamp('last_incident_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'current_status', 'next_expected_at'], 'hb_monitors_overdue_idx');
            $table->index(['is_active', 'current_status'], 'hb_monitors_status_idx');
        });

        Schema::create('heartbeat_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('heartbeat_monitor_id')->constrained('heartbeat_monitors')->cascadeOnDelete();
            $table->timestamp('received_at');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['heartbeat_monitor_id', 'received_at'], 'hb_events_monitor_received_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('heartbeat_events');
        Schema::dropIfExists('heartbeat_monitors');
    }
};
