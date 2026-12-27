<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->nullable()->constrained('monitors')->nullOnDelete();
            $table->foreignId('incident_id')->nullable()->constrained('incidents')->nullOnDelete();
            $table->string('channel', 20);
            $table->string('event_type', 32);
            $table->string('idempotency_key', 120)->nullable()->unique('notification_logs_idempotency_unique');
            $table->string('recipient', 255);
            $table->string('subject', 255)->nullable();
            $table->text('message');
            $table->string('status', 20)->default('pending');
            $table->text('provider_response')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'notification_logs_status_created_idx');
            $table->index(['channel', 'status'], 'notification_logs_channel_status_idx');
            $table->index(['event_type', 'created_at'], 'notification_logs_event_created_idx');
            $table->index(['monitor_id', 'created_at'], 'notification_logs_monitor_created_idx');
            $table->index('incident_id', 'notification_logs_incident_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
