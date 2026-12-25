import { Head, Link, usePage } from '@inertiajs/react';
import {
  ArrowLeft,
  Printer,
} from '@phosphor-icons/react';
import { useMemo, useState } from 'react';
import { PrintReportFooter, PrintReportHeader } from '../components/PrintReportHeader';
import { getTodayIso } from '../services/date';
import { SharedPageProps } from '../types/attendance';

interface RecapSubject {
  mapel: string;
  hours: number;
  days: string[];
}

interface RecapClass {
  name: string;
  totalHours: number;
  subjects: RecapSubject[];
}

interface RecapRow {
  teacherId: number;
  teacherName: string;
  teacherNip: string | null;
  teacherPosition: string;
  teacherActive: boolean;
  classes: RecapClass[];
  totalHours: number;
  classCount: number;
  subjectCount: number;
}

interface TeachingScheduleRecapProps extends SharedPageProps {
  recap: RecapRow[];
}

function buildSearchText(row: RecapRow): string {
  const parts: string[] = [
    row.teacherName,
    row.teacherNip ?? '',
    row.teacherPosition,
  ];

  for (const kelas of row.classes) {
    parts.push(kelas.name);
    for (const subject of kelas.subjects) {
      parts.push(subject.mapel, ...subject.days);
    }
  }

  return parts.join(' ').toLowerCase();
}

export default function TeachingScheduleRecapPage() {
  const { props } = usePage<TeachingScheduleRecapProps>();
  const { auth, recap, schoolSetting, activeAcademicYear } = props;
  const canManageSchedules = auth.user?.role === 'admin' || Boolean(auth.user?.isWakaKurikulum);
  const [search, setSearch] = useState('');

  const filteredRecap = useMemo(() => {
    const query = search.trim().toLowerCase();
    if (!query) return recap;

    return recap.filter((row) => buildSearchText(row).includes(query));
  }, [recap, search]);

  const filteredSummary = useMemo(() => {
    const classNames = new Set<string>();
    let totalHours = 0;
    let totalClassSlots = 0;

    for (const row of filteredRecap) {
      totalHours += row.totalHours;
      totalClassSlots += row.classCount;
      for (const kelas of row.classes) {
        classNames.add(kelas.name.trim().toLowerCase());
      }
    }

    return {
      teacherCount: filteredRecap.length,
      classCount: classNames.size,
      totalClassSlots,
      totalHours,
    };
  }, [filteredRecap]);

  const yearLabel = activeAcademicYear
    ? `Tahun Ajaran ${activeAcademicYear.name} (${activeAcademicYear.semester === 'genap' ? 'Genap' : 'Ganjil'})`
    : '';
  const printSubtitle = ['Total Jam Mengajar per Guru', yearLabel]
    .filter(Boolean)
    .join(' · ');
  const todayIso = getTodayIso();

  return (
    <>
      <Head title="Rekap Jadwal Mengajar" />
      <style>{`@page { size: A4 portrait; margin: 12mm; }`}</style>

      <div className="report-page">
        <PrintReportHeader
          schoolSetting={schoolSetting}
          title="Rekap Jadwal Mengajar"
          subtitle={printSubtitle}
        />

        <div className="page-header no-print">
          <div className="schedule-page-title-row">
            <h1 className="page-title">Rekap Jadwal Mengajar</h1>
          </div>
          {canManageSchedules && (
            <div className="page-actions">
              <Link href="/teaching-schedules" className="btn btn-sm">
                <ArrowLeft size={16} aria-hidden="true" />
                <span>Jadwal Mengajar</span>
              </Link>
            </div>
          )}
        </div>

        <section className="panel-table">
          <div className="panel-table-head">
            <div
              className="panel-table-filters no-print"
              role="region"
              aria-label="Filter Rekap Jadwal Mengajar"
            >
              <search className="field filter-search">
                <label htmlFor="recap-search" className="visually-hidden">
                  Cari guru, PegID, kelas, atau mata pelajaran
                </label>
                <input
                  id="recap-search"
                  type="search"
                  className="control-input"
                  placeholder="Cari guru, PegID, kelas, atau mapel..."
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                />
              </search>
            </div>
            <div className="page-actions panel-table-actions no-print">
              <button
                type="button"
                className="btn"
                onClick={() => window.print()}
                aria-label="Cetak Rekap Jadwal Mengajar"
                title="Cetak"
              >
                <Printer size={18} className="icon-indigo" aria-hidden="true" />
                <span>Cetak</span>
              </button>
            </div>
          </div>

          <div
            className="table-wrapper"
            tabIndex={0}
            role="region"
            aria-label="Tabel rekap jadwal mengajar"
          >
            <table className="report-table teaching-recap-table">
              <colgroup>
                <col style={{ width: '3.5rem' }} />
                <col style={{ width: '21%' }} />
                <col />
                <col style={{ width: '7.5rem' }} />
                <col style={{ width: '10rem' }} />
              </colgroup>
              <thead>
                <tr>
                  <th scope="col">No</th>
                  <th scope="col">Nama Guru</th>
                  <th scope="col">Kelas yang Diajar</th>
                  <th scope="col" className="col-num-center">
                    Jumlah Kelas
                  </th>
                  <th scope="col" className="col-num-right">
                    Total Jam Mengajar
                  </th>
                </tr>
              </thead>
              <tbody>
                {filteredRecap.length === 0 ? (
                  <tr>
                    <td colSpan={5} style={{ textAlign: 'center', padding: '1.5rem' }}>
                      {recap.length === 0
                        ? 'Belum ada data guru untuk direkap.'
                        : 'Tidak ada guru yang cocok dengan pencarian.'}
                    </td>
                  </tr>
                ) : (
                  filteredRecap.map((row, idx) => (
                    <tr key={row.teacherId}>
                      <td className="num">{idx + 1}</td>
                      <td className="cell-wrap">
                        <div className="recap-teacher-head">
                          <span className="recap-teacher-name">{row.teacherName}</span>
                          {!row.teacherActive && (
                            <span className="status-tag" data-tone="neutral">
                              Nonaktif
                            </span>
                          )}
                        </div>
                        <div className="cell-sub">{row.teacherPosition}</div>
                        <div className="cell-sub recap-pegid">PegID: {row.teacherNip || '-'}</div>
                      </td>
                      <td className="recap-classes-cell">
                        {row.classes.length === 0 ? (
                          <span className="recap-empty">Belum ada jadwal mengajar.</span>
                        ) : (
                          <div className="recap-class-list">
                            {row.classes.map((kelas) => (
                              <div key={kelas.name} className="recap-class-group">
                                <div className="recap-class-head">
                                  <span className="recap-class-name">{kelas.name}</span>
                                  <span className="recap-class-hours num">
                                    {kelas.totalHours} jam
                                  </span>
                                </div>
                                <div className="recap-subject-list">
                                  {kelas.subjects.map((subject) => (
                                    <div key={subject.mapel} className="recap-subject-row">
                                      <span className="recap-subject-name">{subject.mapel}</span>
                                      <span className="recap-subject-meta num">
                                        {subject.hours} jam
                                        {subject.days.length > 0
                                          ? ` · ${subject.days.join(', ')}`
                                          : ''}
                                      </span>
                                    </div>
                                  ))}
                                </div>
                              </div>
                            ))}
                          </div>
                        )}
                      </td>
                      <td className="num col-num-center">{row.classCount}</td>
                      <td className="col-num-right">
                        <span className="recap-total-hours num">{row.totalHours}</span>
                        <span className="recap-total-unit"> jam</span>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
              {filteredRecap.length > 0 && (
                <tfoot>
                  <tr className="table-summary-row">
                    <td colSpan={2}>Total ({filteredSummary.teacherCount} guru)</td>
                    <td>{filteredSummary.classCount} kelas diajar</td>
                    <td className="col-num-center">{filteredSummary.totalClassSlots}</td>
                    <td className="col-num-right">
                      <span className="num">{filteredSummary.totalHours}</span> jam
                    </td>
                  </tr>
                </tfoot>
              )}
            </table>
          </div>

          <div className="panel-table-foot num">
            <span>
              Menampilkan {filteredRecap.length} dari {recap.length} guru
            </span>
            <span>
              {filteredSummary.classCount} kelas · {filteredSummary.totalHours} jam pelajaran / minggu
            </span>
          </div>
        </section>

        <PrintReportFooter schoolSetting={schoolSetting} signedDateIso={todayIso} />
      </div>
    </>
  );
}
