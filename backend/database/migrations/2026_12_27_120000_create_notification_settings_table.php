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
        Schema::create('notification_settings', function (Blueprint $table) {
            $table->id();
            $table->string('singleton_key', 32)->unique()->default('global');

            $table->boolean('email_enabled')->default(false);
            $table->string('email_recipient', 255)->nullable();
            $table->boolean('email_notify_down')->default(true);
            $table->boolean('email_notify_recovered')->default(true);

            $table->boolean('telegram_enabled')->default(false);
            $table->string('telegram_chat_id', 64)->nullable();
            $table->boolean('telegram_notify_down')->default(true);
            $table->boolean('telegram_notify_recovered')->default(true);

            $table->boolean('notify_on_down')->default(true);
            $table->boolean('notify_on_recovery')->default(true);

            $table->unsignedTinyInteger('max_retry_attempts')->default(3);
            $table->unsignedSmallInteger('retry_backoff_seconds')->default(30);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_settings');
    }
};
