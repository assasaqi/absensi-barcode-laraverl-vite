<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table): void {
            $table->date('end_date')->nullable()->after('date')->index();
        });

        DB::table('holidays')
            ->whereNull('end_date')
            ->update(['end_date' => DB::raw('`date`')]);
    }

    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table): void {
            $table->dropIndex(['end_date']);
            $table->dropColumn('end_date');
        });
    }
};
