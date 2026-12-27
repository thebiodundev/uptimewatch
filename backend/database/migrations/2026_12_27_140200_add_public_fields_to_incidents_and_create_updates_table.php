<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->boolean('is_public')->default(false)->after('status');
            $table->string('public_title', 255)->nullable()->after('is_public');
            $table->text('public_description')->nullable()->after('public_title');
            $table->text('public_resolution_message')->nullable()->after('public_description');

            $table->index(['monitor_id', 'is_public', 'started_at'], 'incidents_monitor_public_started_idx');
        });

        Schema::create('incident_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->string('status', 30)->default('update');
            $table->text('message');
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            $table->index(['incident_id', 'is_public', 'created_at'], 'incident_updates_public_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_updates');

        Schema::table('incidents', function (Blueprint $table) {
            $table->dropIndex('incidents_monitor_public_started_idx');
            $table->dropColumn([
                'is_public',
                'public_title',
                'public_description',
                'public_resolution_message',
            ]);
        });
    }
};
