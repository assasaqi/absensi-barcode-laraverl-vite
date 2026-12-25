import { Head, Link, router, usePage } from '@inertiajs/react';
import {
  ArrowRight,
  ArrowsClockwise,
  CalendarBlank,
  ClockCounterClockwise,
  ListMagnifyingGlass,
  MagnifyingGlass,
  MapPin,
  PencilSimple,
  PlusCircle,
} from '@phosphor-icons/react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { DatePickerInput } from '../components/DatePickerInput';
import { NativeDialog } from '../components/NativeDialog';
import { PrintReportFooter, PrintReportHeader } from '../components/PrintReportHeader';
import { RowActionMenu } from '../components/RowActionMenu';
import { StatusTag } from '../components/StatusTag';
import { TimePickerInput } from '../components/TimePickerInput';
import {
  MONTH_SHORT,
  formatDisplayDateLong,
} from '../services/date';
import { usePicketLocation } from '../services/geolocation';
import {
  AttendanceLog,
  AttendanceRecord,
  AttendableType,
  Classroom,
  SharedPageProps,
  Student,
  Teacher,
} from '../types/attendance';

type ReportTab = 'daily' | 'logs';

interface ReportFilters {
  date: string;
  target: AttendableType;
  classId: string;
}

interface ReportsProps extends SharedPageProps {
  activeReportTab: ReportTab;
  today: string;
  actionsLocked?: boolean;
  filters?: ReportFilters;
  isOffDay?: boolean;
  offDayName?: string | null;
  scheduledTeacherIds?: number[];
  classes: Classroom[];
  teachers: Teacher[];
  students: Student[];
  attendances: AttendanceRecord[];
  logs: AttendanceLog[];
}

const TAB_ROUTES: Record<ReportTab, string> = {
  daily: '/reports/daily',
  logs: '/reports/logs',
};

const LOG_ACTION_META: Record<string, { label: string; tone: 'ok' | 'warn' | 'info' | 'err' | 'neutral' }> = {
  manual_create: { label: 'Input Manual', tone: 'info' },
  admin_correction: { label: 'Koreksi Admin', tone: 'warn' },
  alpa_override: { label: 'Override Alpa', tone: 'info' },
  auto_alpa: { label: 'Alpa Otomatis', tone: 'neutral' },
};

const LOG_FIELD_LABELS: Record<string, string> = {
  status: 'Status',
  checkIn: 'Jam Masuk',
  check_in: 'Jam Masuk',
  checkOut: 'Jam Pulang',
  check_out: 'Jam Pulang',
  notes: 'Catatan',
  date: 'Tanggal',
};

const STATUS_VALUE_LABELS: Record<string, string> = {
  hadir: 'Hadir',
  terlambat: 'Terlambat',
  sakit: 'Sakit',
  izin: 'Izin',
  dinas: 'Dinas',
  alpa: 'Alpa',
};

const NOTE_REQUIRED_STATUSES: AttendanceRecord['status'][] = ['sakit', 'izin', 'dinas'];

const STATUS_FORM_OPTIONS: Array<{
  value: AttendanceRecord['status'];
  label: string;
  teacherOnly?: boolean;
}> = [
  { value: 'hadir', label: 'Hadir' },
  { value: 'terlambat', label: 'Terlambat' },
  { value: 'sakit', label: 'Sakit' },
  { value: 'izin', label: 'Izin' },
  { value: 'dinas', label: 'Dinas Luar', teacherOnly: true },
  { value: 'alpa', label: 'Alpa' },
];

const CREATE_STATUS_VALUES: AttendanceRecord['status'][] = ['sakit', 'izin', 'dinas', 'alpa'];

interface AttendanceDialogState {
  mode: 'create' | 'edit' | 'notes';
  entityId: number;
  entityName: string;
  attendanceId?: number;
}

function requiresNote(status: AttendanceRecord['status']) {
  return NOTE_REQUIRED_STATUSES.includes(status);
}

function getLogActionMeta(action: string) {
  return LOG_ACTION_META[action] ?? { label: action, tone: 'neutral' as const };
}

function renderLogActionIcon(action: string) {
  if (action === 'manual_create') return <PlusCircle size={13} weight="fill" className="icon-green" aria-hidden="true" />;
  if (action === 'admin_correction') return <PencilSimple size={13} weight="bold" className="icon-amber" aria-hidden="true" />;
  if (action === 'alpa_override') return <ArrowsClockwise size={13} weight="bold" className="icon-blue" aria-hidden="true" />;
  return <ClockCounterClockwise size={13} className="icon-purple" aria-hidden="true" />;
}

function formatLogTimestamp(iso: string): { date: string; time: string } {
  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso);
  if (!match) return { date: iso || '-', time: '' };
  return {
    date: `${Number(match[3])} ${MONTH_SHORT[Number(match[2]) - 1]} ${match[1]}`,
    time: `${match[4]}:${match[5]}`,
  };
}

function formatLogValue(field: string, value: unknown): string {
  if (value === null || value === undefined || value === '') return '—';
  if (field === 'status' && typeof value === 'string') return STATUS_VALUE_LABELS[value] ?? value;
  if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') return String(value);
  return JSON.stringify(value);
}

function buildLogChanges(log: AttendanceLog) {
  const oldValues = (log.oldValues ?? null) as Record<string, unknown> | null;
  const newValues = (log.newValues ?? null) as Record<string, unknown> | null;
  const keys = Array.from(
    new Set([
      ...(oldValues ? Object.keys(oldValues) : []),
      ...(newValues ? Object.keys(newValues) : []),
    ]),
  );

  const changes: Array<{ key: string; label: string; oldText: string; newText: string; hasOld: boolean }> = [];
  for (const key of keys) {
    const hasOldKey = Boolean(oldValues && Object.prototype.hasOwnProperty.call(oldValues, key));
    const hasNewKey = Boolean(newValues && Object.prototype.hasOwnProperty.call(newValues, key));
    const label = LOG_FIELD_LABELS[key] ?? key;
    if (hasOldKey && hasNewKey) {
      const oldText = formatLogValue(key, oldValues?.[key]);
      const newText = formatLogValue(key, newValues?.[key]);
      if (oldText === newText) continue;
      changes.push({ key, label, oldText, newText, hasOld: true });
    } else if (hasNewKey) {
      changes.push({ key, label, oldText: '', newText: formatLogValue(key, newValues?.[key]), hasOld: false });
    } else if (hasOldKey) {
      changes.push({ key, label, oldText: formatLogValue(key, oldValues?.[key]), newText: '—', hasOld: true });
    }
  }
  return changes;
}

function getInitials(name: string): string {
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((word) => word[0])
    .join('')
    .toUpperCase();
}

export default function ReportsPage() {
  const { props } = usePage<ReportsProps>();
  const {
    auth,
    schoolSetting,
    activeReportTab,
    today,
    actionsLocked = false,
    filters,
    isOffDay = false,
    offDayName = null,
    scheduledTeacherIds = [],
    classes,
    teachers,
    students,
    attendances,
    logs,
  } = props;

  const isAdmin = auth.user?.role === 'admin';
  const isPiket = auth.user?.role === 'piket';
  const isWali = auth.user?.role === 'wali_kelas';
  const isKepalaMadrasah = auth.user?.role === 'kepala_madrasah';
  const canViewLogs = isAdmin || isKepalaMadrasah;
  const locationRestrictionActive = isPiket && Boolean(schoolSetting?.piketLocationEnabled);
  const picketLocation = usePicketLocation({
    enabled: locationRestrictionActive,
    locationConfigured: schoolSetting?.locationConfigured,
    radiusMeters: schoolSetting?.locationRadiusMeters,
  });
  const canManageAttendance = (isAdmin || isPiket) && !actionsLocked;

  const tab: ReportTab = activeReportTab === 'logs' ? 'logs' : 'daily';
  const [target, setTarget] = useState<AttendableType>(filters?.target ?? 'student');
  const [selectedDate, setSelectedDate] = useState(filters?.date ?? today);
  const [selectedClassId, setSelectedClassId] = useState<string>(
    filters?.classId ?? (classes[0]?.id ? String(classes[0].id) : 'all'),
  );
  const [searchQuery, setSearchQuery] = useState('');
  const [logSearch, setLogSearch] = useState('');
  const [logAction, setLogAction] = useState('all');
  const [attendanceDialog, setAttendanceDialog] = useState<AttendanceDialogState | null>(null);
  const [formStatus, setFormStatus] = useState<AttendanceRecord['status']>('sakit');
  const [formNotes, setFormNotes] = useState('');
  const [formCheckIn, setFormCheckIn] = useState('');
  const [formCheckOut, setFormCheckOut] = useState('');
  const [formError, setFormError] = useState<string | null>(null);
  const [savingAttendance, setSavingAttendance] = useState(false);

  useEffect(() => {
    if (!filters) return;
    setSelectedDate(filters.date);
    setTarget(filters.target);
    setSelectedClassId(filters.classId);
  }, [filters]);

  const effectiveTarget: AttendableType = isWali ? 'student' : target;
  const isTeacher = effectiveTarget === 'teacher';
  const classMap = useMemo(() => new Map(classes.map((c) => [c.id, c])), [classes]);
  const scheduledTeacherIdSet = useMemo(
    () => new Set((scheduledTeacherIds ?? []).map((id) => Number(id))),
    [scheduledTeacherIds],
  );

  const filteredLogs = useMemo(() => {
    const query = logSearch.trim().toLowerCase();
    return logs.filter((log) => {
      if (logAction !== 'all' && log.action !== logAction) return false;
      if (!query) return true;
      const haystack = [
        log.actorName,
        log.action,
        getLogActionMeta(log.action).label,
        log.reason,
        ...buildLogChanges(log).flatMap((c) => [c.label, c.oldText, c.newText]),
      ]
        .join(' ')
        .toLowerCase();
      return haystack.includes(query);
    });
  }, [logs, logSearch, logAction]);

  const buildReportParams = useCallback(
    (overrides?: Partial<{ tab: ReportTab; date: string; target: AttendableType; classId: string }>) => {
      const nextTab = overrides?.tab ?? tab;
      const nextDate = overrides?.date ?? selectedDate;
      const nextTarget = isWali ? 'student' : (overrides?.target ?? effectiveTarget);
      const nextClassId = overrides?.classId ?? selectedClassId;

      if (nextTab === 'logs') return {};

      const params: Record<string, string> = { target: nextTarget };
      if (nextTarget === 'student') {
        params.class_id = nextClassId;
      }
      params.date = nextDate;

      return params;
    },
    [tab, selectedDate, effectiveTarget, selectedClassId, isWali],
  );

  const navigateReport = useCallback(
    (overrides: Partial<{ tab: ReportTab; date: string; target: AttendableType; classId: string }>) => {
      const nextTab = overrides.tab ?? tab;
      router.get(TAB_ROUTES[nextTab], buildReportParams(overrides), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
      });
    },
    [tab, buildReportParams],
  );

  const syncUrlOnly = useCallback(
    (overrides: Partial<{ target: AttendableType; classId: string }>) => {
      const params = new URLSearchParams(buildReportParams(overrides));
      const qs = params.toString();
      const url = qs ? `${TAB_ROUTES[tab]}?${qs}` : TAB_ROUTES[tab];
      window.history.replaceState(window.history.state, '', url);
    },
    [tab, buildReportParams],
  );

  const filteredEntities = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (effectiveTarget === 'teacher') {
      return teachers.filter(
        (t) =>
          t.isActive &&
          (!q || t.name.toLowerCase().includes(q) || t.nip.toLowerCase().includes(q)),
      );
    }

    return students.filter((s) => {
      if (!s.isActive) return false;
      if (selectedClassId !== 'all' && String(s.classId) !== selectedClassId) return false;
      if (q && !s.name.toLowerCase().includes(q) && !s.nisn.toLowerCase().includes(q)) return false;
      return true;
    });
  }, [effectiveTarget, teachers, students, selectedClassId, searchQuery]);

  const dailyMap = useMemo(() => {
    const map = new Map<number, AttendanceRecord>();
    for (const rec of attendances) {
      if (rec.date === selectedDate && rec.attendableType === effectiveTarget) {
        map.set(rec.attendableId, rec);
      }
    }
    return map;
  }, [attendances, selectedDate, effectiveTarget]);

  const dailySummary = useMemo(() => {
    const counts = {
      hadir: 0,
      terlambat: 0,
      sakit: 0,
      izin: 0,
      dinas: 0,
      alpa: 0,
      belum: 0,
      tidakAdaJadwal: 0,
      libur: 0,
    };
    for (const entity of filteredEntities) {
      const rec = dailyMap.get(entity.id);
      if (rec) counts[rec.status]++;
      else if (isOffDay) counts.libur++;
      else if (isTeacher && !scheduledTeacherIdSet.has(entity.id)) counts.tidakAdaJadwal++;
      else counts.belum++;
    }
    return counts;
  }, [filteredEntities, dailyMap, isTeacher, scheduledTeacherIdSet, isOffDay]);

  const openCreateDialog = (entity: { id: number; name: string }) => {
    setAttendanceDialog({ mode: 'create', entityId: entity.id, entityName: entity.name });
    setFormStatus('sakit');
    setFormNotes('');
    setFormCheckIn('');
    setFormCheckOut('');
    setFormError(null);
  };

  const openEditDialog = (entity: { id: number; name: string }, rec: AttendanceRecord) => {
    setAttendanceDialog({
      mode: 'edit',
      entityId: entity.id,
      entityName: entity.name,
      attendanceId: rec.id,
    });
    setFormStatus(rec.status);
    setFormNotes(rec.notes ?? '');
    setFormCheckIn(rec.checkIn ?? '');
    setFormCheckOut(rec.checkOut ?? '');
    setFormError(null);
  };

  const closeAttendanceDialog = () => {
    if (savingAttendance) return;
    setAttendanceDialog(null);
    setFormError(null);
  };

  const handleFormStatusChange = (nextStatus: AttendanceRecord['status']) => {
    setFormStatus(nextStatus);
    setFormError(null);
    if (attendanceDialog?.mode === 'edit' && nextStatus !== 'hadir' && nextStatus !== 'terlambat') {
      setFormCheckIn('');
      setFormCheckOut('');
    }
  };

  const submitAttendanceForm = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!attendanceDialog) return;

    const trimmed = formNotes.trim();
    if (requiresNote(formStatus) && trimmed === '') {
      setFormError('Catatan wajib diisi untuk status Sakit, Izin, atau Dinas Luar.');
      return;
    }

    let locationPayload: { latitude?: number; longitude?: number } = {};
    if (locationRestrictionActive) {
      let currentStatus = picketLocation.status;
      let coords = picketLocation.coords;
      let errMsg = picketLocation.errorMessage;

      if (currentStatus !== 'ready' || !coords) {
        const refreshed = await picketLocation.refreshLocation();
        if (refreshed) {
          currentStatus = refreshed.status;
          coords = refreshed.coords;
          errMsg = refreshed.errorMessage;
        }
      }

      if (currentStatus !== 'ready' || !coords) {
        setFormError(
          errMsg ??
            'Lokasi GPS wajib diaktifkan di area madrasah untuk Petugas Piket sebelum mencatat presensi.',
        );
        return;
      }

      locationPayload = {
        latitude: coords.latitude,
        longitude: coords.longitude,
      };
    }

    setSavingAttendance(true);
    setFormError(null);

    const handleSuccess = (page: { props: unknown }) => {
      const flash = (page.props as { flash?: { error?: string | null } }).flash;
      if (flash?.error) {
        setFormError(flash.error);
        return;
      }
      setAttendanceDialog(null);
    };

    if (attendanceDialog.mode === 'notes') {
      router.patch(
        `/attendances/${attendanceDialog.attendanceId}/notes`,
        { notes: trimmed, ...locationPayload },
        {
          preserveScroll: true,
          preserveState: true,
          onSuccess: handleSuccess,
          onError: (errors) => {
            setFormError(errors.notes ?? 'Gagal menyimpan catatan kehadiran.');
          },
          onFinish: () => {
            setSavingAttendance(false);
          },
        },
      );
      return;
    }

    if (attendanceDialog.mode === 'create') {
      router.post(
        '/attendances/manual',
        {
          date: selectedDate,
          attendable_type: effectiveTarget,
          attendable_id: attendanceDialog.entityId,
          status: formStatus,
          notes: trimmed,
          ...locationPayload,
        },
        {
          preserveScroll: true,
          preserveState: true,
          onSuccess: handleSuccess,
          onError: (errors) => {
            setFormError(errors.notes ?? errors.status ?? 'Gagal menyimpan data kehadiran.');
          },
          onFinish: () => {
            setSavingAttendance(false);
          },
        },
      );
      return;
    }

    router.put(
      `/attendances/${attendanceDialog.attendanceId}`,
      {
        status: formStatus,
        check_in: formCheckIn,
        check_out: formCheckOut,
        notes: trimmed,
        reason: 'Edit kehadiran dari riwayat harian',
        ...locationPayload,
      },
      {
        preserveScroll: true,
        preserveState: true,
        onSuccess: handleSuccess,
        onError: (errors) => {
          setFormError(
            errors.notes ??
              errors.status ??
              errors.reason ??
              errors.check_in ??
              errors.check_out ??
              'Gagal menyimpan perubahan kehadiran.',
          );
        },
        onFinish: () => {
          setSavingAttendance(false);
        },
      },
    );
  };

  const dialogStatusOptions = STATUS_FORM_OPTIONS.filter((option) => {
    if (!isTeacher && option.teacherOnly) return false;
    if (attendanceDialog?.mode === 'create' && !CREATE_STATUS_VALUES.includes(option.value)) {
      return false;
    }
    return true;
  });

  const pageTitle = tab === 'logs'
    ? 'Audit Log'
    : isTeacher
      ? 'Riwayat Guru'
      : isWali
        ? 'Riwayat & RDM'
        : 'Riwayat Siswa';

  const pageHeading = tab === 'logs'
    ? 'Audit Log'
    : isTeacher
      ? 'Riwayat Guru'
      : 'Riwayat Siswa';

  const reportFiltersNode = (
    <div className="panel-table-filters no-print" role="region" aria-label="Filter Riwayat">
      {!isTeacher && (
        <div className="field filter-select-class">
          <label htmlFor="report-class" className="visually-hidden">Kelas</label>
          <select
            id="report-class"
            className="control-input"
            value={selectedClassId}
            onChange={(e) => {
              setSelectedClassId(e.target.value);
              syncUrlOnly({ classId: e.target.value });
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

      <div className="field filter-input-period">
        <label htmlFor="report-date" className="visually-hidden">Tanggal</label>
        <DatePickerInput
          id="report-date"
          value={selectedDate}
          ariaLabel="Tanggal riwayat"
          onChange={(nextDate) => {
            setSelectedDate(nextDate);
            navigateReport({ date: nextDate });
          }}
        />
      </div>

      <search className="field filter-search">
        <label htmlFor="report-search" className="visually-hidden">Cari</label>
        <input
          id="report-search"
          type="search"
          className="control-input"
          placeholder={isTeacher ? 'Cari nama...' : 'Cari nama atau NISN...'}
          value={searchQuery}
          onChange={(e) => setSearchQuery(e.target.value)}
        />
      </search>
    </div>
  );

  const selectedClassObj =
    !isTeacher && selectedClassId !== 'all'
      ? classes.find((c) => String(c.id) === selectedClassId)
      : undefined;
  const selectedClassName =
    selectedClassId === 'all' ? 'Semua Kelas' : (selectedClassObj?.name ?? '-');
  const homeroomSignatory = selectedClassObj
    ? {
        className: selectedClassObj.name,
        name: selectedClassObj.homeroomTeacherName || '........................',
        nip: selectedClassObj.homeroomTeacherNip,
      }
    : null;
  const printTargetLabel = isTeacher ? 'Guru' : `Siswa (${selectedClassName})`;
  const printTitle =
    tab === 'daily'
      ? 'Riwayat Kehadiran Harian'
      : 'Audit Log Presensi';
  const printSubtitle =
    tab === 'daily'
      ? `Tanggal: ${formatDisplayDateLong(selectedDate)} · ${printTargetLabel}`
      : `${logs.length} entri terbaru`;

  return (
    <>
      <Head title={pageTitle} />
      <style>{`@page { size: A4 portrait; margin: 12mm; }`}</style>

      <div className="report-page">
        <PrintReportHeader
          schoolSetting={schoolSetting}
          title={printTitle}
          subtitle={printSubtitle}
        />

        <div className="page-header no-print">
          <div>
            <h1 className="page-title">{pageHeading}</h1>
          </div>
          {(isAdmin || isKepalaMadrasah) && tab === 'daily' && (
            <div className="page-actions">
              <Link href={`/calendar?date=${selectedDate}`} className="btn btn-sm">
                <CalendarBlank size={18} aria-hidden="true" />
                <span>Lihat di Kalender</span>
              </Link>
            </div>
          )}
        </div>

        {tab === 'daily' && locationRestrictionActive && canManageAttendance && (
          <div
            className="feedback-card no-print"
            data-tone={
              picketLocation.status === 'ready'
                ? 'ok'
                : picketLocation.status === 'checking'
                  ? 'info'
                  : 'err'
            }
            role={picketLocation.status === 'ready' || picketLocation.status === 'checking' ? 'status' : 'alert'}
            style={{ justifyContent: 'space-between', flexWrap: 'wrap', gap: '0.75rem', marginBottom: '0.75rem' }}
          >
            <div style={{ display: 'flex', alignItems: 'center', gap: '0.625rem', flex: '1 1 240px' }}>
              <MapPin size={18} weight="fill" aria-hidden="true" />
              <span>
                {picketLocation.status === 'ready' &&
                  `Lokasi GPS aktif (${picketLocation.distanceMeters} m dari madrasah · batas ${schoolSetting?.locationRadiusMeters ?? 100} m).`}
                {picketLocation.status === 'checking' && 'Memverifikasi lokasi GPS perangkat...'}
                {(picketLocation.status === 'out_of_range' ||
                  picketLocation.status === 'error' ||
                  picketLocation.status === 'not_configured') &&
                  (picketLocation.errorMessage ?? 'Lokasi GPS belum memenuhi syarat area madrasah.')}
              </span>
            </div>
            {picketLocation.status !== 'not_configured' && (
              <button
                type="button"
                className="btn btn-sm"
                onClick={() => void picketLocation.refreshLocation()}
                disabled={picketLocation.status === 'checking'}
              >
                <ArrowsClockwise size={14} aria-hidden="true" />
                <span>{picketLocation.status === 'checking' ? 'Memeriksa...' : 'Cek Ulang Lokasi'}</span>
              </button>
            )}
          </div>
        )}

        {tab === 'daily' && (
          <section className="panel-table">
            <div className="panel-table-head">
              {reportFiltersNode}
            </div>

            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel riwayat harian">
              <table className="report-table report-table-daily">
                <colgroup>
                  <col style={{ width: canManageAttendance ? '4%' : '4.5%' }} />
                  <col
                    className={isTeacher ? 'col-nama-guru' : undefined}
                    style={{ width: isTeacher ? (canManageAttendance ? '18%' : '19.5%') : (canManageAttendance ? '19%' : '20.5%') }}
                  />
                  {!isTeacher && <col style={{ width: canManageAttendance ? '10.5%' : '11%' }} />}
                  {!isTeacher && <col style={{ width: canManageAttendance ? '5%' : '5.5%' }} />}
                  <col
                    className={isTeacher ? 'col-jabatan' : undefined}
                    style={{ width: isTeacher ? (canManageAttendance ? '18%' : '19.5%') : (canManageAttendance ? '10%' : '10.5%') }}
                  />
                  <col style={{ width: canManageAttendance ? '8.5%' : '9%' }} />
                  <col style={{ width: canManageAttendance ? '8.5%' : '9%' }} />
                  <col style={{ width: canManageAttendance ? '11.5%' : '12%' }} />
                  <col style={{ width: isTeacher ? (canManageAttendance ? '22.5%' : '26.5%') : (canManageAttendance ? '14%' : '18%') }} />
                  {canManageAttendance && <col style={{ width: '9%' }} />}
                </colgroup>
                <thead>
                  <tr>
                    <th scope="col">No</th>
                    <th scope="col" className={isTeacher ? 'col-nama-guru' : undefined}>Nama</th>
                    {!isTeacher && <th scope="col">NISN</th>}
                    {!isTeacher && <th scope="col" style={{ textAlign: 'center' }}>L/P</th>}
                    <th scope="col" className={isTeacher ? 'col-jabatan' : undefined}>
                      {isTeacher ? 'Jabatan' : 'Kelas'}
                    </th>
                    <th scope="col">Masuk</th>
                    <th scope="col">Pulang</th>
                    <th scope="col">Status</th>
                    <th scope="col">Catatan</th>
                    {canManageAttendance && (
                      <th scope="col" className="no-print" style={{ textAlign: 'right' }}>
                        Aksi
                      </th>
                    )}
                  </tr>
                </thead>
                <tbody>
                  {filteredEntities.length === 0 ? (
                    <tr>
                      <td
                        colSpan={(isTeacher ? 7 : 9) + (canManageAttendance ? 1 : 0)}
                        style={{ textAlign: 'center', padding: '1.5rem' }}
                      >
                        Belum ada data {isTeacher ? 'guru' : 'siswa'} yang cocok.
                      </td>
                    </tr>
                  ) : (
                    filteredEntities.map((entity, idx) => {
                      const rec = dailyMap.get(entity.id);
                      const groupLabel = isTeacher
                        ? (entity as Teacher).position
                        : classMap.get((entity as Student).classId)?.name ?? '-';
                      return (
                        <tr key={entity.id}>
                          <td className="num">{idx + 1}</td>
                          <td className={isTeacher ? 'cell-wrap col-nama-guru' : 'cell-wrap'} style={{ fontWeight: 600 }}>
                            <span className="col-equal-text">{entity.name}</span>
                          </td>
                          {!isTeacher && <td className="num">{(entity as Student).nisn || '-'}</td>}
                          {!isTeacher && (
                            <td className="num" style={{ textAlign: 'center' }}>
                              {(entity as Student).gender || '-'}
                            </td>
                          )}
                          <td className={isTeacher ? 'cell-wrap col-jabatan' : 'cell-wrap'}>
                            <span className="col-equal-text">{groupLabel}</span>
                          </td>
                          <td className="num">{rec?.checkIn ?? '-'}</td>
                          <td className="num">{rec?.checkOut ?? '-'}</td>
                          <td>
                            {rec ? (
                              <StatusTag status={rec.status} />
                            ) : isOffDay ? (
                              <span className="cell-sub" title={offDayName ?? undefined}>
                                Libur
                              </span>
                            ) : isTeacher && !scheduledTeacherIdSet.has(entity.id) ? (
                              <span className="cell-sub">Tidak Ada Jadwal</span>
                            ) : (
                              <span className="cell-sub">Belum Absen</span>
                            )}
                          </td>
                          <td className="cell-sub cell-wrap">
                            {!rec ? (
                              '-'
                            ) : (
                              <div className="report-note-cell">
                                <span
                                  className={`report-note-text${
                                    !rec.notes && requiresNote(rec.status) ? ' report-note-missing' : ''
                                  }`}
                                >
                                  {rec.notes || (requiresNote(rec.status) ? 'Wajib diisi' : '-')}
                                </span>
                              </div>
                            )}
                          </td>
                          {canManageAttendance && (
                            <td className="no-print" style={{ textAlign: 'right', whiteSpace: 'nowrap' }}>
                              {rec ? (
                                <RowActionMenu
                                  ariaLabel={`Aksi kehadiran ${entity.name}`}
                                  actions={[
                                    {
                                      key: 'edit',
                                      label: 'Edit Kehadiran',
                                      iconOnly: true,
                                      className: 'report-note-action',
                                      title: 'Edit status & catatan kehadiran',
                                      ariaLabel: `Edit kehadiran ${entity.name}`,
                                      icon: <PencilSimple size={15} className="icon-amber" aria-hidden="true" />,
                                      desktopContent: (
                                        <PencilSimple size={15} className="icon-amber" aria-hidden="true" />
                                      ),
                                      onClick: () => openEditDialog(entity, rec),
                                    },
                                  ]}
                                />
                              ) : (
                                <RowActionMenu
                                  ariaLabel={`Aksi kehadiran ${entity.name}`}
                                  actions={[
                                    {
                                      key: 'create',
                                      label: 'Input Kehadiran',
                                      iconOnly: true,
                                      className: 'report-status-input',
                                      title: 'Input Sakit / Izin / Dinas / Alpa',
                                      ariaLabel: `Input kehadiran ${entity.name}`,
                                      icon: <PlusCircle size={13} className="icon-green" aria-hidden="true" />,
                                      desktopContent: (
                                        <>
                                          <PlusCircle size={13} className="icon-green" aria-hidden="true" />
                                          <span>Input</span>
                                        </>
                                      ),
                                      onClick: () => openCreateDialog(entity),
                                    },
                                  ]}
                                />
                              )}
                            </td>
                          )}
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
              <span>
                Hadir: {dailySummary.hadir} · Terlambat: {dailySummary.terlambat} · Sakit: {dailySummary.sakit} · Izin: {dailySummary.izin}
                {isTeacher ? ` · Dinas: ${dailySummary.dinas}` : ''}
                {dailySummary.libur > 0 ? ` · Libur: ${dailySummary.libur}` : ''} · Alpa: {dailySummary.alpa}
                {isTeacher ? ` · Tidak Ada Jadwal: ${dailySummary.tidakAdaJadwal}` : ''} · Belum Absen: {dailySummary.belum}
              </span>
            </div>
          </section>
        )}

        {tab === 'logs' && canViewLogs && (
          <section className="panel-table audit-log-panel">
            <div className="panel-table-head">
              <div>
                <h2 className="panel-table-title">Riwayat Perubahan</h2>
                <div className="panel-table-meta">
                  Jejak audit input manual, koreksi admin, dan penutupan alpa otomatis
                </div>
              </div>
              <span className="status-tag" data-tone="neutral">
                <ClockCounterClockwise size={13} className="icon-purple" aria-hidden="true" />
                <span className="num">{filteredLogs.length} dari {logs.length} entri</span>
              </span>
            </div>

            <div className="audit-log-toolbar no-print">
              <div className="audit-log-search">
                <MagnifyingGlass size={16} className="icon-blue" aria-hidden="true" />
                <input
                  type="search"
                  className="control-input"
                  placeholder="Cari aktor, aksi, atau alasan..."
                  aria-label="Cari audit log"
                  value={logSearch}
                  onChange={(e) => setLogSearch(e.target.value)}
                />
              </div>
              <select
                className="control-input audit-log-action-filter"
                aria-label="Filter aksi audit log"
                value={logAction}
                onChange={(e) => setLogAction(e.target.value)}
              >
                <option value="all">Semua Aksi</option>
                <option value="manual_create">Input Manual</option>
                <option value="admin_correction">Koreksi Admin</option>
                <option value="alpa_override">Override Alpa</option>
                <option value="auto_alpa">Alpa Otomatis</option>
              </select>
            </div>

            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel audit log perubahan presensi">
              <table className="report-table audit-log-table">
                <thead>
                  <tr>
                    <th scope="col">Waktu</th>
                    <th scope="col">Aktor</th>
                    <th scope="col">Aksi</th>
                    <th scope="col">Perubahan</th>
                    <th scope="col">Alasan</th>
                  </tr>
                </thead>
                <tbody>
                  {filteredLogs.length === 0 ? (
                    <tr>
                      <td colSpan={5}>
                        <div className="audit-empty">
                          <ListMagnifyingGlass size={32} className="icon-purple" aria-hidden="true" />
                          <span>
                            {logs.length === 0
                              ? 'Belum ada aktivitas perubahan tercatat.'
                              : 'Tidak ada log yang cocok dengan pencarian atau filter.'}
                          </span>
                        </div>
                      </td>
                    </tr>
                  ) : (
                    filteredLogs.map((log) => {
                      const timestamp = formatLogTimestamp(log.createdAt);
                      const meta = getLogActionMeta(log.action);
                      const changes = buildLogChanges(log);
                      return (
                        <tr key={log.id}>
                          <td>
                            <div className="audit-time">
                              <span className="num">{timestamp.date}</span>
                              <span className="cell-sub num">{timestamp.time}</span>
                            </div>
                          </td>
                          <td>
                            <div className="audit-actor">
                              <span className="audit-actor-avatar" aria-hidden="true">
                                {getInitials(log.actorName)}
                              </span>
                              <span>{log.actorName}</span>
                            </div>
                          </td>
                          <td>
                            <span className="status-tag" data-tone={meta.tone}>
                              {renderLogActionIcon(log.action)}
                              <span>{meta.label}</span>
                            </span>
                          </td>
                          <td>
                            {changes.length === 0 ? (
                              <span className="cell-sub">—</span>
                            ) : (
                              <ul className="audit-diff">
                                {changes.map((change) => (
                                  <li key={change.key} className="audit-diff-item">
                                    <span className="audit-diff-label">{change.label}</span>
                                    {change.hasOld && (
                                      <>
                                        <span className="audit-diff-old">{change.oldText}</span>
                                        <ArrowRight size={12} className="audit-diff-arrow icon-indigo" aria-hidden="true" />
                                      </>
                                    )}
                                    <span className="audit-diff-new">{change.newText}</span>
                                  </li>
                                ))}
                              </ul>
                            )}
                          </td>
                          <td className="audit-reason">
                            {log.reason ? log.reason : <span className="cell-sub">—</span>}
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
            <div className="panel-table-foot num">
              <span>Menampilkan {filteredLogs.length} dari {logs.length} entri terbaru</span>
              <span>Maksimal 200 entri</span>
            </div>
          </section>
        )}

        {tab !== 'logs' && (
          <PrintReportFooter
            schoolSetting={schoolSetting}
            signedDateIso={today}
            homeroomSignatory={homeroomSignatory}
          />
        )}
      </div>

      <NativeDialog
        open={attendanceDialog !== null}
        onClose={closeAttendanceDialog}
        className="manual-attendance-dialog"
        title={
          attendanceDialog
            ? `${attendanceDialog.mode === 'edit' ? 'Edit' : attendanceDialog.mode === 'notes' ? 'Edit Catatan' : 'Input'} Kehadiran - ${
                attendanceDialog.entityName
              }`
            : 'Input Kehadiran'
        }
        footer={
          <>
            <button
              type="button"
              className="btn"
              onClick={closeAttendanceDialog}
              disabled={savingAttendance}
            >
              Batal
            </button>
            <button
              type="submit"
              form="attendance-form"
              className="btn btn-primary"
              disabled={savingAttendance}
            >
              <span>{savingAttendance ? 'Menyimpan...' : 'Simpan'}</span>
            </button>
          </>
        }
      >
        <form id="attendance-form" className="form-stack" onSubmit={submitAttendanceForm}>
          {attendanceDialog?.mode === 'create' && (
            <p className="cell-sub" style={{ margin: 0 }}>
              Tanggal riwayat: {formatDisplayDateLong(selectedDate)}
            </p>
          )}
          {attendanceDialog?.mode === 'notes' ? (
            <p className="cell-sub" style={{ margin: 0 }}>
              Status: {STATUS_FORM_OPTIONS.find((option) => option.value === formStatus)?.label ?? formStatus}
            </p>
          ) : (
            <>
              <div className="field">
                <label htmlFor="attendance-status">Status</label>
                <select
                  id="attendance-status"
                  className="control-input"
                  value={formStatus}
                  onChange={(e) => handleFormStatusChange(e.target.value as AttendanceRecord['status'])}
                  disabled={savingAttendance}
                >
                  {dialogStatusOptions.map((option) => (
                    <option key={option.value} value={option.value}>
                      {option.label}
                    </option>
                  ))}
                </select>
              </div>
              {attendanceDialog?.mode === 'edit' && (
                <div className="attendance-time-grid">
                  <div className="field">
                    <label htmlFor="attendance-check-in">Jam Masuk</label>
                    <TimePickerInput
                      id="attendance-check-in"
                      value={formCheckIn}
                      onChange={setFormCheckIn}
                      disabled={savingAttendance}
                      withSeconds
                    />
                  </div>
                  <div className="field">
                    <label htmlFor="attendance-check-out">Jam Pulang</label>
                    <TimePickerInput
                      id="attendance-check-out"
                      value={formCheckOut}
                      onChange={setFormCheckOut}
                      disabled={savingAttendance}
                      withSeconds
                    />
                  </div>
                </div>
              )}
            </>
          )}
          <div className="field">
            <label htmlFor="attendance-notes">
              Catatan{' '}
              {requiresNote(formStatus) && (
                <span aria-hidden="true" style={{ color: 'var(--err-fg)' }}>
                  *
                </span>
              )}
            </label>
            <textarea
              id="attendance-notes"
              className="control-input"
              rows={3}
              maxLength={500}
              value={formNotes}
              onChange={(e) => {
                setFormNotes(e.target.value);
                if (formError) setFormError(null);
              }}
              placeholder={
                requiresNote(formStatus)
                  ? 'Wajib diisi, misalnya rapat dinas atau surat izin'
                  : 'Opsional'
              }
              disabled={savingAttendance}
            />
            {requiresNote(formStatus) && !formError && (
              <span className="cell-sub">
                Catatan wajib diisi untuk status Sakit, Izin, atau Dinas Luar.
              </span>
            )}
            {formError && (
              <span className="error-msg" role="alert">
                {formError}
              </span>
            )}
          </div>
        </form>
      </NativeDialog>
    </>
  );
}
