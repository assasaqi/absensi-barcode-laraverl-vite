import type { CSSProperties } from 'react';

/**
 * Warna chip unik per guru. Hue disebar dengan sudut emas (golden angle)
 * di seluruh spektrum warna, dengan latar pastel, border berwarna, dan
 * teks gelap yang tetap kontras. Seed yang sama menghasilkan warna sama.
 */
export function teacherToneStyle(seed: number): CSSProperties {
  const hue = Math.round((seed * 137.508 + 205) % 360);
  return {
    '--chip-bg': `hsl(${hue} 80% 92%)`,
    '--chip-border': `hsl(${hue} 52% 66%)`,
    '--chip-fg': `hsl(${hue} 58% 21%)`,
  } as CSSProperties;
}
