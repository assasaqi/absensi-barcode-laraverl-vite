<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('teaching_schedule_syncs');
        Schema::dropIfExists('teaching_schedules');

        Schema::create('teaching_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->string('mapel', 150);
            $table->string('kelas', 60)->nullable();
            $table->string('jam_ke', 100)->nullable();
            $table->string('keterangan')->nullable();
            $table->timestamps();

            $table->index(['day_of_week', 'teacher_id'], 'idx_teaching_schedules_day_teacher');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_schedules');
    }
};
