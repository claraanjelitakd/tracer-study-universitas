<?php

namespace App\Http\Controllers\Shared\Analytics;

use App\Http\Controllers\Controller;
use App\Services\Analytics\TracerAnalyticsService;
use App\Services\Export\AlumniProdiMultiSheetExcelExporter;
use App\Services\Export\ResponseRateExcelExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menampilkan analitik Tracer Study tingkat universitas untuk SuperAdmin, Biro 3, Fakultas, dan Prodi.
 */
class TracerAnalyticsController extends Controller
{
    /**
     * Menyusun halaman analitik berdasarkan filter tahun lulusan, tahun UMP,
     * dan program studi yang dipilih.
     */
    public function index(Request $request, TracerAnalyticsService $analyticsService): Response
    {
        $user = $request->user(); // Ambil user yang sedang login.
        $chart = $request->string('grafik')->toString() ?: null; // Key indikator grafik (misal 'response_rate', 'wait_time').
        $year = $request->string('tahun')->toString() ?: null; // Filter tahun lulusan ('ALL' atau angka tahun).
        $umpYear = $request->integer('tahun_ump') ?: null; // Filter tahun acuan UMP provinsi.
        $prodiId = $request->string('kode_prodi')->toString() ?: null; // Filter kode program studi (null = semua prodi).
        $angkatan = $request->string('angkatan')->toString() ?: null; // Filter angkatan masuk mahasiswa.

        // Render halaman `GrafikUniv.vue` dengan payload indikator pertama dari TracerAnalyticsService.
        return Inertia::render('Shared/Analytics/GrafikUniv', [
            'user' => $user,
            'analytics' => $analyticsService->buildUniversityChart($chart, $year, $umpYear, $prodiId, $angkatan),
        ]);
    }

    /**
     * Mengembalikan satu payload indikator sebagai JSON untuk pergantian filter
     * tanpa melakukan kunjungan ulang halaman Inertia.
     */
    public function data(Request $request, TracerAnalyticsService $analyticsService): JsonResponse
    {
        $user = $request->user(); // Ambil user aktif.
        $chart = $request->string('grafik')->toString() ?: null; // Key indikator grafik yang diminta.
        $year = $request->string('tahun')->toString() ?: null; // Filter tahun lulusan.
        $umpYear = $request->integer('tahun_ump') ?: null; // Filter tahun UMP.
        $prodiId = $request->string('kode_prodi')->toString() ?: null; // Filter program studi.
        $angkatan = $request->string('angkatan')->toString() ?: null; // Filter angkatan masuk.

        // Kembalikan payload indikator sebagai JSON untuk request fetch/useHttp di GrafikUniv.vue.
        return response()->json(
            $analyticsService->buildUniversityChart($chart, $year, $umpYear, $prodiId, $angkatan)
        );
    }

    /**
     * Mengekspor data response rate ke Excel (.xls SpreadsheetML) dengan filter status dan prodi.
     */
    public function exportResponseRate(Request $request): StreamedResponse
    {
        $user = $request->user(); // User pengunduh laporan.
        $year = $request->string('tahun')->toString() ?: (string) now()->year; // Default tahun berjalan jika kosong.
        $prodiId = $request->string('kode_prodi')->toString() ?: null; // Filter prodi opsional.
        $status = $request->string('status')->toString() ?: 'all'; // Filter status: 'all', 'sudah', atau 'belum'.

        // Unduh file Excel response rate lewat ResponseRateExcelExporter.
        return ResponseRateExcelExporter::download($year, $prodiId, $status);
    }

    /**
     * Mengekspor seluruh data periode (Rekapitulasi, Profil, Kuesioner Univ,
     * Kuesioner Prodi, Evaluasi Atasan, dan LinkedIn) ke Excel multi-sheet tanpa batasan prodi.
     */
    public function exportAllData(Request $request): StreamedResponse
    {
        $year = $request->string('tahun')->toString() ?: null; // Filter tahun lulusan.
        $semester = $request->string('semester')->toString() ?: null; // Filter semester opsional.

        // Unduh workbook multi-sheet lengkap lewat AlumniProdiMultiSheetExcelExporter.
        return AlumniProdiMultiSheetExcelExporter::downloadAll($year, $semester);
    }
}
