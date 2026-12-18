<?php

use App\Models\SchoolSetting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('attendance:generate-absent')
    ->hourly()
    ->when(function (): bool {
        $timezone = SchoolSetting::query()->value('timezone') ?: 'Asia/Jakarta';

        return CarbonImmutable::now($timezone)->hour === 17;
    })
    ->withoutOverlapping();
