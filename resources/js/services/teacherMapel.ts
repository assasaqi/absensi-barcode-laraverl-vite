export interface MapelGroup {
  label: string;
  options: readonly string[];
}

export const MAPEL_GROUPS: readonly MapelGroup[] = [
  {
    label: 'Mapel PAI & Bahasa Arab',
    options: [
      "Al-Qur'an Hadis",
      'Akidah Akhlak',
      'Fikih',
      'Sejarah Kebudayaan Islam (SKI)',
      'Bahasa Arab',
    ],
  },
  {
    label: 'Mapel Umum & Pilihan',
    options: [
      'Pendidikan Pancasila',
      'Bahasa Indonesia',
      'Matematika',
      'Ilmu Pengetahuan Alam (IPA)',
      'Ilmu Pengetahuan Sosial (IPS)',
      'Bahasa Inggris',
      'Pendidikan Jasmani, Olahraga, dan Kesehatan (PJOK)',
      'Informatika',
      'Koding dan Kecerdasan Artifisial',
      'Seni Budaya',
      'Prakarya',
      'Muatan Lokal',
      'Bimbingan dan Konseling (BK)',
    ],
  },
];

export const MAPEL_OPTIONS: readonly string[] = MAPEL_GROUPS.flatMap((group) => group.options);

export const MAPEL_SET = new Set<string>(MAPEL_OPTIONS);

const MAPEL_ALIASES: Record<string, string> = {
  ipa: 'Ilmu Pengetahuan Alam (IPA)',
  ips: 'Ilmu Pengetahuan Sosial (IPS)',
  pjok: 'Pendidikan Jasmani, Olahraga, dan Kesehatan (PJOK)',
  bk: 'Bimbingan dan Konseling (BK)',
  ski: 'Sejarah Kebudayaan Islam (SKI)',
  'al-quran hadis': "Al-Qur'an Hadis",
};

/**
 * Tentukan mata pelajaran otomatis dari jabatan guru di Data Guru.
 * Contoh: "Guru Matematika" -> "Matematika", "Guru BK" -> "Bimbingan dan Konseling (BK)".
 * Jabatan struktural/umum yang tidak menyebut mapel menghasilkan string kosong.
 */
export function resolveMapelFromTeacherPosition(position: string | null | undefined): string {
  const normalized = (position ?? '')
    .replace(/\s*\(\s*nonaktif\s*\)\s*$/i, '')
    .trim()
    .replace(/\s+/g, ' ')
    .replace(/^guru\s+/i, '')
    .trim()
    .toLowerCase();

  if (!normalized) return '';

  const direct = MAPEL_OPTIONS.find((mapel) => mapel.toLowerCase() === normalized);
  if (direct) return direct;

  return MAPEL_ALIASES[normalized] ?? '';
}
