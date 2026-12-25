import { Head, router, usePage } from '@inertiajs/react';
import { FilePdf, GridFour } from '@phosphor-icons/react';
import { useEffect, useMemo, useState } from 'react';
import { MonthPickerInput } from '../components/DatePickerInput';
import { PrintReportFooter, PrintReportHeader } from '../components/PrintReportHeader';
import { formatDisplayDate, formatDisplayMonth, getIsoWeekday } from '../services/date';
import {
  AttendanceRecord,
  AttendanceStatus,
  AttendableType,
  Classroom,
  Holiday,
  SharedPageProps,
  Student,
  Teacher,
} from '../types/attendance';

interface MonthlyFilters {
  month: string;
  target: AttendableType;
  classId: string;
}

interface MonthlyReportProps extends SharedPageProps {
  today: string;
  filters: MonthlyFilters;
  classes: Classroom[];
  teachers: Teacher[];
  students: Student[];
  attendances: AttendanceRecord[];
  holidays: Holiday[];
}

const MATRIX_CODES: Record<AttendanceStatus, string> = {
  hadir: 'H',
  terlambat: 'T',
  sakit: 'S',
  izin: 'I',
  dinas: 'D',
  alpa: 'A',
};

const STATUS_ORDER: AttendanceStatus[] = ['hadir', 'terlambat', 'sakit', 'izin', 'dinas', 'alpa'];

const STATUS_LABELS: Record<AttendanceStatus, string> = {
  hadir: 'Hadir',
  terlambat: 'Terlambat',
  sakit: 'Sakit',
  izin: 'Izin',
  dinas: 'Dinas Luar',
  alpa: 'Alpa',
};

function summarizeEntity(
  entityId: number,
  days: Array<{ dateStr: string }>,
  attMap: Map<string, AttendanceRecord>,
) {
  const counts: Record<AttendanceStatus, number> = {
    hadir: 0,
    terlambat: 0,
    sakit: 0,
    izin: 0,
    dinas: 0,
    alpa: 0,
  };
  for (const d of days) {
    const rec = attMap.get(`${entityId}:${d.dateStr}`);
    if (rec && rec.status in counts) {
      counts[rec.status]++;
    }
  }
  const total = STATUS_ORDER.reduce((sum, key) => sum + counts[key], 0);
  const present = counts.hadir + counts.terlambat + counts.dinas;
  const pct = total > 0 ? `${((present / total) * 100).toFixed(1)}%` : '0%';
  return { ...counts, total, pct };
}

function summarizeRecords(records: AttendanceRecord[]) {
  const counts: Record<AttendanceStatus, number> = {
    hadir: 0,
    terlambat: 0,
    sakit: 0,
    izin: 0,
    dinas: 0,
    alpa: 0,
  };
  for (const rec of records) {
    if (rec.status in counts) counts[rec.status]++;
  }
  const total = STATUS_ORDER.reduce((sum, key) => sum + counts[key], 0);
  const present = counts.hadir + counts.terlambat + counts.dinas;
  const pctValue = total > 0 ? Math.round((present / total) * 1000) / 10 : 0;
  return { ...counts, total, pct: `${pctValue}%` };
}

type PrintPreviewMode = 'matrix' | 'teacher-history';

interface PrintPreviewState {
  target: AttendableType;
  mode: PrintPreviewMode;
}

export default function MonthlyReportPage() {
  const { props } = usePage<MonthlyReportProps>();
  const {
    auth,
    schoolSetting,
    today,
    filters,
    classes,
    teachers,
    students,
    attendances,
    holidays,
  } = props;

  const isWali = auth.user?.role === 'wali_kelas';
  const effectiveTarget: AttendableType = isWali ? 'student' : (filters?.target ?? 'student');
  const isTeacher = effectiveTarget === 'teacher';

  const [selectedMonth, setSelectedMonth] = useState(filters?.month ?? today.slice(0, 7));
  const [selectedClassId, setSelectedClassId] = useState<string>(filters?.classId ?? 'all');
  const [searchQuery, setSearchQuery] = useState('');
  const [printPreview, setPrintPreview] = useState<PrintPreviewState | null>(null);
  const [selectedEntityId, setSelectedEntityId] = useState<number | null>(null);

  useEffect(() => {
    if (!filters) return;
    setSelectedMonth(filters.month);
    setSelectedClassId(filters.classId);
  }, [filters]);

  useEffect(() => {
    if (!printPreview) return;
    const handleAfterPrint = () => setPrintPreview(null);
    window.addEventListener('afterprint', handleAfterPrint);
    const timer = window.setTimeout(() => window.print(), 60);
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener('afterprint', handleAfterPrint);
    };
  }, [printPreview]);

  const navigateMonthly = (overrides: Partial<{ month: string; target: AttendableType; classId: string }>) => {
    const nextMonth = overrides.month ?? selectedMonth;
    const nextTarget = isWali ? 'student' : (overrides.target ?? effectiveTarget);
    const nextClassId = overrides.classId ?? selectedClassId;
    const params: Record<string, string> = { month: nextMonth, target: nextTarget };
    if (nextTarget === 'student') {
      params.class_id = nextClassId;
    }
    router.get('/reports/monthly', params, {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    });
  };

  const holidaySet = useMemo(() => {
    const map = new Map<string, Holiday>();
    for (const holiday of holidays) {
      const start = new Date(`${holiday.date}T00:00:00`);
      const end = new Date(`${holiday.endDate || holiday.date}T00:00:00`);
      if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end < start) continue;
      const cursor = new Date(start);
      while (cursor <= end) {
        const key = `${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, '0')}-${String(cursor.getDate()).padStart(2, '0')}`;
        map.set(key, holiday);
        cursor.setDate(cursor.getDate() + 1);
      }
    }
    return map;
  }, [holidays]);

  const daysInMonth = useMemo(() => {
    const [y, m] = selectedMonth.split('-').map(Number);
    if (!y || !m) return [];
    const operationalDays = schoolSetting?.operationalDays ?? [1, 2, 3, 4, 5];
    const total = new Date(y, m, 0).getDate();
    return Array.from({ length: total }, (_, idx) => {
      const day = idx + 1;
      const dateStr = `${selectedMonth}-${String(day).padStart(2, '0')}`;
      const holiday = holidaySet.get(dateStr);
      const isOffDay = Boolean(holiday) || !operationalDays.includes(getIsoWeekday(dateStr));
      return { day, dateStr, holiday, isOffDay };
    });
  }, [selectedMonth, holidaySet, schoolSetting?.operationalDays]);

  const attMap = useMemo(() => {
    const map = new Map<string, AttendanceRecord>();
    for (const rec of attendances) {
      if (rec.attendableType === effectiveTarget) {
        map.set(`${rec.attendableId}:${rec.date}`, rec);
      }
    }
    return map;
  }, [attendances, effectiveTarget]);

  const classMap = useMemo(() => new Map(classes.map((c) => [c.id, c])), [classes]);

  const filteredEntities = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (isTeacher) {
      return teachers.filter(
        (t) =>
          t.isActive &&
          (!q || t.name.toLowerCase().includes(q) || (t.nip ?? '').toLowerCase().includes(q)),
      );
    }
    return students.filter((s) => {
      if (!s.isActive) return false;
      if (selectedClassId !== 'all' && String(s.classId) !== selectedClassId) return false;
      if (q && !s.name.toLowerCase().includes(q) && !(s.nisn ?? '').toLowerCase().includes(q)) return false;
      return true;
    });
  }, [isTeacher, teachers, students, selectedClassId, searchQuery]);

  const selectedEntity = useMemo(() => {
    return filteredEntities.find((entity) => entity.id === selectedEntityId) ?? filteredEntities[0] ?? null;
  }, [filteredEntities, selectedEntityId]);

  const selectedClassLabel =
    selectedClassId === 'all'
      ? 'Semua Kelas'
      : classMap.get(Number(selectedClassId))?.name ?? 'Semua Kelas';

  const canPreview = filteredEntities.length > 0;

  const openMatrixPreview = () => {
    if (!canPreview) return;
    setPrintPreview({ target: effectiveTarget, mode: 'matrix' });
  };

  const openTeacherHistoryPreview = () => {
    if (!isTeacher || !canPreview) return;
    setPrintPreview({ target: 'teacher', mode: 'teacher-history' });
  };

  const teacherHistoryPages = useMemo(() => {
    if (!isTeacher) return [];
    const recordsByTeacher = new Map<number, AttendanceRecord[]>();
    for (const rec of attendances) {
      if (rec.attendableType !== 'teacher') continue;
      const list = recordsByTeacher.get(rec.attendableId) ?? [];
      list.push(rec);
      recordsByTeacher.set(rec.attendableId, list);
    }
    return (filteredEntities as Teacher[]).map((teacher) => {
      const records = (recordsByTeacher.get(teacher.id) ?? [])
        .slice()
        .sort((a, b) => a.date.localeCompare(b.date));
      return {
        teacher,
        records,
        summary: summarizeRecords(records),
        subtitle: `Bulan: ${formatDisplayMonth(selectedMonth)} • ${teacher.name}${teacher.nip ? ` (PegID ${teacher.nip})` : ''}`,
      };
    });
  }, [isTeacher, filteredEntities, attendances, selectedMonth]);

  const previewMode = printPreview?.mode ?? null;
  const showMatrixPreview = previewMode === 'matrix' && canPreview;
  const showTeacherHistoryPreview =
    previewMode === 'teacher-history' && teacherHistoryPages.length > 0;

  const printSubtitle = useMemo(() => {
    const period = `Bulan: ${formatDisplayMonth(selectedMonth)}`;
    if (isTeacher) {
      return `${period} • Semua Guru • ${filteredEntities.length} guru`;
    }
    return `${period} • ${selectedClassLabel} • ${filteredEntities.length} siswa`;
  }, [isTeacher, selectedMonth, selectedClassLabel, filteredEntities.length]);

  return (
    <>
      <Head title="Rekap Bulanan" />

      <div className={`report-page monthly-report-page${printPreview ? ' print-preview-active' : ''}`}>
        {showMatrixPreview && (
          <>
            <style>{`@page { size: A4 landscape; margin: 12mm; }`}</style>

            <div className="print-only-monthly-report">
              <PrintReportHeader
                schoolSetting={schoolSetting}
                title={isTeacher ? 'Matriks Kehadiran Bulanan Guru' : 'Matriks Kehadiran Bulanan Siswa'}
                subtitle={printSubtitle}
              />
              <table className="report-print-table report-print-matrix">
                <colgroup>
                  <col style={{ width: '3.5%' }} />
                  <col style={{ width: '14.5%' }} />
                  <col style={{ width: '8.5%' }} />
                  {daysInMonth.map((d) => (
                    <col key={d.day} style={{ width: '1.9%' }} />
                  ))}
                  {(isTeacher ? [0, 1, 2, 3, 4, 5] : [0, 1, 2, 3, 4]).map((idx) => (
                    <col key={`print-sum-${idx}`} style={{ width: isTeacher ? '1.8%' : '2.2%' }} />
                  ))}
                  <col style={{ width: isTeacher ? '3.8%' : '3.6%' }} />
                </colgroup>
                <thead>
                  <tr>
                    <th scope="col">No</th>
                    <th scope="col" className="left">Nama</th>
                    <th scope="col">{isTeacher ? 'Jabatan' : 'NISN'}</th>
                    {daysInMonth.map((d) => (
                      <th
                        key={d.day}
                        scope="col"
                        className={d.isOffDay ? 'matrix-head-off' : undefined}
                      >
                        {d.day}
                      </th>
                    ))}
                    <th scope="col">H</th>
                    <th scope="col">T</th>
                    <th scope="col">S</th>
                    <th scope="col">I</th>
                    {isTeacher && <th scope="col">D</th>}
                    <th scope="col">A</th>
                    <th scope="col">%</th>
                  </tr>
                </thead>
                <tbody>
                  {filteredEntities.map((entity, idx) => {
                    const summary = summarizeEntity(entity.id, daysInMonth, attMap);
                    const identifier = isTeacher
                      ? (entity as Teacher).position || '-'
                      : (entity as Student).nisn || '-';
                    return (
                      <tr key={entity.id}>
                        <td className="center">{idx + 1}</td>
                        <td className="left">{entity.name}</td>
                        <td className="center">{identifier}</td>
                        {daysInMonth.map((d) => {
                          const rec = attMap.get(`${entity.id}:${d.dateStr}`);
                          const code = rec ? MATRIX_CODES[rec.status] : d.isOffDay ? 'L' : '-';
                          return (
                            <td key={d.dateStr} className={`code-${code}`}>
                              {code}
                            </td>
                          );
                        })}
                        <td>{summary.hadir}</td>
                        <td>{summary.terlambat}</td>
                        <td>{summary.sakit}</td>
                        <td>{summary.izin}</td>
                        {isTeacher && <td>{summary.dinas}</td>}
                        <td>{summary.alpa}</td>
                        <td>{summary.pct}</td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
              <div className="print-summary-note">
                {isTeacher
                  ? 'H = Hadir · T = Terlambat · S = Sakit · I = Izin · D = Dinas Luar · A = Alpa · L = Libur'
                  : 'H = Hadir · T = Terlambat · S = Sakit · I = Izin · A = Alpa · L = Libur'}
                {' · '}
                {isTeacher
                  ? `${filteredEntities.length} guru`
                  : `${filteredEntities.length} siswa (${selectedClassLabel})`}
              </div>
              <PrintReportFooter schoolSetting={schoolSetting} signedDateIso={today} />
            </div>
          </>
        )}
        {showTeacherHistoryPreview && (
          <>
            <style>{`@page { size: A4 portrait; margin: 12mm; }`}</style>

            {teacherHistoryPages.map((page) => (
              <div
                className="print-only-monthly-report print-teacher-page"
                key={page.teacher.id}
              >
                <PrintReportHeader
                  schoolSetting={schoolSetting}
                  title="Riwayat Kehadiran Harian Guru"
                  subtitle={page.subtitle}
                />
                <table className="report-print-table">
                  <thead>
                    <tr>
                      <th scope="col">No</th>
                      <th scope="col">Tanggal</th>
                      <th scope="col">Masuk</th>
                      <th scope="col">Pulang</th>
                      <th scope="col">Status</th>
                      <th scope="col">Catatan</th>
                    </tr>
                  </thead>
                  <tbody>
                    {page.records.length === 0 ? (
                      <tr>
                        <td colSpan={6} style={{ textAlign: 'center' }}>
                          Tidak ada data pada periode yang dipilih.
                        </td>
                      </tr>
                    ) : (
                      page.records.map((rec, idx) => (
                        <tr key={rec.id}>
                          <td className="center">{idx + 1}</td>
                          <td>{formatDisplayDate(rec.date)}</td>
                          <td className="center">{rec.checkIn || '-'}</td>
                          <td className="center">{rec.checkOut || '-'}</td>
                          <td>{STATUS_LABELS[rec.status]}</td>
                          <td>{rec.notes || '-'}</td>
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
                <div className="print-summary-note">
                  Rekap Bulan Ini — Hadir: {page.summary.hadir} · Terlambat:{' '}
                  {page.summary.terlambat} · Sakit: {page.summary.sakit} · Izin:{' '}
                  {page.summary.izin} · Dinas Luar: {page.summary.dinas} · Alpa:{' '}
                  {page.summary.alpa}
                </div>
                <PrintReportFooter schoolSetting={schoolSetting} signedDateIso={today} />
              </div>
            ))}
          </>
        )}
        <div className="page-header no-print">
          <div>
            <h1 className="page-title">Rekap Bulanan</h1>
          </div>
        </div>

        <section className="panel-table">
          <div className="panel-table-head">
            <div className="panel-table-filters no-print" role="region" aria-label="Filter Rekap Bulanan">
              <div className="field filter-input-period">
                <label htmlFor="monthly-month" className="visually-hidden">Bulan</label>
                <MonthPickerInput
                  id="monthly-month"
                  value={selectedMonth}
                  ariaLabel="Bulan rekap"
                  onChange={(nextMonth) => {
                    setSelectedMonth(nextMonth);
                    navigateMonthly({ month: nextMonth });
                  }}
                />
              </div>

              {!isWali && (
                <div className="field filter-select-class">
                  <label htmlFor="monthly-target" className="visually-hidden">Sasaran</label>
                  <select
                    id="monthly-target"
                    className="control-input"
                    value={effectiveTarget}
                    onChange={(e) => {
                      const nextTarget = e.target.value as AttendableType;
                      navigateMonthly({ target: nextTarget });
                    }}
                  >
                    <option value="teacher">Guru</option>
                    <option value="student">Siswa</option>
                  </select>
                </div>
              )}

              {!isTeacher && (
                <div className="field filter-select-class">
                  <label htmlFor="monthly-class" className="visually-hidden">Kelas</label>
                  <select
                    id="monthly-class"
                    className="control-input"
                    value={selectedClassId}
                    onChange={(e) => {
                      const nextClassId = e.target.value;
                      setSelectedClassId(nextClassId);
                      navigateMonthly({ classId: nextClassId });
                    }}
                  >
                    {!isWali && <option value="all">Semua Kelas</option>}
                    {classes.map((c) => (
                      <option key={c.id} value={String(c.id)}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </div>
              )}

              <search className="field filter-search">
                <label htmlFor="monthly-search" className="visually-hidden">Cari</label>
                <input
                  id="monthly-search"
                  type="search"
                  className="control-input"
                  placeholder={isTeacher ? 'Cari nama...' : 'Cari nama atau NISN...'}
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                />
              </search>
            </div>
            <div className="page-actions panel-table-actions no-print">
              {isTeacher && (
                <button
                  type="button"
                  className="btn btn-tonal"
                  disabled={!canPreview}
                  onClick={openMatrixPreview}
                  aria-label={`Pratinjau PDF matriks ${filteredEntities.length} guru`}
                  title={`Pratinjau PDF matriks ${filteredEntities.length} guru`}
                >
                  <GridFour size={18} className="icon-blue" aria-hidden="true" />
                  <span>PDF Matriks</span>
                </button>
              )}
              <button
                type="button"
                className="btn"
                disabled={!canPreview}
                onClick={isTeacher ? openTeacherHistoryPreview : openMatrixPreview}
                aria-label={
                  isTeacher
                    ? `Pratinjau PDF rekap per guru ${filteredEntities.length} guru`
                    : `Pratinjau PDF matriks ${filteredEntities.length} siswa`
                }
                title={
                  isTeacher
                    ? `Pratinjau PDF rekap per guru ${filteredEntities.length} guru`
                    : `Pratinjau PDF matriks ${filteredEntities.length} siswa`
                }
              >
                <FilePdf size={18} className="icon-red" aria-hidden="true" />
                <span>{isTeacher ? 'PDF Per Guru' : 'PDF Matriks'}</span>
              </button>
            </div>
          </div>

          <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel rekap bulanan">
            <table className="report-table report-table-monthly">
              <colgroup>
                <col style={{ width: '4%' }} />
                <col
                  className={isTeacher ? 'col-nama-guru' : undefined}
                  style={{ width: isTeacher ? '19%' : '22%' }}
                />
                {!isTeacher && <col style={{ width: '10.5%' }} />}
                <col
                  className={isTeacher ? 'col-jabatan' : undefined}
                  style={{ width: isTeacher ? '19%' : '12%' }}
                />
                <col style={{ width: '8%' }} />
                <col style={{ width: isTeacher ? '9%' : '9.5%' }} />
                <col style={{ width: '7.5%' }} />
                <col style={{ width: '7.5%' }} />
                {isTeacher && <col style={{ width: '7.5%' }} />}
                <col style={{ width: '7.5%' }} />
                <col style={{ width: isTeacher ? '11%' : '11.5%' }} />
              </colgroup>
              <thead>
                <tr>
                  <th scope="col">No</th>
                  <th scope="col" className={isTeacher ? 'col-nama-guru' : undefined}>Nama</th>
                  {!isTeacher && <th scope="col">NISN</th>}
                  <th scope="col" className={isTeacher ? 'col-jabatan' : undefined}>
                    {isTeacher ? 'Jabatan' : 'Kelas'}
                  </th>
                  <th scope="col" className="col-num-center">Hadir</th>
                  <th scope="col" className="col-num-center">Terlambat</th>
                  <th scope="col" className="col-num-center">Sakit</th>
                  <th scope="col" className="col-num-center">Izin</th>
                  {isTeacher && <th scope="col" className="col-num-center">Dinas</th>}
                  <th scope="col" className="col-num-center">Alpa</th>
                  <th scope="col" className="col-num-right">% Kehadiran</th>
                </tr>
              </thead>
              <tbody>
                {filteredEntities.length === 0 ? (
                  <tr>
                    <td colSpan={10} style={{ textAlign: 'center', padding: '1.5rem' }}>
                      Belum ada data {isTeacher ? 'guru' : 'siswa'} yang cocok.
                    </td>
                  </tr>
                ) : (
                  filteredEntities.map((entity, idx) => {
                    const summary = summarizeEntity(entity.id, daysInMonth, attMap);
                    const group = isTeacher
                      ? (entity as Teacher).position || '-'
                      : classMap.get((entity as Student).classId)?.name ?? '-';
                    const isSelected = selectedEntity?.id === entity.id;
                    return (
                      <tr
                        key={entity.id}
                        className={`is-selectable${isSelected ? ' is-selected' : ''}`}
                        tabIndex={0}
                        onClick={() => setSelectedEntityId(entity.id)}
                        onKeyDown={(e) => {
                          if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            setSelectedEntityId(entity.id);
                          }
                        }}
                      >
                        <td className="num">{idx + 1}</td>
                        <td className={isTeacher ? 'cell-wrap col-nama-guru' : 'cell-wrap'} style={{ fontWeight: 600 }}>
                          <span className="col-equal-text">{entity.name}</span>
                        </td>
                        {!isTeacher && <td className="num">{(entity as Student).nisn || '-'}</td>}
                        <td className={isTeacher ? 'cell-wrap col-jabatan' : 'cell-wrap'}>
                          <span className="col-equal-text">{group}</span>
                        </td>
                        <td className="num col-num-center">{summary.hadir}</td>
                        <td className="num col-num-center">{summary.terlambat}</td>
                        <td className="num col-num-center">{summary.sakit}</td>
                        <td className="num col-num-center">{summary.izin}</td>
                        {isTeacher && <td className="num col-num-center">{summary.dinas}</td>}
                        <td className="num col-num-center">{summary.alpa}</td>
                        <td className="num col-num-right">{summary.pct}</td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>

          <div className="panel-table-foot num">
            <span>
              {filteredEntities.length} {isTeacher ? 'guru' : 'siswa'}
            </span>
            <span>{formatDisplayMonth(selectedMonth)}</span>
          </div>
        </section>
      </div>

    </>
  );
}
