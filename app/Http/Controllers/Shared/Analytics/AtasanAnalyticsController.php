<?php

namespace App\Http\Controllers\Shared\Analytics;

use App\Http\Controllers\Controller;
use App\Services\Analytics\AtasanAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menyajikan grafik dan data pembentuk evaluasi pengguna lulusan dari jawaban atasan untuk SuperAdmin, Biro 3, Fakultas, dan Prodi.
 */
class AtasanAnalyticsController extends Controller
{
    /**
     * Menampilkan halaman analitik evaluasi atasan.
     */
    public function index(Request $request, AtasanAnalyticsService $analyticsService): Response
    {
        $user = $request->user(); // Ambil data pengguna yang sedang login dari request.
        $prodiId = $request->string('kode_prodi')->toString() ?: null; // Ambil filter kode_prodi dari query string (null jika kosong).
        // Jika login sebagai admin_prodi, paksa filter hanya menampilkan data prodi miliknya sendiri.
        if ($user && $user->role === 'admin_prodi' && $user->kode_prodi) {
            $prodiId = $user->kode_prodi;
        }

        // Render halaman Inertia `Shared/Analytics/GrafikAtasan.vue` dengan props `user` dan `analytics`.
        return Inertia::render('Shared/Analytics/GrafikAtasan', [
            'user' => $user,
            'analytics' => $analyticsService->build(
                $request->string('tahun')->toString() ?: null, // Ambil filter tahun lulusan (null = default backend).
                $prodiId,
                $request->string('angkatan')->toString() ?: null, // Ambil filter angkatan masuk (null = 'ALL').
            ),
        ]);
    }

    /**
     * Mengembalikan payload JSON saat filter tahun atau program studi berubah.
     */
    public function data(Request $request, AtasanAnalyticsService $analyticsService): JsonResponse
    {
        $user = $request->user(); // Ambil user aktif untuk cek pembatasan scope prodi.
        $prodiId = $request->string('kode_prodi')->toString() ?: null; // Ambil filter kode_prodi dari query string.
        // Paksa scope prodi jika user adalah admin_prodi.
        if ($user && $user->role === 'admin_prodi' && $user->kode_prodi) {
            $prodiId = $user->kode_prodi;
        }

        // Kembalikan hasil perhitungan service sebagai JSON agar Vue tidak perlu reload halaman penuh.
        return response()->json($analyticsService->build(
            $request->string('tahun')->toString() ?: null,
            $prodiId,
            $request->string('angkatan')->toString() ?: null,
        ));
    }
}
