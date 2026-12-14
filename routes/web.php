<?php

use App\Http\Controllers\AdminBiroTiga\KelolaAlumni\DaftarAlumniController;
use App\Http\Controllers\AdminBiroTiga\KelolaAlumni\DetailAlumniController;
use App\Http\Controllers\AdminFakultas\Dashboard\DashboardController as DashboardFakultasController;
use App\Http\Controllers\AdminFakultas\KelolaAlumni\DaftarAlumniFakultasController;
use App\Http\Controllers\AdminFakultas\KelolaAlumni\DetailAlumniFakultasController;
use App\Http\Controllers\AdminFakultas\VerifikasiPerusahaan\VerifikasiPerusahaanFakultasController;
use App\Http\Controllers\AdminProdi\KelolaAlumni\DaftarAlumniProdiController;
use App\Http\Controllers\AdminProdi\KelolaPertanyaan\KelolaSectionProdiController;
use App\Http\Controllers\AdminProdi\VerifikasiPerusahaan\VerifikasiPerusahaanProdiController;
use App\Http\Controllers\Alumni\Dashboard\DashboardController;
use App\Http\Controllers\Alumni\Kuesioner\KuesionerController;
use App\Http\Controllers\Alumni\Kuesioner\KuesionerProdiController;
use App\Http\Controllers\Alumni\Kuesioner\SimpanJawabanController;
use App\Http\Controllers\Alumni\Profil\ProfilController;
use App\Http\Controllers\Alumni\Profil\SimpanProfilController;
use App\Http\Controllers\EvaluasiAtasanController;
use App\Http\Controllers\Otentikasi\LoginController;
use App\Http\Controllers\Otentikasi\LupaKataSandiController;
use App\Http\Controllers\Otentikasi\UbahKataSandiController;
use App\Http\Controllers\Shared\Analytics\AtasanAnalyticsController;
use App\Http\Controllers\Shared\Analytics\ProdiAnalyticsController;
use App\Http\Controllers\Shared\Analytics\TracerAnalyticsController;
use App\Http\Controllers\Shared\DataAtasan\DaftarAtasanController;
use App\Http\Controllers\Shared\Kuesioner\KelolaKuesionerProdiController;
use App\Http\Controllers\Shared\LinkedInSyncController;
use App\Http\Controllers\SuperAdmin\KelolaAlumni\DaftarAlumniSuperAdminController;
use App\Http\Controllers\SuperAdmin\KelolaAlumni\DetailAlumniSuperAdminController;
use App\Http\Controllers\SuperAdmin\KelolaEvaluasiAtasanController;
use App\Http\Controllers\SuperAdmin\KelolaPertanyaan\DaftarPertanyaanController;
use App\Http\Controllers\SuperAdmin\KelolaPertanyaan\KelolaOpsiController;
use App\Http\Controllers\SuperAdmin\KelolaPertanyaan\SimpanPertanyaanController;
use App\Http\Controllers\SuperAdmin\KelolaSection\KelolaKuesionerController;
use App\Http\Controllers\SuperAdmin\KelolaSection\KelolaSectionController;
use App\Http\Controllers\SuperAdmin\LogAktivitasController;
use App\Http\Controllers\SuperAdmin\ManajemenAkunController;
use App\Http\Controllers\SuperAdmin\MasterWilayah\MasterWilayahController;
use App\Http\Controllers\SuperAdmin\Perusahaan\VerifikasiPerusahaanSuperAdminController;
use App\Http\Controllers\Tamu\BerandaController;
use App\Models\Atasan;
use App\Models\Biodata;
use App\Models\EvaluasiAtasan;
use App\Models\KuesionerJawaban;
use App\Models\KuesionerOpsi;
use App\Models\KuesionerPertanyaan;
use App\Models\KuesionerSection;
use App\Models\KuesionerSectionPertanyaan;
use App\Models\LinkedinSyncResult;
use App\Models\Perusahaan;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash; // Facade Hash untuk mengenkripsi password fixture pengujian lokal.
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Peta Rute Utama Aplikasi Tracer Study UKDW (`routes/web.php`)
|--------------------------------------------------------------------------
| 1. Publik & Otentikasi:
|    - `/` -> BerandaController -> `Tamu/Beranda.vue`
|    - `/login`, `/lupa-kata-sandi`, `/reset-password/{token}` -> LoginController / LupaKataSandiController
|    - `/evaluasi-atasan/{token}` -> EvaluasiAtasanController (tanpa login, validasi token unik)
| 2. Portal Alumni (`/alumni/*`, middleware `auth`, `role:alumni`):
|    - `/alumni/dashboard`, `/alumni/profile`, `/alumni/kuesioner`, `/alumni/kuesioner-prodi`
| 3. Portal Admin (`/superadmin/*`, `/fakultas/*`, `/prodi/*`, `/biro3/*`):
|    - `/alumni` -> Direktori Alumni (`AlumniDirectoryQueryService` -> `AlumniDirectoryShared.vue`)
|    - `/alumni/{id}` -> Detail & Audit Alumni (`AlumniDetailShared.vue`)
|    - `/atasan` -> Master Data Atasan (`AtasanDirectoryQueryService` -> `Shared/DataAtasan/Index.vue`)
|    - `/perusahaan` -> Master Data Perusahaan (`PerusahaanDirectoryQueryService` -> `SuperAdmin/Perusahaan/Index.vue`)
|    - `/analitik`, `/grafik-prodi`, `/grafik-atasan` -> Grafik Analitik & Evaluasi Atasan
|--------------------------------------------------------------------------
*/

// =========================================================================
// Rute Tamu & Akses Publik (Guest / Public Token)
// =========================================================================
// Rute halaman beranda publik (dapat diakses tanpa login).
Route::get('/', [BerandaController::class, 'tampilkanBeranda']);

// Public Route: Kuesioner Evaluasi Pengguna Lulusan / Atasan UKDW (Tanpa Login, dilindungi rate-limit throttle).
Route::get('/evaluasi-atasan', [EvaluasiAtasanController::class, 'index'])->name('evaluasi-atasan.index');
Route::get('/evaluasi-atasan/{token}', [EvaluasiAtasanController::class, 'show'])->middleware('throttle:30,1')->name('evaluasi-atasan.show'); // Maks 30 req/menit untuk buka form via token unik.
Route::post('/evaluasi-atasan/{token}', [EvaluasiAtasanController::class, 'store'])->middleware('throttle:10,1')->name('evaluasi-atasan.store'); // Maks 10 req/menit untuk submit jawaban atasan.

// Rute bantu khusus environment 'local' (untuk login cepat & reset fixture pengujian otomatis).
if (app()->environment('local')) {
    Route::get('/dev-login-admin', function () {
        $user = User::where('role', 'superadmin')->orWhere('username', 'superadmin')->first();
        if ($user) {
            Auth::login($user);
        }

        return redirect('/superadmin/dashboard');
    });

    Route::get('/dev-reset-test-superadmin', function () {
        $sa = User::where('username', 'superadmin')->first();
        if ($sa) {
            $sa->update([
                'password' => Hash::make('password123'),
                'must_change_password' => false,
            ]);
        }

        return response()->json([
            'status' => 'ready',
            'message' => 'Fixture pengujian Super Administrator siap.',
        ]);
    });

    Route::get('/dev-login-alumni', function () {
        $user = User::where('username', '72220001')->first()
            ?? User::where('role', 'alumni')->where('must_change_password', 0)->first();
        if ($user) {
            Auth::login($user);
        }

        return redirect('/alumni/dashboard');
    });

    Route::get('/dev-login-alumni-must-change', function () {
        $user = User::where('username', '11220001')->first()
            ?? User::where('role', 'alumni')->where('must_change_password', 1)->first();
        if ($user) {
            Auth::login($user);
        }

        return redirect('/change-password');
    });

    Route::get('/dev-logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect('/login');
    });

    Route::get('/dev-reset-test-alumni', function () {
        // 1. Pastikan Joshua Andrean (72220001) aktif dengan password123
        $joshua = User::where('username', '72220001')->first();
        if ($joshua) {
            $joshua->update([
                'password' => Hash::make('password123'),
                'must_change_password' => false,
            ]);
        }

        // 2. Pastikan Adrian (11220001) berstatus must_change_password = true dengan DOB 15082004
        $adrian = User::where('username', '11220001')->first();
        if ($adrian) {
            $adrian->update([
                'password' => Hash::make('15082004'),
                'must_change_password' => true,
            ]);
        }

        return response()->json([
            'status' => 'ready',
            'message' => 'Fixture pengujian Alumni Tracer Study siap.',
        ]);
    });

    Route::get('/dev-login-prodi', function () {
        $user = User::where('username', 'admin_si')->first();
        if ($user) {
            Auth::login($user);
        }

        return redirect('/prodi/dashboard');
    });

    Route::get('/dev-login-fakultas', function () {
        $user = User::where('username', 'admin_fti')->first()
            ?? User::where('role', 'admin_fakultas')->first();
        if ($user) {
            Auth::login($user);
        }

        return redirect('/fakultas/dashboard');
    });

    Route::get('/dev-reset-test-fakultas', function () {
        $user = User::where('username', 'admin_fti')->first();
        if ($user) {
            $user->update([
                'password' => Hash::make('password123'),
                'must_change_password' => false,
            ]);
        }

        return response()->json([
            'status' => 'ready',
            'message' => 'Fixture pengujian Admin Fakultas siap.',
        ]);
    });

    Route::get('/dev-login-biro3', function () {
        $user = User::where('username', 'admin_biro3')->first()
            ?? User::where('role', 'admin_biro3')->first();
        if ($user) {
            Auth::login($user);
        }

        return redirect('/biro3/dashboard');
    });

    Route::get('/dev-reset-test-biro3', function () {
        $user = User::where('username', 'admin_biro3')->first();
        if ($user) {
            $user->update([
                'password' => Hash::make('password123'),
                'must_change_password' => false,
            ]);
        }

        return response()->json([
            'status' => 'ready',
            'message' => 'Fixture pengujian Admin Biro 3 siap.',
        ]);
    });

    Route::get('/dev-reset-test-perusahaan', function () {
        $p = Perusahaan::firstOrCreate(
            ['nama_perusahaan' => 'PT Tokopedia Mitra Jaya'],
            [
                'status_verifikasi' => 'Menunggu Verifikasi',
                'created_by_kode_prodi' => '72',
                'skala' => 'Nasional',
                'jenis_lokasi' => 'Dalam Negeri',
                'jenis_perusahaan' => 'Perusahaan swasta',
            ]
        );
        $p->status_verifikasi = 'Menunggu Verifikasi';
        $p->created_by_kode_prodi = '72';
        $p->save();

        $j = Biodata::find(1);
        if ($j) {
            $j->perusahaan_id = $p->id;
            $j->posisi_jabatan = 'Junior Software Engineer';
            $j->save();
        }

        return response()->json(['status' => 'ready', 'company_id' => $p->id]);
    });

    Route::get('/dev-reset-test-kuesioner-prodi', function () {
        // 1. Bersihkan section uji coba Katalon
        $testSections = KuesionerSection::where('target', 'prodi')
            ->where('kode_prodi', '72')
            ->where(function ($q) {
                $q->where('judul', 'like', '%[UJI-KATALON]%')
                    ->orWhere('judul', 'like', '%Test%')
                    ->orWhere('judul', 'like', '%tes%');
            })
            ->get();

        foreach ($testSections as $sec) {
            KuesionerSectionPertanyaan::where('section_id', $sec->id)->delete();
            $sec->delete();
        }

        // 2. Bersihkan pertanyaan uji coba khusus prodi 72 berlabel [UJI-KATALON]
        $testQuestions = KuesionerPertanyaan::where('pemilik_kode_prodi', '72')
            ->where('label_pertanyaan', 'like', '%[UJI-KATALON]%')
            ->get();

        foreach ($testQuestions as $q) {
            KuesionerOpsi::where('pertanyaan_id', $q->id)->delete();
            KuesionerSectionPertanyaan::where('pertanyaan_id', $q->id)->delete();
            $q->delete();
        }

        // 3. Pastikan alumni Joshua Andrean (id 1) memiliki nomor WA dan email valid
        $j = Biodata::find(1);
        if ($j) {
            $j->nomor_telepon = '085866408193';
            $j->email_pribadi = 'clara.ak.dewi@gmail.com';
            $j->save();
        }

        // 4. Pastikan Jovan Yulianto (biodata_id: 77) berstatus pending agar tombol preview selalu siap diuji
        LinkedinSyncResult::where('biodata_id', 77)->update(['status' => 'pending']);

        return response()->json([
            'status' => 'ready',
            'message' => 'Fixture kuesioner prodi & alumni SI siap diuji.',
        ]);
    });

    Route::get('/dev-reset-test-evaluasi-atasan', function () {
        $evaluasi = EvaluasiAtasan::where('token', 'evaluasi-atasan-2026-demo')->first();
        if ($evaluasi) {
            $evaluasi->update([
                'is_submitted' => false,
                'submitted_at' => null,
            ]);
            KuesionerJawaban::where('evaluasi_atasan_id', $evaluasi->id)->delete();
        } else {
            $biodata = Biodata::first();
            $atasan = Atasan::first();
            $perusahaan = Perusahaan::first();
            if ($biodata && $atasan) {
                $evaluasi = EvaluasiAtasan::create([
                    'biodata_id' => $biodata->id,
                    'atasan_id' => $atasan->id,
                    'perusahaan_id' => $perusahaan?->id,
                    'token' => 'evaluasi-atasan-2026-demo',
                    'is_submitted' => false,
                ]);
            }
        }

        return response()->json([
            'status' => 'ready',
            'token' => 'evaluasi-atasan-2026-demo',
            'message' => 'Fixture Evaluasi Pengguna Lulusan (Atasan) siap diuji.',
        ]);
    });
}

// Grup rute untuk pengguna yang BELUM login (guest): Login, Lupa Password, Reset Password.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'tampilkanHalamanLogin'])->name('login');
    // Throttle dilonggarkan menjadi 120 per menit untuk mendukung kelancaran pengujian automasi Black-Box (Katalon).
    Route::post('/login', [LoginController::class, 'prosesLogin'])->middleware('throttle:120,1');

    // Lupa & Reset Kata Sandi via Email (dengan pembatasan percobaan / throttle).
    Route::get('/forgot-password', [LupaKataSandiController::class, 'tampilkanHalamanLupaKataSandi'])->name('password.request');
    Route::post('/forgot-password', [LupaKataSandiController::class, 'prosesKirimLinkReset'])->middleware('throttle:10,1')->name('password.email');
    Route::get('/reset-password/{token}', [LupaKataSandiController::class, 'tampilkanHalamanResetKataSandi'])->name('password.reset');
    Route::post('/reset-password', [LupaKataSandiController::class, 'prosesResetKataSandi'])->middleware('throttle:5,1')->name('password.update');
});

// =========================================================================
// Rute Otentikasi Sesi (Logout)
// =========================================================================
// Rute logout hanya untuk user yang sedang login (auth) via POST untuk menghapus sesi & regenerasi CSRF token.
Route::post('/logout', [LoginController::class, 'prosesLogout'])->middleware('auth')->name('logout');

// =========================================================================
// Rute Terotentikasi (Authenticated)
// =========================================================================
Route::middleware('auth')->group(function () {

    // Halaman ganti kata sandi wajib (diakses sebelum middleware must_change_password).
    Route::get('/change-password', [UbahKataSandiController::class, 'tampilkanUbahKataSandi'])->name('change-password');
    Route::redirect('/ubah-kata-sandi', '/change-password');
    Route::post('/change-password', [UbahKataSandiController::class, 'prosesUbahKataSandi']);

    // API endpoint helper wilayah untuk cascading dropdown asinkron (Kabupaten berdasarkan Provinsi).
    Route::get('/api/wilayah/kabupaten/{kodeProvinsi}', [MasterWilayahController::class, 'getKabupatenByProvinsi'])->name('api.wilayah.kabupaten');

    // Rute yang mengharuskan password bawaan (tanggal lahir) sudah diganti terlebih dahulu.
    Route::middleware('must_change_password')->group(function () {

        // Rute Tambah & Usul Perusahaan via Modal (Dapat diakses oleh Alumni & seluruh Admin pengelola)
        Route::middleware('role:alumni,admin_prodi,admin_fakultas,admin_biro3,superadmin')->group(function () {
            Route::post('/alumni/company', [SimpanProfilController::class, 'tambahPerusahaanBaru'])->name('alumni.company.store');
            Route::post('/alumni/company/request-update', [SimpanProfilController::class, 'usulkanPembaruanPerusahaan'])->name('alumni.company.request-update');
        });

        // -----------------------------------------------------------------
        // Rute Alumni
        // -----------------------------------------------------------------
        Route::middleware('role:alumni')->group(function () {
            // Redirect /alumni ke Dashboard
            Route::redirect('/alumni', '/alumni/dashboard');

            // Dashboard
            Route::get('/alumni/dashboard', [DashboardController::class, 'tampilkanDashboard'])->name('alumni.dashboard');

            // Profil
            Route::get('/alumni/profile', [ProfilController::class, 'tampilkanHalamanProfil'])->name('alumni.profile');
            Route::redirect('/alumni/profil', '/alumni/profile');
            Route::post('/alumni/profile', [SimpanProfilController::class, 'simpanPerubahanProfil'])->name('alumni.profile.simpan');

            // Kuesioner Umum Tracer Study
            Route::get('/alumni/kuesioner', [KuesionerController::class, 'tampilkanKuesioner'])->name('alumni.kuesioner');
            Route::post('/alumni/kuesioner', [SimpanJawabanController::class, 'simpanJawabanKuesioner'])->name('alumni.kuesioner.simpan');

            // Kuesioner Khusus Program Studi
            Route::get('/alumni/kuesioner-prodi', [KuesionerProdiController::class, 'tampilkanKuesionerProdi'])->name('alumni.kuesioner-prodi');
            Route::post('/alumni/kuesioner-prodi', [KuesionerProdiController::class, 'simpanJawaban'])->name('alumni.kuesioner-prodi.simpan');
        });

        // -----------------------------------------------------------------
        // Rute Undangan Evaluasi Atasan (Alumni & Seluruh Administrator)
        // -----------------------------------------------------------------
        Route::middleware('role:alumni,superadmin,admin_fakultas,admin_prodi,admin_biro3')->group(function () {
            Route::post('/alumni/kirim-email-atasan', [SimpanProfilController::class, 'kirimEmailAtasan'])->name('alumni.kirim-email-atasan');
        });

        // -----------------------------------------------------------------
        // Rute Admin Biro 3 (Biro Kemahasiswaan, Alumni & Pengembangan Karir)
        // -----------------------------------------------------------------
        Route::middleware('role:admin_biro3')->group(function () {
            // Dashboard Utama Biro 3
            Route::get('/biro3/dashboard', [App\Http\Controllers\AdminBiroTiga\Dashboard\DashboardController::class, 'tampilkanDashboard'])->name('biro3.dashboard');

            // Direktori & Ekspor Data Alumni Universitas (Read-Only)
            Route::get('/biro3/alumni', [DaftarAlumniController::class, 'tampilkanDaftarAlumni'])->name('biro3.alumni.index');
            Route::get('/biro3/alumni/export-excel-prodi', [DaftarAlumniController::class, 'exportExcelProdi'])->name('biro3.alumni.export-excel-prodi');
            Route::get('/biro3/alumni/export-zip', [DaftarAlumniController::class, 'exportZip'])->name('biro3.alumni.export-zip');
            Route::get('/biro3/alumni/{id}', [DetailAlumniController::class, 'tampilkanDetailAlumni'])->name('biro3.alumni.show');
            Route::get('/biro3/alumni/{id}/export-excel', [DetailAlumniController::class, 'exportExcel'])->name('biro3.alumni.export-excel');

            // Analitik Tracer Study Universitas & Evaluasi Atasan (Read-Only)
            Route::get('/biro3/analitik', [TracerAnalyticsController::class, 'index'])->name('biro3.analytics.index');
            Route::get('/biro3/analitik/data', [TracerAnalyticsController::class, 'data'])->name('biro3.analytics.data');
            Route::get('/biro3/analitik/export-response-rate', [TracerAnalyticsController::class, 'exportResponseRate'])->name('biro3.analytics.export_response_rate');
            Route::get('/biro3/analitik/export-all-data', [TracerAnalyticsController::class, 'exportAllData'])->name('biro3.analytics.export_all_data');
            Route::get('/biro3/analitik/alumni/{id}', [DetailAlumniController::class, 'tampilkanDetailAlumni'])->name('biro3.analytics.alumni.show');
            Route::get('/biro3/analitik-atasan', [AtasanAnalyticsController::class, 'index'])->name('biro3.analytics-atasan.index');
            Route::get('/biro3/analitik-atasan/data', [AtasanAnalyticsController::class, 'data'])->name('biro3.analytics-atasan.data');
        });

        // -----------------------------------------------------------------
        // Rute Admin Prodi (Program Studi)
        // -----------------------------------------------------------------
        Route::middleware('role:admin_prodi')->group(function () {
            // Pengaturan Kuesioner Prodi dalam lingkup Prodi yang sedang login
            Route::get('/prodi/kuesioner', [KelolaKuesionerProdiController::class, 'index'])->name('prodi.kuesioner.index');
            Route::post('/prodi/kuesioner/sections', [KelolaKuesionerProdiController::class, 'storeSection'])->name('prodi.kuesioner.sections.store');
            Route::put('/prodi/kuesioner/sections/{id}', [KelolaKuesionerProdiController::class, 'updateSection'])->name('prodi.kuesioner.sections.update');
            Route::delete('/prodi/kuesioner/sections/{id}', [KelolaKuesionerProdiController::class, 'destroySection'])->name('prodi.kuesioner.sections.destroy');
            Route::post('/prodi/kuesioner/sections/reorder', [KelolaKuesionerProdiController::class, 'reorderSection'])->name('prodi.kuesioner.sections.reorder');
            Route::post('/prodi/kuesioner/pertanyaan', [KelolaKuesionerProdiController::class, 'storeQuestion'])->name('prodi.kuesioner.pertanyaan.store');
            Route::put('/prodi/kuesioner/pertanyaan/{questionId}', [KelolaKuesionerProdiController::class, 'updateQuestion'])->name('prodi.kuesioner.pertanyaan.update');
            Route::delete('/prodi/kuesioner/pertanyaan/{placementId}', [KelolaKuesionerProdiController::class, 'destroyQuestion'])->name('prodi.kuesioner.pertanyaan.destroy');
            Route::post('/prodi/kuesioner/pertanyaan/reorder', [KelolaKuesionerProdiController::class, 'reorderQuestion'])->name('prodi.kuesioner.pertanyaan.reorder');
            Route::post('/prodi/kuesioner/pertanyaan/{questionId}/toggle-active', [KelolaKuesionerProdiController::class, 'toggleActive'])->name('prodi.kuesioner.pertanyaan.toggle-active');
            Route::post('/prodi/kuesioner/penempatan/{placementId}/toggle-active', [KelolaKuesionerProdiController::class, 'togglePlacementActive'])->name('prodi.kuesioner.penempatan.toggle-active');
            Route::post('/prodi/kuesioner/opsi', [KelolaKuesionerProdiController::class, 'storeOption'])->name('prodi.kuesioner.opsi.store');
            Route::put('/prodi/kuesioner/opsi/{id}', [KelolaKuesionerProdiController::class, 'updateOption'])->name('prodi.kuesioner.opsi.update');
            Route::delete('/prodi/kuesioner/opsi/{id}', [KelolaKuesionerProdiController::class, 'destroyOption'])->name('prodi.kuesioner.opsi.destroy');
            Route::post('/prodi/kuesioner/bank/attach', [KelolaKuesionerProdiController::class, 'attachFromBank'])->name('prodi.kuesioner.bank.attach');

            // Dashboard Utama Program Studi
            Route::get('/prodi/dashboard', [App\Http\Controllers\AdminProdi\Dashboard\DashboardController::class, 'tampilkanDashboard'])->name('prodi.dashboard');

            // Direktori & Detail Alumni Khusus Program Studi
            Route::get('/prodi/alumni', [DaftarAlumniProdiController::class, 'index'])->name('prodi.alumni.index');
            Route::get('/prodi/alumni/export-excel-prodi', [DaftarAlumniProdiController::class, 'exportExcelProdi'])->name('prodi.alumni.export-excel-prodi');
            Route::post('/prodi/alumni/blast-email', [DaftarAlumniProdiController::class, 'blastEmail'])->name('prodi.alumni.blast-email');
            Route::post('/prodi/alumni/{id}/send-email', [DaftarAlumniProdiController::class, 'sendReminderEmail'])->name('prodi.alumni.send-email');
            Route::get('/prodi/alumni/{id}', [DaftarAlumniProdiController::class, 'show'])->name('prodi.alumni.show');
            Route::get('/prodi/alumni/{id}/export-excel', [DaftarAlumniProdiController::class, 'exportExcel'])->name('prodi.alumni.export-excel');
            Route::post('/prodi/alumni/{id}/profile', [DaftarAlumniProdiController::class, 'updateProfile'])->name('prodi.alumni.profile.update');

            // Kelola Section Kuesioner Prodi
            Route::get('/prodi/sections', [KelolaSectionProdiController::class, 'index'])->name('prodi.sections.index');
            Route::post('/prodi/sections/reorder', [KelolaSectionProdiController::class, 'reorder'])->name('prodi.sections.reorder');
            Route::post('/prodi/sections', [KelolaSectionProdiController::class, 'store'])->name('prodi.sections.store');
            Route::put('/prodi/sections/{id}', [KelolaSectionProdiController::class, 'update'])->name('prodi.sections.update');
            Route::delete('/prodi/sections/{id}', [KelolaSectionProdiController::class, 'destroy'])->name('prodi.sections.destroy');

            // Verifikasi & Approval Perusahaan Pengajuan Alumni (Khusus Prodi)
            Route::get('/prodi/perusahaan', [VerifikasiPerusahaanProdiController::class, 'index'])->name('prodi.perusahaan.index');
            Route::post('/prodi/perusahaan', [VerifikasiPerusahaanProdiController::class, 'store'])->name('prodi.perusahaan.store');
            Route::post('/prodi/perusahaan/{id}/verify', [VerifikasiPerusahaanProdiController::class, 'verify'])->name('prodi.perusahaan.verify');
            Route::post('/prodi/perusahaan/{id}/replace', [VerifikasiPerusahaanProdiController::class, 'replace'])->name('prodi.perusahaan.replace');
            Route::put('/prodi/perusahaan/{id}', [VerifikasiPerusahaanProdiController::class, 'updateAndVerify'])->name('prodi.perusahaan.update');
            Route::post('/prodi/perusahaan/{id}/reject', [VerifikasiPerusahaanProdiController::class, 'reject'])->name('prodi.perusahaan.reject');
            Route::delete('/prodi/perusahaan/{id}', [VerifikasiPerusahaanProdiController::class, 'destroy'])->name('prodi.perusahaan.destroy');
            Route::get('/prodi/perusahaan/search-verified', [VerifikasiPerusahaanProdiController::class, 'searchVerified'])->name('prodi.perusahaan.search-verified');
            Route::get('/prodi/perusahaan/{id}/recommendations', [VerifikasiPerusahaanProdiController::class, 'recommendations'])->name('prodi.perusahaan.recommendations');
            Route::post('/prodi/perusahaan/{id}/update-requests/{logId}/approve', [VerifikasiPerusahaanProdiController::class, 'approveUpdateRequest'])->name('prodi.perusahaan.update-requests.approve');
            Route::post('/prodi/perusahaan/{id}/update-requests/{logId}/reject', [VerifikasiPerusahaanProdiController::class, 'rejectUpdateRequest'])->name('prodi.perusahaan.update-requests.reject');

            // Sinkronisasi Profil LinkedIn Khusus Program Studi
            Route::get('/prodi/linkedin-sync', [LinkedInSyncController::class, 'index'])->name('prodi.linkedin-sync.index');
            Route::post('/prodi/linkedin-sync/batch', [LinkedInSyncController::class, 'syncBatch'])->name('prodi.linkedin-sync.batch');
            Route::patch('/prodi/linkedin-sync/{id}/url', [LinkedInSyncController::class, 'updateUrl'])->name('prodi.linkedin-sync.url.update');
            Route::post('/prodi/linkedin-sync/{id}', [LinkedInSyncController::class, 'syncSingle'])->name('prodi.linkedin-sync.single');
            Route::get('/prodi/linkedin-sync/results/{id}', [LinkedInSyncController::class, 'showResult'])->name('prodi.linkedin-sync.result.show');
            Route::post('/prodi/linkedin-sync/results/{id}/approve', [LinkedInSyncController::class, 'approveResult'])->name('prodi.linkedin-sync.result.approve');
            Route::post('/prodi/linkedin-sync/results/{id}/plot-again', [LinkedInSyncController::class, 'plotAgain'])->name('prodi.linkedin-sync.result.plot-again');
            Route::post('/prodi/linkedin-sync/results/{id}/reject', [LinkedInSyncController::class, 'rejectResult'])->name('prodi.linkedin-sync.result.reject');
            Route::get('/prodi/linkedin-sync/alumni/{id}/history', [LinkedInSyncController::class, 'history'])->name('prodi.linkedin-sync.alumni.history');

            // Analitik Tracer Study Khusus Program Studi
            Route::get('/prodi/analitik', [TracerAnalyticsController::class, 'index'])->name('prodi.analytics.index');
            Route::get('/prodi/analitik/data', [TracerAnalyticsController::class, 'data'])->name('prodi.analytics.data');
            Route::get('/prodi/analitik/export-response-rate', [TracerAnalyticsController::class, 'exportResponseRate'])->name('prodi.analytics.export_response_rate');
            Route::get('/prodi/analitik/export-all-data', [TracerAnalyticsController::class, 'exportAllData'])->name('prodi.analytics.export_all_data');
            Route::get('/prodi/analitik/alumni/{id}', [DaftarAlumniProdiController::class, 'show'])->name('prodi.analytics.alumni.show');
            Route::get('/prodi/analitik-prodi', [ProdiAnalyticsController::class, 'index'])->name('prodi.analytics-prodi.index');
            Route::get('/prodi/analitik-prodi/data', [ProdiAnalyticsController::class, 'data'])->name('prodi.analytics-prodi.data');
            Route::get('/prodi/analitik-atasan', [AtasanAnalyticsController::class, 'index'])->name('prodi.analytics-atasan.index');
            Route::get('/prodi/analitik-atasan/data', [AtasanAnalyticsController::class, 'data'])->name('prodi.analytics-atasan.data');
            Route::get('/prodi/atasan', [DaftarAtasanController::class, 'index'])->name('prodi.atasan.index');
            Route::get('/prodi/atasan/export-excel', [DaftarAtasanController::class, 'exportExcel'])->name('prodi.atasan.export-excel');
            Route::post('/prodi/atasan', [DaftarAtasanController::class, 'store'])->name('prodi.atasan.store');
            Route::put('/prodi/atasan/{id}', [DaftarAtasanController::class, 'update'])->name('prodi.atasan.update');
            Route::post('/prodi/atasan/perusahaan', [DaftarAtasanController::class, 'storePerusahaan'])->name('prodi.atasan.perusahaan.store');
        });

        // -----------------------------------------------------------------
        // Rute Admin Fakultas (Dekanat & Gugus Kendali Mutu Fakultas)
        // -----------------------------------------------------------------
        Route::middleware('role:admin_fakultas')->group(function () {
            // Pengaturan Kuesioner Prodi untuk seluruh Prodi dalam Fakultas
            Route::get('/fakultas/prodi-kuesioner', [KelolaKuesionerProdiController::class, 'index'])->name('fakultas.prodi-kuesioner.index');
            Route::post('/fakultas/prodi-kuesioner/sections', [KelolaKuesionerProdiController::class, 'storeSection'])->name('fakultas.prodi-kuesioner.sections.store');
            Route::put('/fakultas/prodi-kuesioner/sections/{id}', [KelolaKuesionerProdiController::class, 'updateSection'])->name('fakultas.prodi-kuesioner.sections.update');
            Route::delete('/fakultas/prodi-kuesioner/sections/{id}', [KelolaKuesionerProdiController::class, 'destroySection'])->name('fakultas.prodi-kuesioner.sections.destroy');
            Route::post('/fakultas/prodi-kuesioner/sections/reorder', [KelolaKuesionerProdiController::class, 'reorderSection'])->name('fakultas.prodi-kuesioner.sections.reorder');
            Route::post('/fakultas/prodi-kuesioner/pertanyaan', [KelolaKuesionerProdiController::class, 'storeQuestion'])->name('fakultas.prodi-kuesioner.pertanyaan.store');
            Route::put('/fakultas/prodi-kuesioner/pertanyaan/{questionId}', [KelolaKuesionerProdiController::class, 'updateQuestion'])->name('fakultas.prodi-kuesioner.pertanyaan.update');
            Route::delete('/fakultas/prodi-kuesioner/pertanyaan/{placementId}', [KelolaKuesionerProdiController::class, 'destroyQuestion'])->name('fakultas.prodi-kuesioner.pertanyaan.destroy');
            Route::post('/fakultas/prodi-kuesioner/pertanyaan/reorder', [KelolaKuesionerProdiController::class, 'reorderQuestion'])->name('fakultas.prodi-kuesioner.pertanyaan.reorder');
            Route::post('/fakultas/prodi-kuesioner/pertanyaan/{questionId}/toggle-active', [KelolaKuesionerProdiController::class, 'toggleActive'])->name('fakultas.prodi-kuesioner.pertanyaan.toggle-active');
            Route::post('/fakultas/prodi-kuesioner/penempatan/{placementId}/toggle-active', [KelolaKuesionerProdiController::class, 'togglePlacementActive'])->name('fakultas.prodi-kuesioner.penempatan.toggle-active');
            Route::post('/fakultas/prodi-kuesioner/opsi', [KelolaKuesionerProdiController::class, 'storeOption'])->name('fakultas.prodi-kuesioner.opsi.store');
            Route::put('/fakultas/prodi-kuesioner/opsi/{id}', [KelolaKuesionerProdiController::class, 'updateOption'])->name('fakultas.prodi-kuesioner.opsi.update');
            Route::delete('/fakultas/prodi-kuesioner/opsi/{id}', [KelolaKuesionerProdiController::class, 'destroyOption'])->name('fakultas.prodi-kuesioner.opsi.destroy');
            Route::post('/fakultas/prodi-kuesioner/bank/attach', [KelolaKuesionerProdiController::class, 'attachFromBank'])->name('fakultas.prodi-kuesioner.bank.attach');

            // Dashboard Utama Fakultas
            Route::get('/fakultas/dashboard', [DashboardFakultasController::class, 'tampilkanDashboard'])->name('fakultas.dashboard');

            // Direktori & Detail Alumni dalam Lingkup Fakultas (Filter Prodi dalam Fakultas)
            Route::get('/fakultas/alumni', [DaftarAlumniFakultasController::class, 'index'])->name('fakultas.alumni.index');
            Route::get('/fakultas/alumni/export-excel-prodi', [DaftarAlumniFakultasController::class, 'exportExcelProdi'])->name('fakultas.alumni.export-excel-prodi');
            Route::post('/fakultas/alumni/blast-email', [DaftarAlumniFakultasController::class, 'blastEmail'])->name('fakultas.alumni.blast-email');
            Route::post('/fakultas/alumni/{id}/send-email', [DaftarAlumniFakultasController::class, 'sendReminderEmail'])->name('fakultas.alumni.send-email');
            Route::get('/fakultas/analitik/alumni/{id}', [DetailAlumniFakultasController::class, 'show'])->name('fakultas.analytics.alumni.show');
            Route::get('/fakultas/alumni/{id}', [DetailAlumniFakultasController::class, 'show'])->name('fakultas.alumni.show');
            Route::get('/fakultas/alumni/{id}/export-excel', [DetailAlumniFakultasController::class, 'exportExcel'])->name('fakultas.alumni.export-excel');
            Route::post('/fakultas/alumni/{id}/profile', [DetailAlumniFakultasController::class, 'updateProfile'])->name('fakultas.alumni.profile.update');

            // Verifikasi & Approval Perusahaan Pengajuan Alumni (Lingkup Fakultas)
            Route::get('/fakultas/perusahaan', [VerifikasiPerusahaanFakultasController::class, 'index'])->name('fakultas.perusahaan.index');
            Route::post('/fakultas/perusahaan', [VerifikasiPerusahaanFakultasController::class, 'store'])->name('fakultas.perusahaan.store');
            Route::post('/fakultas/perusahaan/{id}/verify', [VerifikasiPerusahaanFakultasController::class, 'verify'])->name('fakultas.perusahaan.verify');
            Route::post('/fakultas/perusahaan/{id}/replace', [VerifikasiPerusahaanFakultasController::class, 'replace'])->name('fakultas.perusahaan.replace');
            Route::put('/fakultas/perusahaan/{id}', [VerifikasiPerusahaanFakultasController::class, 'updateAndVerify'])->name('fakultas.perusahaan.update');
            Route::post('/fakultas/perusahaan/{id}/reject', [VerifikasiPerusahaanFakultasController::class, 'reject'])->name('fakultas.perusahaan.reject');
            Route::delete('/fakultas/perusahaan/{id}', [VerifikasiPerusahaanFakultasController::class, 'destroy'])->name('fakultas.perusahaan.destroy');
            Route::get('/fakultas/perusahaan/search-verified', [VerifikasiPerusahaanFakultasController::class, 'searchVerified'])->name('fakultas.perusahaan.search-verified');
            Route::get('/fakultas/perusahaan/{id}/recommendations', [VerifikasiPerusahaanFakultasController::class, 'recommendations'])->name('fakultas.perusahaan.recommendations');
            Route::post('/fakultas/perusahaan/{id}/update-requests/{logId}/approve', [VerifikasiPerusahaanFakultasController::class, 'approveUpdateRequest'])->name('fakultas.perusahaan.update-requests.approve');
            Route::post('/fakultas/perusahaan/{id}/update-requests/{logId}/reject', [VerifikasiPerusahaanFakultasController::class, 'rejectUpdateRequest'])->name('fakultas.perusahaan.update-requests.reject');

            // Sinkronisasi Profil LinkedIn Khusus Lingkup Fakultas
            Route::get('/fakultas/linkedin-sync', [LinkedInSyncController::class, 'index'])->name('fakultas.linkedin-sync.index');
            Route::post('/fakultas/linkedin-sync/batch', [LinkedInSyncController::class, 'syncBatch'])->name('fakultas.linkedin-sync.batch');
            Route::patch('/fakultas/linkedin-sync/{id}/url', [LinkedInSyncController::class, 'updateUrl'])->name('fakultas.linkedin-sync.url.update');
            Route::post('/fakultas/linkedin-sync/{id}', [LinkedInSyncController::class, 'syncSingle'])->name('fakultas.linkedin-sync.single');
            Route::get('/fakultas/linkedin-sync/results/{id}', [LinkedInSyncController::class, 'showResult'])->name('fakultas.linkedin-sync.result.show');
            Route::post('/fakultas/linkedin-sync/results/{id}/approve', [LinkedInSyncController::class, 'approveResult'])->name('fakultas.linkedin-sync.result.approve');
            Route::post('/fakultas/linkedin-sync/results/{id}/plot-again', [LinkedInSyncController::class, 'plotAgain'])->name('fakultas.linkedin-sync.result.plot-again');
            Route::post('/fakultas/linkedin-sync/results/{id}/reject', [LinkedInSyncController::class, 'rejectResult'])->name('fakultas.linkedin-sync.result.reject');
            Route::get('/fakultas/linkedin-sync/alumni/{id}/history', [LinkedInSyncController::class, 'history'])->name('fakultas.linkedin-sync.alumni.history');

            // Analitik Tracer Study Lingkup Fakultas
            Route::get('/fakultas/analitik', [TracerAnalyticsController::class, 'index'])->name('fakultas.analytics.index');
            Route::get('/fakultas/analitik/data', [TracerAnalyticsController::class, 'data'])->name('fakultas.analytics.data');
            Route::get('/fakultas/analitik/export-response-rate', [TracerAnalyticsController::class, 'exportResponseRate'])->name('fakultas.analytics.export_response_rate');
            Route::get('/fakultas/analitik/export-all-data', [TracerAnalyticsController::class, 'exportAllData'])->name('fakultas.analytics.export_all_data');
            Route::get('/fakultas/analitik-prodi', [ProdiAnalyticsController::class, 'index'])->name('fakultas.analytics-prodi.index');
            Route::get('/fakultas/analitik-prodi/data', [ProdiAnalyticsController::class, 'data'])->name('fakultas.analytics-prodi.data');
            Route::get('/fakultas/analitik-atasan', [AtasanAnalyticsController::class, 'index'])->name('fakultas.analytics-atasan.index');
            Route::get('/fakultas/analitik-atasan/data', [AtasanAnalyticsController::class, 'data'])->name('fakultas.analytics-atasan.data');
            Route::get('/fakultas/atasan', [DaftarAtasanController::class, 'index'])->name('fakultas.atasan.index');
            Route::get('/fakultas/atasan/export-excel', [DaftarAtasanController::class, 'exportExcel'])->name('fakultas.atasan.export-excel');
            Route::post('/fakultas/atasan', [DaftarAtasanController::class, 'store'])->name('fakultas.atasan.store');
            Route::put('/fakultas/atasan/{id}', [DaftarAtasanController::class, 'update'])->name('fakultas.atasan.update');
            Route::post('/fakultas/atasan/perusahaan', [DaftarAtasanController::class, 'storePerusahaan'])->name('fakultas.atasan.perusahaan.store');
        });

        // -----------------------------------------------------------------
        // Rute Superadmin (Otoritas Tertinggi & Pengaturan Instrumen Kuesioner)
        // -----------------------------------------------------------------
        Route::middleware('role:superadmin')->group(function () {
            // Redirect /superadmin langsung ke dashboard
            Route::redirect('/superadmin', '/superadmin/dashboard');

            // Direktori Mahasiswa/Alumni & Audit Kuesioner Tracer
            Route::get('/superadmin/alumni', [DaftarAlumniSuperAdminController::class, 'index'])->name('superadmin.alumni.index');
            Route::get('/superadmin/alumni/export-excel-prodi', [DaftarAlumniSuperAdminController::class, 'exportExcelProdi'])->name('superadmin.alumni.export-excel-prodi');
            Route::get('/superadmin/alumni/export-zip', [DaftarAlumniSuperAdminController::class, 'exportZip'])->name('superadmin.alumni.export-zip');
            Route::post('/superadmin/alumni/blast-email', [DaftarAlumniSuperAdminController::class, 'blastEmail'])->name('superadmin.alumni.blast-email');
            Route::post('/superadmin/alumni/{id}/send-email', [DaftarAlumniSuperAdminController::class, 'sendReminderEmail'])->name('superadmin.alumni.send-email');
            Route::get('/superadmin/alumni/{id}', [DetailAlumniSuperAdminController::class, 'show'])->name('superadmin.alumni.show');
            Route::get('/superadmin/alumni/{id}/export-excel', [DetailAlumniSuperAdminController::class, 'exportExcel'])->name('superadmin.alumni.export-excel');
            Route::post('/superadmin/alumni/{id}/profile', [DetailAlumniSuperAdminController::class, 'updateProfile'])->name('superadmin.alumni.profile.update');

            // Dashboard Utama Superadmin
            Route::get('/superadmin/dashboard', [App\Http\Controllers\SuperAdmin\Dashboard\DashboardController::class, 'tampilkanDashboard'])->name('superadmin.dashboard');
            Route::get('/superadmin/analitik', [TracerAnalyticsController::class, 'index'])->name('superadmin.analytics.index');
            Route::get('/superadmin/analitik/data', [TracerAnalyticsController::class, 'data'])->name('superadmin.analytics.data');
            Route::get('/superadmin/analitik/export-response-rate', [TracerAnalyticsController::class, 'exportResponseRate'])->name('superadmin.analytics.export_response_rate');
            Route::get('/superadmin/analitik/export-all-data', [TracerAnalyticsController::class, 'exportAllData'])->name('superadmin.analytics.export_all_data');
            Route::get('/superadmin/analitik-prodi', [ProdiAnalyticsController::class, 'index'])->name('superadmin.analytics-prodi.index');
            Route::get('/superadmin/analitik-prodi/data', [ProdiAnalyticsController::class, 'data'])->name('superadmin.analytics-prodi.data');
            Route::get('/superadmin/analitik-atasan', [AtasanAnalyticsController::class, 'index'])->name('superadmin.analytics-atasan.index');
            Route::get('/superadmin/analitik-atasan/data', [AtasanAnalyticsController::class, 'data'])->name('superadmin.analytics-atasan.data');
            Route::get('/superadmin/atasan', [DaftarAtasanController::class, 'index'])->name('superadmin.atasan.index');
            Route::get('/superadmin/atasan/export-excel', [DaftarAtasanController::class, 'exportExcel'])->name('superadmin.atasan.export-excel');
            Route::post('/superadmin/atasan', [DaftarAtasanController::class, 'store'])->name('superadmin.atasan.store');
            Route::put('/superadmin/atasan/{id}', [DaftarAtasanController::class, 'update'])->name('superadmin.atasan.update');
            Route::post('/superadmin/atasan/perusahaan', [DaftarAtasanController::class, 'storePerusahaan'])->name('superadmin.atasan.perusahaan.store');

            // Kelola Butir Pertanyaan, Opsi Jawaban, & Alur Branching Kuesioner (Modular Controllers)
            Route::get('/superadmin/pertanyaan', [DaftarPertanyaanController::class, 'index'])->name('superadmin.pertanyaan.index');
            Route::post('/superadmin/pertanyaan', [SimpanPertanyaanController::class, 'store'])->name('superadmin.pertanyaan.store');
            Route::post('/superadmin/pertanyaan/bank/attach', [SimpanPertanyaanController::class, 'attachFromBank'])->name('superadmin.pertanyaan.bank.attach');
            Route::post('/superadmin/pertanyaan/reorder', [SimpanPertanyaanController::class, 'reorder'])->name('superadmin.pertanyaan.reorder');
            Route::patch('/superadmin/pertanyaan/{id}/toggle-active', [SimpanPertanyaanController::class, 'toggleActive'])->name('superadmin.pertanyaan.toggle-active');
            Route::patch('/superadmin/pertanyaan/{id}/toggle-visibility', [SimpanPertanyaanController::class, 'toggleVisibility'])->name('superadmin.pertanyaan.toggle-visibility');
            Route::put('/superadmin/pertanyaan/{id}', [SimpanPertanyaanController::class, 'update'])->name('superadmin.pertanyaan.update');
            Route::delete('/superadmin/pertanyaan/{id}', [SimpanPertanyaanController::class, 'destroy'])->name('superadmin.pertanyaan.destroy');
            Route::post('/superadmin/pertanyaan/{questionId}/options', [KelolaOpsiController::class, 'storeOption'])->name('superadmin.pertanyaan.options.store');
            Route::put('/superadmin/pertanyaan/options/{optionId}', [KelolaOpsiController::class, 'updateOption'])->name('superadmin.pertanyaan.options.update');
            Route::delete('/superadmin/pertanyaan/options/{optionId}', [KelolaOpsiController::class, 'destroyOption'])->name('superadmin.pertanyaan.options.destroy');

            // Kelola Bagian Kuesioner / Section (CRUD & Reorder)
            Route::get('/superadmin/sections', [KelolaSectionController::class, 'index'])->name('superadmin.sections.index');
            Route::post('/superadmin/sections', [KelolaSectionController::class, 'store'])->name('superadmin.sections.store');
            Route::post('/superadmin/sections/reorder', [KelolaSectionController::class, 'reorder'])->name('superadmin.sections.reorder');
            Route::put('/superadmin/sections/{id}', [KelolaSectionController::class, 'update'])->name('superadmin.sections.update');
            Route::delete('/superadmin/sections/{id}', [KelolaSectionController::class, 'destroy'])->name('superadmin.sections.destroy');

            // Kelola Kuesioner Induk (CRUD & Toggle Active)
            Route::post('/superadmin/kuesioner', [KelolaKuesionerController::class, 'store'])->name('superadmin.kuesioner.store');
            Route::put('/superadmin/kuesioner/{id}', [KelolaKuesionerController::class, 'update'])->name('superadmin.kuesioner.update');
            Route::patch('/superadmin/kuesioner/{id}/toggle-active', [KelolaKuesionerController::class, 'toggleActive'])->name('superadmin.kuesioner.toggle-active');
            Route::delete('/superadmin/kuesioner/{id}', [KelolaKuesionerController::class, 'destroy'])->name('superadmin.kuesioner.destroy');

            // Verifikasi & Approval Perusahaan Pengajuan Alumni (Superadmin Scope: All / Per Prodi)
            Route::get('/superadmin/perusahaan', [VerifikasiPerusahaanSuperAdminController::class, 'index'])->name('superadmin.perusahaan.index');
            Route::post('/superadmin/perusahaan', [VerifikasiPerusahaanSuperAdminController::class, 'store'])->name('superadmin.perusahaan.store');
            Route::post('/superadmin/perusahaan/{id}/verify', [VerifikasiPerusahaanSuperAdminController::class, 'verify'])->name('superadmin.perusahaan.verify');
            Route::post('/superadmin/perusahaan/{id}/replace', [VerifikasiPerusahaanSuperAdminController::class, 'replace'])->name('superadmin.perusahaan.replace');
            Route::put('/superadmin/perusahaan/{id}', [VerifikasiPerusahaanSuperAdminController::class, 'updateAndVerify'])->name('superadmin.perusahaan.update');
            Route::post('/superadmin/perusahaan/{id}/reject', [VerifikasiPerusahaanSuperAdminController::class, 'reject'])->name('superadmin.perusahaan.reject');
            Route::delete('/superadmin/perusahaan/{id}', [VerifikasiPerusahaanSuperAdminController::class, 'destroy'])->name('superadmin.perusahaan.destroy');
            Route::get('/superadmin/perusahaan/search-verified', [VerifikasiPerusahaanSuperAdminController::class, 'searchVerified'])->name('superadmin.perusahaan.search-verified');
            Route::get('/superadmin/perusahaan/{id}/recommendations', [VerifikasiPerusahaanSuperAdminController::class, 'recommendations'])->name('superadmin.perusahaan.recommendations');
            Route::post('/superadmin/perusahaan/{id}/update-requests/{logId}/approve', [VerifikasiPerusahaanSuperAdminController::class, 'approveUpdateRequest'])->name('superadmin.perusahaan.update-requests.approve');
            Route::post('/superadmin/perusahaan/{id}/update-requests/{logId}/reject', [VerifikasiPerusahaanSuperAdminController::class, 'rejectUpdateRequest'])->name('superadmin.perusahaan.update-requests.reject');

            // Master Data Wilayah Administrasi & Regulasi Standar UMP (Provinsi, Kabupaten/Kota, UMP Daerah)
            Route::get('/superadmin/master-wilayah', [MasterWilayahController::class, 'index'])->name('superadmin.master-wilayah.index');
            Route::redirect('/superadmin/ump', '/superadmin/master-wilayah?tab=ump');
            Route::redirect('/admin/ump', '/superadmin/master-wilayah?tab=ump');
            Route::post('/superadmin/master-wilayah/provinsi', [MasterWilayahController::class, 'storeProvinsi'])->name('superadmin.master-wilayah.provinsi.store');
            Route::put('/superadmin/master-wilayah/provinsi/{kodeProvinsi}', [MasterWilayahController::class, 'updateProvinsi'])->name('superadmin.master-wilayah.provinsi.update');
            Route::delete('/superadmin/master-wilayah/provinsi/{kodeProvinsi}', [MasterWilayahController::class, 'destroyProvinsi'])->name('superadmin.master-wilayah.provinsi.destroy');

            Route::post('/superadmin/master-wilayah/kabupaten', [MasterWilayahController::class, 'storeKabupaten'])->name('superadmin.master-wilayah.kabupaten.store');
            Route::put('/superadmin/master-wilayah/kabupaten/{kodeKabupaten}', [MasterWilayahController::class, 'updateKabupaten'])->name('superadmin.master-wilayah.kabupaten.update');
            Route::delete('/superadmin/master-wilayah/kabupaten/{kodeKabupaten}', [MasterWilayahController::class, 'destroyKabupaten'])->name('superadmin.master-wilayah.kabupaten.destroy');

            Route::post('/superadmin/master-wilayah/ump', [MasterWilayahController::class, 'storeOrUpdateUmp'])->name('superadmin.master-wilayah.ump.store');
            Route::delete('/superadmin/master-wilayah/ump/reset-year/{year}', [MasterWilayahController::class, 'resetYearUmp'])->name('superadmin.master-wilayah.ump.reset-year');
            Route::delete('/superadmin/master-wilayah/ump/{id}', [MasterWilayahController::class, 'destroyUmp'])->name('superadmin.master-wilayah.ump.destroy');
            Route::post('/superadmin/master-wilayah/ump/copy-year', [MasterWilayahController::class, 'copyYearUmp'])->name('superadmin.master-wilayah.ump.copy-year');

            Route::post('/superadmin/master-wilayah/negara', [MasterWilayahController::class, 'storeNegara'])->name('superadmin.master-wilayah.negara.store');
            Route::put('/superadmin/master-wilayah/negara/{kodeNegara}', [MasterWilayahController::class, 'updateNegara'])->name('superadmin.master-wilayah.negara.update');
            Route::delete('/superadmin/master-wilayah/negara/{kodeNegara}', [MasterWilayahController::class, 'destroyNegara'])->name('superadmin.master-wilayah.negara.destroy');

            // Manajemen Akun Terpadu & Pemulihan Kata Sandi (Admin Fakultas, Admin Prodi, Mahasiswa per Prodi)
            Route::get('/superadmin/manajemen-akun', [ManajemenAkunController::class, 'index'])->name('superadmin.manajemen-akun.index');
            Route::put('/superadmin/manajemen-akun/{id}', [ManajemenAkunController::class, 'update'])->name('superadmin.manajemen-akun.update');
            Route::post('/superadmin/manajemen-akun/{id}/password-reset', [ManajemenAkunController::class, 'sendPasswordResetLink'])->name('superadmin.manajemen-akun.password-reset');
            Route::post('/superadmin/manajemen-akun/sync-alumni', [ManajemenAkunController::class, 'syncAlumniAccounts'])->name('superadmin.manajemen-akun.sync-alumni');

            // Pengaturan Kuesioner Prodi (Superadmin Scope: Pilih Prodi lalu Kelola Section & Pertanyaan)
            Route::get('/superadmin/prodi-kuesioner', [KelolaKuesionerProdiController::class, 'index'])->name('superadmin.prodi-kuesioner.index');
            Route::post('/superadmin/prodi-kuesioner/sections', [KelolaKuesionerProdiController::class, 'storeSection'])->name('superadmin.prodi-kuesioner.sections.store');
            Route::put('/superadmin/prodi-kuesioner/sections/{id}', [KelolaKuesionerProdiController::class, 'updateSection'])->name('superadmin.prodi-kuesioner.sections.update');
            Route::delete('/superadmin/prodi-kuesioner/sections/{id}', [KelolaKuesionerProdiController::class, 'destroySection'])->name('superadmin.prodi-kuesioner.sections.destroy');
            Route::post('/superadmin/prodi-kuesioner/sections/reorder', [KelolaKuesionerProdiController::class, 'reorderSection'])->name('superadmin.prodi-kuesioner.sections.reorder');

            Route::post('/superadmin/prodi-kuesioner/pertanyaan', [KelolaKuesionerProdiController::class, 'storeQuestion'])->name('superadmin.prodi-kuesioner.pertanyaan.store');
            Route::put('/superadmin/prodi-kuesioner/pertanyaan/{questionId}', [KelolaKuesionerProdiController::class, 'updateQuestion'])->name('superadmin.prodi-kuesioner.pertanyaan.update');
            Route::delete('/superadmin/prodi-kuesioner/pertanyaan/{placementId}', [KelolaKuesionerProdiController::class, 'destroyQuestion'])->name('superadmin.prodi-kuesioner.pertanyaan.destroy');
            Route::post('/superadmin/prodi-kuesioner/pertanyaan/reorder', [KelolaKuesionerProdiController::class, 'reorderQuestion'])->name('superadmin.prodi-kuesioner.pertanyaan.reorder');
            Route::post('/superadmin/prodi-kuesioner/pertanyaan/{questionId}/toggle-active', [KelolaKuesionerProdiController::class, 'toggleActive'])->name('superadmin.prodi-kuesioner.pertanyaan.toggle-active');
            Route::post('/superadmin/prodi-kuesioner/penempatan/{placementId}/toggle-active', [KelolaKuesionerProdiController::class, 'togglePlacementActive'])->name('superadmin.prodi-kuesioner.penempatan.toggle-active');

            Route::post('/superadmin/prodi-kuesioner/opsi', [KelolaKuesionerProdiController::class, 'storeOption'])->name('superadmin.prodi-kuesioner.opsi.store');
            Route::put('/superadmin/prodi-kuesioner/opsi/{id}', [KelolaKuesionerProdiController::class, 'updateOption'])->name('superadmin.prodi-kuesioner.opsi.update');
            Route::delete('/superadmin/prodi-kuesioner/opsi/{id}', [KelolaKuesionerProdiController::class, 'destroyOption'])->name('superadmin.prodi-kuesioner.opsi.destroy');
            Route::post('/superadmin/prodi-kuesioner/bank/attach', [KelolaKuesionerProdiController::class, 'attachFromBank'])->name('superadmin.prodi-kuesioner.bank.attach');

            // Pengaturan Kuesioner Evaluasi Atasan (SuperAdmin)
            Route::get('/superadmin/evaluasi-atasan', [KelolaEvaluasiAtasanController::class, 'index'])->name('superadmin.evaluasi-atasan.index');
            Route::get('/superadmin/evaluasi-atasan/export-excel', [KelolaEvaluasiAtasanController::class, 'exportExcel'])->name('superadmin.evaluasi-atasan.export-excel');
            Route::post('/superadmin/evaluasi-atasan/sections', [KelolaEvaluasiAtasanController::class, 'storeSection'])->name('superadmin.evaluasi-atasan.sections.store');
            Route::put('/superadmin/evaluasi-atasan/sections/{id}', [KelolaEvaluasiAtasanController::class, 'updateSection'])->name('superadmin.evaluasi-atasan.sections.update');
            Route::delete('/superadmin/evaluasi-atasan/sections/{id}', [KelolaEvaluasiAtasanController::class, 'destroySection'])->name('superadmin.evaluasi-atasan.sections.destroy');
            Route::post('/superadmin/evaluasi-atasan/sections/reorder', [KelolaEvaluasiAtasanController::class, 'reorderSections'])->name('superadmin.evaluasi-atasan.sections.reorder');
            Route::post('/superadmin/evaluasi-atasan/pertanyaan', [KelolaEvaluasiAtasanController::class, 'storeQuestion'])->name('superadmin.evaluasi-atasan.pertanyaan.store');
            Route::put('/superadmin/evaluasi-atasan/pertanyaan/{id}', [KelolaEvaluasiAtasanController::class, 'updateQuestion'])->name('superadmin.evaluasi-atasan.pertanyaan.update');
            Route::patch('/superadmin/evaluasi-atasan/pertanyaan/{id}/toggle', [KelolaEvaluasiAtasanController::class, 'toggleQuestion'])->name('superadmin.evaluasi-atasan.pertanyaan.toggle');
            Route::delete('/superadmin/evaluasi-atasan/pertanyaan/{id}', [KelolaEvaluasiAtasanController::class, 'destroyQuestion'])->name('superadmin.evaluasi-atasan.pertanyaan.destroy');
            Route::post('/superadmin/evaluasi-atasan/pertanyaan/reorder', [KelolaEvaluasiAtasanController::class, 'reorderQuestions'])->name('superadmin.evaluasi-atasan.pertanyaan.reorder');
            Route::post('/superadmin/evaluasi-atasan/bank/attach', [KelolaEvaluasiAtasanController::class, 'attachFromBank'])->name('superadmin.evaluasi-atasan.bank.attach');
            Route::post('/superadmin/evaluasi-atasan/opsi', [KelolaEvaluasiAtasanController::class, 'storeOption'])->name('superadmin.evaluasi-atasan.opsi.store');
            Route::put('/superadmin/evaluasi-atasan/opsi/{id}', [KelolaEvaluasiAtasanController::class, 'updateOption'])->name('superadmin.evaluasi-atasan.opsi.update');
            Route::delete('/superadmin/evaluasi-atasan/opsi/{id}', [KelolaEvaluasiAtasanController::class, 'destroyOption'])->name('superadmin.evaluasi-atasan.opsi.destroy');

            // Log Aktivitas / Audit Trail Sistem
            Route::get('/superadmin/logs', [LogAktivitasController::class, 'index'])->name('superadmin.logs.index');

            // Sinkronisasi LinkedIn Super Admin
            Route::get('/superadmin/linkedin-sync', [LinkedInSyncController::class, 'index'])->name('superadmin.linkedin-sync.index');
            Route::post('/superadmin/linkedin-sync/batch', [LinkedInSyncController::class, 'syncBatch'])->name('superadmin.linkedin-sync.batch');
            Route::patch('/superadmin/linkedin-sync/{id}/url', [LinkedInSyncController::class, 'updateUrl'])->name('superadmin.linkedin-sync.url.update');
            Route::post('/superadmin/linkedin-sync/{id}', [LinkedInSyncController::class, 'syncSingle'])->name('superadmin.linkedin-sync.single');
            Route::get('/superadmin/linkedin-sync/results/{id}', [LinkedInSyncController::class, 'showResult'])->name('superadmin.linkedin-sync.result.show');
            Route::post('/superadmin/linkedin-sync/results/{id}/approve', [LinkedInSyncController::class, 'approveResult'])->name('superadmin.linkedin-sync.result.approve');
            Route::post('/superadmin/linkedin-sync/results/{id}/plot-again', [LinkedInSyncController::class, 'plotAgain'])->name('superadmin.linkedin-sync.result.plot-again');
            Route::post('/superadmin/linkedin-sync/results/{id}/reject', [LinkedInSyncController::class, 'rejectResult'])->name('superadmin.linkedin-sync.result.reject');
            Route::get('/superadmin/linkedin-sync/alumni/{id}/history', [LinkedInSyncController::class, 'history'])->name('superadmin.linkedin-sync.alumni.history');
        });

    });
});
