import type { ScanEvaluation } from '../types/attendance';

let speakTimer: number | null = null;

export interface ScanNotification {
  title: string;
  detail: string;
  speech: string;
}

function getSynth(): SpeechSynthesis | null {
  if (typeof window === 'undefined' || !('speechSynthesis' in window)) return null;
  return window.speechSynthesis;
}

const FEMALE_VOICE_HINTS = [
  'gadis',
  'damayanti',
  'siti',
  'dewi',
  'indah',
  'ratih',
  'google bahasa indonesia',
  'female',
  'wanita',
  'perempuan',
];

const MALE_VOICE_HINTS = ['andika', 'ardi', 'arif', 'male', 'pria', 'laki'];

function scoreIndonesianVoice(voice: SpeechSynthesisVoice): number {
  const label = `${voice.name} ${voice.voiceURI}`.toLowerCase();
  let score = 0;

  if (voice.lang?.toLowerCase() === 'id-id') score += 20;
  if (FEMALE_VOICE_HINTS.some((hint) => label.includes(hint))) score += 40;
  if (MALE_VOICE_HINTS.some((hint) => label.includes(hint))) score -= 120;
  if (label.includes('natural') || label.includes('neural')) score += 25;
  if (voice.localService) score += 5;

  return score;
}

function pickIndonesianVoice(synth: SpeechSynthesis): SpeechSynthesisVoice | null {
  let voices: SpeechSynthesisVoice[] = [];
  try {
    voices = synth.getVoices();
  } catch {
    return null;
  }

  const indonesianVoices = voices.filter((voice) => voice.lang?.toLowerCase().startsWith('id'));
  if (indonesianVoices.length === 0) return null;

  return indonesianVoices.reduce((best, current) =>
    scoreIndonesianVoice(current) > scoreIndonesianVoice(best) ? current : best,
  );
}

/** Pancing browser memuat daftar suara lebih awal agar suara pilihan siap dipakai. */
export function primeScanSpeech(): void {
  const synth = getSynth();
  if (!synth) return;
  try {
    synth.getVoices();
  } catch {
    // Abaikan bila browser tidak mendukung daftar suara.
  }
}

function ensurePeriod(sentence: string): string {
  const trimmed = sentence.trim();
  if (!trimmed) return '';
  return /[.!?]$/.test(trimmed) ? trimmed : `${trimmed}.`;
}

function toSentenceCase(value: string): string {
  const words = value.trim().split(/\s+/).filter(Boolean);
  if (words.length === 0) return '';

  return words
    .map((word, index) => {
      if (/^[A-Z]{2,}$/.test(word)) return word;
      const lower = word.toLocaleLowerCase('id-ID');
      if (index !== 0) return lower;
      return lower.charAt(0).toLocaleUpperCase('id-ID') + lower.slice(1);
    })
    .join(' ');
}

function friendlyContent(result: ScanEvaluation): { title: string; detail: string } {
  const message = result.message?.trim() ?? '';

  switch (result.code) {
    case 'CHECK_IN_SUCCESS':
      return {
        title:
          result.status === 'terlambat' || result.tone === 'warn'
            ? 'Presensi masuk terlambat'
            : 'Presensi masuk berhasil',
        detail: '',
      };
    case 'CHECK_OUT_SUCCESS':
      return { title: 'Presensi pulang berhasil', detail: '' };
    case 'INVALID_TOKEN':
      return {
        title: 'Maaf, QR tidak dikenali.',
        detail: 'Kartu QR tidak terdaftar di data madrasah.',
      };
    case 'INACTIVE_ENTITY':
      return {
        title: 'Maaf, akun ini nonaktif.',
        detail: 'Hubungi admin madrasah untuk bantuan.',
      };
    case 'HOLIDAY': {
      const holidayName = message
        .match(/^(?:Madrasah|Sekolah) libur:\s*(.+?)\.?$/i)?.[1]
        ?.replace(/\.$/, '')
        .trim();
      return {
        title: holidayName
          ? `Maaf, hari ini madrasah libur karena ${holidayName}.`
          : 'Maaf, hari ini madrasah libur.',
        detail: 'Presensi tidak dibuka.',
      };
    }
    case 'NON_OPERATIONAL_DAY':
      return {
        title: 'Maaf, hari ini bukan hari madrasah.',
        detail: 'Presensi tidak dibuka.',
      };
    case 'RULE_NOT_FOUND':
      return {
        title: 'Maaf, jam presensi belum diatur.',
        detail: 'Hubungi admin madrasah untuk bantuan.',
      };
    case 'NO_TEACHING_SCHEDULE':
      return {
        title: 'Maaf, guru tidak ada jadwal mengajar hari ini.',
        detail: 'Presensi tidak dapat dicatat.',
      };
    case 'STATUS_CONFLICT': {
      const recorded = result.headline
        .match(/^Sudah Tercatat\s+(.+)$/i)?.[1]
        ?.trim()
        .toLowerCase();
      return {
        title: recorded
          ? `Maaf, kehadiran hari ini sudah tercatat ${recorded}.`
          : 'Maaf, kehadiran hari ini sudah tercatat.',
        detail: 'Hubungi admin untuk mengubahnya.',
      };
    }
    case 'BEFORE_CHECKIN_TIME':
      return {
        title: 'Maaf, belum waktunya absen masuk.',
        detail: message || 'Absen masuk belum dibuka.',
      };
    case 'CUTOFF_EXCEEDED':
      return {
        title: 'Maaf, batas waktu absen masuk sudah lewat.',
        detail: message || 'Absen masuk sudah ditutup.',
      };
    case 'COOLDOWN_ACTIVE':
      return {
        title: 'Maaf, tunggu sebentar.',
        detail: message || 'QR baru saja dipindai.',
      };
    case 'ALREADY_CHECKED_OUT':
      return {
        title: 'Maaf, sudah absen pulang.',
        detail: message || 'Absen pulang sudah tercatat.',
      };
    case 'BEFORE_CHECKOUT_TIME':
      return {
        title: 'Maaf, belum waktunya absen pulang.',
        detail: message || 'Absen pulang belum dibuka.',
      };
    case 'HTTP_419':
      return {
        title: 'Maaf, sesi keamanan sudah berakhir.',
        detail: 'Muat ulang halaman lalu coba pindai ulang.',
      };
    case 'HTTP_401':
      return {
        title: 'Maaf, sesi login sudah berakhir.',
        detail: 'Muat ulang halaman lalu login kembali.',
      };
    case 'NETWORK_ERROR':
      return {
        title: 'Maaf, gagal menghubungi server.',
        detail: 'Periksa koneksi jaringan lalu coba pindai ulang.',
      };
    default: {
      if (result.ok) {
        return { title: toSentenceCase(result.headline), detail: '' };
      }
      const headline = toSentenceCase(result.headline) || 'Terjadi kesalahan';
      return {
        title: /^maaf\b/i.test(headline) ? headline : `Maaf, ${headline.charAt(0).toLowerCase()}${headline.slice(1)}`,
        detail: message,
      };
    }
  }
}

function withNameInserted(title: string, name: string): string {
  if (!name) return title;
  if (title.startsWith('Maaf, ')) {
    return ensurePeriod(`Maaf, ${name}, ${title.slice('Maaf, '.length)}`);
  }
  return ensurePeriod(`${title.replace(/[.!?]$/, '')}, ${name}`);
}

/** Konten notifikasi hasil scan untuk kartu di layar sekaligus ucapan suara. */
export function buildScanNotification(result: ScanEvaluation): ScanNotification {
  const content = friendlyContent(result);
  const title = ensurePeriod(content.title);
  const detail = content.detail ? ensurePeriod(content.detail) : '';
  const name = result.entityName?.trim() ?? '';

  let speech = '';

  if (result.code === 'NO_TEACHING_SCHEDULE') {
    speech = name
      ? `Maaf, guru ${name} tidak ada jadwal mengajar hari ini. Presensi tidak dapat dicatat.`
      : 'Maaf, guru tidak ada jadwal mengajar hari ini. Presensi tidak dapat dicatat.';
  } else if (result.ok) {
    const titleWithoutPeriod = title.replace(/[.!?]$/, '');
    speech = ensurePeriod([titleWithoutPeriod, name].filter(Boolean).join(', '));
  } else {
    const spokenTitle = withNameInserted(title, name);
    speech = [spokenTitle, detail].filter(Boolean).join(' ');
  }

  return { title, detail, speech };
}

/** Susun kalimat ucapan dari hasil pemindaian QR (tanpa kelas/jabatan). */
export function buildScanSpeechText(result: ScanEvaluation): string {
  return buildScanNotification(result).speech;
}

/** Hentikan ucapan yang sedang berjalan atau antre. */
export function stopScanSpeech(): void {
  if (typeof window !== 'undefined' && speakTimer !== null) {
    window.clearTimeout(speakTimer);
    speakTimer = null;
  }

  const synth = getSynth();
  if (!synth) return;
  try {
    synth.cancel();
  } catch {
    // Abaikan bila browser menolak penghentian audio.
  }
}

/** Bacakan hasil pemindaian QR dengan suara Bahasa Indonesia. */
export function speakScanFeedback(result: ScanEvaluation, muted: boolean): void {
  if (muted) {
    stopScanSpeech();
    return;
  }

  const synth = getSynth();
  if (!synth) return;

  const text = buildScanSpeechText(result);
  if (!text) return;

  stopScanSpeech();

  // Beri jeda singkat agar beep notifikasi selesai terlebih dahulu.
  speakTimer = window.setTimeout(() => {
    speakTimer = null;
    try {
      if (synth.paused) synth.resume();

      const utterance = new SpeechSynthesisUtterance(text);
      utterance.lang = 'id-ID';
      utterance.rate = 0.95;
      utterance.pitch = 1.04;
      utterance.volume = 1;

      const voice = pickIndonesianVoice(synth);
      if (voice) {
        utterance.voice = voice;
        utterance.lang = voice.lang;
      }

      synth.speak(utterance);
    } catch {
      // Abaikan bila browser/device tidak mendukung text-to-speech.
    }
  }, 320);
}
