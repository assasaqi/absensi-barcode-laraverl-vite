import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
  ChartBar,
  PencilSimple,
  Plus,
  Trash,
  Warning,
} from '@phosphor-icons/react';
import { FormEvent, useMemo, useState } from 'react';
import { NativeDialog } from '../components/NativeDialog';
import { PrintReportFooter, PrintReportHeader } from '../components/PrintReportHeader';
import { getTodayIso } from '../services/date';
import { teacherToneStyle } from '../services/scheduleColor';
import {
  MAPEL_GROUPS,
  MAPEL_SET,
  resolveMapelFromTeacherPosition,
} from '../services/teacherMapel';
import { SharedPageProps } from '../types/attendance';

interface ScheduleRow {
  id: number;
  teacherId: number;
  teacherName: string;
  teacherNip: string | null;
  teacherPosition: string | null;
  teacherActive: boolean | null;
  dayOfWeek: number;
  mapel: string;
  kelas: string;
  jamKe: string;
  keterangan: string;
}

interface TeacherOption {
  id: number;
  name: string;
  nip: string | null;
  position: string;
  isActive: boolean;
}

interface TeachingScheduleProps extends SharedPageProps {
  schedules: ScheduleRow[];
  teachers: TeacherOption[];
  classes: string[];
}

interface ScheduleFormData {
  teacher_id: string;
  day_of_week: string;
  mapel: string;
  kelas: string;
  jam_ke: string[];
  keterangan: string;
}

interface ConfirmActionState {
  title: string;
  message: string;
  confirmLabel: string;
  danger?: boolean;
  onConfirm: () => void;
}

interface ConflictInfo {
  key: string;
  message: string;
}

const DAY_ORDER = [1, 2, 3, 4, 5, 6] as const;

const DAY_LABELS: Record<number, string> = {
  1: 'Senin',
  2: 'Selasa',
  3: 'Rabu',
  4: 'Kamis',
  5: 'Jumat',
  6: 'Sabtu',
  7: 'Minggu',
};

const SLOT_COUNT = 8;
const SLOT_RANGES = [
  '07.00–07.45',
  '07.45–08.30',
  '08.30–09.15',
  '09.15–10.00',
  '10.00–10.45',
  '10.45–11.30',
  '11.30–12.15',
  '12.15–13.00',
];

const JAM_KE_OPTIONS = Array.from({ length: SLOT_COUNT }, (_, idx) => `Jam ke-${idx + 1}`);
const JAM_KE_SET = new Set(JAM_KE_OPTIONS);

function parseSlots(raw: string): number[] {
  const slots = new Set<number>();
  for (const match of raw.matchAll(/Jam\s*ke-?\s*(\d+)/gi)) {
    const slot = Number(match[1]);
    if (slot >= 1 && slot <= SLOT_COUNT) slots.add(slot);
  }
  return Array.from(slots).sort((a, b) => a - b);
}

function formatSlots(slots: number[]): string {
  return slots.map((slot) => `Jam ke-${slot}`).join(', ');
}

function normalizeClass(value: string): string {
  return value.trim().toLowerCase().replace(/\s+/g, ' ');
}

function buildClassOptions(classes: string[], schedules: ScheduleRow[]): string[] {
  const set = new Set<string>(classes.map((name) => name.trim()).filter(Boolean));
  for (const row of schedules) {
    if (row.kelas.trim()) set.add(row.kelas.trim());
  }
  return Array.from(set).sort((a, b) => a.localeCompare(b, 'id', { numeric: true }));
}

export default function TeachingSchedulePage() {
  const { props } = usePage<TeachingScheduleProps>();
  const { schedules, teachers, classes, schoolSetting, activeAcademicYear } = props;

  const [search, setSearch] = useState('');
  const [classFilter, setClassFilter] = useState<string>(
    () => buildClassOptions(classes, schedules)[0] ?? '',
  );

  const [modalOpen, setModalOpen] = useState(false);
  const [editingSchedule, setEditingSchedule] = useState<ScheduleRow | null>(null);
  const [confirmState, setConfirmState] = useState<ConfirmActionState | null>(null);

  const defaultTeacherId = useMemo(() => {
    const active = teachers.find((teacher) => teacher.isActive) ?? teachers[0];
    return active ? String(active.id) : '';
  }, [teachers]);

  const form = useForm<ScheduleFormData>({
    teacher_id: defaultTeacherId,
    day_of_week: '1',
    mapel: '',
    kelas: '',
    jam_ke: [],
    keterangan: '',
  });

  const errorsRecord = form.errors as Record<string, string | undefined>;
  const jamKeError = form.errors.jam_ke ?? errorsRecord['jam_ke.0'];
  const serverConflict = errorsRecord.bentrok ?? '';

  const findTeacher = (teacherId: string) =>
    teachers.find((teacher) => String(teacher.id) === teacherId);

  const updateField = <K extends keyof ScheduleFormData>(key: K, value: ScheduleFormData[K]) => {
    form.clearErrors();
    form.setData({ ...form.data, [key]: value } as ScheduleFormData);
  };

  const handleTeacherChange = (teacherId: string) => {
    form.clearErrors();
    form.setData({
      ...form.data,
      teacher_id: teacherId,
      mapel: resolveMapelFromTeacherPosition(findTeacher(teacherId)?.position),
    });
  };

  const toggleJamKe = (value: string) => {
    const current = form.data.jam_ke;
    updateField(
      'jam_ke',
      current.includes(value) ? current.filter((item) => item !== value) : [...current, value],
    );
  };

  const classOptions = useMemo(() => buildClassOptions(classes, schedules), [classes, schedules]);
  const activeClass = classOptions.includes(classFilter)
    ? classFilter
    : (classOptions[0] ?? '');

  const searchedSchedules = useMemo(() => {
    const query = search.trim().toLowerCase();
    if (!query) return schedules;

    return schedules.filter((row) => {
      const haystack = [
        row.teacherName,
        row.teacherNip ?? '',
        row.teacherPosition ?? '',
        row.mapel,
        row.kelas,
        row.jamKe,
        DAY_LABELS[row.dayOfWeek] ?? '',
        row.keterangan,
      ]
        .join(' ')
        .toLowerCase();

      return haystack.includes(query);
    });
  }, [schedules, search]);

  const weeklySchedules = useMemo(() => {
    const targetClass = normalizeClass(activeClass);
    if (!targetClass) return searchedSchedules;
    return searchedSchedules.filter((row) => normalizeClass(row.kelas) === targetClass);
  }, [searchedSchedules, activeClass]);

  // Deteksi bentrok pada data yang sudah tersimpan (mis. data lama) agar bisa ditandai.
  const conflictIds = useMemo(() => {
    const ids = new Set<number>();
    for (let i = 0; i < schedules.length; i += 1) {
      for (let j = i + 1; j < schedules.length; j += 1) {
        const a = schedules[i];
        const b = schedules[j];
        if (a.dayOfWeek !== b.dayOfWeek) continue;

        const slotsA = parseSlots(a.jamKe);
        const slotsB = parseSlots(b.jamKe);
        if (!slotsA.some((slot) => slotsB.includes(slot))) continue;

        const sameTeacher = a.teacherId === b.teacherId;
        const sameClass =
          normalizeClass(a.kelas) !== '' &&
          normalizeClass(a.kelas) === normalizeClass(b.kelas);

        if (sameTeacher || sameClass) {
          ids.add(a.id);
          ids.add(b.id);
        }
      }
    }
    return ids;
  }, [schedules]);

  // Deteksi bentrok langsung saat mengisi form (guru dan kelas pada hari & jam yang sama).
  const liveConflicts = useMemo<ConflictInfo[]>(() => {
    if (!modalOpen) return [];

    const candidateSlots = parseSlots(form.data.jam_ke.join(', '));
    if (candidateSlots.length === 0) return [];

    const day = Number(form.data.day_of_week);
    const teacherId = Number(form.data.teacher_id);
    const kelas = normalizeClass(form.data.kelas);
    const displayClass = form.data.kelas.trim();
    const dayLabel = DAY_LABELS[day] ?? '-';
    const teacherName = teachers.find((teacher) => teacher.id === teacherId)?.name ?? 'Guru';
    const conflicts: ConflictInfo[] = [];

    for (const row of schedules) {
      if (editingSchedule && row.id === editingSchedule.id) continue;
      if (row.dayOfWeek !== day) continue;

      const rowSlots = parseSlots(row.jamKe);
      const overlap = candidateSlots.filter((slot) => rowSlots.includes(slot));
      if (overlap.length === 0) continue;

      const overlapLabel = formatSlots(overlap);

      if (teacherId > 0 && row.teacherId === teacherId) {
        conflicts.push({
          key: `guru-${row.id}`,
          message: `Bentrok Guru: ${teacherName} sudah mengajar ${row.mapel} di kelas ${row.kelas || '-'} pada ${dayLabel} (${overlapLabel}).`,
        });
      }

      if (kelas !== '' && normalizeClass(row.kelas) === kelas) {
        conflicts.push({
          key: `kelas-${row.id}`,
          message: `Bentrok Kelas: Kelas ${displayClass} sudah terisi ${row.mapel} oleh ${row.teacherName} pada ${dayLabel} (${overlapLabel}).`,
        });
      }
    }

    return conflicts;
  }, [
    modalOpen,
    form.data.teacher_id,
    form.data.day_of_week,
    form.data.kelas,
    form.data.jam_ke,
    schedules,
    teachers,
    editingSchedule,
  ]);

  const conflictMessages = useMemo(() => {
    if (liveConflicts.length > 0) return liveConflicts.map((conflict) => conflict.message);
    if (!serverConflict) return [];
    return serverConflict.split('\n').map((line) => line.trim()).filter(Boolean);
  }, [liveConflicts, serverConflict]);

  const legacyJamKe = useMemo(
    () => form.data.jam_ke.filter((item) => !JAM_KE_SET.has(item)),
    [form.data.jam_ke],
  );

  const openCreate = (day: number = DAY_ORDER[0], slot?: number) => {
    setEditingSchedule(null);
    form.clearErrors();
    form.setData({
      teacher_id: defaultTeacherId,
      day_of_week: String(day),
      mapel: resolveMapelFromTeacherPosition(findTeacher(defaultTeacherId)?.position),
      kelas: activeClass,
      jam_ke: slot ? [`Jam ke-${slot}`] : [],
      keterangan: '',
    });
    setModalOpen(true);
  };

  const openEdit = (row: ScheduleRow) => {
    setEditingSchedule(row);
    form.clearErrors();
    form.setData({
      teacher_id: String(row.teacherId),
      day_of_week: String(row.dayOfWeek),
      mapel: row.mapel,
      kelas: row.kelas,
      jam_ke: row.jamKe
        .split(',')
        .map((item) => item.trim())
        .filter(Boolean),
      keterangan: row.keterangan,
    });
    setModalOpen(true);
  };

  const requestDelete = (row: ScheduleRow) => {
    setConfirmState({
      title: 'Hapus Jadwal Mengajar',
      message: `Hapus jadwal ${row.mapel} di kelas ${row.kelas || '-'} hari ${DAY_LABELS[row.dayOfWeek] ?? '-'}?`,
      confirmLabel: 'Hapus',
      danger: true,
      onConfirm: () =>
        router.delete(`/teaching-schedules/${row.id}`, {
          preserveScroll: true,
        }),
    });
  };

  const submitSchedule = (e: FormEvent) => {
    e.preventDefault();

    if (form.data.jam_ke.length === 0) {
      form.setError('jam_ke', 'Pilih minimal 1 jam pelajaran.');
      return;
    }

    if (liveConflicts.length > 0) return;

    const savedClass = form.data.kelas;
    const onSuccess = () => {
      setModalOpen(false);
      if (savedClass) setClassFilter(savedClass);
    };

    if (editingSchedule) {
      form.put(`/teaching-schedules/${editingSchedule.id}`, {
        preserveScroll: true,
        onSuccess,
      });
      return;
    }

    form.post('/teaching-schedules', {
      preserveScroll: true,
      onSuccess,
    });
  };

  const todayIso = getTodayIso();
  const printSubtitle = [
    'Jadwal Mingguan',
    activeClass ? `Kelas ${activeClass}` : '',
    activeAcademicYear
      ? `Tahun Ajaran ${activeAcademicYear.name} (${activeAcademicYear.semester === 'genap' ? 'Genap' : 'Ganjil'})`
      : '',
  ]
    .filter(Boolean)
    .join(' · ');

  const weeklyConflictCount = weeklySchedules.filter((row) => conflictIds.has(row.id)).length;

  return (
    <>
      <Head title="Jadwal Mengajar" />
      <style>{`@page { size: A4 landscape; margin: 10mm; }`}</style>

      <div className="report-page">
        <PrintReportHeader
          schoolSetting={schoolSetting}
          title="Jadwal Mengajar"
          subtitle={printSubtitle}
        />

        <div className="page-header no-print">
          <h1 className="page-title">Jadwal Mengajar</h1>
        </div>

        <div className="schedule-toolbar no-print">
          <search className="field schedule-search">
            <label htmlFor="schedule-search" className="visually-hidden">
              Cari jadwal
            </label>
            <input
              id="schedule-search"
              type="search"
              className="control-input"
              placeholder="Cari jadwal..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </search>

          {classOptions.length > 0 && (
            <div className="field schedule-class-filter">
              <label htmlFor="schedule-class" className="visually-hidden">
                Kelas
              </label>
              <select
                id="schedule-class"
                className="control-input"
                value={activeClass}
                onChange={(e) => setClassFilter(e.target.value)}
              >
                {classOptions.map((name) => (
                  <option key={name} value={name}>
                    {name}
                  </option>
                ))}
              </select>
            </div>
          )}

          <div className="schedule-toolbar-actions">
            <Link href="/teaching-schedules/recap" className="btn btn-tonal">
              <md-ripple />
              <ChartBar size={18} aria-hidden="true" />
              <span>Rekap Jadwal Mengajar</span>
            </Link>
            <button type="button" className="btn btn-primary" onClick={() => openCreate()}>
              <Plus size={18} aria-hidden="true" />
              <span>Tambah</span>
            </button>
          </div>
        </div>

        <section className="panel-table schedule-panel">
            <div
              className="table-wrapper schedule-grid-wrapper"
              tabIndex={0}
              role="region"
              aria-label="Kalender jadwal mengajar mingguan"
            >
              <table className="schedule-grid-table">
                <thead>
                  <tr>
                    <th scope="col" className="schedule-slot-head">
                      Jam Ke-
                    </th>
                    {DAY_ORDER.map((day) => (
                      <th key={day} scope="col" className="schedule-day-head">
                        <span className="schedule-day-name">{DAY_LABELS[day]}</span>
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {Array.from({ length: SLOT_COUNT }, (_, idx) => {
                    const slot = idx + 1;
                    return (
                      <tr key={slot}>
                        <th scope="row" className="schedule-slot-head">
                          <span className="schedule-slot-name">Jam ke-{slot}</span>
                          <span className="schedule-slot-range">{SLOT_RANGES[idx]}</span>
                        </th>
                        {DAY_ORDER.map((day) => {
                          const slotItems = weeklySchedules.filter(
                            (row) => row.dayOfWeek === day && parseSlots(row.jamKe).includes(slot),
                          );

                          return (
                            <td key={day} className="schedule-cell">
                              <div className="schedule-cell-items">
                                {slotItems.map((item) => {
                                  const isConflict = conflictIds.has(item.id);
                                  return (
                                    <div
                                      key={item.id}
                                      className="schedule-chip schedule-chip-interactive"
                                      style={teacherToneStyle(item.teacherId)}
                                      data-conflict={isConflict ? 'true' : undefined}
                                    >
                                      <button
                                        type="button"
                                        className="schedule-chip-main"
                                        title={`${item.teacherName}${item.teacherPosition ? ` (${item.teacherPosition})` : ''} · ${item.kelas || '-'} · ${item.mapel} · ${item.jamKe}${item.keterangan ? ` · ${item.keterangan}` : ''}`}
                                        onClick={() => openEdit(item)}
                                      >
                                        <span className="schedule-chip-class">
                                          <span>{item.kelas || '-'}</span>
                                          {isConflict && (
                                            <Warning size={12} weight="fill" aria-hidden="true" />
                                          )}
                                        </span>
                                        <span className="schedule-chip-mapel">{item.mapel}</span>
                                        <span className="schedule-chip-teacher">{item.teacherName}</span>
                                        {item.teacherPosition && (
                                          <span className="schedule-chip-position">{item.teacherPosition}</span>
                                        )}
                                      </button>
                                      <span className="schedule-chip-actions">
                                        <button
                                          type="button"
                                          className="schedule-chip-action"
                                          aria-label={`Edit jadwal ${item.mapel} kelas ${item.kelas || '-'} ${DAY_LABELS[day] ?? ''}`}
                                          title="Edit jadwal"
                                          onClick={() => openEdit(item)}
                                        >
                                          <PencilSimple size={12} weight="bold" aria-hidden="true" />
                                        </button>
                                        <button
                                          type="button"
                                          className="schedule-chip-action schedule-chip-action-danger"
                                          aria-label={`Hapus jadwal ${item.mapel} kelas ${item.kelas || '-'} ${DAY_LABELS[day] ?? ''}`}
                                          title="Hapus jadwal"
                                          onClick={() => requestDelete(item)}
                                        >
                                          <Trash size={12} weight="bold" aria-hidden="true" />
                                        </button>
                                      </span>
                                    </div>
                                  );
                                })}
                                {slotItems.length === 0 && (
                                  <button
                                    type="button"
                                    className="schedule-cell-add"
                                    onClick={() => openCreate(day, slot)}
                                    aria-label={`Tambah jadwal ${DAY_LABELS[day]} Jam ke-${slot}`}
                                    title="Tambah jadwal"
                                  >
                                    <Plus size={14} className="icon-green" aria-hidden="true" />
                                  </button>
                                )}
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
              <span className="num">Menampilkan {weeklySchedules.length} entri</span>
              {weeklyConflictCount > 0 && (
                <span className="schedule-conflict-note">
                  <Warning size={14} weight="fill" aria-hidden="true" />
                  <span>{weeklyConflictCount} jadwal bentrok</span>
                </span>
              )}
            </div>
          </section>

        <PrintReportFooter schoolSetting={schoolSetting} signedDateIso={todayIso} />
      </div>

      <NativeDialog
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editingSchedule ? 'Edit Jadwal Mengajar' : 'Tambah Jadwal Mengajar'}
      >
        <form onSubmit={submitSchedule}>
          <div className="form-stack">
            <div className="field">
              <label htmlFor="sch-teacher">Guru</label>
              <select
                id="sch-teacher"
                className="control-input"
                value={form.data.teacher_id}
                onChange={(e) => handleTeacherChange(e.target.value)}
                required
              >
                <option value="" disabled>
                  Pilih guru
                </option>
                {teachers.map((teacher) => (
                  <option key={teacher.id} value={String(teacher.id)}>
                    {teacher.name}
                    {teacher.isActive ? '' : ' (Nonaktif)'}
                  </option>
                ))}
              </select>
              {form.errors.teacher_id && <span className="error-msg">{form.errors.teacher_id}</span>}
            </div>

            <div className="grid-2">
              <div className="field">
                <label htmlFor="sch-day">Hari</label>
                <select
                  id="sch-day"
                  className="control-input"
                  value={form.data.day_of_week}
                  onChange={(e) => updateField('day_of_week', e.target.value)}
                  required
                >
                  {DAY_ORDER.map((day) => (
                    <option key={day} value={String(day)}>
                      {DAY_LABELS[day]}
                    </option>
                  ))}
                </select>
                {form.errors.day_of_week && (
                  <span className="error-msg">{form.errors.day_of_week}</span>
                )}
              </div>

              <div className="field">
                <label htmlFor="sch-kelas">Kelas</label>
                <select
                  id="sch-kelas"
                  className="control-input"
                  value={form.data.kelas}
                  onChange={(e) => updateField('kelas', e.target.value)}
                  required
                >
                  <option value="" disabled>
                    Pilih kelas
                  </option>
                  {form.data.kelas.trim() !== '' && !classOptions.includes(form.data.kelas) && (
                    <option value={form.data.kelas}>{form.data.kelas}</option>
                  )}
                  {classOptions.map((name) => (
                    <option key={name} value={name}>
                      {name}
                    </option>
                  ))}
                </select>
                {form.errors.kelas && <span className="error-msg">{form.errors.kelas}</span>}
              </div>
            </div>

            <div className="field">
              <label htmlFor="sch-mapel">Mata Pelajaran</label>
              <select
                id="sch-mapel"
                className="control-input"
                value={form.data.mapel}
                onChange={(e) => updateField('mapel', e.target.value)}
                required
              >
                <option value="" disabled>
                  Pilih mata pelajaran
                </option>
                {form.data.mapel && !MAPEL_SET.has(form.data.mapel) && (
                  <option value={form.data.mapel}>{form.data.mapel}</option>
                )}
                {MAPEL_GROUPS.map((group) => (
                  <optgroup key={group.label} label={group.label}>
                    {group.options.map((mapel) => (
                      <option key={mapel} value={mapel}>
                        {mapel}
                      </option>
                    ))}
                  </optgroup>
                ))}
              </select>
              {form.errors.mapel && <span className="error-msg">{form.errors.mapel}</span>}
            </div>

            <div className="field">
              <span className="rule-ops-label" id="sch-jam-label">
                Jam Ke
              </span>
              <div className="schedule-slot-grid" role="group" aria-labelledby="sch-jam-label">
                {[...legacyJamKe, ...JAM_KE_OPTIONS].map((jamKe) => (
                  <button
                    key={jamKe}
                    type="button"
                    className="schedule-slot-toggle"
                    aria-pressed={form.data.jam_ke.includes(jamKe)}
                    onClick={() => toggleJamKe(jamKe)}
                  >
                    {jamKe}
                  </button>
                ))}
              </div>
              {jamKeError && <span className="error-msg">{jamKeError}</span>}
            </div>

            <div className="field">
              <label htmlFor="sch-ket">Keterangan</label>
              <input
                id="sch-ket"
                type="text"
                className="control-input"
                value={form.data.keterangan}
                onChange={(e) => updateField('keterangan', e.target.value)}
              />
              {form.errors.keterangan && (
                <span className="error-msg">{form.errors.keterangan}</span>
              )}
            </div>

            {conflictMessages.length > 0 && (
              <div role="alert" className="schedule-conflict-alert">
                <Warning size={18} weight="fill" aria-hidden="true" />
                <div>
                  <strong className="schedule-conflict-title">Jadwal bentrok</strong>
                  <ul className="schedule-conflict-list">
                    {conflictMessages.map((message, idx) => (
                      <li key={`${idx}-${message}`}>{message}</li>
                    ))}
                  </ul>
                </div>
              </div>
            )}
          </div>

          <div className="dialog-footer dialog-footer-inline">
            <button type="button" className="btn" onClick={() => setModalOpen(false)}>
              Batal
            </button>
            <button
              type="submit"
              className="btn btn-primary"
              disabled={form.processing || liveConflicts.length > 0}
              title={
                liveConflicts.length > 0
                  ? 'Selesaikan bentrok jadwal terlebih dahulu'
                  : undefined
              }
            >
              <span>{form.processing ? 'Menyimpan...' : 'Simpan'}</span>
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
    </>
  );
}
