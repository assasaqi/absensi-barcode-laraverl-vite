<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'piket', 'wali_kelas', 'guru', 'kepala_madrasah'])->default('piket')->change();
        });
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'kepala_madrasah')->update(['role' => 'piket']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'piket', 'wali_kelas', 'guru'])->default('piket')->change();
        });
    }
};
