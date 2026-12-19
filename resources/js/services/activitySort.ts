import { AttendanceStatus } from '../types/attendance';

export type ActivitySortKey = 'name' | 'group' | 'checkIn' | 'checkOut' | 'status';
export type ActivitySortDir = 'asc' | 'desc';
export type ActivitySortState = { key: ActivitySortKey; dir: ActivitySortDir } | null;

const STATUS_ORDER: AttendanceStatus[] = [
  'hadir',
  'terlambat',
  'sakit',
  'izin',
  'dinas',
  'alpa',
];

export function nextActivitySort(
  current: ActivitySortState,
  key: ActivitySortKey,
): ActivitySortState {
  if (!current || current.key !== key) return { key, dir: 'asc' };
  if (current.dir === 'asc') return { key, dir: 'desc' };
  return null;
}

export function sortHeaderAria(
  sort: ActivitySortState,
  key: ActivitySortKey,
): 'ascending' | 'descending' | 'none' {
  if (!sort || sort.key !== key) return 'none';
  return sort.dir === 'asc' ? 'ascending' : 'descending';
}

interface ActivitySortAccessors<T> {
  name: (record: T) => string;
  group: (record: T) => string;
}

export function sortActivityRecords<
  T extends { checkIn: string | null; checkOut: string | null; status: AttendanceStatus },
>(
  records: T[],
  sort: ActivitySortState,
  accessors: ActivitySortAccessors<T>,
): T[] {
  if (!sort) return records;

  const factor = sort.dir === 'asc' ? 1 : -1;
  const compareText = (a: string, b: string) =>
    a.localeCompare(b, 'id', { sensitivity: 'base' });

  const compareNullableText = (a: string, b: string) => {
    const av = a.trim();
    const bv = b.trim();
    if (!av && !bv) return 0;
    if (!av) return 1;
    if (!bv) return -1;
    return factor * compareText(av, bv);
  };

  return [...records].sort((a, b) => {
    switch (sort.key) {
      case 'name':
        return factor * compareText(accessors.name(a), accessors.name(b));
      case 'group':
        return compareNullableText(accessors.group(a), accessors.group(b));
      case 'checkIn':
        return compareNullableText(a.checkIn ?? '', b.checkIn ?? '');
      case 'checkOut':
        return compareNullableText(a.checkOut ?? '', b.checkOut ?? '');
      case 'status':
        return factor * (STATUS_ORDER.indexOf(a.status) - STATUS_ORDER.indexOf(b.status));
    }
  });
}
