<?php

namespace App\Support;

use App\Http\Controllers\MasterDataController;
use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\SchoolSetting;
use App\Models\Teacher;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportFormatter
{
    private const MONTHS_LONG = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    private const MONTHS_SHORT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    public static function formatDate(string $isoDate, bool $shortMonth = false): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $isoDate, $m)) {
            return $isoDate;
        }

        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        $months = $shortMonth ? self::MONTHS_SHORT : self::MONTHS_LONG;
        $monthName = $months[$month] ?? $m[2];

        return "{$day} {$monthName} {$year}";
    }

    public static function formatMonth(string $isoMonth): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $isoMonth, $m)) {
            return $isoMonth;
        }

        $year = (int) $m[1];
        $month = (int) $m[2];
        $monthName = self::MONTHS_LONG[$month] ?? $m[2];

        return "{$monthName} {$year}";
    }

    public static function principalTitle(SchoolSetting $setting): string
    {
        if (preg_match('/\b(madrasah|mi|mts|ma|mak)\b/i', $setting->name)) {
            return 'Kepala Madrasah';
        }

        return 'Kepala Madrasah';
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'hadir' => 'Hadir',
            'terlambat' => 'Terlambat',
            'sakit' => 'Sakit',
            'izin' => 'Izin',
            'dinas' => 'Dinas Luar',
            'alpa' => 'Alpa',
            default => 'Belum Absen',
        };
    }

    public static function matrixCode(?string $status, bool $isNonWorkingDay): string
    {
        return match ($status) {
            'hadir' => 'H',
            'terlambat' => 'T',
            'sakit' => 'S',
            'izin' => 'I',
            'dinas' => 'D',
            'alpa' => 'A',
            default => $isNonWorkingDay ? 'L' : '-',
        };
    }

    public static function matrixLegend(bool $includeDinas): string
    {
        return $includeDinas
            ? 'H = Hadir · T = Terlambat · S = Sakit · I = Izin · D = Dinas Luar · A = Alpa · L = Libur'
            : 'H = Hadir · T = Terlambat · S = Sakit · I = Izin · A = Alpa · L = Libur';
    }

    /**
     * @return array<string, true>
     */
    public static function monthHolidayDates(CarbonImmutable $monthStart): array
    {
        $monthEnd = $monthStart->endOfMonth();
        $holidays = Holiday::query()
            ->overlapping($monthStart->toDateString(), $monthEnd->toDateString())
            ->get();

        $dates = [];
        foreach ($holidays as $holiday) {
            $start = CarbonImmutable::parse($holiday->date->format('Y-m-d'));
            $end = CarbonImmutable::parse(($holiday->end_date ?? $holiday->date)->format('Y-m-d'));
            $cursor = $start->lessThan($monthStart) ? $monthStart : $start;
            $limit = $end->greaterThan($monthEnd) ? $monthEnd : $end;

            while ($cursor->lessThanOrEqualTo($limit)) {
                $dates[$cursor->format('Y-m-d')] = true;
                $cursor = $cursor->addDay();
            }
        }

        return $dates;
    }

    /**
     * @param  array<string, true>  $holidayDates
     * @param  list<int>  $operationalDays
     */
    public static function isNonWorkingDay(CarbonImmutable $day, array $holidayDates, array $operationalDays): bool
    {
        return isset($holidayDates[$day->format('Y-m-d')]) || ! in_array($day->dayOfWeekIso, $operationalDays, true);
    }

    /**
     * Monthly personal attendance recap for one teacher (same layout as the Guru portal export).
     *
     * @return array{
     *   title: string,
     *   periodLabel: string,
     *   headers: list<string>,
     *   rows: list<list<string|int>>,
     *   summaryNote: ?string,
     *   centerCols: list<int>,
     *   rightCols: list<int>,
     * }
     */
    public static function teacherMonthlyDataset(Teacher $teacher, string $month): array
    {
        $start = CarbonImmutable::parse("{$month}-01")->startOfMonth();
        $records = Attendance::query()
            ->where('attendable_type', 'teacher')
            ->where('attendable_id', $teacher->id)
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->orderBy('date')
            ->get();

        return self::buildTeacherMonthlyDataset($teacher, $month, $records);
    }

    /**
     * Monthly personal attendance recap for every active teacher, one page per teacher in PDF.
     *
     * @return list<array{
     *   teacherId: int,
     *   title: string,
     *   periodLabel: string,
     *   targetLabel: string,
     *   headers: list<string>,
     *   rows: list<list<string|int>>,
     *   summaryNote: ?string,
     *   centerCols: list<int>,
     *   rightCols: list<int>,
     * }>
     */
    public static function teacherMonthlyPages(string $month): array
    {
        $teachers = Teacher::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($teachers->isEmpty()) {
            return [];
        }

        $start = CarbonImmutable::parse("{$month}-01")->startOfMonth();
        $recordsByTeacher = Attendance::query()
            ->where('attendable_type', 'teacher')
            ->whereIn('attendable_id', $teachers->pluck('id')->all())
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->orderBy('date')
            ->get()
            ->groupBy('attendable_id');

        return $teachers->map(function (Teacher $teacher) use ($month, $recordsByTeacher): array {
            $dataset = self::buildTeacherMonthlyDataset(
                $teacher,
                $month,
                $recordsByTeacher->get($teacher->id, collect()),
            );

            return [
                'teacherId' => $teacher->id,
                'targetLabel' => $teacher->name.($teacher->nip ? " (PegID {$teacher->nip})" : ''),
                ...$dataset,
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, Attendance>  $records
     * @return array{
     *   title: string,
     *   periodLabel: string,
     *   headers: list<string>,
     *   rows: list<list<string|int>>,
     *   summaryNote: ?string,
     *   centerCols: list<int>,
     *   rightCols: list<int>,
     * }
     */
    private static function buildTeacherMonthlyDataset(Teacher $teacher, string $month, Collection $records): array
    {
        $headers = ['No', 'Tanggal', 'Masuk', 'Pulang', 'Status', 'Catatan'];
        $counts = ['hadir' => 0, 'terlambat' => 0, 'sakit' => 0, 'izin' => 0, 'dinas' => 0, 'alpa' => 0];
        $rows = [];
        foreach ($records->values() as $idx => $rec) {
            if (isset($counts[$rec->status])) {
                $counts[$rec->status]++;
            }
            $rows[] = [
                $idx + 1,
                self::formatDate($rec->date->format('Y-m-d'), shortMonth: true),
                $rec->check_in ?: '-',
                $rec->check_out ?: '-',
                self::statusLabel($rec->status),
                $rec->notes ?: '-',
            ];
        }

        $summaryNote = sprintf(
            'Rekap Bulan Ini — Hadir: %d · Terlambat: %d · Sakit: %d · Izin: %d · Dinas Luar: %d · Alpa: %d',
            $counts['hadir'],
            $counts['terlambat'],
            $counts['sakit'],
            $counts['izin'],
            $counts['dinas'],
            $counts['alpa'],
        );

        return [
            'title' => 'Riwayat Kehadiran Harian Guru',
            'periodLabel' => 'Bulan: '.self::formatMonth($month),
            'headers' => $headers,
            'rows' => $rows,
            'summaryNote' => $summaryNote,
            'centerCols' => [0, 2, 3],
            'rightCols' => [],
        ];
    }

    /**
     * Stream an exported attendance report in PDF, XLSX, or CSV fallback format.
     *
     * @param  list<string>  $headers
     * @param  list<list<string|int>>  $rows
     * @param  ?list<string|int>  $summaryRow
     * @param  list<int>  $centerCols
     * @param  list<int>  $rightCols
     * @param  ?array{className: string, name: string, nip: string}  $homeroomSignatory
     * @param  list<int>  $offDayCols
     * @param  ?list<array<string, mixed>>  $documentPages  Multi-page PDF payload; each item renders on its own page.
     */
    public static function downloadExport(
        SchoolSetting $setting,
        CarbonImmutable $now,
        string $format,
        string $baseFilename,
        string $title,
        string $periodLabel,
        string $targetLabel,
        array $headers,
        array $rows,
        ?array $summaryRow = null,
        ?string $summaryNote = null,
        array $centerCols = [],
        array $rightCols = [],
        ?array $homeroomSignatory = null,
        bool $matrix = false,
        ?string $legend = null,
        array $offDayCols = [],
        ?array $documentPages = null,
    ): StreamedResponse|\Illuminate\Http\Response {
        $filename = "{$baseFilename}.{$format}";
        $signedDate = self::formatDate($now->toDateString());
        $principalTitle = self::principalTitle($setting);

        if ($format === 'pdf') {
            $printedAt = self::formatDate($now->toDateString(), true).' '.$now->format('H:i');
            $pdf = Pdf::loadView('pdf.attendance-report', [
                'setting' => $setting,
                'logoDataUri' => MasterDataController::resolveLogoDataUri($setting),
                'title' => $title,
                'periodLabel' => $periodLabel,
                'targetLabel' => $targetLabel,
                'headers' => $headers,
                'rows' => $rows,
                'summaryRow' => $summaryRow,
                'summaryNote' => $summaryNote,
                'isMatrix' => $matrix,
                'legend' => $legend,
                'centerCols' => $centerCols,
                'rightCols' => $rightCols,
                'offDayCols' => $offDayCols,
                'principalTitle' => $principalTitle,
                'signedDate' => $signedDate,
                'homeroomSignatory' => $homeroomSignatory,
                'printedAt' => $printedAt,
                'documentPages' => $documentPages,
            ])->setPaper('a4', $matrix ? 'landscape' : 'portrait');

            return $pdf->download($filename);
        }

        if (! class_exists(\ZipArchive::class)) {
            $csvFilename = "{$baseFilename}.csv";

            return response()->streamDownload(function () use (
                $headers,
                $rows,
                $summaryRow,
                $summaryNote,
                $setting,
                $title,
                $periodLabel,
                $targetLabel,
                $legend,
            ): void {
                $out = fopen('php://output', 'w');
                if ($out !== false) {
                    fwrite($out, "\xEF\xBB\xBF");
                    fputcsv($out, self::sanitizeSpreadsheetRow([$setting->name]));
                    fputcsv($out, self::sanitizeSpreadsheetRow([$title.' — '.$periodLabel.' | '.$targetLabel]));
                    fputcsv($out, []);
                    fputcsv($out, self::sanitizeSpreadsheetRow($headers));
                    foreach ($rows as $row) {
                        fputcsv($out, self::sanitizeSpreadsheetRow($row));
                    }
                    if ($summaryRow !== null) {
                        fputcsv($out, self::sanitizeSpreadsheetRow($summaryRow));
                    }
                    if ($summaryNote) {
                        fputcsv($out, []);
                        fputcsv($out, self::sanitizeSpreadsheetRow([$summaryNote]));
                    }
                    if ($legend) {
                        fputcsv($out, []);
                        fputcsv($out, self::sanitizeSpreadsheetRow([$legend]));
                    }
                    fclose($out);
                }
            }, $csvFilename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        return response()->streamDownload(function () use (
            $headers,
            $rows,
            $summaryRow,
            $summaryNote,
            $setting,
            $title,
            $periodLabel,
            $targetLabel,
            $legend,
        ): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues(self::sanitizeSpreadsheetRow([$setting->name])));
            $writer->addRow(Row::fromValues(self::sanitizeSpreadsheetRow([$title.' — '.$periodLabel.' | '.$targetLabel])));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(self::sanitizeSpreadsheetRow($headers)));
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues(self::sanitizeSpreadsheetRow($row)));
            }
            if ($summaryRow !== null) {
                $writer->addRow(Row::fromValues(self::sanitizeSpreadsheetRow($summaryRow)));
            }
            if ($summaryNote) {
                $writer->addRow(Row::fromValues([]));
                $writer->addRow(Row::fromValues(self::sanitizeSpreadsheetRow([$summaryNote])));
            }
            if ($legend) {
                $writer->addRow(Row::fromValues([]));
                $writer->addRow(Row::fromValues(self::sanitizeSpreadsheetRow([$legend])));
            }
            $writer->close();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Prevent CSV/Excel formula injection (CWE-1236) by neutralizing cells that start
     * with formula trigger characters while keeping numeric values and "-" placeholders intact.
     *
     * @param  list<string|int|float|null>  $row
     * @return list<string|int|float|null>
     */
    public static function sanitizeSpreadsheetRow(array $row): array
    {
        return array_map(static fn (mixed $cell): mixed => self::sanitizeSpreadsheetCell($cell), $row);
    }

    public static function sanitizeSpreadsheetCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || $value === '-') {
            return $value;
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
