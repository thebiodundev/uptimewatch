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
            $table->string('current_status', 20)->default('unknown')->after('is_active');
            $table->timestamp('last_checked_at')->nullable()->after('current_status');
            $table->timestamp('next_check_at')->nullable()->after('last_checked_at');
            $table->timestamp('check_dispatched_at')->nullable()->after('next_check_at');
            $table->unsignedInteger('consecutive_failures')->default(0)->after('check_dispatched_at');
            $table->unsignedInteger('last_response_time_ms')->nullable()->after('consecutive_failures');
            $table->unsignedSmallInteger('last_http_status')->nullable()->after('last_response_time_ms');
            $table->string('last_error', 500)->nullable()->after('last_http_status');

            $table->index(['is_active', 'next_check_at'], 'monitors_active_next_check_idx');
            $table->index('current_status', 'monitors_current_status_idx');
            $table->index('last_checked_at', 'monitors_last_checked_at_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->dropIndex('monitors_active_next_check_idx');
            $table->dropIndex('monitors_current_status_idx');
            $table->dropIndex('monitors_last_checked_at_idx');

            $table->dropColumn([
                'current_status',
                'last_checked_at',
                'next_check_at',
                'check_dispatched_at',
                'consecutive_failures',
                'last_response_time_ms',
                'last_http_status',
                'last_error',
            ]);
        });
    }
};
