<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_picket_schedules', function (Blueprint $table) {
            $table->string('jam', 50)->nullable()->after('day_of_week');
            $table->string('kegiatan', 255)->nullable()->after('jam');
        });
    }

    public function down(): void
    {
        Schema::table('teacher_picket_schedules', function (Blueprint $table) {
            $table->dropColumn(['jam', 'kegiatan']);
        });
    }
};
