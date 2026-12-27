<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->unsignedBigInteger('monitor_id')->nullable()->change();
            $table->foreignId('heartbeat_monitor_id')
                ->nullable()
                ->after('monitor_id')
                ->constrained('heartbeat_monitors')
                ->cascadeOnDelete();
            $table->string('source_type', 20)->default('website')->after('heartbeat_monitor_id');

            $table->index(['heartbeat_monitor_id', 'status'], 'incidents_hb_status_idx');
            $table->index(['source_type', 'started_at'], 'incidents_source_started_idx');
        });

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->foreignId('heartbeat_monitor_id')
                ->nullable()
                ->after('monitor_id')
                ->constrained('heartbeat_monitors')
                ->nullOnDelete();

            $table->index(['heartbeat_monitor_id', 'created_at'], 'notif_logs_hb_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropIndex('notif_logs_hb_created_idx');
            $table->dropConstrainedForeignId('heartbeat_monitor_id');
        });

        Schema::table('incidents', function (Blueprint $table) {
            $table->dropIndex('incidents_source_started_idx');
            $table->dropIndex('incidents_hb_status_idx');
            $table->dropConstrainedForeignId('heartbeat_monitor_id');
            $table->dropColumn('source_type');
        });
    }
};
