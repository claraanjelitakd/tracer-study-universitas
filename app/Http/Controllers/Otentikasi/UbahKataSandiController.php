<?php

namespace App\Http\Controllers\Otentikasi;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/**
 * UbahKataSandiController
 *
 * Fungsi: Menangani proses pergantian kata sandi wajib bagi pengguna yang baru pertama kali login.
 * Tujuan: Meningkatkan keamanan dengan memaksa pengguna (terutama alumni) mengganti kata sandi bawaan.
 */
class UbahKataSandiController extends Controller
{
    /**
     * Menampilkan Halaman Ubah Kata Sandi
     */
    public function tampilkanUbahKataSandi()
    {
        /** @var User $pengguna */
        $pengguna = Auth::user();

        // Jika bukan alumni atau tidak wajib ganti password, langsung arahkan ke dashboard perannya.
        if ($pengguna->role !== 'alumni' || ! $pengguna->must_change_password) {
            return LoginController::arahkanBerdasarkanPeran($pengguna->role);
        }

        // Tampilkan form penetapan kata sandi pribadi baru.
        return Inertia::render('Otentikasi/UbahKataSandi');
    }

    /**
     * Proses Penyimpanan Kata Sandi Baru
     */
    public function prosesUbahKataSandi(Request $request)
    {
        $pengguna = Auth::user();

        // Cegah akses jika sudah tidak berstatus must_change_password.
        if ($pengguna->role !== 'alumni' || ! $pengguna->must_change_password) {
            return LoginController::arahkanBerdasarkanPeran($pengguna->role);
        }

        // Validasi password baru minimal 12 karakter dan harus cocok dengan konfirmasi.
        $request->validate([
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        // Simpan hash password baru dan matikan flag must_change_password agar user bisa masuk dashboard.
        $pengguna->update([
            'password' => Hash::make($request->password),
            'must_change_password' => false,
        ]);

        return LoginController::arahkanBerdasarkanPeran($pengguna->role);
    }
}
