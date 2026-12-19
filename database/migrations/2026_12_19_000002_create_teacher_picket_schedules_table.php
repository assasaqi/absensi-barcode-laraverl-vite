<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_picket_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->timestamps();

            $table->unique(['teacher_id', 'day_of_week'], 'teacher_picket_unique_day');
            $table->index(['day_of_week', 'teacher_id'], 'idx_teacher_picket_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_picket_schedules');
    }
};
