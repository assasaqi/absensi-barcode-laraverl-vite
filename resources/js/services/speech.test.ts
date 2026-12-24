import { describe, expect, it } from 'vitest';
import { buildScanNotification, buildScanSpeechText } from './speech';
import type { ScanEvaluation } from '../types/attendance';

const baseResult: ScanEvaluation = {
  ok: true,
  httpStatus: 200,
  code: 'CHECK_IN_SUCCESS',
  tone: 'ok',
  headline: 'Presensi Masuk Berhasil',
  message: 'Kehadiran berhasil dicatat.',
};

describe('buildScanSpeechText', () => {
  it('menyusun kalimat presensi masuk siswa tanpa menyebut kelas', () => {
    expect(
      buildScanSpeechText({
        ...baseResult,
        entityName: 'Akmalul Amri',
        entityRoleLabel: 'Siswa · VII-A',
        entityType: 'student',
        scanTime: '07:15:00',
      }),
    ).toBe('Presensi masuk berhasil, Akmalul Amri.');
  });

  it('menyebut nama guru dan waktu tanpa jabatan', () => {
    expect(
      buildScanSpeechText({
        ...baseResult,
        code: 'CHECK_OUT_SUCCESS',
        headline: 'Presensi Pulang Berhasil',
        message: 'Absen pulang berhasil dicatat.',
        tone: 'info',
        entityName: 'Sari Dewi',
        entityRoleLabel: 'Guru Matematika',
        entityType: 'teacher',
        scanTime: '13:00:00',
      }),
    ).toBe('Presensi pulang berhasil, Sari Dewi.');
  });

  it('menggunakan redaksi khusus saat guru tidak memiliki jadwal mengajar', () => {
    expect(
      buildScanSpeechText({
        ...baseResult,
        ok: false,
        httpStatus: 422,
        code: 'NO_TEACHING_SCHEDULE',
        tone: 'warn',
        headline: 'Tidak Ada Jadwal Mengajar',
        message: 'Guru ini tidak memiliki jadwal mengajar hari ini. Presensi tidak dapat dicatat.',
        entityName: 'Akmalul Amri',
        entityRoleLabel: 'Guru Matematika',
        entityType: 'teacher',
        scanTime: '07:15:00',
      }),
    ).toBe(
      'Maaf, guru Akmalul Amri tidak ada jadwal mengajar hari ini. Presensi tidak dapat dicatat.',
    );
  });

  it('menampilkan kalimat lengkap dan ramah di kartu serta suara', () => {
    const notification = buildScanNotification({
      ...baseResult,
      ok: false,
      httpStatus: 422,
      code: 'NON_OPERATIONAL_DAY',
      tone: 'err',
      headline: 'Bukan Hari Madrasah',
      message: 'Presensi tidak dibuka hari ini.',
      entityName: 'Akmalul Amri',
      entityRoleLabel: 'Guru Pendidikan Pancasila',
      entityType: 'teacher',
      scanTime: '00:07:00',
    });

    expect(notification).toEqual({
      title: 'Maaf, hari ini bukan hari madrasah.',
      detail: 'Presensi tidak dibuka.',
      speech: 'Maaf, Akmalul Amri, hari ini bukan hari madrasah. Presensi tidak dibuka.',
    });
  });

  it('membacakan pesan tambahan saat pemindaian gagal', () => {
    expect(
      buildScanSpeechText({
        ...baseResult,
        ok: false,
        httpStatus: 404,
        code: 'INVALID_TOKEN',
        tone: 'err',
        headline: 'QR Tidak Dikenali',
        message: 'Kartu QR tidak terdaftar di data madrasah.',
      }),
    ).toBe('Maaf, QR tidak dikenali. Kartu QR tidak terdaftar di data madrasah.');
  });
});
