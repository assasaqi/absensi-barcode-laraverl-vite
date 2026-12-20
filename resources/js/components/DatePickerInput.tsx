import { CalendarBlank, CaretLeft, CaretRight } from '@phosphor-icons/react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import {
  formatDisplayDate,
  formatDisplayMonth,
  getTodayIso,
  MONTH_NAMES,
  MONTH_SHORT,
  pad2,
  parseIsoDate,
  parseIsoMonth,
  WEEKDAY_SHORT,
} from '../services/date';

export function useAnchoredPopover(onOpen?: () => void) {
  const rawId = useId();
  const safeId = rawId.replace(/:/g, '');
  const popoverId = `picker-pop-${safeId}`;
  const anchorName = `--picker-anchor-${safeId}`;
  const triggerRef = useRef<HTMLButtonElement>(null);
  const popoverRef = useRef<HTMLDivElement>(null);
  const [isOpen, setIsOpen] = useState(false);

  useEffect(() => {
    const pop = popoverRef.current;
    if (!pop) return;

    const handleToggle = (event: Event) => {
      const toggleEvent = event as ToggleEvent;
      const open = toggleEvent.newState === 'open';
      setIsOpen(open);

      if (open) {
        onOpen?.();
        const supportsAnchor =
          typeof CSS !== 'undefined' &&
          typeof CSS.supports === 'function' &&
          CSS.supports('position-area', 'block-end');

        if (!supportsAnchor && triggerRef.current) {
          const tRect = triggerRef.current.getBoundingClientRect();
          const pRect = pop.getBoundingClientRect();
          const gap = 6;
          let top = tRect.bottom + gap;
          if (top + pRect.height > window.innerHeight - 8 && tRect.top - gap - pRect.height >= 8) {
            top = tRect.top - gap - pRect.height;
          }
          const left = Math.max(8, Math.min(tRect.left, window.innerWidth - pRect.width - 8));
          pop.style.top = `${top}px`;
          pop.style.left = `${left}px`;
        }
      }
    };

    pop.addEventListener('toggle', handleToggle);
    return () => pop.removeEventListener('toggle', handleToggle);
  }, [onOpen]);

  const closePopover = () => {
    const pop = popoverRef.current as (HTMLDivElement & { hidePopover?: () => void }) | null;
    pop?.hidePopover?.();
  };

  useEffect(() => {
    if (!isOpen) return;

    const handlePointerDown = (event: PointerEvent) => {
      const target = event.target as Node | null;
      if (!target) return;
      if (triggerRef.current?.contains(target) || popoverRef.current?.contains(target)) return;
      closePopover();
    };

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      closePopover();
      triggerRef.current?.focus();
    };

    document.addEventListener('pointerdown', handlePointerDown, true);
    document.addEventListener('keydown', handleKeyDown);
    return () => {
      document.removeEventListener('pointerdown', handlePointerDown, true);
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [isOpen]);

  return { popoverId, anchorName, triggerRef, popoverRef, isOpen, closePopover };
}

interface DatePickerInputProps {
  id?: string;
  value: string;
  onChange: (nextValue: string) => void;
  placeholder?: string;
  ariaLabel?: string;
}

/**
 * Material-styled calendar date picker built with the native Popover API.
 */
export function DatePickerInput({
  id,
  value,
  onChange,
  placeholder = 'Pilih tanggal...',
  ariaLabel,
}: DatePickerInputProps) {
  const todayIso = useMemo(() => getTodayIso(), []);
  const initialParsed = parseIsoDate(value) ?? parseIsoDate(todayIso)!;

  const [viewYear, setViewYear] = useState(initialParsed.year);
  const [viewMonth, setViewMonth] = useState(initialParsed.month);
  const [mode, setMode] = useState<'days' | 'months'>('days');

  useEffect(() => {
    const parsed = parseIsoDate(value);
    if (parsed) {
      setViewYear(parsed.year);
      setViewMonth(parsed.month);
    }
  }, [value]);

  const { popoverId, anchorName, triggerRef, popoverRef, isOpen, closePopover } = useAnchoredPopover(() => {
    const parsed = parseIsoDate(value) ?? parseIsoDate(getTodayIso())!;
    setViewYear(parsed.year);
    setViewMonth(parsed.month);
    setMode('days');
  });

  const dayCells = useMemo(() => {
    const firstDayOfMonth = new Date(viewYear, viewMonth - 1, 1);
    const mondayOffset = (firstDayOfMonth.getDay() + 6) % 7;
    const daysInCurrent = new Date(viewYear, viewMonth, 0).getDate();
    const prevMonthDate = new Date(viewYear, viewMonth - 1, 0);
    const daysInPrev = prevMonthDate.getDate();

    const cells: Array<{ iso: string; day: number; inMonth: boolean }> = [];

    for (let i = mondayOffset - 1; i >= 0; i--) {
      const d = daysInPrev - i;
      const prevYear = viewMonth === 1 ? viewYear - 1 : viewYear;
      const prevMonth = viewMonth === 1 ? 12 : viewMonth - 1;
      cells.push({ iso: `${prevYear}-${pad2(prevMonth)}-${pad2(d)}`, day: d, inMonth: false });
    }

    for (let d = 1; d <= daysInCurrent; d++) {
      cells.push({ iso: `${viewYear}-${pad2(viewMonth)}-${pad2(d)}`, day: d, inMonth: true });
    }

    const trailing = (7 - (cells.length % 7)) % 7;
    for (let d = 1; d <= trailing; d++) {
      const nextYear = viewMonth === 12 ? viewYear + 1 : viewYear;
      const nextMonth = viewMonth === 12 ? 1 : viewMonth + 1;
      cells.push({ iso: `${nextYear}-${pad2(nextMonth)}-${pad2(d)}`, day: d, inMonth: false });
    }

    return cells;
  }, [viewYear, viewMonth]);

  const shiftMonth = (delta: number) => {
    const next = new Date(viewYear, viewMonth - 1 + delta, 1);
    setViewYear(next.getFullYear());
    setViewMonth(next.getMonth() + 1);
  };

  const selectDate = (iso: string) => {
    onChange(iso);
    closePopover();
  };

  return (
    <>
      <button
        ref={triggerRef}
        id={id}
        type="button"
        className="control-input picker-trigger"
        aria-label={ariaLabel}
        aria-expanded={isOpen}
        aria-controls={popoverId}
        style={{ anchorName } as React.CSSProperties}
        {...({ popoverTarget: popoverId, popoverTargetAction: 'toggle' } as Record<string, string>)}
      >
        <span className={value ? 'num' : 'picker-placeholder'}>
          {formatDisplayDate(value, placeholder)}
        </span>
        <CalendarBlank size={18} className="picker-trigger-icon" aria-hidden="true" />
      </button>

      <div
        ref={popoverRef}
        id={popoverId}
        className="calendar-popover"
        role="dialog"
        aria-label="Pemilih Tanggal"
        style={{ positionAnchor: anchorName } as React.CSSProperties}
        {...({ popover: 'manual' } as Record<string, string>)}
      >
        <div className="calendar-header">
          <button
            type="button"
            className="calendar-nav-btn"
            aria-label={mode === 'days' ? 'Bulan sebelumnya' : 'Tahun sebelumnya'}
            onClick={() => (mode === 'days' ? shiftMonth(-1) : setViewYear((y) => y - 1))}
          >
            <CaretLeft size={16} className="icon-blue" aria-hidden="true" />
          </button>

          <button
            type="button"
            className="calendar-title-btn"
            onClick={() => setMode((m) => (m === 'days' ? 'months' : 'days'))}
          >
            {mode === 'days' ? `${MONTH_NAMES[viewMonth - 1]} ${viewYear}` : viewYear}
          </button>

          <button
            type="button"
            className="calendar-nav-btn"
            aria-label={mode === 'days' ? 'Bulan berikutnya' : 'Tahun berikutnya'}
            onClick={() => (mode === 'days' ? shiftMonth(1) : setViewYear((y) => y + 1))}
          >
            <CaretRight size={16} className="icon-blue" aria-hidden="true" />
          </button>
        </div>

        {mode === 'days' ? (
          <>
            <div className="calendar-weekdays" aria-hidden="true">
              {WEEKDAY_SHORT.map((w) => (
                <span key={w}>{w}</span>
              ))}
            </div>
            <div className="calendar-days-grid">
              {dayCells.map((cell) => {
                const isSelected = cell.iso === value;
                const isToday = cell.iso === todayIso;
                return (
                  <button
                    key={cell.iso}
                    type="button"
                    className="calendar-day-btn num"
                    data-outside={!cell.inMonth ? 'true' : undefined}
                    data-today={isToday ? 'true' : undefined}
                    aria-pressed={isSelected}
                    onClick={() => selectDate(cell.iso)}
                  >
                    {cell.day}
                  </button>
                );
              })}
            </div>
          </>
        ) : (
          <div className="calendar-months-grid">
            {MONTH_SHORT.map((label, idx) => {
              const monthNum = idx + 1;
              const isCurrent = monthNum === viewMonth;
              return (
                <button
                  key={label}
                  type="button"
                  className="calendar-month-btn"
                  aria-pressed={isCurrent}
                  onClick={() => {
                    setViewMonth(monthNum);
                    setMode('days');
                  }}
                >
                  {label}
                </button>
              );
            })}
          </div>
        )}

        <div className="calendar-footer">
          <button
            type="button"
            className="calendar-foot-btn"
            onClick={() => selectDate(getTodayIso())}
          >
            Hari Ini
          </button>
        </div>
      </div>
    </>
  );
}

interface MonthPickerInputProps {
  id?: string;
  value: string;
  onChange: (nextValue: string) => void;
  placeholder?: string;
  ariaLabel?: string;
}

/**
 * Material-styled month picker built with the native Popover API.
 */
export function MonthPickerInput({
  id,
  value,
  onChange,
  placeholder = 'Pilih bulan...',
  ariaLabel,
}: MonthPickerInputProps) {
  const nowMonth = useMemo(() => getTodayIso().slice(0, 7), []);
  const initialParsed = parseIsoMonth(value) ?? parseIsoMonth(nowMonth)!;
  const [viewYear, setViewYear] = useState(initialParsed.year);

  useEffect(() => {
    const parsed = parseIsoMonth(value);
    if (parsed) {
      setViewYear(parsed.year);
    }
  }, [value]);

  const { popoverId, anchorName, triggerRef, popoverRef, isOpen, closePopover } = useAnchoredPopover(() => {
    const parsed = parseIsoMonth(value) ?? parseIsoMonth(getTodayIso().slice(0, 7))!;
    setViewYear(parsed.year);
  });

  const selectMonth = (monthNum: number) => {
    onChange(`${viewYear}-${pad2(monthNum)}`);
    closePopover();
  };

  return (
    <>
      <button
        ref={triggerRef}
        id={id}
        type="button"
        className="control-input picker-trigger"
        aria-label={ariaLabel}
        aria-expanded={isOpen}
        aria-controls={popoverId}
        style={{ anchorName } as React.CSSProperties}
        {...({ popoverTarget: popoverId, popoverTargetAction: 'toggle' } as Record<string, string>)}
      >
        <span>{formatDisplayMonth(value, placeholder)}</span>
        <CalendarBlank size={18} className="picker-trigger-icon" aria-hidden="true" />
      </button>

      <div
        ref={popoverRef}
        id={popoverId}
        className="calendar-popover"
        role="dialog"
        aria-label="Pemilih Bulan"
        style={{ positionAnchor: anchorName } as React.CSSProperties}
        {...({ popover: 'manual' } as Record<string, string>)}
      >
        <div className="calendar-header">
          <button
            type="button"
            className="calendar-nav-btn"
            aria-label="Tahun sebelumnya"
            onClick={() => setViewYear((y) => y - 1)}
          >
            <CaretLeft size={16} className="icon-blue" aria-hidden="true" />
          </button>

          <span className="calendar-title-static num">{viewYear}</span>

          <button
            type="button"
            className="calendar-nav-btn"
            aria-label="Tahun berikutnya"
            onClick={() => setViewYear((y) => y + 1)}
          >
            <CaretRight size={16} className="icon-blue" aria-hidden="true" />
          </button>
        </div>

        <div className="calendar-months-grid">
          {MONTH_SHORT.map((label, idx) => {
            const monthNum = idx + 1;
            const iso = `${viewYear}-${pad2(monthNum)}`;
            const isSelected = iso === value;
            return (
              <button
                key={label}
                type="button"
                className="calendar-month-btn"
                aria-pressed={isSelected}
                onClick={() => selectMonth(monthNum)}
              >
                {label}
              </button>
            );
          })}
        </div>

        <div className="calendar-footer">
          <button
            type="button"
            className="calendar-foot-btn"
            onClick={() => {
              onChange(getTodayIso().slice(0, 7));
              closePopover();
            }}
          >
            Bulan Ini
          </button>
        </div>
      </div>
    </>
  );
}
