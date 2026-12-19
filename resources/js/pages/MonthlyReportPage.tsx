import { Head, router, usePage } from '@inertiajs/react';
import { Eye, FilePdf } from '@phosphor-icons/react';
import { useEffect, useMemo, useState } from 'react';
import { MonthPickerInput } from '../components/DatePickerInput';
import { NativeDialog } from '../components/NativeDialog';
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
  const [matrixTarget, setMatrixTarget] = useState<{ type: AttendableType; id: number } | null>(null);
  const [printTarget, setPrintTarget] = useState<{ type: AttendableType; id: number } | null>(null);
  const [selectedEntityId, setSelectedEntityId] = useState<number | null>(null);

  useEffect(() => {
    if (!filters) return;
    setSelectedMonth(filters.month);
    setSelectedClassId(filters.classId);
  }, [filters]);

  useEffect(() => {
    if (!printTarget) return;
    const handleAfterPrint = () => setPrintTarget(null);
    window.addEventListener('afterprint', handleAfterPrint);
    const timer = window.setTimeout(() => window.print(), 60);
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener('afterprint', handleAfterPrint);
    };
  }, [printTarget]);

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

  const holidaySet = useMemo(() => new Map(holidays.map((h) => [h.date, h])), [holidays]);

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

  const viewingEntity = useMemo(() => {
    if (!matrixTarget) return null;
    return matrixTarget.type === 'teacher'
      ? teachers.find((t) => t.id === matrixTarget.id) ?? null
      : students.find((s) => s.id === matrixTarget.id) ?? null;
  }, [matrixTarget, teachers, students]);

  const viewingSummary = useMemo(() => {
    if (!viewingEntity) return null;
    return summarizeEntity(viewingEntity.id, daysInMonth, attMap);
  }, [viewingEntity, daysInMonth, attMap]);

  const openPrintPreview = (type: AttendableType, entity?: { id: number } | null) => {
    setMatrixTarget(null);
    setPrintTarget({ type, id: entity?.id ?? 0 });
  };

  const printEntity = useMemo(() => {
    if (!printTarget) return null;
    return printTarget.type === 'teacher'
      ? teachers.find((t) => t.id === printTarget.id) ?? null
      : students.find((s) => s.id === printTarget.id) ?? null;
  }, [printTarget, teachers, students]);

  const printTeacherPages = useMemo(() => {
    if (!printTarget || printTarget.type !== 'teacher') return [];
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
  }, [printTarget, filteredEntities, attendances, selectedMonth]);

  const selectedClassLabel =
    selectedClassId === 'all'
      ? 'Semua Kelas'
      : classMap.get(Number(selectedClassId))?.name ?? 'Semua Kelas';

  const printSubtitle = useMemo(() => {
    if (!printTarget) return '';
    const period = `Bulan: ${formatDisplayMonth(selectedMonth)}`;
    if (printTarget.type === 'teacher') {
      if (!printEntity) return '';
      const teacher = printEntity as Teacher;
      return `${period} • ${teacher.name}${teacher.nip ? ` (PegID ${teacher.nip})` : ''}`;
    }
    return `${period} • ${selectedClassLabel} • ${filteredEntities.length} siswa`;
  }, [printTarget, printEntity, selectedMonth, selectedClassLabel, filteredEntities.length]);

  const canPreview = isTeacher ? selectedEntity !== null : filteredEntities.length > 0;

  const openMatrixPreview = () => {
    if (isTeacher) {
      if (selectedEntity) setMatrixTarget({ type: 'teacher', id: selectedEntity.id });
    } else if (filteredEntities.length > 0) {
      setMatrixTarget({ type: 'student', id: filteredEntities[0].id });
    }
  };

  const openPdfPreview = () => {
    if (isTeacher) {
      if (selectedEntity) openPrintPreview('teacher', selectedEntity);
    } else if (filteredEntities.length > 0) {
      openPrintPreview('student', filteredEntities[0]);
    }
  };

  return (
    <>
      <Head title="Rekap Bulanan" />

      <div className={`report-page monthly-report-page${printTarget ? ' print-preview-active' : ''}`}>
        {printTarget && (printTarget.type === 'teacher' ? printTeacherPages.length > 0 : filteredEntities.length > 0) && (
          <>
            <style>{`@page { size: A4 ${printTarget.type === 'student' ? 'landscape' : 'portrait'}; margin: 12mm; }`}</style>

            {printTarget.type === 'teacher' &&
              printTeacherPages.map((page) => (
                <div className="print-only-monthly-report print-teacher-page" key={page.teacher.id}>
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
                    Rekap Bulan Ini — Hadir: {page.summary.hadir} · Terlambat: {page.summary.terlambat} · Sakit: {page.summary.sakit} · Izin: {page.summary.izin} · Dinas Luar: {page.summary.dinas} · Alpa: {page.summary.alpa}
                  </div>
                  <PrintReportFooter schoolSetting={schoolSetting} signedDateIso={today} />
                </div>
              ))}

            {printTarget.type === 'student' && (
              <div className="print-only-monthly-report">
                <PrintReportHeader
                  schoolSetting={schoolSetting}
                  title="Rekap Kehadiran Bulanan Siswa"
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
                    <col style={{ width: '2.2%' }} />
                    <col style={{ width: '2.2%' }} />
                    <col style={{ width: '2.2%' }} />
                    <col style={{ width: '2.2%' }} />
                    <col style={{ width: '2.2%' }} />
                    <col style={{ width: '3.6%' }} />
                  </colgroup>
                  <thead>
                    <tr>
                      <th scope="col">No</th>
                      <th scope="col" className="left">Nama</th>
                      <th scope="col">NISN</th>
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
                      <th scope="col">A</th>
                      <th scope="col">%</th>
                    </tr>
                  </thead>
                  <tbody>
                    {filteredEntities.map((entity, idx) => {
                      const student = entity as Student;
                      const summary = summarizeEntity(entity.id, daysInMonth, attMap);
                      return (
                        <tr key={entity.id}>
                          <td className="center">{idx + 1}</td>
                          <td className="left">{student.name}</td>
                          <td className="center">{student.nisn || '-'}</td>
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
                          <td>{summary.alpa}</td>
                          <td>{summary.pct}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
                <div className="print-summary-note">
                  H = Hadir · T = Terlambat · S = Sakit · I = Izin · A = Alpa · L = Libur
                  {' · '}
                  {filteredEntities.length} siswa ({selectedClassLabel})
                </div>
                <PrintReportFooter schoolSetting={schoolSetting} signedDateIso={today} />
              </div>
            )}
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
              <button
                type="button"
                className="btn btn-tonal btn-icon-only"
                disabled={!canPreview}
                onClick={openMatrixPreview}
                aria-label={
                  isTeacher
                    ? selectedEntity
                      ? `Lihat matriks ${selectedEntity.name}`
                      : 'Lihat matriks'
                    : 'Lihat matriks siswa'
                }
                title={
                  isTeacher
                    ? selectedEntity
                      ? `Lihat matriks ${selectedEntity.name}`
                      : 'Pilih baris terlebih dahulu'
                    : `Lihat matriks ${filteredEntities.length} siswa`
                }
              >
                <md-ripple />
                <Eye size={20} className="icon-blue" aria-hidden="true" />
              </button>
              <button
                type="button"
                className="btn btn-icon-only"
                disabled={!canPreview}
                onClick={openPdfPreview}
                aria-label={
                  isTeacher
                    ? selectedEntity
                      ? `Pratinjau PDF ${selectedEntity.name}`
                      : 'Pratinjau PDF'
                    : 'Pratinjau PDF daftar siswa'
                }
                title={
                  isTeacher
                    ? selectedEntity
                      ? `Pratinjau PDF ${selectedEntity.name}`
                      : 'Pilih baris terlebih dahulu'
                    : `Pratinjau PDF ${filteredEntities.length} siswa`
                }
              >
                <md-ripple />
                <FilePdf size={20} className="icon-red" aria-hidden="true" />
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

      <NativeDialog
        open={
          matrixTarget !== null &&
          (matrixTarget.type === 'teacher' ? viewingEntity !== null : filteredEntities.length > 0)
        }
        onClose={() => setMatrixTarget(null)}
        className="monthly-matrix-shell"
        title={
          matrixTarget?.type === 'student'
            ? `Matriks Rekap Bulanan Siswa — ${formatDisplayMonth(selectedMonth)}`
            : `Matriks Rekap Bulanan — ${formatDisplayMonth(selectedMonth)}`
        }
        footer={
          matrixTarget &&
          (matrixTarget.type === 'teacher' ? viewingEntity : filteredEntities.length > 0) ? (
            <>
              <button type="button" className="btn" onClick={() => setMatrixTarget(null)}>
                Tutup
              </button>
              <button
                type="button"
                className="btn btn-primary"
                onClick={() =>
                  openPrintPreview(
                    matrixTarget.type,
                    matrixTarget.type === 'teacher' ? viewingEntity : filteredEntities[0],
                  )
                }
              >
                <FilePdf size={17} aria-hidden="true" />
                <span>Pratinjau PDF</span>
              </button>
            </>
          ) : null
        }
      >
        {matrixTarget?.type === 'teacher' && viewingEntity && viewingSummary && (
          <div className="monthly-matrix-dialog">
            <div className="monthly-matrix-meta">
              <strong>{viewingEntity.name}</strong>
              <div className="cell-sub">
                {`PegID ${(viewingEntity as Teacher).nip || '-'} · ${(viewingEntity as Teacher).position || '-'}`}
              </div>
            </div>

            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Matriks kehadiran bulanan">
              <table className="report-table report-matrix-table">
                <thead>
                  <tr>
                    {daysInMonth.map((d) => (
                      <th
                        key={d.day}
                        scope="col"
                        className="matrix-col-head"
                        data-off-day={d.isOffDay ? 'true' : undefined}
                        title={d.holiday?.name ?? (d.isOffDay ? 'Hari non-operasional' : undefined)}
                      >
                        <span className="num">{d.day}</span>
                      </th>
                    ))}
                    <th scope="col" className="matrix-col-head">H</th>
                    <th scope="col" className="matrix-col-head">T</th>
                    <th scope="col" className="matrix-col-head">S</th>
                    <th scope="col" className="matrix-col-head">I</th>
                    <th scope="col" className="matrix-col-head">D</th>
                    <th scope="col" className="matrix-col-head">A</th>
                    <th scope="col" className="matrix-col-head col-num-right" style={{ inlineSize: '3.75rem' }}>%</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    {daysInMonth.map((d) => {
                      const rec = attMap.get(`${viewingEntity.id}:${d.dateStr}`);
                      const code = rec ? MATRIX_CODES[rec.status] : d.isOffDay ? 'L' : '·';
                      return (
                        <td key={d.dateStr} className="matrix-cell" data-code={code} title={rec ? rec.status : undefined}>
                          {code}
                        </td>
                      );
                    })}
                    <td className="num matrix-cell">{viewingSummary.hadir}</td>
                    <td className="num matrix-cell">{viewingSummary.terlambat}</td>
                    <td className="num matrix-cell">{viewingSummary.sakit}</td>
                    <td className="num matrix-cell">{viewingSummary.izin}</td>
                    <td className="num matrix-cell">{viewingSummary.dinas}</td>
                    <td className="num matrix-cell">{viewingSummary.alpa}</td>
                    <td className="num col-num-right" style={{ whiteSpace: 'nowrap' }}>
                      {viewingSummary.pct}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div className="panel-table-foot">
              <span className="num">
                H Hadir · T Terlambat · S Sakit · I Izin · D Dinas · A Alpa · L Libur
              </span>
              <span className="num">Total {viewingSummary.total} hari tercatat</span>
            </div>
          </div>
        )}

        {matrixTarget?.type === 'student' && filteredEntities.length > 0 && (
          <div className="monthly-matrix-dialog">
            <div className="monthly-matrix-meta">
              <strong>{selectedClassLabel}</strong>
              <div className="cell-sub">
                {filteredEntities.length} siswa · {formatDisplayMonth(selectedMonth)}
              </div>
            </div>

            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Matriks kehadiran siswa">
              <table className="report-table report-matrix-table report-matrix-students">
                <thead>
                  <tr>
                    <th scope="col" className="matrix-student-head">No</th>
                    <th scope="col" className="matrix-student-head">Nama</th>
                    <th scope="col" className="matrix-student-head">NISN</th>
                    {daysInMonth.map((d) => (
                      <th
                        key={d.day}
                        scope="col"
                        className="matrix-col-head"
                        data-off-day={d.isOffDay ? 'true' : undefined}
                        title={d.holiday?.name ?? (d.isOffDay ? 'Hari non-operasional' : undefined)}
                      >
                        <span className="num">{d.day}</span>
                      </th>
                    ))}
                    <th scope="col" className="matrix-col-head">H</th>
                    <th scope="col" className="matrix-col-head">T</th>
                    <th scope="col" className="matrix-col-head">S</th>
                    <th scope="col" className="matrix-col-head">I</th>
                    <th scope="col" className="matrix-col-head">A</th>
                    <th scope="col" className="matrix-col-head col-num-right" style={{ inlineSize: '3.75rem' }}>%</th>
                  </tr>
                </thead>
                <tbody>
                  {filteredEntities.map((entity, idx) => {
                    const student = entity as Student;
                    const summary = summarizeEntity(student.id, daysInMonth, attMap);
                    return (
                      <tr key={student.id}>
                        <td className="num matrix-student-cell">{idx + 1}</td>
                        <td className="matrix-student-cell" style={{ fontWeight: 600 }}>{student.name}</td>
                        <td className="num matrix-student-cell">{student.nisn || '-'}</td>
                        {daysInMonth.map((d) => {
                          const rec = attMap.get(`${student.id}:${d.dateStr}`);
                          const code = rec ? MATRIX_CODES[rec.status] : d.isOffDay ? 'L' : '·';
                          return (
                            <td key={d.dateStr} className="matrix-cell" data-code={code} title={rec ? rec.status : undefined}>
                              {code}
                            </td>
                          );
                        })}
                        <td className="num matrix-cell">{summary.hadir}</td>
                        <td className="num matrix-cell">{summary.terlambat}</td>
                        <td className="num matrix-cell">{summary.sakit}</td>
                        <td className="num matrix-cell">{summary.izin}</td>
                        <td className="num matrix-cell">{summary.alpa}</td>
                        <td className="num col-num-right" style={{ whiteSpace: 'nowrap' }}>
                          {summary.pct}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>

            <div className="panel-table-foot">
              <span className="num">
                H Hadir · T Terlambat · S Sakit · I Izin · A Alpa · L Libur
              </span>
              <span className="num">{filteredEntities.length} siswa</span>
            </div>
          </div>
        )}
      </NativeDialog>
    </>
  );
}
