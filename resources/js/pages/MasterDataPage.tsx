import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
  ArrowsClockwise,
  CaretLeft,
  CaretRight,
  DownloadSimple,
  FilePdf,
  PencilSimple,
  Plus,
  Power,
  Trash,
  UploadSimple,
  UserPlus,
} from '@phosphor-icons/react';
import { FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { NativeDialog } from '../components/NativeDialog';
import { QrCodeImage } from '../components/QrCodeImage';
import { RowActionMenu } from '../components/RowActionMenu';
import {
  AcademicYear,
  Classroom,
  SharedPageProps,
  Student,
  Teacher,
} from '../types/attendance';

type MasterTab = 'students' | 'teachers' | 'classes' | 'cards';

interface MasterDataProps extends SharedPageProps {
  initialTab: MasterTab;
  academicYears: AcademicYear[];
  classes: Classroom[];
  teachers: Teacher[];
  students: Student[];
}

interface ConfirmActionState {
  title: string;
  message: string;
  confirmLabel: string;
  danger?: boolean;
  onConfirm: () => void;
}

const PAGE_SIZE = 25;

const MTS_JABATAN_GROUPS: ReadonlyArray<{ label: string; options: readonly string[] }> = [
  {
    label: 'Jabatan Umum & Struktural',
    options: [
      'Guru Mata Pelajaran',
      'Kepala Madrasah',
      'Wakil Kepala Madrasah',
      'Guru Bimbingan dan Konseling (BK)',
      'Staf Tata Usaha',
      'Operator Madrasah',
    ],
  },
  {
    label: 'Mapel PAI & Bahasa Arab (KBC MTs)',
    options: [
      "Guru Al-Qur'an Hadis",
      'Guru Akidah Akhlak',
      'Guru Fikih',
      'Guru Sejarah Kebudayaan Islam (SKI)',
      'Guru Bahasa Arab',
    ],
  },
  {
    label: 'Mapel Umum & Pilihan (KBC MTs)',
    options: [
      'Guru Pendidikan Pancasila',
      'Guru Bahasa Indonesia',
      'Guru Matematika',
      'Guru Ilmu Pengetahuan Alam (IPA)',
      'Guru Ilmu Pengetahuan Sosial (IPS)',
      'Guru Bahasa Inggris',
      'Guru Pendidikan Jasmani, Olahraga, dan Kesehatan (PJOK)',
      'Guru Informatika',
      'Guru Seni Budaya',
      'Guru Prakarya',
      'Guru Koding dan Kecerdasan Artifisial',
      'Guru Muatan Lokal',
    ],
  },
];

const MTS_JABATAN_SET = new Set(MTS_JABATAN_GROUPS.flatMap((group) => group.options));

const ADDITIONAL_TASK_OPTIONS: readonly string[] = [
  'Waka Kurikulum',
  'Waka Kesiswaan',
  'Waka Sarana Prasarana',
  'Waka Humas',
  'Guru Piket',
  'Pembina OSIS',
  'Pembina Ekstrakurikuler',
  'Kepala Perpustakaan',
  'Kepala Laboratorium',
  'Bendahara',
];

const TEACHER_ACCOUNT_ROLE_LABELS: Record<'guru' | 'wali_kelas', string> = {
  guru: 'Guru',
  wali_kelas: 'Wali Kelas',
};

export default function MasterDataPage() {
  const { props } = usePage<MasterDataProps>();
  const { auth, schoolSetting, activeAcademicYear, initialTab, academicYears, classes, teachers, students } = props;

  const isWali = auth.user?.role === 'wali_kelas';
  const isAdmin = auth.user?.role === 'admin';
  const isWaka = Boolean(auth.user?.isWakaKurikulum) && !isAdmin;
  const canManageTeachers = isAdmin;
  const canEditTeachers = isAdmin || isWaka;

  const [tab, setTab] = useState<MasterTab>(
    initialTab || (isWali ? 'cards' : isWaka ? 'teachers' : 'students'),
  );
  const [search, setSearch] = useState('');
  const [studentClassFilter, setStudentClassFilter] = useState<string>('all');
  const [pageIndex, setPageIndex] = useState(1);
  const [cardTarget, setCardTarget] = useState<'student' | 'teacher'>('student');
  const [cardClassId, setCardClassId] = useState<string>(classes[0]?.id ? String(classes[0].id) : 'all');
  const [confirmState, setConfirmState] = useState<ConfirmActionState | null>(null);
  const [importError, setImportError] = useState<string | null>(null);
  const [printPreviewOpen, setPrintPreviewOpen] = useState(false);
  const [printQrCodes, setPrintQrCodes] = useState<Record<string, string>>({});

  useEffect(() => {
    setTab(initialTab || (isWali ? 'cards' : isWaka ? 'teachers' : 'students'));
    setSearch('');
    setPageIndex(1);
  }, [initialTab, isWali, isWaka]);

  useEffect(() => {
    setPageIndex(1);
  }, [search, studentClassFilter, tab]);

  const [studentModalOpen, setStudentModalOpen] = useState(false);
  const [editingStudent, setEditingStudent] = useState<Student | null>(null);
  const studentForm = useForm({
    nisn: '',
    name: '',
    gender: 'L' as 'L' | 'P',
    class_id: classes[0]?.id ? String(classes[0].id) : '',
    parent_phone: '',
  });

  const [teacherModalOpen, setTeacherModalOpen] = useState(false);
  const [editingTeacher, setEditingTeacher] = useState<Teacher | null>(null);
  const teacherForm = useForm({
    nip: '',
    nuptk: '',
    name: '',
    position: 'Guru Mata Pelajaran',
    additional_tasks: '',
    phone: '',
    role: 'guru' as 'guru' | 'wali_kelas',
    password: '',
    kiosk_pin: '',
  });
  const [accountModalOpen, setAccountModalOpen] = useState(false);
  const [accountTeacher, setAccountTeacher] = useState<Teacher | null>(null);
  const accountForm = useForm({
    username: '',
    role: 'guru' as 'guru' | 'wali_kelas',
    password: '',
    kiosk_pin: '',
  });

  const [classModalOpen, setClassModalOpen] = useState(false);
  const [editingClass, setEditingClass] = useState<Classroom | null>(null);
  const classForm = useForm({
    academic_year_id: activeAcademicYear?.id ? String(activeAcademicYear.id) : String(academicYears[0]?.id ?? ''),
    name: '',
    level: 'VII',
    homeroom_teacher_id: teachers[0]?.id ? String(teachers[0].id) : '',
  });

  const studentImportRef = useRef<HTMLInputElement>(null);
  const teacherImportRef = useRef<HTMLInputElement>(null);

  const classMap = useMemo(() => new Map(classes.map((c) => [c.id, c])), [classes]);
  const teacherMap = useMemo(() => new Map(teachers.map((t) => [t.id, t])), [teachers]);
  const yearMap = useMemo(() => new Map(academicYears.map((y) => [y.id, y])), [academicYears]);

  const filteredStudents = useMemo(() => {
    const q = search.trim().toLowerCase();
    return students.filter((s) => {
      if (studentClassFilter !== 'all' && String(s.classId) !== studentClassFilter) return false;
      if (q && !s.name.toLowerCase().includes(q) && !s.nisn.toLowerCase().includes(q)) return false;
      return true;
    });
  }, [students, search, studentClassFilter]);

  const filteredTeachers = useMemo(() => {
    const q = search.trim().toLowerCase();
    return teachers.filter(
      (t) =>
        !q ||
        t.name.toLowerCase().includes(q) ||
        t.nip.toLowerCase().includes(q) ||
        (t.nuptk ?? '').toLowerCase().includes(q) ||
        (t.account?.username ?? '').toLowerCase().includes(q) ||
        (t.additionalTasks ?? []).some((task) => task.toLowerCase().includes(q)),
    );
  }, [teachers, search]);

  const studentTotalPages = Math.max(1, Math.ceil(filteredStudents.length / PAGE_SIZE));
  const teacherTotalPages = Math.max(1, Math.ceil(filteredTeachers.length / PAGE_SIZE));
  const pagedStudents = useMemo(
    () => filteredStudents.slice((pageIndex - 1) * PAGE_SIZE, pageIndex * PAGE_SIZE),
    [filteredStudents, pageIndex],
  );
  const pagedTeachers = useMemo(
    () => filteredTeachers.slice((pageIndex - 1) * PAGE_SIZE, pageIndex * PAGE_SIZE),
    [filteredTeachers, pageIndex],
  );

  const openStudentCreate = () => {
    setEditingStudent(null);
    studentForm.setData({
      nisn: '',
      name: '',
      gender: 'L',
      class_id: classes[0]?.id ? String(classes[0].id) : '',
      parent_phone: '',
    });
    setStudentModalOpen(true);
  };

  const openStudentEdit = (s: Student) => {
    setEditingStudent(s);
    studentForm.setData({
      nisn: s.nisn,
      name: s.name,
      gender: s.gender,
      class_id: String(s.classId),
      parent_phone: s.parentPhone,
    });
    setStudentModalOpen(true);
  };

  const submitStudent = (e: FormEvent) => {
    e.preventDefault();
    if (editingStudent) {
      studentForm.put(`/students/${editingStudent.id}`, {
        preserveScroll: true,
        onSuccess: () => setStudentModalOpen(false),
      });
    } else {
      studentForm.post('/students', {
        preserveScroll: true,
        onSuccess: () => setStudentModalOpen(false),
      });
    }
  };

  const openTeacherCreate = () => {
    setEditingTeacher(null);
    teacherForm.clearErrors();
    teacherForm.setData({
      nip: '',
      nuptk: '',
      name: '',
      position: 'Guru Mata Pelajaran',
      additional_tasks: '',
      phone: '',
      role: 'guru',
      password: '',
      kiosk_pin: '',
    });
    setTeacherModalOpen(true);
  };

  const openTeacherEdit = (t: Teacher) => {
    setEditingTeacher(t);
    teacherForm.clearErrors();
    teacherForm.setData({
      nip: t.nip,
      nuptk: t.nuptk ?? '',
      name: t.name,
      position: t.position,
      additional_tasks: (t.additionalTasks ?? [])[0] ?? '',
      phone: t.phone,
      role: t.account?.role ?? 'guru',
      password: '',
      kiosk_pin: '',
    });
    setTeacherModalOpen(true);
  };

  const openTeacherAccountCreate = (t: Teacher) => {
    setAccountTeacher(t);
    accountForm.clearErrors();
    accountForm.setData({
      username: '',
      role: 'guru',
      password: '',
      kiosk_pin: '',
    });
    setAccountModalOpen(true);
  };

  const closeTeacherAccountModal = () => {
    setAccountModalOpen(false);
    setAccountTeacher(null);
  };

  const submitTeacherAccount = (e: FormEvent) => {
    e.preventDefault();
    if (!accountTeacher) return;
    accountForm.transform((data) => ({
      role: data.role,
      password: data.password,
      kiosk_pin: data.kiosk_pin,
    }));
    accountForm.post(`/teachers/${accountTeacher.id}/account`, {
      preserveScroll: true,
      onSuccess: () => closeTeacherAccountModal(),
    });
  };

  const submitTeacher = (e: FormEvent) => {
    e.preventDefault();

    teacherForm.transform(({ additional_tasks: selectedTask, ...data }) => {
      const payload = {
        ...data,
        additional_tasks: selectedTask ? [selectedTask] : [],
      };

      if (isWaka) {
        return {
          position: payload.position,
          additional_tasks: payload.additional_tasks,
        };
      }

      if (editingTeacher?.account) {
        return payload;
      }

      if (editingTeacher) {
        const { role: _role, password: _password, kiosk_pin: _kioskPin, ...teacherOnly } = payload;
        return teacherOnly;
      }

      return payload;
    });

    if (editingTeacher) {
      teacherForm.put(`/teachers/${editingTeacher.id}`, {
        preserveScroll: true,
        onSuccess: () => setTeacherModalOpen(false),
      });
    } else {
      teacherForm.post('/teachers', {
        preserveScroll: true,
        onSuccess: () => setTeacherModalOpen(false),
      });
    }
  };

  const openClassCreate = () => {
    setEditingClass(null);
    classForm.setData({
      academic_year_id: String(activeAcademicYear?.id ?? academicYears[0]?.id ?? ''),
      name: '',
      level: 'VII',
      homeroom_teacher_id: teachers[0]?.id ? String(teachers[0].id) : '',
    });
    setClassModalOpen(true);
  };

  const openClassEdit = (c: Classroom) => {
    setEditingClass(c);
    classForm.setData({
      academic_year_id: String(c.academicYearId),
      name: c.name,
      level: c.level,
      homeroom_teacher_id: c.homeroomTeacherId ? String(c.homeroomTeacherId) : '',
    });
    setClassModalOpen(true);
  };

  const submitClass = (e: FormEvent) => {
    e.preventDefault();
    if (editingClass) {
      classForm.put(`/classes/${editingClass.id}`, {
        preserveScroll: true,
        onSuccess: () => setClassModalOpen(false),
      });
    } else {
      classForm.post('/classes', {
        preserveScroll: true,
        onSuccess: () => setClassModalOpen(false),
      });
    }
  };

  const handleImportUpload = (type: 'students' | 'teachers', input: HTMLInputElement) => {
    const file = input.files?.[0];
    if (!file) return;
    router.post(
      `/import-excel/${type}`,
      { file },
      {
        forceFormData: true,
        preserveScroll: true,
        onError: (errors) => {
          const firstMessage = Object.values(errors)[0];
          if (firstMessage) setImportError(firstMessage);
        },
        onFinish: () => {
          input.value = '';
        },
      },
    );
  };

  const effectiveCardTarget = isWali ? 'student' : cardTarget;

  const cardEntities = useMemo(() => {
    if (effectiveCardTarget === 'teacher') {
      return teachers
        .filter((t) => t.isActive)
        .map((t) => ({
          id: t.id,
          name: t.name,
          identifier: t.nip ? `PegID ${t.nip}` : 'Guru',
          sub: t.position,
          qrToken: t.qrToken,
          badge: 'KARTU GURU',
        }));
    }
    return students
      .filter((s) => s.isActive && (cardClassId === 'all' || String(s.classId) === cardClassId))
      .map((s) => ({
        id: s.id,
        name: s.name,
        identifier: s.nisn ? `NISN ${s.nisn}` : 'Siswa Aktif',
        sub: `Kelas ${classMap.get(s.classId)?.name ?? '-'}`,
        qrToken: s.qrToken,
        badge: 'KARTU PELAJAR',
      }));
  }, [effectiveCardTarget, cardClassId, teachers, students, classMap]);

  // Siapkan QR resolusi cetak sebelum dialog cetak bawaan browser dibuka.
  useEffect(() => {
    if (!printPreviewOpen) {
      setPrintQrCodes({});
      return;
    }
    let cancelled = false;
    setPrintQrCodes({});
    const tokens = Array.from(new Set(cardEntities.map((c) => c.qrToken)));
    import('qrcode')
      .then(({ default: QRCode }) =>
        Promise.all(
          tokens.map(async (token) => {
            try {
              const url = await QRCode.toDataURL(token, {
                width: 320,
                margin: 1,
                errorCorrectionLevel: 'M',
              });
              return [token, url] as const;
            } catch {
              return [token, ''] as const;
            }
          }),
        ),
      )
      .then((entries) => {
        if (cancelled) return;
        setPrintQrCodes(Object.fromEntries(entries));
      })
      .catch(() => {});
    return () => {
      cancelled = true;
    };
  }, [printPreviewOpen, cardEntities]);

  const printQrReady =
    printPreviewOpen &&
    cardEntities.length > 0 &&
    cardEntities.every((c) => Object.prototype.hasOwnProperty.call(printQrCodes, c.qrToken));

  useEffect(() => {
    if (!printPreviewOpen || !printQrReady) return;
    const handleAfterPrint = () => setPrintPreviewOpen(false);
    window.addEventListener('afterprint', handleAfterPrint);
    const timer = window.setTimeout(() => window.print(), 80);
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener('afterprint', handleAfterPrint);
    };
  }, [printPreviewOpen, printQrReady]);

  const pageTitle =
    tab === 'students'
      ? 'Data Siswa'
      : tab === 'teachers'
        ? 'Data Guru'
        : tab === 'classes'
          ? 'Data Kelas'
          : isWali
            ? 'Kartu QR Siswa'
            : 'Kartu QR';

  return (
    <>
      <Head title={pageTitle} />

      <div className={`report-page cards-page${printPreviewOpen ? ' print-preview-active' : ''}`}>
        <div className="page-header no-print">
          <div>
            <h1 className="page-title">{pageTitle}</h1>
          </div>
        </div>

        {tab === 'students' && (
          <section className="panel-table">
            <div className="panel-table-head">
              <div className="panel-table-filters no-print" role="region" aria-label="Filter Data Siswa">
                <div className="field filter-select-class">
                  <label htmlFor="master-student-class" className="visually-hidden">Kelas</label>
                  <select
                    id="master-student-class"
                    className="control-input"
                    value={studentClassFilter}
                    onChange={(e) => setStudentClassFilter(e.target.value)}
                  >
                    <option value="all">Semua Kelas</option>
                    {classes.map((c) => (
                      <option key={c.id} value={String(c.id)}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </div>

                <search className="field filter-search">
                  <label htmlFor="master-search" className="visually-hidden">Cari</label>
                  <input
                    id="master-search"
                    type="search"
                    className="control-input"
                    placeholder="Cari nama atau NISN..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                  />
                </search>
              </div>

              <div className="page-actions panel-table-actions no-print">
                <a
                  href="/import-template/students"
                  className="btn"
                  aria-label="Unduh Template Excel Siswa"
                  title="Unduh Template Excel Siswa"
                >
                  <DownloadSimple size={18} className="icon-green" aria-hidden="true" />
                  <span>Template Excel</span>
                </a>

                <input
                  ref={studentImportRef}
                  type="file"
                  accept=".xlsx,.csv"
                  className="visually-hidden"
                  onChange={(e) => handleImportUpload('students', e.currentTarget)}
                />
                <button
                  type="button"
                  className="btn"
                  onClick={() => studentImportRef.current?.click()}
                  aria-label="Impor Excel atau CSV Siswa"
                  title="Impor Excel/CSV Siswa"
                >
                  <UploadSimple size={18} className="icon-teal" aria-hidden="true" />
                  <span>Impor Excel</span>
                </button>

                <button
                  type="button"
                  className="btn btn-primary"
                  onClick={openStudentCreate}
                  aria-label="Tambah Siswa"
                  title="Tambah Siswa"
                >
                  <Plus size={18} aria-hidden="true" />
                  <span>Tambah</span>
                </button>
              </div>
            </div>

            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel data siswa">
              <table className="report-table student-data-table">
                <thead>
                  <tr>
                    <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                    <th scope="col" style={{ minInlineSize: '12rem' }}>Nama</th>
                    <th scope="col" style={{ inlineSize: '8.5rem' }}>NISN</th>
                    <th scope="col" style={{ inlineSize: '8.5rem' }}>NIS</th>
                    <th scope="col" className="col-num-center" style={{ inlineSize: '4.25rem' }}>L/P</th>
                    <th scope="col" style={{ inlineSize: '6.5rem' }}>Kelas</th>
                    <th scope="col" style={{ inlineSize: '6.5rem' }}>Status</th>
                    <th scope="col" className="col-num-right" style={{ inlineSize: '15.5rem', whiteSpace: 'nowrap' }}>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  {pagedStudents.length === 0 ? (
                    <tr>
                      <td colSpan={8} style={{ textAlign: 'center', padding: '1.5rem' }}>
                        Belum ada data siswa yang cocok.
                      </td>
                    </tr>
                  ) : (
                    pagedStudents.map((s, idx) => (
                      <tr key={s.id}>
                        <td className="num">{(pageIndex - 1) * PAGE_SIZE + idx + 1}</td>
                        <td style={{ fontWeight: 600 }}>{s.name}</td>
                        <td className="num">{s.nisn || '-'}</td>
                        <td className="num">{s.nis || '-'}</td>
                        <td className="col-num-center">{s.gender}</td>
                        <td>{classMap.get(s.classId)?.name ?? '-'}</td>
                        <td>
                          <span className="status-tag" data-tone={s.isActive ? 'ok' : 'err'}>
                            {s.isActive ? 'Aktif' : 'Nonaktif'}
                          </span>
                        </td>
                        <td className="col-num-right" style={{ whiteSpace: 'nowrap' }}>
                          <RowActionMenu
                            ariaLabel={`Aksi untuk ${s.name}`}
                            actions={[
                              {
                                key: 'edit',
                                label: 'Edit',
                                iconOnly: true,
                                icon: <PencilSimple size={14} className="icon-amber" aria-hidden="true" />,
                                onClick: () => openStudentEdit(s),
                              },
                              {
                                key: 'toggle',
                                label: s.isActive ? 'Nonaktifkan' : 'Aktifkan',
                                iconOnly: true,
                                tone: s.isActive ? 'danger' : 'default',
                                icon: (
                                  <Power
                                    size={14}
                                    className={s.isActive ? 'icon-red' : 'icon-green'}
                                    aria-hidden="true"
                                  />
                                ),
                                onClick: () =>
                                  setConfirmState({
                                    title: s.isActive ? 'Nonaktifkan Siswa' : 'Aktifkan Siswa',
                                    message: s.isActive
                                      ? `Nonaktifkan ${s.name}? Siswa tidak dapat memindai QR dan akan dilewati pada Generate Alpa harian.`
                                      : `Aktifkan kembali ${s.name} agar dapat melakukan presensi QR?`,
                                    confirmLabel: s.isActive ? 'Nonaktifkan' : 'Aktifkan',
                                    danger: s.isActive,
                                    onConfirm: () => router.post(`/students/${s.id}/toggle-active`, {}, { preserveScroll: true }),
                                  }),
                              },
                              {
                                key: 'delete',
                                label: 'Hapus',
                                iconOnly: true,
                                tone: 'danger',
                                icon: <Trash size={14} aria-hidden="true" />,
                                onClick: () =>
                                  setConfirmState({
                                    title: 'Hapus Siswa',
                                    message: `Hapus data siswa ${s.name} secara permanen? Tindakan ini tidak dapat dibatalkan.`,
                                    confirmLabel: 'Hapus',
                                    danger: true,
                                    onConfirm: () => router.delete(`/students/${s.id}`, { preserveScroll: true }),
                                  }),
                              },
                            ]}
                          />
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>


            <div className="panel-table-foot">
              <span className="num">
                {studentTotalPages > 1
                  ? `${(pageIndex - 1) * PAGE_SIZE + 1}–${Math.min(pageIndex * PAGE_SIZE, filteredStudents.length)} dari ${filteredStudents.length} siswa`
                  : `${filteredStudents.length} siswa`}
              </span>
              {studentTotalPages > 1 && (
                <div className="page-actions">
                  <button
                    type="button"
                    className="btn btn-sm"
                    disabled={pageIndex <= 1}
                    onClick={() => setPageIndex((p) => Math.max(1, p - 1))}
                  >
                    <CaretLeft size={15} className="icon-blue" aria-hidden="true" />
                    <span>Sebelumnya</span>
                  </button>
                  <span className="cell-sub num">Hal {pageIndex} / {studentTotalPages}</span>
                  <button
                    type="button"
                    className="btn btn-sm"
                    disabled={pageIndex >= studentTotalPages}
                    onClick={() => setPageIndex((p) => Math.min(studentTotalPages, p + 1))}
                  >
                    <span>Berikutnya</span>
                    <CaretRight size={15} className="icon-blue" aria-hidden="true" />
                  </button>
                </div>
              )}
            </div>
          </section>
        )}

        {tab === 'teachers' && (
          <section className="panel-table">
            <div className="panel-table-head">
              <div className="panel-table-filters no-print" role="region" aria-label="Filter Data Guru">
                <search className="field filter-search">
                  <label htmlFor="master-search" className="visually-hidden">Cari</label>
                  <input
                    id="master-search"
                    type="search"
                    className="control-input"
                    placeholder="Cari nama, PegID, atau tugas..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                  />
                </search>
              </div>

              {canManageTeachers && (
                <div className="page-actions panel-table-actions no-print">
                  <a
                    href="/import-template/teachers"
                    className="btn"
                    aria-label="Unduh Template Excel Guru"
                    title="Unduh Template Excel Guru"
                  >
                    <DownloadSimple size={18} className="icon-green" aria-hidden="true" />
                    <span>Template Excel</span>
                  </a>

                  <input
                    ref={teacherImportRef}
                    type="file"
                    accept=".xlsx,.csv"
                    className="visually-hidden"
                    onChange={(e) => handleImportUpload('teachers', e.currentTarget)}
                  />
                  <button
                    type="button"
                    className="btn"
                    onClick={() => teacherImportRef.current?.click()}
                    aria-label="Impor Excel atau CSV Guru"
                    title="Impor Excel/CSV Guru"
                  >
                    <UploadSimple size={18} className="icon-teal" aria-hidden="true" />
                    <span>Impor Excel</span>
                  </button>

                  <button
                    type="button"
                    className="btn btn-primary"
                    onClick={openTeacherCreate}
                    aria-label="Tambah Guru"
                    title="Tambah Guru"
                  >
                    <Plus size={18} aria-hidden="true" />
                    <span>Tambah</span>
                  </button>
                </div>
              )}
            </div>

            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel data guru">
              <table className="report-table teacher-data-table">
                <thead>
                  <tr>
                    <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                    <th scope="col" className="col-nama-guru" style={{ inlineSize: '11rem' }}>Nama</th>
                    <th scope="col" style={{ inlineSize: '11rem' }}>PegID</th>
                    <th scope="col" className="col-jabatan" style={{ inlineSize: '11rem' }}>Jabatan</th>
                    <th scope="col" className="col-tugas-tambahan" style={{ inlineSize: '11rem' }}>Tugas Tambahan</th>
                    <th scope="col" style={{ inlineSize: '6.5rem' }}>Status</th>
                    {canEditTeachers && (
                      <th scope="col" className="col-num-right col-aksi" style={{ inlineSize: '10.5rem', whiteSpace: 'nowrap' }}>Aksi</th>
                    )}
                  </tr>
                </thead>
                <tbody>
                  {pagedTeachers.length === 0 ? (
                    <tr>
                      <td colSpan={canEditTeachers ? 7 : 6} style={{ textAlign: 'center', padding: '1.5rem' }}>
                        Belum ada data guru yang cocok.
                      </td>
                    </tr>
                  ) : (
                    pagedTeachers.map((t, idx) => (
                      <tr key={t.id}>
                        <td className="num">{(pageIndex - 1) * PAGE_SIZE + idx + 1}</td>
                        <td className="col-nama-guru" style={{ fontWeight: 600 }}>
                          <span className="col-equal-text">{t.name}</span>
                          {canManageTeachers && (
                            <span className="cell-sub" style={{ display: 'block', marginTop: '0.15rem' }}>
                              {t.account
                                ? `Akun ${TEACHER_ACCOUNT_ROLE_LABELS[t.account.role]}: ${t.account.username}${
                                    t.account.hasKioskPin ? ' · PIN siap' : ' · PIN belum diatur'
                                  }`
                                : 'Belum memiliki akun'}
                            </span>
                          )}
                        </td>
                        <td className="num">{t.nip || '-'}</td>
                        <td className="col-jabatan">
                          <span className="col-equal-text">{t.position}</span>
                        </td>
                        <td className="col-tugas-tambahan">
                          <span className="col-equal-text">
                            {(t.additionalTasks ?? []).length > 0
                              ? t.additionalTasks.join(', ')
                              : '-'}
                          </span>
                        </td>
                        <td>
                          <span className="status-tag" data-tone={t.isActive ? 'ok' : 'err'}>
                            {t.isActive ? 'Aktif' : 'Nonaktif'}
                          </span>
                        </td>
                        {canEditTeachers && (
                          <td className="col-num-right col-aksi">
                            <RowActionMenu
                              ariaLabel={`Aksi untuk ${t.name}`}
                              actions={[
                                {
                                  key: 'edit',
                                  label: isWaka ? 'Edit Jabatan & Tugas' : 'Edit',
                                  iconOnly: true,
                                  icon: <PencilSimple size={14} className="icon-amber" aria-hidden="true" />,
                                  onClick: () => openTeacherEdit(t),
                                },
                                ...(canManageTeachers && !t.account
                                  ? [
                                      {
                                        key: 'account',
                                        label: 'Buat Akun',
                                        iconOnly: true,
                                        icon: <UserPlus size={14} className="icon-teal" aria-hidden="true" />,
                                        onClick: () => openTeacherAccountCreate(t),
                                      },
                                    ]
                                  : []),
                                ...(canManageTeachers
                                  ? [
                                      {
                                        key: 'delete',
                                        label: 'Hapus',
                                        iconOnly: true,
                                        tone: 'danger' as const,
                                        icon: <Trash size={14} aria-hidden="true" />,
                                        onClick: () =>
                                          setConfirmState({
                                            title: 'Hapus Guru',
                                            message: `Hapus data guru ${t.name} secara permanen? Tindakan ini tidak dapat dibatalkan.`,
                                            confirmLabel: 'Hapus',
                                            danger: true,
                                            onConfirm: () => router.delete(`/teachers/${t.id}`, { preserveScroll: true }),
                                          }),
                                      },
                                      {
                                        key: 'toggle',
                                        label: t.isActive ? 'Nonaktifkan' : 'Aktifkan',
                                        iconOnly: true,
                                        tone: t.isActive ? ('danger' as const) : ('default' as const),
                                        icon: (
                                          <Power
                                            size={14}
                                            className={t.isActive ? 'icon-red' : 'icon-green'}
                                            aria-hidden="true"
                                          />
                                        ),
                                        onClick: () =>
                                          setConfirmState({
                                            title: t.isActive ? 'Nonaktifkan Guru' : 'Aktifkan Guru',
                                            message: t.isActive
                                              ? `Nonaktifkan ${t.name}? Kartu QR tidak dapat dipindai sampai diaktifkan kembali.`
                                              : `Aktifkan kembali ${t.name} agar dapat melakukan presensi QR?`,
                                            confirmLabel: t.isActive ? 'Nonaktifkan' : 'Aktifkan',
                                            danger: t.isActive,
                                            onConfirm: () => router.post(`/teachers/${t.id}/toggle-active`, {}, { preserveScroll: true }),
                                          }),
                                      },
                                    ]
                                  : []),
                              ]}
                            />
                          </td>
                        )}
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>


            <div className="panel-table-foot">
              <span className="num">
                {teacherTotalPages > 1
                  ? `${(pageIndex - 1) * PAGE_SIZE + 1}–${Math.min(pageIndex * PAGE_SIZE, filteredTeachers.length)} dari ${filteredTeachers.length} guru`
                  : `${filteredTeachers.length} guru`}
              </span>
              {teacherTotalPages > 1 && (
                <div className="page-actions">
                  <button
                    type="button"
                    className="btn btn-sm"
                    disabled={pageIndex <= 1}
                    onClick={() => setPageIndex((p) => Math.max(1, p - 1))}
                  >
                    <CaretLeft size={15} className="icon-blue" aria-hidden="true" />
                    <span>Sebelumnya</span>
                  </button>
                  <span className="cell-sub num">Hal {pageIndex} / {teacherTotalPages}</span>
                  <button
                    type="button"
                    className="btn btn-sm"
                    disabled={pageIndex >= teacherTotalPages}
                    onClick={() => setPageIndex((p) => Math.min(teacherTotalPages, p + 1))}
                  >
                    <span>Berikutnya</span>
                    <CaretRight size={15} className="icon-blue" aria-hidden="true" />
                  </button>
                </div>
              )}
            </div>
          </section>
        )}

        {tab === 'classes' && (
          <section className="panel-table">
            <div className="panel-table-head">
              <div className="panel-table-filters no-print" role="region" aria-label="Filter Data Kelas">
                <search className="field filter-search">
                  <label htmlFor="master-search" className="visually-hidden">Cari</label>
                  <input
                    id="master-search"
                    type="search"
                    className="control-input"
                    placeholder="Cari kelas atau wali kelas..."
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                  />
                </search>
              </div>

              <div className="page-actions panel-table-actions no-print">
                <button
                  type="button"
                  className="btn btn-primary"
                  onClick={openClassCreate}
                  aria-label="Tambah Kelas"
                  title="Tambah Kelas"
                >
                  <Plus size={18} aria-hidden="true" />
                  <span>Tambah</span>
                </button>
              </div>
            </div>

            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel daftar kelas">
              <table className="report-table class-data-table">
                <thead>
                  <tr>
                    <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                    <th scope="col" style={{ inlineSize: '8rem' }}>Kelas</th>
                    <th scope="col" style={{ inlineSize: '7rem' }}>Tingkat</th>
                    <th scope="col" style={{ inlineSize: '12rem' }}>Tahun Ajaran</th>
                    <th scope="col" style={{ minInlineSize: '12rem' }}>Wali Kelas</th>
                    <th scope="col" className="col-num-right" style={{ whiteSpace: 'nowrap' }}>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  {classes.filter((c) => {
                    const q = search.trim().toLowerCase();
                    if (!q) return true;
                    const homeroomName = (c.homeroomTeacherId ? teacherMap.get(c.homeroomTeacherId)?.name : '') ?? '';
                    return (
                      c.name.toLowerCase().includes(q) ||
                      c.level.toLowerCase().includes(q) ||
                      homeroomName.toLowerCase().includes(q)
                    );
                  }).length === 0 ? (
                    <tr>
                      <td colSpan={6} style={{ textAlign: 'center', padding: '1.5rem' }}>
                        Belum ada data kelas yang cocok.
                      </td>
                    </tr>
                  ) : (
                    classes
                      .filter((c) => {
                        const q = search.trim().toLowerCase();
                        if (!q) return true;
                        const homeroomName = (c.homeroomTeacherId ? teacherMap.get(c.homeroomTeacherId)?.name : '') ?? '';
                        return (
                          c.name.toLowerCase().includes(q) ||
                          c.level.toLowerCase().includes(q) ||
                          homeroomName.toLowerCase().includes(q)
                        );
                      })
                      .map((c, idx) => {
                        const y = yearMap.get(c.academicYearId);
                        const homeroom = c.homeroomTeacherId ? teacherMap.get(c.homeroomTeacherId) : null;
                        return (
                          <tr key={c.id}>
                            <td className="num">{idx + 1}</td>
                            <td style={{ fontWeight: 700 }}>{c.name}</td>
                            <td>{c.level}</td>
                            <td>{y ? `${y.name} (${y.semester})` : '-'}</td>
                            <td>{homeroom?.name ?? 'Belum ditentukan'}</td>
                            <td className="col-num-right" style={{ whiteSpace: 'nowrap' }}>
                              <RowActionMenu
                                ariaLabel={`Aksi untuk kelas ${c.name}`}
                                actions={[
                                  {
                                    key: 'edit',
                                    label: 'Edit',
                                    iconOnly: true,
                                    icon: <PencilSimple size={14} className="icon-amber" aria-hidden="true" />,
                                    onClick: () => openClassEdit(c),
                                  },
                                  {
                                    key: 'delete',
                                    label: 'Hapus',
                                    iconOnly: true,
                                    tone: 'danger',
                                    icon: <Trash size={14} aria-hidden="true" />,
                                    onClick: () =>
                                      setConfirmState({
                                        title: 'Hapus Rombongan Belajar',
                                        message: `Yakin ingin menghapus kelas ${c.name}? Kelas yang masih memiliki siswa terdaftar tidak akan dihapus.`,
                                        confirmLabel: 'Hapus Kelas',
                                        danger: true,
                                        onConfirm: () => router.delete(`/classes/${c.id}`, { preserveScroll: true }),
                                      }),
                                  },
                                ]}
                              />
                            </td>
                          </tr>
                        );
                      })
                  )}
                </tbody>
              </table>
            </div>

            <div className="panel-table-foot num">
              <span>{classes.length} kelas</span>
            </div>
          </section>
        )}

        {tab === 'cards' && (
          <section className="panel-table">
            <div className="panel-table-head no-print">
              <div className="panel-table-filters" role="region" aria-label="Filter Kartu QR">
                {!isWali && (
                  <div className="field filter-select-class">
                    <label htmlFor="card-target" className="visually-hidden">Jenis Kartu</label>
                    <select
                      id="card-target"
                      className="control-input"
                      value={cardTarget}
                      onChange={(e) => setCardTarget(e.target.value as 'student' | 'teacher')}
                    >
                      <option value="student">Siswa</option>
                      <option value="teacher">Guru</option>
                    </select>
                  </div>
                )}

                {effectiveCardTarget === 'student' && (!isWali || classes.length > 1) && (
                  <div className="field filter-select-class">
                    <label htmlFor="card-class" className="visually-hidden">Kelas</label>
                    <select
                      id="card-class"
                      className="control-input"
                      value={cardClassId}
                      onChange={(e) => setCardClassId(e.target.value)}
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
              </div>

              <div className="page-actions panel-table-actions no-print">
                <button
                  type="button"
                  className="btn"
                  disabled={cardEntities.length === 0}
                  onClick={() => setPrintPreviewOpen(true)}
                  aria-label="Pratinjau PDF Kartu QR"
                  title="Pratinjau PDF Kartu QR"
                >
                  <FilePdf size={18} className="icon-red" aria-hidden="true" />
                  <span>Pratinjau PDF</span>
                </button>
              </div>
            </div>

            <div className="panel-table-card-body">
              {cardEntities.length === 0 ? (
                <div style={{ textAlign: 'center', padding: '1.5rem', color: 'var(--ink-muted)' }}>
                  Tidak ada kartu QR aktif pada filter yang dipilih.
                </div>
              ) : (
                <div className="qr-card-grid">
                  {cardEntities.map((card) => (
                    <article key={`${effectiveCardTarget}-${card.id}`} className="qr-id-card">
                      <div className="qr-id-card-banner">
                        <span>{schoolSetting?.name}</span>
                        <span>{card.badge}</span>
                      </div>
                      <div className="qr-id-card-body">
                        <QrCodeImage value={card.qrToken} size={96} label={`QR ${card.name}`} />
                        <div style={{ minInlineSize: 0 }}>
                          <div style={{ fontWeight: 700, fontSize: '0.96rem' }}>{card.name}</div>
                          <div className="cell-sub">{card.identifier}</div>
                          <div className="cell-sub">{card.sub}</div>
                        </div>
                      </div>
                      <div className="qr-id-card-foot mono">{card.qrToken}</div>
                      {!isWali && (
                        <div className="qr-id-card-actions no-print">
                          <a
                            href={`/${effectiveCardTarget === 'teacher' ? 'teachers' : 'students'}/${card.id}/qr-card.jpg`}
                            className="btn btn-sm"
                            download={`kartu-qr-${effectiveCardTarget === 'teacher' ? 'guru' : 'siswa'}-${
                              card.name
                                .toLowerCase()
                                .replace(/[^a-z0-9]+/g, '-')
                                .replace(/^-+|-+$/g, '') || card.id
                            }.jpg`}
                            title={`Unduh kartu QR ${card.name} (JPG)`}
                            aria-label={`Unduh kartu QR ${card.name} format JPG`}
                          >
                            <DownloadSimple size={14} className="icon-green" aria-hidden="true" />
                            <span>Unduh JPG</span>
                          </a>
                          <button
                            type="button"
                            className="btn btn-sm"
                            title="Reset token QR (kartu lama hangus)"
                            onClick={() =>
                              setConfirmState({
                                title: 'Reset Token QR',
                                message: `Token QR baru akan diterbitkan untuk ${card.name}. Kartu QR lama langsung hangus dan tidak dapat dipindai, namun riwayat presensi tetap aman.`,
                                confirmLabel: 'Reset QR',
                                danger: true,
                                onConfirm: () =>
                                  router.post(
                                    effectiveCardTarget === 'teacher'
                                      ? `/teachers/${card.id}/regenerate-qr`
                                      : `/students/${card.id}/regenerate-qr`,
                                    {},
                                    { preserveScroll: true },
                                  ),
                              })
                            }
                          >
                            <ArrowsClockwise size={14} className="icon-orange" aria-hidden="true" />
                            <span>Reset QR</span>
                          </button>
                        </div>
                      )}
                    </article>
                  ))}
                </div>
              )}
            </div>

            <div className="panel-table-foot no-print num">
              <span>{cardEntities.length} kartu</span>
            </div>
          </section>
        )}

        {printPreviewOpen && (
          <>
            <style>{`@page { size: A4 portrait; margin: 6mm 8mm; }`}</style>
            <div className="print-only-qr-cards" aria-hidden="true">
              {cardEntities.map((card) => (
                <article key={`print-${effectiveCardTarget}-${card.id}`} className="print-qr-card">
                  <div className="print-qr-card-banner">
                    <span>{schoolSetting?.name}</span>
                    <span>{card.badge}</span>
                  </div>
                  <div className="print-qr-card-body">
                    <div className="print-qr-card-qr">
                      <img src={printQrCodes[card.qrToken]} alt={`QR ${card.name}`} />
                    </div>
                    <div className="print-qr-card-info">
                      <div className="print-qr-card-name">{card.name}</div>
                      <div>{card.identifier}</div>
                      <div>{card.sub}</div>
                    </div>
                  </div>
                  <div className="print-qr-card-token">{card.qrToken}</div>
                </article>
              ))}
            </div>
          </>
        )}
      </div>

      <NativeDialog
        open={studentModalOpen}
        onClose={() => setStudentModalOpen(false)}
        title={editingStudent ? 'Edit Data Siswa' : 'Tambah Siswa Baru'}
      >
        <form onSubmit={submitStudent}>
          <div className="form-stack">
            <div className="field">
              <label htmlFor="st-name">Nama Lengkap</label>
              <input
                id="st-name"
                type="text"
                className="control-input"
                value={studentForm.data.name}
                onChange={(e) => studentForm.setData('name', e.target.value)}
                required
              />
            </div>
            <div className="grid-2">
              <div className="field">
                <label htmlFor="st-nisn">NISN</label>
                <input
                  id="st-nisn"
                  type="text"
                  className="control-input mono"
                  value={studentForm.data.nisn}
                  onChange={(e) => studentForm.setData('nisn', e.target.value)}
                />
                {studentForm.errors.nisn && <span className="error-msg">{studentForm.errors.nisn}</span>}
              </div>
              <div className="field">
                <label htmlFor="st-gender">Jenis Kelamin</label>
                <select
                  id="st-gender"
                  className="control-input"
                  value={studentForm.data.gender}
                  onChange={(e) => studentForm.setData('gender', e.target.value as 'L' | 'P')}
                >
                  <option value="L">Laki-laki</option>
                  <option value="P">Perempuan</option>
                </select>
              </div>
            </div>
            <div className="grid-2">
              <div className="field">
                <label htmlFor="st-class">Kelas</label>
                <select
                  id="st-class"
                  className="control-input"
                  value={studentForm.data.class_id}
                  onChange={(e) => studentForm.setData('class_id', e.target.value)}
                  required
                >
                  {classes.map((c) => (
                    <option key={c.id} value={String(c.id)}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>
              <div className="field">
                <label htmlFor="st-phone">No HP Orang Tua</label>
                <input
                  id="st-phone"
                  type="text"
                  className="control-input mono"
                  value={studentForm.data.parent_phone}
                  onChange={(e) => studentForm.setData('parent_phone', e.target.value)}
                />
              </div>
            </div>
          </div>
          <div className="dialog-footer dialog-footer-inline">
            <button type="button" className="btn" onClick={() => setStudentModalOpen(false)}>Batal</button>
            <button type="submit" className="btn btn-primary" disabled={studentForm.processing}>
              <span>{studentForm.processing ? 'Menyimpan...' : 'Simpan'}</span>
            </button>
          </div>
        </form>
      </NativeDialog>

      <NativeDialog
        open={teacherModalOpen}
        onClose={() => setTeacherModalOpen(false)}
        title={
          editingTeacher
            ? isWaka
              ? 'Edit Jabatan & Tugas Tambahan'
              : 'Edit Data Guru'
            : 'Tambah Guru Baru'
        }
      >
        <form onSubmit={submitTeacher}>
          <div className="form-stack">
            {isWaka && (
              <p className="cell-sub" style={{ margin: 0 }}>
                Akses Waka Kurikulum hanya dapat mengubah data Jabatan dan Tugas Tambahan.
              </p>
            )}
            <div className="field">
              <label htmlFor="tr-name">Nama Lengkap &amp; Gelar</label>
              <input
                id="tr-name"
                type="text"
                className="control-input"
                value={teacherForm.data.name}
                onChange={(e) => teacherForm.setData('name', e.target.value)}
                disabled={isWaka}
                required={!isWaka}
              />
              {teacherForm.errors.name && <span className="error-msg">{teacherForm.errors.name}</span>}
            </div>
            <div className="field">
              <label htmlFor="tr-nip">PegID</label>
              <input
                id="tr-nip"
                type="text"
                className="control-input mono"
                value={teacherForm.data.nip}
                onChange={(e) => teacherForm.setData('nip', e.target.value)}
                disabled={isWaka}
              />
              {teacherForm.errors.nip && <span className="error-msg">{teacherForm.errors.nip}</span>}
            </div>
            <div className="field">
              <label htmlFor="tr-nuptk">NUPTK</label>
              <input
                id="tr-nuptk"
                type="text"
                className="control-input mono"
                value={teacherForm.data.nuptk}
                onChange={(e) => teacherForm.setData('nuptk', e.target.value)}
                disabled={isWaka}
              />
              {teacherForm.errors.nuptk && <span className="error-msg">{teacherForm.errors.nuptk}</span>}
            </div>
            <div className="field">
              <label htmlFor="tr-phone">No HP</label>
              <input
                id="tr-phone"
                type="text"
                className="control-input mono"
                value={teacherForm.data.phone}
                onChange={(e) => teacherForm.setData('phone', e.target.value)}
                disabled={isWaka}
              />
            </div>
            <div className="field">
              <label htmlFor="tr-pos">Jabatan</label>
              <select
                id="tr-pos"
                className="control-input"
                value={teacherForm.data.position}
                onChange={(e) => teacherForm.setData('position', e.target.value)}
                required
              >
                {teacherForm.data.position && !MTS_JABATAN_SET.has(teacherForm.data.position) && (
                  <option value={teacherForm.data.position}>{teacherForm.data.position}</option>
                )}
                {MTS_JABATAN_GROUPS.map((group) => (
                  <optgroup key={group.label} label={group.label}>
                    {group.options.map((pos) => (
                      <option key={pos} value={pos}>
                        {pos}
                      </option>
                    ))}
                  </optgroup>
                ))}
              </select>
              {teacherForm.errors.position && <span className="error-msg">{teacherForm.errors.position}</span>}
            </div>
            <div className="field">
              <label htmlFor="tr-tasks">Tugas Tambahan</label>
              <select
                id="tr-tasks"
                className="control-input"
                value={teacherForm.data.additional_tasks}
                onChange={(e) => teacherForm.setData('additional_tasks', e.target.value)}
              >
                <option value="">Tidak ada tugas tambahan</option>
                {teacherForm.data.additional_tasks &&
                  !ADDITIONAL_TASK_OPTIONS.includes(teacherForm.data.additional_tasks) && (
                    <option value={teacherForm.data.additional_tasks}>{teacherForm.data.additional_tasks}</option>
                  )}
                {ADDITIONAL_TASK_OPTIONS.map((task) => (
                  <option key={task} value={task}>
                    {task}
                  </option>
                ))}
              </select>
              {teacherForm.errors.additional_tasks && (
                <span className="error-msg">{teacherForm.errors.additional_tasks}</span>
              )}
            </div>

            {canManageTeachers && (!editingTeacher || editingTeacher.account) && (
              <div className="form-section">
                <div className="form-section-title">Akun Guru</div>
                <p className="cell-sub" style={{ margin: 0 }}>
                  Nama pengguna mengikuti PegID, atau NUPTK bila PegID kosong
                  {editingTeacher?.account ? ` (saat ini: ${editingTeacher.account.username})` : ''}.
                </p>
                <div className="field">
                  <label htmlFor="tr-role">Peran Akun</label>
                  <select
                    id="tr-role"
                    className="control-input"
                    value={teacherForm.data.role}
                    onChange={(e) => teacherForm.setData('role', e.target.value as 'guru' | 'wali_kelas')}
                    required
                  >
                    <option value="guru">Guru</option>
                    <option value="wali_kelas">Wali Kelas</option>
                  </select>
                  {teacherForm.errors.role && <span className="error-msg">{teacherForm.errors.role}</span>}
                </div>
                <div className="grid-2">
                  <div className="field">
                    <label htmlFor="tr-password">
                      {editingTeacher ? 'Kata Sandi Baru (kosongkan jika tidak diubah)' : 'Kata Sandi (min. 8 karakter)'}
                    </label>
                    <input
                      id="tr-password"
                      type="password"
                      className="control-input"
                      value={teacherForm.data.password}
                      onChange={(e) => teacherForm.setData('password', e.target.value)}
                      required={!editingTeacher}
                      minLength={8}
                      autoComplete="new-password"
                    />
                    {teacherForm.errors.password && (
                      <span className="error-msg">{teacherForm.errors.password}</span>
                    )}
                  </div>
                  <div className="field">
                    <label htmlFor="tr-pin">
                      PIN Pemindai QR {editingTeacher ? '(opsional / ganti)' : '(6–16 digit, opsional)'}
                    </label>
                    <input
                      id="tr-pin"
                      type="password"
                      className="control-input mono"
                      placeholder="6–16 karakter"
                      value={teacherForm.data.kiosk_pin}
                      onChange={(e) => teacherForm.setData('kiosk_pin', e.target.value)}
                      minLength={6}
                      maxLength={16}
                      inputMode="numeric"
                      autoComplete="new-password"
                    />
                    {teacherForm.errors.kiosk_pin && (
                      <span className="error-msg">{teacherForm.errors.kiosk_pin}</span>
                    )}
                  </div>
                </div>
              </div>
            )}

            {canManageTeachers && editingTeacher && !editingTeacher.account && (
              <p className="cell-sub" style={{ margin: 0 }}>
                Guru ini belum memiliki akun. Simpan data guru, lalu pilih tombol Buat Akun di tabel Data Guru.
              </p>
            )}
          </div>
          <div className="dialog-footer dialog-footer-inline">
            <button type="button" className="btn" onClick={() => setTeacherModalOpen(false)}>Batal</button>
            <button type="submit" className="btn btn-primary" disabled={teacherForm.processing}>
              <span>{teacherForm.processing ? 'Menyimpan...' : 'Simpan'}</span>
            </button>
          </div>
        </form>
      </NativeDialog>

      <NativeDialog
        open={accountModalOpen}
        onClose={closeTeacherAccountModal}
        title="Buat Akun Guru"
      >
        <form onSubmit={submitTeacherAccount}>
          <div className="form-stack">
            {accountTeacher && (
              <p className="cell-sub" style={{ margin: 0 }}>
                Buat akun untuk <strong>{accountTeacher.name}</strong>. Nama pengguna:{' '}
                <span className="mono">{accountTeacher.nip || accountTeacher.nuptk || '-'}</span>.
              </p>
            )}
            {accountTeacher && !(accountTeacher.nip || accountTeacher.nuptk) && (
              <span className="error-msg">
                Isi PegID atau NUPTK guru terlebih dahulu melalui menu Edit agar akun dapat dibuat.
              </span>
            )}
            <div className="field">
              <label htmlFor="acc-role">Peran Akun</label>
              <select
                id="acc-role"
                className="control-input"
                value={accountForm.data.role}
                onChange={(e) => accountForm.setData('role', e.target.value as 'guru' | 'wali_kelas')}
                required
              >
                <option value="guru">Guru</option>
                <option value="wali_kelas">Wali Kelas</option>
              </select>
              {accountForm.errors.role && <span className="error-msg">{accountForm.errors.role}</span>}
            </div>
            <div className="grid-2">
              <div className="field">
                <label htmlFor="acc-password">Kata Sandi (min. 8 karakter)</label>
                <input
                  id="acc-password"
                  type="password"
                  className="control-input"
                  value={accountForm.data.password}
                  onChange={(e) => accountForm.setData('password', e.target.value)}
                  required
                  minLength={8}
                  autoComplete="new-password"
                />
                {accountForm.errors.password && <span className="error-msg">{accountForm.errors.password}</span>}
              </div>
              <div className="field">
                <label htmlFor="acc-pin">PIN Pemindai QR (opsional)</label>
                <input
                  id="acc-pin"
                  type="password"
                  className="control-input mono"
                  placeholder="6–16 karakter"
                  value={accountForm.data.kiosk_pin}
                  onChange={(e) => accountForm.setData('kiosk_pin', e.target.value)}
                  minLength={6}
                  maxLength={16}
                  inputMode="numeric"
                  autoComplete="new-password"
                />
                {accountForm.errors.kiosk_pin && <span className="error-msg">{accountForm.errors.kiosk_pin}</span>}
              </div>
            </div>
            {accountForm.errors.username && <span className="error-msg">{accountForm.errors.username}</span>}
          </div>
          <div className="dialog-footer dialog-footer-inline">
            <button type="button" className="btn" onClick={closeTeacherAccountModal}>Batal</button>
            <button
              type="submit"
              className="btn btn-primary"
              disabled={accountForm.processing || !accountTeacher || !(accountTeacher.nip || accountTeacher.nuptk)}
            >
              <span>{accountForm.processing ? 'Menyimpan...' : 'Simpan Akun'}</span>
            </button>
          </div>
        </form>
      </NativeDialog>

      <NativeDialog
        open={classModalOpen}
        onClose={() => setClassModalOpen(false)}
        title={editingClass ? 'Edit Rombongan Belajar' : 'Tambah Kelas Baru'}
      >
        <form onSubmit={submitClass}>
          <div className="form-stack">
            <div className="field">
              <label htmlFor="cl-year">Tahun Ajaran</label>
              <select
                id="cl-year"
                className="control-input"
                value={classForm.data.academic_year_id}
                onChange={(e) => classForm.setData('academic_year_id', e.target.value)}
                required
              >
                {academicYears.map((y) => (
                  <option key={y.id} value={String(y.id)}>
                    {y.name} ({y.semester})
                  </option>
                ))}
              </select>
            </div>
            <div className="grid-2">
              <div className="field">
                <label htmlFor="cl-name">Nama Kelas</label>
                <input
                  id="cl-name"
                  type="text"
                  className="control-input"
                  placeholder="Contoh: VII-B"
                  value={classForm.data.name}
                  onChange={(e) => classForm.setData('name', e.target.value)}
                  required
                />
              </div>
              <div className="field">
                <label htmlFor="cl-level">Tingkat</label>
                <input
                  id="cl-level"
                  type="text"
                  className="control-input"
                  placeholder="VII / VIII / IX"
                  value={classForm.data.level}
                  onChange={(e) => classForm.setData('level', e.target.value)}
                  required
                />
              </div>
            </div>
            <div className="field">
              <label htmlFor="cl-wali">Wali Kelas</label>
              <select
                id="cl-wali"
                className="control-input"
                value={classForm.data.homeroom_teacher_id}
                onChange={(e) => classForm.setData('homeroom_teacher_id', e.target.value)}
              >
                <option value="">-- Belum ditentukan --</option>
                {teachers
                  .filter((t) => t.isActive)
                  .map((t) => (
                    <option key={t.id} value={String(t.id)}>
                      {t.name}
                    </option>
                  ))}
              </select>
            </div>
          </div>
          <div className="dialog-footer dialog-footer-inline">
            <button type="button" className="btn" onClick={() => setClassModalOpen(false)}>Batal</button>
            <button type="submit" className="btn btn-primary" disabled={classForm.processing}>
              <span>{classForm.processing ? 'Menyimpan...' : 'Simpan'}</span>
            </button>
          </div>
        </form>
      </NativeDialog>

      <NativeDialog
        open={confirmState !== null}
        onClose={() => setConfirmState(null)}
        title={confirmState?.title ?? 'Konfirmasi'}
      >
        <p style={{ margin: 0 }}>{confirmState?.message}</p>
        <div className="dialog-footer dialog-footer-inline">
          <button type="button" className="btn" onClick={() => setConfirmState(null)}>
            Batal
          </button>
          <button
            type="button"
            className={confirmState?.danger ? 'btn btn-danger' : 'btn btn-primary'}
            onClick={() => {
              const fn = confirmState?.onConfirm;
              setConfirmState(null);
              fn?.();
            }}
          >
            <span>{confirmState?.confirmLabel ?? 'Lanjutkan'}</span>
          </button>
        </div>
      </NativeDialog>

      <NativeDialog
        open={importError !== null}
        onClose={() => setImportError(null)}
        title="Impor Gagal"
      >
        <p style={{ margin: 0 }}>{importError}</p>
        <div className="dialog-footer" style={{ paddingInline: 0, paddingBlockEnd: 0, marginTop: '1.15rem', border: 0 }}>
          <button type="button" className="btn btn-primary" onClick={() => setImportError(null)}>
            Tutup
          </button>
        </div>
      </NativeDialog>
    </>
  );
}
