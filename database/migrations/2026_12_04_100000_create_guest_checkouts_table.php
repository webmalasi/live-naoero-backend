<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Booking without an account (the app's "Continue as guest"). Each guest
 * checkout gets a customers row with status "guest" (it can't sign in and
 * never appears among the accounts) and the token the app sends in
 * X-Guest-Token, kept here only as its SHA-256 hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_checkouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            // The booking's contact, from the passenger form.
            $table->text('email')->nullable();
            $table->text('phone')->nullable();
            $table->string('ip', 45)->nullable()->index();
            $table->text('user_agent')->nullable();
            $table->string('platform', 20)->nullable();
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('last_used_at', 6)->nullable();
            // The account that later added the booking with its reference.
            $table->foreignUuid('claimed_by')->nullable()->constrained('customers')->nullOnDelete();
            $table->timestampTz('claimed_at', 6)->nullable();
            $table->timestampTz('created_at', 6)->useCurrent();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table customers drop constraint if exists customers_status_check');
            DB::statement("alter table customers add constraint customers_status_check check (status in ('active', 'removal_requested', 'disabled', 'guest'))");
            DB::statement('alter table bookings drop constraint if exists bookings_source_check');
            DB::statement("alter table bookings add constraint bookings_source_check check (source in ('app', 'account', 'reference', 'guest'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_checkouts');
        // Guest rows and guest bookings stay (bookings keep their customer); the checks allow them while any remain.
        if (DB::getDriverName() === 'pgsql' && ! DB::table('customers')->where('status', 'guest')->exists()) {
            DB::statement('alter table customers drop constraint if exists customers_status_check');
            DB::statement("alter table customers add constraint customers_status_check check (status in ('active', 'removal_requested', 'disabled'))");
        }
        if (DB::getDriverName() === 'pgsql' && ! DB::table('bookings')->where('source', 'guest')->exists()) {
            DB::statement('alter table bookings drop constraint if exists bookings_source_check');
            DB::statement("alter table bookings add constraint bookings_source_check check (source in ('app', 'account', 'reference'))");
        }
    }
};
