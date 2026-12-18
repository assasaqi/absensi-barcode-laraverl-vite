<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teaching_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('source_id')->unique();
            $table->unsignedBigInteger('source_user_id')->nullable();
            $table->string('guru_nama');
            $table->string('hari', 30);
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->string('jam_ke', 100)->nullable();
            $table->string('kelas', 60)->nullable();
            $table->string('mapel', 150)->nullable();
            $table->string('keterangan')->nullable();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->string('match_method', 20)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['day_of_week', 'teacher_id'], 'idx_teaching_schedules_day_teacher');
        });

        Schema::create('teaching_schedule_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20);
            $table->text('message')->nullable();
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->unsignedInteger('removed_count')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_schedule_syncs');
        Schema::dropIfExists('teaching_schedules');
    }
};
