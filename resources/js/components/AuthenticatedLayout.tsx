import { router, usePage } from '@inertiajs/react';
import { CheckCircle, Info, WarningCircle } from '@phosphor-icons/react';
import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { SharedPageProps } from '../types/attendance';
import { AppMobileNav, AppSidebar, AppTopbar } from './AppHeader';
import { AppUpdateDialog } from './AppUpdateDialog';

interface KioskShellContextValue {
  kioskLocked: boolean;
  setKioskLocked: (locked: boolean) => void;
  registerUnlockHandler: (handler: (() => void) | null) => void;
  topbarAccessorySlot: HTMLElement | null;
  setTopbarAccessorySlot: (element: HTMLElement | null) => void;
}

const KioskShellContext = createContext<KioskShellContextValue>({
  kioskLocked: false,
  setKioskLocked: () => undefined,
  registerUnlockHandler: () => undefined,
  topbarAccessorySlot: null,
  setTopbarAccessorySlot: () => undefined,
});

export function useKioskShell() {
  return useContext(KioskShellContext);
}

export function AuthenticatedLayout({ children }: { children: React.ReactNode }) {
  const { props, url } = usePage<SharedPageProps>();
  const { flash } = props;

  const [kioskLocked, setKioskLocked] = useState(false);
  const [topbarAccessorySlot, setTopbarAccessorySlot] = useState<HTMLElement | null>(null);
  const [dismissedFlashKey, setDismissedFlashKey] = useState<string | null>(null);
  const [flashVisit, setFlashVisit] = useState(0);
  const unlockHandlerRef = useRef<(() => void) | null>(null);

  // Setiap navigasi Inertia dihitung sebagai kejadian baru, sehingga pesan flash
  // yang teksnya sama tetap muncul lagi dan timer hilangnya di-reset.
  useEffect(() => router.on('navigate', () => setFlashVisit((count) => count + 1)), []);

  const flashKey = `${flashVisit}|${flash.success ?? ''}|${flash.warning ?? ''}|${flash.error ?? ''}`;
  const hasFlash = Boolean(flash?.success || flash?.warning || flash?.error);
  const showFlash = hasFlash && dismissedFlashKey !== flashKey;

  useEffect(() => {
    if (!hasFlash) {
      setDismissedFlashKey(null);
    }
  }, [hasFlash, flashKey]);

  useEffect(() => {
    if (!showFlash) return;

    const timeout = window.setTimeout(() => {
      setDismissedFlashKey(flashKey);
    }, 4000);

    return () => window.clearTimeout(timeout);
  }, [showFlash, flashKey]);

  const registerUnlockHandler = useCallback((handler: (() => void) | null) => {
    unlockHandlerRef.current = handler;
  }, []);

  const currentPath = url.split('?')[0];
  const isKioskPage = currentPath.startsWith('/kiosk');
  const effectiveLocked = isKioskPage && kioskLocked;
  const currentUser = props.auth.user;
  const showMobileNav = currentUser != null && !effectiveLocked;

  const handleRequestUnlock = useCallback(() => {
    unlockHandlerRef.current?.();
  }, []);

  return (
    <KioskShellContext.Provider
      value={{
        kioskLocked: effectiveLocked,
        setKioskLocked,
        registerUnlockHandler,
        topbarAccessorySlot,
        setTopbarAccessorySlot,
      }}
    >
      <div className="app-shell" data-kiosk-locked={effectiveLocked ? 'true' : undefined}>
        {!effectiveLocked && <AppSidebar />}

        <div className={showMobileNav ? 'workspace-column has-mobile-bottom-nav' : 'workspace-column'}>
          <AppTopbar
            kioskLocked={effectiveLocked}
            onRequestUnlock={handleRequestUnlock}
            topbarSlotRef={setTopbarAccessorySlot}
          />

          {showFlash && (
            <div className="flash-toast-stack no-print">
              {flash.success && (
                <div
                  className="flash-symbol-toast"
                  data-tone="ok"
                  role="status"
                  aria-label={flash.success}
                  title={flash.success}
                >
                  <CheckCircle size={28} weight="fill" aria-hidden="true" />
                </div>
              )}
              {flash.warning && (
                <div
                  className="flash-symbol-toast"
                  data-tone="warn"
                  role="status"
                  aria-label={flash.warning}
                  title={flash.warning}
                >
                  <Info size={28} weight="fill" aria-hidden="true" />
                </div>
              )}
              {flash.error && (
                <div
                  className="flash-symbol-toast"
                  data-tone="err"
                  role="alert"
                  aria-label={flash.error}
                  title={flash.error}
                >
                  <WarningCircle size={28} weight="fill" aria-hidden="true" />
                </div>
              )}
            </div>
          )}

          <main id="main-content" className={isKioskPage ? 'main-kiosk' : 'main-content'} tabIndex={-1}>
            {children}
          </main>

          {showMobileNav && <AppMobileNav />}

          <AppUpdateDialog kioskLocked={effectiveLocked} />
        </div>
      </div>
    </KioskShellContext.Provider>
  );
}
