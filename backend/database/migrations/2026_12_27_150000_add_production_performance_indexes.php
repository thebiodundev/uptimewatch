<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('monitors', 'monitors_scheduler_due_idx')) {
            Schema::table('monitors', function (Blueprint $table) {
                $table->index(
                    ['is_active', 'next_check_at', 'check_dispatched_at'],
                    'monitors_scheduler_due_idx',
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('monitors', 'monitors_scheduler_due_idx')) {
            Schema::table('monitors', function (Blueprint $table) {
                $table->dropIndex('monitors_scheduler_due_idx');
            });
        }
    }
};
