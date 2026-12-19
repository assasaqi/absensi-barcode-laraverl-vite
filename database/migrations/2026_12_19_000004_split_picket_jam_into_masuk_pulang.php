<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_picket_schedules', function (Blueprint $table) {
            $table->string('jam_masuk', 5)->nullable()->after('day_of_week');
            $table->string('jam_pulang', 5)->nullable()->after('jam_masuk');
        });

        DB::table('teacher_picket_schedules')
            ->whereNotNull('jam')
            ->update(['jam_masuk' => DB::raw('jam')]);

        Schema::table('teacher_picket_schedules', function (Blueprint $table) {
            $table->dropColumn('jam');
        });
    }

    public function down(): void
    {
        Schema::table('teacher_picket_schedules', function (Blueprint $table) {
            $table->string('jam', 50)->nullable()->after('day_of_week');
        });

        DB::table('teacher_picket_schedules')
            ->whereNotNull('jam_masuk')
            ->update(['jam' => DB::raw('jam_masuk')]);

        Schema::table('teacher_picket_schedules', function (Blueprint $table) {
            $table->dropColumn(['jam_masuk', 'jam_pulang']);
        });
    }
};
