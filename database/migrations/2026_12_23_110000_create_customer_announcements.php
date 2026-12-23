<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * General notifications staff send to every customer (a new route, a
 * sale, a travel advisory). Each one lands in every customer's inbox on
 * the website and in the app, accounts made later included while it is
 * still live, and is pushed to their phones. customer_announcement_deliveries
 * records who has had it, so a notice a customer deleted never comes back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('body');
            $table->string('link_url', 500)->nullable();
            $table->string('link_label', 60)->nullable();
            $table->boolean('send_push')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestampTz('fanned_out_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('customer_announcement_deliveries', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained('customer_announcements')->cascadeOnDelete();
            $table->foreignUuid('customer_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->primary(['announcement_id', 'customer_id']);
            $table->index('customer_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("comment on table customer_announcements is 'General notifications sent to every customer (website and app inbox, phone push)'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_announcement_deliveries');
        Schema::dropIfExists('customer_announcements');
    }
};
