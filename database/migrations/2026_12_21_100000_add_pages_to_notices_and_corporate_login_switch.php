<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tickers: each notice chooses the pages it runs on (every page, the
 * homepage, the Flight Schedule page) and may use the new "festive" style.
 * Corporate Login gets an on/off switch under Site Settings, off: the
 * airline no longer offers it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            // Page keys (see Notice::PAGES); empty means every page.
            $table->json('pages')->nullable()->after('type');
        });

        $now = now();
        $hasNoticeTypes = DB::table('dropdown_options')->where('group', 'notice_types')->exists();
        if ($hasNoticeTypes && ! DB::table('dropdown_options')->where('group', 'notice_types')->where('value', 'festive')->exists()) {
            DB::table('dropdown_options')->insert([
                'group' => 'notice_types',
                'name' => 'Festive / Celebration',
                'value' => 'festive',
                'badge_color' => 'purple',
                'icon' => '🎉',
                'description' => 'A celebratory ticker with sparkles, for seasons greetings and special occasions.',
                'sort_order' => 5,
                'is_active' => true,
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! DB::table('site_settings')->where('key', 'corporate_login_enabled')->exists()) {
            DB::table('site_settings')->insert([
                'key' => 'corporate_login_enabled',
                'value' => '0',
                'group' => 'general',
                'type' => 'boolean',
                'label' => 'Corporate Login available on the website',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->dropColumn('pages');
        });
        DB::table('dropdown_options')->where('group', 'notice_types')->where('value', 'festive')->delete();
        DB::table('site_settings')->where('key', 'corporate_login_enabled')->delete();
    }
};
