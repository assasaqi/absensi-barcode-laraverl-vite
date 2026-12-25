import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
  CalendarBlank,
  CalendarDots,
  CaretDown,
  CaretLeft,
  CaretRight,
  PencilSimple,
  Plus,
  Trash,
} from '@phosphor-icons/react';
import { FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { DatePickerInput, useAnchoredPopover } from '../components/DatePickerInput';
import { NativeDialog } from '../components/NativeDialog';
import { RowActionMenu } from '../components/RowActionMenu';
import { SortableTh } from '../components/SortableTh';
import {
  formatDisplayDate,
  formatDisplayDateLong,
  getIsoWeekday,
  MONTH_NAMES,
  pad2,
  parseIsoDate,
} from '../services/date';
import {
  CalendarEvent,
  CalendarEventCategory,
  Holiday,
  SharedPageProps,
} from '../types/attendance';

interface CalendarPageProps extends SharedPageProps {
  today: string;
  initialAgendaOpen?: boolean;
  holidays: Holiday[];
  events: CalendarEvent[];
}

interface CalendarDay {
  iso: string;
  day: number;
  inMonth: boolean;
  isToday: boolean;
  isOffDay: boolean;
  holidays: Holiday[];
  events: CalendarEvent[];
}

type HolidayTone = 'national' | 'school';

const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

const EVENT_TONES: CalendarEventCategory[] = [
  'semester',
  'mpls',
  'asesmen',
  'ujian',
  'rapor',
  'kegiatan',
];

const EVENT_LABELS: Record<CalendarEventCategory, string> = {
  semester: 'Awal Semester',
  mpls: 'MPLS',
  asesmen: 'ASAS',
  ujian: 'Ujian Madrasah',
  rapor: 'Rapor',
  kegiatan: 'Kegiatan Kemenag',
};

function toIsoDate(year: number, month: number, day: number): string {
  return `${year}-${pad2(month)}-${pad2(day)}`;
}

function monthDayCount(year: number, month: number): number {
  return new Date(year, month, 0).getDate();
}

function holidayEnd(holiday: Holiday): string {
  return holiday.endDate || holiday.date;
}

function eventEnd(event: CalendarEvent): string {
  return event.endDate || event.startDate;
}

function holidaysIntersecting(holidays: Holiday[], start: string, end: string): Holiday[] {
  return holidays
    .filter((holiday) => holiday.date !== '' && holiday.date <= end && holidayEnd(holiday) >= start)
    .sort((a, b) => a.date.localeCompare(b.date) || a.id - b.id);
}

function eventsIntersecting(events: CalendarEvent[], start: string, end: string): CalendarEvent[] {
  return events
    .filter((event) => event.startDate !== '' && event.startDate <= end && eventEnd(event) >= start)
    .sort((a, b) => a.startDate.localeCompare(b.startDate) || a.id - b.id);
}

function buildMonthWeeks(
  year: number,
  month: number,
  holidays: Holiday[],
  events: CalendarEvent[],
  today: string,
  operationalDays: number[],
): CalendarDay[][] {
  const firstWeekday = getIsoWeekday(toIsoDate(year, month, 1));
  const leadingDays = firstWeekday - 1;
  const totalCells = 42;
  const days: CalendarDay[] = [];

  for (let index = 0; index < totalCells; index += 1) {
    const cellDate = new Date(year, month - 1, index - leadingDays + 1);
    const cellYear = cellDate.getFullYear();
    const cellMonth = cellDate.getMonth() + 1;
    const day = cellDate.getDate();
    const iso = toIsoDate(cellYear, cellMonth, day);
    const inMonth = cellYear === year && cellMonth === month;
    const weekday = getIsoWeekday(iso);
    const dayHolidays = inMonth
      ? holidaysIntersecting(holidays, iso, iso).sort(
          (a, b) => Number(b.isNational) - Number(a.isNational) || a.id - b.id,
        )
      : [];
    const dayEvents = inMonth ? eventsIntersecting(events, iso, iso) : [];

    days.push({
      iso,
      day,
      inMonth,
      isToday: iso === today,
      isOffDay: operationalDays.length > 0 && !operationalDays.includes(weekday),
      holidays: dayHolidays,
      events: dayEvents,
    });
  }

  return Array.from({ length: totalCells / 7 }, (_, weekIndex) =>
    days.slice(weekIndex * 7, weekIndex * 7 + 7),
  );
}

function primaryHolidayTone(day: CalendarDay): HolidayTone | undefined {
  if (day.holidays.length === 0) return undefined;
  return day.holidays.some((holiday) => holiday.isNational) ? 'national' : 'school';
}

function primaryEventTone(day: CalendarDay): CalendarEventCategory | undefined {
  if (day.events.length === 0) return undefined;
  return day.events[0].category;
}

function eventTonesForDay(day: CalendarDay): CalendarEventCategory[] {
  const seen = new Set<CalendarEventCategory>();
  const tones: CalendarEventCategory[] = [];

  day.events.forEach((event) => {
    if (!seen.has(event.category)) {
      seen.add(event.category);
      tones.push(event.category);
    }
  });

  return tones;
}

function dayAriaLabel(day: CalendarDay): string | undefined {
  if (!day.inMonth) return undefined;

  const holidayTone = primaryHolidayTone(day);
  const holidayNames = day.holidays.map((holiday) => holiday.name).join(', ');
  const eventNames = day.events
    .map((event) => `${EVENT_LABELS[event.category] ?? 'Agenda'}: ${event.title}`)
    .join(', ');

  return [
    formatDisplayDateLong(day.iso),
    holidayNames
      ? `${holidayTone === 'national' ? 'Libur Nasional' : 'Libur Madrasah'}: ${holidayNames}`
      : '',
    eventNames ? `Agenda: ${eventNames}` : '',
    day.isToday ? 'Hari ini' : '',
    day.isOffDay && day.holidays.length === 0 ? 'Bukan hari operasional' : '',
  ]
    .filter(Boolean)
    .join(', ');
}

type AgendaEntryGroup = 'holiday' | 'event';
type AgendaSortKey = 'date' | 'title' | 'kind';
type AgendaSortState = { key: AgendaSortKey; dir: 'asc' | 'desc' };

type AgendaRow =
  | {
      key: string;
      entryGroup: 'holiday';
      id: number;
      startDate: string;
      endDate: string;
      title: string;
      description: string;
      chipKind: 'national' | 'school';
      chipLabel: string;
      holiday: Holiday;
    }
  | {
      key: string;
      entryGroup: 'event';
      id: number;
      startDate: string;
      endDate: string;
      title: string;
      description: string;
      chipKind: CalendarEventCategory;
      chipLabel: string;
      event: CalendarEvent;
    };

function formatDateRange(start: string, end?: string | null): string {
  const startLabel = formatDisplayDate(start, '-');
  if (!end || end === start) return startLabel;
  return `${startLabel} s.d. ${formatDisplayDate(end, '-')}`;
}

export default function CalendarPage() {
  const { props } = usePage<CalendarPageProps>();
  const {
    auth,
    holidays,
    events,
    today,
    schoolSetting,
    initialAgendaOpen = false,
  } = props;
  const canManage = auth.user?.role === 'admin' || Boolean(auth.user?.isWakaKurikulum);

  const todayParts = parseIsoDate(today) ?? (() => {
    const now = new Date();
    return { year: now.getFullYear(), month: now.getMonth() + 1, day: now.getDate() };
  })();

  const [viewYear, setViewYear] = useState(todayParts.year);
  const [yearPageStart, setYearPageStart] = useState(todayParts.year - 5);
  const [activeMonth, setActiveMonth] = useState(todayParts.month);
  const [agendaOpen, setAgendaOpen] = useState(Boolean(initialAgendaOpen));
  const [agendaModalOpen, setAgendaModalOpen] = useState(false);
  const [editingAgenda, setEditingAgenda] = useState<AgendaRow | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<AgendaRow | null>(null);
  const [agendaSort, setAgendaSort] = useState<AgendaSortState>({ key: 'date', dir: 'desc' });
  const gridRef = useRef<HTMLDivElement>(null);
  const { popoverId, anchorName, triggerRef, popoverRef, isOpen, closePopover } =
    useAnchoredPopover(() => {
      setYearPageStart(viewYear - 5);
    });

  useEffect(() => {
    setAgendaOpen(Boolean(initialAgendaOpen));
  }, [initialAgendaOpen]);

  const agendaForm = useForm<{
    entryGroup: AgendaEntryGroup;
    is_national: boolean;
    category: CalendarEventCategory;
    start_date: string;
    end_date: string;
    title: string;
    description: string;
  }>({
    entryGroup: 'holiday',
    is_national: true,
    category: 'kegiatan',
    start_date: '',
    end_date: '',
    title: '',
    description: '',
  });

  const operationalDays = schoolSetting.operationalDays ?? [];

  const yearStartIso = toIsoDate(viewYear, 1, 1);
  const yearEndIso = toIsoDate(viewYear, 12, 31);

  const yearHolidays = useMemo(
    () => holidaysIntersecting(holidays, yearStartIso, yearEndIso),
    [holidays, yearStartIso, yearEndIso],
  );

  const yearEvents = useMemo(
    () => eventsIntersecting(events, yearStartIso, yearEndIso),
    [events, yearStartIso, yearEndIso],
  );

  const agendaRows = useMemo<AgendaRow[]>(() => {
    const combined: AgendaRow[] = [
      ...yearHolidays.map((holiday) => ({
        key: `holiday-${holiday.id}`,
        entryGroup: 'holiday' as const,
        id: holiday.id,
        startDate: holiday.date,
        endDate: holidayEnd(holiday),
        title: holiday.name,
        description: holiday.description ?? '',
        chipKind: (holiday.isNational ? 'national' : 'school') as 'national' | 'school',
        chipLabel: holiday.isNational ? 'Libur Nasional' : 'Libur Madrasah',
        holiday,
      })),
      ...yearEvents.map((event) => ({
        key: `event-${event.id}`,
        entryGroup: 'event' as const,
        id: event.id,
        startDate: event.startDate,
        endDate: eventEnd(event),
        title: event.title,
        description: event.description ?? '',
        chipKind: event.category,
        chipLabel: EVENT_LABELS[event.category] ?? 'Agenda',
        event,
      })),
    ];

    const factor = agendaSort.dir === 'asc' ? 1 : -1;
    return combined.sort((a, b) => {
      const byDate =
        a.startDate.localeCompare(b.startDate) ||
        a.endDate.localeCompare(b.endDate);
      const byTitle = a.title.localeCompare(b.title, 'id', { sensitivity: 'base' });
      const byKind =
        a.chipLabel.localeCompare(b.chipLabel, 'id', { sensitivity: 'base' }) ||
        (a.entryGroup === b.entryGroup ? 0 : a.entryGroup === 'holiday' ? -1 : 1);

      if (agendaSort.key === 'title') {
        return factor * byTitle || byDate;
      }
      if (agendaSort.key === 'kind') {
        return factor * byKind || byDate || byTitle;
      }
      return factor * byDate || byTitle;
    });
  }, [yearHolidays, yearEvents, agendaSort]);

  const toggleAgendaSort = (key: AgendaSortKey) => {
    setAgendaSort((prev) => {
      if (prev.key === key) {
        return { key, dir: prev.dir === 'asc' ? 'desc' : 'asc' };
      }
      return { key, dir: key === 'date' ? 'desc' : 'asc' };
    });
  };

  const yearMonths = useMemo(
    () =>
      Array.from({ length: 12 }, (_, index) => {
        const month = index + 1;
        const monthStart = toIsoDate(viewYear, month, 1);
        const monthEnd = toIsoDate(viewYear, month, monthDayCount(viewYear, month));

        return {
          month,
          weeks: buildMonthWeeks(viewYear, month, holidays, events, today, operationalDays),
          holidayCount: holidaysIntersecting(holidays, monthStart, monthEnd).length,
          eventCount: eventsIntersecting(events, monthStart, monthEnd).length,
        };
      }),
    [events, holidays, operationalDays, today, viewYear],
  );

  const yearOptions = useMemo(
    () => Array.from({ length: 12 }, (_, index) => yearPageStart + index),
    [yearPageStart],
  );

  const scrollToMonth = (month: number, behavior: ScrollBehavior = 'smooth') => {
    const container = gridRef.current;
    if (!container || container.scrollWidth <= container.clientWidth + 1) return;

    const first = container.firstElementChild as HTMLElement | null;
    const target = container.querySelector<HTMLElement>(`[data-month="${month}"]`);
    if (!first || !target) return;

    container.scrollTo({
      left: target.offsetLeft - first.offsetLeft,
      behavior,
    });
  };

  useEffect(() => {
    const frame = window.requestAnimationFrame(() => {
      scrollToMonth(activeMonth, 'auto');
    });

    return () => window.cancelAnimationFrame(frame);
    // Hanya pusatkan ulang saat tahun berganti; swipe antar bulan tidak boleh memicu scroll ulang.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [viewYear]);

  const handleGridScroll = () => {
    const container = gridRef.current;
    if (!container || container.scrollWidth <= container.clientWidth + 1) return;

    const first = container.firstElementChild as HTMLElement | null;
    if (!first) return;

    let closest = 1;
    let minDiff = Number.POSITIVE_INFINITY;
    Array.from(container.children).forEach((child, index) => {
      const element = child as HTMLElement;
      const diff = Math.abs(element.offsetLeft - first.offsetLeft - container.scrollLeft);
      if (diff < minDiff) {
        minDiff = diff;
        closest = index + 1;
      }
    });

    setActiveMonth((current) => (current === closest ? current : closest));
  };

  const moveMonth = (delta: number) => {
    const next = activeMonth + delta;
    let nextYear = viewYear;
    let nextMonth = next;

    if (next < 1) {
      nextYear -= 1;
      nextMonth = 12;
    } else if (next > 12) {
      nextYear += 1;
      nextMonth = 1;
    }

    setActiveMonth(nextMonth);
    if (nextYear !== viewYear) {
      setViewYear(nextYear);
    } else {
      scrollToMonth(nextMonth, 'smooth');
    }
  };

  const handleGridKeyDown = (event: React.KeyboardEvent<HTMLDivElement>) => {
    if (event.key === 'ArrowLeft') {
      event.preventDefault();
      moveMonth(-1);
    } else if (event.key === 'ArrowRight') {
      event.preventDefault();
      moveMonth(1);
    }
  };

  const selectYear = (year: number) => {
    setViewYear(year);
    closePopover();
  };

  const openAgendaCreate = () => {
    setEditingAgenda(null);
    agendaForm.clearErrors();
    agendaForm.setData({
      entryGroup: 'event',
      is_national: false,
      category: 'kegiatan',
      start_date: '',
      end_date: '',
      title: '',
      description: '',
    });
    setAgendaModalOpen(true);
  };

  const openAgendaEdit = (row: AgendaRow) => {
    setEditingAgenda(row);
    agendaForm.clearErrors();
    if (row.entryGroup === 'holiday') {
      agendaForm.setData({
        entryGroup: 'holiday',
        is_national: row.holiday.isNational,
        category: 'kegiatan',
        start_date: row.holiday.date,
        end_date: holidayEnd(row.holiday),
        title: row.holiday.name,
        description: row.holiday.description ?? '',
      });
    } else {
      agendaForm.setData({
        entryGroup: 'event',
        is_national: false,
        category: row.event.category,
        start_date: row.event.startDate,
        end_date: eventEnd(row.event),
        title: row.event.title,
        description: row.event.description ?? '',
      });
    }
    setAgendaModalOpen(true);
  };

  const submitAgenda = (e: FormEvent) => {
    e.preventDefault();
    const targetYear = Number(agendaForm.data.start_date.slice(0, 4));
    const finishOptions = {
      preserveScroll: true,
      onSuccess: () => {
        if (Number.isFinite(targetYear) && targetYear > 0) {
          setViewYear(targetYear);
        }
        setAgendaModalOpen(false);
        setEditingAgenda(null);
      },
    };

    if (agendaForm.data.entryGroup === 'holiday') {
      agendaForm.transform((data) => ({
        date: data.start_date,
        end_date: data.end_date,
        name: data.title,
        description: data.description,
        is_national: data.is_national,
      }));
      if (editingAgenda?.entryGroup === 'holiday') {
        agendaForm.put(`/holidays/${editingAgenda.id}`, finishOptions);
      } else {
        agendaForm.post('/holidays', finishOptions);
      }
      return;
    }

    agendaForm.transform((data) => ({
      start_date: data.start_date,
      end_date: data.end_date,
      title: data.title,
      category: data.category,
      description: data.description,
    }));
    if (editingAgenda?.entryGroup === 'event') {
      agendaForm.put(`/calendar-events/${editingAgenda.id}`, finishOptions);
    } else {
      agendaForm.post('/calendar-events', finishOptions);
    }
  };

  const formErrors = agendaForm.errors as Record<string, string | undefined>;

  return (
    <>
      <Head title="Kalender" />

      <div className="report-page calendar-page">
        <div className="page-header">
          <div>
            <h1 className="page-title">Kalender</h1>
          </div>
        </div>

        <div className="calendar-page-layout">
          <section
            className="panel-table calendar-page-panel"
            aria-label="Kalender tahunan"
          >
            <div className="calendar-page-toolbar">
              <div className="calendar-page-heading">
                <button
                  ref={triggerRef}
                  type="button"
                  className="calendar-page-year-btn"
                  aria-label={`Pilih tahun, saat ini ${viewYear}`}
                  aria-expanded={isOpen}
                  aria-controls={popoverId}
                  style={{ anchorName } as React.CSSProperties}
                  {...({ popoverTarget: popoverId, popoverTargetAction: 'toggle' } as Record<string, string>)}
                >
                  <CalendarBlank size={16} weight="duotone" className="calendar-year-icon" aria-hidden="true" />
                  <span className="num">{viewYear}</span>
                  <CaretDown size={14} weight="bold" className="calendar-year-caret" aria-hidden="true" />
                </button>
              </div>

              <div className="calendar-page-toolbar-actions">
                <button
                  type="button"
                  className={`btn btn-sm calendar-page-agenda-btn${agendaOpen ? ' is-active' : ''}`}
                  aria-pressed={agendaOpen}
                  onClick={() => setAgendaOpen((open) => !open)}
                >
                  <CalendarDots size={16} aria-hidden="true" />
                  <span>Agenda</span>
                  <span className="calendar-agenda-badge num">{yearHolidays.length + yearEvents.length}</span>
                </button>
              </div>

              <div
                ref={popoverRef}
                id={popoverId}
                className="calendar-popover calendar-page-year-popover"
                role="dialog"
                aria-label="Pilih Tahun"
                style={{ positionAnchor: anchorName } as React.CSSProperties}
                {...({ popover: 'manual' } as Record<string, string>)}
              >
                <div className="calendar-header">
                  <button
                    type="button"
                    className="calendar-nav-btn"
                    aria-label="Rentang tahun sebelumnya"
                    onClick={() => setYearPageStart((start) => start - 12)}
                  >
                    <CaretLeft size={15} weight="bold" aria-hidden="true" />
                  </button>
                  <span className="calendar-title-static num">
                    {yearPageStart} – {yearPageStart + 11}
                  </span>
                  <button
                    type="button"
                    className="calendar-nav-btn"
                    aria-label="Rentang tahun berikutnya"
                    onClick={() => setYearPageStart((start) => start + 12)}
                  >
                    <CaretRight size={15} weight="bold" aria-hidden="true" />
                  </button>
                </div>

                <div className="calendar-page-year-options">
                  {yearOptions.map((year) => (
                    <button
                      key={year}
                      type="button"
                      className="calendar-page-year-option num"
                      data-current={year === todayParts.year ? 'true' : undefined}
                      aria-pressed={year === viewYear}
                      onClick={() => selectYear(year)}
                    >
                      {year}
                    </button>
                  ))}
                </div>
              </div>
            </div>

            {agendaOpen ? (
              <section className="calendar-agenda-section" aria-label={`Daftar Agenda dan Hari Libur ${viewYear}`}>
                <div className="panel-table-head">
                  <div>
                    <h2 className="panel-table-title">Agenda &amp; Hari Libur {viewYear}</h2>
                    <div className="panel-table-meta">
                      {yearHolidays.length} hari libur &middot; {yearEvents.length} agenda kalender pendidikan tahun {viewYear}
                    </div>
                  </div>
                  {canManage && (
                    <button type="button" className="btn btn-primary btn-sm" onClick={openAgendaCreate}>
                      <Plus size={16} aria-hidden="true" />
                      <span>Tambah</span>
                    </button>
                  )}
                </div>

                <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel agenda dan hari libur">
                  <table className="calendar-agenda-table">
                    <thead>
                      <tr>
                        <th scope="col" className="agenda-col-no">No</th>
                        <SortableTh
                          label="Tanggal"
                          sortKey="date"
                          sort={agendaSort}
                          onToggle={toggleAgendaSort}
                          className="agenda-col-date"
                        />
                        <SortableTh
                          label="Nama Agenda / Libur"
                          sortKey="title"
                          sort={agendaSort}
                          onToggle={toggleAgendaSort}
                          className="agenda-col-title"
                        />
                        <SortableTh
                          label="Jenis"
                          sortKey="kind"
                          sort={agendaSort}
                          onToggle={toggleAgendaSort}
                          className="agenda-col-kind"
                        />
                        <th scope="col" className="agenda-col-desc">Keterangan</th>
                        {canManage && (
                          <th scope="col" className="agenda-col-actions" style={{ textAlign: 'right' }}>
                            Aksi
                          </th>
                        )}
                      </tr>
                    </thead>
                    <tbody>
                      {agendaRows.length === 0 ? (
                        <tr>
                          <td colSpan={canManage ? 6 : 5} style={{ textAlign: 'center', padding: '1.5rem' }}>
                            Belum ada hari libur maupun agenda terdaftar pada tahun {viewYear}.
                          </td>
                        </tr>
                      ) : (
                        agendaRows.map((row, idx) => (
                          <tr key={row.key}>
                            <td className="num agenda-col-no">{idx + 1}</td>
                            <td className="num agenda-col-date">{formatDateRange(row.startDate, row.endDate)}</td>
                            <td className="agenda-col-title" style={{ fontWeight: 600 }}>{row.title}</td>
                            <td className="agenda-col-kind">
                              <span className="calendar-agenda-cat-chip" data-kind={row.chipKind}>
                                {row.chipLabel}
                              </span>
                            </td>
                            <td className="cell-sub agenda-col-desc">{row.description || '-'}</td>
                            {canManage && (
                              <td className="agenda-col-actions" style={{ textAlign: 'right', whiteSpace: 'nowrap' }}>
                                <RowActionMenu
                                  ariaLabel={`Aksi ${row.title}`}
                                  actions={[
                                    {
                                      key: 'edit',
                                      label: 'Edit',
                                      iconOnly: true,
                                      icon: <PencilSimple size={14} aria-hidden="true" />,
                                      onClick: () => openAgendaEdit(row),
                                    },
                                    {
                                      key: 'delete',
                                      label: 'Hapus',
                                      iconOnly: true,
                                      tone: 'danger',
                                      icon: <Trash size={14} aria-hidden="true" />,
                                      onClick: () => setDeleteTarget(row),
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

                <div className="mobile-record-list" aria-label="Daftar agenda dan hari libur versi mobile">
                  {agendaRows.length === 0 ? (
                    <div className="mobile-record-card">
                      <p className="cell-sub" style={{ margin: 0, textAlign: 'center' }}>
                        Belum ada hari libur maupun agenda terdaftar pada tahun {viewYear}.
                      </p>
                    </div>
                  ) : (
                    agendaRows.map((row) => (
                      <article className="mobile-record-card" key={`m-${row.key}`}>
                        <div className="mobile-record-head">
                          <div style={{ minInlineSize: 0 }}>
                            <p className="mobile-record-title">{row.title}</p>
                            <p className="mobile-record-sub num">{formatDateRange(row.startDate, row.endDate)}</p>
                          </div>
                          <span className="calendar-agenda-cat-chip" data-kind={row.chipKind}>
                            {row.chipLabel}
                          </span>
                        </div>
                        {row.description && <p className="cell-sub" style={{ margin: 0 }}>{row.description}</p>}
                        {canManage && (
                          <div className="mobile-record-actions">
                            <button
                              type="button"
                              className="btn btn-sm"
                              onClick={() => openAgendaEdit(row)}
                            >
                              <PencilSimple size={14} aria-hidden="true" />
                              <span>Edit</span>
                            </button>
                            <button
                              type="button"
                              className="btn btn-sm btn-danger"
                              onClick={() => setDeleteTarget(row)}
                            >
                              <Trash size={14} aria-hidden="true" />
                              <span>Hapus</span>
                            </button>
                          </div>
                        )}
                      </article>
                    ))
                  )}
                </div>
              </section>
            ) : (
              <>
                <div
                  ref={gridRef}
                  className="calendar-page-year-grid"
                  onScroll={handleGridScroll}
                  onKeyDown={handleGridKeyDown}
                  tabIndex={0}
                  role="group"
                  aria-label={`Daftar bulan tahun ${viewYear}`}
                >
                  {yearMonths.map(({ month, weeks, holidayCount, eventCount }) => (
                    <section
                      key={month}
                      data-month={month}
                      className="calendar-page-year-month"
                      aria-label={`${MONTH_NAMES[month - 1]} ${viewYear}`}
                    >
                      <div className="calendar-page-year-month-head">
                        <h3 className="calendar-page-year-month-title">
                          {MONTH_NAMES[month - 1]}
                        </h3>
                        <span className="calendar-page-year-month-badges">
                          {holidayCount > 0 && (
                            <span
                              className="calendar-page-year-month-count"
                              data-kind="holiday"
                              aria-label={`${holidayCount} hari libur`}
                              title={`${holidayCount} hari libur`}
                            >
                              {holidayCount}
                            </span>
                          )}
                          {eventCount > 0 && (
                            <span
                              className="calendar-page-year-month-count"
                              data-kind="event"
                              aria-label={`${eventCount} agenda`}
                              title={`${eventCount} agenda`}
                            >
                              {eventCount}
                            </span>
                          )}
                        </span>
                      </div>

                      <table
                        className="calendar-page-year-table"
                        aria-label={`Kalender ${MONTH_NAMES[month - 1]} ${viewYear}`}
                      >
                        <thead>
                          <tr>
                            {WEEKDAYS.map((weekday) => (
                              <th key={weekday} scope="col">
                                {weekday}
                              </th>
                            ))}
                          </tr>
                        </thead>
                        <tbody>
                          {weeks.map((week, weekIndex) => (
                            <tr key={weekIndex}>
                              {week.map((day) => {
                                const holidayTone = primaryHolidayTone(day);
                                const eventTone = holidayTone ? undefined : primaryEventTone(day);
                                const eventTones = eventTonesForDay(day);
                                const dayTitle = dayAriaLabel(day);

                                return (
                                  <td key={day.iso}>
                                    {day.inMonth && (
                                      <div
                                        className="calendar-page-year-day"
                                        data-off={day.isOffDay ? 'true' : undefined}
                                        data-holiday={holidayTone}
                                        data-event={eventTone}
                                        data-today={day.isToday ? 'true' : undefined}
                                        title={dayTitle}
                                      >
                                        <span className="calendar-page-year-day-num">{day.day}</span>
                                        <span className="calendar-page-year-day-dots" aria-hidden="true">
                                          {eventTones.slice(0, 3).map((tone) => (
                                            <span key={tone} data-event={tone} />
                                          ))}
                                        </span>
                                      </div>
                                    )}
                                  </td>
                                );
                              })}
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </section>
                  ))}
                </div>

                <div className="calendar-page-legend" aria-label="Keterangan kalender">
                  <span className="calendar-page-legend-item">
                    <span className="calendar-page-legend-swatch" data-kind="today" aria-hidden="true" />
                    Hari ini
                  </span>
                  <span className="calendar-page-legend-item">
                    <span className="calendar-page-legend-swatch" data-kind="national" aria-hidden="true" />
                    Libur Nasional
                  </span>
                  <span className="calendar-page-legend-item">
                    <span className="calendar-page-legend-swatch" data-kind="school" aria-hidden="true" />
                    Libur Madrasah
                  </span>
                  {EVENT_TONES.map((tone) => (
                    <span key={tone} className="calendar-page-legend-item">
                      <span
                        className="calendar-page-legend-swatch"
                        data-kind={tone}
                        aria-hidden="true"
                      />
                      {EVENT_LABELS[tone]}
                    </span>
                  ))}
                  <span className="calendar-page-legend-item">
                    <span className="calendar-page-legend-swatch" data-kind="off" aria-hidden="true" />
                    Bukan hari operasional
                  </span>
                  <span className="calendar-page-legend-source">
                    Agenda: Kaldik Kemenag TA 2026/2027 (Keputusan Dirjen Pendis No. 4860
                    Tahun 2026) · Libur nasional: SKB 3 Menteri
                  </span>
                </div>
              </>
            )}
          </section>

        </div>
      </div>

      <NativeDialog
        open={agendaModalOpen}
        onClose={() => {
          setAgendaModalOpen(false);
          setEditingAgenda(null);
        }}
        title={
          editingAgenda
            ? editingAgenda.entryGroup === 'holiday'
              ? 'Edit Hari Libur'
              : 'Edit Agenda Kaldik'
            : 'Tambah Agenda / Hari Libur'
        }
      >
        <form onSubmit={submitAgenda}>
          <div className="form-stack">
            <div className="grid-2">
              <div className="field">
                <label htmlFor="ag-group">Tipe</label>
                <select
                  id="ag-group"
                  className="control-input"
                  value={agendaForm.data.entryGroup}
                  disabled={editingAgenda !== null}
                  onChange={(e) =>
                    agendaForm.setData('entryGroup', e.target.value as AgendaEntryGroup)
                  }
                >
                  <option value="event">Agenda / Kegiatan</option>
                  <option value="holiday">Hari Libur</option>
                </select>
              </div>

              {agendaForm.data.entryGroup === 'holiday' ? (
                <div className="field">
                  <label htmlFor="ag-holiday-type">Jenis Libur</label>
                  <select
                    id="ag-holiday-type"
                    className="control-input"
                    value={agendaForm.data.is_national ? '1' : '0'}
                    onChange={(e) => agendaForm.setData('is_national', e.target.value === '1')}
                  >
                    <option value="1">Libur Nasional</option>
                    <option value="0">Libur Madrasah</option>
                  </select>
                </div>
              ) : (
                <div className="field">
                  <label htmlFor="ag-category">Kategori Agenda</label>
                  <select
                    id="ag-category"
                    className="control-input"
                    value={agendaForm.data.category}
                    onChange={(e) =>
                      agendaForm.setData('category', e.target.value as CalendarEventCategory)
                    }
                  >
                    {EVENT_TONES.map((tone) => (
                      <option key={tone} value={tone}>
                        {EVENT_LABELS[tone]}
                      </option>
                    ))}
                  </select>
                  {formErrors.category && <span className="error-msg">{formErrors.category}</span>}
                </div>
              )}
            </div>

            <div className="grid-2">
              <div className="field">
                <label htmlFor="ag-start-date">Tanggal Mulai</label>
                <DatePickerInput
                  id="ag-start-date"
                  value={agendaForm.data.start_date}
                  onChange={(nextDate) =>
                    agendaForm.setData((data) => ({
                      ...data,
                      start_date: nextDate,
                      end_date: !data.end_date || data.end_date < nextDate ? nextDate : data.end_date,
                    }))
                  }
                />
                {(formErrors.start_date || formErrors.date) && (
                  <span className="error-msg">{formErrors.start_date || formErrors.date}</span>
                )}
              </div>
              <div className="field">
                <label htmlFor="ag-end-date">Tanggal Berakhir</label>
                <DatePickerInput
                  id="ag-end-date"
                  value={agendaForm.data.end_date}
                  onChange={(nextDate) => agendaForm.setData('end_date', nextDate)}
                />
                {formErrors.end_date && <span className="error-msg">{formErrors.end_date}</span>}
              </div>
            </div>

            <div className="field">
              <label htmlFor="ag-title">
                {agendaForm.data.entryGroup === 'holiday' ? 'Nama Hari Libur' : 'Nama Agenda'}
              </label>
              <input
                id="ag-title"
                type="text"
                className="control-input"
                placeholder={
                  agendaForm.data.entryGroup === 'holiday'
                    ? 'Contoh: Libur Semester Ganjil'
                    : 'Contoh: Asesmen Sumatif Tengah Semester'
                }
                value={agendaForm.data.title}
                onChange={(e) => agendaForm.setData('title', e.target.value)}
                required
              />
              {(formErrors.title || formErrors.name) && (
                <span className="error-msg">{formErrors.title || formErrors.name}</span>
              )}
            </div>

            <div className="field">
              <label htmlFor="ag-desc">Keterangan</label>
              <input
                id="ag-desc"
                type="text"
                className="control-input"
                placeholder="Opsional"
                value={agendaForm.data.description}
                onChange={(e) => agendaForm.setData('description', e.target.value)}
              />
              {formErrors.description && (
                <span className="error-msg">{formErrors.description}</span>
              )}
            </div>
          </div>

          <div className="dialog-footer dialog-footer-inline">
            <button
              type="button"
              className="btn"
              onClick={() => {
                setAgendaModalOpen(false);
                setEditingAgenda(null);
              }}
            >
              Batal
            </button>
            <button type="submit" className="btn btn-primary" disabled={agendaForm.processing}>
              <span>{agendaForm.processing ? 'Menyimpan...' : 'Simpan'}</span>
            </button>
          </div>
        </form>
      </NativeDialog>

      <NativeDialog
        open={deleteTarget !== null}
        onClose={() => setDeleteTarget(null)}
        title={deleteTarget?.entryGroup === 'holiday' ? 'Hapus Hari Libur' : 'Hapus Agenda'}
      >
        <p style={{ margin: 0 }}>
          Yakin ingin menghapus{' '}
          {deleteTarget?.entryGroup === 'holiday' ? 'hari libur' : 'agenda'}{' '}
          <strong>{deleteTarget?.title}</strong> (
          <span className="num">
            {deleteTarget ? formatDateRange(deleteTarget.startDate, deleteTarget.endDate) : ''}
          </span>
          )?
        </p>
        <div className="dialog-footer dialog-footer-inline">
          <button type="button" className="btn" onClick={() => setDeleteTarget(null)}>
            Batal
          </button>
          <button
            type="button"
            className="btn btn-danger"
            onClick={() => {
              const target = deleteTarget;
              setDeleteTarget(null);
              if (!target) return;
              const url =
                target.entryGroup === 'holiday'
                  ? `/holidays/${target.id}`
                  : `/calendar-events/${target.id}`;
              router.delete(url, { preserveScroll: true });
            }}
          >
            <span>Hapus</span>
          </button>
        </div>
      </NativeDialog>
    </>
  );
}
