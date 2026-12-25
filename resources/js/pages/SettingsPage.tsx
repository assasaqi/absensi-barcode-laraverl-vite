import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowsClockwise, Check, ImageSquare, MapPin, PencilSimple, Plus, Power, Trash, UploadSimple } from '@phosphor-icons/react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import { DatePickerInput } from '../components/DatePickerInput';
import { NativeDialog } from '../components/NativeDialog';
import { RowActionMenu, type RowAction } from '../components/RowActionMenu';
import { TimePickerInput } from '../components/TimePickerInput';
import { formatGeolocationError, requestCurrentPosition } from '../services/geolocation';
import { AcademicYear, AttendanceRule, RecaptchaConfig, Role, SharedPageProps, User } from '../types/attendance';

type SettingsTab = 'school' | 'operational' | 'users';
type LegacySettingsTab = 'academic-years' | 'rules' | 'security';

interface SettingsProps extends SharedPageProps {
  initialTab: SettingsTab | LegacySettingsTab;
  academicYears: AcademicYear[];
  rules: AttendanceRule[];
  users?: User[];
  recaptchaConfig?: RecaptchaConfig | null;
}

interface ConfirmState {
  title: string;
  message: string;
  confirmLabel: string;
  danger?: boolean;
  onConfirm: () => void;
}

const WEEKDAYS = [
  { id: 1, label: 'Senin' },
  { id: 2, label: 'Selasa' },
  { id: 3, label: 'Rabu' },
  { id: 4, label: 'Kamis' },
  { id: 5, label: 'Jumat' },
  { id: 6, label: 'Sabtu' },
  { id: 7, label: 'Minggu' },
];

const TAB_ROUTES: Record<SettingsTab, string> = {
  school: '/settings/school',
  operational: '/settings/operational',
  users: '/settings/users',
};

// Tahun Ajaran & Aturan Jam kini tergabung ke dalam tab Operasional.
// Keamanan (Google reCAPTCHA) berada di dalam tab Profil Madrasah.
const normalizeTab = (raw: string | undefined): SettingsTab => {
  if (raw === 'academic-years' || raw === 'rules') return 'operational';
  if (raw === 'security') return 'school';
  if (raw === 'school' || raw === 'operational' || raw === 'users') return raw;
  return 'school';
};

const ROLE_LABELS: Record<Role, string> = {
  admin: 'Super Admin',
  piket: 'Petugas Piket',
  wali_kelas: 'Wali Kelas',
  guru: 'Guru',
  kepala_madrasah: 'Kepala Madrasah',
};

export default function SettingsPage() {
  const { props } = usePage<SettingsProps>();
  const { auth, schoolSetting, initialTab, academicYears, rules, users = [], recaptchaConfig } = props;

  const [tab, setTab] = useState<SettingsTab>(() => normalizeTab(initialTab || 'school'));
  const [ruleModalOpen, setRuleModalOpen] = useState(false);
  const [editingRule, setEditingRule] = useState<AttendanceRule | null>(null);
  const [yearModalOpen, setYearModalOpen] = useState(false);
  const [userModalOpen, setUserModalOpen] = useState(false);
  const [editingUser, setEditingUser] = useState<User | null>(null);
  const [confirmState, setConfirmState] = useState<ConfirmState | null>(null);
  const [uploadingLogo, setUploadingLogo] = useState(false);
  const [locatingDevice, setLocatingDevice] = useState(false);
  const [locationHelperMsg, setLocationHelperMsg] = useState<{ tone: 'ok' | 'err'; text: string } | null>(null);
  const logoInputRef = useRef<HTMLInputElement>(null);
  const ruleSavedRef = useRef(false);

  useEffect(() => {
    setTab(normalizeTab(initialTab || 'school'));
  }, [initialTab]);

  const switchTab = (next: SettingsTab) => {
    setTab(next);
    router.get(TAB_ROUTES[next], {}, { preserveState: true, preserveScroll: true, replace: true });
  };

  const profileForm = useForm({
    section: 'profile',
    name: schoolSetting?.name ?? '',
    npsn: schoolSetting?.npsn ?? '',
    address: schoolSetting?.address ?? '',
    principal_name: schoolSetting?.principalName ?? '',
    principal_nip: schoolSetting?.principalNip ?? '',
  });

  const operationalForm = useForm({
    section: 'operational',
    timezone: schoolSetting?.timezone ?? 'Asia/Jakarta',
    operational_days: schoolSetting?.operationalDays ?? [1, 2, 3, 4, 5],
    scan_cooldown_minutes: schoolSetting?.scanCooldownMinutes ?? 5,
  });

  const locationForm = useForm({
    section: 'location',
    piket_location_enabled: Boolean(schoolSetting?.piketLocationEnabled),
    location_latitude:
      schoolSetting?.locationLatitude !== null && schoolSetting?.locationLatitude !== undefined
        ? String(schoolSetting.locationLatitude)
        : '',
    location_longitude:
      schoolSetting?.locationLongitude !== null && schoolSetting?.locationLongitude !== undefined
        ? String(schoolSetting.locationLongitude)
        : '',
    location_radius_meters: schoolSetting?.locationRadiusMeters ?? 100,
  });

  const ruleForm = useForm({
    target_type: 'student' as 'student' | 'teacher',
    day_of_week: '' as string,
    check_in_time: '07:00',
    late_tolerance_minutes: 15,
    check_in_cutoff_time: '10:30',
    check_out_start_time: '13:30',
  });

  const yearForm = useForm({
    name: '2026/2027',
    semester: 'genap' as 'ganjil' | 'genap',
    start_date: '2027-01-04',
    end_date: '2027-06-19',
    is_active: false,
  });

  const userForm = useForm({
    name: '',
    username: '',
    role: 'piket' as Role,
    password: '',
    kiosk_pin: '',
  });

  const recaptchaForm = useForm({
    section: 'recaptcha',
    recaptcha_enabled: Boolean(recaptchaConfig?.enabled),
    recaptcha_site_key: recaptchaConfig?.siteKey ?? '',
    recaptcha_secret_key: recaptchaConfig?.secretKey ?? '',
  });

  useEffect(() => {
    if (!recaptchaConfig) return;
    recaptchaForm.setData({
      section: 'recaptcha',
      recaptcha_enabled: Boolean(recaptchaConfig.enabled),
      recaptcha_site_key: recaptchaConfig.siteKey ?? '',
      recaptcha_secret_key: recaptchaConfig.secretKey ?? '',
    });
  }, [recaptchaConfig]);

  const toggleDay = (dayId: number) => {
    const exists = operationalForm.data.operational_days.includes(dayId);
    const next = exists
      ? operationalForm.data.operational_days.filter((d) => d !== dayId)
      : [...operationalForm.data.operational_days, dayId].sort((a, b) => a - b);
    if (next.length > 0) {
      operationalForm.setData('operational_days', next);
    }
  };

  const handleLogoUpload = (input: HTMLInputElement) => {
    const file = input.files?.[0];
    if (!file) return;
    setUploadingLogo(true);
    router.post(
      '/settings/school/logo',
      { logo: file },
      {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
          setUploadingLogo(false);
          input.value = '';
        },
      },
    );
  };

  const openRuleCreate = () => {
    setEditingRule(null);
    ruleSavedRef.current = false;
    ruleForm.clearErrors();
    ruleForm.setData({
      target_type: 'student',
      day_of_week: '',
      check_in_time: '07:00',
      late_tolerance_minutes: 15,
      check_in_cutoff_time: '10:30',
      check_out_start_time: '13:30',
    });
    operationalForm.clearErrors();
    operationalForm.setData({
      section: 'operational',
      timezone: schoolSetting?.timezone ?? 'Asia/Jakarta',
      operational_days: schoolSetting?.operationalDays ?? [1, 2, 3, 4, 5],
      scan_cooldown_minutes: schoolSetting?.scanCooldownMinutes ?? 5,
    });
    setRuleModalOpen(true);
  };

  const openRuleEdit = (rule: AttendanceRule) => {
    setEditingRule(rule);
    ruleForm.clearErrors();
    ruleForm.setData({
      target_type: rule.targetType,
      day_of_week: rule.dayOfWeek !== null ? String(rule.dayOfWeek) : '',
      check_in_time: rule.checkInTime.slice(0, 5),
      late_tolerance_minutes: rule.lateToleranceMinutes,
      check_in_cutoff_time: rule.checkInCutoffTime.slice(0, 5),
      check_out_start_time: rule.checkOutStartTime.slice(0, 5),
    });
    setRuleModalOpen(true);
  };

  const openUserCreate = () => {
    setEditingUser(null);
    userForm.clearErrors();
    userForm.setData({
      name: '',
      username: '',
      role: 'piket',
      password: '',
      kiosk_pin: '',
    });
    setUserModalOpen(true);
  };

  const openUserEdit = (u: User) => {
    setEditingUser(u);
    userForm.clearErrors();
    userForm.setData({
      name: u.name,
      username: u.username,
      role: u.role,
      password: '',
      kiosk_pin: '',
    });
    setUserModalOpen(true);
  };

  const submitProfile = (e: FormEvent) => {
    e.preventDefault();
    profileForm.put('/settings/school', { preserveScroll: true });
  };

  const handleCaptureCurrentLocation = async () => {
    setLocatingDevice(true);
    setLocationHelperMsg(null);
    locationForm.clearErrors();
    try {
      const coords = await requestCurrentPosition();
      locationForm.setData((data) => ({
        ...data,
        location_latitude: String(coords.latitude),
        location_longitude: String(coords.longitude),
      }));
      setLocationHelperMsg({
        tone: 'ok',
        text: `Koordinat perangkat saat ini berhasil diambil (${coords.latitude}, ${coords.longitude}${
          coords.accuracy ? `, akurasi ±${coords.accuracy} m` : ''
        }). Klik Simpan Pengaturan Lokasi untuk menerapkan.`,
      });
    } catch (err) {
      setLocationHelperMsg({
        tone: 'err',
        text: formatGeolocationError(err),
      });
    } finally {
      setLocatingDevice(false);
    }
  };

  const submitLocation = (e: FormEvent) => {
    e.preventDefault();
    setLocationHelperMsg(null);
    locationForm.clearErrors();

    const radius = Number(locationForm.data.location_radius_meters);
    if (!Number.isFinite(radius) || radius < 10 || radius > 5000) {
      locationForm.setError('location_radius_meters', 'Radius lokasi harus antara 10 sampai 5000 meter.');
      return;
    }

    if (locationForm.data.piket_location_enabled) {
      const lat = Number(locationForm.data.location_latitude);
      const lng = Number(locationForm.data.location_longitude);
      if (
        locationForm.data.location_latitude.trim() === '' ||
        locationForm.data.location_longitude.trim() === '' ||
        !Number.isFinite(lat) ||
        !Number.isFinite(lng)
      ) {
        locationForm.setError(
          'location_latitude',
          'Koordinat lintang dan bujur wajib diisi saat pembatasan lokasi diaktifkan.',
        );
        return;
      }
    }

    locationForm.put('/settings/school', {
      preserveScroll: true,
    });
  };

  const submitRule = (e: FormEvent) => {
    e.preventDefault();

    if (editingRule) {
      ruleForm.post('/attendance-rules', {
        preserveScroll: true,
        onSuccess: () => setRuleModalOpen(false),
      });
      return;
    }

    // Saat menambah aturan, parameter operasional ikut disimpan.
    const cooldown = Number(operationalForm.data.scan_cooldown_minutes);
    if (!Number.isFinite(cooldown) || cooldown < 1 || cooldown > 60) {
      operationalForm.setError('scan_cooldown_minutes', 'Cooldown scan ganda harus antara 1 sampai 60 menit.');
      return;
    }
    operationalForm.clearErrors();

    const saveOperational = () => {
      operationalForm.put('/settings/school', {
        preserveScroll: true,
        onSuccess: () => {
          ruleSavedRef.current = false;
          setRuleModalOpen(false);
        },
      });
    };

    // Aturan sudah tersimpan tetapi operasional gagal: cukup ulangi simpan operasional.
    if (ruleSavedRef.current) {
      saveOperational();
      return;
    }

    ruleForm.post('/attendance-rules', {
      preserveScroll: true,
      onSuccess: () => {
        ruleSavedRef.current = true;
        saveOperational();
      },
      onError: () => {
        ruleSavedRef.current = false;
      },
    });
  };

  const submitYear = (e: FormEvent) => {
    e.preventDefault();
    yearForm.post('/academic-years', {
      preserveScroll: true,
      onSuccess: () => setYearModalOpen(false),
    });
  };

  const submitUser = (e: FormEvent) => {
    e.preventDefault();
    if (editingUser) {
      userForm.put(`/users/${editingUser.id}`, {
        preserveScroll: true,
        onSuccess: () => setUserModalOpen(false),
      });
    } else {
      userForm.post('/users', {
        preserveScroll: true,
        onSuccess: () => setUserModalOpen(false),
      });
    }
  };

  const submitRecaptcha = (e: FormEvent) => {
    e.preventDefault();
    recaptchaForm.clearErrors();

    if (recaptchaForm.data.recaptcha_enabled) {
      let hasError = false;
      if (recaptchaForm.data.recaptcha_site_key.trim() === '') {
        recaptchaForm.setError('recaptcha_site_key', 'Site Key reCAPTCHA wajib diisi saat reCAPTCHA diaktifkan.');
        hasError = true;
      }
      if (recaptchaForm.data.recaptcha_secret_key.trim() === '') {
        recaptchaForm.setError('recaptcha_secret_key', 'Secret Key reCAPTCHA wajib diisi saat reCAPTCHA diaktifkan.');
        hasError = true;
      }
      if (hasError) return;
    }

    recaptchaForm.put('/settings/school', {
      preserveScroll: true,
    });
  };

  return (
    <>
      <Head title="Pengaturan" />

      <div className="report-page">
        <div className="page-header">
          <div>
            <h1 className="page-title">Pengaturan Sistem</h1>
          </div>
        </div>

        <div className="tablist" role="tablist" aria-label="Kategori Pengaturan">
          <button
            type="button"
            role="tab"
            className="tab-btn"
            aria-selected={tab === 'school'}
            onClick={() => switchTab('school')}
          >
            Profil Madrasah
          </button>
          <button
            type="button"
            role="tab"
            className="tab-btn"
            aria-selected={tab === 'operational'}
            onClick={() => switchTab('operational')}
          >
            Operasional
          </button>
          <button
            type="button"
            role="tab"
            className="tab-btn"
            aria-selected={tab === 'users'}
            onClick={() => switchTab('users')}
          >
            Akun
          </button>
        </div>

        {tab === 'school' && (
          <div className="settings-ops-stack">
            <div className="school-profile-layout">
            <section className="panel school-profile-media" aria-label="Logo Madrasah">
              <div>
                <h2 className="panel-title panel-title-tight">Logo Madrasah</h2>
                <div className="cell-sub">Kop surat PDF</div>
              </div>
              <div className="school-profile-logo">
                {schoolSetting?.logoUrl ? (
                  <img
                    src={schoolSetting.logoUrl}
                    alt={`Logo ${schoolSetting.name}`}
                  />
                ) : (
                  <div className="school-profile-logo-empty">
                    <ImageSquare size={40} className="icon-pink" aria-hidden="true" />
                    <span>Belum ada logo</span>
                  </div>
                )}
              </div>
              <div className="cell-sub">Format PNG, JPG, atau WebP maksimal 2 MB</div>
              {props.errors?.logo && <div className="error-msg">{props.errors.logo}</div>}

              <div className="school-profile-media-actions">
                <input
                  ref={logoInputRef}
                  type="file"
                  accept="image/png,image/jpeg,image/webp"
                  className="visually-hidden"
                  onChange={(e) => handleLogoUpload(e.currentTarget)}
                />
                <button
                  type="button"
                  className="btn btn-tonal"
                  disabled={uploadingLogo}
                  onClick={() => logoInputRef.current?.click()}
                >
                  <UploadSimple size={18} className="icon-teal" aria-hidden="true" />
                  <span>{uploadingLogo ? 'Mengunggah...' : 'Unggah Logo'}</span>
                </button>
                {schoolSetting?.logoUrl && (
                  <button
                    type="button"
                    className="btn btn-danger"
                    onClick={() =>
                      setConfirmState({
                        title: 'Hapus Logo Madrasah',
                        message: 'Logo madrasah akan dihapus dari kop surat PDF. Anda dapat mengunggah ulang kapan saja.',
                        confirmLabel: 'Hapus Logo',
                        danger: true,
                        onConfirm: () => router.delete('/settings/school/logo', { preserveScroll: true }),
                      })
                    }
                  >
                    <Trash size={15} aria-hidden="true" />
                    <span>Hapus</span>
                  </button>
                )}
              </div>
            </section>

            <form onSubmit={submitProfile} className="panel school-profile-body" aria-label="Identitas Madrasah dan Kop Surat">
              <div>
                <h2 className="panel-title panel-title-tight">Identitas Madrasah &amp; Kop Riwayat</h2>
                <div className="cell-sub">Ditampilkan pada aplikasi dan kepala surat ekspor PDF</div>
              </div>

              <div className="grid-2">
                <div className="field">
                  <label htmlFor="sch-name">Nama Madrasah</label>
                  <input
                    id="sch-name"
                    type="text"
                    className="control-input"
                    value={profileForm.data.name}
                    onChange={(e) => profileForm.setData('name', e.target.value)}
                    required
                  />
                  {profileForm.errors.name && <span className="error-msg">{profileForm.errors.name}</span>}
                </div>
                <div className="field">
                  <label htmlFor="sch-npsn">NPSN</label>
                  <input
                    id="sch-npsn"
                    type="text"
                    className="control-input mono"
                    value={profileForm.data.npsn}
                    onChange={(e) => profileForm.setData('npsn', e.target.value)}
                  />
                </div>
              </div>

              <div className="field">
                <label htmlFor="sch-addr">Alamat Madrasah</label>
                <input
                  id="sch-addr"
                  type="text"
                  className="control-input"
                  value={profileForm.data.address}
                  onChange={(e) => profileForm.setData('address', e.target.value)}
                />
              </div>

              <div className="grid-2">
                <div className="field">
                  <label htmlFor="sch-kepsek">Nama Kepala Madrasah</label>
                  <input
                    id="sch-kepsek"
                    type="text"
                    className="control-input"
                    value={profileForm.data.principal_name}
                    onChange={(e) => profileForm.setData('principal_name', e.target.value)}
                  />
                </div>
                <div className="field">
                  <label htmlFor="sch-nip">PegID Kepala Madrasah</label>
                  <input
                    id="sch-nip"
                    type="text"
                    className="control-input mono"
                    value={profileForm.data.principal_nip}
                    onChange={(e) => profileForm.setData('principal_nip', e.target.value)}
                  />
                </div>
              </div>

              <div className="form-actions">
                <button type="submit" className="btn btn-primary" disabled={profileForm.processing}>
                  <span>{profileForm.processing ? 'Menyimpan...' : 'Simpan Profil Madrasah'}</span>
                </button>
              </div>
            </form>
            </div>

            <form onSubmit={submitRecaptcha} className="recaptcha-form-wrap" aria-label="Pengaturan Google reCAPTCHA">
              <section className="panel recaptcha-panel">
                <div className="recaptcha-card-head">
                  <h2 className="panel-title panel-title-tight">Google reCAPTCHA</h2>
                </div>

                <div className="recaptcha-guide-box">
                  <p className="recaptcha-guide-intro">
                    Untuk keamanan aplikasi, aktifkan reCAPTCHA melalui form berikut. Untuk mendapatkan Key dan Secret
                    reCAPTCHA, daftarkan website Anda melalui halaman{' '}
                    <a
                      href="https://www.google.com/recaptcha/admin"
                      target="_blank"
                      rel="noopener noreferrer"
                      className="recaptcha-guide-link"
                    >
                      Google reCAPTCHA
                    </a>
                    .
                  </p>
                  <p className="recaptcha-guide-steps-title">Langkah-langkah pendaftaran Google reCAPTCHA:</p>
                  <ol className="recaptcha-guide-steps">
                    <li>Login menggunakan akun Google Anda jika diminta.</li>
                    <li>Klik tombol + untuk mendaftarkan website Anda.</li>
                    <li>Isi Label sesuai keinginan Anda.</li>
                    <li>reCAPTCHA type pilih V2.</li>
                    <li>Isi domain dengan domain website Anda.</li>
                    <li>Checklist TOC Google dan klik Simpan.</li>
                  </ol>
                </div>

                <div className="field">
                  <label className="recaptcha-toggle" htmlFor="recaptcha-enabled">
                    <input
                      id="recaptcha-enabled"
                      type="checkbox"
                      checked={recaptchaForm.data.recaptcha_enabled}
                      onChange={(e) => recaptchaForm.setData('recaptcha_enabled', e.target.checked)}
                    />
                    <span>Aktifkan</span>
                  </label>
                </div>

                <hr className="menu-divider" />

                <div className="field">
                  <label htmlFor="recaptcha-site-key">Site Key reCAPTCHA *</label>
                  <input
                    id="recaptcha-site-key"
                    type="text"
                    className="control-input mono"
                    placeholder="Masukkan Site Key reCAPTCHA v2"
                    value={recaptchaForm.data.recaptcha_site_key}
                    onChange={(e) => recaptchaForm.setData('recaptcha_site_key', e.target.value)}
                    autoComplete="off"
                    spellCheck={false}
                  />
                  {recaptchaForm.errors.recaptcha_site_key && (
                    <span className="error-msg">{recaptchaForm.errors.recaptcha_site_key}</span>
                  )}
                </div>

                <div className="field">
                  <label htmlFor="recaptcha-secret-key">Secret Key reCAPTCHA *</label>
                  <input
                    id="recaptcha-secret-key"
                    type="text"
                    className="control-input mono"
                    placeholder="Masukkan Secret Key reCAPTCHA v2"
                    value={recaptchaForm.data.recaptcha_secret_key}
                    onChange={(e) => recaptchaForm.setData('recaptcha_secret_key', e.target.value)}
                    autoComplete="off"
                    spellCheck={false}
                  />
                  {recaptchaForm.errors.recaptcha_secret_key && (
                    <span className="error-msg">{recaptchaForm.errors.recaptcha_secret_key}</span>
                  )}
                </div>
              </section>

              <div className="recaptcha-actions">
                <button type="submit" className="btn btn-primary" disabled={recaptchaForm.processing}>
                  <span>{recaptchaForm.processing ? 'Menyimpan...' : 'Simpan'}</span>
                </button>
              </div>
            </form>
          </div>
        )}

        {tab === 'operational' && (
          <div className="settings-ops-stack">
            <section className="panel-table" aria-label="Daftar Tahun Ajaran">
              <div className="panel-table-head">
                <div>
                  <h2 className="panel-table-title">Daftar Tahun Ajaran</h2>
                  <div className="panel-table-meta">Menentukan rombongan belajar aktif dan cakupan Wali Kelas</div>
                </div>
                <button type="button" className="btn btn-primary" onClick={() => setYearModalOpen(true)}>
                  <Plus size={18} aria-hidden="true" />
                  <span>Tambah</span>
                </button>
              </div>
              <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel tahun ajaran">
                <table>
                  <thead>
                    <tr>
                      <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                      <th scope="col">Tahun Ajaran</th>
                      <th scope="col">Semester</th>
                      <th scope="col">Periode</th>
                      <th scope="col">Status</th>
                      <th scope="col" style={{ textAlign: 'right' }}>Aksi</th>
                    </tr>
                  </thead>
                  <tbody>
                    {academicYears.map((y, idx) => (
                      <tr key={y.id}>
                        <td className="num">{idx + 1}</td>
                        <td className="num" style={{ fontWeight: 700 }}>{y.name}</td>
                        <td>{y.semester === 'genap' ? 'Genap' : 'Ganjil'}</td>
                        <td className="num">{y.startDate} s.d. {y.endDate}</td>
                        <td>
                          <span className="status-tag" data-tone={y.isActive ? 'ok' : 'neutral'}>
                            {y.isActive ? 'Aktif' : 'Arsip'}
                          </span>
                        </td>
                        <td style={{ textAlign: 'right' }}>
                          {!y.isActive ? (
                            <RowActionMenu
                              ariaLabel={`Aksi tahun ajaran ${y.name}`}
                              actions={[
                                {
                                  key: 'activate',
                                  label: 'Aktifkan',
                                  iconOnly: true,
                                  icon: <Check size={14} className="icon-green" aria-hidden="true" />,
                                  onClick: () =>
                                    setConfirmState({
                                      title: 'Aktifkan Tahun Ajaran',
                                      message: `Ubah periode aktif menjadi ${y.name} (${y.semester === 'genap' ? 'Genap' : 'Ganjil'})? Rombel aktif dan cakupan Wali Kelas akan mengikuti periode ini.`,
                                      confirmLabel: 'Aktifkan Periode',
                                      onConfirm: () => router.post(`/academic-years/${y.id}/activate`, {}, { preserveScroll: true }),
                                    }),
                                },
                              ]}
                            />
                          ) : (
                            <span className="cell-sub">Sedang aktif</span>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>


            <section className="panel-table" aria-label="Aturan Jam Presensi">
              <div className="panel-table-head">
                <div>
                  <h2 className="panel-table-title">Aturan Jam Masuk &amp; Pulang</h2>
                  <div className="panel-table-meta">Aturan harian atau khusus hari tertentu (misalnya Jumat)</div>
                </div>
                <button type="button" className="btn btn-primary" onClick={openRuleCreate}>
                  <Plus size={18} aria-hidden="true" />
                  <span>Tambah</span>
                </button>
              </div>
              <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel aturan jam presensi">
                <table>
                  <thead>
                    <tr>
                      <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                      <th scope="col">Sasaran</th>
                      <th scope="col">Berlaku Pada</th>
                      <th scope="col">Masuk</th>
                      <th scope="col">Toleransi</th>
                      <th scope="col">Batas Masuk</th>
                      <th scope="col">Mulai Pulang</th>
                      <th scope="col" style={{ textAlign: 'right' }}>Aksi</th>
                    </tr>
                  </thead>
                  <tbody>
                    {rules.map((r, idx) => {
                      const dayLabel = r.dayOfWeek
                        ? `Khusus ${WEEKDAYS.find((d) => d.id === r.dayOfWeek)?.label ?? r.dayOfWeek}`
                        : 'Default Harian';
                      return (
                        <tr key={r.id}>
                          <td className="num">{idx + 1}</td>
                          <td>
                            <span className="status-tag" data-tone={r.targetType === 'teacher' ? 'info' : 'neutral'}>
                              {r.targetType === 'teacher' ? 'Guru' : 'Siswa'}
                            </span>
                          </td>
                          <td style={{ fontWeight: 500 }}>{dayLabel}</td>
                          <td className="num">{r.checkInTime}</td>
                          <td className="num">{r.lateToleranceMinutes} menit</td>
                          <td className="num">{r.checkInCutoffTime}</td>
                          <td className="num">{r.checkOutStartTime}</td>
                          <td style={{ textAlign: 'right', whiteSpace: 'nowrap' }}>
                            <RowActionMenu
                              ariaLabel={`Aksi aturan jam ${r.targetType === 'teacher' ? 'Guru' : 'Siswa'} ${dayLabel}`}
                              actions={[
                                {
                                  key: 'edit',
                                  label: 'Edit',
                                  iconOnly: true,
                                  icon: <PencilSimple size={14} className="icon-amber" aria-hidden="true" />,
                                  onClick: () => openRuleEdit(r),
                                },
                                {
                                  key: 'delete',
                                  label: 'Hapus',
                                  iconOnly: true,
                                  tone: 'danger',
                                  icon: <Trash size={14} aria-hidden="true" />,
                                  onClick: () =>
                                    setConfirmState({
                                      title: 'Hapus Aturan Jam',
                                      message: `Yakin ingin menghapus aturan jam ${r.targetType === 'teacher' ? 'Guru' : 'Siswa'} (${dayLabel})?`,
                                      confirmLabel: 'Hapus Aturan',
                                      danger: true,
                                      onConfirm: () => router.delete(`/attendance-rules/${r.id}`, { preserveScroll: true }),
                                    }),
                                },
                              ]}
                            />
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </section>

            <form onSubmit={submitLocation} className="panel school-profile-body" aria-label="Lokasi Presensi Petugas Piket">
              <div className="panel-table-head" style={{ padding: 0, borderBottom: 0 }}>
                <div>
                  <h2 className="panel-title panel-title-tight">Lokasi Presensi Petugas Piket</h2>
                  <div className="cell-sub">
                    Jika diaktifkan, Petugas Piket hanya dapat memindai QR dan mencatat presensi saat berada di dalam radius koordinat madrasah.
                  </div>
                </div>
                <button
                  type="button"
                  className="btn btn-tonal"
                  disabled={locatingDevice}
                  onClick={handleCaptureCurrentLocation}
                >
                  {locatingDevice ? (
                    <ArrowsClockwise size={16} aria-hidden="true" />
                  ) : (
                    <MapPin size={16} className="icon-teal" aria-hidden="true" />
                  )}
                  <span>{locatingDevice ? 'Membaca GPS...' : 'Gunakan Lokasi Saat Ini'}</span>
                </button>
              </div>

              <div className="field">
                <label className="checkbox-pill" htmlFor="loc-enabled" style={{ width: 'fit-content' }}>
                  <input
                    id="loc-enabled"
                    type="checkbox"
                    checked={locationForm.data.piket_location_enabled}
                    onChange={(e) => locationForm.setData('piket_location_enabled', e.target.checked)}
                  />
                  <span>Aktifkan wajib lokasi GPS untuk Petugas Piket</span>
                </label>
              </div>

              <div className="grid-3">
                <div className="field">
                  <label htmlFor="loc-lat">Garis Lintang (Latitude)</label>
                  <input
                    id="loc-lat"
                    type="number"
                    step="any"
                    className="control-input mono"
                    placeholder="-8.6500000"
                    value={locationForm.data.location_latitude}
                    onChange={(e) => locationForm.setData('location_latitude', e.target.value)}
                  />
                  {locationForm.errors.location_latitude && (
                    <span className="error-msg">{locationForm.errors.location_latitude}</span>
                  )}
                </div>

                <div className="field">
                  <label htmlFor="loc-lng">Garis Bujur (Longitude)</label>
                  <input
                    id="loc-lng"
                    type="number"
                    step="any"
                    className="control-input mono"
                    placeholder="116.5300000"
                    value={locationForm.data.location_longitude}
                    onChange={(e) => locationForm.setData('location_longitude', e.target.value)}
                  />
                  {locationForm.errors.location_longitude && (
                    <span className="error-msg">{locationForm.errors.location_longitude}</span>
                  )}
                </div>

                <div className="field">
                  <label htmlFor="loc-radius">Radius Maksimal (meter)</label>
                  <input
                    id="loc-radius"
                    type="number"
                    min={10}
                    max={5000}
                    className="control-input num"
                    value={locationForm.data.location_radius_meters}
                    onChange={(e) => locationForm.setData('location_radius_meters', Number(e.target.value))}
                  />
                  {locationForm.errors.location_radius_meters && (
                    <span className="error-msg">{locationForm.errors.location_radius_meters}</span>
                  )}
                </div>
              </div>

              {locationHelperMsg && (
                <div className="feedback-card" data-tone={locationHelperMsg.tone} role="status">
                  <MapPin size={18} weight="fill" aria-hidden="true" />
                  <span>{locationHelperMsg.text}</span>
                </div>
              )}

              <div className="form-actions">
                <button type="submit" className="btn btn-primary" disabled={locationForm.processing}>
                  <span>{locationForm.processing ? 'Menyimpan...' : 'Simpan Pengaturan Lokasi'}</span>
                </button>
              </div>
            </form>
          </div>
        )}

        {tab === 'users' && (
          <section className="panel-table" aria-label="Manajemen Akun dan PIN Pemindai QR">
            <div className="panel-table-head">
              <div>
                <h2 className="panel-table-title">Akun Pengguna</h2>
                <div className="panel-table-meta">Kelola akun Super Admin, Petugas Piket, Kepala Madrasah, dan PIN keluar Pemindai QR. Akun guru dikelola dari menu Data Guru.</div>
              </div>
              <button type="button" className="btn btn-primary" onClick={openUserCreate}>
                <Plus size={18} aria-hidden="true" />
                <span>Tambah</span>
              </button>
            </div>
            <div className="table-wrapper" tabIndex={0} role="region" aria-label="Tabel akun pengguna">
              <table>
                <thead>
                  <tr>
                    <th scope="col" style={{ inlineSize: '3.25rem' }}>No</th>
                    <th scope="col">Nama</th>
                    <th scope="col">Nama Pengguna</th>
                    <th scope="col">Peran</th>
                    <th scope="col">PIN Pemindai QR</th>
                    <th scope="col">Status</th>
                    <th scope="col" style={{ textAlign: 'right' }}>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  {users.map((u, idx) => {
                    const isSelf = auth.user?.id === u.id;
                    const actions: RowAction[] = [
                      {
                        key: 'edit',
                        label: 'Edit',
                        iconOnly: true,
                        icon: <PencilSimple size={14} className="icon-amber" aria-hidden="true" />,
                        onClick: () => openUserEdit(u),
                      },
                    ];
                    if (!isSelf) {
                      actions.push({
                        key: 'toggle',
                        label: u.isActive ? 'Nonaktifkan' : 'Aktifkan',
                        iconOnly: true,
                        tone: u.isActive ? 'danger' : 'default',
                        icon: (
                          <Power
                            size={14}
                            className={u.isActive ? 'icon-red' : 'icon-green'}
                            aria-hidden="true"
                          />
                        ),
                        onClick: () =>
                          setConfirmState({
                            title: u.isActive ? 'Nonaktifkan Akun' : 'Aktifkan Akun',
                            message: u.isActive
                              ? `Nonaktifkan akun ${u.name}? Pengguna ini tidak dapat masuk ke sistem sampai diaktifkan kembali.`
                              : `Aktifkan kembali akun ${u.name}?`,
                            confirmLabel: u.isActive ? 'Nonaktifkan' : 'Aktifkan',
                            danger: u.isActive,
                            onConfirm: () => router.post(`/users/${u.id}/toggle-active`, {}, { preserveScroll: true }),
                          }),
                      });
                    }
                    return (
                      <tr key={u.id}>
                        <td className="num">{idx + 1}</td>
                        <td style={{ fontWeight: 600 }}>
                          {u.name}
                          {isSelf && <span className="cell-sub"> (Anda)</span>}
                        </td>
                        <td className="mono" style={{ fontSize: '0.8rem' }}>{u.username}</td>
                        <td>
                          <span className="status-tag" data-tone={u.role === 'admin' || u.role === 'kepala_madrasah' ? 'info' : 'neutral'}>
                            {ROLE_LABELS[u.role]}
                          </span>
                        </td>
                        <td>
                          <span className="status-tag" data-tone={u.hasKioskPin ? 'ok' : 'neutral'}>
                            {u.hasKioskPin ? 'Diatur' : 'Belum diatur'}
                          </span>
                        </td>
                        <td>
                          <span className="status-tag" data-tone={u.isActive ? 'ok' : 'err'}>
                            {u.isActive ? 'Aktif' : 'Nonaktif'}
                          </span>
                        </td>
                        <td style={{ textAlign: 'right', whiteSpace: 'nowrap' }}>
                          <RowActionMenu ariaLabel={`Aksi akun ${u.name}`} actions={actions} />
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </section>
        )}

      </div>

      <NativeDialog
        open={userModalOpen}
        onClose={() => setUserModalOpen(false)}
        title={editingUser ? 'Edit Akun Pengguna' : 'Tambah Akun Pengguna Baru'}
      >
        <form onSubmit={submitUser}>
          <div className="form-stack">
            <div className="form-section">
              <div className="form-section-title">Informasi Akun</div>
              <div className="field">
                <label htmlFor="usr-role">Peran</label>
                <select
                  id="usr-role"
                  className="control-input"
                  value={userForm.data.role}
                  disabled={editingUser !== null && editingUser.id === auth.user?.id}
                  onChange={(e) => userForm.setData('role', e.target.value as Role)}
                >
                  <option value="admin">Super Admin</option>
                  <option value="piket">Petugas Piket</option>
                  <option value="kepala_madrasah">Kepala Madrasah</option>
                </select>
              </div>

              <div className="field">
                <label htmlFor="usr-name">Nama Lengkap</label>
                <input
                  id="usr-name"
                  type="text"
                  className="control-input"
                  value={userForm.data.name}
                  onChange={(e) => userForm.setData('name', e.target.value)}
                  required
                />
                {userForm.errors.name && <span className="error-msg">{userForm.errors.name}</span>}
              </div>

              <div className="field">
                <label htmlFor="usr-username">Nama Pengguna</label>
                <input
                  id="usr-username"
                  type="text"
                  className="control-input mono"
                  placeholder="Contoh: 50202062186002"
                  value={userForm.data.username}
                  onChange={(e) => userForm.setData('username', e.target.value)}
                  autoComplete="off"
                  required
                />
                {userForm.errors.username && <span className="error-msg">{userForm.errors.username}</span>}
              </div>
            </div>

            <div className="form-section">
              <div className="form-section-title">Keamanan Akun</div>
              <div className="grid-2">
                <div className="field">
                  <label htmlFor="usr-pass">
                    Kata Sandi {editingUser ? '(kosongkan jika tidak diubah)' : '(min. 8 karakter)'}
                  </label>
                  <input
                    id="usr-pass"
                    type="password"
                    className="control-input"
                    value={userForm.data.password}
                    onChange={(e) => userForm.setData('password', e.target.value)}
                    required={!editingUser}
                    minLength={8}
                  />
                  {userForm.errors.password && <span className="error-msg">{userForm.errors.password}</span>}
                </div>
                <div className="field">
                  <label htmlFor="usr-pin">
                    PIN Pemindai QR {editingUser ? '(opsional / ganti)' : '(min. 6 digit, opsional)'}
                  </label>
                  <input
                    id="usr-pin"
                    type="password"
                    className="control-input mono"
                    placeholder="6–16 karakter"
                    value={userForm.data.kiosk_pin}
                    onChange={(e) => userForm.setData('kiosk_pin', e.target.value)}
                    minLength={6}
                    maxLength={16}
                    inputMode="numeric"
                  />
                  {userForm.errors.kiosk_pin && <span className="error-msg">{userForm.errors.kiosk_pin}</span>}
                </div>
              </div>
            </div>
          </div>

          <div className="dialog-footer dialog-footer-inline">
            <button type="button" className="btn" onClick={() => setUserModalOpen(false)}>Batal</button>
            <button type="submit" className="btn btn-primary" disabled={userForm.processing}>
              <span>{userForm.processing ? 'Menyimpan...' : 'Simpan Akun'}</span>
            </button>
          </div>
        </form>
      </NativeDialog>

      <NativeDialog
        open={ruleModalOpen}
        onClose={() => setRuleModalOpen(false)}
        title={editingRule ? 'Edit Aturan' : 'Tambah Aturan'}
      >
        <form onSubmit={submitRule}>
          <div className="form-stack-compact">
            <div className="grid-2">
              <div className="field">
                <label htmlFor="rl-target">Sasaran</label>
                <select
                  id="rl-target"
                  className="control-input"
                  value={ruleForm.data.target_type}
                  disabled={editingRule !== null}
                  onChange={(e) => ruleForm.setData('target_type', e.target.value as 'student' | 'teacher')}
                >
                  <option value="student">Siswa</option>
                  <option value="teacher">Guru</option>
                </select>
              </div>
              <div className="field">
                <label htmlFor="rl-day">Hari</label>
                <select
                  id="rl-day"
                  className="control-input"
                  value={ruleForm.data.day_of_week}
                  disabled={editingRule !== null}
                  onChange={(e) => ruleForm.setData('day_of_week', e.target.value)}
                >
                  <option value="">Semua Hari</option>
                  {WEEKDAYS.map((d) => (
                    <option key={d.id} value={String(d.id)}>{d.label}</option>
                  ))}
                </select>
              </div>
            </div>
            <div className="grid-2">
              <div className="field">
                <label htmlFor="rl-in">Jam Masuk</label>
                <TimePickerInput
                  id="rl-in"
                  value={ruleForm.data.check_in_time}
                  onChange={(nextValue) => ruleForm.setData('check_in_time', nextValue)}
                  required
                />
              </div>
              <div className="field">
                <label htmlFor="rl-tol">Toleransi (menit)</label>
                <input
                  id="rl-tol"
                  type="number"
                  min={0}
                  max={120}
                  className="control-input num"
                  value={ruleForm.data.late_tolerance_minutes}
                  onChange={(e) => ruleForm.setData('late_tolerance_minutes', Number(e.target.value))}
                />
              </div>
            </div>
            <div className="grid-2">
              <div className="field">
                <label htmlFor="rl-cut">Batas Masuk</label>
                <TimePickerInput
                  id="rl-cut"
                  value={ruleForm.data.check_in_cutoff_time}
                  onChange={(nextValue) => ruleForm.setData('check_in_cutoff_time', nextValue)}
                  required
                />
                {ruleForm.errors.check_in_cutoff_time && (
                  <span className="error-msg">{ruleForm.errors.check_in_cutoff_time}</span>
                )}
              </div>
              <div className="field">
                <label htmlFor="rl-out">Mulai Pulang</label>
                <TimePickerInput
                  id="rl-out"
                  value={ruleForm.data.check_out_start_time}
                  onChange={(nextValue) => ruleForm.setData('check_out_start_time', nextValue)}
                  required
                />
                {ruleForm.errors.check_out_start_time && (
                  <span className="error-msg">{ruleForm.errors.check_out_start_time}</span>
                )}
              </div>
            </div>
          </div>

          {editingRule === null && (
            <>
              <div className="rule-ops-divider" role="presentation" />

              <div className="rule-ops-section">
                <h3 className="rule-ops-title">Operasional</h3>

                <div className="grid-2">
                  <div className="field">
                    <label htmlFor="rl-tz">Zona Waktu</label>
                    <select
                      id="rl-tz"
                      className="control-input"
                      value={operationalForm.data.timezone}
                      onChange={(e) => operationalForm.setData('timezone', e.target.value)}
                    >
                      <option value="Asia/Jakarta">WIB</option>
                      <option value="Asia/Makassar">WITA</option>
                      <option value="Asia/Jayapura">WIT</option>
                    </select>
                    {operationalForm.errors.timezone && (
                      <span className="error-msg">{operationalForm.errors.timezone}</span>
                    )}
                  </div>
                  <div className="field">
                    <label htmlFor="rl-cooldown">Cooldown Scan (menit)</label>
                    <input
                      id="rl-cooldown"
                      type="number"
                      min={1}
                      max={60}
                      className="control-input num"
                      value={operationalForm.data.scan_cooldown_minutes}
                      onChange={(e) => operationalForm.setData('scan_cooldown_minutes', Number(e.target.value))}
                    />
                    {operationalForm.errors.scan_cooldown_minutes && (
                      <span className="error-msg">{operationalForm.errors.scan_cooldown_minutes}</span>
                    )}
                  </div>
                </div>

                <div className="field">
                  <span className="rule-ops-label">Hari Aktif</span>
                  <div className="rule-day-row" role="group" aria-label="Hari aktif madrasah">
                    {WEEKDAYS.map((day) => (
                      <label key={day.id} className="checkbox-pill checkbox-pill-compact" title={day.label}>
                        <input
                          type="checkbox"
                          checked={operationalForm.data.operational_days.includes(day.id)}
                          onChange={() => toggleDay(day.id)}
                          aria-label={day.label}
                        />
                        <span>{day.label.slice(0, 3)}</span>
                      </label>
                    ))}
                  </div>
                  {operationalForm.errors.operational_days && (
                    <span className="error-msg">{operationalForm.errors.operational_days}</span>
                  )}
                </div>
              </div>
            </>
          )}

          <div className="dialog-footer dialog-footer-inline">
            <button type="button" className="btn" onClick={() => setRuleModalOpen(false)}>Batal</button>
            <button
              type="submit"
              className="btn btn-primary"
              disabled={ruleForm.processing || (editingRule === null && operationalForm.processing)}
            >
              <span>
                {ruleForm.processing || (editingRule === null && operationalForm.processing)
                  ? 'Menyimpan...'
                  : 'Simpan Aturan'}
              </span>
            </button>
          </div>
        </form>
      </NativeDialog>

      <NativeDialog open={yearModalOpen} onClose={() => setYearModalOpen(false)} title="Tambah Tahun Ajaran">
        <form onSubmit={submitYear}>
          <div className="form-stack">
            <div className="grid-2">
              <div className="field">
                <label htmlFor="ay-name">Tahun Ajaran</label>
                <input
                  id="ay-name"
                  type="text"
                  className="control-input num"
                  value={yearForm.data.name}
                  onChange={(e) => yearForm.setData('name', e.target.value)}
                  required
                />
              </div>
              <div className="field">
                <label htmlFor="ay-sem">Semester</label>
                <select
                  id="ay-sem"
                  className="control-input"
                  value={yearForm.data.semester}
                  onChange={(e) => yearForm.setData('semester', e.target.value as 'ganjil' | 'genap')}
                >
                  <option value="ganjil">Ganjil</option>
                  <option value="genap">Genap</option>
                </select>
              </div>
            </div>
            <div className="grid-2">
              <div className="field">
                <label htmlFor="ay-start">Tanggal Mulai</label>
                <DatePickerInput
                  id="ay-start"
                  value={yearForm.data.start_date}
                  onChange={(nextDate) => yearForm.setData('start_date', nextDate)}
                />
              </div>
              <div className="field">
                <label htmlFor="ay-end">Tanggal Selesai</label>
                <DatePickerInput
                  id="ay-end"
                  value={yearForm.data.end_date}
                  onChange={(nextDate) => yearForm.setData('end_date', nextDate)}
                />
              </div>
            </div>
            <label className="checkbox-pill" style={{ justifySelf: 'start' }}>
              <input
                type="checkbox"
                checked={yearForm.data.is_active}
                onChange={(e) => yearForm.setData('is_active', e.target.checked)}
              />
              <span>Langsung aktifkan tahun ajaran ini</span>
            </label>
          </div>
          <div className="dialog-footer dialog-footer-inline">
            <button type="button" className="btn" onClick={() => setYearModalOpen(false)}>Batal</button>
            <button type="submit" className="btn btn-primary" disabled={yearForm.processing}>
              <span>{yearForm.processing ? 'Menyimpan...' : 'Tambahkan'}</span>
            </button>
          </div>
        </form>
      </NativeDialog>

      <NativeDialog
        open={confirmState !== null}
        onClose={() => setConfirmState(null)}
        title={confirmState?.title ?? 'Konfirmasi'}
      >
        <p style={{ margin: 0 }}>{confirmState?.message}</p>
        <div className="dialog-footer dialog-footer-inline">
          <button type="button" className="btn" onClick={() => setConfirmState(null)}>
            Batal
          </button>
          <button
            type="button"
            className={confirmState?.danger ? 'btn btn-danger' : 'btn btn-primary'}
            onClick={() => {
              const fn = confirmState?.onConfirm;
              setConfirmState(null);
              fn?.();
            }}
          >
            <span>{confirmState?.confirmLabel ?? 'Lanjutkan'}</span>
          </button>
        </div>
      </NativeDialog>
    </>
  );
}
