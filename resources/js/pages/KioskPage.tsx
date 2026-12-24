import { Head, router, usePage } from '@inertiajs/react';
import {
  ArrowsClockwise,
  Camera,
  CameraRotate,
  CheckCircle,
  Clock,
  Info,
  LockKey,
  MapPin,
  QrCode,
  SpeakerHigh,
  SpeakerSlash,
  WarningCircle,
  WifiHigh,
  WifiSlash,
} from '@phosphor-icons/react';
import { FormEvent, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useKioskShell } from '../components/AuthenticatedLayout';
import { NativeDialog } from '../components/NativeDialog';
import { StatusTag } from '../components/StatusTag';
import { usePicketLocation } from '../services/geolocation';
import { getJsonConditional, HttpStatusError, postJson } from '../services/http';
import { playScanSound } from '../services/sound';
import {
  buildScanNotification,
  primeScanSpeech,
  speakScanFeedback,
  stopScanSpeech,
} from '../services/speech';
import {
  AttendanceRecord,
  Classroom,
  ScanEvaluation,
  SharedPageProps,
  Student,
  Teacher,
} from '../types/attendance';

interface KioskProps extends SharedPageProps {
  today: string;
  teachers: Teacher[];
  classes: Classroom[];
  students: Student[];
  todayAttendances: AttendanceRecord[];
}

interface WakeLockSentinelLike {
  release: () => Promise<void>;
}

export default function KioskPage() {
  const { props } = usePage<KioskProps>();
  const { auth, schoolSetting, teachers, classes, students, todayAttendances: initialAttendances } = props;
  const isPiket = auth.user?.role === 'piket';
  const locationRestrictionActive = isPiket && Boolean(schoolSetting?.piketLocationEnabled);
  const picketLocation = usePicketLocation({
    enabled: locationRestrictionActive,
    locationConfigured: schoolSetting?.locationConfigured,
    radiusMeters: schoolSetting?.locationRadiusMeters,
  });
  const locationBlocked = locationRestrictionActive && picketLocation.status !== 'ready';

  const [todayAttendances, setTodayAttendances] = useState<AttendanceRecord[]>(initialAttendances);
  const [tokenInput, setTokenInput] = useState('');
  const [scanResult, setScanResult] = useState<ScanEvaluation | null>(null);
  const [scanning, setScanning] = useState(false);
  const [cameraActive, setCameraActive] = useState(false);
  const [cameraReady, setCameraReady] = useState(false);
  const [facingMode, setFacingMode] = useState<'environment' | 'user'>('environment');
  const [cameraError, setCameraError] = useState<string | null>(null);
  const [muted, setMuted] = useState(false);
  const [isOnline, setIsOnline] = useState(() => (typeof navigator !== 'undefined' ? navigator.onLine : true));
  const { kioskLocked, setKioskLocked, registerUnlockHandler, topbarAccessorySlot } = useKioskShell();
  const [unlockOpen, setUnlockOpen] = useState(false);
  const [unlockCredential, setUnlockCredential] = useState('');
  const [unlockError, setUnlockError] = useState<string | null>(null);
  const [verifyingUnlock, setVerifyingUnlock] = useState(false);
  const [clockText, setClockText] = useState(() =>
    new Date().toLocaleTimeString('id-ID', {
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hour12: false,
    }),
  );

  const scannerRef = useRef<{ stop: () => Promise<void>; clear: () => void } | null>(null);
  const scanningRef = useRef(false);
  const mutedRef = useRef(false);
  const lastDecodedRef = useRef<{ token: string; at: number }>({ token: '', at: 0 });
  const feedbackTimerRef = useRef<number | null>(null);
  const wakeLockRef = useRef<WakeLockSentinelLike | null>(null);
  const wedgeBufferRef = useRef<{ text: string; lastKeyAt: number }>({ text: '', lastKeyAt: 0 });
  const etagRef = useRef<string | null>(null);
  const pollInFlightRef = useRef(false);
  const refreshQueuedRef = useRef(false);

  useEffect(() => {
    setTodayAttendances(initialAttendances);
  }, [initialAttendances]);

  useEffect(() => {
    mutedRef.current = muted;
    if (muted) stopScanSpeech();
  }, [muted]);

  useEffect(() => {
    primeScanSpeech();
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;
    const synth = window.speechSynthesis;
    const reloadVoices = () => primeScanSpeech();
    synth.addEventListener?.('voiceschanged', reloadVoices);
    return () => synth.removeEventListener?.('voiceschanged', reloadVoices);
  }, []);

  useEffect(() => {
    const onOnline = () => setIsOnline(true);
    const onOffline = () => setIsOnline(false);
    window.addEventListener('online', onOnline);
    window.addEventListener('offline', onOffline);
    return () => {
      window.removeEventListener('online', onOnline);
      window.removeEventListener('offline', onOffline);
    };
  }, []);

  useEffect(() => {
    registerUnlockHandler(() => setUnlockOpen(true));
    return () => {
      registerUnlockHandler(null);
      setKioskLocked(false);
      if (feedbackTimerRef.current) {
        window.clearTimeout(feedbackTimerRef.current);
      }
      stopScanSpeech();
      if (wakeLockRef.current) {
        void wakeLockRef.current.release().catch(() => undefined);
        wakeLockRef.current = null;
      }
    };
  }, [registerUnlockHandler, setKioskLocked]);

  // Keep screen awake via Screen Wake Lock API while Kiosk Mode is locked
  useEffect(() => {
    const requestWakeLock = async () => {
      const nav = navigator as Navigator & {
        wakeLock?: { request: (type: 'screen') => Promise<WakeLockSentinelLike> };
      };
      if (!kioskLocked || !nav.wakeLock) return;
      try {
        wakeLockRef.current = await nav.wakeLock.request('screen');
      } catch {
        // Ignore if browser/OS rejects Wake Lock (e.g. non-HTTPS or low battery)
      }
    };

    const releaseWakeLock = () => {
      if (wakeLockRef.current) {
        void wakeLockRef.current.release().catch(() => undefined);
        wakeLockRef.current = null;
      }
    };

    if (kioskLocked) {
      void requestWakeLock();
    } else {
      releaseWakeLock();
    }

    const handleVisibility = () => {
      if (document.visibilityState === 'visible' && kioskLocked) {
        void requestWakeLock();
      }
    };

    document.addEventListener('visibilitychange', handleVisibility);
    return () => {
      document.removeEventListener('visibilitychange', handleVisibility);
      releaseWakeLock();
    };
  }, [kioskLocked]);

  useEffect(() => {
    const timer = window.setInterval(() => {
      setClockText(
        new Date().toLocaleTimeString('id-ID', {
          hour: '2-digit',
          minute: '2-digit',
          second: '2-digit',
          hour12: false,
        }),
      );
    }, 1000);
    return () => window.clearInterval(timer);
  }, []);

  const refreshToday = useCallback(async (force = false) => {
    if (
      !force &&
      (document.visibilityState === 'hidden' ||
        (typeof navigator !== 'undefined' && !navigator.onLine))
    ) {
      return;
    }

    if (pollInFlightRef.current) {
      refreshQueuedRef.current = true;
      return;
    }

    pollInFlightRef.current = true;
    try {
      do {
        refreshQueuedRef.current = false;
        try {
          const result = await getJsonConditional<{ attendances: AttendanceRecord[] }>(
            '/api/attendance/today',
            etagRef.current,
          );
          if (result.status === 200) {
            etagRef.current = result.etag;
            if (result.data) {
              setTodayAttendances(result.data.attendances);
            }
          }
        } catch {
          // silent polling fallback
          break;
        }
      } while (refreshQueuedRef.current);
    } finally {
      pollInFlightRef.current = false;
    }
  }, []);

  useEffect(() => {
    const poll = () => {
      if (document.visibilityState !== 'visible') return;
      void refreshToday();
    };
    const resume = () => {
      if (
        document.visibilityState === 'visible' &&
        (typeof navigator === 'undefined' || navigator.onLine)
      ) {
        void refreshToday(true);
      }
    };

    const interval = window.setInterval(poll, 15000);
    document.addEventListener('visibilitychange', resume);
    window.addEventListener('online', resume);
    return () => {
      window.clearInterval(interval);
      document.removeEventListener('visibilitychange', resume);
      window.removeEventListener('online', resume);
    };
  }, [refreshToday]);

  const scheduleFeedbackClear = useCallback(() => {
    if (feedbackTimerRef.current) {
      window.clearTimeout(feedbackTimerRef.current);
    }
    feedbackTimerRef.current = window.setTimeout(() => {
      setScanResult(null);
    }, 4000);
  }, []);

  const submitQrToken = useCallback(
    async (rawToken: string) => {
      const cleaned = rawToken.trim();
      if (!cleaned || scanningRef.current) return;

      if (locationRestrictionActive && (picketLocation.status !== 'ready' || !picketLocation.coords)) {
        const failure: ScanEvaluation = {
          ok: false,
          httpStatus: 422,
          code: picketLocation.status === 'out_of_range' ? 'LOCATION_OUT_OF_RANGE' : 'LOCATION_REQUIRED',
          tone: 'err',
          headline:
            picketLocation.status === 'out_of_range'
              ? 'Lokasi Di Luar Area Madrasah'
              : picketLocation.status === 'not_configured'
                ? 'Lokasi Madrasah Belum Diatur'
                : 'Lokasi GPS Diperlukan',
          message:
            picketLocation.errorMessage ??
            'Pastikan lokasi GPS aktif dan berada di area madrasah sebelum memindai QR.',
        };
        setScanResult(failure);
        scheduleFeedbackClear();
        playScanSound('err', mutedRef.current);
        speakScanFeedback(failure, mutedRef.current);
        return;
      }

      scanningRef.current = true;
      setScanning(true);

      try {
        const payload: { qr_token: string; latitude?: number; longitude?: number } = {
          qr_token: cleaned,
        };
        if (locationRestrictionActive && picketLocation.coords) {
          payload.latitude = picketLocation.coords.latitude;
          payload.longitude = picketLocation.coords.longitude;
        }
        const result = await postJson<ScanEvaluation>('/api/attendance/scan', payload);
        setScanResult(result);
        scheduleFeedbackClear();
        playScanSound(
          result.tone === 'err' ? 'err' : result.tone === 'warn' ? 'warn' : 'ok',
          mutedRef.current,
        );
        speakScanFeedback(result, mutedRef.current);
        await refreshToday(true);
        if (result.ok) {
          router.flushAll();
        }
      } catch (err) {
        const isHttp = err instanceof HttpStatusError;
        const failure: ScanEvaluation = {
          ok: false,
          httpStatus: isHttp ? err.status : 500,
          code: isHttp ? `HTTP_${err.status}` : 'NETWORK_ERROR',
          tone: 'err',
          headline:
            isHttp && err.status === 419
              ? 'Sesi Keamanan Kedaluwarsa'
              : isHttp && err.status === 401
                ? 'Sesi Login Berakhir'
                : 'Gagal Menghubungi Server',
          message: isHttp
            ? err.message
            : 'Periksa koneksi jaringan Anda lalu coba pindai ulang.',
        };
        setScanResult(failure);
        scheduleFeedbackClear();
        playScanSound('err', mutedRef.current);
        speakScanFeedback(failure, mutedRef.current);
      } finally {
        scanningRef.current = false;
        setScanning(false);
        setTokenInput('');
      }
    },
    [
      locationRestrictionActive,
      picketLocation.coords,
      picketLocation.errorMessage,
      picketLocation.status,
      refreshToday,
      scheduleFeedbackClear,
    ],
  );

  const submitQrTokenRef = useRef(submitQrToken);
  useEffect(() => {
    submitQrTokenRef.current = submitQrToken;
  }, [submitQrToken]);

  // Camera lifecycle ONLY depends on [cameraActive, facingMode] — never restarts on scan or mute toggle
  useEffect(() => {
    if (!cameraActive) {
      return;
    }

    let cancelled = false;
    setCameraError(null);
    setCameraReady(false);

    import('html5-qrcode').then(async ({ Html5Qrcode }) => {
      if (cancelled) return;
      try {
        const instance = new Html5Qrcode('kiosk-qr-reader');
        scannerRef.current = instance;
        await instance.start(
          { facingMode },
          { fps: 10 },
          (decodedText) => {
            const cleaned = decodedText.trim();
            const now = Date.now();
            if (
              !cleaned ||
              scanningRef.current ||
              (lastDecodedRef.current.token === cleaned && now - lastDecodedRef.current.at < 2000)
            ) {
              return;
            }
            lastDecodedRef.current = { token: cleaned, at: now };
            void submitQrTokenRef.current(cleaned);
          },
          () => {
            // ignore frame decode misses
          },
        );
        if (!cancelled) {
          setCameraReady(true);
        }
      } catch {
        if (!cancelled) {
          setCameraError('Kamera tidak tersedia atau izin kamera ditolak. Gunakan input USB Scanner / manual.');
          setCameraActive(false);
        }
      }
    });

    return () => {
      cancelled = true;
      const active = scannerRef.current;
      scannerRef.current = null;
      if (active) {
        active
          .stop()
          .then(() => active.clear())
          .catch(() => undefined);
      }
    };
  }, [cameraActive, facingMode]);

  // Global USB / Bluetooth Keyboard Wedge capture when unlock modal is closed
  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if (unlockOpen) return;
      const target = e.target as HTMLElement | null;
      if (
        target &&
        (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable)
      ) {
        return;
      }
      if (e.ctrlKey || e.metaKey || e.altKey) return;

      const now = Date.now();
      if (now - wedgeBufferRef.current.lastKeyAt > 250) {
        wedgeBufferRef.current.text = '';
      }

      if (e.key === 'Enter' || e.key === 'Tab') {
        const buffered = wedgeBufferRef.current.text.trim();
        wedgeBufferRef.current.text = '';
        if (buffered.length >= 6) {
          e.preventDefault();
          void submitQrTokenRef.current(buffered);
        }
        return;
      }

      if (e.key.length === 1) {
        wedgeBufferRef.current.text += e.key;
        wedgeBufferRef.current.lastKeyAt = now;
      }
    };

    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [unlockOpen]);

  const handleManualSubmit = (e: FormEvent) => {
    e.preventDefault();
    void submitQrToken(tokenInput);
  };

  const handleLockKiosk = async () => {
    setKioskLocked(true);
    try {
      if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
        await document.documentElement.requestFullscreen();
      }
    } catch {
      // Fullscreen may be blocked by user agent settings; UI lock still applies
    }
  };

  const handleVerifyUnlock = async (e: FormEvent) => {
    e.preventDefault();
    setVerifyingUnlock(true);
    setUnlockError(null);

    try {
      const res = await postJson<{ ok: boolean; message?: string }>('/kiosk/verify-exit', {
        credential: unlockCredential,
      });
      if (res.ok) {
        setKioskLocked(false);
        setUnlockOpen(false);
        setUnlockCredential('');
        if (document.fullscreenElement && document.exitFullscreen) {
          void document.exitFullscreen().catch(() => undefined);
        }
      } else {
        setUnlockError(res.message || 'PIN atau kata sandi tidak sesuai.');
      }
    } catch (err) {
      setUnlockError(
        err instanceof HttpStatusError ? err.message : 'Gagal memverifikasi kredensial.',
      );
    } finally {
      setVerifyingUnlock(false);
    }
  };

  const teacherMap = useMemo(() => new Map(teachers.map((t) => [t.id, t])), [teachers]);
  const studentMap = useMemo(() => new Map(students.map((s) => [s.id, s])), [students]);
  const classMap = useMemo(() => new Map(classes.map((c) => [c.id, c])), [classes]);

  const scanNotification = scanResult ? buildScanNotification(scanResult) : null;

  const renderFeedbackIcon = (tone: ScanEvaluation['tone']) => {
    if (tone === 'ok') return <CheckCircle size={28} weight="fill" aria-hidden="true" />;
    if (tone === 'warn') return <WarningCircle size={28} weight="fill" aria-hidden="true" />;
    if (tone === 'info') return <Info size={28} weight="fill" aria-hidden="true" />;
    return <WarningCircle size={28} weight="fill" aria-hidden="true" />;
  };

  return (
    <>
      <Head title="Pemindai QR" />

      {topbarAccessorySlot &&
        createPortal(
          <div className="kiosk-topbar-actions">
            <div className="status-tag kiosk-clock" data-tone="info" title={`Pukul ${clockText}`}>
              <Clock size={16} aria-hidden="true" />
              <span className="num">{clockText}</span>
            </div>

            <div
              className="status-tag status-tag-icon"
              data-tone={isOnline ? 'ok' : 'err'}
              role="status"
              aria-label={isOnline ? 'Terhubung ke server' : 'Tidak ada koneksi internet/LAN'}
              title={isOnline ? 'Terhubung ke server' : 'Tidak ada koneksi internet/LAN'}
            >
              {isOnline ? <WifiHigh size={16} aria-hidden="true" /> : <WifiSlash size={16} aria-hidden="true" />}
            </div>

            <button
              type="button"
              className="btn-icon"
              onClick={() => setMuted((m) => !m)}
              aria-label={muted ? 'Aktifkan suara' : 'Bisukan suara'}
              title={muted ? 'Suara dibisukan' : 'Suara aktif'}
            >
              {muted ? <SpeakerSlash size={18} className="icon-amber" /> : <SpeakerHigh size={18} className="icon-violet" />}
            </button>

            {!kioskLocked && (
              <button
                type="button"
                className="btn btn-tonal btn-icon-only"
                onClick={() => void handleLockKiosk()}
                aria-label="Kunci Pemindai QR"
                title="Kunci Pemindai QR"
              >
                <LockKey size={18} className="icon-amber" aria-hidden="true" />
              </button>
            )}
          </div>,
          topbarAccessorySlot,
        )}

      <div className="kiosk-stage">
        <div className="page-header">
          <div>
            <h1 className="page-title">Pemindai QR Presensi</h1>
          </div>
        </div>

        {!isOnline && (
          <div className="feedback-card" data-tone="err" role="alert">
            <WifiSlash size={20} weight="fill" aria-hidden="true" />
            <span>Koneksi jaringan terputus. Pemindaian tidak dapat disimpan sampai jaringan kembali pulih.</span>
          </div>
        )}

        {locationRestrictionActive && (
          <div
            className="feedback-card"
            data-tone={
              picketLocation.status === 'ready'
                ? 'ok'
                : picketLocation.status === 'checking'
                  ? 'info'
                  : 'err'
            }
            role={picketLocation.status === 'ready' || picketLocation.status === 'checking' ? 'status' : 'alert'}
            style={{ justifyContent: 'space-between', flexWrap: 'wrap', gap: '0.75rem' }}
          >
            <div style={{ display: 'flex', alignItems: 'center', gap: '0.625rem', flex: '1 1 240px' }}>
              <MapPin size={20} weight="fill" aria-hidden="true" />
              <span>
                {picketLocation.status === 'ready' &&
                  `Lokasi terverifikasi (${picketLocation.distanceMeters} m dari madrasah · batas ${schoolSetting?.locationRadiusMeters ?? 100} m).`}
                {picketLocation.status === 'checking' && 'Memverifikasi lokasi GPS perangkat...'}
                {(picketLocation.status === 'out_of_range' ||
                  picketLocation.status === 'error' ||
                  picketLocation.status === 'not_configured') &&
                  (picketLocation.errorMessage ?? 'Lokasi GPS belum memenuhi syarat area madrasah.')}
              </span>
            </div>
            {picketLocation.status !== 'not_configured' && (
              <button
                type="button"
                className="btn btn-sm"
                onClick={() => void picketLocation.refreshLocation()}
                disabled={picketLocation.status === 'checking'}
              >
                <ArrowsClockwise size={14} aria-hidden="true" />
                <span>{picketLocation.status === 'checking' ? 'Memeriksa...' : 'Cek Ulang Lokasi'}</span>
              </button>
            )}
          </div>
        )}

        <div className="kiosk-grid">
          <section className="kiosk-camera-card" aria-label="Kamera dan Pemindai">
            {cameraError && (
              <div className="feedback-card" data-tone="warn" role="alert">
                <WarningCircle size={20} weight="fill" aria-hidden="true" />
                <span>{cameraError}</span>
              </div>
            )}

            <div className={cameraActive ? `scanner-box is-camera-active${cameraReady ? ' is-camera-ready' : ''}` : 'scanner-box'}>
              {cameraActive ? (
                <>
                  <div id="kiosk-qr-reader" className="scanner-reader" />
                  <div className="scanner-controls">
                    <button
                      type="button"
                      className="btn-icon scanner-control-icon"
                      onClick={() => setFacingMode((prev) => (prev === 'environment' ? 'user' : 'environment'))}
                      aria-label="Ganti kamera depan atau belakang"
                      title={facingMode === 'environment' ? 'Kamera Belakang (klik untuk ganti Depan)' : 'Kamera Depan (klik untuk ganti Belakang)'}
                    >
                      <CameraRotate size={18} className="icon-blue" aria-hidden="true" />
                    </button>
                    <button
                      type="button"
                      className="btn btn-danger btn-sm"
                      onClick={() => setCameraActive(false)}
                    >
                      <Camera size={16} aria-hidden="true" />
                      <span>Matikan</span>
                    </button>
                  </div>
                </>
              ) : (
                <div className="scanner-idle">
                  <div className="scanner-reticle">
                    <QrCode size={64} weight="duotone" className="icon-violet" aria-hidden="true" />
                  </div>
                  <button
                    type="button"
                    className="btn btn-primary btn-sm"
                    onClick={() => setCameraActive(true)}
                  >
                    <Camera size={16} aria-hidden="true" />
                    <span>Aktifkan</span>
                  </button>
                </div>
              )}
            </div>

            <form onSubmit={handleManualSubmit} className="kiosk-token-form">
              <div className="kiosk-token-field">
                <input
                  id="kiosk-token-input"
                  type="text"
                  className="control-input mono kiosk-token-input"
                  aria-label="Token QR / Pemindai USB"
                  placeholder="Tempel atau ketik token QR"
                  value={tokenInput}
                  onChange={(e) => setTokenInput(e.target.value)}
                  autoComplete="off"
                  autoCapitalize="off"
                  spellCheck={false}
                />
                <button
                  type="submit"
                  className="btn btn-primary kiosk-token-submit"
                  disabled={scanning || !tokenInput.trim() || !isOnline || locationBlocked}
                >
                  <QrCode size={16} aria-hidden="true" />
                  <span>{scanning ? 'Memproses...' : 'Pindai Token'}</span>
                </button>
              </div>
            </form>

            <div className="scan-feedback-overlay" aria-live="polite" aria-atomic="true">
              {scanResult && scanNotification && (
                <div className="feedback-card scan-feedback-card" data-tone={scanResult.tone} role="status">
                  {renderFeedbackIcon(scanResult.tone)}
                  <div className="scan-feedback-content">
                    <div className="scan-feedback-headline">{scanNotification.title}</div>
                    {scanNotification.detail && (
                      <div className="scan-feedback-message">{scanNotification.detail}</div>
                    )}
                    {scanResult.entityName && (
                      <div className="scan-feedback-person">
                        <span className="scan-feedback-name">{scanResult.entityName}</span>
                      </div>
                    )}
                    {scanResult.scanTime && (
                      <div className="scan-feedback-time">
                        <Clock size={13} aria-hidden="true" />
                        <span>Pukul {scanResult.scanTime.slice(0, 5)}</span>
                      </div>
                    )}
                  </div>
                </div>
              )}
            </div>
          </section>

          <section className="panel-table kiosk-log-card" aria-label="Riwayat Pemindaian Hari Ini">
            <div className="panel-table-head">
              <div>
                <h2 className="panel-table-title">Kehadiran Hari Ini</h2>
                <div className="panel-table-meta">Diperbarui otomatis setiap pemindaian &amp; 15 detik</div>
              </div>
            </div>

            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel kehadiran hari ini">
              <table>
                <thead>
                  <tr>
                    <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                    <th scope="col">Nama</th>
                    <th scope="col">Peran</th>
                    <th scope="col">Masuk</th>
                    <th scope="col">Pulang</th>
                    <th scope="col">Status</th>
                  </tr>
                </thead>
                <tbody>
                  {todayAttendances.length === 0 ? (
                    <tr>
                      <td colSpan={6} style={{ textAlign: 'center', padding: '1.5rem' }}>
                        Belum ada pemindaian hari ini.
                      </td>
                    </tr>
                  ) : (
                    todayAttendances.map((rec, idx) => {
                      const isTeacher = rec.attendableType === 'teacher';
                      const teacher = isTeacher ? teacherMap.get(rec.attendableId) : undefined;
                      const student = !isTeacher ? studentMap.get(rec.attendableId) : undefined;
                      const className = student ? classMap.get(student.classId)?.name ?? '-' : null;
                      return (
                        <tr key={rec.id}>
                          <td className="num">{idx + 1}</td>
                          <td>
                            <div className="kiosk-log-name" style={{ fontWeight: 600 }}>
                              {teacher?.name ?? student?.name ?? `#${rec.attendableId}`}
                            </div>
                            {className && <div className="cell-sub kiosk-log-class">{className}</div>}
                          </td>
                          <td>{isTeacher ? 'Guru' : 'Siswa'}</td>
                          <td className="num">{rec.checkIn ?? '-'}</td>
                          <td className="num">{rec.checkOut ?? '-'}</td>
                          <td>
                            <StatusTag status={rec.status} />
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>

            <div className="mobile-record-list" aria-label="Daftar kehadiran hari ini versi mobile">
              {todayAttendances.length === 0 ? (
                <div className="mobile-record-card">
                  <p className="cell-sub" style={{ margin: 0, textAlign: 'center' }}>Belum ada pemindaian hari ini.</p>
                </div>
              ) : (
                todayAttendances.map((rec) => {
                  const isTeacher = rec.attendableType === 'teacher';
                  const teacher = isTeacher ? teacherMap.get(rec.attendableId) : undefined;
                  const student = !isTeacher ? studentMap.get(rec.attendableId) : undefined;
                  const className = student ? classMap.get(student.classId)?.name ?? '-' : null;
                  const name = teacher?.name ?? student?.name ?? ('#' + rec.attendableId);
                  return (
                    <article className="mobile-record-card" key={'mk-' + rec.id}>
                      <div className="mobile-record-head">
                        <div style={{ minInlineSize: 0 }}>
                          <p className="mobile-record-title">{name}</p>
                          <p className="mobile-record-sub">{isTeacher ? 'Guru' : ('Siswa' + (className ? ' - ' + className : ''))}</p>
                        </div>
                        <StatusTag status={rec.status} />
                      </div>
                      <dl className="mobile-record-meta">
                        <div>
                          <dt>Masuk</dt>
                          <dd className="num">{rec.checkIn ?? '-'}</dd>
                        </div>
                        <div>
                          <dt>Pulang</dt>
                          <dd className="num">{rec.checkOut ?? '-'}</dd>
                        </div>
                      </dl>
                    </article>
                  );
                })
              )}
            </div>
          </section>
        </div>
      </div>

      <NativeDialog
        open={unlockOpen}
        onClose={() => {
          setUnlockOpen(false);
          setUnlockError(null);
        }}
        title="Buka Kunci Pemindai QR"
        preventLightDismiss
      >
        <form onSubmit={handleVerifyUnlock}>
          <div className="form-stack">
            <p className="cell-sub" style={{ margin: 0 }}>
              Masukkan PIN pemindai atau kata sandi akun Anda untuk keluar dari Mode Pemindai QR.
            </p>
            <div className="field">
              <label htmlFor="kiosk-unlock-cred">PIN Pemindai QR / Kata Sandi</label>
              <input
                id="kiosk-unlock-cred"
                type="password"
                className="control-input"
                placeholder="Masukkan PIN pemindai atau kata sandi"
                value={unlockCredential}
                onChange={(e) => setUnlockCredential(e.target.value)}
                autoComplete="current-password"
                required
              />
              {unlockError && <span className="error-msg">{unlockError}</span>}
            </div>
          </div>

          <div className="dialog-footer dialog-footer-inline">
            <button
              type="button"
              className="btn"
              onClick={() => {
                setUnlockOpen(false);
                setUnlockError(null);
              }}
            >
              Batal
            </button>
            <button type="submit" className="btn btn-primary" disabled={verifyingUnlock}>
              <span>{verifyingUnlock ? 'Memeriksa...' : 'Buka Kunci'}</span>
            </button>
          </div>
        </form>
      </NativeDialog>
    </>
  );
}
