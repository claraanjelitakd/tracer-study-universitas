<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        // Bagikan props global ke seluruh halaman Vue/Inertia (data akun login & flash message).
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? array_merge(
                    $request->user()->only('id', 'name', 'username', 'email', 'role', 'must_change_password'),
                    // Optimisasi: Ambil profil dasar alumni (nim, foto) tanpa eager loading relasi berat pada setiap navigasi request
                    ['alumni' => $request->user()->role === 'alumni'
                        ? $request->user()->biodata()->select(['id', 'user_id', 'nim', 'foto'])->first()
                        : null]
                ) : null,
            ],
            // Pesan notifikasi sementara (session flash) untuk alert sukses, error, dan status.
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
