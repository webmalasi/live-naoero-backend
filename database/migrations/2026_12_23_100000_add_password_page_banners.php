<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Change Password and Forgot Password get their own banners under
 * "Banners & Hero Images", starting from the Login banner's pictures.
 * Banners that already exist are left as they are.
 */
return new class extends Migration
{
    private const PAGES = [
        'change-password' => ['Change Password', '/change-password', 'Change password', 'Keep your account safe with a strong password.', 42],
        'forgot-password' => ['Forgot Password', '/forgot-password', 'Forgot password', 'We will email you a link to choose a new password.', 43],
    ];

    public function up(): void
    {
        $login = DB::table('page_banners')->where('page_key', 'login')->first();
        if (! $login) {
            return; // A new install: PageBannerSeeder adds them.
        }
        foreach (self::PAGES as $key => [$name, $route, $heading, $description, $sort]) {
            if (DB::table('page_banners')->where('page_key', $key)->exists()) {
                continue;
            }
            DB::table('page_banners')->insert([
                'page_key' => $key,
                'page_name' => $name,
                'page_route' => $route,
                'banner_image' => $login->banner_image,
                'banner_image_tablet' => $login->banner_image_tablet,
                'banner_image_mobile' => $login->banner_image_mobile,
                'banner_heading' => $heading,
                'banner_description' => $description,
                'is_active' => true,
                'sort_order' => $sort,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('page_banners')->whereIn('page_key', array_keys(self::PAGES))->delete();
    }
};
