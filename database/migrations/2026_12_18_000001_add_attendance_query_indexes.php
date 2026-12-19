<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->index(['attendable_type', 'attendable_id', 'date'], 'idx_attendances_attendable_date');
        });

        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->index('created_at', 'idx_attendance_logs_created_at');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->dropIndex('idx_attendance_logs_created_at');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex('idx_attendances_attendable_date');
        });
    }
};
