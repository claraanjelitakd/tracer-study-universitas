<?php

namespace App\Http\Controllers\Otentikasi;

use App\Http\Controllers\Controller;
use App\Models\DataAkademik;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/**
 * LoginController
 *
 * Fungsi: Menangani proses otentikasi (masuk dan keluar) pengguna ke dalam sistem.
 * Tujuan: Memastikan hanya pengguna yang valid yang dapat mengakses halaman yang dilindungi (dashboard).
 */
class LoginController extends Controller
{
    /**
     * Menampilkan Halaman Login
     */
    public function tampilkanHalamanLogin()
    {
        return Inertia::render('Otentikasi/Login');
    }

    /**
     * Menangani proses login pengguna ke dalam sistem.
     *
     * Menerima input berupa username atau email beserta kata sandi.
     * Mendukung fallback kata sandi awal alumni (tanggal lahir ddmmyyyy atau kata sandi seeder).
     *
     * @return RedirectResponse
     */
    public function prosesLogin(Request $request)
    {
        $kredensial = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $loginInput = $kredensial['username'];
        $authField = filter_var($loginInput, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        // 1. Coba autentikasi standar (mendukung username maupun email)
        if (Auth::attempt([$authField => $loginInput, 'password' => $kredensial['password']])) {
            $request->session()->regenerate();
            $pengguna = Auth::user();

            if ($pengguna->role === 'alumni' && $pengguna->must_change_password) {
                return redirect('/change-password');
            }

            return self::arahkanBerdasarkanPeran($pengguna->role);
        }

        // 2. Khusus role Alumni: Dukungan masuk menggunakan kata sandi bawaan (default password)
        // berupa tanggal lahir (ddmmyyyy) atau kata sandi seeder awal ('password123')
        $alumniUser = User::where(function ($query) use ($loginInput) {
            $query->where('username', $loginInput)
                ->orWhere('email', $loginInput);
        })
            ->where('role', 'alumni')
            ->first();

        $usesLegacyDefaultPassword = $alumniUser && (
            Hash::check('15082001', $alumniUser->password)
            || Hash::check('password123', $alumniUser->password)
        );

        if ($alumniUser && ($alumniUser->must_change_password || $usesLegacyDefaultPassword)) {
            $tglLahir = $alumniUser->biodata?->tanggal_lahir
                ?? DataAkademik::where('nim', $alumniUser->username)->value('tanggal_lahir');

            if ($tglLahir) {
                $carbonDate = Carbon::parse($tglLahir);
                $expectedFormat = $carbonDate->format('dmY'); // Format ddmmyyyy, contoh: 15082001
                $cleanInput = preg_replace('/[^0-9]/', '', $kredensial['password']);

                if (
                    $cleanInput === $expectedFormat
                    || $kredensial['password'] === $expectedFormat
                    || $kredensial['password'] === 'password123'
                ) {
                    // Normalisasi akun awal alumni, lalu wajibkan alumni menetapkan password pribadi
                    $alumniUser->password = Hash::make($kredensial['password']);
                    $alumniUser->must_change_password = true;
                    $alumniUser->save();

                    Auth::login($alumniUser);
                    $request->session()->regenerate();

                    return redirect('/change-password');
                }
            }
        }

        return back()->withErrors([
            'username' => 'Username atau kata sandi yang Anda masukkan tidak sesuai.',
        ])->onlyInput('username');
    }

    /**
     * Proses Logout Pengguna
     *
     * Menghapus sesi autentikasi pengguna saat ini dari guard web,
     * menginvaliasi session token untuk mencegah session fixation,
     * lalu mengarahkan kembali ke halaman beranda utama (Home / Landing Page).
     *
     * @return RedirectResponse
     */
    public function prosesLogout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * Fungsi Bantuan: Mengarahkan pengguna berdasarkan role mereka.
     */
    public static function arahkanBerdasarkanPeran($peran)
    {
        // Arahkan user ke halaman dashboard masing-masing sesuai role akun.
        switch ($peran) {
            case 'superadmin':
                return redirect('/superadmin/dashboard');
            case 'admin_biro3':
                return redirect('/biro3/dashboard');
            case 'admin_fakultas':
                return redirect('/fakultas/dashboard');
            case 'admin_prodi':
                return redirect('/prodi/dashboard');
            case 'alumni':
                return redirect('/alumni/dashboard');
            default:
                return redirect('/');
        }
    }
}
