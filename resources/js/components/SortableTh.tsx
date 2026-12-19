import { ArrowsDownUp, CaretDown, CaretUp } from '@phosphor-icons/react';
import {
  ActivitySortKey,
  ActivitySortState,
  sortHeaderAria,
} from '../services/activitySort';

interface SortableThProps {
  label: string;
  sortKey: ActivitySortKey;
  sort: ActivitySortState;
  onToggle: (key: ActivitySortKey) => void;
  className?: string;
}

export function SortableTh({ label, sortKey, sort, onToggle, className }: SortableThProps) {
  const active = sort?.key === sortKey;

  return (
    <th scope="col" className={className} aria-sort={sortHeaderAria(sort, sortKey)}>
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
