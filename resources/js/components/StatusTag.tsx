import {
  CheckCircle,
  ClockCountdown,
  FirstAid,
  NotePencil,
  Briefcase,
  WarningCircle,
} from '@phosphor-icons/react';
import { AttendanceStatus } from '../types/attendance';

const STATUS_META: Record<
  AttendanceStatus,
  { label: string; tone: 'ok' | 'warn' | 'info' | 'err' | 'neutral' }
> = {
  hadir: { label: 'Hadir', tone: 'ok' },
  terlambat: { label: 'Terlambat', tone: 'warn' },
  sakit: { label: 'Sakit', tone: 'info' },
  izin: { label: 'Izin', tone: 'info' },
  dinas: { label: 'Dinas Luar', tone: 'info' },
  alpa: { label: 'Alpa', tone: 'err' },
};

export function StatusTag({ status }: { status: AttendanceStatus }) {
  const meta = STATUS_META[status];
  const renderIcon = () => {
    switch (status) {
      case 'hadir':
        return <CheckCircle size={14} weight="bold" aria-hidden="true" />;
      case 'terlambat':
        return <ClockCountdown size={14} weight="bold" aria-hidden="true" />;
      case 'sakit':
        return <FirstAid size={14} weight="bold" aria-hidden="true" />;
      case 'izin':
        return <NotePencil size={14} weight="bold" aria-hidden="true" />;
      case 'dinas':
        return <Briefcase size={14} weight="bold" aria-hidden="true" />;
      case 'alpa':
        return <WarningCircle size={14} weight="bold" aria-hidden="true" />;
    }
  };

  return (
    <span className="status-tag" data-tone={meta.tone}>
      {renderIcon()}
      <span>{meta.label}</span>
    </span>
  );
}
