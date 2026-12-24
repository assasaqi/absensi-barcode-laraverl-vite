import { DeviceMobileSlash } from '@phosphor-icons/react';

export function UnsupportedViewportNotice() {
  return (
    <div
      className="viewport-unsupported-overlay no-print"
      role="alert"
      aria-label="Ukuran layar di bawah 320px tidak didukung"
      title="Ukuran layar di bawah 320px tidak didukung"
    >
      <div className="viewport-unsupported-icon" aria-hidden="true">
        <DeviceMobileSlash size={40} weight="duotone" />
      </div>
    </div>
  );
}
