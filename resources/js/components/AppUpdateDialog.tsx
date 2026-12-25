import { router, usePage } from '@inertiajs/react';
import { ArrowsClockwise, CheckCircle } from '@phosphor-icons/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { postJson } from '../services/http';
import { AppReleaseInfo, SharedPageProps } from '../types/attendance';
import { NativeDialog } from './NativeDialog';

const SEEN_RELEASE_STORAGE_KEY = 'presensiqr_seen_release_version';
const SEEN_RELEASE_COOKIE_NAME = 'presensiqr_seen_release';
const CHECK_COOLDOWN_MS = 60_000;
const PERIODIC_CHECK_MS = 5 * 60_000;

function readSeenCookieMap(): Record<string, string> {
  try {
    const prefix = `${SEEN_RELEASE_COOKIE_NAME}=`;
    const match = document.cookie
      .split(';')
      .map((part) => part.trim())
      .find((part) => part.startsWith(prefix));
    if (!match) return {};
    const parsed = JSON.parse(decodeURIComponent(match.slice(prefix.length))) as unknown;
    if (!parsed || typeof parsed !== 'object') return {};
    const map: Record<string, string> = {};
    for (const [key, val] of Object.entries(parsed)) {
      if (typeof val === 'string' && val !== '') {
        map[key] = val;
      }
    }
    return map;
  } catch {
    return {};
  }
}

function readSeenCookieForUser(userId?: number | null): string | null {
  if (!userId) return null;
  return readSeenCookieMap()[String(userId)] ?? null;
}

function writeSeenCookieForUser(userId: number | null | undefined, version: string): void {
  if (!userId) return;
  try {
    const map = readSeenCookieMap();
    const key = String(userId);
    map[key] = maxVersion(map[key], version) ?? version;
    const entries = Object.entries(map).slice(-10);
    const trimmed = Object.fromEntries(entries);
    const secureFlag = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${SEEN_RELEASE_COOKIE_NAME}=${encodeURIComponent(
      JSON.stringify(trimmed),
    )}; path=/; max-age=31536000; SameSite=Lax${secureFlag}`;
  } catch {
    // Abaikan jika cookie dibatasi browser.
  }
}

function readSeenVersion(): string | null {
  try {
    return window.localStorage.getItem(SEEN_RELEASE_STORAGE_KEY);
  } catch {
    return null;
  }
}

function writeSeenVersion(version: string): void {
  try {
    window.localStorage.setItem(SEEN_RELEASE_STORAGE_KEY, version);
  } catch {
    // Abaikan jika penyimpanan lokal dibatasi browser.
  }
}

export function compareVersions(a: string, b: string): number {
  const partsA = a.split('.').map((part) => Number.parseInt(part, 10) || 0);
  const partsB = b.split('.').map((part) => Number.parseInt(part, 10) || 0);
  const length = Math.max(partsA.length, partsB.length);

  for (let i = 0; i < length; i += 1) {
    const valA = partsA[i] ?? 0;
    const valB = partsB[i] ?? 0;
    if (valA !== valB) {
      return valA > valB ? 1 : -1;
    }
  }

  return 0;
}

function maxVersion(a: string | null | undefined, b: string | null | undefined): string | null {
  if (!a) return b || null;
  if (!b) return a;
  return compareVersions(a, b) >= 0 ? a : b;
}

export function AppUpdateDialog({ kioskLocked = false }: { kioskLocked?: boolean }) {
  const { props } = usePage<SharedPageProps>();
  const currentUser = props.auth.user;
  const serverRelease = props.appRelease;

  const initialVersionRef = useRef<string | null>(serverRelease?.version ?? null);
  const lastCheckAtRef = useRef<number>(0);

  const [liveRelease, setLiveRelease] = useState<AppReleaseInfo | undefined>(serverRelease);
  const [needsReload, setNeedsReload] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [seenVersion, setSeenVersion] = useState<string | null>(() =>
    maxVersion(
      maxVersion(readSeenVersion(), readSeenCookieForUser(currentUser?.id)),
      serverRelease?.seenVersion,
    ),
  );

  useEffect(() => {
    if (!serverRelease) return;

    if (initialVersionRef.current === null) {
      initialVersionRef.current = serverRelease.version;
    } else if (compareVersions(serverRelease.version, initialVersionRef.current) > 0) {
      setNeedsReload(true);
    }

    const fromCookie = readSeenCookieForUser(currentUser?.id);
    const mergedFromSources = maxVersion(serverRelease.seenVersion, fromCookie);
    if (mergedFromSources) {
      setSeenVersion((prev) => {
        const merged = maxVersion(prev, mergedFromSources);
        if (merged) writeSeenVersion(merged);
        return merged;
      });
    }

    setLiveRelease(serverRelease);
  }, [serverRelease, currentUser?.id]);

  const checkForUpdate = useCallback(async (force = false) => {
    if (!currentUser) return;
    const now = Date.now();
    if (!force && now - lastCheckAtRef.current < CHECK_COOLDOWN_MS) return;
    lastCheckAtRef.current = now;

    try {
      const response = await fetch('/api/app-release', {
        headers: { Accept: 'application/json' },
        cache: 'no-store',
        credentials: 'same-origin',
      });
      if (!response.ok) return;

      const nextRelease = (await response.json()) as AppReleaseInfo;
      if (!nextRelease?.version) return;

      if (
        initialVersionRef.current &&
        compareVersions(nextRelease.version, initialVersionRef.current) > 0
      ) {
        setLiveRelease(nextRelease);
        setNeedsReload(true);
      }
    } catch {
      // Lewati diam-diam saat offline atau jaringan tidak stabil.
    }
  }, [currentUser]);

  useEffect(() => {
    if (!currentUser) return;

    const handleSwUpdate = () => {
      void checkForUpdate(true);
    };

    const handleVisibilityChange = () => {
      if (document.visibilityState === 'visible') {
        void checkForUpdate(false);
      }
    };

    const handleInertiaNavigate = () => {
      void checkForUpdate(false);
    };

    const handleStorage = (event: StorageEvent) => {
      if (event.key === SEEN_RELEASE_STORAGE_KEY) {
        setSeenVersion(event.newValue);
      }
    };

    window.addEventListener('presensiqr:sw-update', handleSwUpdate);
    window.addEventListener('storage', handleStorage);
    document.addEventListener('visibilitychange', handleVisibilityChange);
    const removeNavigateListener = router.on('navigate', handleInertiaNavigate);
    const intervalId = window.setInterval(() => {
      void checkForUpdate(false);
    }, PERIODIC_CHECK_MS);

    return () => {
      window.removeEventListener('presensiqr:sw-update', handleSwUpdate);
      window.removeEventListener('storage', handleStorage);
      document.removeEventListener('visibilitychange', handleVisibilityChange);
      removeNavigateListener();
      window.clearInterval(intervalId);
    };
  }, [currentUser, checkForUpdate]);

  const activeVersion = liveRelease?.version ?? '';
  const effectiveSeenVersion = maxVersion(
    maxVersion(seenVersion, readSeenCookieForUser(currentUser?.id)),
    liveRelease?.seenVersion,
  );
  const isUnseen =
    Boolean(activeVersion) &&
    (effectiveSeenVersion === null || compareVersions(activeVersion, effectiveSeenVersion) > 0);
  const open =
    Boolean(currentUser) &&
    !kioskLocked &&
    Boolean(liveRelease) &&
    (needsReload || isUnseen);

  const handleConfirmUpdate = async () => {
    if (!liveRelease || submitting) return;
    const confirmedVersion = liveRelease.version;
    writeSeenVersion(confirmedVersion);
    writeSeenCookieForUser(currentUser?.id, confirmedVersion);
    setSeenVersion(confirmedVersion);
    setSubmitting(true);

    try {
      await postJson('/api/app-release/ack', { version: confirmedVersion });
    } catch {
      // Tetap lanjutkan agar UI tidak tertahan bila offline sesaat.
    } finally {
      setSubmitting(false);
    }

    if (needsReload) {
      window.location.reload();
    }
  };

  if (!liveRelease) return null;

  const dialogHeading = needsReload
    ? 'Pembaruan Tersedia'
    : liveRelease.title || 'Pembaruan Tersedia';

  return (
    <NativeDialog
      open={open}
      title={dialogHeading}
      onClose={() => undefined}
      preventLightDismiss
      className="app-update-dialog"
      footer={
        <button
          type="button"
          className="btn btn-primary"
          disabled={submitting}
          onClick={() => void handleConfirmUpdate()}
          autoFocus
        >
          <ArrowsClockwise size={17} aria-hidden="true" />
          <span>{submitting ? 'Memperbarui...' : 'Perbarui'}</span>
        </button>
      }
    >
      <div className="app-update-version-row">
        <span className="app-update-badge">Versi {liveRelease.version}</span>
      </div>

      {liveRelease.features.length > 0 && (
        <ul className="app-update-features-list">
          {liveRelease.features.map((feature, index) => (
            <li key={`${liveRelease.version}-${index}`} className="app-update-feature-item">
              <CheckCircle size={16} weight="fill" className="icon-green" aria-hidden="true" />
              <span>{feature}</span>
            </li>
          ))}
        </ul>
      )}
    </NativeDialog>
  );
}
