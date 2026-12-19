import { describe, expect, it } from 'vitest';
import { resolveMapelFromTeacherPosition } from './teacherMapel';

describe('resolveMapelFromTeacherPosition', () => {
  it('maps subject teacher positions to the matching mapel', () => {
    expect(resolveMapelFromTeacherPosition('Guru Matematika')).toBe('Matematika');
    expect(resolveMapelFromTeacherPosition('Guru Bimbingan dan Konseling (BK)')).toBe(
      'Bimbingan dan Konseling (BK)',
    );
    expect(resolveMapelFromTeacherPosition('Guru Koding dan Kecerdasan Artifisial')).toBe(
      'Koding dan Kecerdasan Artifisial',
    );
    expect(resolveMapelFromTeacherPosition("Guru Al-Qur'an Hadis")).toBe("Al-Qur'an Hadis");
  });

  it('handles aliases, casing, extra spaces, and inactive suffix', () => {
    expect(resolveMapelFromTeacherPosition('Guru IPA')).toBe('Ilmu Pengetahuan Alam (IPA)');
    expect(resolveMapelFromTeacherPosition('guru   bahasa inggris (Nonaktif)')).toBe('Bahasa Inggris');
    expect(resolveMapelFromTeacherPosition('Guru BK')).toBe('Bimbingan dan Konseling (BK)');
    expect(resolveMapelFromTeacherPosition('Guru SKI')).toBe('Sejarah Kebudayaan Islam (SKI)');
  });

  it('returns an empty string for structural or generic positions', () => {
    expect(resolveMapelFromTeacherPosition('Kepala Madrasah')).toBe('');
    expect(resolveMapelFromTeacherPosition('Wakil Kepala Madrasah')).toBe('');
    expect(resolveMapelFromTeacherPosition('Guru Mata Pelajaran')).toBe('');
    expect(resolveMapelFromTeacherPosition('Guru')).toBe('');
    expect(resolveMapelFromTeacherPosition('')).toBe('');
    expect(resolveMapelFromTeacherPosition(null)).toBe('');
  });
});
