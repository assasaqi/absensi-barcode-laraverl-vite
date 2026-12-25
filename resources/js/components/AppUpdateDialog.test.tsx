// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import * as http from '../services/http';
import { AppReleaseInfo } from '../types/attendance';

const mockPageProps = vi.hoisted(() => ({
  auth: {
    user: { id: 1, name: 'Admin', username: 'admin', role: 'admin' as const, isActive: true },
  },
  appRelease: {
    version: '1.3.3',
    releasedAt: '25 Desember 2026',
    title: 'Pembaruan Tersedia',
    summary: '',
    features: ['Fitur uji 1', 'Fitur uji 2'],
  } as AppReleaseInfo,
}));

const navigateListeners = new Set<() => void>();

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: mockPageProps }),
  router: {
    on: (_event: string, cb: () => void) => {
      navigateListeners.add(cb);
      return () => {
        navigateListeners.delete(cb);
      };
    },
  },
}));

import { AppUpdateDialog, compareVersions } from './AppUpdateDialog';

describe('AppUpdateDialog', () => {
  let container: HTMLDivElement;
  let root: Root;

  beforeEach(() => {
    (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
    localStorage.clear();
    document.cookie = 'presensiqr_seen_release=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
    navigateListeners.clear();
    mockPageProps.appRelease = {
      version: '1.3.3',
      releasedAt: '25 Desember 2026',
      title: 'Pembaruan Tersedia',
      summary: '',
      features: ['Fitur uji 1', 'Fitur uji 2'],
    };

    HTMLDialogElement.prototype.showModal = function showModal() {
      this.setAttribute('open', '');
      Object.defineProperty(this, 'open', { value: true, configurable: true });
    };
    HTMLDialogElement.prototype.close = function close() {
      this.removeAttribute('open');
      Object.defineProperty(this, 'open', { value: false, configurable: true });
    };

    container = document.createElement('div');
    document.body.appendChild(container);
    root = createRoot(container);
  });

  afterEach(async () => {
    await act(async () => {
      root.unmount();
    });
    container.remove();
    vi.restoreAllMocks();
  });

  it('compares semantic versions properly', () => {
    expect(compareVersions('1.3.3', '1.3.2')).toBe(1);
    expect(compareVersions('1.3.3', '1.3.3')).toBe(0);
    expect(compareVersions('1.3.1', '1.3.3')).toBe(-1);
    expect(compareVersions('1.4.0', '1.3.9')).toBe(1);
  });

  it('stays closed after clicking Perbarui and remains closed on reload or SW sync when server version matches', async () => {
    const postSpy = vi.spyOn(http, 'postJson').mockResolvedValue({ ...mockPageProps.appRelease, seenVersion: '1.3.3' });

    await act(async () => {
      root.render(<AppUpdateDialog />);
    });

    const dialog = container.querySelector('dialog') as HTMLDialogElement;
    expect(dialog.hasAttribute('open')).toBe(true);
    expect(dialog.textContent).toContain('Pembaruan Tersedia');
    expect(dialog.textContent).toContain('Versi 1.3.3');

    const updateBtn = Array.from(dialog.querySelectorAll('button')).find((b) =>
      b.textContent?.includes('Perbarui'),
    );
    expect(updateBtn).toBeDefined();

    await act(async () => {
      updateBtn?.click();
      await Promise.resolve();
      await Promise.resolve();
    });

    expect(postSpy).toHaveBeenCalledWith('/api/app-release/ack', { version: '1.3.3' });
    expect(localStorage.getItem('presensiqr_seen_release_version')).toBe('1.3.3');
    expect(dialog.hasAttribute('open')).toBe(false);

    // Simulasi Service Worker update event sementara server masih 1.3.3
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify(mockPageProps.appRelease), {
        status: 200,
        headers: { 'content-type': 'application/json' },
      }),
    );

    await act(async () => {
      window.dispatchEvent(new CustomEvent('presensiqr:sw-update'));
      await Promise.resolve();
      await Promise.resolve();
    });

    expect(dialog.hasAttribute('open')).toBe(false);

    // Simulasi reload halaman setelah update (mount ulang dengan localStorage = 1.3.3)
    await act(async () => {
      root.unmount();
    });
    root = createRoot(container);
    await act(async () => {
      root.render(<AppUpdateDialog />);
    });

    const reloadedDialog = container.querySelector('dialog') as HTMLDialogElement;
    expect(reloadedDialog.hasAttribute('open')).toBe(false);
  });

  it('does not reopen when server returns an older cached version than already seen', async () => {
    localStorage.setItem('presensiqr_seen_release_version', '1.3.3');
    mockPageProps.appRelease = {
      ...mockPageProps.appRelease,
      version: '1.3.1',
    };

    await act(async () => {
      root.render(<AppUpdateDialog />);
    });

    const dialog = container.querySelector('dialog') as HTMLDialogElement;
    expect(dialog.hasAttribute('open')).toBe(false);
  });

  it('stays closed after logout wiped localStorage when server seenVersion or cookie matches current version', async () => {
    localStorage.clear();
    document.cookie = 'presensiqr_seen_release=' + encodeURIComponent(JSON.stringify({ '1': '1.3.3' })) + '; path=/';
    mockPageProps.appRelease = {
      ...mockPageProps.appRelease,
      version: '1.3.3',
      seenVersion: null,
    };

    await act(async () => {
      root.render(<AppUpdateDialog />);
    });

    const dialog = container.querySelector('dialog') as HTMLDialogElement;
    expect(dialog.hasAttribute('open')).toBe(false);
  });
});
