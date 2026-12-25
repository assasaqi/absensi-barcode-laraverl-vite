<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\CalendarEvent;
use App\Models\Holiday;
use App\Models\SchoolSetting;
use App\Support\AttendanceSerializer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function index(Request $request, bool $initialAgendaOpen = false): Response
    {
        $timezone = SchoolSetting::current()->timezone ?: 'Asia/Jakarta';
        $today = CarbonImmutable::now($timezone)->toDateString();

        return Inertia::render('CalendarPage', [
            'today' => $today,
            'initialAgendaOpen' => $initialAgendaOpen || $request->boolean('agenda'),
            'holidays' => Holiday::query()
                ->orderBy('date')
                ->orderBy('id')
                ->get()
                ->map(fn (Holiday $holiday) => AttendanceSerializer::holiday($holiday))
                ->values(),
            'events' => CalendarEvent::query()
                ->orderBy('start_date')
                ->orderBy('id')
                ->get()
                ->map(fn (CalendarEvent $event) => AttendanceSerializer::calendarEvent($event))
                ->values(),
            'academicYears' => AcademicYear::query()
                ->orderByDesc('is_active')
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get()
                ->map(fn (AcademicYear $year) => AttendanceSerializer::academicYear($year))
                ->values(),
        ]);
    }

    public function holidays(Request $request): Response
    {
        return $this->index($request, initialAgendaOpen: true);
    }
}
