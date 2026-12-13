<?php

// Deklarasi namespace controller analitik bersama (Shared) untuk kuesioner khusus program studi.

namespace App\Http\Controllers\Shared\Analytics;

// Mengimpor base Controller Laravel.
use App\Http\Controllers\Controller;
// Mengimpor service khusus yang menyusun metadata instrumen, agregasi, dan payload grafik per prodi.
use App\Services\Analytics\ProdiAnalyticsService;
// Mengimpor tipe response JSON untuk endpoint filter asinkron.
use Illuminate\Http\JsonResponse;
// Mengimpor objek Request HTTP untuk membaca user login dan parameter query string.
use Illuminate\Http\Request;
// Mengimpor facade Inertia untuk merender halaman Vue (`GrafikProdi.vue`).
use Inertia\Inertia;
// Mengimpor tipe return Response milik Inertia.
use Inertia\Response;

/**
 * Controller Analitik Kuesioner Program Studi untuk SuperAdmin, Biro 3, Fakultas, dan Prodi.
 *
 * Bertanggung jawab menyajikan visualisasi grafik dan data respon kuesioner khusus
 * program studi berbasis seksi dan butir pertanyaan prodi.
 *
 * Rute pemanggil di `routes/web.php`:
 * - GET `/prodi/analitik-prodi` (`prodi.analytics-prodi.index`) -> `index()`
 * - GET `/prodi/analitik-prodi/data` (`prodi.analytics-prodi.data`) -> `data()`
 * - GET `/fakultas/analitik-prodi` (`fakultas.analytics-prodi.index`) -> `index()`
 * - GET `/fakultas/analitik-prodi/data` (`fakultas.analytics-prodi.data`) -> `data()`
 * - GET `/superadmin/analitik-prodi` (`superadmin.analytics-prodi.index`) -> `index()`
 * - GET `/superadmin/analitik-prodi/data` (`superadmin.analytics-prodi.data`) -> `data()`
 *
 * Sumber data:
 * - Controller ini mendelegasikan seluruh query database (tabel `prodi`, `kuesioner_section`,
 *   `kuesioner_pertanyaan`, `kuesioner_opsi`, `kuesioner_jawaban`, `biodata`, `data_akademik`,
 *   `users`, dan `perusahaan`) kepada `ProdiAnalyticsService`.
 */
class ProdiAnalyticsController extends Controller
{
    /**
     * Menampilkan halaman analitik program studi.
     *
     * Payload yang dikirim ke Vue (`resources/js/Pages/Shared/Analytics/GrafikProdi.vue`):
     * - `user`: data pengguna yang sedang login.
     * - `analytics`: array hasil `ProdiAnalyticsService::buildProdiChart()` berisi `has_data`,
     *   `prodi`, `filters` (daftar prodi, tahun, section), dan `chart` (summary, insights,
     *   visualizations, pivot, questions, records).
     */
    public function index(Request $request, ProdiAnalyticsService $analyticsService): Response
    {
        // Mengambil objek User yang sedang terautentikasi dari request.
        $user = $request->user();
        // Membaca parameter query `kode_prodi` untuk memilih program studi; null jika tidak dikirim.
        $prodiId = $request->string('kode_prodi')->toString() ?: null;
        // Mengunci scope `kode_prodi` ke prodi milik user apabila akun yang login adalah `admin_prodi`
        // sehingga admin prodi tidak dapat mengakses analitik prodi lain melalui manipulasi URL.
        if ($user && $user->role === 'admin_prodi' && $user->kode_prodi) {
            // Paksa $prodiId memakai kode_prodi milik akun admin_prodi tersebut.
            $prodiId = $user->kode_prodi;
        }

        // Membaca parameter `section_id` (ID dimensi/bagian pertanyaan kuesioner prodi); null berarti pakai default.
        $sectionId = $request->input('section_id') ?: null;
        // Membaca parameter `tahun` (filter tahun kelulusan atau 'ALL'); null berarti pakai default tahun.
        $year = $request->string('tahun')->toString() ?: null;
        // Membaca parameter `angkatan` (filter angkatan masuk atau 'ALL').
        $angkatan = $request->string('angkatan')->toString() ?: null;

        // Merender komponen Inertia `Shared/Analytics/GrafikProdi` (`GrafikProdi.vue`) dengan props awal.
        return Inertia::render('Shared/Analytics/GrafikProdi', [
            // Mengirim objek user aktif ke frontend Vue.
            'user' => $user,
            // Memanggil ProdiAnalyticsService untuk menyusun seluruh payload grafik dan tabel prodi.
            'analytics' => $analyticsService->buildProdiChart($prodiId, $sectionId, $year, $user, $angkatan),
        ]);
    }

    /**
     * Mengembalikan data analitik kuesioner prodi sebagai JSON untuk pergantian filter
     * tanpa memuat ulang halaman Inertia secara penuh.
     *
     * Dipanggil oleh `GrafikProdi.vue` saat pengguna mengganti dropdown program studi,
     * filter tahun kelulusan, atau tab section kuesioner.
     */
    public function data(Request $request, ProdiAnalyticsService $analyticsService): JsonResponse
    {
        // Mengambil objek User yang sedang terautentikasi.
        $user = $request->user();
        // Membaca parameter query `kode_prodi` dari permintaan AJAX/JSON.
        $prodiId = $request->string('kode_prodi')->toString() ?: null;
        // Mengunci scope prodi untuk `admin_prodi` agar tetap terisolasi pada prodinya sendiri.
        if ($user && $user->role === 'admin_prodi' && $user->kode_prodi) {
            // Timpa nilai $prodiId dengan kode_prodi milik user.
            $prodiId = $user->kode_prodi;
        }

        // Membaca ID section yang sedang aktif dipilih di UI.
        $sectionId = $request->input('section_id') ?: null;
        // Membaca filter tahun lulusan yang diminta.
        $year = $request->string('tahun')->toString() ?: null;
        // Membaca filter angkatan masuk yang diminta.
        $angkatan = $request->string('angkatan')->toString() ?: null;

        // Mengembalikan hasil `buildProdiChart()` dalam format JSON untuk pembaruan grafik secara asinkron.
        return response()->json(
            $analyticsService->buildProdiChart($prodiId, $sectionId, $year, $user, $angkatan)
        );
    }
}
