import { Head, usePage } from '@inertiajs/react';
import {
  CheckCircle,
  ClockCountdown,
  UserCheck,
  Users,
  WarningCircle,
} from '@phosphor-icons/react';
import { useMemo, useState } from 'react';
import { StatusTag } from '../components/StatusTag';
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

export default function DashboardPage() {
  const { props } = usePage<DashboardProps>();
  const { auth, teachers, classes, students, todayAttendances, todayHoliday } = props;
  const currentUser = auth.user;

  const isWali = currentUser?.role === 'wali_kelas';

  const [search, setSearch] = useState('');

  const stats = useMemo(() => {
    const teacherAtt = todayAttendances.filter((a) => a.attendableType === 'teacher');
    const studentAtt = todayAttendances.filter((a) => a.attendableType === 'student');

    const countPresent = (list: AttendanceRecord[]) =>
      list.filter((a) => a.status === 'hadir' || a.status === 'terlambat').length;
    const countLate = (list: AttendanceRecord[]) => list.filter((a) => a.status === 'terlambat').length;
    const countAbsent = (list: AttendanceRecord[]) =>
      list.filter((a) => ['sakit', 'izin', 'dinas', 'alpa'].includes(a.status)).length;

    return {
      totalTeachers: teachers.length,
      teachersPresent: countPresent(teacherAtt),
      totalStudents: students.length,
      studentsPresent: countPresent(studentAtt),
      lateCount: countLate(todayAttendances),
      absentCount: countAbsent(todayAttendances),
    };
  }, [teachers, students, todayAttendances]);

  const classMap = useMemo(() => new Map(classes.map((c) => [c.id, c])), [classes]);
  const teacherMap = useMemo(() => new Map(teachers.map((t) => [t.id, t])), [teachers]);
  const studentMap = useMemo(() => new Map(students.map((s) => [s.id, s])), [students]);

  const filteredRecorded = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return todayAttendances;
    return todayAttendances.filter((rec) => {
      const person =
        rec.attendableType === 'teacher'
          ? teacherMap.get(rec.attendableId)
          : studentMap.get(rec.attendableId);
      return person?.name.toLowerCase().includes(q);
    });
  }, [todayAttendances, search, teacherMap, studentMap]);

  return (
    <>
      <Head title="Dashboard" />

      <div className="report-page">
        <div className="page-header">
          <div>
            <h1 className="page-title">Ringkasan Kehadiran</h1>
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

        <div className={isWali ? 'grid-3' : 'grid-4'}>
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
              <span className="stat-label">Sakit / Izin / Alpa</span>
              <span className="stat-icon" data-tone="err">
                <CheckCircle size={18} aria-hidden="true" />
              </span>
            </div>
            <div className="stat-value num">{stats.absentCount}</div>
          </article>
        </div>

        <section className="panel-table" aria-label="Daftar Kehadiran Hari Ini">
          <div className="panel-table-head">
            <div>
              <h2 className="panel-table-title">Aktivitas Hari Ini ({todayAttendances.length})</h2>
            </div>

            <div className="page-actions">
              <search>
                <input
                  type="search"
                  className="control-input"
                  placeholder="Cari nama..."
                  aria-label="Cari nama pada daftar kehadiran"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                />
              </search>
            </div>
          </div>

          <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel aktivitas kehadiran hari ini">
            <table>
              <thead>
                <tr>
                  <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                  <th scope="col">Nama</th>
                  <th scope="col">Peran</th>
                  <th scope="col">Kelas</th>
                  <th scope="col">Masuk</th>
                  <th scope="col">Pulang</th>
                  <th scope="col">Status</th>
                </tr>
              </thead>
              <tbody>
                {filteredRecorded.length === 0 ? (
                  <tr>
                    <td colSpan={7} style={{ textAlign: 'center', padding: '1.5rem' }}>
                      Belum ada data kehadiran yang cocok.
                    </td>
                  </tr>
                ) : (
                  filteredRecorded.map((rec, idx) => {
                    const isTeacher = rec.attendableType === 'teacher';
                    const teacher = isTeacher ? teacherMap.get(rec.attendableId) : null;
                    const student = !isTeacher ? studentMap.get(rec.attendableId) : null;
                    const className = student ? classMap.get(student.classId)?.name ?? '-' : '—';
                    return (
                      <tr key={rec.id}>
                        <td className="num">{idx + 1}</td>
                        <td>
                          <div style={{ fontWeight: 600 }}>{teacher?.name ?? student?.name ?? `#${rec.attendableId}`}</div>
                          {rec.notes && <div className="cell-sub">{rec.notes}</div>}
                        </td>
                        <td>{isTeacher ? 'Guru' : 'Siswa'}</td>
                        <td>{className}</td>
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
        </section>
      </div>
    </>
  );
}
