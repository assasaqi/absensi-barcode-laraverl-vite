<?php

use App\Http\Controllers\AttendanceActionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GuruPortalController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\PicketScheduleController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TeachingScheduleController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class);

Route::get('/school-logo', [MasterDataController::class, 'schoolLogo'])->name('school.logo');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/api/app-release', [HomeController::class, 'release'])->name('api.app-release');
    Route::post('/api/app-release/ack', [HomeController::class, 'acknowledgeRelease'])->name('api.app-release.ack');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('role:admin,piket,wali_kelas')
        ->name('dashboard');

    // Teacher personal portal (Guru only — strictly scoped to own teacher_id)
    Route::middleware('role:guru')->group(function (): void {
        Route::get('/guru', [GuruPortalController::class, 'daily'])->name('guru.daily');
        Route::get('/guru/schedule', [GuruPortalController::class, 'schedule'])->name('guru.schedule');
        Route::get('/guru/export', [GuruPortalController::class, 'export'])->name('guru.export');
    });

    // Kartu QR pribadi untuk setiap guru (termasuk wali kelas yang tertaut data guru).
    Route::middleware('role:guru,wali_kelas')->group(function (): void {
        Route::get('/kartu-qr-saya', [GuruPortalController::class, 'card'])->name('my-card');
        Route::get('/kartu-qr-saya/{format}', [GuruPortalController::class, 'cardImage'])
            ->whereIn('format', ['jpg', 'png'])
            ->name('my-card.image');
    });

    Route::get('/api/attendance/today', [KioskController::class, 'today'])
        ->middleware('role:admin,piket,wali_kelas')
        ->name('api.attendance.today');

    // Kiosk & real-time QR scan endpoint (Admin & Piket)
    Route::middleware('role:admin,piket')->group(function (): void {
        Route::get('/kiosk', [KioskController::class, 'index'])->name('kiosk');
        Route::post('/kiosk/verify-exit', [AuthController::class, 'verifyKioskExit'])
            ->middleware('throttle:kiosk-exit')
            ->name('kiosk.verify-exit');
        Route::post('/api/location/verify', [KioskController::class, 'verifyLocation'])
            ->middleware('throttle:30,1')
            ->name('api.location.verify');
        Route::post('/api/attendance/scan', [KioskController::class, 'scan'])
            ->middleware('throttle:kiosk-scan')
            ->name('api.attendance.scan');
    });

    // Manual absences (Admin, Piket, and Wali Kelas for homeroom students)
    Route::post('/attendances/manual', [AttendanceActionController::class, 'storeManual'])
        ->middleware('role:admin,piket,wali_kelas')
        ->name('attendances.manual');

    // Admin & Piket corrections; auto-alpa remains Super Admin only.
    Route::middleware('role:admin,piket')->group(function (): void {
        Route::put('/attendances/{attendance}', [AttendanceActionController::class, 'updateCorrection'])
            ->name('attendances.update');
    });

    Route::middleware('role:admin')->group(function (): void {
        Route::post('/attendances/generate-absent', [AttendanceActionController::class, 'generateAbsent'])
            ->name('attendances.generate-absent');
    });

    Route::patch('/attendances/{attendance}/notes', [AttendanceActionController::class, 'updateNotes'])
        ->middleware('role:admin,piket')
        ->name('attendances.notes');

    // Daily reports for Admin, Piket, Kepala Madrasah & Wali Kelas (Wali Kelas strictly scoped in controller)
    Route::middleware('role:admin,piket,wali_kelas,kepala_madrasah')->group(function (): void {
        Route::get('/reports/daily', [ReportController::class, 'daily'])->name('reports.daily');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    });

    // Monthly recap is not available for Petugas Piket.
    Route::middleware('role:admin,wali_kelas')->group(function (): void {
        Route::get('/reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
        Route::get('/reports/monthly/export', [ReportController::class, 'exportMonthly'])->name('reports.monthly.export');
    });

    Route::get('/reports/logs', [ReportController::class, 'logs'])
        ->middleware('role:admin,kepala_madrasah')
        ->name('reports.logs');

    // QR Cards (Admin & Wali Kelas — Wali Kelas strictly scoped in controller)
    Route::middleware('role:admin,wali_kelas')->group(function (): void {
        Route::get('/cards', [MasterDataController::class, 'cards'])->name('cards.index');
        Route::get('/cards/export-pdf', [MasterDataController::class, 'exportCardsPdf'])->name('cards.export-pdf');
    });

    // Data Guru (Admin penuh; Waka Kurikulum hanya kelola Jabatan & Tugas Tambahan)
    Route::middleware('role:admin,waka_kurikulum')->group(function (): void {
        Route::get('/teachers', [MasterDataController::class, 'teachers'])->name('teachers.index');
        Route::put('/teachers/{teacher}', [MasterDataController::class, 'updateTeacher'])->name('teachers.update');
    });

    // Kalender agenda & hari libur (Admin, Kepala Madrasah, seluruh Guru & Wali Kelas, serta Waka Kurikulum).
    Route::middleware('role:admin,kepala_madrasah,guru,wali_kelas,waka_kurikulum')->group(function (): void {
        Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
    });

    // Pengelolaan agenda kalender & hari libur (Super Admin & Waka Kurikulum).
    Route::middleware('role:admin,waka_kurikulum')->group(function (): void {
        Route::get('/holidays', [CalendarController::class, 'holidays'])->name('holidays.index');
        Route::post('/holidays', [MasterDataController::class, 'storeHoliday'])->name('holidays.store');
        Route::put('/holidays/{holiday}', [MasterDataController::class, 'updateHoliday'])->name('holidays.update');
        Route::delete('/holidays/{holiday}', [MasterDataController::class, 'destroyHoliday'])->name('holidays.destroy');

        Route::post('/calendar-events', [MasterDataController::class, 'storeCalendarEvent'])->name('calendar-events.store');
        Route::put('/calendar-events/{calendarEvent}', [MasterDataController::class, 'updateCalendarEvent'])->name('calendar-events.update');
        Route::delete('/calendar-events/{calendarEvent}', [MasterDataController::class, 'destroyCalendarEvent'])->name('calendar-events.destroy');
    });

    // Master Data (Super Admin only)
    Route::middleware('role:admin')->group(function (): void {
        Route::get('/students', [MasterDataController::class, 'students'])->name('students.index');
        Route::post('/students', [MasterDataController::class, 'storeStudent'])->name('students.store');
        Route::put('/students/{student}', [MasterDataController::class, 'updateStudent'])->name('students.update');
        Route::post('/students/{student}/toggle-active', [MasterDataController::class, 'toggleStudentActive'])->name('students.toggle');
        Route::post('/students/{student}/regenerate-qr', [MasterDataController::class, 'regenerateStudentQr'])->name('students.regenerate-qr');
        Route::get('/students/{student}/qr-card.jpg', [MasterDataController::class, 'downloadStudentCardJpg'])
            ->whereNumber('student')
            ->name('students.qr-card.jpg');
        Route::delete('/students/{student}', [MasterDataController::class, 'destroyStudent'])->name('students.destroy');

        Route::post('/teachers', [MasterDataController::class, 'storeTeacher'])->name('teachers.store');
        Route::post('/teachers/{teacher}/account', [MasterDataController::class, 'createTeacherAccount'])->name('teachers.account.create');
        Route::post('/teachers/{teacher}/toggle-active', [MasterDataController::class, 'toggleTeacherActive'])->name('teachers.toggle');
        Route::post('/teachers/{teacher}/regenerate-qr', [MasterDataController::class, 'regenerateTeacherQr'])->name('teachers.regenerate-qr');
        Route::get('/teachers/{teacher}/qr-card.jpg', [MasterDataController::class, 'downloadTeacherCardJpg'])
            ->whereNumber('teacher')
            ->name('teachers.qr-card.jpg');
        Route::delete('/teachers/{teacher}', [MasterDataController::class, 'destroyTeacher'])->name('teachers.destroy');

        Route::get('/classes', [MasterDataController::class, 'classes'])->name('classes.index');
        Route::post('/classes', [MasterDataController::class, 'storeClass'])->name('classes.store');
        Route::put('/classes/{schoolClass}', [MasterDataController::class, 'updateClass'])->name('classes.update');
        Route::delete('/classes/{schoolClass}', [MasterDataController::class, 'destroyClass'])->name('classes.destroy');

        Route::get('/import-template/{type}', [MasterDataController::class, 'downloadTemplate'])
            ->whereIn('type', ['teachers', 'students'])
            ->name('master.template');
        Route::post('/import-excel/{type}', [MasterDataController::class, 'importExcel'])
            ->whereIn('type', ['teachers', 'students'])
            ->name('master.import');
    });

    // Teaching & Picket Schedules: Piket, Waka Kurikulum & Kepala Madrasah hanya bisa melihat rekap jadwal mengajar dan jadwal piket.
    Route::middleware('role:admin,piket,waka_kurikulum,kepala_madrasah')->group(function (): void {
        Route::get('/teaching-schedules/recap', [TeachingScheduleController::class, 'recap'])->name('teaching-schedules.recap');
        Route::get('/picket-schedules', [PicketScheduleController::class, 'index'])->name('picket-schedules.index');
    });

    // Pengelolaan jadwal (tambah/ubah/hapus) hanya Super Admin & Waka Kurikulum.
    Route::middleware('role:admin,waka_kurikulum')->group(function (): void {
        Route::get('/teaching-schedules', [TeachingScheduleController::class, 'index'])->name('teaching-schedules.index');
        Route::post('/teaching-schedules', [TeachingScheduleController::class, 'store'])->name('teaching-schedules.store');
        Route::put('/teaching-schedules/{teachingSchedule}', [TeachingScheduleController::class, 'update'])->name('teaching-schedules.update');
        Route::delete('/teaching-schedules/{teachingSchedule}', [TeachingScheduleController::class, 'destroy'])->name('teaching-schedules.destroy');

        Route::post('/picket-schedules', [PicketScheduleController::class, 'store'])->name('picket-schedules.store');
        Route::put('/picket-schedules/{picketSchedule}', [PicketScheduleController::class, 'update'])->name('picket-schedules.update');
        Route::delete('/picket-schedules/{picketSchedule}', [PicketScheduleController::class, 'destroy'])->name('picket-schedules.destroy');
    });

    // System Settings & User Management (Super Admin only)
    Route::middleware('role:admin')->group(function (): void {
        Route::get('/settings/school', [MasterDataController::class, 'schoolSetting'])->name('settings.school');
        Route::get('/settings/operational', [MasterDataController::class, 'operationalSetting'])->name('settings.operational');
        Route::get('/settings/users', [MasterDataController::class, 'users'])->name('settings.users');
        Route::get('/settings/security', [MasterDataController::class, 'securitySetting'])->name('settings.security');
        Route::put('/settings/school', [MasterDataController::class, 'updateSchoolSetting'])->name('settings.school.update');
        Route::post('/settings/school/logo', [MasterDataController::class, 'uploadSchoolLogo'])->name('settings.school.logo.upload');
        Route::delete('/settings/school/logo', [MasterDataController::class, 'deleteSchoolLogo'])->name('settings.school.logo.delete');

        Route::post('/users', [MasterDataController::class, 'storeUser'])->name('users.store');
        Route::put('/users/{user}', [MasterDataController::class, 'updateUser'])->name('users.update');
        Route::post('/users/{user}/toggle-active', [MasterDataController::class, 'toggleUserActive'])->name('users.toggle');

        Route::get('/academic-years', [MasterDataController::class, 'academicYears'])->name('academic-years.index');
        Route::post('/academic-years', [MasterDataController::class, 'storeAcademicYear'])->name('academic-years.store');
        Route::post('/academic-years/{academicYear}/activate', [MasterDataController::class, 'activateAcademicYear'])->name('academic-years.activate');

        Route::get('/attendance-rules', [MasterDataController::class, 'rules'])->name('rules.index');
        Route::post('/attendance-rules', [MasterDataController::class, 'storeRule'])->name('rules.store');
        Route::delete('/attendance-rules/{attendanceRule}', [MasterDataController::class, 'destroyRule'])->name('rules.destroy');
    });
});
