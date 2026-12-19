import { Head, usePage } from '@inertiajs/react';
import {
  AirplaneTilt,
  ClockCountdown,
  FirstAid,
  NotePencil,
  UserCheck,
  UserMinus,
  Users,
  WarningCircle,
} from '@phosphor-icons/react';
import { useMemo, useState } from 'react';
import { SortableTh } from '../components/SortableTh';
import { StatusTag } from '../components/StatusTag';
import {
  ActivitySortKey,
  ActivitySortState,
  nextActivitySort,
  sortActivityRecords,
} from '../services/activitySort';
import {
  AttendanceRecord,
  Classroom,
  Holiday,
  SharedPageProps,
  Student,
  Teacher,
} from '../types/attendance';

interface DashboardProps extends SharedPageProps {
  today: string;
  teachers: Teacher[];
  classes: Classroom[];
  students: Student[];
  todayAttendances: AttendanceRecord[];
  todayHoliday: Holiday | null;
}

type ActivityMode = 'teacher' | 'student';

export default function DashboardPage() {
  const { props } = usePage<DashboardProps>();
  const { auth, teachers, classes, students, todayAttendances, todayHoliday } = props;
  const currentUser = auth.user;

  const isWali = currentUser?.role === 'wali_kelas';

  const [search, setSearch] = useState('');
  const [sort, setSort] = useState<ActivitySortState>(null);
  const [mode, setMode] = useState<ActivityMode>(isWali ? 'student' : 'teacher');

  const stats = useMemo(() => {
    const teacherAtt = todayAttendances.filter((a) => a.attendableType === 'teacher');
    const studentAtt = todayAttendances.filter((a) => a.attendableType === 'student');

    const countPresent = (list: AttendanceRecord[]) =>
      list.filter((a) => a.status === 'hadir' || a.status === 'terlambat').length;
    const countLate = (list: AttendanceRecord[]) =>
      list.filter((a) => a.status === 'terlambat').length;
    const countStatus = (status: AttendanceRecord['status']) =>
      todayAttendances.filter((a) => a.status === status).length;

    const absenceBreakdown = {
      sakit: countStatus('sakit'),
      izin: countStatus('izin'),
      dinas: countStatus('dinas'),
      alpa: countStatus('alpa'),
    };

    return {
      totalTeachers: teachers.length,
      teachersPresent: countPresent(teacherAtt),
      totalStudents: students.length,
      studentsPresent: countPresent(studentAtt),
      lateCount: countLate(todayAttendances),
      absenceBreakdown,
    };
  }, [teachers, students, todayAttendances]);

  const classMap = useMemo(() => new Map(classes.map((c) => [c.id, c])), [classes]);
  const teacherMap = useMemo(() => new Map(teachers.map((t) => [t.id, t])), [teachers]);
  const studentMap = useMemo(() => new Map(students.map((s) => [s.id, s])), [students]);

  const teacherRecords = useMemo(
    () => todayAttendances.filter((rec) => rec.attendableType === 'teacher'),
    [todayAttendances],
  );
  const studentRecords = useMemo(
    () => todayAttendances.filter((rec) => rec.attendableType === 'student'),
    [todayAttendances],
  );

  const modeRecords = mode === 'teacher' ? teacherRecords : studentRecords;
  const isTeacherMode = mode === 'teacher';
  const groupLabel = isTeacherMode ? 'Jabatan' : 'Kelas';
  const searchPlaceholder = isTeacherMode ? 'Cari nama guru...' : 'Cari nama siswa...';

  const filteredRecords = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return modeRecords;
    return modeRecords.filter((rec) => {
      const person = isTeacherMode
        ? teacherMap.get(rec.attendableId)
        : studentMap.get(rec.attendableId);
      return person?.name.toLowerCase().includes(q);
    });
  }, [modeRecords, search, isTeacherMode, teacherMap, studentMap]);

  const visibleRecords = useMemo(
    () =>
      sortActivityRecords(filteredRecords, sort, {
        name: (rec) => {
          const person = isTeacherMode
            ? teacherMap.get(rec.attendableId)
            : studentMap.get(rec.attendableId);
          return person?.name ?? '';
        },
        group: (rec) => {
          if (isTeacherMode) {
            return teacherMap.get(rec.attendableId)?.position ?? '';
          }
          const student = studentMap.get(rec.attendableId);
          return (student && classMap.get(student.classId)?.name) ?? '';
        },
      }),
    [filteredRecords, sort, isTeacherMode, teacherMap, studentMap, classMap],
  );

  const toggleSort = (key: ActivitySortKey) =>
    setSort((prev) => nextActivitySort(prev, key));

  const switchMode = (next: ActivityMode) => {
    if (next === mode) return;
    setMode(next);
    setSearch('');
    setSort(null);
  };

  const emptyMessage = isTeacherMode
    ? teacherRecords.length === 0
      ? 'Belum ada aktivitas guru hari ini.'
      : 'Tidak ada guru yang cocok dengan pencarian.'
    : studentRecords.length === 0
      ? 'Belum ada aktivitas siswa hari ini.'
      : 'Tidak ada siswa yang cocok dengan pencarian.';

  return (
    <>
      <Head title="Dashboard" />

      <div className="report-page">
        <div className="page-header">
          <div>
            <h1 className="page-title">Ringkasan Kehadiran Hari Ini</h1>
          </div>
        </div>

        {todayHoliday && (
          <div className="feedback-card" data-tone="warn" role="status">
            <WarningCircle size={20} weight="fill" aria-hidden="true" />
            <span>
              <strong>Hari Libur: {todayHoliday.name}</strong> — Pemindaian dan Generate Alpa otomatis dinonaktifkan.
            </span>
          </div>
        )}

        <div className={`stat-strip ${isWali ? 'grid-3' : 'grid-4'}`} role="region" aria-label="Ringkasan kehadiran">
          {!isWali && (
            <article className="stat-card">
              <div className="stat-top">
                <span className="stat-label">Guru Hadir</span>
                <span className="stat-icon" data-tone="ok">
                  <UserCheck size={18} aria-hidden="true" />
                </span>
              </div>
              <div className="stat-value num">
                {stats.teachersPresent} / {stats.totalTeachers}
              </div>
            </article>
          )}

          <article className="stat-card">
            <div className="stat-top">
              <span className="stat-label">{isWali ? 'Siswa Perwalian Hadir' : 'Siswa Hadir'}</span>
              <span className="stat-icon" data-tone="info">
                <Users size={18} aria-hidden="true" />
              </span>
            </div>
            <div className="stat-value num">
              {stats.studentsPresent} / {stats.totalStudents}
            </div>
          </article>

          <article className="stat-card">
            <div className="stat-top">
              <span className="stat-label">Terlambat</span>
              <span className="stat-icon" data-tone="warn">
                <ClockCountdown size={18} aria-hidden="true" />
              </span>
            </div>
            <div className="stat-value num">{stats.lateCount}</div>
          </article>

          <article className="stat-card">
            <div className="stat-top">
              <span className="stat-label">Sakit</span>
              <span className="stat-icon" data-tone="err">
                <FirstAid size={18} aria-hidden="true" />
              </span>
            </div>
            <div className="stat-value num">{stats.absenceBreakdown.sakit}</div>
          </article>

          <article className="stat-card">
            <div className="stat-top">
              <span className="stat-label">Izin</span>
              <span className="stat-icon" data-tone="info">
                <NotePencil size={18} aria-hidden="true" />
              </span>
            </div>
            <div className="stat-value num">{stats.absenceBreakdown.izin}</div>
          </article>

          {!isWali && (
            <article className="stat-card">
              <div className="stat-top">
                <span className="stat-label">Dinas</span>
                <span className="stat-icon" data-tone="neutral">
                  <AirplaneTilt size={18} aria-hidden="true" />
                </span>
              </div>
              <div className="stat-value num">{stats.absenceBreakdown.dinas}</div>
            </article>
          )}

          <article className="stat-card">
            <div className="stat-top">
              <span className="stat-label">Alpa</span>
              <span className="stat-icon" data-tone="err">
                <UserMinus size={18} aria-hidden="true" />
              </span>
            </div>
            <div className="stat-value num">{stats.absenceBreakdown.alpa}</div>
          </article>
        </div>

        <section className="panel-table mobile-card-table" aria-label="Aktivitas Hari Ini">
          <div className="panel-table-head">
            <div>
              <h2 className="panel-table-title">
                Aktivitas Hari Ini ({filteredRecords.length})
              </h2>
            </div>

            <div className="page-actions activity-toolbar">
              {!isWali && (
                <select
                  id="activity-mode"
                  className="control-input activity-type-select"
                  aria-label="Pilih jenis aktivitas"
                  value={mode}
                  onChange={(e) => switchMode(e.target.value as ActivityMode)}
                >
                  <option value="teacher">Guru</option>
                  <option value="student">Siswa</option>
                </select>
              )}
              <search className="field filter-search">
                <input
                  type="search"
                  className="control-input"
                  placeholder={searchPlaceholder}
                  aria-label={searchPlaceholder}
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                />
              </search>
            </div>
          </div>

          <div
            className="table-wrapper"
            tabIndex={0}
            role="region"
            aria-label={`Tabel aktivitas ${isTeacherMode ? 'guru' : 'siswa'} hari ini`}
          >
            <table>
              <thead>
                <tr>
                  <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                  <SortableTh label="Nama" sortKey="name" sort={sort} onToggle={toggleSort} />
                  <SortableTh label={groupLabel} sortKey="group" sort={sort} onToggle={toggleSort} />
                  <SortableTh label="Masuk" sortKey="checkIn" sort={sort} onToggle={toggleSort} />
                  <SortableTh label="Pulang" sortKey="checkOut" sort={sort} onToggle={toggleSort} />
                  <SortableTh label="Status" sortKey="status" sort={sort} onToggle={toggleSort} />
                </tr>
              </thead>
              <tbody>
                {visibleRecords.length === 0 ? (
                  <tr>
                    <td colSpan={6} style={{ textAlign: 'center', padding: '1.5rem' }}>
                      {emptyMessage}
                    </td>
                  </tr>
                ) : isTeacherMode ? (
                  visibleRecords.map((rec, idx) => {
                    const teacher = teacherMap.get(rec.attendableId);
                    return (
                      <tr key={rec.id}>
                        <td className="num">{idx + 1}</td>
                        <td>
                          <div style={{ fontWeight: 600 }}>
                            {teacher?.name ?? `#${rec.attendableId}`}
                          </div>
                          {rec.notes && <div className="cell-sub">{rec.notes}</div>}
                        </td>
                        <td className="cell-wrap">{teacher?.position || '-'}</td>
                        <td className="num">{rec.checkIn ?? '-'}</td>
                        <td className="num">{rec.checkOut ?? '-'}</td>
                        <td>
                          <StatusTag status={rec.status} />
                        </td>
                      </tr>
                    );
                  })
                ) : (
                  visibleRecords.map((rec, idx) => {
                    const student = studentMap.get(rec.attendableId);
                    const className = student ? classMap.get(student.classId)?.name ?? '-' : '-';
                    return (
                      <tr key={rec.id}>
                        <td className="num">{idx + 1}</td>
                        <td>
                          <div style={{ fontWeight: 600 }}>
                            {student?.name ?? `#${rec.attendableId}`}
                          </div>
                          {rec.notes && <div className="cell-sub">{rec.notes}</div>}
                        </td>
                        <td className="cell-wrap">{className}</td>
                        <td className="num">{rec.checkIn ?? '-'}</td>
                        <td className="num">{rec.checkOut ?? '-'}</td>
                        <td>
                          <StatusTag status={rec.status} />
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>

          <div
            className="mobile-record-list"
            aria-label={`Daftar aktivitas ${isTeacherMode ? 'guru' : 'siswa'} hari ini versi mobile`}
          >
            {visibleRecords.length === 0 ? (
              <div className="mobile-record-card">
                <p className="cell-sub" style={{ margin: 0, textAlign: 'center' }}>
                  {emptyMessage}
                </p>
              </div>
            ) : isTeacherMode ? (
              visibleRecords.map((rec) => {
                const teacher = teacherMap.get(rec.attendableId);
                return (
                  <article className="mobile-record-card" key={`mt-${rec.id}`}>
                    <div className="mobile-record-head">
                      <div style={{ minInlineSize: 0 }}>
                        <p className="mobile-record-title">
                          {teacher?.name ?? `#${rec.attendableId}`}
                        </p>
                        <p className="mobile-record-sub">{teacher?.position || 'Guru'}</p>
                      </div>
                      <StatusTag status={rec.status} />
                    </div>
                    <dl className="mobile-record-meta">
                      <div>
                        <dt>Masuk</dt>
                        <dd className="num">{rec.checkIn ?? '-'}</dd>
                      </div>
                      <div>
                        <dt>Pulang</dt>
                        <dd className="num">{rec.checkOut ?? '-'}</dd>
                      </div>
                    </dl>
                    {rec.notes && <p className="cell-sub" style={{ margin: 0 }}>{rec.notes}</p>}
                  </article>
                );
              })
            ) : (
              visibleRecords.map((rec) => {
                const student = studentMap.get(rec.attendableId);
                const className = student ? classMap.get(student.classId)?.name ?? '-' : '-';
                return (
                  <article className="mobile-record-card" key={`ms-${rec.id}`}>
                    <div className="mobile-record-head">
                      <div style={{ minInlineSize: 0 }}>
                        <p className="mobile-record-title">
                          {student?.name ?? `#${rec.attendableId}`}
                        </p>
                        <p className="mobile-record-sub">{`Siswa \u00b7 ${className}`}</p>
                      </div>
                      <StatusTag status={rec.status} />
                    </div>
                    <dl className="mobile-record-meta">
                      <div>
                        <dt>Masuk</dt>
                        <dd className="num">{rec.checkIn ?? '-'}</dd>
                      </div>
                      <div>
                        <dt>Pulang</dt>
                        <dd className="num">{rec.checkOut ?? '-'}</dd>
                      </div>
                    </dl>
                    {rec.notes && <p className="cell-sub" style={{ margin: 0 }}>{rec.notes}</p>}
                  </article>
                );
              })
            )}
          </div>
        </section>
      </div>
    </>
  );
}
