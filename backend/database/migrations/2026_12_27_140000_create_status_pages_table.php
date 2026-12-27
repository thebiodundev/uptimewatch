<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_pages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->string('organization_name', 120)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('brand_primary_color', 7)->default('#10B981');
            $table->string('brand_accent_color', 7)->default('#059669');
            $table->string('seo_title', 160)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->boolean('is_published')->default(false);
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            $table->index(['is_published', 'is_public'], 'status_pages_visibility_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_pages');
    }
};
