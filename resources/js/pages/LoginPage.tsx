import { Head, useForm, usePage } from '@inertiajs/react';
import { Eye, EyeSlash, QrCode, SignIn } from '@phosphor-icons/react';
import { FormEvent, useState } from 'react';
import { SharedPageProps } from '../types/attendance';

export default function LoginPage() {
  const { props } = usePage<SharedPageProps>();
  const logoUrl = props.schoolSetting?.logoUrl;

  const { data, setData, post, processing, errors } = useForm({
    username: '',
    password: '',
  });
  const [showPassword, setShowPassword] = useState(false);

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    post('/login');
  };

  return (
    <div className="login-frame">
      <Head title="Masuk" />

      <main className="login-shell" aria-label="Halaman Masuk">
        <div className="login-header">
          <div className="login-brand-row">
            <span className="brand-icon">
              {logoUrl ? (
                <img src={logoUrl} alt="" className="login-logo-img" />
              ) : (
                <QrCode size={22} weight="bold" aria-hidden="true" />
              )}
            </span>
            <div>
              <span className="brand-title">PresensiQR</span>
            </div>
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

          <button type="submit" className="btn btn-primary login-submit-btn" disabled={processing}>
            <md-ripple />
            <SignIn size={18} aria-hidden="true" />
            <span>{processing ? 'Memverifikasi...' : 'Masuk'}</span>
          </button>
        </form>
      </main>
    </div>
  );
}
