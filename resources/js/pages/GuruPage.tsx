import { Head, router, usePage } from '@inertiajs/react';
import {
  CalendarCheck,
  CheckCircle,
  ClockCountdown,
  FilePdf,
  FileXls,
  Printer,
  UserCheck,
} from '@phosphor-icons/react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { MonthPickerInput } from '../components/DatePickerInput';
import { PrintReportFooter, PrintReportHeader } from '../components/PrintReportHeader';
import { StatusTag } from '../components/StatusTag';
import {
  formatDisplayDate,
  formatDisplayMonth,
  getIsoWeekday,
} from '../services/date';
import { teacherToneStyle } from '../services/scheduleColor';
import {
  AttendanceRecord,
  AttendanceStatus,
  SharedPageProps,
  Teacher,
} from '../types/attendance';

type GuruTab = 'daily' | 'schedule';

interface TeacherScheduleRow {
  id: number;
  dayOfWeek: number;
  mapel: string;
  kelas: string;
  jamKe: string;
  keterangan: string;
}

interface TeacherPicketRow {
  id: number;
  dayOfWeek: number;
}

interface GuruPageProps extends SharedPageProps {
  activeReportTab: GuruTab;
  today: string;
  teacher: Teacher;
  teachingSchedules: TeacherScheduleRow[];
  picketSchedules: TeacherPicketRow[];
  filters: {
    month: string;
  };
  todayAttendance: AttendanceRecord | null;
  monthAttendances: AttendanceRecord[];
  isTodayOff?: boolean;
  todayHolidayName?: string | null;
}

const SCHEDULE_DAYS = [1, 2, 3, 4, 5, 6] as const;
const SCHEDULE_DAY_LABELS: Record<number, string> = {
  1: 'Senin',
  2: 'Selasa',
  3: 'Rabu',
  4: 'Kamis',
  5: 'Jumat',
  6: 'Sabtu',
  7: 'Minggu',
};
const SCHEDULE_SLOT_COUNT = 8;
const SCHEDULE_SLOT_RANGES = [
  '07.00–07.45',
  '07.45–08.30',
  '08.30–09.15',
  '09.15–10.00',
  '10.00–10.45',
  '10.45–11.30',
  '11.30–12.15',
  '12.15–13.00',
];

function parseScheduleSlots(raw: string): number[] {
  const slots = new Set<number>();
  for (const match of raw.matchAll(/Jam\s*ke-?\s*(\d+)/gi)) {
    const slot = Number(match[1]);
    if (slot >= 1 && slot <= SCHEDULE_SLOT_COUNT) slots.add(slot);
  }
  return Array.from(slots).sort((a, b) => a - b);
}

const TAB_ROUTES: Record<GuruTab, string> = {
  daily: '/guru',
  schedule: '/guru/schedule',
};

const TODAY_STATUS_LABELS: Record<AttendanceStatus, string> = {
  hadir: 'Hadir',
  terlambat: 'Terlambat',
  sakit: 'Sakit',
  izin: 'Izin',
  dinas: 'Dinas',
  alpa: 'Alpa',
};

export default function GuruPage() {
  const { props } = usePage<GuruPageProps>();
  const {
    schoolSetting,
    activeAcademicYear,
    activeReportTab,
    today,
    teacher,
    teachingSchedules,
    picketSchedules = [],
    filters,
    todayAttendance,
    monthAttendances,
    isTodayOff = false,
    todayHolidayName = null,
  } = props;

  const [tab, setTab] = useState<GuruTab>(activeReportTab || 'daily');
  const [selectedMonth, setSelectedMonth] = useState(filters?.month ?? today.slice(0, 7));

  useEffect(() => {
    setTab(activeReportTab || 'daily');
  }, [activeReportTab]);

  useEffect(() => {
    if (!filters) return;
    setSelectedMonth(filters.month);
  }, [filters]);

  const navigatePortal = useCallback(
    (overrides: Partial<{ tab: GuruTab; month: string }>) => {
      const nextTab = overrides.tab ?? tab;
      const nextMonth = overrides.month ?? selectedMonth;
      const params: Record<string, string> = nextTab === 'schedule' ? {} : { month: nextMonth };

      router.get(TAB_ROUTES[nextTab], params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
      });
    },
    [tab, selectedMonth],
  );

  const scheduleRows = teachingSchedules ?? [];
  const hasTeachingScheduleToday = useMemo(() => {
    const todayWeekday = getIsoWeekday(today);
    return (teachingSchedules ?? []).some((row) => Number(row.dayOfWeek) === todayWeekday);
  }, [teachingSchedules, today]);
  const todayStatusLabel = todayAttendance
    ? TODAY_STATUS_LABELS[todayAttendance.status]
    : isTodayOff
      ? 'Libur'
      : hasTeachingScheduleToday
        ? 'Belum Absen'
        : 'Tidak Ada Jadwal';
  const teacherChipStyle = useMemo(() => teacherToneStyle(teacher.id), [teacher.id]);
  const picketDaySet = useMemo(
    () => new Set((picketSchedules ?? []).map((row) => row.dayOfWeek)),
    [picketSchedules],
  );
  const picketDayNames = SCHEDULE_DAYS.filter((day) => picketDaySet.has(day)).map(
    (day) => SCHEDULE_DAY_LABELS[day],
  );

  const monthSummary = useMemo(() => {
    const counts = { hadir: 0, terlambat: 0, sakit: 0, izin: 0, dinas: 0, alpa: 0 };
    for (const rec of monthAttendances) {
      counts[rec.status]++;
    }
    const total =
      counts.hadir + counts.terlambat + counts.sakit + counts.izin + counts.dinas + counts.alpa;
    const presentTotal = counts.hadir + counts.terlambat + counts.dinas;
    const pct = total > 0 ? `${((presentTotal / total) * 100).toFixed(1)}%` : '0%';
    return {
      ...counts,
      total,
      presentTotal,
      pct,
    };
  }, [monthAttendances]);

  const exportQueryString = useMemo(() => {
    const params = new URLSearchParams({
      type: 'daily',
      month: selectedMonth,
    });
    return params.toString();
  }, [selectedMonth]);

  const filtersNode = (
    <div className="panel-table-filters no-print" role="region" aria-label="Filter Presensi">
      <div className="field filter-input-period">
        <label htmlFor="guru-month" className="visually-hidden">Bulan</label>
        <MonthPickerInput
          id="guru-month"
          value={selectedMonth}
          ariaLabel="Bulan presensi"
          onChange={(nextMonth) => {
            setSelectedMonth(nextMonth);
            navigatePortal({ month: nextMonth });
          }}
        />
      </div>
    </div>
  );

  const actionsNode = (
    <div className="page-actions panel-table-actions no-print">
      <a
        href={`/guru/export?${exportQueryString}&format=xlsx`}
        className="btn btn-tonal btn-icon-only"
        aria-label="Unduh Excel"
        title="Unduh Excel"
      >
        <md-ripple />
        <FileXls size={20} className="icon-green" aria-hidden="true" />
      </a>
      <a
        href={`/guru/export?${exportQueryString}&format=pdf`}
        className="btn btn-icon-only"
        aria-label="Unduh PDF"
        title="Unduh PDF"
      >
        <md-ripple />
        <FilePdf size={20} className="icon-red" aria-hidden="true" />
      </a>
      <button
        type="button"
        className="btn btn-icon-only"
        onClick={() => window.print()}
        aria-label="Cetak Presensi"
        title="Cetak"
      >
        <md-ripple />
        <Printer size={20} className="icon-indigo" aria-hidden="true" />
      </button>
    </div>
  );

  const printTitle =
    tab === 'daily'
      ? 'Riwayat Kehadiran Harian Guru'
      : 'Jadwal Mengajar Guru';
  const teacherIdentity = `${teacher.name}${teacher.nip ? ` (PegID ${teacher.nip})` : ''}`;
  const activeYearLabel = activeAcademicYear
    ? `${activeAcademicYear.name} (${activeAcademicYear.semester === 'genap' ? 'Genap' : 'Ganjil'})`
    : '-';
  const printSubtitle =
    tab === 'schedule'
      ? `Jadwal Mingguan · Piket: ${picketDayNames.length > 0 ? picketDayNames.join(', ') : '-'} · ${teacherIdentity} · Tahun Ajaran ${activeYearLabel}`
      : `Bulan: ${formatDisplayMonth(selectedMonth)} · ${teacherIdentity}`;

  return (
    <>
      <Head title={tab === 'schedule' ? 'Jadwal Mengajar' : 'Presensi Saya'} />
      <style>{`@page { size: A4 ${tab === 'schedule' ? 'landscape' : 'portrait'}; margin: 12mm; }`}</style>

      <div className="report-page">
        <PrintReportHeader
          schoolSetting={schoolSetting}
          title={printTitle}
          subtitle={printSubtitle}
        />

        <div className="page-header no-print">
          <div>
            <h1 className="page-title">{tab === 'schedule' ? 'Jadwal Mengajar' : 'Presensi Saya'}</h1>
          </div>
        </div>

        {tab !== 'schedule' && (
        <div className="grid-4 no-print">
          <article className="stat-card">
            <div className="stat-top">
              <span className="stat-label">Hari Ini</span>
              <span className="stat-icon" data-tone={todayAttendance ? 'ok' : 'neutral'}>
                <UserCheck size={18} aria-hidden="true" />
              </span>
            </div>
            <div
              className="stat-value"
              style={{ fontSize: '1.35rem' }}
              title={isTodayOff && todayHolidayName ? todayHolidayName : undefined}
            >
              {todayStatusLabel}
            </div>
            {todayAttendance && (
              <div className="stat-meta num">
                {todayAttendance.checkIn ?? '-'} – {todayAttendance.checkOut ?? '-'}
              </div>
            )}
          </article>

          <article className="stat-card">
            <div className="stat-top">
              <span className="stat-label">Hadir</span>
              <span className="stat-icon" data-tone="info">
                <CalendarCheck size={18} aria-hidden="true" />
              </span>
            </div>
            <div className="stat-value num">{monthSummary.presentTotal}</div>
          </article>

          <article className="stat-card">
            <div className="stat-top">
              <span className="stat-label">Terlambat</span>
              <span className="stat-icon" data-tone="warn">
                <ClockCountdown size={18} aria-hidden="true" />
              </span>
            </div>
            <div className="stat-value num">{monthSummary.terlambat}</div>
          </article>

          <article className="stat-card">
            <div className="stat-top">
              <span className="stat-label">Kehadiran</span>
              <span className="stat-icon" data-tone="ok">
                <CheckCircle size={18} aria-hidden="true" />
              </span>
            </div>
            <div className="stat-value num">{monthSummary.pct}</div>
          </article>
        </div>
        )}

        <div className="tablist no-print" role="tablist" aria-label="Presensi & Jadwal">
          <button
            type="button"
            role="tab"
            className="tab-btn"
            aria-selected={tab === 'daily'}
            onClick={() => {
              setTab('daily');
              navigatePortal({ tab: 'daily' });
            }}
          >
            Harian
          </button>
          <button
            type="button"
            role="tab"
            className="tab-btn"
            aria-selected={tab === 'schedule'}
            onClick={() => {
              setTab('schedule');
              navigatePortal({ tab: 'schedule' });
            }}
          >
            Jadwal
          </button>
        </div>

        {tab === 'daily' && (
          <section className="panel-table">
            <div className="panel-table-head">
              {filtersNode}
              {actionsNode}
            </div>

            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Riwayat kehadiran harian">
              <table className="report-table teacher-history-table">
                <thead>
                  <tr>
                    <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                    <th scope="col" style={{ inlineSize: '9rem' }}>Tanggal</th>
                    <th scope="col" style={{ inlineSize: '6rem' }}>Masuk</th>
                    <th scope="col" style={{ inlineSize: '6rem' }}>Pulang</th>
                    <th scope="col" style={{ inlineSize: '8rem' }}>Status</th>
                    <th scope="col" style={{ minInlineSize: '12rem' }}>Catatan</th>
                  </tr>
                </thead>
                <tbody>
                  {monthAttendances.length === 0 ? (
                    <tr>
                      <td colSpan={6} style={{ textAlign: 'center', padding: '1.5rem' }}>
                        Belum ada catatan kehadiran pada bulan ini.
                      </td>
                    </tr>
                  ) : (
                    monthAttendances.map((rec, idx) => (
                      <tr key={rec.id}>
                        <td className="num">{idx + 1}</td>
                        <td className="num" style={{ fontWeight: 600 }}>{formatDisplayDate(rec.date)}</td>
                        <td className="num">{rec.checkIn ?? '-'}</td>
                        <td className="num">{rec.checkOut ?? '-'}</td>
                        <td>
                          <StatusTag status={rec.status} />
                        </td>
                        <td className="cell-sub">{rec.notes || '-'}</td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>

            <div className="panel-table-foot num">
              <span>{monthAttendances.length} hari</span>
              <span>
                Hadir: {monthSummary.hadir} · Terlambat: {monthSummary.terlambat} · Sakit: {monthSummary.sakit} · Izin: {monthSummary.izin} · Dinas: {monthSummary.dinas} · Alpa: {monthSummary.alpa}
              </span>
            </div>
          </section>
        )}

        {tab === 'schedule' && (
          <>
          <section className="panel-table schedule-panel">
            <div className="panel-table-head no-print">
              <div>
                <h2 className="panel-table-title">Jadwal Mengajar Mingguan</h2>
                <div className="cell-sub">{teacherIdentity}</div>
              </div>
              <div className="page-actions panel-table-actions">
                <button
                  type="button"
                  className="btn"
                  onClick={() => window.print()}
                >
                  <Printer size={17} className="icon-indigo" aria-hidden="true" />
                  <span>Cetak</span>
                </button>
              </div>
            </div>

            <div
              className="table-wrapper schedule-grid-wrapper"
              tabIndex={0}
              role="region"
              aria-label="Jadwal mengajar mingguan"
            >
              <table className="schedule-grid-table">
                <thead>
                  <tr>
                    <th scope="col" className="schedule-slot-head">
                      Jam Ke-
                    </th>
                    {SCHEDULE_DAYS.map((day) => (
                      <th key={day} scope="col" className="schedule-day-head">
                        <span className="schedule-day-name">{SCHEDULE_DAY_LABELS[day]}</span>
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {Array.from({ length: SCHEDULE_SLOT_COUNT }, (_, idx) => {
                    const slot = idx + 1;
                    return (
                      <tr key={slot}>
                        <th scope="row" className="schedule-slot-head">
                          <span className="schedule-slot-name">Jam ke-{slot}</span>
                          <span className="schedule-slot-range">{SCHEDULE_SLOT_RANGES[idx]}</span>
                        </th>
                        {SCHEDULE_DAYS.map((day) => {
                          const slotItems = scheduleRows.filter(
                            (row) =>
                              row.dayOfWeek === day &&
                              parseScheduleSlots(row.jamKe).includes(slot),
                          );
                          return (
                            <td key={day} className="schedule-cell">
                              <div className="schedule-cell-items">
                                {slotItems.map((item) => (
                                  <div
                                    key={item.id}
                                    className="schedule-chip schedule-chip-static"
                                    style={teacherChipStyle}
                                    title={`${item.kelas || '-'} · ${item.mapel}${item.keterangan ? ` · ${item.keterangan}` : ''}`}
                                  >
                                    <span className="schedule-chip-class">
                                      <span>{item.kelas || '-'}</span>
                                    </span>
                                    <span className="schedule-chip-mapel">{item.mapel}</span>
                                    {item.keterangan && (
                                      <span className="schedule-chip-teacher">{item.keterangan}</span>
                                    )}
                                  </div>
                                ))}
                              </div>
                            </td>
                          );
                        })}
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>

            <div className="panel-table-foot">
              <span className="num">
                {scheduleRows.length} jam mengajar per minggu
              </span>
            </div>
          </section>

          <section className="panel-table" aria-label="Jadwal piket saya">
            <div className="panel-table-head no-print">
              <div>
                <h2 className="panel-table-title">Jadwal Piket Saya</h2>
                <div className="cell-sub">Tugas piket guru mingguan</div>
              </div>
            </div>
            <div className="picket-teacher-grid">
              {SCHEDULE_DAYS.map((day) => {
                const isPicketDay = picketDaySet.has(day);
                return (
                  <div
                    key={day}
                    className="picket-teacher-day"
                    data-active={isPicketDay ? 'true' : undefined}
                  >
                    <span className="picket-teacher-day-label">
                      {SCHEDULE_DAY_LABELS[day]}
                    </span>
                    <span className="picket-teacher-day-status">
                      {isPicketDay ? 'Piket' : '—'}
                    </span>
                  </div>
                );
              })}
            </div>
            <div className="panel-table-foot num">
              <span>
                {picketSchedules.length > 0
                  ? `${picketSchedules.length} hari piket per minggu`
                  : 'Belum ada jadwal piket.'}
              </span>
            </div>
          </section>
          </>
        )}

        <PrintReportFooter schoolSetting={schoolSetting} signedDateIso={today} />
      </div>
    </>
  );
}
