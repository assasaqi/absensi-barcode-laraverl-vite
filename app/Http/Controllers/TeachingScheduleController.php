<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\TeachingSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeachingScheduleController extends Controller
{
    /**
     * @var list<string>
     */
    private const JAM_KE_OPTIONS = [
        'Jam ke-1',
        'Jam ke-2',
        'Jam ke-3',
        'Jam ke-4',
        'Jam ke-5',
        'Jam ke-6',
        'Jam ke-7',
        'Jam ke-8',
    ];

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

    public function index(Request $request): Response
    {
        $schedules = TeachingSchedule::query()
            ->with(['teacher:id,name,nip,nuptk,is_active'])
            ->orderBy('day_of_week')
            ->orderBy('id')
            ->get();

        $teachers = Teacher::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'nuptk', 'is_active']);

        $activeYearId = AcademicYear::current()?->id;
        $classes = SchoolClass::query()
            ->when($activeYearId !== null, fn ($query) => $query->where('academic_year_id', $activeYearId))
            ->orderBy('name')
            ->pluck('name')
            ->unique()
            ->values();

        return Inertia::render('TeachingSchedulePage', [
            'schedules' => $schedules
                ->map(fn (TeachingSchedule $row): array => $this->serializeSchedule($row))
                ->values(),
            'teachers' => $teachers
                ->map(fn (Teacher $teacher): array => [
                    'id' => $teacher->id,
                    'name' => $teacher->name,
                    'nip' => $teacher->nip,
                    'isActive' => (bool) $teacher->is_active,
                ])
                ->values(),
            'classes' => $classes,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateSchedule($request);
        $this->ensureNoConflicts($validated);

        TeachingSchedule::query()->create($validated);

        return back()->with('success', 'Jadwal mengajar berhasil ditambahkan.');
    }

    public function update(Request $request, TeachingSchedule $teachingSchedule): RedirectResponse
    {
        $validated = $this->validateSchedule($request);
        $this->ensureNoConflicts($validated, $teachingSchedule);

        $teachingSchedule->update($validated);

        return back()->with('success', 'Jadwal mengajar berhasil diperbarui.');
    }

    public function destroy(TeachingSchedule $teachingSchedule): RedirectResponse
    {
        $teachingSchedule->delete();

        return back()->with('success', 'Jadwal mengajar berhasil dihapus.');
    }

    /**
     * @return array{teacher_id: int, day_of_week: int, mapel: string, kelas: string, jam_ke: ?string, keterangan: ?string}
     */
    private function validateSchedule(Request $request): array
    {
        $validated = $request->validate([
            'teacher_id' => ['required', 'integer', Rule::exists('teachers', 'id')],
            'day_of_week' => ['required', 'integer', 'between:1,6'],
            'mapel' => ['required', 'string', 'max:150'],
            'kelas' => ['required', 'string', 'max:60'],
            'jam_ke' => ['required', 'array', 'min:1', 'max:8'],
            'jam_ke.*' => ['string', Rule::in(self::JAM_KE_OPTIONS)],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], [
            'teacher_id.required' => 'Guru wajib dipilih.',
            'teacher_id.exists' => 'Guru tidak ditemukan.',
            'day_of_week.required' => 'Hari wajib dipilih.',
            'day_of_week.between' => 'Hari tidak valid.',
            'mapel.required' => 'Mata pelajaran wajib diisi.',
            'kelas.required' => 'Kelas wajib diisi.',
            'jam_ke.required' => 'Pilih minimal 1 jam pelajaran.',
            'jam_ke.array' => 'Format jam pelajaran tidak valid.',
            'jam_ke.min' => 'Pilih minimal 1 jam pelajaran.',
            'jam_ke.max' => 'Maksimal 8 jam pelajaran dapat dipilih.',
            'jam_ke.*.string' => 'Pilihan jam pelajaran tidak valid.',
            'jam_ke.*.in' => 'Pilihan jam pelajaran tidak valid.',
        ]);

        $jamKe = collect($validated['jam_ke'])
            ->unique()
            ->sortBy(fn (string $value): int => (int) array_search($value, self::JAM_KE_OPTIONS, true))
            ->values()
            ->all();

        return [
            'teacher_id' => (int) $validated['teacher_id'],
            'day_of_week' => (int) $validated['day_of_week'],
            'mapel' => trim((string) $validated['mapel']),
            'kelas' => trim((string) $validated['kelas']),
            'jam_ke' => implode(', ', $jamKe),
            'keterangan' => filled($validated['keterangan'] ?? null) ? trim((string) $validated['keterangan']) : null,
        ];
    }

    /**
     * Tolak jadwal yang bentrok dengan guru yang sama atau kelas yang sama
     * pada hari dan jam pelajaran yang beririsan.
     *
     * @param  array{teacher_id: int, day_of_week: int, mapel: string, kelas: string, jam_ke: ?string, keterangan: ?string}  $data
     *
     * @throws ValidationException
     */
    private function ensureNoConflicts(array $data, ?TeachingSchedule $ignore = null): void
    {
        $candidateSlots = $this->parseJamSlots($data['jam_ke']);
        if ($candidateSlots === []) {
            return;
        }

        $candidateClass = $this->normalizeClass($data['kelas']);
        $displayClass = trim($data['kelas']);
        $dayLabel = self::DAY_LABELS[$data['day_of_week']] ?? '-';
        $teacherName = (string) (Teacher::query()->whereKey($data['teacher_id'])->value('name') ?? 'Guru');

        $existing = TeachingSchedule::query()
            ->with('teacher:id,name')
            ->where('day_of_week', $data['day_of_week'])
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->orderBy('id')
            ->get();

        $messages = [];

        foreach ($existing as $row) {
            $overlap = array_values(array_intersect($candidateSlots, $this->parseJamSlots($row->jam_ke)));
            if ($overlap === []) {
                continue;
            }

            $overlapLabel = implode(', ', array_map(
                static fn (int $slot): string => "Jam ke-{$slot}",
                $overlap,
            ));
            $rowClass = trim((string) $row->kelas);

            if ((int) $row->teacher_id === (int) $data['teacher_id']) {
                $messages[] = sprintf(
                    'Bentrok Guru: %s sudah mengajar %s di kelas %s pada %s (%s).',
                    $teacherName,
                    $row->mapel,
                    $rowClass !== '' ? $rowClass : '-',
                    $dayLabel,
                    $overlapLabel,
                );
            }

            if ($candidateClass !== '' && $this->normalizeClass($rowClass) === $candidateClass) {
                $messages[] = sprintf(
                    'Bentrok Kelas: Kelas %s sudah terisi %s oleh %s pada %s (%s).',
                    $displayClass,
                    $row->mapel,
                    $row->teacher?->name ?? 'Guru',
                    $dayLabel,
                    $overlapLabel,
                );
            }
        }

        if ($messages !== []) {
            throw ValidationException::withMessages([
                'bentrok' => implode("\n", array_values(array_unique($messages))),
            ]);
        }
    }

    /**
     * @return list<int>
     */
    private function parseJamSlots(?string $raw): array
    {
        if (preg_match_all('/Jam\s*ke-?\s*(\d+)/i', (string) $raw, $matches) === 0) {
            return [];
        }

        $slots = array_values(array_unique(array_map('intval', $matches[1])));
        sort($slots);

        return $slots;
    }

    private function normalizeClass(string $value): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

        return mb_strtolower($normalized);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSchedule(TeachingSchedule $row): array
    {
        $teacher = $row->teacher;

        return [
            'id' => $row->id,
            'teacherId' => $row->teacher_id,
            'teacherName' => $teacher?->name ?? '-',
            'teacherNip' => $teacher?->nip,
            'teacherActive' => $teacher ? (bool) $teacher->is_active : null,
            'dayOfWeek' => $row->day_of_week,
            'mapel' => $row->mapel,
            'kelas' => $row->kelas ?? '',
            'jamKe' => $row->jam_ke ?? '',
            'keterangan' => $row->keterangan ?? '',
        ];
    }
}
