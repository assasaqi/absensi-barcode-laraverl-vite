export const MONTH_NAMES = [
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
];

export const MONTH_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
export const WEEKDAY_SHORT = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

export function pad2(n: number): string {
  return String(n).padStart(2, '0');
}

export function getTodayIso(): string {
  const now = new Date();
  return `${now.getFullYear()}-${pad2(now.getMonth() + 1)}-${pad2(now.getDate())}`;
}

export function parseIsoDate(value: string): { year: number; month: number; day: number } | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  if (!match) return null;
  const year = Number(match[1]);
  const month = Number(match[2]);
  const day = Number(match[3]);
  if (month < 1 || month > 12 || day < 1 || day > 31) return null;
  return { year, month, day };
}

export function parseIsoMonth(value: string): { year: number; month: number } | null {
  const match = /^(\d{4})-(\d{2})$/.exec(value);
  if (!match) return null;
  const year = Number(match[1]);
  const month = Number(match[2]);
  if (month < 1 || month > 12) return null;
  return { year, month };
}

export function formatDisplayDate(value: string, placeholder = '-'): string {
  const parsed = parseIsoDate(value);
  if (!parsed) return placeholder;
  return `${parsed.day} ${MONTH_SHORT[parsed.month - 1]} ${parsed.year}`;
}

export function formatDisplayDateLong(value: string, placeholder = '-'): string {
  const parsed = parseIsoDate(value);
  if (!parsed) return placeholder;
  return `${parsed.day} ${MONTH_NAMES[parsed.month - 1]} ${parsed.year}`;
}

export function formatDisplayMonth(value: string, placeholder = '-'): string {
  const parsed = parseIsoMonth(value);
  if (!parsed) return placeholder;
  return `${MONTH_NAMES[parsed.month - 1]} ${parsed.year}`;
}

export function getIsoWeekday(isoDate: string): number {
  const parsed = parseIsoDate(isoDate);
  if (!parsed) return 1;
  const jsDay = new Date(parsed.year, parsed.month - 1, parsed.day).getDay();
  return jsDay === 0 ? 7 : jsDay;
}

export function getPrincipalTitle(schoolName?: string): string {
  if (schoolName && /\b(madrasah|mi|mts|ma|mak)\b/i.test(schoolName)) {
    return 'Kepala Madrasah';
  }
  return 'Kepala Madrasah';
}
