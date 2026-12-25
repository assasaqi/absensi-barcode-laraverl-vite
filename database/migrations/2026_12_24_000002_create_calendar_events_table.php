<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table): void {
            $table->id();
            $table->date('start_date')->index();
            $table->date('end_date')->index();
            $table->string('title');
            $table->string('category', 32)->index();
            $table->text('description')->nullable();
            $table->string('source')->nullable();
            $table->string('academic_year', 16)->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
    }
};
