<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Admin > Email: one row per email the system sends (staff alerts and
 * customer emails, see EmailCatalog), the sent log, and the email settings
 * (sender, default alert recipients, mail server). Staff who manage the
 * site settings get the two new Email permissions.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['emails.view', 'emails.manage'];

    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->boolean('is_active')->default(true);
            $table->string('from_name', 120)->nullable();
            $table->string('from_address', 190)->nullable();
            $table->string('reply_to', 190)->nullable();
            $table->json('to')->nullable();
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->string('subject', 250);
            $table->string('heading', 250)->nullable();
            $table->text('body');
            $table->string('button_label', 80)->nullable();
            $table->string('button_url', 500)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('template_key', 80)->nullable()->index();
            $table->string('status', 20)->default('queued')->index();
            $table->string('from_address', 190)->nullable();
            $table->string('from_name', 120)->nullable();
            $table->string('reply_to', 190)->nullable();
            $table->json('to')->nullable();
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->string('subject', 300);
            $table->longText('html')->nullable();
            $table->longText('text')->nullable();
            $table->text('error')->nullable();
            $table->json('context')->nullable();
            $table->boolean('is_test')->default(false);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('email_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            $now = now();
            foreach (self::PERMISSIONS as $name) {
                DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            }
            $ids = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->pluck('id');
            $settingsId = DB::table('permissions')->where('name', 'settings.general')->value('id');
            if ($settingsId) {
                foreach (DB::table('role_has_permissions')->where('permission_id', $settingsId)->pluck('role_id') as $roleId) {
                    foreach ($ids as $id) {
                        DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
                    }
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_settings');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_templates');
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->pluck('id');
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
