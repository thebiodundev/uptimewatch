<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('mfa_secret')->nullable()->after('remember_token');
            $table->text('mfa_pending_secret')->nullable()->after('mfa_secret');
            $table->timestamp('mfa_confirmed_at')->nullable()->after('mfa_pending_secret');
            $table->unsignedBigInteger('mfa_last_used_window')->nullable()->after('mfa_confirmed_at');
        });

        Schema::table('notification_settings', function (Blueprint $table) {
            $table->boolean('security_notify_new_device')->default(true)->after('notify_on_recovery');
            $table->boolean('security_notify_failed_logins')->default(true)->after('security_notify_new_device');
            $table->boolean('security_notify_mfa_changes')->default(true)->after('security_notify_failed_logins');
            $table->boolean('security_notify_password_changed')->default(true)->after('security_notify_mfa_changes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'mfa_secret',
                'mfa_pending_secret',
                'mfa_confirmed_at',
                'mfa_last_used_window',
            ]);
        });

        Schema::table('notification_settings', function (Blueprint $table) {
            $table->dropColumn([
                'security_notify_new_device',
                'security_notify_failed_logins',
                'security_notify_mfa_changes',
                'security_notify_password_changed',
            ]);
        });
    }
};
