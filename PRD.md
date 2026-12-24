# Product Requirements Document (PRD) — PresensiQR

## 1. Informasi Dokumen

| Item | Keterangan |
|---|---|
| **Nama Produk** | PresensiQR |
| **Versi Produk** | 1.2 |
| **Versi Dokumen** | 1.0 |
| **Tanggal** | 20 Desember 2026 |
| **Status** | Baseline Produk & Rencana Pengembangan |
| **Platform** | Web Application (Responsif, Desktop & Mobile) |
| **Stack** | Laravel 13, Inertia.js, React 19, TypeScript, Vite, MySQL/MariaDB |
| **Target Pengguna** | Sekolah / Madrasah (Admin, Petugas Piket, Wali Kelas, Guru, Waka Kurikulum, Kepala Madrasah) |

---

## 2. Ringkasan Eksekutif

**PresensiQR** adalah aplikasi presensi sekolah berbasis QR Code yang digunakan untuk mencatat kehadiran guru dan siswa secara real-time melalui Kiosk pemindai, mengelola ketidakhadiran (Sakit, Izin, Dinas Luar, Alpa), serta menghasilkan riwayat dan rekap laporan dalam format PDF/XLSX.

Aplikasi dirancang untuk kebutuhan operasional sekolah harian dengan pembagian peran yang jelas, aturan presensi yang dapat dikonfigurasi, dukungan hari libur nasional/sekolah, integrasi jadwal mengajar guru, dan tampilan yang siap digunakan di desktop maupun perangkat mobile.

---

## 3. Latar Belakang & Permasalahan

### 3.1 Latar Belakang

Pencatatan presensi manual di sekolah rawan keterlambatan rekap, kesalahan input, kehilangan data, serta sulit dipantau secara real-time oleh petugas piket, wali kelas, dan pimpinan sekolah. Dibutuhkan sistem presensi yang:

- Cepat dan akurat saat guru/siswa datang dan pulang.
- Dapat membedakan keterlambatan berdasarkan aturan jam sekolah.
- Mencatat ketidakhadiran dengan alasan yang jelas dan audit trail.
- Menghasilkan laporan harian dan bulanan yang siap cetak.
- Tetap dapat dioperasikan di shared hosting cPanel tanpa server Node.js.

### 3.2 Permasalahan yang Diselesaikan

| Masalah | Solusi PresensiQR |
|---|---|
| Presensi manual lambat dan rawan salah catat | Pemindaian QR di Kiosk dengan status otomatis |
| Guru/siswa sakit atau izin tidak tercatat rapi | Input/edit kehadiran dengan status, catatan wajib, dan audit log |
| Rekap harian/bulanan memakan waktu | Riwayat harian dan rekap bulanan dengan ekspor PDF/XLSX |
| Data guru tanpa jadwal mengajar ikut dianggap belum hadir | Status `Tidak Ada Jadwal` dan Generate Alpa hanya untuk guru berjadwal |
| Hari libur tetap memunculkan status belum absen/alpa | Status `Libur` untuk hari libur nasional, libur sekolah, dan hari non-operasional |
| Petugas piket kesulitan mengoreksi data saat bertugas | Petugas piket dapat menginput dan mengedit kehadiran guru/siswa |

---

## 4. Tujuan Produk

### 4.1 Tujuan Utama

1. Menyediakan pencatatan presensi guru dan siswa yang cepat, akurat, dan dapat diaudit.
2. Mempermudah Petugas Piket dan Admin mengelola ketidakhadiran serta koreksi presensi.
3. Menyediakan laporan harian dan bulanan yang siap dicetak/diekspor.
4. Mendukung pengelolaan data master, jadwal mengajar, jadwal piket, dan pengaturan sekolah.
5. Menjaga keamanan akses melalui pembagian peran dan pembatasan data per kelas perwalian.

### 4.2 Sasaran Terukur (KPI)

| Sasaran | Indikator Keberhasilan |
|---|---|
| Kecepatan pencatatan | Satu pemindaian QR diproses dan ditampilkan hasilnya dalam < 3 detik |
| Akurasi data | Tidak ada duplikasi presensi per guru/siswa per tanggal |
| Kelengkapan laporan | Riwayat Guru/Siswa dan Rekap Bulanan dapat diekspor PDF/XLSX |
| Kepatuhan proses | Seluruh perubahan manual/koreksi tercatat di `attendance_logs` |
| Ketersediaan operasional | Aplikasi berjalan di cPanel shared hosting tanpa Node.js |
| Kualitas rilis | Seluruh tes PHPUnit, Vitest, typecheck TypeScript, dan build produksi lulus |

---

## 5. Ruang Lingkup Produk

### 5.1 In Scope

- Autentikasi username/password dan manajemen sesi.
- Role & permission: Admin, Petugas Piket, Wali Kelas, Guru, Waka Kurikulum, Kepala Madrasah.
- Dashboard presensi hari ini.
- Kiosk pemindaian QR real-time dan API presensi hari ini.
- Input manual, edit kehadiran, edit catatan, dan Generate Alpa.
- Aturan presensi per tipe (Guru/Siswa) dan per hari.
- Hari libur nasional/sekolah termasuk rentang tanggal.
- Riwayat harian Guru dan Siswa, ringkasan status, serta ekspor PDF/XLSX.
- Rekap bulanan Admin/Wali Kelas dan ekspor PDF/XLSX.
- Audit log perubahan presensi.
- Data Guru, Siswa, Kelas, dan impor Excel/CSV.
- Kartu QR (tampilan, ekspor PDF, unduh JPG).
- Jadwal Mengajar dan Jadwal Piket.
- Portal Guru (Presensi Saya).
- Pengaturan sekolah, operasional, aturan presensi, tahun ajaran, pengguna, dan PIN Kiosk.
- Generate Alpa otomatis terjadwal pukul 17:00 zona waktu sekolah.
- Antarmuka responsif desktop/mobile dan gaya cetak/PDF.
- Dukungan PWA *installable*: web app manifest, ikon 192/512, service worker untuk cache aset statis dan halaman offline statis (tanpa cache data presensi).

### 5.2 Out of Scope (Saat Ini)

- Integrasi pembayaran/SPP atau modul keuangan.
- Notifikasi WhatsApp/SMS/Push ke orang tua.
- Aplikasi mobile native (Android/iOS).
- Mode offline penuh (cache data presensi); PWA hanya untuk pemasangan aplikasi dan cache aset statis.
- Absensi berbasis NFC, sidik jari, atau wajah.
- Integrasi Dapodik/EMIS.
- Multi-sekolah/tenant dalam satu instalasi.
- Perhitungan jam mengajar untuk penggajian.
- Penilaian/e-rapor.
- Integrasi jadwal piket ke logika presensi/Generate Alpa (jadwal mengajar menjadi acuan utama).

---

## 6. Persona & Peran Pengguna

| Peran | Deskripsi | Kebutuhan Utama |
|---|---|---|
| **Admin (Super Admin)** | Operator sekolah/TU yang mengelola sistem | Kontrol penuh data master, pengaturan, laporan, koreksi presensi, dan akun |
| **Petugas Piket** | Guru/staf yang bertugas di kiosk dan pencatatan harian | Scan QR, memantau presensi hari ini, menginput/mengedit ketidakhadiran, melihat rekap jadwal |
| **Wali Kelas** | Guru yang bertanggung jawab atas satu kelas perwalian | Memantau presensi siswa kelasnya, input Sakit/Izin siswa perwalian, rekap bulanan kelas |
| **Guru** | Pengguna dengan akun guru | Melihat presensi pribadi, jadwal mengajar pribadi, dan mengekspor riwayat pribadi |
| **Waka Kurikulum** | Guru dengan tugas tambahan `Waka Kurikulum` | Mengelola Jadwal Mengajar dan Jadwal Piket, melihat Data Guru dengan edit terbatas |
| **Kepala Madrasah** | Pimpinan madrasah yang memantau presensi dan kehadiran | Memantau riwayat guru/siswa, audit log, rekap jadwal mengajar, serta jadwal piket secara read-only tanpa mengubah data |

---

## 7. Hak Akses (Permission Matrix)

| Modul / Aksi | Admin | Piket | Kepala Madrasah | Wali Kelas | Guru | Waka Kurikulum |
|---|---|---|---|---|---|---|
| Dashboard | Ya | Ya | Tidak | Ya | Tidak | Tidak |
| Kiosk QR & Scan | Ya | Ya | Tidak | Tidak | Tidak | Tidak |
| API Presensi Hari Ini | Ya | Ya | Tidak | Ya (terbatas) | Tidak | Tidak |
| Riwayat Guru | Ya | Ya | Ya | Tidak | Tidak | Tidak |
| Riwayat Siswa | Ya | Ya | Ya | Ya (kelas perwalian) | Tidak | Tidak |
| Input Kehadiran Manual | Ya | Ya | Tidak | Ya (Sakit/Izin siswa perwalian) | Tidak | Tidak |
| Edit Kehadiran (status/jam/catatan) | Ya | Ya | Tidak | Tidak | Tidak | Tidak |
| Edit Catatan Saja | Ya | Ya | Tidak | Tidak | Tidak | Tidak |
| Generate Alpa Otomatis | Ya | Tidak | Tidak | Tidak | Tidak | Tidak |
| Rekap Bulanan | Ya | Tidak | Tidak | Ya (kelas perwalian) | Tidak | Tidak |
| Audit Log | Ya | Tidak | Ya | Tidak | Tidak | Tidak |
| Data Guru | Ya (penuh) | Tidak | Tidak | Tidak | Tidak | Ya (edit terbatas) |
| Data Siswa & Kelas | Ya | Tidak | Tidak | Tidak | Tidak | Tidak |
| Kartu QR | Ya | Tidak | Tidak | Ya (halaman & PDF siswa perwalian) | Tidak | Tidak |
| Jadwal Mengajar (kelola) | Ya | Tidak | Tidak | Tidak | Tidak | Ya |
| Rekap Jadwal Mengajar | Ya | Ya | Ya | Tidak | Tidak | Ya |
| Jadwal Piket (kelola) | Ya | Tidak | Tidak | Tidak | Tidak | Ya |
| Jadwal Piket (lihat) | Ya | Ya | Ya | Tidak | Tidak | Ya |
| Pengaturan & Akun | Ya | Tidak | Tidak | Tidak | Tidak | Tidak |
| Portal Presensi Saya | Tidak | Tidak | Tidak | Tidak | Ya | Tidak |

---

## 8. Kebutuhan Fungsional

### 8.1 Autentikasi & Sesi

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-AUTH-01 | Pengguna dapat login menggunakan username dan password. | Must |
| FR-AUTH-02 | Pengguna nonaktif tidak dapat mengakses aplikasi. | Must |
| FR-AUTH-03 | Pengguna diarahkan ke halaman awal sesuai role setelah login: Admin/Petugas Piket/Wali Kelas ke Dashboard, Guru ke Portal Guru, dan Kepala Madrasah ke Riwayat Harian. | Must |
| FR-AUTH-04 | Logout menghapus sesi aktif. | Must |
| FR-AUTH-05 | Kiosk dilindungi PIN untuk keluar dari mode kiosk jika diaktifkan. | Should |
| FR-AUTH-06 | Akses route dibatasi berdasarkan role di backend, bukan hanya penyembunyian menu di UI. | Must |

### 8.2 Dashboard

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-DASH-01 | Menampilkan daftar guru dan siswa beserta status presensi hari ini. | Must |
| FR-DASH-02 | Menampilkan KPI ringkasan kehadiran hari ini (hadir, terlambat, sakit, izin, dinas, alpa, belum absen, libur). | Must |
| FR-DASH-03 | Menampilkan banner hari libur jika hari ini merupakan hari libur aktif. | Must |
| FR-DASH-04 | Wali Kelas hanya melihat data siswa pada kelas perwaliannya. | Must |
| FR-DASH-05 | Mendukung tampilan desktop dan mobile. | Must |

### 8.3 Kiosk & Pemindaian QR

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-KIOSK-01 | Kiosk dapat memindai QR Code guru/siswa menggunakan kamera perangkat melalui HTTPS. | Must |
| FR-KIOSK-02 | Token QR tidak boleh diekspos ke UI Kiosk. | Must |
| FR-KIOSK-03 | Token QR tidak dikenal ditolak dengan pesan jelas. | Must |
| FR-KIOSK-04 | Guru/siswa nonaktif ditolak. | Must |
| FR-KIOSK-05 | Pemindaian ditolak pada hari libur, hari non-operasional, atau jika aturan presensi belum diatur. | Must |
| FR-KIOSK-06 | Guru tanpa jadwal mengajar pada hari tersebut ditolak dengan pesan `Tidak Ada Jadwal Mengajar`. | Must |
| FR-KIOSK-07 | Scan pertama menghasilkan check-in dengan status `hadir` atau `terlambat` berdasarkan aturan toleransi. | Must |
| FR-KIOSK-08 | Scan berikutnya mencatat check-out jika sudah melewati `check_out_start_time`. | Must |
| FR-KIOSK-09 | Cooldown scan mencegah pemindaian ganda dalam interval yang dikonfigurasi. | Must |
| FR-KIOSK-10 | Status Sakit/Izin/Dinas yang sudah tercatat tidak dapat ditimpa oleh scan QR. | Must |
| FR-KIOSK-11 | Status Alpa dapat digantikan oleh check-in QR dengan log `alpa_override`. | Must |
| FR-KIOSK-12 | Menampilkan umpan balik visual dan suara atas hasil scan (berhasil/gagal/peringatan). | Should |
| FR-KIOSK-13 | API presensi hari ini mendukung polling ringan/ETag untuk pembaruan data Kiosk. | Should |

### 8.4 Presensi Manual & Koreksi Kehadiran

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-ATT-01 | Admin dan Petugas Piket dapat menginput ketidakhadiran guru/siswa pada tanggal yang dipilih di halaman Riwayat. | Must |
| FR-ATT-02 | Status input manual yang tersedia: `sakit`, `izin`, `dinas`, `alpa`. | Must |
| FR-ATT-03 | Status `dinas` hanya untuk guru. | Must |
| FR-ATT-04 | Catatan wajib diisi untuk status `sakit`, `izin`, dan `dinas`. | Must |
| FR-ATT-05 | Satu guru/siswa hanya boleh memiliki satu presensi per tanggal. Input manual pada data yang sudah ada harus diedit melalui aksi edit. | Must |
| FR-ATT-06 | Admin dan Petugas Piket dapat mengedit kehadiran: status, jam masuk, jam pulang, dan catatan. | Must |
| FR-ATT-07 | Alasan koreksi wajib dikirim untuk jejak audit. | Must |
| FR-ATT-08 | Petugas Piket dapat mengedit kehadiran pada halaman Riwayat Guru dan Riwayat Siswa dengan fitur yang sama seperti Admin. | Must |
| FR-ATT-09 | Wali Kelas hanya dapat menginput status `sakit`/`izin` untuk siswa pada kelas perwaliannya. | Must |
| FR-ATT-10 | Setiap input manual dan koreksi dicatat ke `attendance_logs` (aktor, aksi, nilai lama, nilai baru, alasan, waktu). | Must |
| FR-ATT-11 | Endpoint edit catatan tetap tersedia untuk Admin/Piket, termasuk validasi catatan wajib. | Should |
| FR-ATT-12 | Generate Alpa otomatis hanya berjalan untuk hari operasional dan bukan hari libur. | Must |
| FR-ATT-13 | Generate Alpa otomatis hanya menandai guru yang memiliki jadwal mengajar pada tanggal tersebut dan siswa aktif yang belum memiliki presensi. | Must |
| FR-ATT-14 | Generate Alpa otomatis dijalankan scheduler pukul 17:00 waktu sekolah. | Must |

### 8.5 Aturan Presensi & Hari Libur

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-RULE-01 | Aturan presensi dapat diatur per target (guru/siswa) dan per hari (1–7) atau default `day_of_week = null`. | Must |
| FR-RULE-02 | Aturan mencakup jam mulai absen masuk, toleransi keterlambatan, batas akhir absen masuk (cutoff), dan jam mulai absen pulang. | Must |
| FR-RULE-03 | Hari operasional sekolah dapat dikonfigurasi (Senin–Minggu). | Must |
| FR-RULE-04 | Hari libur dapat berupa libur nasional atau libur sekolah. | Must |
| FR-RULE-05 | Hari libur mendukung rentang tanggal (`date` s.d. `end_date`). | Must |
| FR-RULE-06 | Rentang hari libur yang beririsan ditolak saat pembuatan data baru. | Must |
| FR-RULE-07 | Zona waktu sekolah dapat dikonfigurasi. | Must |

### 8.6 Riwayat Harian (Guru & Siswa)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-REP-01 | Admin, Petugas Piket, Kepala Madrasah, dan Wali Kelas dapat membuka halaman Riwayat Harian. | Must |
| FR-REP-02 | Filter berdasarkan tanggal, target (guru/siswa), kelas (untuk siswa), dan pencarian nama/NIP/NISN. | Must |
| FR-REP-03 | Menampilkan kolom nama, NISN (siswa), L/P (siswa), jabatan/kelas, jam masuk, jam pulang, status, dan catatan. | Must |
| FR-REP-04 | Status guru tanpa presensi dibedakan menjadi `Belum Absen` (punya jadwal mengajar) dan `Tidak Ada Jadwal` (tidak punya jadwal mengajar). | Must |
| FR-REP-05 | Status tanpa presensi pada hari libur/non-operasional ditampilkan sebagai `Libur`. | Must |
| FR-REP-06 | Data presensi yang sudah ada tetap menampilkan status aslinya meskipun tanggal tersebut libur. | Must |
| FR-REP-07 | Menampilkan kolom Aksi untuk Admin dan Petugas Piket: `Edit Kehadiran` jika sudah ada data, `Input Kehadiran` jika belum ada. | Must |
| FR-REP-08 | Petugas Piket dapat menginput dan mengedit kehadiran guru dan siswa dari halaman ini. | Must |
| FR-REP-09 | Ringkasan bawah tabel menampilkan hitungan status termasuk `Libur` dan `Tidak Ada Jadwal`. | Must |
| FR-REP-10 | Ekspor riwayat harian ke PDF dan XLSX dengan ringkasan status yang sesuai. | Must |
| FR-REP-11 | Wali Kelas hanya dapat mengakses data siswa kelas perwaliannya. | Must |
| FR-REP-12 | Menyediakan tampilan cetak dengan kop sekolah, tanda tangan, dan border hitam konsisten. | Must |

### 8.7 Rekap Bulanan & Audit Log

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-MON-01 | Admin dapat melihat Rekap Bulanan Guru dan Siswa; Wali Kelas hanya siswa kelas perwalian. | Must |
| FR-MON-02 | Rekap berbentuk matriks tanggal 1–akhir bulan dengan kode status (Hadir, Terlambat, Sakit, Izin, Dinas, Alpa, Libur). | Must |
| FR-MON-03 | Admin dapat mengekspor Rekap Bulanan Guru dan Siswa ke PDF/XLSX. | Must |
| FR-MON-04 | Ekspor PDF Rekap Bulanan Guru menghasilkan halaman riwayat harian per guru aktif (portrait). | Must |
| FR-MON-05 | Ekspor PDF Rekap Bulanan Siswa membutuhkan entitas siswa dan menghasilkan matriks landscape. | Must |
| FR-LOG-01 | Admin dan Kepala Madrasah dapat melihat Audit Log perubahan presensi (maksimal 200 entri terbaru). | Must |
| FR-LOG-02 | Audit Log dapat difilter berdasarkan jenis aksi dan kata kunci. | Should |
| FR-LOG-03 | Menampilkan perubahan nilai lama ke nilai baru, aktor, alasan, dan waktu. | Must |

### 8.8 Data Master

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-MST-01 | Admin dapat mengelola Data Guru: tambah, ubah, nonaktifkan, hapus, buat akun guru, regenerate QR, unduh kartu QR JPG. | Must |
| FR-MST-02 | Admin dapat mengelola Data Siswa: tambah, ubah, nonaktifkan, hapus, regenerate QR, unduh kartu QR JPG. | Must |
| FR-MST-03 | Data siswa mencakup NISN, NIS, nama, jenis kelamin, kelas, kontak orang tua, status aktif, dan QR token. | Must |
| FR-MST-04 | Admin dapat mengelola Data Kelas termasuk wali kelas dan tahun ajaran. | Must |
| FR-MST-05 | Admin dapat mengimpor Data Guru dan Siswa dari template Excel/CSV. | Must |
| FR-MST-06 | Admin dapat melihat halaman Kartu QR dan mengekspor kartu QR dalam format PDF. | Must |
| FR-MST-07 | Wali Kelas dapat melihat/mengekspor kartu QR siswa pada kelas perwaliannya. | Must |
| FR-MST-08 | Waka Kurikulum dapat mengelola Data Guru terbatas pada jabatan dan tugas tambahan. | Must |
| FR-MST-09 | Tugas tambahan guru disimpan sebagai array JSON dan dapat dipilih melalui dropdown, termasuk `Waka Kurikulum` dan `Guru Piket`. | Must |
| FR-MST-10 | Kepala Madrasah tidak dapat mengakses halaman Data Guru, Data Siswa, maupun Data Kelas. | Must |

### 8.9 Jadwal Mengajar & Jadwal Piket

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-SCH-01 | Admin dan Waka Kurikulum dapat membuat, mengubah, dan menghapus Jadwal Mengajar. | Must |
| FR-SCH-02 | Data Jadwal Mengajar mencakup guru, hari, mata pelajaran, kelas, jam ke, dan keterangan. | Must |
| FR-SCH-03 | Admin, Petugas Piket, Waka Kurikulum, dan Kepala Madrasah dapat melihat Rekap Jadwal Mengajar. | Must |
| FR-SCH-04 | Rekap Jadwal Mengajar menampilkan PegID di bawah nama guru, tanpa kolom PegID terpisah. | Must |
| FR-SCH-05 | Kolom `Kelas yang Diajar` pada rekap mendapat ruang lebar untuk menampung banyak data kelas/mapel. | Must |
| FR-SCH-06 | Admin dan Waka Kurikulum dapat mengelola Jadwal Piket (guru, hari, jam masuk, jam pulang, kegiatan). | Must |
| FR-SCH-07 | Petugas Piket dan Kepala Madrasah hanya dapat melihat Jadwal Piket (read-only). | Must |
| FR-SCH-08 | Apakah guru memiliki jadwal mengajar pada suatu tanggal ditentukan dari `day_of_week` pada Jadwal Mengajar. | Must |

### 8.10 Portal Guru (Presensi Saya)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-GURU-01 | Guru hanya dapat melihat data presensi miliknya sendiri. | Must |
| FR-GURU-02 | Menampilkan status hari ini, riwayat bulanan, dan jadwal mengajar pribadi. | Must |
| FR-GURU-03 | Status hari ini menampilkan `Libur` pada hari libur/non-operasional, `Tidak Ada Jadwal` jika tidak ada jadwal mengajar, `Belum Absen` jika ada jadwal tetapi belum presensi, atau status presensi aktual. | Must |
| FR-GURU-04 | Guru dapat mengekspor riwayat presensi pribadi. | Must |

### 8.11 Pengaturan Sistem

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-SET-01 | Admin dapat mengatur identitas sekolah: nama, NPSN, alamat, nama/NIP kepala sekolah, logo, dan zona waktu. | Must |
| FR-SET-02 | Admin dapat mengatur hari operasional, aturan presensi, dan cooldown scan. | Must |
| FR-SET-03 | Admin dapat mengelola tahun ajaran dan mengaktifkan salah satunya. | Must |
| FR-SET-04 | Admin dapat mengelola hari libur nasional/sekolah beserta rentang tanggal. | Must |
| FR-SET-05 | Admin dapat mengelola akun Admin/Piket/Kepala Madrasah, password, status aktif, dan PIN Kiosk. | Must |
| FR-SET-06 | Akun guru dan wali kelas dikelola melalui Data Guru. | Must |
| FR-SET-07 | Logo sekolah dilayani melalui rute terproteksi `/school-logo`. | Must |

### 8.12 PWA & Pemasangan Aplikasi

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-PWA-01 | Aplikasi menyediakan `site.webmanifest` berisi `name`, `short_name`, `id`, `start_url: "/"`, `scope: "/"`, `display: standalone`, warna tema, serta ikon 192×192 dan 512×512 (termasuk `maskable`). | Must |
| FR-PWA-02 | Halaman memuat link manifest, `theme-color`, `apple-touch-icon` 180×180, dan favicon. | Must |
| FR-PWA-03 | Service worker `/sw.js` terdaftar di scope `/` dan menangani event `fetch`: cache-first untuk aset statis `/build/assets/` dan ikon, network-first untuk manifest, serta fallback halaman offline statis `/offline.html` untuk navigasi. | Must |
| FR-PWA-04 | Service worker tidak boleh meng-cache halaman HTML terautentikasi, respons Inertia, endpoint `/api/*`, maupun permintaan non-GET. | Must |
| FR-PWA-05 | Kegagalan pendaftaran service worker tidak boleh mengganggu fungsi aplikasi. | Should |
| FR-PWA-06 | Pada produksi Apache/cPanel, `.webmanifest` dilayani sebagai `application/manifest+json` dan `sw.js` dikirim dengan `Cache-Control: no-cache`. | Must |
| FR-PWA-07 | Aplikasi dipasang di root domain/subdomain agar manifest, ikon, dan scope service worker bekerja; pemasangan di subfolder berada di luar dukungan. | Must |

---

## 9. Aturan Bisnis Status Kehadiran

| Status | Kode | Kapan Muncul | Catatan |
|---|---|---|---|
| Hadir | `hadir` | Check-in QR ≤ jam masuk + toleransi | Otomatis dari scan |
| Terlambat | `terlambat` | Check-in QR > jam masuk + toleransi dan ≤ cutoff | Otomatis dari scan |
| Sakit | `sakit` | Input manual / edit | Catatan wajib |
| Izin | `izin` | Input manual / edit | Catatan wajib |
| Dinas Luar | `dinas` | Input manual / edit khusus guru | Catatan wajib |
| Alpa | `alpa` | Generate Alpa atau input manual/edit | Dapat di-override oleh check-in QR |
| Belum Absen | Tampilan | Guru berjadwal mengajar, belum ada presensi | Tidak disimpan sebagai status DB |
| Tidak Ada Jadwal | Tampilan | Guru tidak berjadwal mengajar pada tanggal tersebut, belum ada presensi | Tidak disimpan sebagai status DB |
| Libur | Tampilan | Tanggal merupakan hari libur aktif atau bukan hari operasional, belum ada presensi | Tidak disimpan sebagai status DB |

### 9.1 Urutan Evaluasi Scan QR

1. Identifikasi entitas berdasarkan `qr_token`.
2. Verifikasi status aktif entitas.
3. Cek hari libur nasional/sekolah/sekolah aktif dan hari operasional.
4. Cari aturan presensi harian atau default; tolak jika tidak ada.
5. Khusus guru: wajib memiliki jadwal mengajar pada hari tersebut.
6. Dalam transaksi database dengan row lock:
   - Tolak jika sudah tercatat Sakit/Izin/Dinas.
   - Check-in jika belum ada data atau status Alpa.
   - Cek cooldown scan.
   - Tolak jika sudah check-out.
   - Tolak check-out sebelum `check_out_start_time`.
   - Catat check-out.
7. Setiap override Alpa dicatat sebagai log `alpa_override`.

### 9.2 Aturan Tambahan

- Satu kombinasi `(date, attendable_type, attendable_id)` unik di tabel `attendances`.
- Perubahan status, jam, atau catatan wajib melalui validasi backend.
- Hapus presensi tidak disediakan melalui UI operasional; koreksi dilakukan dengan mengubah data dan tercatat di audit log.
- Status `Tidak Ada Jadwal` dan `Libur` hanya berlaku pada tampilan laporan/ringkasan; presensi aktual yang sudah tersimpan tetap ditampilkan.

---

## 10. Alur Pengguna Utama

### 10.1 Petugas Piket Menangani Guru/Siswa Sakit atau Izin

1. Login sebagai Petugas Piket.
2. Buka **Riwayat → Riwayat Guru** atau **Riwayat Siswa**.
3. Pilih tanggal dan kelas (untuk siswa), lalu cari nama.
4. Jika belum ada presensi, klik tombol **Input** pada kolom Aksi.
5. Pilih status `Sakit` atau `Izin`, isi catatan wajib, lalu simpan.
6. Jika data sudah ada tetapi perlu diubah, klik tombol **Edit**, sesuaikan status/jam/catatan, lalu simpan.
7. Sistem mencatat perubahan ke audit log dan memperbarui ringkasan.

### 10.2 Guru/Siswa Memindai QR di Kiosk

1. Petugas Piket membuka halaman **Pemindai QR**.
2. Guru/siswa menunjukkan kartu QR.
3. Kamera membaca token dan mengirim ke `POST /api/attendance/scan`.
4. Sistem memvalidasi dan menampilkan hasil scan (check-in/check-out, terlambat, atau alasan penolakan).
5. Daftar presensi hari ini diperbarui.

### 10.3 Admin Menutup Buku Harian (Generate Alpa)

1. Sistem menjalankan scheduler pukul 17:00 waktu sekolah.
2. Jika hari libur/non-operasional, proses dilewati.
3. Sistem mengambil daftar guru yang memiliki jadwal mengajar.
4. Sistem membuat presensi `alpa` untuk guru berjadwal dan siswa aktif yang belum memiliki presensi.
5. Setiap data baru dicatat di audit log dengan aksi `auto_alpa`.

### 10.4 Wali Kelas Memantau Kelas Perwalian

1. Login sebagai Wali Kelas.
2. Dashboard dan Riwayat hanya menampilkan siswa kelas perwalian.
3. Wali kelas dapat menginput Sakit/Izin untuk siswa perwalian dan mengekspor rekap bulanan siswa tersebut.
4. Akses ke guru, kelas lain, pengaturan, dan Kiosk ditolak.

### 10.5 Waka Kurikulum Mengelola Jadwal

1. Login sebagai guru dengan tugas tambahan `Waka Kurikulum`.
2. Buka menu Data Master → Jadwal Mengajar / Jadwal Piket.
3. Tambah, ubah, atau hapus jadwal.
4. Buka Rekap Jadwal Mengajar untuk melihat distribusi jam dan kelas yang diajar.
5. Edit Data Guru terbatas pada jabatan/tugas tambahan.

---

## 11. Kebutuhan Non-Fungsional

### 11.1 Keamanan

- Otorisasi berbasis role di middleware backend untuk setiap route.
- Validasi input ketat menggunakan Laravel Validation.
- Password dan PIN Kiosk di-hash (bcrypt).
- Token QR tidak dikirim ke halaman Kiosk.
- Transaksi database dan row lock pada proses scan untuk mencegah race condition/duplikasi.
- Security headers global dan proteksi CSRF Laravel.
- Rate limit login dan endpoint scan Kiosk.
- File `.env` dan database tidak boleh ikut dipublikasikan ke repository.

### 11.2 Performa & Skalabilitas

- Query laporan menggunakan indeks pada `date`, `status`, dan `attendable_id`.
- Generate Alpa menggunakan batch insert dan chunking untuk jumlah data besar.
- Aset frontend di-hash dan di-cache jangka panjang di `public/build`.
- Mendukung shared hosting cPanel dengan cache/session file jika MySQL terbatas.
- Target waktu muat halaman utama < 3 detik pada koneksi sekolah normal.

### 11.3 Keandalan & Auditabilitas

- Seluruh perubahan presensi tercatat di `attendance_logs`.
- Generate Alpa otomatis idempoten terhadap data presensi yang sudah ada (tidak membuat duplikat).
- Hari libur rentang tanggal dicek konsisten di Kiosk, laporan, dashboard, dan Generate Alpa.
- Backup database dan folder `storage` menjadi tanggung jawab operasional sekolah.

### 11.4 Usabilitas & Aksesibilitas

- Tampilan responsif untuk desktop, tablet, dan ponsel.
- Aksi baris pada tabel berubah menjadi menu dropdown (kebab) di mobile.
- Fokus keyboard, label ARIA, dan dialog native untuk form input/edit.
- Bahasa antarmuka utama: Indonesia.
- Format tanggal, bulan, dan zona waktu mengikuti pengaturan sekolah (default `Asia/Jakarta`).

### 11.5 Kompatibilitas & Cetak

- Berjalan di browser modern (Chrome/Edge/Firefox/Safari versi terkini).
- Kamera Kiosk memerlukan HTTPS.
- Ekspor PDF/XLSX menggunakan kop sekolah, ringkasan status, dan format siap cetak.
- Gaya cetak menggunakan border hitam, header/footer konsisten, dan page break yang rapi.

### 11.6 Deployment

- Siap deploy ke cPanel tanpa Node.js di server.
- Mendukung `.env.production.example` dan `ProductionSeeder`.
- HTTPS wajib aktif untuk kamera Kiosk dan tombol Install PWA; aset PWA (`site.webmanifest`, `sw.js`, `offline.html`, `icons/`) ikut terunggah di root `public`.
- Panduan operasional tersedia di `DEPLOY_CPANEL.md`.

---

## 12. Arsitektur & Model Data (Ringkas)

### 12.1 Arsitektur Aplikasi

- **Monolit Laravel** menyajikan halaman Inertia dan endpoint JSON.
- **Frontend React + TypeScript** di-bundle dengan Vite ke `public/build`.
- **Service Layer** untuk logika scan (`AttendanceScanService`), Generate Alpa (`GenerateAlpaService`), dan jadwal (`TeachingScheduleService`).
- **Middleware** `RoleMiddleware` untuk otorisasi role, `HandleInertiaRequests` untuk shared props, `SecurityHeadersMiddleware` untuk header keamanan.
- **Scheduler** di `routes/console.php` menjalankan `attendance:generate-absent` setiap jam pada pukul 17:00.

### 12.2 Entitas Data Utama

| Entitas | Fungsi |
|---|---|
| `users` | Akun login dengan role, relasi guru, dan PIN Kiosk |
| `teachers` | Data guru, QR token, status aktif, jabatan, tugas tambahan |
| `students` | Data siswa, QR token, NISN/NIS, kelas, status aktif |
| `classes` | Data kelas, tahun ajaran, wali kelas |
| `academic_years` | Tahun ajaran dan semester aktif |
| `school_settings` | Identitas sekolah, logo, zona waktu, hari operasional, cooldown |
| `attendance_rules` | Aturan jam presensi per target/hari |
| `holidays` | Hari libur nasional/sekolah dengan dukungan rentang tanggal |
| `attendances` | Presensi harian guru/siswa |
| `attendance_logs` | Audit trail perubahan presensi |
| `teaching_schedules` | Jadwal mengajar guru per hari |
| `teacher_picket_schedules` | Jadwal piket guru per hari |

---

## 13. Asumsi, Ketergantungan & Risiko

### 13.1 Asumsi

- Sekolah memiliki perangkat (HP/tablet/laptop) dengan kamera dan browser modern.
- Sekolah memiliki koneksi internet stabil untuk mengakses server.
- Data guru, siswa, kelas, dan jadwal diisi oleh Admin/Waka Kurikulum.
- Satu instalasi digunakan untuk satu sekolah.

### 13.2 Ketergantungan

- PHP 8.3+, ekstensi `pdo_mysql`, `gd`, `zip`, `dom`, `xml`.
- MySQL/MariaDB untuk produksi.
- HTTPS untuk fitur kamera Kiosk.
- Cron job cPanel untuk Generate Alpa otomatis.
- Library `chillerlan/php-qrcode`, `dompdf`, `openspout`, `html5-qrcode`.

### 13.3 Risiko & Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Kamera tidak dapat diakses karena HTTP | Kiosk tidak berfungsi | Wajib HTTPS dan dokumentasi deploy |
| Duplikasi presensi akibat scan bersamaan | Data ganda | Unique index + transaksi + row lock |
| Hari libur tidak dicek konsisten | Status/alpa keliru | Helper/servis bersama untuk cek libur dan hari operasional |
| Shared hosting membatasi sesi/cache di database | Performa lambat | Rekomendasi `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync` |
| Scheduler cron tidak berjalan | Generate Alpa tidak otomatis | Panduan cron cPanel dan checklist deploy |
| Kesalahan input petugas | Data kehadiran salah | Validasi catatan, konfirmasi dialog, audit log |
| Kehilangan data | Riwayat hilang | Backup rutin database dan storage |

---

## 14. Kriteria Penerimaan (Acceptance Criteria)

### 14.1 Autentikasi & Hak Akses

- [ ] Pengguna dengan setiap role dapat login dan diarahkan ke halaman yang sesuai.
- [ ] Pengguna nonaktif tidak dapat mengakses aplikasi.
- [ ] Role yang tidak berwenang mendapat respons 403 pada route terproteksi.

### 14.2 Kiosk & Presensi

- [ ] QR guru/siswa aktif dapat check-in dan menghasilkan status Hadir/Terlambat sesuai aturan.
- [ ] Scan kedua setelah jam pulang mencatat check-out.
- [ ] QR nonaktif, tidak dikenal, hari libur, hari non-operasional, dan guru tanpa jadwal ditolak dengan pesan yang jelas.
- [ ] Scan dalam masa cooldown ditolak.
- [ ] Status Sakit/Izin/Dinas tidak tertimpa scan; status Alpa dapat di-override dengan log.
- [ ] Tidak ada duplikasi presensi per tanggal.

### 14.3 Input & Edit Kehadiran

- [ ] Admin dan Petugas Piket melihat tombol Input/Edit pada Riwayat Guru dan Riwayat Siswa.
- [ ] Input Sakit/Izin/Dinas tanpa catatan ditolak.
- [ ] Status Dinas untuk siswa ditolak.
- [ ] Wali Kelas hanya dapat menginput Sakit/Izin untuk siswa kelas perwalian.
- [ ] Setiap input/edit tercatat di audit log dengan aktor dan waktu.

### 14.4 Laporan

- [ ] Riwayat harian menampilkan status `Tidak Ada Jadwal` untuk guru tanpa jadwal dan `Libur` pada hari libur.
- [ ] Ringkasan status menghitung `Libur` dan `Tidak Ada Jadwal` secara terpisah.
- [ ] Ekspor PDF/XLSX berhasil dan isinya sesuai filter tanggal/target/kelas.
- [ ] Wali Kelas hanya dapat mengekspor data kelas perwalian.
- [ ] Rekap bulanan Admin dan Wali Kelas menampilkan matriks seluruh tanggal dan kode status yang benar tanpa tombol input/edit.
- [ ] Kepala Madrasah hanya dapat mengakses Riwayat Guru, Riwayat Siswa (beserta ekspor harian), Audit Log, Rekap Jadwal Mengajar, dan Jadwal Piket (read-only), serta ditolak saat mencoba Dashboard, Rekap Bulanan, Data Master, Kiosk, aksi ubah, atau Pengaturan.

### 14.5 Jadwal

- [ ] Admin dan Waka Kurikulum dapat CRUD Jadwal Mengajar dan Jadwal Piket.
- [ ] Petugas Piket hanya dapat melihat rekap jadwal dan jadwal piket tanpa tombol kelola.
- [ ] Rekap Jadwal Mengajar menampilkan PegID di bawah nama guru dan kolom kelas yang lebar.

### 14.6 Kualitas Rilis

- [ ] `npx tsc --noEmit -p tsconfig.app.json` lulus tanpa error.
- [ ] `npx vitest run` lulus.
- [ ] `php artisan test` lulus.
- [ ] `npm run build` berhasil dan aset `public/build` terbarui.

### 14.7 PWA & Install

- [ ] `/site.webmanifest` dapat diakses (200) dengan `Content-Type: application/manifest+json` dan ikon 192×192 serta 512×512 valid.
- [ ] `/sw.js` terdaftar tanpa error dan berstatus *activated* dengan scope `/` (dapat dicek di DevTools → Application → Service Workers).
- [ ] Tombol **Install** muncul di address bar Chrome/Edge saat aplikasi diakses via HTTPS di root domain/subdomain.
- [ ] Service worker tidak menyimpan respons `/api/*`, halaman HTML terautentikasi, atau permintaan non-GET di Cache Storage.
- [ ] Saat offline, navigasi menampilkan halaman `/offline.html` dan aplikasi kembali normal setelah koneksi pulih.

---

## 15. Rencana Pengembangan (Roadmap)

### Fase 1 — Baseline Stabil (Selesai)

- Autentikasi & RBAC.
- Kiosk QR & state machine presensi.
- Riwayat harian & rekap bulanan PDF/XLSX.
- Input/edit kehadiran Admin & Petugas Piket.
- Hari libur nasional/sekolah dengan rentang tanggal.
- Data Guru/Siswa/Kelas, impor, kartu QR.
- Jadwal Mengajar & Jadwal Piket + Waka Kurikulum.
- Generate Alpa otomatis dan audit log.
- Dukungan PWA installable (manifest, service worker, cache aset statis, halaman offline).
- Deploy cPanel & dokumentasi.

### Fase 2 — Penyempurnaan Operasional (Berikutnya)

- Integrasi jadwal piket ke penentuan kewajiban presensi/Generate Alpa (opsional, dapat dikonfigurasi).
- Notifikasi keterlambatan/ketidakhadiran ke orang tua (WhatsApp/email).
- Filter dan ringkasan audit log yang lebih lanjut.
- Ekspor rekap jam mengajar guru.
- Penanda lokasi/geofence opsional untuk validasi scan.

### Fase 3 — Pengembangan Lanjutan

- PWA dengan mode offline penuh (cache data presensi).
- Integrasi Dapodik/EMIS.
- Dashboard analitik tren kehadiran per kelas/guru/bulan.
- Multi-sekolah/tenant.
- Manajemen cuti/izin berlapis dengan persetujuan.

---

## 16. Glosarium

| Istilah | Definisi |
|---|---|
| **Kiosk** | Halaman khusus untuk memindai QR Code presensi |
| **Token QR** | Kode unik pada kartu QR guru/siswa yang tersimpan di database |
| **Check-in / Check-out** | Pencatatan jam masuk dan jam pulang presensi |
| **Cutoff** | Batas akhir waktu absen masuk |
| **Cooldown** | Jeda minimum antar pemindaian QR |
| **Generate Alpa** | Proses otomatis menandai ketidakhadiran tanpa keterangan sebagai Alpa |
| **Wali Kelas** | Guru yang mengelola kelas perwalian |
| **Waka Kurikulum** | Guru dengan tugas tambahan pengelolaan kurikulum/jadwal |
| **Kepala Madrasah** | Peran pimpinan madrasah dengan akses pemantauan read-only atas riwayat guru/siswa, audit log, rekap jadwal mengajar, dan jadwal piket |
| **PegID** | Identitas pegawai guru (ditampilkan dari NIP pada rekap) |
| **Tidak Ada Jadwal** | Status tampilan guru tanpa jadwal mengajar pada tanggal tertentu |
| **Libur** | Status tampilan pada hari libur atau hari non-operasional |
