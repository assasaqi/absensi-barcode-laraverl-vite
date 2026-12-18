<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('npsn', 30)->default('');
            $table->string('address')->default('');
            $table->string('logo_path')->nullable();
            $table->string('principal_name')->default('');
            $table->string('principal_nip', 40)->nullable();
            $table->string('timezone', 60)->default('Asia/Jakarta');
            $table->json('operational_days');
            $table->unsignedSmallInteger('scan_cooldown_minutes')->default(5);
            $table->timestamps();
        });

        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();
            $table->string('name', 20);
            $table->enum('semester', ['ganjil', 'genap']);
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->string('nip', 40)->nullable()->unique();
            $table->string('nuptk', 40)->nullable();
            $table->string('name');
            $table->string('position')->default('Guru');
            $table->string('phone', 30)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('qr_token', 64)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('teacher_id')
                ->references('id')
                ->on('teachers')
                ->nullOnDelete();
        });

        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('level', 20);
            $table->foreignId('homeroom_teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('nisn', 30)->nullable()->unique();
            $table->string('nis', 30)->nullable();
            $table->string('name');
            $table->enum('gender', ['L', 'P'])->default('L');
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->string('parent_phone', 30)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('qr_token', 64)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('attendance_rules', function (Blueprint $table) {
            $table->id();
            $table->enum('target_type', ['teacher', 'student']);
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->string('check_in_time', 8);
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(10);
            $table->string('check_in_cutoff_time', 8);
            $table->string('check_out_start_time', 8);
            $table->timestamps();

            $table->unique(['target_type', 'day_of_week'], 'uq_attendance_rule_target_day');
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->boolean('is_national')->default(true);
            $table->timestamps();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('attendable_type', 100);
            $table->unsignedBigInteger('attendable_id');
            $table->string('check_in', 8)->nullable();
            $table->string('check_out', 8)->nullable();
            $table->timestamp('last_scanned_at')->nullable();
            $table->enum('status', ['hadir', 'terlambat', 'sakit', 'izin', 'dinas', 'alpa']);
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['date', 'attendable_type', 'attendable_id'], 'idx_attendances_daily');
            $table->index(['date', 'status'], 'idx_attendances_status_date');
        });

        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained('attendances')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('action', ['manual_create', 'admin_correction', 'alpa_override', 'auto_alpa']);
            $table->json('old_values')->nullable();
            $table->json('new_values');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_logs');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('attendance_rules');
        Schema::dropIfExists('students');
        Schema::dropIfExists('classes');
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['teacher_id']);
        });
        Schema::dropIfExists('teachers');
        Schema::dropIfExists('academic_years');
        Schema::dropIfExists('school_settings');
    }
};
