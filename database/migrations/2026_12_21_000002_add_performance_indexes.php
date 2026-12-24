<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->index(['date', 'attendable_type'], 'idx_attendances_date_type');
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->index(['is_active', 'class_id', 'name'], 'idx_students_active_class_name');
        });

        Schema::table('teachers', function (Blueprint $table): void {
            $table->index(['is_active', 'name'], 'idx_teachers_active_name');
        });

        Schema::table('holidays', function (Blueprint $table): void {
            $table->index(['date', 'end_date'], 'idx_holidays_date_range');
        });
    }

    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table): void {
            $table->dropIndex('idx_holidays_date_range');
        });

        Schema::table('teachers', function (Blueprint $table): void {
            $table->dropIndex('idx_teachers_active_name');
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->dropIndex('idx_students_active_class_name');
        });

        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropIndex('idx_attendances_date_type');
        });
    }
};
