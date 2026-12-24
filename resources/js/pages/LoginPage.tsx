import { Head, useForm } from '@inertiajs/react';
import { Eye, EyeSlash, SignIn } from '@phosphor-icons/react';
import { FormEvent, useState } from 'react';
import brandLogoVertical from '../../images/logo-presensiqr-vertical.webp';

export default function LoginPage() {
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

          <button type="submit" className="btn btn-primary login-submit-btn" disabled={processing}>
            <SignIn size={18} aria-hidden="true" />
            <span>{processing ? 'Memverifikasi...' : 'Masuk'}</span>
          </button>
        </form>
      </main>

      <footer className="login-footer">
        &copy; RASMANTECH 2026
      </footer>
    </div>
  );
}
