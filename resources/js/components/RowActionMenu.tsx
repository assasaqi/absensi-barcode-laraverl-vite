import { DotsThreeVertical } from '@phosphor-icons/react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import type { KeyboardEvent as ReactKeyboardEvent, MouseEvent as ReactMouseEvent, ReactNode } from 'react';
import { createPortal } from 'react-dom';

export interface RowAction {
  key: string;
  label: string;
  onClick: () => void;
  icon?: ReactNode;
  tone?: 'default' | 'danger';
  className?: string;
  desktopContent?: ReactNode;
  iconOnly?: boolean;
  ariaLabel?: string;
  title?: string;
  disabled?: boolean;
}

interface RowActionMenuProps {
  actions: RowAction[];
  ariaLabel?: string;
}

/**
 * Aksi baris tabel: tombol biasa di desktop, menu dropdown (kebab) di mobile.
 * Menu dirender lewat portal agar tidak terpotong overflow wrapper tabel.
 */
export function RowActionMenu({ actions, ariaLabel = 'Aksi' }: RowActionMenuProps) {
  const [open, setOpen] = useState(false);
  const [position, setPosition] = useState<{ top: number; left: number } | null>(null);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const menuRef = useRef<HTMLDivElement>(null);
  const focusFirstRef = useRef(false);

  const close = useCallback(() => {
    setOpen(false);
    setPosition(null);
  }, []);

  const updatePosition = useCallback(() => {
    const trigger = triggerRef.current;
    const menu = menuRef.current;
    if (!trigger || !menu) return;

    const rect = trigger.getBoundingClientRect();
    const menuRect = menu.getBoundingClientRect();
    const gap = 6;
    const margin = 8;

    let top = rect.bottom + gap;
    if (top + menuRect.height > window.innerHeight - margin) {
      top = Math.max(margin, rect.top - gap - menuRect.height);
    }

    let left = rect.right - menuRect.width;
    if (left < margin) left = margin;
    if (left + menuRect.width > window.innerWidth - margin) {
      left = Math.max(margin, window.innerWidth - margin - menuRect.width);
    }

    setPosition({ top, left });
  }, []);

  useLayoutEffect(() => {
    if (!open) return;
    updatePosition();
    if (focusFirstRef.current) {
      focusFirstRef.current = false;
      menuRef.current?.querySelector<HTMLButtonElement>('[role="menuitem"]:not(:disabled)')?.focus();
    }
  }, [open, updatePosition]);

  useEffect(() => {
    if (!open) return;

    const handlePointerDown = (event: PointerEvent) => {
      const target = event.target as Node;
      if (triggerRef.current?.contains(target) || menuRef.current?.contains(target)) return;
      close();
    };

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        close();
        triggerRef.current?.focus();
      }
    };

    window.addEventListener('pointerdown', handlePointerDown, true);
    window.addEventListener('keydown', handleKeyDown);
    window.addEventListener('resize', close);
    window.addEventListener('scroll', close, true);

    return () => {
      window.removeEventListener('pointerdown', handlePointerDown, true);
      window.removeEventListener('keydown', handleKeyDown);
      window.removeEventListener('resize', close);
      window.removeEventListener('scroll', close, true);
    };
  }, [open, close]);

  const handleTriggerClick = (event: ReactMouseEvent<HTMLButtonElement>) => {
    if (open) {
      close();
      return;
    }
    if (event.detail === 0) focusFirstRef.current = true;
    setOpen(true);
  };

  const handleTriggerKeyDown = (event: ReactKeyboardEvent<HTMLButtonElement>) => {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      focusFirstRef.current = true;
      setOpen(true);
    }
  };

  const handleMenuKeyDown = (event: ReactKeyboardEvent<HTMLDivElement>) => {
    if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
    const items = Array.from(
      menuRef.current?.querySelectorAll<HTMLButtonElement>('[role="menuitem"]:not(:disabled)') ?? [],
    );
    if (items.length === 0) return;
    event.preventDefault();
    const current = items.indexOf(document.activeElement as HTMLButtonElement);
    const nextIndex =
      event.key === 'ArrowDown'
        ? (current + 1) % items.length
        : (current - 1 + items.length) % items.length;
    items[nextIndex]?.focus();
  };

  if (actions.length === 0) return null;

  return (
    <>
      <div className="row-actions row-actions-desktop">
        {actions.map((action) => {
          const iconOnly = action.iconOnly === true;
          const buttonLabel = iconOnly ? action.ariaLabel ?? action.label : action.ariaLabel;
          const buttonTitle = iconOnly ? action.title ?? action.label : action.title;
          const baseClass =
            action.className ??
            `btn btn-sm${action.tone === 'danger' ? ' btn-danger' : ''}${iconOnly ? ' btn-icon-only' : ''}`;
          return (
            <button
              key={action.key}
              type="button"
              className={iconOnly ? `${baseClass} row-action-icon` : baseClass}
              onClick={action.onClick}
              disabled={action.disabled}
              aria-label={buttonLabel}
              title={buttonTitle}
            >
              {iconOnly ? (
                action.icon
              ) : action.desktopContent !== undefined ? (
                action.desktopContent
              ) : (
                <>
                  {action.icon}
                  <span>{action.label}</span>
                </>
              )}
            </button>
          );
        })}
      </div>

      <div className="row-actions-mobile">
        <button
          ref={triggerRef}
          type="button"
          className="row-actions-trigger"
          aria-label={ariaLabel}
          aria-haspopup="menu"
          aria-expanded={open}
          onClick={handleTriggerClick}
          onKeyDown={handleTriggerKeyDown}
        >
          <DotsThreeVertical size={18} weight="bold" aria-hidden="true" />
        </button>
      </div>

      {open &&
        createPortal(
          <div
            ref={menuRef}
            className="row-actions-menu"
            role="menu"
            aria-label={ariaLabel}
            onKeyDown={handleMenuKeyDown}
            style={{
              top: position?.top ?? 0,
              left: position?.left ?? 0,
              visibility: position ? 'visible' : 'hidden',
            }}
          >
            {actions.map((action) => (
              <button
                key={action.key}
                type="button"
                role="menuitem"
                className={`row-actions-menu-item${action.tone === 'danger' ? ' is-danger' : ''}`}
                disabled={action.disabled}
                onClick={() => {
                  close();
                  action.onClick();
                }}
              >
                {action.icon ? (
                  <span className="row-actions-menu-icon" aria-hidden="true">
                    {action.icon}
                  </span>
                ) : null}
                <span>{action.label}</span>
              </button>
            ))}
          </div>,
          document.body,
        )}
    </>
  );
}
