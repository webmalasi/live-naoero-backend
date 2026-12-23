<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A PDF that goes with a post (a media release or notice), uploaded in the
     * admin panel and served from our own storage, with the button's wording.
     */
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('attachment')->nullable()->after('image');
            $table->string('attachment_label', 100)->nullable()->after('attachment');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['attachment', 'attachment_label']);
        });
    }
};
