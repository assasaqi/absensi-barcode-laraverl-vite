<?php

namespace App\Http\Controllers;

use App\Models\Teacher;
use App\Models\TeacherPicketSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PicketScheduleController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const DAY_LABELS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    public function index(): Response
    {
        $schedules = TeacherPicketSchedule::query()
            ->with(['teacher:id,name,nip,nuptk,position,is_active'])
            ->orderBy('day_of_week')
            ->orderBy('id')
            ->get();

        $teachers = Teacher::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'nuptk', 'position', 'is_active']);

        return Inertia::render('PicketSchedulePage', [
            'schedules' => $schedules
                ->map(fn (TeacherPicketSchedule $row): array => $this->serializeSchedule($row))
                ->values(),
            'teachers' => $teachers
                ->map(fn (Teacher $teacher): array => [
                    'id' => $teacher->id,
                    'name' => $teacher->name,
                    'nip' => $teacher->nip,
                    'position' => $teacher->positionLabel(),
                    'isActive' => (bool) $teacher->is_active,
                ])
                ->values(),
            'kegiatanOptions' => TeacherPicketSchedule::KEGIATAN_OPTIONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePicket($request);

        TeacherPicketSchedule::query()->create($validated);

        $teacherName = (string) Teacher::query()->whereKey($validated['teacher_id'])->value('name');
        $dayLabel = self::DAY_LABELS[$validated['day_of_week']] ?? '-';

        return back()->with('success', "Jadwal piket {$teacherName} hari {$dayLabel} berhasil ditambahkan.");
    }

    public function update(Request $request, TeacherPicketSchedule $picketSchedule): RedirectResponse
    {
        $validated = $this->validatePicket($request, $picketSchedule);

        $picketSchedule->update($validated);

        $teacherName = (string) Teacher::query()->whereKey($validated['teacher_id'])->value('name');
        $dayLabel = self::DAY_LABELS[$validated['day_of_week']] ?? '-';

        return back()->with('success', "Jadwal piket {$teacherName} hari {$dayLabel} berhasil diperbarui.");
    }

    public function destroy(TeacherPicketSchedule $picketSchedule): RedirectResponse
    {
        $picketSchedule->delete();

        return back()->with('success', 'Jadwal piket berhasil dihapus.');
    }

    /**
     * @return array{teacher_id: int, day_of_week: int, jam_masuk: ?string, jam_pulang: ?string, kegiatan: ?string}
     */
    private function validatePicket(Request $request, ?TeacherPicketSchedule $ignore = null): array
    {
        $jamPulangRules = ['nullable', 'date_format:H:i'];

        if ($request->filled('jam_masuk') && $request->filled('jam_pulang')) {
            $jamPulangRules[] = 'after_or_equal:jam_masuk';
        }

        $validated = $request->validate([
            'teacher_id' => ['required', 'integer', Rule::exists('teachers', 'id')],
            'day_of_week' => ['required', 'integer', 'between:1,6'],
            'jam_masuk' => ['nullable', 'date_format:H:i'],
            'jam_pulang' => $jamPulangRules,
            'kegiatan' => ['nullable', 'string', Rule::in(TeacherPicketSchedule::KEGIATAN_OPTIONS)],
        ], [
            'teacher_id.required' => 'Guru wajib dipilih.',
            'teacher_id.exists' => 'Guru tidak ditemukan.',
            'day_of_week.required' => 'Hari wajib dipilih.',
            'day_of_week.between' => 'Hari tidak valid.',
            'jam_masuk.date_format' => 'Format jam masuk tidak valid.',
            'jam_pulang.date_format' => 'Format jam pulang tidak valid.',
            'jam_pulang.after_or_equal' => 'Jam pulang tidak boleh lebih awal dari jam masuk.',
            'kegiatan.in' => 'Kegiatan tidak valid.',
        ]);

        $duplicate = TeacherPicketSchedule::query()
            ->where('teacher_id', (int) $validated['teacher_id'])
            ->where('day_of_week', (int) $validated['day_of_week'])
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->exists();

        if ($duplicate) {
            $dayLabel = self::DAY_LABELS[(int) $validated['day_of_week']] ?? '-';

            throw ValidationException::withMessages([
                'teacher_id' => "Guru ini sudah memiliki jadwal piket pada hari {$dayLabel}.",
            ]);
        }

        return [
            'teacher_id' => (int) $validated['teacher_id'],
            'day_of_week' => (int) $validated['day_of_week'],
            'jam_masuk' => $this->nullableTrimmedString($validated['jam_masuk'] ?? null),
            'jam_pulang' => $this->nullableTrimmedString($validated['jam_pulang'] ?? null),
            'kegiatan' => $this->nullableTrimmedString($validated['kegiatan'] ?? null),
        ];
    }

    private function nullableTrimmedString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSchedule(TeacherPicketSchedule $row): array
    {
        $teacher = $row->teacher;

        return [
            'id' => $row->id,
            'teacherId' => $row->teacher_id,
            'teacherName' => $teacher?->name ?? '-',
            'teacherNip' => $teacher?->nip,
            'teacherActive' => $teacher ? (bool) $teacher->is_active : null,
            'dayOfWeek' => $row->day_of_week,
            'jamMasuk' => $row->jam_masuk,
            'jamPulang' => $row->jam_pulang,
            'kegiatan' => $row->kegiatan,
        ];
    }
}
