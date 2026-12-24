<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_settings', function (Blueprint $table): void {
            $table->boolean('piket_location_enabled')->default(false)->after('scan_cooldown_minutes');
            $table->decimal('location_latitude', 10, 7)->nullable()->after('piket_location_enabled');
            $table->decimal('location_longitude', 10, 7)->nullable()->after('location_latitude');
            $table->unsignedInteger('location_radius_meters')->default(100)->after('location_longitude');
        });
    }

    public function down(): void
    {
        Schema::table('school_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'piket_location_enabled',
                'location_latitude',
                'location_longitude',
                'location_radius_meters',
            ]);
        });
    }
};
