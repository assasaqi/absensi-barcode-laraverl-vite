<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\AttendanceRule;
use App\Models\CalendarEvent;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\QrCardImageService;
use App\Support\AttendanceSerializer;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterDataController extends Controller
{
    public function students(Request $request): Response
    {
        return $this->renderMaster($request, 'students');
    }

    public function teachers(Request $request): Response
    {
        return $this->renderMaster($request, 'teachers');
    }

    public function classes(Request $request): Response
    {
        return $this->renderMaster($request, 'classes');
    }

    public function cards(Request $request): Response
    {
        return $this->renderMaster($request, 'cards');
    }

    public function schoolSetting(Request $request): Response
    {
        return $this->renderSettings('school');
    }

    public function operationalSetting(Request $request): Response
    {
        return $this->renderSettings('operational');
    }

    public function users(Request $request): Response
    {
        return $this->renderSettings('users');
    }

    public function securitySetting(Request $request): Response
    {
        return $this->renderSettings('security');
    }

    public function rules(Request $request): Response
    {
        return $this->renderSettings('rules');
    }

    public function academicYears(Request $request): Response
    {
        return $this->renderSettings('academic-years');
    }

    public function schoolLogo(): BinaryFileResponse
    {
        $setting = SchoolSetting::currentOrNull();
        if (! $setting || ! $setting->logo_path || ! Storage::disk('public')->exists($setting->logo_path)) {
            abort(404);
        }

        return response()->file(Storage::disk('public')->path($setting->logo_path), [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function uploadSchoolLogo(Request $request): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], [
            'logo.required' => 'Pilih file gambar logo terlebih dahulu.',
            'logo.image' => 'Logo harus berupa berkas gambar yang valid.',
            'logo.mimes' => 'Format logo hanya mendukung PNG, JPG, atau WebP (SVG ditolak).',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
        ]);

        $setting = SchoolSetting::current();
        $oldPath = $setting->logo_path;
        $newPath = $request->file('logo')->store('school', 'public');

        $setting->update(['logo_path' => $newPath]);

        if ($oldPath && $oldPath !== $newPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('success', 'Logo madrasah berhasil diperbarui.');
    }

    public function deleteSchoolLogo(): RedirectResponse
    {
        $setting = SchoolSetting::current();
        if ($setting->logo_path && Storage::disk('public')->exists($setting->logo_path)) {
            Storage::disk('public')->delete($setting->logo_path);
        }
        $setting->update(['logo_path' => null]);

        return back()->with('success', 'Logo madrasah telah dihapus.');
    }

    public function updateSchoolSetting(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'section' => ['nullable', Rule::in(['profile', 'operational', 'location', 'recaptcha'])],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'npsn' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'principal_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'principal_nip' => ['sometimes', 'nullable', 'string', 'max:40'],
            'timezone' => ['sometimes', 'required', 'string', 'max:60'],
            'operational_days' => ['sometimes', 'required', 'array', 'min:1'],
            'operational_days.*' => ['integer', 'between:1,7'],
            'scan_cooldown_minutes' => ['sometimes', 'required', 'integer', 'between:1,60'],
            'piket_location_enabled' => ['sometimes', 'boolean'],
            'location_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'location_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'location_radius_meters' => ['sometimes', 'required', 'integer', 'between:10,5000'],
            'recaptcha_enabled' => ['sometimes', 'boolean'],
            'recaptcha_site_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'recaptcha_secret_key' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], [
            'location_latitude.numeric' => 'Garis lintang (latitude) harus berupa angka yang valid.',
            'location_latitude.between' => 'Garis lintang harus di antara -90 hingga 90.',
            'location_longitude.numeric' => 'Garis bujur (longitude) harus berupa angka yang valid.',
            'location_longitude.between' => 'Garis bujur harus di antara -180 hingga 180.',
            'location_radius_meters.between' => 'Radius lokasi harus antara 10 sampai 5000 meter.',
        ]);

        $setting = SchoolSetting::current();

        $nextLocationEnabled = array_key_exists('piket_location_enabled', $validated)
            ? (bool) $validated['piket_location_enabled']
            : (bool) ($setting->piket_location_enabled ?? false);

        $nextLatitude = array_key_exists('location_latitude', $validated)
            ? ($validated['location_latitude'] !== null && $validated['location_latitude'] !== ''
                ? round((float) $validated['location_latitude'], 7)
                : null)
            : $setting->location_latitude;

        $nextLongitude = array_key_exists('location_longitude', $validated)
            ? ($validated['location_longitude'] !== null && $validated['location_longitude'] !== ''
                ? round((float) $validated['location_longitude'], 7)
                : null)
            : $setting->location_longitude;

        if ($nextLocationEnabled && ($nextLatitude === null || $nextLongitude === null)) {
            return back()->withErrors([
                'location_latitude' => 'Koordinat lintang dan bujur madrasah wajib diisi saat validasi lokasi Petugas Piket diaktifkan.',
            ])->withInput();
        }

        $nextRecaptchaEnabled = array_key_exists('recaptcha_enabled', $validated)
            ? (bool) $validated['recaptcha_enabled']
            : (bool) ($setting->recaptcha_enabled ?? false);

        $nextRecaptchaSiteKey = array_key_exists('recaptcha_site_key', $validated)
            ? (($trimmed = trim((string) ($validated['recaptcha_site_key'] ?? ''))) !== '' ? $trimmed : null)
            : $setting->recaptcha_site_key;

        $nextRecaptchaSecretKey = array_key_exists('recaptcha_secret_key', $validated)
            ? (($trimmed = trim((string) ($validated['recaptcha_secret_key'] ?? ''))) !== '' ? $trimmed : null)
            : $setting->recaptcha_secret_key;

        if ($nextRecaptchaEnabled) {
            $recaptchaErrors = [];
            if (! $nextRecaptchaSiteKey) {
                $recaptchaErrors['recaptcha_site_key'] = 'Site Key reCAPTCHA wajib diisi saat reCAPTCHA diaktifkan.';
            }
            if (! $nextRecaptchaSecretKey) {
                $recaptchaErrors['recaptcha_secret_key'] = 'Secret Key reCAPTCHA wajib diisi saat reCAPTCHA diaktifkan.';
            }
            if ($recaptchaErrors !== []) {
                return back()->withErrors($recaptchaErrors)->withInput();
            }
        }

        $setting->update([
            'name' => $validated['name'] ?? $setting->name,
            'npsn' => array_key_exists('npsn', $validated) ? ($validated['npsn'] ?? '') : $setting->npsn,
            'address' => array_key_exists('address', $validated) ? ($validated['address'] ?? '') : $setting->address,
            'principal_name' => array_key_exists('principal_name', $validated) ? ($validated['principal_name'] ?? '') : $setting->principal_name,
            'principal_nip' => array_key_exists('principal_nip', $validated) ? $validated['principal_nip'] : $setting->principal_nip,
            'timezone' => $validated['timezone'] ?? $setting->timezone,
            'operational_days' => isset($validated['operational_days'])
                ? array_values(array_unique(array_map('intval', $validated['operational_days'])))
                : $setting->operational_days,
            'scan_cooldown_minutes' => isset($validated['scan_cooldown_minutes'])
                ? (int) $validated['scan_cooldown_minutes']
                : $setting->scan_cooldown_minutes,
            'piket_location_enabled' => $nextLocationEnabled,
            'location_latitude' => $nextLatitude,
            'location_longitude' => $nextLongitude,
            'location_radius_meters' => isset($validated['location_radius_meters'])
                ? (int) $validated['location_radius_meters']
                : (int) ($setting->location_radius_meters ?: 100),
            'recaptcha_enabled' => $nextRecaptchaEnabled,
            'recaptcha_site_key' => $nextRecaptchaSiteKey,
            'recaptcha_secret_key' => $nextRecaptchaSecretKey,
        ]);

        $message = match ($validated['section'] ?? null) {
            'profile' => 'Profil madrasah berhasil diperbarui.',
            'operational' => 'Parameter operasional pemindai QR berhasil diperbarui.',
            'location' => 'Pengaturan lokasi presensi Petugas Piket berhasil diperbarui.',
            'recaptcha' => 'Pengaturan Google reCAPTCHA berhasil diperbarui.',
            default => 'Pengaturan madrasah berhasil diperbarui.',
        };

        return back()->with('success', $message);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:150'],
            'username' => ['nullable', 'string', 'max:150'],
            'role' => ['required', Rule::in(['admin', 'piket', 'kepala_madrasah'])],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'kiosk_pin' => ['nullable', 'string', 'min:6', 'max:16'],
        ], array_merge([
            'username.max' => 'Nama pengguna maksimal 150 karakter.',
            'name.max' => 'Nama lengkap maksimal 150 karakter.',
            'role.in' => 'Akun guru dikelola melalui halaman Data Guru.',
        ], $this->accountValidationMessages()));

        $role = $validated['role'];
        $name = trim((string) ($validated['name'] ?? ''));
        $username = trim((string) ($validated['username'] ?? ''));
        if ($name === '') {
            return back()->withErrors(['name' => 'Nama lengkap wajib diisi.'])->withInput();
        }
        if ($username === '') {
            return back()->withErrors(['username' => 'Nama pengguna wajib diisi.'])->withInput();
        }

        if (User::query()->where('username', $username)->exists()) {
            return back()->withErrors(['username' => 'Nama pengguna sudah digunakan.'])->withInput();
        }

        User::create([
            'name' => $name,
            'username' => $username,
            'role' => $role,
            'teacher_id' => null,
            'password' => $validated['password'],
            'kiosk_pin_hash' => ! empty($validated['kiosk_pin']) ? Hash::make($validated['kiosk_pin']) : null,
            'is_active' => true,
        ]);

        return back()->with('success', "Akun {$name} berhasil dibuat.");
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        if (in_array($user->role, ['guru', 'wali_kelas'], true)) {
            throw ValidationException::withMessages([
                'role' => 'Akun guru dikelola melalui halaman Data Guru.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:150'],
            'username' => ['nullable', 'string', 'max:150'],
            'role' => ['required', Rule::in(['admin', 'piket', 'kepala_madrasah'])],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'kiosk_pin' => ['nullable', 'string', 'min:6', 'max:16'],
        ], array_merge([
            'username.max' => 'Nama pengguna maksimal 150 karakter.',
            'name.max' => 'Nama lengkap maksimal 150 karakter.',
            'role.in' => 'Akun guru dikelola melalui halaman Data Guru.',
        ], $this->accountValidationMessages()));

        $role = $validated['role'];
        $name = trim((string) ($validated['name'] ?? ''));
        $username = trim((string) ($validated['username'] ?? ''));
        if ($name === '') {
            return back()->withErrors(['name' => 'Nama lengkap wajib diisi.'])->withInput();
        }
        if ($username === '') {
            return back()->withErrors(['username' => 'Nama pengguna wajib diisi.'])->withInput();
        }

        $usernameTaken = User::query()
            ->where('username', $username)
            ->where('id', '!=', $user->id)
            ->exists();
        if ($usernameTaken) {
            return back()->withErrors(['username' => 'Nama pengguna sudah digunakan.'])->withInput();
        }

        if ($request->user()?->id === $user->id && $role !== 'admin') {
            return back()->with('error', 'Anda tidak dapat menurunkan peran akun Super Admin Anda sendiri.');
        }

        $payload = [
            'name' => $name,
            'username' => $username,
            'role' => $role,
        ];

        if (! empty($validated['password'])) {
            $payload['password'] = $validated['password'];
        }
        if (! empty($validated['kiosk_pin'])) {
            $payload['kiosk_pin_hash'] = Hash::make($validated['kiosk_pin']);
        }

        $user->update($payload);

        return back()->with('success', "Akun {$user->name} berhasil diperbarui.");
    }

    public function toggleUserActive(Request $request, User $user): RedirectResponse
    {
        if ($request->user()?->id === $user->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun yang sedang dipakai masuk.');
        }

        $newState = ! $user->is_active;

        DB::transaction(function () use ($user, $newState): void {
            $user->update(['is_active' => $newState]);

            if ($user->teacher_id) {
                Teacher::query()->whereKey($user->teacher_id)->update(['is_active' => $newState]);
            }
        });

        return back()->with('success', "Akun {$user->name} diubah menjadi ".($newState ? 'Aktif' : 'Nonaktif').'.');
    }

    public function storeAcademicYear(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:20'],
            'semester' => ['required', Rule::in(['ganjil', 'genap'])],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($validated): void {
            if (! empty($validated['is_active'])) {
                AcademicYear::query()->update(['is_active' => false]);
            }
            AcademicYear::create([
                'name' => $validated['name'],
                'semester' => $validated['semester'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'is_active' => (bool) ($validated['is_active'] ?? false),
            ]);
        });

        AcademicYear::forgetCurrentCache();

        return back()->with('success', 'Tahun ajaran baru berhasil ditambahkan.');
    }

    public function activateAcademicYear(AcademicYear $academicYear): RedirectResponse
    {
        DB::transaction(function () use ($academicYear): void {
            AcademicYear::query()->update(['is_active' => false]);
            $academicYear->update(['is_active' => true]);
        });

        AcademicYear::forgetCurrentCache();

        return back()->with('success', "Tahun ajaran {$academicYear->name} ({$academicYear->semester}) diaktifkan.");
    }

    public function storeClass(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'name' => ['required', 'string', 'max:40'],
            'level' => ['required', 'string', 'max:20'],
            'homeroom_teacher_id' => ['nullable', 'exists:teachers,id'],
        ]);

        SchoolClass::create($validated);

        return back()->with('success', "Kelas {$validated['name']} berhasil ditambahkan.");
    }

    public function updateClass(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $validated = $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'name' => ['required', 'string', 'max:40'],
            'level' => ['required', 'string', 'max:20'],
            'homeroom_teacher_id' => ['nullable', 'exists:teachers,id'],
        ]);

        $schoolClass->update($validated);

        return back()->with('success', "Data kelas {$schoolClass->name} diperbarui.");
    }

    public function destroyClass(SchoolClass $schoolClass): RedirectResponse
    {
        if ($schoolClass->students()->exists()) {
            return back()->with('error', 'Kelas tidak dapat dihapus karena masih memiliki siswa terdaftar.');
        }
        $schoolClass->delete();

        return back()->with('success', 'Kelas berhasil dihapus.');
    }

    public function storeTeacher(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nip' => ['nullable', 'string', 'max:40', 'unique:teachers,nip'],
            'nuptk' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:100'],
            'additional_tasks' => ['nullable', 'array', 'max:'.Teacher::MAX_ADDITIONAL_TASKS],
            'additional_tasks.*' => ['string', 'max:'.Teacher::MAX_ADDITIONAL_TASK_LENGTH],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
            'role' => ['required', Rule::in(['guru', 'wali_kelas'])],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'kiosk_pin' => ['nullable', 'string', 'min:6', 'max:16'],
        ], array_merge($this->additionalTaskValidationMessages(), $this->accountValidationMessages()));

        $nip = ($validated['nip'] ?? null) ?: null;
        $nuptk = ($validated['nuptk'] ?? null) ?: null;
        $username = trim((string) ($nip ?: $nuptk));
        if ($username === '') {
            throw ValidationException::withMessages([
                'nip' => 'PegID atau NUPTK wajib diisi untuk membuat nama pengguna akun guru.',
            ]);
        }
        if (User::query()->where('username', $username)->exists()) {
            throw ValidationException::withMessages([
                $nip ? 'nip' : 'nuptk' => 'PegID/NUPTK sudah digunakan sebagai nama pengguna akun lain.',
            ]);
        }

        $isActive = (bool) ($validated['is_active'] ?? true);
        $position = $isActive
            ? (Teacher::stripInactiveSuffix($validated['position']) ?? 'Guru')
            : $validated['position'];
        $additionalTasks = Teacher::normalizeAdditionalTasks($validated['additional_tasks'] ?? []);

        DB::transaction(function () use ($validated, $nip, $nuptk, $username, $isActive, $position, $additionalTasks): void {
            $teacher = Teacher::create([
                'nip' => $nip,
                'nuptk' => $nuptk,
                'name' => $validated['name'],
                'position' => $position,
                'additional_tasks' => $additionalTasks === [] ? null : $additionalTasks,
                'phone' => ($validated['phone'] ?? null) ?: null,
                'is_active' => $isActive,
            ]);

            User::create([
                'name' => $teacher->name,
                'username' => $username,
                'role' => $validated['role'],
                'teacher_id' => $teacher->id,
                'password' => $validated['password'],
                'kiosk_pin_hash' => ! empty($validated['kiosk_pin']) ? Hash::make($validated['kiosk_pin']) : null,
                'is_active' => $isActive,
            ]);
        });

        return back()->with('success', "Guru {$validated['name']} dan akunnya berhasil ditambahkan.");
    }

    public function createTeacherAccount(Request $request, Teacher $teacher): RedirectResponse
    {
        if ($teacher->user()->exists()) {
            throw ValidationException::withMessages([
                'username' => 'Guru ini sudah memiliki akun.',
            ]);
        }

        $validated = $request->validate([
            'role' => ['required', Rule::in(['guru', 'wali_kelas'])],
            'password' => ['required', 'string', 'min:8', 'max:100'],
            'kiosk_pin' => ['nullable', 'string', 'min:6', 'max:16'],
        ], $this->accountValidationMessages());

        $username = trim((string) ($teacher->nip ?: $teacher->nuptk));
        if ($username === '') {
            throw ValidationException::withMessages([
                'username' => 'Guru ini belum memiliki PegID/NUPTK untuk nama pengguna.',
            ]);
        }
        if (User::query()->where('username', $username)->exists()) {
            throw ValidationException::withMessages([
                'username' => 'Nama pengguna sudah digunakan akun lain.',
            ]);
        }

        User::create([
            'name' => $teacher->name,
            'username' => $username,
            'role' => $validated['role'],
            'teacher_id' => $teacher->id,
            'password' => $validated['password'],
            'kiosk_pin_hash' => ! empty($validated['kiosk_pin']) ? Hash::make($validated['kiosk_pin']) : null,
            'is_active' => (bool) $teacher->is_active,
        ]);

        return back()->with('success', "Akun guru {$teacher->name} berhasil dibuat.");
    }

    public function updateTeacher(Request $request, Teacher $teacher): RedirectResponse
    {
        $user = $request->user();

        // Waka Kurikulum hanya boleh mengubah jabatan dan tugas tambahan (tanpa hak menetapkan/mencabut Waka Kurikulum).
        if ($user && $user->role !== 'admin') {
            $validated = $request->validate([
                'position' => ['required', 'string', 'max:100'],
                'additional_tasks' => ['nullable', 'array', 'max:'.Teacher::MAX_ADDITIONAL_TASKS],
                'additional_tasks.*' => ['string', 'max:'.Teacher::MAX_ADDITIONAL_TASK_LENGTH],
            ], $this->additionalTaskValidationMessages());

            $position = $teacher->is_active
                ? (Teacher::stripInactiveSuffix($validated['position']) ?? 'Guru')
                : $validated['position'];
            $additionalTasks = Teacher::normalizeAdditionalTasks($validated['additional_tasks'] ?? []);

            $wakaKey = mb_strtolower(Teacher::ADDITIONAL_TASK_WAKA_KURIKULUM);
            $hadWaka = in_array($wakaKey, array_map('mb_strtolower', $teacher->additionalTaskLabels()), true);
            $willHaveWaka = in_array($wakaKey, array_map('mb_strtolower', $additionalTasks), true);

            if ($hadWaka !== $willHaveWaka) {
                throw ValidationException::withMessages([
                    'additional_tasks' => 'Tugas tambahan Waka Kurikulum hanya dapat ditetapkan atau dicabut oleh Super Admin.',
                ]);
            }

            $teacher->update([
                'position' => $position,
                'additional_tasks' => $additionalTasks === [] ? null : $additionalTasks,
            ]);

            return back()->with('success', "Jabatan dan tugas tambahan {$teacher->name} berhasil diperbarui.");
        }

        $validated = $request->validate([
            'nip' => ['nullable', 'string', 'max:40', Rule::unique('teachers', 'nip')->ignore($teacher->id)],
            'nuptk' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:100'],
            'additional_tasks' => ['nullable', 'array', 'max:'.Teacher::MAX_ADDITIONAL_TASKS],
            'additional_tasks.*' => ['string', 'max:'.Teacher::MAX_ADDITIONAL_TASK_LENGTH],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
            'role' => ['nullable', Rule::in(['guru', 'wali_kelas'])],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'kiosk_pin' => ['nullable', 'string', 'min:6', 'max:16'],
        ], array_merge($this->additionalTaskValidationMessages(), $this->accountValidationMessages()));

        $previousActive = (bool) $teacher->is_active;
        $newActive = (bool) ($validated['is_active'] ?? $teacher->is_active);
        $newNip = ($validated['nip'] ?? null) ?: null;
        $newNuptk = array_key_exists('nuptk', $validated) ? ($validated['nuptk'] ?: null) : $teacher->nuptk;
        $position = $newActive
            ? (Teacher::stripInactiveSuffix($validated['position']) ?? 'Guru')
            : $validated['position'];
        $additionalTasks = array_key_exists('additional_tasks', $validated)
            ? Teacher::normalizeAdditionalTasks($validated['additional_tasks'] ?? [])
            : Teacher::normalizeAdditionalTasks($teacher->additional_tasks ?? []);

        $linkedUser = User::query()->where('teacher_id', $teacher->id)->first();
        $newUsername = null;
        if ($linkedUser) {
            $newUsername = trim((string) ($newNip ?: $newNuptk));
            if ($newUsername === '') {
                $newUsername = $linkedUser->username;
            }

            $usernameTaken = User::query()
                ->where('username', $newUsername)
                ->where('id', '!=', $linkedUser->id)
                ->exists();
            if ($usernameTaken) {
                throw ValidationException::withMessages([
                    $newNip ? 'nip' : 'nuptk' => 'PegID/NUPTK sudah digunakan sebagai nama pengguna akun lain.',
                ]);
            }
        }

        DB::transaction(function () use ($teacher, $validated, $newActive, $previousActive, $newNip, $newNuptk, $newUsername, $position, $additionalTasks, $linkedUser): void {
            $teacher->update([
                'nip' => $newNip,
                'nuptk' => $newNuptk,
                'name' => $validated['name'],
                'position' => $position,
                'additional_tasks' => $additionalTasks === [] ? null : $additionalTasks,
                'phone' => ($validated['phone'] ?? null) ?: null,
                'is_active' => $newActive,
            ]);

            if ($linkedUser) {
                $userUpdates = [
                    'name' => $validated['name'],
                    'username' => $newUsername,
                    'is_active' => $newActive,
                ];
                if (! empty($validated['role'])) {
                    $userUpdates['role'] = $validated['role'];
                }
                if (! empty($validated['password'])) {
                    $userUpdates['password'] = $validated['password'];
                }
                if (! empty($validated['kiosk_pin'])) {
                    $userUpdates['kiosk_pin_hash'] = Hash::make($validated['kiosk_pin']);
                }
                $linkedUser->update($userUpdates);
            }
        });

        return back()->with('success', "Data {$teacher->name} berhasil diperbarui.");
    }

    /**
     * @return array<string, string>
     */
    private function accountValidationMessages(): array
    {
        return [
            'role.required' => 'Peran akun wajib dipilih.',
            'role.in' => 'Peran akun tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 100 karakter.',
            'kiosk_pin.min' => 'PIN pemindai minimal 6 karakter.',
            'kiosk_pin.max' => 'PIN pemindai maksimal 16 karakter.',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function additionalTaskValidationMessages(): array
    {
        return [
            'additional_tasks.array' => 'Format tugas tambahan tidak valid.',
            'additional_tasks.max' => 'Tugas tambahan maksimal '.Teacher::MAX_ADDITIONAL_TASKS.' item.',
            'additional_tasks.*.string' => 'Setiap tugas tambahan harus berupa teks.',
            'additional_tasks.*.max' => 'Setiap tugas tambahan maksimal '.Teacher::MAX_ADDITIONAL_TASK_LENGTH.' karakter.',
        ];
    }

    public function toggleTeacherActive(Teacher $teacher): RedirectResponse
    {
        $newState = ! $teacher->is_active;

        DB::transaction(function () use ($teacher, $newState): void {
            $updates = ['is_active' => $newState];

            if ($newState) {
                $updates['position'] = Teacher::stripInactiveSuffix($teacher->position) ?? 'Guru';
            }

            $teacher->update($updates);

            User::query()->where('teacher_id', $teacher->id)->update(['is_active' => $newState]);
        });

        return back()->with('success', "Status {$teacher->name} diubah menjadi ".($newState ? 'Aktif' : 'Nonaktif').'.');
    }

    public function regenerateTeacherQr(Teacher $teacher): RedirectResponse
    {
        $teacher->update(['qr_token' => 'TCH-'.Str::uuid()->toString()]);

        return back()->with('success', "QR Code baru untuk {$teacher->name} telah diterbitkan (token lama hangus).");
    }

    public function destroyTeacher(Teacher $teacher): RedirectResponse
    {
        if ($teacher->attendances()->exists()) {
            return back()->with('error', "Guru {$teacher->name} tidak dapat dihapus karena sudah memiliki riwayat presensi. Nonaktifkan saja datanya.");
        }

        $name = $teacher->name;

        DB::transaction(function () use ($teacher): void {
            User::query()->where('teacher_id', $teacher->id)->delete();
            $teacher->delete();
        });

        return back()->with('success', "Guru {$name} berhasil dihapus.");
    }

    public function storeStudent(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nisn' => ['nullable', 'string', 'max:30', 'unique:students,nisn'],
            'nis' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:150'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'class_id' => ['required', 'exists:classes,id'],
            'parent_phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        Student::create([
            'nisn' => ($validated['nisn'] ?? null) ?: null,
            'nis' => ($validated['nis'] ?? null) ?: null,
            'name' => $validated['name'],
            'gender' => $validated['gender'],
            'class_id' => $validated['class_id'],
            'parent_phone' => ($validated['parent_phone'] ?? null) ?: null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return back()->with('success', "Siswa {$validated['name']} berhasil ditambahkan beserta QR token.");
    }

    public function updateStudent(Request $request, Student $student): RedirectResponse
    {
        $validated = $request->validate([
            'nisn' => ['nullable', 'string', 'max:30', Rule::unique('students', 'nisn')->ignore($student->id)],
            'nis' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:150'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'class_id' => ['required', 'exists:classes,id'],
            'parent_phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $student->update([
            'nisn' => ($validated['nisn'] ?? null) ?: null,
            'nis' => array_key_exists('nis', $validated) ? ($validated['nis'] ?: null) : $student->nis,
            'name' => $validated['name'],
            'gender' => $validated['gender'],
            'class_id' => $validated['class_id'],
            'parent_phone' => ($validated['parent_phone'] ?? null) ?: null,
            'is_active' => (bool) ($validated['is_active'] ?? $student->is_active),
        ]);

        return back()->with('success', "Data siswa {$student->name} diperbarui.");
    }

    public function toggleStudentActive(Student $student): RedirectResponse
    {
        $student->update(['is_active' => ! $student->is_active]);

        return back()->with('success', "Status {$student->name} diubah menjadi ".($student->is_active ? 'Aktif' : 'Nonaktif').'.');
    }

    public function regenerateStudentQr(Student $student): RedirectResponse
    {
        $student->update(['qr_token' => 'STD-'.Str::uuid()->toString()]);

        return back()->with('success', "QR Code baru untuk {$student->name} telah diterbitkan (token lama hangus).");
    }

    public function destroyStudent(Student $student): RedirectResponse
    {
        if ($student->attendances()->exists()) {
            return back()->with('error', "Siswa {$student->name} tidak dapat dihapus karena sudah memiliki riwayat presensi. Nonaktifkan saja datanya.");
        }

        $name = $student->name;
        $student->delete();

        return back()->with('success', "Siswa {$name} berhasil dihapus.");
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'target_type' => ['required', Rule::in(['teacher', 'student'])],
            'day_of_week' => ['nullable', 'integer', 'between:1,7'],
            'check_in_time' => ['required', 'date_format:H:i'],
            'late_tolerance_minutes' => ['required', 'integer', 'between:0,120'],
            'check_in_cutoff_time' => ['required', 'date_format:H:i', 'after:check_in_time'],
            'check_out_start_time' => ['required', 'date_format:H:i', 'after:check_in_time'],
        ], [
            'check_in_cutoff_time.after' => 'Batas akhir absen masuk harus lebih besar dari jam masuk.',
            'check_out_start_time.after' => 'Batas awal absen pulang harus lebih besar dari jam masuk.',
        ]);

        $dayOfWeek = $validated['day_of_week'] ?? null;

        AttendanceRule::updateOrCreate(
            [
                'target_type' => $validated['target_type'],
                'day_of_week' => $dayOfWeek !== '' && $dayOfWeek !== null ? (int) $dayOfWeek : null,
            ],
            [
                'check_in_time' => $validated['check_in_time'],
                'late_tolerance_minutes' => (int) $validated['late_tolerance_minutes'],
                'check_in_cutoff_time' => $validated['check_in_cutoff_time'],
                'check_out_start_time' => $validated['check_out_start_time'],
            ]
        );

        return back()->with('success', 'Aturan jam masuk & pulang berhasil disimpan.');
    }

    public function destroyRule(AttendanceRule $attendanceRule): RedirectResponse
    {
        $attendanceRule->delete();

        return back()->with('success', 'Aturan jam berhasil dihapus.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $validated = $this->validateHoliday($request);

        Holiday::create($validated);

        $range = $this->formatDateRangeLabel($validated['date'], $validated['end_date']);

        return back()->with('success', "Hari libur {$validated['name']} ({$range}) ditambahkan.");
    }

    public function updateHoliday(Request $request, Holiday $holiday): RedirectResponse
    {
        $validated = $this->validateHoliday($request, $holiday->id);

        $holiday->update($validated);

        $range = $this->formatDateRangeLabel($validated['date'], $validated['end_date']);

        return back()->with('success', "Hari libur {$holiday->name} ({$range}) diperbarui.");
    }

    public function destroyHoliday(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('success', 'Hari libur berhasil dihapus.');
    }

    public function storeCalendarEvent(Request $request): RedirectResponse
    {
        $validated = $this->validateCalendarEvent($request);

        $event = CalendarEvent::create([
            ...$validated,
            'source' => $request->user()?->role === 'admin' ? 'Manual Admin' : 'Waka Kurikulum',
            'academic_year' => AcademicYear::current()?->name,
        ]);

        $range = $this->formatDateRangeLabel($validated['start_date'], $validated['end_date']);

        return back()->with('success', "Agenda {$event->title} ({$range}) ditambahkan.");
    }

    public function updateCalendarEvent(Request $request, CalendarEvent $calendarEvent): RedirectResponse
    {
        $validated = $this->validateCalendarEvent($request);

        $calendarEvent->update($validated);

        $range = $this->formatDateRangeLabel($validated['start_date'], $validated['end_date']);

        return back()->with('success', "Agenda {$calendarEvent->title} ({$range}) diperbarui.");
    }

    public function destroyCalendarEvent(CalendarEvent $calendarEvent): RedirectResponse
    {
        $calendarEvent->delete();

        return back()->with('success', 'Agenda kalender berhasil dihapus.');
    }

    /**
     * @return array{date: string, end_date: string, name: string, description: ?string, is_national: bool}
     */
    private function validateHoliday(Request $request, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:date'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_national' => ['sometimes', 'boolean'],
        ], [
            'end_date.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai.',
        ]);

        $overlap = Holiday::query()
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->where('date', '<=', $validated['end_date'])
            ->where(function ($query) use ($validated): void {
                $query->where('end_date', '>=', $validated['date'])
                    ->orWhere(function ($query) use ($validated): void {
                        $query->whereNull('end_date')->where('date', '>=', $validated['date']);
                    });
            })
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'date' => 'Rentang tanggal beririsan dengan hari libur yang sudah terdaftar.',
            ]);
        }

        return [
            'date' => $validated['date'],
            'end_date' => $validated['end_date'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_national' => (bool) ($validated['is_national'] ?? true),
        ];
    }

    /**
     * @return array{start_date: string, end_date: string, title: string, category: string, description: ?string}
     */
    private function validateCalendarEvent(Request $request): array
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(['semester', 'mpls', 'asesmen', 'ujian', 'rapor', 'kegiatan'])],
            'description' => ['nullable', 'string', 'max:500'],
        ], [
            'end_date.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai.',
        ]);

        return [
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'title' => $validated['title'],
            'category' => $validated['category'],
            'description' => $validated['description'] ?? null,
        ];
    }

    private function formatDateRangeLabel(string $start, string $end): string
    {
        return $start === $end ? $start : "{$start} s.d. {$end}";
    }

    public function downloadTemplate(string $type): StreamedResponse
    {
        $isTeacher = $type === 'teachers';
        $headers = $isTeacher
            ? ['PegID', 'Nama Lengkap', 'Jabatan', 'No HP', 'Tugas Tambahan']
            : ['NISN', 'Nama Lengkap', 'Gender (L/P)', 'Nama Kelas', 'No HP Orang Tua'];
        $sample = $isTeacher
            ? ['199103032022011001', 'Contoh Guru S.Pd.', 'Guru Bahasa Arab', '081234567890', 'Waka Kurikulum, Guru Piket']
            : ['0123456999', 'Contoh Siswa', 'L', 'VII-A', '081398765432'];
        $notes = $isTeacher
            ? [
                'Isi data mulai baris ke-2 pada sheet Data.',
                'Kolom Jabatan diisi jabatan guru, mis. Guru Matematika.',
                'Kolom Tugas Tambahan opsional, pisahkan dengan koma bila lebih dari satu, mis. Waka Kurikulum, Guru Piket.',
                'Baris dengan PegID yang sudah terdaftar akan dilewati.',
            ]
            : [
                'Isi data mulai baris ke-2 pada sheet Data.',
                'Gender harus L atau P.',
                'Nama Kelas harus sesuai data kelas di aplikasi, mis. VII-A.',
                'Baris dengan NISN yang sudah terdaftar akan dilewati.',
            ];

        if (! class_exists(\ZipArchive::class)) {
            $filename = "template-import-{$type}.csv";

            return response()->streamDownload(function () use ($headers): void {
                $out = fopen('php://output', 'w');
                if ($out !== false) {
                    fwrite($out, "\xEF\xBB\xBF");
                    fputcsv($out, $headers);
                    fclose($out);
                }
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $filename = "template-import-{$type}.xlsx";

        return response()->streamDownload(function () use ($headers, $sample, $notes): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            // Sheet pertama hanya berisi header agar baris contoh tidak ikut terimpor.
            $writer->getCurrentSheet()->setName('Data');
            $writer->addRow(Row::fromValues($headers));
            $writer->addNewSheetAndMakeItCurrent()->setName('Contoh & Petunjuk');
            $writer->addRow(Row::fromValues($headers));
            $writer->addRow(Row::fromValues($sample));
            foreach ($notes as $note) {
                $writer->addRow(Row::fromValues([$note]));
            }
            $writer->close();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importExcel(Request $request, string $type): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,csv,txt', 'max:5120'],
        ], [
            'file.extensions' => 'Berkas impor harus berformat .xlsx atau .csv.',
            'file.required' => 'Pilih berkas Excel atau CSV yang akan diimpor.',
        ]);

        $uploaded = $request->file('file');
        $extension = strtolower($uploaded->getClientOriginalExtension() ?: $uploaded->extension() ?: '');
        $path = $uploaded->getRealPath();

        $maxImportRows = 2000;
        $rowLimitExceeded = false;

        /** @var list<array{row: int, cells: list<mixed>}> $rawRows */
        $rawRows = [];

        if ($extension === 'xlsx') {
            if (! class_exists(\ZipArchive::class)) {
                return back()->with('error', 'Ekstensi PHP zip belum aktif di server untuk membaca file .xlsx. Aktifkan extension=zip di php.ini atau unggah file berformat .csv.');
            }

            try {
                $reader = new Reader;
                $reader->open($path);
                foreach ($reader->getSheetIterator() as $sheet) {
                    $rowIndex = 0;
                    foreach ($sheet->getRowIterator() as $row) {
                        $rowIndex++;
                        if ($rowIndex === 1) {
                            continue;
                        }
                        if (count($rawRows) >= $maxImportRows) {
                            $rowLimitExceeded = true;
                            break;
                        }
                        $rawRows[] = ['row' => $rowIndex, 'cells' => $row->toArray()];
                    }
                    break;
                }
                $reader->close();
            } catch (\Throwable $e) {
                report($e);

                return back()->with('error', 'Berkas Excel tidak dapat dibaca. Pastikan file berformat .xlsx yang valid dan gunakan template terbaru.');
            }
        } else {
            $handle = fopen($path, 'r');
            if ($handle === false) {
                return back()->with('error', 'Gagal membaca berkas CSV yang diunggah.');
            }
            $rowIndex = 0;
            while (($cells = fgetcsv($handle)) !== false) {
                $rowIndex++;
                if ($rowIndex === 1) {
                    continue;
                }
                if (count($rawRows) >= $maxImportRows) {
                    $rowLimitExceeded = true;
                    break;
                }
                if (isset($cells[0])) {
                    $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cells[0]);
                }
                $rawRows[] = ['row' => $rowIndex, 'cells' => $cells];
            }
            fclose($handle);
        }

        if ($rowLimitExceeded) {
            return back()->with('error', "Jumlah baris melebihi batas maksimal {$maxImportRows} data per unggahan. Pecah berkas impor menjadi beberapa bagian.");
        }

        $imported = 0;
        $skipped = 0;
        /** @var list<string> $failureReasons */
        $failureReasons = [];

        $activeYear = AcademicYear::current();
        $classesByName = SchoolClass::query()
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->get()
            ->keyBy(fn (SchoolClass $c) => strtolower(trim($c->name)));

        $existingNips = $type === 'teachers'
            ? array_fill_keys(Teacher::query()->whereNotNull('nip')->pluck('nip')->all(), true)
            : [];
        $existingNisns = $type === 'students'
            ? array_fill_keys(Student::query()->whereNotNull('nisn')->pluck('nisn')->all(), true)
            : [];

        DB::transaction(function () use ($rawRows, $type, $classesByName, &$existingNips, &$existingNisns, &$imported, &$skipped, &$failureReasons): void {
            foreach ($rawRows as $entry) {
                $rowIndex = $entry['row'];
                $cells = $entry['cells'];
                $col0 = trim((string) ($cells[0] ?? ''));
                $col1 = trim((string) ($cells[1] ?? ''));

                if ($col0 === '' && $col1 === '') {
                    continue; // Blank row
                }
                if ($col1 === '') {
                    $skipped++;
                    $failureReasons[] = "Baris {$rowIndex}: Nama lengkap kosong";
                    continue;
                }

                if ($type === 'teachers') {
                    if ($col0 !== '' && isset($existingNips[$col0])) {
                        $skipped++;
                        $failureReasons[] = "Baris {$rowIndex}: PegID {$col0} sudah terdaftar";
                        continue;
                    }
                    $position = Teacher::stripInactiveSuffix(trim((string) ($cells[2] ?? 'Guru'))) ?? 'Guru';
                    $additionalTasks = Teacher::normalizeAdditionalTasks((string) ($cells[4] ?? ''));
                    Teacher::create([
                        'nip' => $col0 ?: null,
                        'name' => $col1,
                        'position' => $position,
                        'additional_tasks' => $additionalTasks === [] ? null : $additionalTasks,
                        'phone' => trim((string) ($cells[3] ?? '')) ?: null,
                        'is_active' => true,
                    ]);
                    if ($col0 !== '') {
                        $existingNips[$col0] = true;
                    }
                    $imported++;
                } else {
                    $genderRaw = strtoupper(trim((string) ($cells[2] ?? '')));
                    if (! in_array($genderRaw, ['L', 'P'], true)) {
                        $skipped++;
                        $failureReasons[] = "Baris {$rowIndex} ({$col1}): Gender harus L atau P";
                        continue;
                    }

                    $rawClassName = trim((string) ($cells[3] ?? ''));
                    $classroom = $classesByName->get(strtolower($rawClassName));
                    if (! $classroom) {
                        $skipped++;
                        $label = $rawClassName !== '' ? "'{$rawClassName}'" : '(kosong)';
                        $failureReasons[] = "Baris {$rowIndex} ({$col1}): Kelas {$label} tidak ditemukan";
                        continue;
                    }

                    if ($col0 !== '' && isset($existingNisns[$col0])) {
                        $skipped++;
                        $failureReasons[] = "Baris {$rowIndex} ({$col1}): NISN {$col0} sudah terdaftar";
                        continue;
                    }

                    Student::create([
                        'nisn' => $col0 ?: null,
                        'name' => $col1,
                        'gender' => $genderRaw,
                        'class_id' => $classroom->id,
                        'parent_phone' => trim((string) ($cells[4] ?? '')) ?: null,
                        'is_active' => true,
                    ]);
                    if ($col0 !== '') {
                        $existingNisns[$col0] = true;
                    }
                    $imported++;
                }
            }
        });

        $summary = "Import selesai: {$imported} data berhasil ditambahkan, {$skipped} dilewati.";
        if ($failureReasons !== []) {
            $preview = implode('; ', array_slice($failureReasons, 0, 5));
            $more = count($failureReasons) > 5 ? ' (+'.(count($failureReasons) - 5).' lainnya)' : '';
            $flashKey = $imported > 0 ? 'warning' : 'error';

            return back()->with($flashKey, "{$summary} Alasan: {$preview}{$more}.");
        }

        return back()->with('success', $summary);
    }

    public function exportCardsPdf(Request $request): \Illuminate\Http\Response
    {
        /** @var User $user */
        $user = $request->user();
        $isWali = $user->role === 'wali_kelas';

        $target = $request->query('target') === 'teacher' ? 'teacher' : 'student';
        $classId = $request->query('class_id') ? (int) $request->query('class_id') : null;

        if ($isWali) {
            if ($target === 'teacher') {
                abort(403, 'Wali kelas hanya dapat mencetak kartu QR siswa perwaliannya.');
            }
            $allowed = $user->activeHomeroomClassIds();
            if ($classId && ! in_array($classId, $allowed, true)) {
                abort(403, 'Kelas di luar perwalian Anda.');
            }
        }

        $setting = SchoolSetting::current();

        $qrOptions = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel' => EccLevel::M,
            'scale' => 5,
            'outputBase64' => true,
        ]);
        $qrGenerator = new QRCode($qrOptions);

        $cards = [];
        if ($target === 'teacher') {
            $items = Teacher::query()->where('is_active', true)->orderBy('name')->get();
            foreach ($items as $t) {
                $cards[] = [
                    'name' => $t->name,
                    'identifier' => $t->nip ? "PegID {$t->nip}" : 'Guru',
                    'sub' => $t->positionLabel(),
                    'token' => $t->qr_token,
                    'qrImage' => $qrGenerator->render($t->qr_token),
                    'badge' => 'KARTU GURU',
                ];
            }
        } else {
            $q = Student::query()->with('schoolClass')->where('is_active', true)->orderBy('name');
            if ($isWali) {
                $allowed = $user->activeHomeroomClassIds();
                $q->whereIn('class_id', $classId ? [$classId] : ($allowed === [] ? [-1] : $allowed));
            } elseif ($classId) {
                $q->where('class_id', $classId);
            }
            foreach ($q->get() as $s) {
                $cards[] = [
                    'name' => $s->name,
                    'identifier' => $s->nisn ? "NISN {$s->nisn}" : 'Siswa Aktif',
                    'sub' => 'Kelas '.($s->schoolClass?->name ?? '-'),
                    'token' => $s->qr_token,
                    'qrImage' => $qrGenerator->render($s->qr_token),
                    'badge' => 'KARTU PELAJAR',
                ];
            }
        }

        $logoDataUri = self::resolveLogoDataUri($setting);

        $pdf = Pdf::loadView('pdf.qr-cards', [
            'setting' => $setting,
            'logoDataUri' => $logoDataUri,
            'cards' => $cards,
            'targetLabel' => $target === 'teacher' ? 'Kartu QR Guru' : 'Kartu QR Siswa',
        ])->setPaper('a4', 'portrait');

        return $pdf->download("kartu-qr-{$target}.pdf");
    }

    public function downloadTeacherCardJpg(Teacher $teacher, QrCardImageService $cardImages): \Illuminate\Http\Response
    {
        $image = $cardImages->render([
            'name' => $teacher->name,
            'identifier' => $teacher->nip ? "PegID {$teacher->nip}" : 'Guru',
            'sub' => $teacher->positionLabel(),
            'token' => (string) $teacher->qr_token,
            'badge' => 'KARTU GURU',
        ], $this->schoolNameForCards());

        $slug = Str::slug($teacher->name) ?: 'guru-'.$teacher->id;

        return $this->qrCardJpgResponse($image, "kartu-qr-guru-{$slug}.jpg");
    }

    public function downloadStudentCardJpg(Student $student, QrCardImageService $cardImages): \Illuminate\Http\Response
    {
        $student->loadMissing('schoolClass');

        $image = $cardImages->render([
            'name' => $student->name,
            'identifier' => $student->nisn ? "NISN {$student->nisn}" : 'Siswa Aktif',
            'sub' => 'Kelas '.($student->schoolClass?->name ?? '-'),
            'token' => (string) $student->qr_token,
            'badge' => 'KARTU PELAJAR',
        ], $this->schoolNameForCards());

        $slug = Str::slug($student->name) ?: 'siswa-'.$student->id;

        return $this->qrCardJpgResponse($image, "kartu-qr-siswa-{$slug}.jpg");
    }

    private function schoolNameForCards(): string
    {
        return (string) (SchoolSetting::current()->name ?? '');
    }

    private function qrCardJpgResponse(string $image, string $filename): \Illuminate\Http\Response
    {
        return response($image, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => (string) strlen($image),
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function resolveLogoDataUri(?SchoolSetting $setting): ?string
    {
        if (! $setting || ! $setting->logo_path || ! Storage::disk('public')->exists($setting->logo_path)) {
            return null;
        }
        $disk = Storage::disk('public');
        $mime = $disk->mimeType($setting->logo_path) ?: 'image/png';
        $bytes = $disk->get($setting->logo_path);

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private function renderMaster(Request $request, string $tab): Response
    {
        /** @var User $user */
        $user = $request->user();
        $isWali = $user->role === 'wali_kelas';
        $isWaka = $user->role !== 'admin' && $user->isWakaKurikulum();

        // Jalur terbatas Waka Kurikulum untuk halaman Data Guru.
        if ($tab === 'teachers' && $isWaka) {
            return Inertia::render('MasterDataPage', [
                'initialTab' => 'teachers',
                'academicYears' => [],
                'classes' => [],
                'teachers' => Teacher::query()
                    ->with('user')
                    ->orderByDesc('is_active')
                    ->orderBy('name')
                    ->get()
                    ->map(fn ($t) => AttendanceSerializer::teacher($t, includeQrToken: false, includeAccount: false))
                    ->values(),
                'students' => [],
            ]);
        }

        if ($isWali) {
            $allowedClassIds = $user->activeHomeroomClassIds();
            $classes = SchoolClass::query()
                ->whereIn('id', $allowedClassIds === [] ? [-1] : $allowedClassIds)
                ->orderBy('level')
                ->orderBy('name')
                ->get();
            $students = Student::query()
                ->whereIn('class_id', $allowedClassIds === [] ? [-1] : $allowedClassIds)
                ->where('is_active', true)
                ->orderBy('name')
                ->get();

            return Inertia::render('MasterDataPage', [
                'initialTab' => 'cards',
                'academicYears' => AcademicYear::query()->where('is_active', true)->get()->map(fn ($y) => AttendanceSerializer::academicYear($y))->values(),
                'classes' => $classes->map(fn ($c) => AttendanceSerializer::classroom($c))->values(),
                'teachers' => [],
                'students' => $students->map(fn ($s) => AttendanceSerializer::student($s))->values(),
            ]);
        }

        // Muat hanya dataset yang dibutuhkan tab aktif untuk memangkas query & ukuran payload JSON.
        $academicYears = $tab === 'classes'
            ? AcademicYear::query()->orderByDesc('is_active')->orderByDesc('id')->get()->map(fn ($y) => AttendanceSerializer::academicYear($y))->values()
            : [];

        $classes = in_array($tab, ['students', 'classes', 'cards'], true)
            ? SchoolClass::query()->orderBy('level')->orderBy('name')->get()->map(fn ($c) => AttendanceSerializer::classroom($c))->values()
            : [];

        $teachers = match ($tab) {
            'teachers' => Teacher::query()
                ->with('user')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get()
                ->map(fn ($t) => AttendanceSerializer::teacher($t, includeAccount: true))
                ->values(),
            'classes' => Teacher::query()
                ->select(['id', 'name', 'position', 'is_active'])
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get()
                ->map(fn ($t) => AttendanceSerializer::teacher($t, includeQrToken: false, includeContact: false))
                ->values(),
            'cards' => Teacher::query()
                ->select(['id', 'nip', 'name', 'position', 'qr_token', 'is_active'])
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn ($t) => AttendanceSerializer::teacher($t, includeQrToken: true, includeContact: false))
                ->values(),
            default => [],
        };

        $students = match ($tab) {
            'students' => Student::query()
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get()
                ->map(fn ($s) => AttendanceSerializer::student($s))
                ->values(),
            'cards' => Student::query()
                ->select(['id', 'nisn', 'name', 'gender', 'class_id', 'qr_token', 'is_active'])
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn ($s) => AttendanceSerializer::student($s, includeQrToken: true, includeContact: false))
                ->values(),
            default => [],
        };

        return Inertia::render('MasterDataPage', [
            'initialTab' => $tab,
            'academicYears' => $academicYears,
            'classes' => $classes,
            'teachers' => $teachers,
            'students' => $students,
        ]);
    }

    private function renderSettings(string $tab): Response
    {
        $normalizedTab = match ($tab) {
            'academic-years', 'rules' => 'operational',
            'security' => 'school',
            default => $tab,
        };
        $setting = $normalizedTab === 'school' ? SchoolSetting::currentOrNull() : null;

        return Inertia::render('SettingsPage', [
            'initialTab' => $normalizedTab,
            'academicYears' => $normalizedTab === 'operational'
                ? AcademicYear::query()->orderByDesc('is_active')->orderByDesc('id')->get()->map(fn ($y) => AttendanceSerializer::academicYear($y))->values()
                : [],
            'rules' => $normalizedTab === 'operational'
                ? AttendanceRule::query()->orderBy('target_type')->orderBy('day_of_week')->get()->map(fn ($r) => AttendanceSerializer::rule($r))->values()
                : [],
            'users' => $normalizedTab === 'users'
                ? User::query()->whereIn('role', ['admin', 'piket', 'kepala_madrasah'])->orderBy('role')->orderBy('name')->get()->map(fn ($u) => AttendanceSerializer::user($u))->values()
                : [],
            'recaptchaConfig' => $normalizedTab === 'school'
                ? [
                    'enabled' => (bool) ($setting?->recaptcha_enabled ?? false),
                    'siteKey' => (string) ($setting?->recaptcha_site_key ?? ''),
                    'secretKey' => (string) ($setting?->recaptcha_secret_key ?? ''),
                ]
                : null,
        ]);
    }
}
