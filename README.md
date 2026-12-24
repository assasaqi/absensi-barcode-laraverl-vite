# PresensiQR

Aplikasi presensi sekolah berbasis **QR Code** untuk guru dan siswa. Dibangun dengan **Laravel 13**, **Inertia.js**, **React**, **TypeScript**, dan **Vite**, serta siap di-deploy ke shared hosting cPanel tanpa memerlukan Node.js di server.

---

## Fitur Utama

- **Pemindaian QR real-time** melalui kamera perangkat (Kiosk) dengan validasi status aktif, hari operasional, hari libur, aturan jam presensi, cooldown scan, dan role petugas.
- **Input dan koreksi kehadiran manual** untuk status Sakit, Izin, Dinas Luar, dan Alpa, lengkap dengan catatan dan validasi.
- **Riwayat harian Guru dan Siswa** dengan filter tanggal, kelas, pencarian, ringkasan status, serta aksi input/edit kehadiran.
- **Ringkasan status otomatis**:
  - `Hadir`, `Terlambat`, `Sakit`, `Izin`, `Dinas Luar`, `Alpa`
  - `Belum Absen` untuk guru yang memiliki jadwal mengajar tetapi belum ada presensi
  - `Tidak Ada Jadwal` untuk guru tanpa jadwal mengajar pada tanggal tersebut
  - `Libur` untuk hari libur nasional, libur sekolah (termasuk rentang tanggal), dan hari non-operasional
- **Generate Alpa otomatis** pada pukul 17:00 sesuai zona waktu sekolah (dijalankan melalui Laravel Scheduler).
- **Ekspor laporan**:
  - Riwayat harian Guru/Siswa ke **PDF** dan **XLSX**
  - Rekap bulanan Admin/Wali Kelas/Kepala Madrasah ke **PDF** dan **XLSX**
  - Kartu QR Guru/Siswa ke **PDF** dan **JPG**
- **Manajemen data master**:
  - Data Guru, Siswa, dan Kelas
  - Impor Excel/CSV dengan template
  - Unduh dan cetak kartu QR
  - Logo sekolah dan identitas kop laporan
- **Jadwal Mengajar dan Jadwal Piket**:
  - Pengelolaan jadwal oleh Admin dan Waka Kurikulum
  - Rekap Jadwal Mengajar dengan kolom kelas yang lebar dan PegID di bawah nama guru
  - Tampilan read-only untuk Petugas Piket dan Kepala Madrasah
- **Pengaturan sistem**:
  - Profil sekolah dan kop laporan
  - Hari operasional, aturan jam presensi, tahun ajaran
  - Hari libur nasional/sekolah termasuk rentang tanggal
  - Akun pengguna dan PIN Kiosk
- **Audit Log** perubahan presensi (Admin & Kepala Madrasah).

---

## Peran dan Hak Akses

| Peran | Akses Utama |
|---|---|
| **Admin (Super Admin)** | Seluruh fitur: Dashboard, Kiosk QR, Riwayat Guru/Siswa, aksi input/edit kehadiran, Rekap Bulanan, Audit Log, Data Master, Jadwal Mengajar & Piket, Pengaturan, Akun & PIN, Hari Libur, Generate Alpa. |
| **Petugas Piket** | Dashboard, Kiosk QR, Riwayat Guru/Siswa beserta aksi **Input Kehadiran** dan **Edit Kehadiran** (status, jam, catatan), ekspor riwayat harian, Rekap Jadwal Mengajar, dan Jadwal Piket (read-only). Tidak dapat mengakses Rekap Bulanan, Audit Log, Data Master, atau Pengaturan. |
| **Wali Kelas** | Dashboard, Riwayat Harian siswa kelas perwalian, input Sakit/Izin siswa perwalian, Rekap Bulanan siswa perwalian, dan Kartu QR kelas perwalian. |
| **Kepala Madrasah** | Pemantauan **read-only**: Dashboard, Riwayat Guru/Siswa beserta ekspor, Rekap Bulanan beserta ekspor, Audit Log, Data Guru (lihat saja), Rekap Jadwal Mengajar, dan Jadwal Piket (read-only). Tidak dapat menginput/mengubah data, memindai QR, atau membuka Pengaturan. |
| **Guru** | Portal **Presensi Saya**: presensi hari ini, riwayat bulanan, jadwal mengajar pribadi, dan ekspor riwayat pribadi. |
| **Waka Kurikulum** | Ditambahkan melalui tugas tambahan guru (`Waka Kurikulum`). Dapat melihat Data Guru dengan edit terbatas (jabatan/tugas tambahan), mengelola Jadwal Mengajar dan Jadwal Piket, serta melihat rekapnya. |

> Catatan: tombol aksi **Input Kehadiran** dan **Edit Kehadiran** pada halaman Riwayat Guru/Siswa tersedia untuk **Admin** dan **Petugas Piket**. Catatan wajib diisi untuk status **Sakit**, **Izin**, dan **Dinas Luar**.

---

## Teknologi

- **Backend:** PHP 8.3+, Laravel 13
- **Frontend:** React 19, TypeScript, Inertia.js, Vite 6
- **UI:** Phosphor Icons, Material Web, CSS kustom responsif dan siap cetak
- **Database:** MySQL/MariaDB (produksi), SQLite didukung untuk pengembangan
- **QR & Laporan:** `chillerlan/php-qrcode`, `html5-qrcode`, `barryvdh/laravel-dompdf`, `openspout/openspout`
- **Pengujian:** PHPUnit 12, Vitest 3

---

## Kebutuhan Sistem

- PHP **8.3 atau lebih baru** dengan ekstensi:
  `pdo_mysql` (atau `pdo_sqlite`), `mbstring`, `openssl`, `fileinfo`, `gd`, `dom`, `xml`, dan `zip`
- Composer
- Node.js **20+** dan npm (untuk build aset lokal)
- MySQL/MariaDB (disarankan untuk produksi)
- HTTPS aktif saat menggunakan kamera Kiosk di produksi

---

## Instalasi Lokal

1. Clone repositori dan masuk ke folder proyek:
   ```bash
   git clone https://github.com/assasaqi/absensi-barcode-laraverl-vite.git
   cd absensi-barcode-laraverl-vite
   ```

2. Install dependensi:
   ```bash
   composer install
   npm install
   ```

3. Siapkan environment:
   ```bash
   copy .env.example .env
   php artisan key:generate
   ```
   Di Linux/macOS gunakan `cp .env.example .env`.

4. Sesuaikan koneksi database di `.env`, lalu buat database. Contoh untuk pengembangan cepat dengan SQLite (buat file database terlebih dahulu):
   ```bash
   # Windows PowerShell
   New-Item -ItemType File -Force database/database.sqlite
   ```
   ```env
   DB_CONNECTION=sqlite
   ```
   Untuk MySQL:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=absen_qrcode
   DB_USERNAME=root
   DB_PASSWORD=
   ```

5. Jalankan migrasi dan data demo:
   ```bash
   php artisan migrate --seed
   ```

6. Build aset frontend:
   ```bash
   npm run build
   ```

7. Jalankan aplikasi:
   ```bash
   php artisan serve
   ```
   Buka `http://localhost:8000`. Untuk mode pengembangan hot reload, jalankan `npm run dev` di terminal terpisah.

---

## Akun Demo (`DatabaseSeeder`)

Gunakan hanya untuk pengembangan/lokal:

| Peran | Username | Password | PIN Kiosk |
|---|---|---|---|
| Admin | `50202062186002` | `demo1234` | `1234` |
| Petugas Piket | `piket` | `demo1234` | `1234` |
| Kepala Madrasah | `196805121995121001` | `demo1234` | - |
| Wali Kelas | `198403152010012014` | `demo1234` | `1234` |
| Guru | `199002082018012007` | `demo1234` | - |

Untuk produksi gunakan `ProductionSeeder` dan atur kredensial awal melalui variabel `INIT_*` di `.env.production.example`.

---

## Perintah Penting

```bash
# TypeScript check
npx tsc --noEmit -p tsconfig.app.json

# Build aset produksi
npm run build

# Tes frontend
npx vitest run

# Tes backend (PHPUnit)
php artisan test

# Jalankan scheduler lokal
php artisan schedule:work
```

### Generate Alpa Otomatis

Command `attendance:generate-absent` dijadwalkan berjalan setiap jam pada pukul **17:00** sesuai zona waktu sekolah dan otomatis melewati hari libur/hari non-operasional. Di server produksi, pastikan cron berikut berjalan setiap menit:

```cron
* * * * * /usr/local/bin/php /home/USER_CPANEL/absen-qrcode/artisan schedule:run >> /dev/null 2>&1
```

---

## Deploy ke cPanel

Panduan lengkap deployment produksi tersedia di [`DEPLOY_CPANEL.md`](DEPLOY_CPANEL.md), mencakup:

- Penempatan dokumen root ke folder `public`
- Konfigurasi `.env` produksi dengan `.env.production.example`
- Migrasi database dan `ProductionSeeder`
- Optimasi cache Laravel
- Cron Job untuk Generate Alpa otomatis
- Checklist verifikasi pasca-deploy

Ringkasan update aplikasi di server setelah mengunggah ZIP:

```bash
cd ~/absen-qrcode
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
```

---

## PWA & Tombol Install

Aplikasi sudah dapat dipasang (*install*) sebagai aplikasi di desktop/HP melalui tombol **Install** di Chrome/Edge atau **Add to Home Screen** di Safari.

- `public/site.webmanifest` — nama, ikon 192×192 dan 512×512 (termasuk `maskable`), `display: standalone`, `start_url: "/"`.
- `public/sw.js` — service worker yang terdaftar di scope `/`; meng-cache aset statis `/build/assets/` dan ikon, tetapi **tidak** meng-cache halaman terautentikasi maupun API presensi.
- `public/offline.html` — halaman statis yang tampil saat koneksi terputus.
- Pendaftaran service worker ada di `resources/js/main.tsx` dan bersifat opsional (jika gagal/tidak didukung, aplikasi tetap berjalan normal).
- `public/.htaccess` mengatur MIME `application/manifest+json` untuk `.webmanifest` dan `Cache-Control: no-cache` untuk `sw.js`.

Syarat agar tombol Install muncul saat produksi:

1. Diakses lewat **HTTPS**.
2. Dipasang di **root domain/subdomain** (bukan subfolder), karena manifest memakai path absolut.
3. File `site.webmanifest`, `sw.js`, `offline.html`, folder `icons/`, `apple-touch-icon.png`, dan favicon ikut terunggah.

Karena data presensi tidak di-cache, aplikasi tetap membutuhkan koneksi ke server agar bisa digunakan.

---

## Struktur Proyek Singkat

```text
app/
  Http/Controllers/     # Controller presensi, laporan, jadwal, data master, pengaturan
  Http/Middleware/      # RoleMiddleware, Inertia shared props, security headers
  Models/               # User, Teacher, Student, Attendance, Holiday, dll.
  Services/             # AttendanceScanService, GenerateAlpaService, TeachingScheduleService
  Support/              # Serializer dan formatter laporan
database/
  migrations/           # Skema database
  seeders/              # DatabaseSeeder (demo) & ProductionSeeder (produksi)
resources/
  js/pages/             # Halaman Inertia React (Dashboard, Kiosk, Reports, dll.)
  js/components/        # Komponen UI (Header, RowActionMenu, Dialog, Print, dll.)
  js/services/          # Helper frontend & tes Vitest
  views/pdf/            # Template PDF laporan dan kartu QR
routes/
  web.php               # Rute aplikasi & pembatasan role
  console.php           # Penjadwalan Generate Alpa otomatis
tests/
  Feature/              # Tes fitur PHPUnit (RBAC, laporan, jadwal, scan, dll.)
```

---

## Catatan Penting

- Jangan commit file `.env`, database lokal, folder `node_modules`, `vendor`, atau berkas ZIP update.
- Pastikan `storage/` dan `bootstrap/cache/` dapat ditulis oleh web server.
- Logo sekolah dilayani melalui rute `/school-logo`, sehingga tidak memerlukan `php artisan storage:link`.
- Pada produksi, aktifkan HTTPS agar kamera Kiosk dan fitur terkait browser dapat berfungsi.
