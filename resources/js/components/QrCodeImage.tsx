import { useEffect, useState } from 'react';

export function QrCodeImage({ value, size = 120, label }: { value: string; size?: number; label: string }) {
  const [dataUrl, setDataUrl] = useState<string>('');

  useEffect(() => {
    let active = true;
    import('qrcode')
      .then(({ default: QRCode }) =>
        QRCode.toDataURL(value, { width: size, margin: 1, errorCorrectionLevel: 'M' }),
      )
      .then((url) => {
        if (active) setDataUrl(url);
      })
      .catch(() => {});
    return () => {
      active = false;
    };
  }, [value, size]);

  if (!dataUrl) {
    return (
      <div
        style={{ width: size, height: size, background: 'var(--bg-subtle)' }}
        aria-label={`Memuat QR ${label}`}
      />
    );
  }

  return <img src={dataUrl} alt={`QR Code ${label}`} width={size} height={size} />;
}
