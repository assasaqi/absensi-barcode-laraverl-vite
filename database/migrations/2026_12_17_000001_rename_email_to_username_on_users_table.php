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
            $table->renameColumn('email', 'username');
        });

        // Akun admin utama memakai PEG ID sebagai username login.
        $adminId = DB::table('users')->where('role', 'admin')->orderBy('id')->value('id');
        $adminUsername = env('INIT_ADMIN_USERNAME', '50202062186002');

        if ($adminId && $adminUsername && ! DB::table('users')->where('username', $adminUsername)->exists()) {
            DB::table('users')->where('id', $adminId)->update(['username' => $adminUsername]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('username', 'email');
        });
    }
};
