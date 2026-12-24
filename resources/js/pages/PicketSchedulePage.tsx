import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CalendarDots, PencilSimple, Plus, Printer, Trash } from '@phosphor-icons/react';
import { FormEvent, useMemo, useState } from 'react';
import { NativeDialog } from '../components/NativeDialog';
import { PrintReportFooter, PrintReportHeader } from '../components/PrintReportHeader';
import { RowActionMenu } from '../components/RowActionMenu';
import { TimePickerInput } from '../components/TimePickerInput';
import { getTodayIso } from '../services/date';
import { SharedPageProps } from '../types/attendance';

interface PicketScheduleRow {
  id: number;
  teacherId: number;
  teacherName: string;
  teacherNip: string | null;
  teacherActive: boolean | null;
  dayOfWeek: number;
  jamMasuk: string | null;
  jamPulang: string | null;
  kegiatan: string | null;
}

interface TeacherOption {
  id: number;
  name: string;
  nip: string | null;
  position: string;
  isActive: boolean;
}

interface PicketScheduleProps extends SharedPageProps {
  schedules: PicketScheduleRow[];
  teachers: TeacherOption[];
  kegiatanOptions: string[];
}

interface PicketFormData {
  teacher_id: string;
  day_of_week: string;
  jam_masuk: string;
  jam_pulang: string;
  kegiatan: string;
}

interface ConfirmActionState {
  title: string;
  message: string;
  confirmLabel: string;
  danger?: boolean;
  onConfirm: () => void;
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

export default function PicketSchedulePage() {
  const { props } = usePage<PicketScheduleProps>();
  const { auth, schedules, teachers, kegiatanOptions, schoolSetting, activeAcademicYear } = props;
  const canManage = auth.user?.role === 'admin' || Boolean(auth.user?.isWakaKurikulum);

  const [search, setSearch] = useState('');
  const [modalOpen, setModalOpen] = useState(false);
  const [editingSchedule, setEditingSchedule] = useState<PicketScheduleRow | null>(null);
  const [confirmState, setConfirmState] = useState<ConfirmActionState | null>(null);

  const form = useForm<PicketFormData>({
    teacher_id: '',
    day_of_week: String(DAY_ORDER[0]),
    jam_masuk: '',
    jam_pulang: '',
    kegiatan: '',
  });

  const selectedDay = Number(form.data.day_of_week);
  const assignedTeacherIds = useMemo(() => {
    return new Set(
      schedules
        .filter(
          (row) => row.dayOfWeek === selectedDay && row.id !== editingSchedule?.id,
        )
        .map((row) => row.teacherId),
    );
  }, [schedules, selectedDay, editingSchedule]);

  const filteredSchedules = useMemo(() => {
    const query = search.trim().toLowerCase();
    if (!query) return schedules;

    return schedules.filter((row) => {
      const haystack = [
        row.teacherName,
        row.teacherNip ?? '',
        row.kegiatan ?? '',
        DAY_LABELS[row.dayOfWeek] ?? '',
      ]
        .join(' ')
        .toLowerCase();

      return haystack.includes(query);
    });
  }, [schedules, search]);

  const pickTeacherForDay = (day: number, ignoreId?: number): string => {
    const assigned = new Set(
      schedules
        .filter((row) => row.dayOfWeek === day && row.id !== ignoreId)
        .map((row) => row.teacherId),
    );
    const candidate =
      teachers.find((teacher) => teacher.isActive && !assigned.has(teacher.id)) ??
      teachers.find((teacher) => !assigned.has(teacher.id));

    return candidate ? String(candidate.id) : '';
  };

  const openCreate = (day: number) => {
    setEditingSchedule(null);
    form.clearErrors();
    form.setData({
      teacher_id: pickTeacherForDay(day),
      day_of_week: String(day),
      jam_masuk: '',
      jam_pulang: '',
      kegiatan: '',
    });
    setModalOpen(true);
  };

  const openEdit = (row: PicketScheduleRow) => {
    setEditingSchedule(row);
    form.clearErrors();
    form.setData({
      teacher_id: String(row.teacherId),
      day_of_week: String(row.dayOfWeek),
      jam_masuk: row.jamMasuk ?? '',
      jam_pulang: row.jamPulang ?? '',
      kegiatan: row.kegiatan ?? '',
    });
    setModalOpen(true);
  };

  const handleDayChange = (value: string) => {
    form.clearErrors();
    const day = Number(value);
    const assigned = new Set(
      schedules
        .filter((row) => row.dayOfWeek === day && row.id !== editingSchedule?.id)
        .map((row) => row.teacherId),
    );
    const currentTeacherId = Number(form.data.teacher_id);

    form.setData({
      ...form.data,
      day_of_week: value,
      teacher_id: assigned.has(currentTeacherId)
        ? pickTeacherForDay(day, editingSchedule?.id)
        : form.data.teacher_id,
    });
  };

  const submitPicket = (event: FormEvent) => {
    event.preventDefault();

    const onSuccess = () => setModalOpen(false);

    if (editingSchedule) {
      form.put(`/picket-schedules/${editingSchedule.id}`, {
        preserveScroll: true,
        onSuccess,
      });
      return;
    }

    form.post('/picket-schedules', {
      preserveScroll: true,
      onSuccess,
    });
  };

  const todayIso = getTodayIso();
  const yearLabel = activeAcademicYear
    ? `Tahun Ajaran ${activeAcademicYear.name} (${activeAcademicYear.semester === 'genap' ? 'Genap' : 'Ganjil'})`
    : '';
  const printSubtitle = ['Jadwal Piket Mingguan', yearLabel].filter(Boolean).join(' · ');
  const activeTeacherCount = teachers.filter((teacher) => teacher.isActive).length;
  const emptyLabel = search.trim()
    ? 'Tidak ada guru piket yang cocok.'
    : 'Belum ada guru piket.';

  const requestDelete = (row: PicketScheduleRow) => {
    setConfirmState({
      title: 'Hapus Jadwal Piket',
      message: `Hapus jadwal piket ${row.teacherName} hari ${DAY_LABELS[row.dayOfWeek] ?? '-'}?`,
      confirmLabel: 'Hapus',
      danger: true,
      onConfirm: () =>
        router.delete(`/picket-schedules/${row.id}`, {
          preserveScroll: true,
        }),
    });
  };

  return (
    <>
      <Head title="Jadwal Piket Guru" />
      <style>{`@page { size: A4 portrait; margin: 12mm; }`}</style>

      <div className="report-page">
        <PrintReportHeader
          schoolSetting={schoolSetting}
          title="Jadwal Piket Guru"
          subtitle={printSubtitle}
        />

        <div className="page-header no-print">
          <h1 className="page-title">Jadwal Piket</h1>
        </div>

        <div className="schedule-toolbar no-print">
          <search className="field schedule-search">
            <label htmlFor="picket-search" className="visually-hidden">
              Cari guru piket
            </label>
            <input
              id="picket-search"
              type="search"
              className="control-input"
              placeholder="Cari guru piket..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </search>

          <div className="schedule-toolbar-actions">
            <button type="button" className="btn btn-tonal" onClick={() => window.print()}>
              <Printer size={18} className="icon-indigo" aria-hidden="true" />
              <span>Cetak</span>
            </button>
            {canManage && (
              <button
                type="button"
                className="btn btn-primary"
                onClick={() => openCreate(DAY_ORDER[0])}
                disabled={teachers.length === 0}
              >
                <Plus size={18} aria-hidden="true" />
                <span>Tambah</span>
              </button>
            )}
          </div>
        </div>

        <section className="panel-table picket-panel" aria-label="Jadwal piket guru mingguan">
          <div className="panel-table-head">
            <h2 className="panel-table-title">Jadwal Piket Mingguan</h2>
            <span className="status-tag" data-tone="neutral">
              <CalendarDots size={14} className="icon-teal" aria-hidden="true" />
              <span className="num">{schedules.length} penugasan</span>
            </span>
          </div>

          <div
            className="table-wrapper"
            tabIndex={0}
            role="region"
            aria-label="Tabel jadwal piket guru"
          >
            <table className="report-table picket-data-table">
              <thead>
                <tr>
                  <th scope="col" style={{ inlineSize: '3.25rem', textAlign: 'center' }}>
                    No
                  </th>
                  <th scope="col" style={{ inlineSize: '5rem' }}>
                    Hari
                  </th>
                  <th scope="col" style={{ inlineSize: '5.75rem' }}>
                    Jam Masuk
                  </th>
                  <th scope="col" style={{ inlineSize: '5.75rem' }}>
                    Jam Pulang
                  </th>
                  <th scope="col" className="col-nama-guru" style={{ inlineSize: '12rem' }}>
                    Nama Guru
                  </th>
                  <th scope="col" className="col-kegiatan" style={{ inlineSize: '13rem' }}>
                    Kegiatan
                  </th>
                  {canManage && (
                    <th
                      scope="col"
                      className="col-aksi no-print"
                      style={{ inlineSize: '10rem', textAlign: 'right' }}
                    >
                      Aksi
                    </th>
                  )}
                </tr>
              </thead>
              <tbody>
                {filteredSchedules.length === 0 ? (
                  <tr>
                    <td colSpan={canManage ? 7 : 6} style={{ textAlign: 'center', padding: '1.5rem' }}>
                      {emptyLabel}
                    </td>
                  </tr>
                ) : (
                  filteredSchedules.map((row, idx) => (
                    <tr key={row.id}>
                      <td className="num" style={{ textAlign: 'center' }}>
                        {idx + 1}
                      </td>
                      <td>
                        <span className="picket-day-label">
                          {DAY_LABELS[row.dayOfWeek] ?? '-'}
                        </span>
                      </td>
                      <td className="num picket-time-cell">{row.jamMasuk || '-'}</td>
                      <td className="num picket-time-cell">{row.jamPulang || '-'}</td>
                      <td className="col-nama-guru">
                        <div className="picket-teacher-cell">
                          <span className="col-equal-text" style={{ fontWeight: 600 }}>
                            {row.teacherName}
                          </span>
                          {row.teacherActive === false && (
                            <span className="status-tag" data-tone="neutral">
                              Nonaktif
                            </span>
                          )}
                        </div>
                      </td>
                      <td className="col-kegiatan">{row.kegiatan || '-'}</td>
                      {canManage && (
                        <td className="col-aksi no-print" style={{ textAlign: 'right' }}>
                          <RowActionMenu
                            ariaLabel={`Aksi jadwal piket ${row.teacherName}`}
                            actions={[
                              {
                                key: 'edit',
                                label: 'Edit',
                                iconOnly: true,
                                icon: (
                                  <PencilSimple
                                    size={14}
                                    className="icon-amber"
                                    aria-hidden="true"
                                  />
                                ),
                                onClick: () => openEdit(row),
                              },
                              {
                                key: 'delete',
                                label: 'Hapus',
                                iconOnly: true,
                                tone: 'danger',
                                icon: <Trash size={14} aria-hidden="true" />,
                                onClick: () => requestDelete(row),
                              },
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

          <div className="panel-table-foot num">
            <span>
              {filteredSchedules.length} dari {schedules.length} penugasan piket
            </span>
            <span>{activeTeacherCount} guru aktif</span>
          </div>
        </section>

        <PrintReportFooter schoolSetting={schoolSetting} signedDateIso={todayIso} />
      </div>

      <NativeDialog
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editingSchedule ? 'Edit Jadwal Piket' : 'Tambah Jadwal Piket'}
      >
        <form onSubmit={submitPicket}>
          <div className="form-stack">
            <div className="field">
              <label htmlFor="picket-teacher">Guru</label>
              <select
                id="picket-teacher"
                className="control-input"
                value={form.data.teacher_id}
                onChange={(e) => form.setData('teacher_id', e.target.value)}
                required
              >
                <option value="" disabled>
                  Pilih guru
                </option>
                {teachers.map((teacher) => {
                  const isAssigned = assignedTeacherIds.has(teacher.id);
                  return (
                    <option key={teacher.id} value={String(teacher.id)} disabled={isAssigned}>
                      {teacher.name}
                      {teacher.isActive ? '' : ' (Nonaktif)'}
                      {isAssigned ? ' — sudah piket hari ini' : ''}
                    </option>
                  );
                })}
              </select>
              {form.errors.teacher_id && <span className="error-msg">{form.errors.teacher_id}</span>}
            </div>

            <div className="field">
              <label htmlFor="picket-day">Hari</label>
              <select
                id="picket-day"
                className="control-input"
                value={form.data.day_of_week}
                onChange={(e) => handleDayChange(e.target.value)}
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

            <div className="grid-2">
              <div className="field">
                <label htmlFor="picket-jam-masuk">Jam Masuk</label>
                <TimePickerInput
                  id="picket-jam-masuk"
                  value={form.data.jam_masuk}
                  onChange={(nextValue) => form.setData('jam_masuk', nextValue)}
                />
                {form.errors.jam_masuk && (
                  <span className="error-msg">{form.errors.jam_masuk}</span>
                )}
              </div>

              <div className="field">
                <label htmlFor="picket-jam-pulang">Jam Pulang</label>
                <TimePickerInput
                  id="picket-jam-pulang"
                  value={form.data.jam_pulang}
                  onChange={(nextValue) => form.setData('jam_pulang', nextValue)}
                />
                {form.errors.jam_pulang && (
                  <span className="error-msg">{form.errors.jam_pulang}</span>
                )}
              </div>
            </div>

            <div className="field">
              <label htmlFor="picket-kegiatan">Kegiatan</label>
              <select
                id="picket-kegiatan"
                className="control-input"
                value={form.data.kegiatan}
                onChange={(e) => form.setData('kegiatan', e.target.value)}
              >
                <option value="">Pilih kegiatan</option>
                {kegiatanOptions.map((option) => (
                  <option key={option} value={option}>
                    {option}
                  </option>
                ))}
              </select>
              {form.errors.kegiatan && (
                <span className="error-msg">{form.errors.kegiatan}</span>
              )}
            </div>
          </div>

          <div className="dialog-footer dialog-footer-inline">
            <button type="button" className="btn" onClick={() => setModalOpen(false)}>
              Batal
            </button>
            <button type="submit" className="btn btn-primary" disabled={form.processing}>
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
