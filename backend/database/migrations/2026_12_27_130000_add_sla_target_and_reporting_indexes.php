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
        Schema::table('monitors', function (Blueprint $table) {
            $table->decimal('sla_target_percent', 6, 3)->nullable()->after('is_active');
        });

        Schema::table('monitor_checks', function (Blueprint $table) {
            $table->index(
                ['monitor_id', 'checked_at', 'status'],
                'monitor_checks_monitor_checked_status_idx',
            );
            $table->index(
                ['monitor_id', 'checked_at', 'response_time_ms'],
                'monitor_checks_monitor_checked_rt_idx',
            );
        });

        Schema::table('incidents', function (Blueprint $table) {
            $table->index(
                ['monitor_id', 'started_at', 'resolved_at'],
                'incidents_monitor_window_idx',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->dropIndex('incidents_monitor_window_idx');
        });

        Schema::table('monitor_checks', function (Blueprint $table) {
            $table->dropIndex('monitor_checks_monitor_checked_rt_idx');
            $table->dropIndex('monitor_checks_monitor_checked_status_idx');
        });

        Schema::table('monitors', function (Blueprint $table) {
            $table->dropColumn('sla_target_percent');
        });
    }
};
