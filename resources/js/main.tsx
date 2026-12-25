import { createInertiaApp } from '@inertiajs/react';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import './styles/tokens.css';
import './styles/app.css';
import { AuthenticatedLayout } from './components/AuthenticatedLayout';
import { UnsupportedViewportNotice } from './components/UnsupportedViewportNotice';

type PageModule = {
  default: React.ComponentType<unknown> & {
    layout?: (page: React.ReactNode) => React.ReactNode;
  };
};

const pageLoaders = import.meta.glob('./pages/**/*.tsx') as Record<string, () => Promise<PageModule>>;

createInertiaApp({
  title: (title) => (title ? `${title} — PresensiQR` : 'PresensiQR'),
  resolve: async (name) => {
    const loader = pageLoaders[`./pages/${name}.tsx`];
    if (!loader) {
      throw new Error(`Inertia page not found: ${name}`);
    }
    const page = await loader();
    if (name !== 'LoginPage' && !page.default.layout) {
      page.default.layout = (node: React.ReactNode) => <AuthenticatedLayout>{node}</AuthenticatedLayout>;
    }
    return page.default;
  },
  setup({ el, App, props }) {
    createRoot(el).render(
      <StrictMode>
        <UnsupportedViewportNotice />
        <App {...props} />
      </StrictMode>,
    );
  },
  progress: {
    color: '#2f5d18',
    showSpinner: true,
    delay: 120,
  },
});

// Registrasi service worker untuk dukungan install PWA & cache aset statis.
// Bersifat opsional: jika gagal/tidak didukung, aplikasi tetap berjalan normal.
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker
      .register('/sw.js', { scope: '/' })
      .then((registration) => {
        registration.addEventListener('updatefound', () => {
          const installing = registration.installing;
          if (!installing) return;
          installing.addEventListener('statechange', () => {
            if (installing.state === 'installed' && navigator.serviceWorker.controller) {
              window.dispatchEvent(new CustomEvent('presensiqr:sw-update'));
            }
          });
        });
      })
      .catch(() => undefined);
  });
}
