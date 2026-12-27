<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->unsignedInteger('latency_threshold_ms')->default(2000)->after('timeout');
            $table->unsignedTinyInteger('latency_consecutive_threshold')->default(3)->after('latency_threshold_ms');
            $table->unsignedInteger('consecutive_slow_checks')->default(0)->after('consecutive_failures');
            $table->boolean('is_performance_degraded')->default(false)->after('consecutive_slow_checks');
            $table->timestamp('performance_alerted_at')->nullable()->after('is_performance_degraded');
        });

        Schema::table('notification_settings', function (Blueprint $table) {
            $table->boolean('adv_notify_ssl_expiry')->default(true)->after('security_notify_password_changed');
            $table->boolean('adv_notify_ssl_errors')->default(true)->after('adv_notify_ssl_expiry');
            $table->boolean('adv_notify_domain_expiry')->default(true)->after('adv_notify_ssl_errors');
            $table->boolean('adv_notify_dns_changes')->default(true)->after('adv_notify_domain_expiry');
            $table->boolean('adv_notify_slow_response')->default(true)->after('adv_notify_dns_changes');
            $table->boolean('adv_notify_content_failures')->default(true)->after('adv_notify_slow_response');
        });
    }

    public function down(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->dropColumn([
                'latency_threshold_ms',
                'latency_consecutive_threshold',
                'consecutive_slow_checks',
                'is_performance_degraded',
                'performance_alerted_at',
            ]);
        });

        Schema::table('notification_settings', function (Blueprint $table) {
            $table->dropColumn([
                'adv_notify_ssl_expiry',
                'adv_notify_ssl_errors',
                'adv_notify_domain_expiry',
                'adv_notify_dns_changes',
                'adv_notify_slow_response',
                'adv_notify_content_failures',
            ]);
        });
    }
};
