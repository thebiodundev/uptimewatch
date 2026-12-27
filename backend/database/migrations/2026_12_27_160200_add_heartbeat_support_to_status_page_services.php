<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clean up any orphaned service rows referencing deleted status pages or groups before altering FKs.
        DB::table('status_page_services')
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('status_pages')
                    ->whereColumn('status_pages.id', 'status_page_services.status_page_id');
            })
            ->orWhereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('status_page_groups')
                    ->whereColumn('status_page_groups.id', 'status_page_services.status_page_group_id');
            })
            ->delete();

        Schema::table('status_page_services', function (Blueprint $table) {
            $table->unsignedBigInteger('monitor_id')->nullable()->change();
        });

        if (! Schema::hasColumn('status_page_services', 'heartbeat_monitor_id')) {
            Schema::table('status_page_services', function (Blueprint $table) {
                $table->unsignedBigInteger('heartbeat_monitor_id')
                    ->nullable()
                    ->after('monitor_id');
            });
        }

        Schema::table('status_page_services', function (Blueprint $table) {
            $table->foreign('heartbeat_monitor_id', 'sp_services_hb_monitor_fk')
                ->references('id')
                ->on('heartbeat_monitors')
                ->cascadeOnDelete();

            $table->unique(['status_page_id', 'heartbeat_monitor_id'], 'sp_services_page_hb_unique');
        });
    }

    public function down(): void
    {
        Schema::table('status_page_services', function (Blueprint $table) {
            $table->dropUnique('sp_services_page_hb_unique');
            $table->dropForeign('sp_services_hb_monitor_fk');
            $table->dropColumn('heartbeat_monitor_id');
        });
    }
};
