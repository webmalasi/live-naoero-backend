<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The schedule's timetable as the PDF shows it (flights, connections and
     * notes), edited in the admin panel and drawn as a table on the website.
     */
    public function up(): void
    {
        Schema::table('flight_schedules', function (Blueprint $table) {
            $table->json('timetable')->nullable()->after('alert_notice');
        });
    }

    public function down(): void
    {
        Schema::table('flight_schedules', function (Blueprint $table) {
            $table->dropColumn('timetable');
        });
    }
};
