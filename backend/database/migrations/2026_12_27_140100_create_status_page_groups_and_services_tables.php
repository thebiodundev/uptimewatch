<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_page_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('status_page_id')->constrained('status_pages')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->index(['status_page_id', 'display_order'], 'sp_groups_page_order_idx');
        });

        Schema::create('status_page_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('status_page_id')->constrained('status_pages')->cascadeOnDelete();
            $table->foreignId('status_page_group_id')->constrained('status_page_groups')->cascadeOnDelete();
            $table->foreignId('monitor_id')->constrained('monitors')->cascadeOnDelete();
            $table->string('display_name', 120)->nullable();
            $table->string('description', 500)->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->unique(['status_page_id', 'monitor_id'], 'sp_services_page_monitor_unique');
            $table->index(['status_page_group_id', 'display_order'], 'sp_services_group_order_idx');
            $table->index(['status_page_id', 'is_visible'], 'sp_services_page_visible_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_page_services');
        Schema::dropIfExists('status_page_groups');
    }
};
