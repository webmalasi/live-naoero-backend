<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A banner can have its own picture for tablets and for phones (the website picks one by
 * screen width). Left empty, that screen shows the main (desktop) picture.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('page_banners', function (Blueprint $table) {
            $table->string('banner_image_tablet', 1000)->nullable()->after('banner_image');
            $table->string('banner_image_mobile', 1000)->nullable()->after('banner_image_tablet');
        });
    }

    public function down(): void
    {
        Schema::table('page_banners', function (Blueprint $table) {
            $table->dropColumn(['banner_image_tablet', 'banner_image_mobile']);
        });
    }
};
