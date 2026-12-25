import { ArrowsDownUp, CaretDown, CaretUp } from '@phosphor-icons/react';
import { ActivitySortDir, ActivitySortKey } from '../services/activitySort';

export type SortState<TKey extends string = ActivitySortKey> = {
  key: TKey;
  dir: ActivitySortDir;
} | null;

interface SortableThProps<TKey extends string = ActivitySortKey> {
  label: string;
  sortKey: TKey;
  sort: SortState<TKey>;
  onToggle: (key: TKey) => void;
  className?: string;
}

export function SortableTh<TKey extends string = ActivitySortKey>({
  label,
  sortKey,
  sort,
  onToggle,
  className,
}: SortableThProps<TKey>) {
  const active = sort?.key === sortKey;
  const ariaSort = !active ? 'none' : sort?.dir === 'asc' ? 'ascending' : 'descending';

  return (
    <th scope="col" className={className} aria-sort={ariaSort}>
      <button
        type="button"
        className="sort-header-btn"
        data-active={active ? 'true' : 'false'}
        onClick={() => onToggle(sortKey)}
        title={`Urutkan berdasarkan ${label}`}
      >
        <span>{label}</span>
        {active ? (
          sort?.dir === 'asc' ? (
            <CaretUp size={12} weight="bold" className="sort-header-icon" aria-hidden="true" />
          ) : (
            <CaretDown size={12} weight="bold" className="sort-header-icon" aria-hidden="true" />
          )
        ) : (
          <ArrowsDownUp size={12} className="sort-header-icon" aria-hidden="true" />
        )}
      </button>
    </th>
  );
}
