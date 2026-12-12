<?php

// Deklarasi namespace controller analitik bersama (Shared) untuk tingkat universitas.

namespace App\Http\Controllers\Shared\Analytics;

// Mengimpor base Controller Laravel agar class ini mewarisi fitur controller standar.
use App\Http\Controllers\Controller;
// Mengimpor service utama yang menghitung dan menyusun payload grafik Tracer Study tingkat universitas.
use App\Services\Analytics\TracerAnalyticsService;
// Mengimpor exporter Excel multi-sheet untuk mengunduh seluruh data periode tracer study.
use App\Services\Export\AlumniProdiMultiSheetExcelExporter;
// Mengimpor exporter Excel khusus untuk laporan response rate alumni.
use App\Services\Export\ResponseRateExcelExporter;
// Mengimpor tipe response JSON untuk endpoint pembaruan filter asinkron tanpa reload halaman.
use Illuminate\Http\JsonResponse;
// Mengimpor objek Request HTTP untuk membaca user login dan parameter query string filter.
use Illuminate\Http\Request;
// Mengimpor facade Inertia untuk merender komponen Vue (`GrafikUniv.vue`) dari sisi server.
use Inertia\Inertia;
// Mengimpor tipe return Response milik Inertia.
use Inertia\Response;
// Mengimpor tipe StreamedResponse untuk mengunduh file Excel secara streaming ke browser.
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menampilkan analitik Tracer Study tingkat universitas untuk SuperAdmin, Biro 3, Fakultas, dan Prodi.
 *
 * Rute pemanggil di `routes/web.php`:
 * - GET `/superadmin/analitik` (`superadmin.analytics.index`) -> `index()`
 * - GET `/superadmin/analitik/data` (`superadmin.analytics.data`) -> `data()`
 * - GET `/superadmin/analitik/export-response-rate` (`superadmin.analytics.export_response_rate`) -> `exportResponseRate()`
 * - GET `/superadmin/analitik/export-all-data` (`superadmin.analytics.export_all_data`) -> `exportAllData()`
 * - Pola rute yang sama juga tersedia untuk prefix `/biro3/analitik`, `/fakultas/analitik`, dan `/prodi/analitik`.
 *
 * Sumber data:
 * - Controller ini tidak menjalankan query database secara langsung, melainkan mendelegasikan
 *   pembacaan read-model view/tabel tracer study ke `TracerAnalyticsService` dan kelas Exporter.
 */
class TracerAnalyticsController extends Controller
{
    /**
     * Menyusun halaman analitik berdasarkan filter tahun lulusan, tahun UMP,
     * dan program studi yang dipilih.
     *
     * Payload yang dikembalikan ke Vue (`resources/js/Pages/Shared/Analytics/GrafikUniv.vue`):
     * - `user`: objek user yang sedang login.
     * - `analytics`: array hasil `TracerAnalyticsService::buildUniversityChart()` berisi
     *   indikator grafik aktif, daftar filter tersedia, ringkasan KPI, seri grafik, dan record detail.
     */
    public function index(Request $request, TracerAnalyticsService $analyticsService): Response
    {
        // Mengambil model User yang sedang terautentikasi dari session request.
        $user = $request->user();
        // Membaca parameter query `grafik` (key indikator seperti 'response_rate' atau 'wait_time'); null jika kosong.
        $chart = $request->string('grafik')->toString() ?: null;
        // Membaca parameter query `tahun` (filter tahun lulusan: 'ALL' atau tahun spesifik); null jika kosong.
        $year = $request->string('tahun')->toString() ?: null;
        // Membaca parameter query `tahun_ump` sebagai integer (tahun acuan UMP provinsi); null jika 0/kosong.
        $umpYear = $request->integer('tahun_ump') ?: null;
        // Membaca parameter query `kode_prodi` untuk menyaring program studi tertentu; null berarti semua prodi.
        $prodiId = $request->string('kode_prodi')->toString() ?: null;
        // Membaca parameter query `angkatan` untuk menyaring kohort tahun masuk mahasiswa; null jika kosong.
        $angkatan = $request->string('angkatan')->toString() ?: null;

        // Merender komponen Inertia `Shared/Analytics/GrafikUniv` (`GrafikUniv.vue`) beserta props awal.
        return Inertia::render('Shared/Analytics/GrafikUniv', [
            // Mengirim data akun pengguna aktif ke halaman Vue untuk penyesuaian tampilan berbasis role.
            'user' => $user,
            // Memanggil TracerAnalyticsService untuk menyusun payload satu indikator grafik universitas.
            'analytics' => $analyticsService->buildUniversityChart($chart, $year, $umpYear, $prodiId, $angkatan),
        ]);
    }

    /**
     * Mengembalikan satu payload indikator sebagai JSON untuk pergantian filter
     * tanpa melakukan kunjungan ulang halaman Inertia.
     *
     * Dipanggil secara asinkron (AJAX/fetch) oleh `GrafikUniv.vue` saat pengguna mengganti
     * tab indikator grafik atau mengubah filter tahun/prodi/angkatan/tahun UMP.
     */
    public function data(Request $request, TracerAnalyticsService $analyticsService): JsonResponse
    {
        // Mengambil objek user yang sedang login untuk konteks request.
        $user = $request->user();
        // Mengambil key indikator grafik yang diminta dari parameter query `grafik`.
        $chart = $request->string('grafik')->toString() ?: null;
        // Mengambil filter tahun lulusan dari parameter query `tahun`.
        $year = $request->string('tahun')->toString() ?: null;
        // Mengambil filter tahun acuan UMP sebagai integer dari parameter query `tahun_ump`.
        $umpYear = $request->integer('tahun_ump') ?: null;
        // Mengambil filter kode program studi dari parameter query `kode_prodi`.
        $prodiId = $request->string('kode_prodi')->toString() ?: null;
        // Mengambil filter angkatan masuk dari parameter query `angkatan`.
        $angkatan = $request->string('angkatan')->toString() ?: null;

        // Mengembalikan payload JSON langsung dari `buildUniversityChart()` agar GrafikUniv.vue dapat memperbarui state grafik secara reaktif.
        return response()->json(
            $analyticsService->buildUniversityChart($chart, $year, $umpYear, $prodiId, $angkatan)
        );
    }

    /**
     * Mengekspor data response rate ke Excel (.xls SpreadsheetML) dengan filter status dan prodi.
     *
     * Dipanggil saat pengguna menekan tombol unduh Excel pada indikator Response Rate di `GrafikUniv.vue`.
     */
    public function exportResponseRate(Request $request): StreamedResponse
    {
        // Mengambil data user yang melakukan permintaan ekspor.
        $user = $request->user();
        // Mengambil filter tahun lulusan dari query `tahun`; jika tidak diisi, default ke tahun berjalan saat ini.
        $year = $request->string('tahun')->toString() ?: (string) now()->year;
        // Mengambil filter kode program studi opsional; null berarti mencakup seluruh prodi.
        $prodiId = $request->string('kode_prodi')->toString() ?: null;
        // Mengambil filter status pengisian ('all', 'sudah', atau 'belum'); default 'all'.
        $status = $request->string('status')->toString() ?: 'all';

        // Mendelegasikan pembuatan dan pengiriman stream file Excel ke ResponseRateExcelExporter.
        return ResponseRateExcelExporter::download($year, $prodiId, $status);
    }

    /**
     * Mengekspor seluruh data periode (Rekapitulasi, Profil, Kuesioner Univ,
     * Kuesioner Prodi, Evaluasi Atasan, dan LinkedIn) ke Excel multi-sheet tanpa batasan prodi.
     *
     * Dipanggil dari tombol ekspor lengkap pada halaman analitik di `GrafikUniv.vue`.
     */
    public function exportAllData(Request $request): StreamedResponse
    {
        // Mengambil filter tahun lulusan dari query `tahun` (null berarti semua tahun yang tersedia).
        $year = $request->string('tahun')->toString() ?: null;
        // Mengambil filter semester opsional dari query `semester` (null berarti semua semester).
        $semester = $request->string('semester')->toString() ?: null;

        // Mendelegasikan pembuatan workbook Excel multi-sheet lengkap ke AlumniProdiMultiSheetExcelExporter.
        return AlumniProdiMultiSheetExcelExporter::downloadAll($year, $semester);
    }
}
