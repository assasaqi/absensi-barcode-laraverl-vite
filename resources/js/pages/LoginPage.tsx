import { Head, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Eye, EyeSlash, SignIn } from '@phosphor-icons/react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import brandLogoVertical from '../../images/logo-presensiqr-vertical.webp';
import { SharedPageProps } from '../types/attendance';

declare global {
  interface Window {
    grecaptcha?: {
      ready?: (cb: () => void) => void;
      render: (
        container: HTMLElement,
        params: {
          sitekey: string;
          callback: (token: string) => void;
          'expired-callback': () => void;
          'error-callback': () => void;
        },
      ) => number;
      reset: (widgetId?: number) => void;
    };
    __presensiRecaptchaOnLoad?: () => void;
  }
}

export default function LoginPage() {
  const { props } = usePage<SharedPageProps>();
  const appVersion = props.appRelease?.version;
  const recaptchaEnabled = Boolean(props.schoolSetting?.recaptchaEnabled);
  const recaptchaSiteKey = props.schoolSetting?.recaptchaSiteKey ?? '';

  const { data, setData, post, processing, errors } = useForm({
    username: '',
    password: '',
    recaptcha_token: '',
  });
  const [showPassword, setShowPassword] = useState(false);
  const [recaptchaLoadError, setRecaptchaLoadError] = useState<string | null>(null);
  const recaptchaBoxRef = useRef<HTMLDivElement>(null);
  const recaptchaWidgetIdRef = useRef<number | null>(null);

  useEffect(() => {
    if (!recaptchaEnabled || !recaptchaSiteKey) {
      recaptchaWidgetIdRef.current = null;
      setRecaptchaLoadError(null);
      return;
    }

    let cancelled = false;

    const mountWidget = () => {
      if (cancelled) return;
      const container = recaptchaBoxRef.current;
      const grecaptcha = window.grecaptcha;
      if (!container || !grecaptcha?.render || recaptchaWidgetIdRef.current !== null) return;

      container.innerHTML = '';
      try {
        setRecaptchaLoadError(null);
        recaptchaWidgetIdRef.current = grecaptcha.render(container, {
          sitekey: recaptchaSiteKey,
          callback: (token: string) => setData('recaptcha_token', token),
          'expired-callback': () => setData('recaptcha_token', ''),
          'error-callback': () => setData('recaptcha_token', ''),
        });
      } catch {
        setRecaptchaLoadError(
          'Widget Google reCAPTCHA gagal dirender. Periksa Site Key dan domain terdaftar.',
        );
      }
    };

    window.__presensiRecaptchaOnLoad = mountWidget;

    if (window.grecaptcha?.render) {
      mountWidget();
    } else if (window.grecaptcha?.ready) {
      window.grecaptcha.ready(mountWidget);
    } else {
      const existingScript = document.querySelector<HTMLScriptElement>(
        'script[src*="google.com/recaptcha/api.js"]',
      );
      if (!existingScript) {
        const script = document.createElement('script');
        script.src = 'https://www.google.com/recaptcha/api.js?onload=__presensiRecaptchaOnLoad&render=explicit&hl=id';
        script.async = true;
        script.defer = true;
        script.onerror = () => {
          if (!cancelled) {
            setRecaptchaLoadError(
              'Skrip Google reCAPTCHA tidak dapat dimuat. Periksa koneksi internet atau pemblokir iklan.',
            );
          }
        };
        document.head.appendChild(script);
      } else {
        existingScript.addEventListener('load', mountWidget, { once: true });
      }
    }

    return () => {
      cancelled = true;
      recaptchaWidgetIdRef.current = null;
      if (window.__presensiRecaptchaOnLoad === mountWidget) {
        delete window.__presensiRecaptchaOnLoad;
      }
    };
  }, [recaptchaEnabled, recaptchaSiteKey]);

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    post('/login', {
      onError: () => {
        if (recaptchaWidgetIdRef.current !== null && window.grecaptcha?.reset) {
          window.grecaptcha.reset(recaptchaWidgetIdRef.current);
          setData('recaptcha_token', '');
        }
      },
    });
  };

  return (
    <div className="login-frame">
      <Head title="Masuk" />

      <main className="login-shell" aria-label="Halaman Masuk">
        <div className="login-header">
          <div className="login-brand">
            <img
              src={brandLogoVertical}
              alt="PresensiQR"
              className="login-brand-logo"
              width={512}
              height={512}
            />
          </div>

          <h1 className="login-hero-title">Masuk</h1>
        </div>

        <form onSubmit={handleSubmit} className="login-form">
          <div className="field">
            <label htmlFor="login-username">PegID / Nama Pengguna</label>
            <input
              id="login-username"
              type="text"
              className="control-input"
              placeholder="Masukkan PegID atau nama pengguna"
              value={data.username}
              onChange={(e) => setData('username', e.target.value)}
              autoComplete="username"
              required
            />
            {errors.username && <span className="error-msg">{errors.username}</span>}
          </div>

          <div className="field">
            <label htmlFor="login-password">Kata Sandi</label>
            <div className="password-wrap">
              <input
                id="login-password"
                type={showPassword ? 'text' : 'password'}
                className="control-input"
                placeholder="Masukkan kata sandi"
                value={data.password}
                onChange={(e) => setData('password', e.target.value)}
                autoComplete="current-password"
                required
              />
              <button
                type="button"
                className="password-toggle"
                onClick={() => setShowPassword((prev) => !prev)}
                aria-label={showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}
              >
                {showPassword ? <EyeSlash size={18} className="icon-indigo" /> : <Eye size={18} className="icon-indigo" />}
              </button>
            </div>
            {errors.password && <span className="error-msg">{errors.password}</span>}
          </div>

          {recaptchaEnabled && recaptchaSiteKey && (
            <div className="field login-recaptcha-field">
              <div ref={recaptchaBoxRef} className="login-recaptcha-box" />
              {recaptchaLoadError && <span className="error-msg">{recaptchaLoadError}</span>}
              {errors.recaptcha_token && <span className="error-msg">{errors.recaptcha_token}</span>}
            </div>
          )}

          <button type="submit" className="btn btn-primary login-submit-btn" disabled={processing}>
            <SignIn size={18} aria-hidden="true" />
            <span>{processing ? 'Memverifikasi...' : 'Masuk'}</span>
          </button>
        </form>
      </main>

      <footer className="login-footer">
        <span>&copy; RASMANTECH 2026</span>
        {appVersion && (
          <>
            <ArrowRight size={12} weight="bold" aria-hidden="true" />
            <span className="num">v{appVersion}</span>
          </>
        )}
      </footer>
    </div>
  );
}
