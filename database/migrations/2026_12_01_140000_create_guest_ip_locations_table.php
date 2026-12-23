<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where an IP address was, by the month of the location database: a visit
 * points to the location as known when it happened. Visits stored before
 * this have no location_id and use their IP's first location.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_ip_locations', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45);
            $table->string('build', 10);                       // date of the location database
            $table->string('city', 120)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('country', 120)->nullable();
            $table->string('country_code', 2)->nullable();
            $table->decimal('latitude', 9, 5)->nullable();
            $table->decimal('longitude', 9, 5)->nullable();
            $table->string('isp', 200)->nullable();
            $table->string('asn', 20)->nullable();
            $table->timestampTz('located_at', 3);
            $table->unique(['ip', 'build']);
        });
        Schema::table('guest_visits', fn (Blueprint $table) => $table->unsignedBigInteger('location_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('guest_visits', fn (Blueprint $table) => $table->dropColumn('location_id'));
        Schema::dropIfExists('guest_ip_locations');
    }
};
