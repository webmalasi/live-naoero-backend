<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every call to POST /api/v1/guest/bookings/find, whatever came of it: who
 * asked (IP, device, place), for what, and the answer. Never the booking
 * itself. Append-only, like guest_visits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_lookups', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_id')->nullable();            // the request's entries in server_logs
            $table->timestampTz('looked_up_at', 3)->index();
            // found / wrong_or_unknown / limited / expired / invalid / busy / unavailable / error
            $table->string('outcome', 20)->index();
            $table->string('reason', 120)->nullable();         // Zenith's code, or ours; never sent to the guest
            $table->string('search_type', 20)->nullable();
            $table->string('reference', 120)->nullable()->index();
            $table->string('surname', 120)->nullable();
            $table->string('pnr', 12)->nullable()->index();    // when found
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('duration_ms');
            $table->string('ip', 45)->nullable()->index();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('device_type', 20);
            $table->string('device_brand', 60)->nullable();
            $table->string('device_model', 120)->nullable();
            $table->string('os', 40)->nullable();
            $table->string('os_version', 40)->nullable();
            $table->string('browser', 60)->nullable();
            $table->string('browser_version', 40)->nullable();
            $table->string('language', 40)->nullable();
            $table->text('origin')->nullable();
            $table->text('referer')->nullable();
            $table->jsonb('client');                           // what the page reports: screen, time zone...
            $table->jsonb('headers');                          // without cookies and authorization
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                create or replace function guest_lookups_append_only() returns trigger language plpgsql as $$
                begin
                    raise exception 'guest_lookups is append-only';
                end $$;
                create trigger guest_lookups_no_change before update or delete on guest_lookups
                    for each row execute function guest_lookups_append_only();
                create trigger guest_lookups_no_truncate before truncate on guest_lookups
                    for each statement execute function guest_lookups_append_only();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_lookups');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('drop function if exists guest_lookups_append_only()');
        }
    }
};
