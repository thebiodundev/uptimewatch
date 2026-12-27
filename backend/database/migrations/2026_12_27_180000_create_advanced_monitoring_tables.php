<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ssl_monitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->nullable()->constrained('monitors')->nullOnDelete();
            $table->string('name', 120);
            $table->string('hostname', 253);
            $table->unsignedSmallInteger('port')->default(443);
            $table->unsignedInteger('check_interval_minutes')->default(360);
            $table->json('alert_thresholds')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public_exposed')->default(false);
            $table->string('current_status', 30)->default('pending');
            $table->string('issuer', 255)->nullable();
            $table->string('subject', 255)->nullable();
            $table->json('san_list')->nullable();
            $table->timestamp('valid_from_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->integer('days_remaining')->nullable();
            $table->integer('last_alert_threshold')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'next_check_at'], 'ssl_monitors_due_idx');
            $table->index(['current_status', 'expires_at'], 'ssl_monitors_status_exp_idx');
        });

        Schema::create('ssl_check_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ssl_monitor_id')->constrained('ssl_monitors')->cascadeOnDelete();
            $table->string('status', 30);
            $table->string('issuer', 255)->nullable();
            $table->string('subject', 255)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->integer('days_remaining')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('checked_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ssl_monitor_id', 'checked_at'], 'ssl_history_monitor_time_idx');
        });

        Schema::create('domain_monitors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('domain', 253)->unique();
            $table->unsignedInteger('check_interval_minutes')->default(720);
            $table->json('alert_thresholds')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public_exposed')->default(false);
            $table->string('current_status', 30)->default('pending');
            $table->string('registrar', 255)->nullable();
            $table->json('domain_status')->nullable();
            $table->timestamp('rdap_expires_at')->nullable();
            $table->timestamp('manual_expires_at')->nullable();
            $table->timestamp('effective_expires_at')->nullable();
            $table->integer('days_remaining')->nullable();
            $table->string('expiry_source', 20)->default('unknown');
            $table->integer('last_alert_threshold')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'next_check_at'], 'domain_monitors_due_idx');
            $table->index(['current_status', 'effective_expires_at'], 'domain_monitors_status_exp_idx');
        });

        Schema::create('domain_check_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('domain_monitor_id')->constrained('domain_monitors')->cascadeOnDelete();
            $table->string('status', 30);
            $table->string('registrar', 255)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('expiry_source', 20)->default('unknown');
            $table->integer('days_remaining')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('checked_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['domain_monitor_id', 'checked_at'], 'domain_history_monitor_time_idx');
        });

        Schema::create('dns_monitors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('domain', 253);
            $table->string('record_type', 10);
            $table->json('expected_values');
            $table->json('actual_values')->nullable();
            $table->unsignedInteger('check_interval_minutes')->default(30);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public_exposed')->default(false);
            $table->string('current_status', 30)->default('pending');
            $table->boolean('has_unacknowledged_change')->default(false);
            $table->timestamp('last_changed_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'next_check_at'], 'dns_monitors_due_idx');
            $table->index(['domain', 'record_type'], 'dns_monitors_domain_type_idx');
        });

        Schema::create('dns_change_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dns_monitor_id')->constrained('dns_monitors')->cascadeOnDelete();
            $table->string('status', 30);
            $table->json('expected_values')->nullable();
            $table->json('actual_values')->nullable();
            $table->string('diff_summary', 500)->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('checked_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['dns_monitor_id', 'checked_at'], 'dns_history_monitor_time_idx');
        });

        Schema::create('content_monitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->nullable()->constrained('monitors')->nullOnDelete();
            $table->string('name', 120);
            $table->string('url', 2048);
            $table->string('rule_type', 30);
            $table->text('expected_value')->nullable();
            $table->unsignedInteger('max_response_bytes')->default(262144);
            $table->unsignedInteger('check_interval_minutes')->default(15);
            $table->unsignedSmallInteger('timeout_seconds')->default(15);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public_exposed')->default(false);
            $table->string('current_status', 30)->default('pending');
            $table->char('last_content_hash', 64)->nullable();
            $table->string('last_page_title', 255)->nullable();
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->unsignedInteger('last_response_time_ms')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'next_check_at'], 'content_monitors_due_idx');
            $table->index(['current_status', 'is_active'], 'content_monitors_status_idx');
        });

        Schema::create('content_check_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_monitor_id')->constrained('content_monitors')->cascadeOnDelete();
            $table->string('status', 30);
            $table->unsignedSmallInteger('http_status_code')->nullable();
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->string('page_title', 255)->nullable();
            $table->boolean('matched_rule')->default(false);
            $table->string('summary', 500)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('checked_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['content_monitor_id', 'checked_at'], 'content_history_monitor_time_idx');
        });

        Schema::create('advanced_monitoring_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('category', 30)->index();
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_name', 150);
            $table->string('severity', 20)->default('warning');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->boolean('suppressed_by_maintenance')->default(false);
            $table->timestamp('started_at')->index();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id', 'status'], 'adv_incidents_subject_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advanced_monitoring_incidents');
        Schema::dropIfExists('content_check_histories');
        Schema::dropIfExists('content_monitors');
        Schema::dropIfExists('dns_change_histories');
        Schema::dropIfExists('dns_monitors');
        Schema::dropIfExists('domain_check_histories');
        Schema::dropIfExists('domain_monitors');
        Schema::dropIfExists('ssl_check_histories');
        Schema::dropIfExists('ssl_monitors');
    }
};
