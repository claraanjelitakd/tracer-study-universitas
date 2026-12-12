<?php

namespace App\Http\Controllers\Shared\Analytics;

use App\Http\Controllers\Controller;
use App\Services\Analytics\ProdiAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Controller Analitik Kuesioner Program Studi untuk SuperAdmin, Biro 3, Fakultas, dan Prodi.
 *
 * Bertanggung jawab menyajikan visualisasi grafik dan data respon kuesioner khusus
 * program studi berbasis seksi dan butir pertanyaan prodi.
 */
class ProdiAnalyticsController extends Controller
{
    /**
     * Menampilkan halaman analitik program studi.
     */
    public function index(Request $request, ProdiAnalyticsService $analyticsService): Response
    {
        $user = $request->user(); // Ambil user yang sedang login.
        $prodiId = $request->string('kode_prodi')->toString() ?: null; // Ambil filter kode_prodi dari query string.
        // Kunci kode_prodi ke prodi milik user jika login sebagai admin_prodi.
        if ($user && $user->role === 'admin_prodi' && $user->kode_prodi) {
            $prodiId = $user->kode_prodi;
        }

        $sectionId = $request->input('section_id') ?: null; // Ambil ID dimensi/topik pertanyaan kuesioner prodi.
        $year = $request->string('tahun')->toString() ?: null; // Ambil filter tahun kelulusan.

        // Render halaman `GrafikProdi.vue` beserta payload awal dari ProdiAnalyticsService.
        return Inertia::render('Shared/Analytics/GrafikProdi', [
            'user' => $user,
            'analytics' => $analyticsService->buildProdiChart($prodiId, $sectionId, $year, $user),
        ]);
    }

    /**
     * Mengembalikan data analitik kuesioner prodi sebagai JSON untuk pergantian filter
     * tanpa memuat ulang halaman Inertia secara penuh.
     */
    public function data(Request $request, ProdiAnalyticsService $analyticsService): JsonResponse
    {
        $user = $request->user(); // Ambil user aktif.
        $prodiId = $request->string('kode_prodi')->toString() ?: null; // Ambil filter kode_prodi.
        // Kunci scope prodi untuk admin_prodi.
        if ($user && $user->role === 'admin_prodi' && $user->kode_prodi) {
            $prodiId = $user->kode_prodi;
        }

        $sectionId = $request->input('section_id') ?: null; // Ambil ID section aktif.
        $year = $request->string('tahun')->toString() ?: null; // Ambil filter tahun lulusan.

        // Kembalikan payload JSON untuk update grafik prodi secara asinkron.
        return response()->json(
            $analyticsService->buildProdiChart($prodiId, $sectionId, $year, $user)
        );
    }
}
