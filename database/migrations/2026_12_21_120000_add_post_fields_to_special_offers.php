<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Specials are shown as posts (like on Instagram): several pictures, a
 * formatted caption, hashtags, a place, the date of the post and a button.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_offers', function (Blueprint $table) {
            $table->json('gallery')->nullable()->after('image');
            $table->text('caption')->nullable()->after('description');
            $table->string('hashtags', 1000)->nullable()->after('caption');
            $table->string('location', 150)->nullable()->after('hashtags');
            $table->date('posted_at')->nullable()->after('location');
            $table->string('button_label', 60)->nullable()->after('posted_at');
            $table->string('button_url', 1000)->nullable()->after('button_label');
        });
    }

    public function down(): void
    {
        Schema::table('special_offers', function (Blueprint $table) {
            $table->dropColumn(['gallery', 'caption', 'hashtags', 'location', 'posted_at', 'button_label', 'button_url']);
        });
    }
};
