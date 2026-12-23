<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every hit on the website's /return-main (where guests open their booking
 * without signing in), as nginx recorded it. Append-only: on PostgreSQL the
 * database itself refuses to change or delete a record.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['guests.view', 'guests.export'];

    public function up(): void
    {
        Schema::create('guest_visits', function (Blueprint $table) {
            $table->id();
            $table->string('visit_key', 64)->unique();         // nginx's request id: a hit is stored once
            $table->string('source', 20);                      // live / access_log (recovered from older logs)
            $table->timestampTz('visited_at', 3)->index();
            // page / redirect / data (the site's own prefetch) / head / error / other / unreadable
            $table->string('kind', 20)->index();
            $table->string('lookup_type', 60)->nullable();     // SearchType
            $table->string('reference', 120)->nullable()->index();
            $table->string('surname', 120)->nullable();
            $table->jsonb('params');                           // every query parameter
            $table->text('url');
            $table->string('host', 255)->nullable();
            $table->string('scheme', 10)->nullable();
            $table->string('method', 20)->nullable();
            $table->unsignedSmallInteger('status')->nullable();
            $table->unsignedBigInteger('bytes_sent')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('ip', 45)->nullable()->index();
            $table->unsignedInteger('port')->nullable();
            $table->text('forwarded_for')->nullable();         // as the client claims it; not trusted
            $table->text('user_agent')->nullable();
            $table->string('device_type', 20);                 // mobile / tablet / desktop / bot / tool / tv / unknown
            $table->string('device_brand', 60)->nullable();
            $table->string('device_model', 120)->nullable();
            $table->string('os', 40)->nullable();
            $table->string('os_version', 40)->nullable();
            $table->string('browser', 60)->nullable();
            $table->string('browser_version', 40)->nullable();
            $table->string('language', 40)->nullable();
            $table->text('referer')->nullable();
            $table->string('protocol', 20)->nullable();
            $table->string('tls', 20)->nullable();
            $table->string('visitor_key', 32)->index();        // same IP + browser + language
            $table->uuid('booking_id')->nullable()->index();   // no foreign key: the record outlives the booking
            $table->jsonb('details');                          // everything nginx recorded
            $table->text('raw');                               // the log line itself
            $table->timestampTz('imported_at', 3);
        });

        Schema::create('guest_visit_files', function (Blueprint $table) {
            $table->string('file_key', 64)->primary();         // hash of its first line: survives rotation
            $table->string('name');
            $table->unsignedBigInteger('position')->default(0);
            $table->timestampTz('updated_at', 3);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("comment on table guest_visits is 'Every hit on the website page /return-main (guest bookings). Append-only.'");
            DB::unprepared(<<<'SQL'
                create or replace function guest_visits_append_only() returns trigger language plpgsql as $$
                begin
                    raise exception 'guest_visits is append-only';
                end $$;
                create trigger guest_visits_no_change before update or delete on guest_visits
                    for each row execute function guest_visits_append_only();
                create trigger guest_visits_no_truncate before truncate on guest_visits
                    for each statement execute function guest_visits_append_only();
                SQL);
        }

        // Guests' personal details: Super Admin and Admin only; others when granted.
        foreach (self::PERMISSIONS as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            $id = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
            foreach (DB::table('roles')->whereIn('name', ['Super Admin', 'Admin'])->where('guard_name', 'web')->pluck('id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_visit_files');
        Schema::dropIfExists('guest_visits');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('drop function if exists guest_visits_append_only()');
        }
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
