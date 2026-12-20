import React, { useEffect, useId, useRef } from 'react';
import { X } from '@phosphor-icons/react';

interface NativeDialogProps {
  open: boolean;
  title: string;
  onClose: () => void;
  preventLightDismiss?: boolean;
  className?: string;
  children: React.ReactNode;
  footer?: React.ReactNode;
}

/**
 * Accessible native <dialog> wrapper using showModal() per Modern Web Guidance.
 * Avoids redundant role="dialog"/aria-modal and manual focus traps.
 */
export function NativeDialog({
  open,
  title,
  onClose,
  preventLightDismiss = false,
  className,
  children,
  footer,
}: NativeDialogProps) {
  const dialogRef = useRef<HTMLDialogElement>(null);
  const titleId = useId();

  useEffect(() => {
    const el = dialogRef.current;
    if (!el) return;
    if (open && !el.open) {
      el.showModal();
    } else if (!open && el.open) {
      el.close();
    }
  }, [open]);

  const handlePointerDown = (e: React.PointerEvent<HTMLDialogElement>) => {
    if (preventLightDismiss || !dialogRef.current) return;
    const dialog = dialogRef.current;
    const target = e.target as Node | null;
    // Klik pada elemen di dalam dialog (termasuk popover kalender yang secara
    // visual bisa melewati batas dialog) bukan klik backdrop.
    if (target && dialog.contains(target) && target !== dialog) return;
    const r = dialog.getBoundingClientRect();
    const outside =
      e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    if (outside) {
      onClose();
    }
  };

  return (
    <dialog
      ref={dialogRef}
      className={className ? `app-dialog ${className}` : 'app-dialog'}
      aria-labelledby={titleId}
      {...({ closedby: preventLightDismiss ? 'none' : 'any' } as Record<string, string>)}
      onCancel={(e) => {
        if (preventLightDismiss) {
          e.preventDefault();
          return;
        }
        e.preventDefault();
        onClose();
      }}
      onPointerDown={handlePointerDown}
    >
      <div className="dialog-header">
        <h2 id={titleId} className="dialog-title">
          {title}
        </h2>
        {!preventLightDismiss && (
          <button
            type="button"
            className="btn btn-sm"
            aria-label="Tutup dialog"
            onClick={onClose}
          >
            <X size={18} className="icon-indigo" aria-hidden="true" />
          </button>
        )}
      </div>
      <div className="dialog-body">{children}</div>
      {footer && <div className="dialog-footer">{footer}</div>}
    </dialog>
  );
}
