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
        $user = $request->user();
        $chart = $request->string('grafik')->toString() ?: null;
        $year = $request->string('tahun')->toString() ?: null;
        $umpYear = $request->integer('tahun_ump') ?: null;
        $prodiId = $request->string('kode_prodi')->toString() ?: null;
        $angkatan = $request->string('angkatan')->toString() ?: null;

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
        $user = $request->user();
        $chart = $request->string('grafik')->toString() ?: null;
        $year = $request->string('tahun')->toString() ?: null;
        $umpYear = $request->integer('tahun_ump') ?: null;
        $prodiId = $request->string('kode_prodi')->toString() ?: null;
        $angkatan = $request->string('angkatan')->toString() ?: null;

        return response()->json(
            $analyticsService->buildUniversityChart($chart, $year, $umpYear, $prodiId, $angkatan)
        );
    }

    /**
     * Mengekspor data response rate ke Excel (.xls SpreadsheetML) dengan filter status dan prodi.
     */
    public function exportResponseRate(Request $request): StreamedResponse
    {
        $user = $request->user();
        $year = $request->string('tahun')->toString() ?: (string) now()->year;
        $prodiId = $request->string('kode_prodi')->toString() ?: null;
        $status = $request->string('status')->toString() ?: 'all';

        return ResponseRateExcelExporter::download($year, $prodiId, $status);
    }

    /**
     * Mengekspor seluruh data periode (Rekapitulasi, Profil, Kuesioner Univ,
     * Kuesioner Prodi, Evaluasi Atasan, dan LinkedIn) ke Excel multi-sheet tanpa batasan prodi.
     */
    public function exportAllData(Request $request): StreamedResponse
    {
        $year = $request->string('tahun')->toString() ?: null;
        $semester = $request->string('semester')->toString() ?: null;

        return AlumniProdiMultiSheetExcelExporter::downloadAll($year, $semester);
    }
}
