# Panduan Deploy PresensiQR ke cPanel

Panduan ini mencakup langkah deploy **PresensiQR** (Laravel 13 + Inertia.js + React + MySQL) ke shared hosting cPanel **tanpa memerlukan Node.js di server**.

---

## 1. Prasyarat Hosting cPanel

Pastikan server cPanel memenuhi syarat berikut:

- **PHP versi ≥ 8.3** (atur di menu **Select PHP Version** atau **MultiPHP Manager**) dengan **OPcache aktif**.
- **Ekstensi PHP aktif:** `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` *(wajib untuk cetak QR PDF)*, `dom`, `xml`, dan `zip` *(untuk ekspor/impor `.xlsx` native; jika mati otomatis fallback `.csv`)*.
- **SSL / HTTPS aktif** (AutoSSL / Let's Encrypt) — **wajib** agar kamera QR (`getUserMedia`) dan *Screen Wake Lock* di layar Kiosk dapat digunakan, sekaligus menjadi syarat tombol **Install** PWA muncul.
- **Database MySQL / MariaDB** + user database dengan hak akses **ALL PRIVILEGES**.

---

## 2. Persiapan Paket Upload (di Komputer Lokal)

1. Pastikan aset frontend produksi terbaru sudah dibuild:
   ```bash
   npm run build
   ```
   *(Pastikan folder `public/build/` terisi `manifest.json` dan folder `assets/`.)*

2. Siapkan dependensi PHP produksi (jika cPanel tidak punya akses SSH/Composer, sertakan folder `vendor/` hasil command berikut):
   ```bash
   composer install --no-dev --optimize-autoloader
   ```

3. Kompres folder proyek menjadi file `.zip` dengan **mengecualikan** file/folder lokal berikut:
   - `node_modules/`
   - `.git/`
   - `.env` *(jangan upload `.env` lokal)*
   - `database/database.sqlite`
   - `storage/logs/*.log`
   - `tests/`

---

## 3. Penempatan File di cPanel

> **Penting:** Jangan menaruh folder kode Laravel (`.env`, `app/`, `vendor/`) langsung di dalam `public_html` agar tidak dapat diakses lewat browser.
>
> **Berkas PWA:** pastikan seluruh isi folder `public/` ikut terunggah — khususnya `site.webmanifest`, `sw.js`, `offline.html`, folder `icons/`, `apple-touch-icon.png`, dan favicon. Pemasangan di subfolder (mis. `domain.com/absen`) tidak didukung karena manifest memakai path absolut (`/`).

### Opsi A — Subdomain (Disarankan, mis. `absensi.sekolahanda.sch.id`)
1. Unggah dan ekstrak file `.zip` ke `/home/USER_CPANEL/absen-qrcode`.
2. Di cPanel menu **Domains**, buat subdomain `absensi.sekolahanda.sch.id` dan arahkan **Document Root** langsung ke:
   ```text
   /home/USER_CPANEL/absen-qrcode/public
   ```

### Opsi B — Domain Utama (`public_html`)
1. Unggah dan ekstrak kode aplikasi ke `/home/USER_CPANEL/absen-qrcode`.
2. Pindahkan seluruh isi folder `/home/USER_CPANEL/absen-qrcode/public/` (termasuk `.htaccess` dan `build/`) ke `/home/USER_CPANEL/public_html/`.
3. Ubah 3 baris path pada `/home/USER_CPANEL/public_html/index.php` menjadi:
   ```php
   if (file_exists($maintenance = __DIR__.'/../absen-qrcode/storage/framework/maintenance.php')) {
       require $maintenance;
   }
   require __DIR__.'/../absen-qrcode/vendor/autoload.php';
   $app = require_once __DIR__.'/../absen-qrcode/bootstrap/app.php';
   ```

---

## 4. Konfigurasi `.env`, Database & Migrasi

1. Di `/home/USER_CPANEL/absen-qrcode`, salin `.env.production.example` menjadi `.env`.
2. Edit `.env`: isi `APP_URL` (`https://...`), `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, serta `INIT_SCHOOL_*` dan `INIT_ADMIN_*` untuk akun Super Admin awal.
   - Template produksi sudah memakai `SESSION_DRIVER=file`, `CACHE_STORE=file`, dan `QUEUE_CONNECTION=sync` agar beban tulis-baca sesi/cache tidak membebani MySQL shared hosting. Jika hosting menyediakan APCu/Redis dan Anda ingin memakainya, ganti `CACHE_STORE` sesuai ekstensi yang aktif.
   - Jadwal mengajar diisi manual oleh admin melalui menu **Data → Jadwal Mengajar** (guru, hari, mapel, kelas, jam ke, keterangan). Generate Alpa hanya menandai guru yang memiliki jadwal pada hari tersebut berdasarkan data jadwal di database aplikasi ini.
3. Pastikan izin folder `storage/` dan `bootstrap/cache/` dapat ditulis (`chmod -R 775 storage bootstrap/cache`).
4. Jalankan perintah berikut melalui **Terminal cPanel / SSH**:
   ```bash
   cd ~/absen-qrcode
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --class=ProductionSeeder --force
   php artisan optimize
   ```
   *(Catatan: tidak perlu menjalankan `php artisan storage:link` karena logo sekolah dilayani melalui rute aman `/school-logo`. `php artisan optimize` sekarang berhasil penuh termasuk `route:cache`, `config:cache`, dan `view:cache`.)*
5. Pastikan `public/.htaccess` ikut terunggah. File ini sudah mengatur cache 1 tahun untuk aset ber-hash di `public/build/assets/`, kompresi gzip/brotli, MIME `application/manifest+json` untuk `.webmanifest`, dan `Cache-Control: no-cache` untuk `sw.js`. Di cPanel, pastikan modul `mod_headers`, `mod_mime`, `mod_deflate`, dan (jika tersedia) `mod_brotli` aktif.
6. Setelah `ProductionSeeder` selesai, hapus baris `INIT_ADMIN_PASSWORD` dan `INIT_ADMIN_KIOSK_PIN` dari file `.env`.

### Update aplikasi di server (setelah unggah ZIP update)
```bash
cd ~/absen-qrcode
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
```
Pastikan tidak ada file `public/hot` di server; file itu hanya untuk mode pengembangan lokal.

---

## 5. Setup Cron Job (Auto-Alpa Harian)

Agar penutupan harian otomatis (pukul 17:00 sesuai zona waktu di **Pengaturan → Operasional**) berjalan otomatis:

1. Buka menu **Cron Jobs** di cPanel.
2. Pilih jadwal **Once Per Minute (`* * * * *`)**.
3. Masukkan perintah berikut (sesuaikan path PHP 8.3 dan username cPanel Anda):
   ```cron
   * * * * * /usr/local/bin/php /home/USER_CPANEL/absen-qrcode/artisan schedule:run >> /dev/null 2>&1
   ```

---

## 6. Checklist Verifikasi Pasca-Deploy

- [ ] Buka `https://domain-anda/login` — pastikan ikon gembok HTTPS aktif dan tidak ada error di Console browser.
- [ ] Masuk dengan akun Super Admin dari `ProductionSeeder`, lalu buka **Pengaturan → Profil Sekolah** untuk melengkapi identitas & mengunggah **Logo Sekolah**.
- [ ] Buka **Pengaturan → Akun & PIN Kiosk** untuk membuat akun **Petugas Piket**, **Kepala Madrasah**, dan **Wali Kelas** serta mengganti password/PIN awal.
- [ ] Buka **Data Master & QR** untuk menambahkan Kelas, Guru, dan Siswa (atau impor via Excel/CSV), lalu uji **Unduh PDF Kartu QR**.
- [ ] Buka **Kiosk Scanner** menggunakan akun `piket`, aktifkan kamera, dan uji pemindaian QR.
- [ ] Uji PWA: buka DevTools → **Application** → **Manifest** (nama, ikon 192/512, `display: standalone`) dan **Service Workers** (`/sw.js` berstatus *activated*, scope `/`). Muat ulang halaman, lalu pastikan tombol **Install** muncul di address bar Chrome/Edge. Pastikan `https://domain-anda/site.webmanifest` mengembalikan `Content-Type: application/manifest+json` dan `https://domain-anda/sw.js` mengembalikan `Cache-Control: no-cache`.
