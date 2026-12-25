<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_settings', function (Blueprint $table): void {
            $table->boolean('recaptcha_enabled')->default(false)->after('location_radius_meters');
            $table->string('recaptcha_site_key', 255)->nullable()->after('recaptcha_enabled');
            $table->text('recaptcha_secret_key')->nullable()->after('recaptcha_site_key');
        });
    }

    public function down(): void
    {
        Schema::table('school_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'recaptcha_enabled',
                'recaptcha_site_key',
                'recaptcha_secret_key',
            ]);
        });
    }
};
