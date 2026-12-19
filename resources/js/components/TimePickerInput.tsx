import { useEffect, useState } from 'react';
import { pad2 } from '../services/date';

interface TimePickerInputProps {
  id?: string;
  value: string;
  onChange: (nextValue: string) => void;
  placeholder?: string;
  ariaLabel?: string;
  required?: boolean;
  disabled?: boolean;
  withSeconds?: boolean;
}

function hasSecondsValue(value: string): boolean {
  return /^\d{1,2}:\d{2}:\d{2}$/.test(value.trim());
}

function displayFromValue(value: string, includeSeconds: boolean): string {
  const match = /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/.exec(value.trim());
  if (!match) return '';

  const hour = match[1].padStart(2, '0');
  const base = `${hour}:${match[2]}`;

  return includeSeconds ? `${base}:${match[3] ?? '00'}` : base;
}

function formatDigits(digits: string, includeSeconds: boolean): string {
  if (digits.length <= 2) return digits;
  if (includeSeconds) {
    if (digits.length <= 4) return `${digits.slice(0, 2)}:${digits.slice(2)}`;
    return `${digits.slice(0, 2)}:${digits.slice(2, 4)}:${digits.slice(4, 6)}`;
  }
  return `${digits.slice(0, 2)}:${digits.slice(2, 4)}`;
}

function normalizeDigits(digits: string, includeSeconds: boolean): string | null {
  if (!digits) return '';
  if (digits.length <= 2) {
    const hour = Number(digits);
    if (hour > 23) return null;
    return includeSeconds ? `${pad2(hour)}:00:00` : `${pad2(hour)}:00`;
  }

  const padded = digits.padEnd(includeSeconds ? 6 : 4, '0');
  const HH = padded.slice(0, 2);
  const MM = padded.slice(2, 4);
  const SS = includeSeconds ? padded.slice(4, 6) : '00';

  if (Number(HH) > 23 || Number(MM) > 59 || Number(SS) > 59) return null;

  return includeSeconds ? `${HH}:${MM}:${SS}` : `${HH}:${MM}`;
}

/**
 * Input jam sederhana dengan format HH:MM (atau HH:MM:SS).
 * Pengguna mengetik angka dan pemisah titik dua ditambahkan otomatis.
 */
export function TimePickerInput({
  id,
  value,
  onChange,
  placeholder,
  ariaLabel,
  required = false,
  disabled = false,
  withSeconds = false,
}: TimePickerInputProps) {
  const includeSeconds = withSeconds || hasSecondsValue(value);
  const maxDigits = includeSeconds ? 6 : 4;

  const [draft, setDraft] = useState(() => displayFromValue(value, includeSeconds));
  const [focused, setFocused] = useState(false);

  useEffect(() => {
    if (!focused) {
      setDraft(displayFromValue(value, includeSeconds));
    }
  }, [value, includeSeconds, focused]);

  const handleChange = (rawValue: string) => {
    const digits = rawValue.replace(/\D/g, '').slice(0, maxDigits);
    setDraft(formatDigits(digits, includeSeconds));

    if (!digits) {
      onChange('');
      return;
    }

    if (digits.length === maxDigits) {
      const normalized = normalizeDigits(digits, includeSeconds);
      if (normalized !== null) {
        onChange(normalized);
      }
    }
  };

  const handleBlur = () => {
    setFocused(false);

    const digits = draft.replace(/\D/g, '').slice(0, maxDigits);
    const normalized = normalizeDigits(digits, includeSeconds);

    if (normalized === null) {
      setDraft(displayFromValue(value, includeSeconds));
      return;
    }

    setDraft(normalized);
    if (normalized !== value) {
      onChange(normalized);
    }
  };

  return (
    <input
      id={id}
      type="text"
      className="control-input num time-input"
      value={draft}
      onChange={(event) => handleChange(event.target.value)}
      onFocus={() => setFocused(true)}
      onBlur={handleBlur}
      placeholder={placeholder ?? (includeSeconds ? '00:00:00' : '00:00')}
      aria-label={ariaLabel}
      inputMode="numeric"
      autoComplete="off"
      spellCheck={false}
      maxLength={includeSeconds ? 8 : 5}
      required={required}
      disabled={disabled}
    />
  );
}
