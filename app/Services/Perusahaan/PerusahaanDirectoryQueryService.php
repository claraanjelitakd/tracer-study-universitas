<?php

namespace App\Services\Perusahaan;

use App\Models\Biodata;
use App\Models\LogActivity;
use App\Models\Perusahaan;
use App\Models\Prodi;
use App\Models\RefNegara;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * PerusahaanDirectoryQueryService
 *
 * Layanan kueri terpusat untuk halaman Master Data Perusahaan (`SuperAdmin/Perusahaan/Index.vue`).
 * Dipanggil oleh:
 * - `VerifikasiPerusahaanSuperAdminController::index()` (rute GET `/superadmin/perusahaan`)
 * - `VerifikasiPerusahaanFakultasController::index()` (rute GET `/fakultas/perusahaan`)
 * - `VerifikasiPerusahaanProdiController::index()` (rute GET `/prodi/perusahaan`)
 *
 * Sumber data: tabel `perusahaan` berelasi ke `propinsi`, `kabupaten`, `ref_negara`,
 * `users` (creator/pengusul), `ref_prodi`, `perusahaan_verification_logs`, dan `biodata` (alumni pekerja).
 */
class PerusahaanDirectoryQueryService
{
    /**
     * Inisialisasi service dengan menyuntikkan layanan referensi verifikasi perusahaan.
     *
     * @param  PerusahaanVerificationService  $verificationService  Service pencocokan kemiripan LinkedIn dan verifikasi master.
     */
    public function __construct(
        protected PerusahaanVerificationService $verificationService
    ) {}

    /**
     * Membangun payload direktori perusahaan lengkap dengan pagination, filterOptions cascading, dan stats 4 kartu.
     *
     * @param  Request  $request  Request HTTP berisi parameter filter dari `SuperAdmin/Perusahaan/Index.vue` (`applyFilters`).
     * @param  User  $user  Pengguna admin pemilik scope (`superadmin`, `admin_fakultas`, `admin_prodi`).
     * @return array<string, mixed> Payload Inertia untuk `SuperAdmin/Perusahaan/Index.vue`:
     *                              - `companies`: LengthAwarePaginator model `Perusahaan` beserta relasi alumni & LinkedIn ref
     *                              - `filters`: nilai filter aktif untuk sinkronisasi state Vue
     *                              - `stats`: angka 4 kartu statistik (`total_all`, `total_pending_all`, `total_verified`, `total_rejected`)
     *                              - `filterOptions`: opsi dropdown cascading (`negara`, `provinsi`, `kabupaten`, `skala`, `bidang`, `unit`)
     */
    public function getDirectoryData(Request $request, User $user): array
    {
        // Role admin yang menentukan scope awal query (`superadmin`, `admin_fakultas`, atau `admin_prodi`).
        $role = (string) $user->role;
        // Kumpulan parameter filter dari query string URL:
        // - `search`: pencarian nama perusahaan, alamat, wilayah, nama/NIM alumni, atau pengusul
        // - `scope`: lingkup keterkaitan (`all`, `pengusul`, `pekerja`, `belum_pekerja`)
        // - `kode_prodi`: kode prodi dari `ref_prodi.kode_prodi`
        // - `status`: status verifikasi (`all`, `Menunggu Verifikasi`, `Terverifikasi`, `Ditolak`)
        // - `kode_negara` / `kode_provinsi` / `kode_kabupaten`: filter wilayah perusahaan
        // - `skala`: skala perusahaan (`Regional/Lokal`, `Nasional`, `Internasional`)
        // - `status_karier`: filter F8 alumni yang bekerja (`bekerja`, `wiraswasta`, `melanjutkan`, `mencari_kerja`, `belum_memungkinkan`)
        // - `bidang` / `unit`: filter `biodata.bidang_pekerjaan` dan `biodata.divisi` alumni pekerja
        // - `sort`: urutan daftar (`latest`, `alumni_desc`, `alumni_asc`, `nama_asc`)
        // - `per_page`: jumlah baris per halaman (10-50)
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'scope' => (string) $request->query('scope', 'all'),
            'kode_prodi' => (string) $request->query('kode_prodi', ''),
            'status' => (string) $request->query('status', 'all'),
            'kode_negara' => (string) $request->query('kode_negara', ''),
            'kode_provinsi' => (string) $request->query('kode_provinsi', ''),
            'kode_kabupaten' => (string) $request->query('kode_kabupaten', ''),
            'skala' => (string) $request->query('skala', ''),
            'jenis_perusahaan' => (string) $request->query('jenis_perusahaan', ''),
            'bidang' => (string) $request->query('bidang', ''),
            'unit' => (string) $request->query('unit', ''),
            'sort' => (string) $request->query('sort', 'latest'),
            'per_page' => min(max((int) $request->query('per_page', 10), 10), 50),
        ];

        $scopedProdiIds = $this->resolveScopedProdiIds($user, $filters['kode_prodi']);
        $biodataScopeConstraint = static function ($b) use ($scopedProdiIds): void {
            if ($scopedProdiIds !== null) {
                $b->whereIn('kode_prodi', $scopedProdiIds);
            }
        };

        $pendingUpdateCompanyIds = $this->getPendingUpdateCompanyIds();

        // Query dasar dengan seluruh filter aktif KECUALI status verifikasi (agar 5 card statistik sinkron).
        $statsBaseQuery = $this->buildFilteredQuery($user, $filters, applyStatusFilter: false, pendingUpdateCompanyIds: $pendingUpdateCompanyIds);
        $stats = $this->buildStats(clone $statsBaseQuery, $pendingUpdateCompanyIds);

        // Query tabel utama dengan menerapkan filter status verifikasi juga.
        $tableQuery = $this->buildFilteredQuery($user, $filters, applyStatusFilter: true, pendingUpdateCompanyIds: $pendingUpdateCompanyIds);

        // Ambil dataset ringan untuk menyusun opsi dropdown cascading dari hasil filter aktif.
        // Relasi `biodata` dibatasi sesuai scope prodi/fakultas agar Bidang & Unit tidak bocor dari prodi lain.
        $matchedCompanies = (clone $tableQuery)
            ->with([
                'propinsi:kode_provinsi,nama_provinsi',
                'kabupaten:kode_kabupaten,kode_provinsi,nama_kabupaten',
                'biodata' => function ($b) use ($biodataScopeConstraint): void {
                    $b->select('id', 'perusahaan_id', 'kode_prodi', 'bidang_pekerjaan', 'divisi');
                    $biodataScopeConstraint($b);
                },
            ])
            ->get(['id', 'jenis_lokasi', 'kode_negara', 'kode_provinsi', 'kode_kabupaten', 'skala', 'jenis_perusahaan']);

        $filterOptions = $this->buildCascadingFilterOptions($matchedCompanies);

        $relations = [
            'propinsi',
            'kabupaten',
            'creator:id,name,role,username',
            'creator.biodata.prodi:kode_prodi,nama_prodi',
            'creator.biodata.dataAkademik:nim,nama,tahun_lulus,angkatan_masuk',
            'createdProdi:kode_prodi,nama_prodi',
            'latestVerificationLog.user:id,name,role,username',
            'biodata' => function ($q) use ($biodataScopeConstraint): void {
                $q->select('id', 'user_id', 'nim', 'kode_prodi', 'posisi_jabatan', 'kategori_pekerjaan', 'perusahaan_id')
                    ->with(['dataAkademik:nim,nama,tahun_lulus,angkatan_masuk', 'prodi:kode_prodi,nama_prodi']);
                $biodataScopeConstraint($q);
            },
        ];

        if (! empty($pendingUpdateCompanyIds)) {
            $relations[] = 'pendingUpdateRequests';
        }

        $perusahaanQuery = (clone $tableQuery)
            ->with($relations)
            ->withCount(['biodata' => $biodataScopeConstraint]);

        // Terapkan pengurutan sesuai pilihan pengguna (terbaru, alumni terbanyak, paling sedikit, atau A-Z).
        match ($filters['sort']) {
            'alumni_desc' => $perusahaanQuery->orderByDesc('biodata_count')->orderByDesc('updated_at'),
            'alumni_asc' => $perusahaanQuery->orderBy('biodata_count')->orderByDesc('updated_at'),
            'nama_asc' => $perusahaanQuery->orderBy('nama_perusahaan'),
            default => $perusahaanQuery->latest('updated_at'),
        };

        $companies = $perusahaanQuery
            ->paginate($filters['per_page'])
            ->withQueryString();

        // Normalisasi relasi pengusul biodata tanpa kalkulasi kemiripan berat per muat halaman.
        $companies->getCollection()->transform(function (Perusahaan $company): Perusahaan {
            if ($company->biodata->isEmpty() && $company->creator && $company->creator->biodata) {
                $company->setRelation('biodata', collect([$company->creator->biodata]));
                if (($company->biodata_count ?? 0) === 0) {
                    $company->biodata_count = 1;
                }
            }

            return $company;
        });

        $this->verificationService->attachLinkedInReference($companies->getCollection());

        return [
            'companies' => $companies,
            'filters' => $filters,
            'stats' => $stats,
            'filterOptions' => $filterOptions,
        ];
    }

    /**
     * Membangun query perusahaan dengan pembatasan scope role dan seluruh filter aktif.
     *
     * @param  User  $user  Pengguna admin pemilik scope.
     * @param  array<string, mixed>  $filters  Parameter filter aktif.
     * @param  bool  $applyStatusFilter  Apakah filter status_verifikasi diterapkan.
     * @return Builder<Perusahaan>
     */
    private function buildFilteredQuery(User $user, array $filters, bool $applyStatusFilter = true, array $pendingUpdateCompanyIds = []): Builder
    {
        $query = Perusahaan::query();

        // 1. Batasi scope kepemilikan data berdasarkan peran admin.
        $role = (string) $user->role;
        $scopedProdiIds = [];
        if ($role === 'admin_prodi') {
            $prodiId = (string) $user->kode_prodi;
            $scopedProdiIds = [$prodiId];
            $query->where(function (Builder $q) use ($prodiId): void {
                $q->where('created_by_kode_prodi', $prodiId)
                    ->orWhereHas('biodata', fn (Builder $b) => $b->where('kode_prodi', $prodiId))
                    ->orWhereHas('creator', fn (Builder $u) => $u->where('kode_prodi', $prodiId));
            });
        } elseif ($role === 'admin_fakultas') {
            $scopedProdiIds = Prodi::query()
                ->where('kode_fakultas', $user->kode_fakultas)
                ->pluck('kode_prodi')
                ->all();
            $query->where(function (Builder $q) use ($scopedProdiIds): void {
                $q->whereIn('created_by_kode_prodi', $scopedProdiIds)
                    ->orWhereHas('biodata', fn (Builder $b) => $b->whereIn('kode_prodi', $scopedProdiIds))
                    ->orWhereHas('creator', fn (Builder $u) => $u->whereIn('kode_prodi', $scopedProdiIds));
            });
        }

        // 2. Filter Program Studi & Lingkup Keterkaitan (Opsi A: berfungsi baik saat Prodi dipilih maupun Semua Prodi).
        $selectedProdi = (string) ($filters['kode_prodi'] ?? '');
        $scope = (string) ($filters['scope'] ?? 'all');
        $effectiveProdi = $role === 'admin_prodi' ? (string) $user->kode_prodi : $selectedProdi;

        if ($effectiveProdi !== '') {
            if ($scope === 'pengusul') {
                $query->where(function (Builder $q) use ($effectiveProdi): void {
                    $q->where('created_by_kode_prodi', $effectiveProdi)
                        ->orWhereHas('creator', fn (Builder $u) => $u->where('kode_prodi', $effectiveProdi));
                });
            } elseif ($scope === 'pekerja') {
                $query->whereHas('biodata', fn (Builder $b) => $b->where('kode_prodi', $effectiveProdi));
            } elseif ($scope === 'belum_pekerja') {
                $query->where(function (Builder $q) use ($effectiveProdi): void {
                    $q->where('created_by_kode_prodi', $effectiveProdi)
                        ->orWhereHas('creator', fn (Builder $u) => $u->where('kode_prodi', $effectiveProdi));
                })->whereDoesntHave('biodata', fn (Builder $b) => $b->where('kode_prodi', $effectiveProdi));
            } else {
                $query->where(function (Builder $q) use ($effectiveProdi): void {
                    $q->where('created_by_kode_prodi', $effectiveProdi)
                        ->orWhereHas('biodata', fn (Builder $b) => $b->where('kode_prodi', $effectiveProdi))
                        ->orWhereHas('creator', fn (Builder $u) => $u->where('kode_prodi', $effectiveProdi));
                });
            }
        } else {
            // Saat "Semua Program Studi" dipilih, lingkup tetap bermakna secara global (atau dalam fakultas).
            if ($scope === 'pekerja') {
                $query->has('biodata');
            } elseif ($scope === 'belum_pekerja') {
                $query->doesntHave('biodata');
            } elseif ($scope === 'pengusul') {
                $query->where(function (Builder $q): void {
                    $q->whereNotNull('created_by_kode_prodi')
                        ->orWhereHas('creator');
                });
            }
        }

        // 3. Filter Status Verifikasi (dilewati saat menghitung breakdown 5 card statistik).
        $statusFilter = $filters['status'] ?? 'all';
        if ($applyStatusFilter && $statusFilter === 'update_request') {
            if (empty($pendingUpdateCompanyIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('id', $pendingUpdateCompanyIds);
            }
        } elseif ($applyStatusFilter && $statusFilter !== 'all') {
            $query->where('status_verifikasi', $statusFilter);
        }

        // 4. Filter Wilayah: Negara, Provinsi, Kabupaten / Kota.
        $kodeNegara = (string) ($filters['kode_negara'] ?? '');
        if ($kodeNegara !== '' && $kodeNegara !== 'all') {
            if ($kodeNegara === 'Luar Negeri') {
                $query->where(function (Builder $nq): void {
                    $nq->where('jenis_lokasi', 'Luar Negeri')
                        ->orWhere(fn (Builder $sub) => $sub->whereNotNull('kode_negara')->where('kode_negara', '!=', 'ID'));
                });
            } elseif ($kodeNegara === 'ID') {
                $query->where(function (Builder $nq): void {
                    $nq->where('jenis_lokasi', 'Dalam Negeri')
                        ->orWhere('kode_negara', 'ID')
                        ->orWhereNull('kode_negara');
                });
            } else {
                $query->where('kode_negara', $kodeNegara);
            }
        }

        if (! empty($filters['kode_provinsi'])) {
            $query->where('kode_provinsi', $filters['kode_provinsi']);
        }

        if (! empty($filters['kode_kabupaten'])) {
            $query->where('kode_kabupaten', $filters['kode_kabupaten']);
        }

        // 5. Filter Skala & Jenis Perusahaan.
        if (! empty($filters['skala']) && $filters['skala'] !== 'all') {
            $query->where('skala', $filters['skala']);
        }

        if (! empty($filters['jenis_perusahaan']) && $filters['jenis_perusahaan'] !== 'all') {
            $query->where('jenis_perusahaan', $filters['jenis_perusahaan']);
        }

        // 6. Filter Alumni Pekerja Terhubung: Bidang dan Unit / Divisi (terbatas pada scope prodi/fakultas aktif).
        $bidang = (string) ($filters['bidang'] ?? '');
        $unit = (string) ($filters['unit'] ?? '');

        if ($bidang !== '' || $unit !== '') {
            $query->whereHas('biodata', function (Builder $b) use ($bidang, $unit, $selectedProdi, $role, $scopedProdiIds): void {
                if ($selectedProdi !== '') {
                    $b->where('kode_prodi', $selectedProdi);
                } elseif ($role === 'admin_prodi' || $role === 'admin_fakultas') {
                    $b->whereIn('kode_prodi', $scopedProdiIds);
                }

                if ($bidang !== '' && $bidang !== 'all') {
                    $b->where('bidang_pekerjaan', $bidang);
                }

                if ($unit !== '' && $unit !== 'all') {
                    $b->where('divisi', $unit);
                }
            });
        }

        // 7. Filter Pencarian Teks Bebas.
        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search): void {
                $q->where('nama_perusahaan', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%")
                    ->orWhereHas('propinsi', fn (Builder $p) => $p->where('nama_provinsi', 'like', "%{$search}%"))
                    ->orWhereHas('kabupaten', fn (Builder $k) => $k->where('nama_kabupaten', 'like', "%{$search}%"))
                    ->orWhereHas('biodata', fn (Builder $b) => $b->where('nim', 'like', "%{$search}%")->orWhereHas('dataAkademik', fn (Builder $da) => $da->where('nama', 'like', "%{$search}%")))
                    ->orWhereHas('creator', fn (Builder $u) => $u->where('name', 'like', "%{$search}%")->orWhere('username', 'like', "%{$search}%"));
            });
        }

        return $query;
    }

    /**
     * Menghitung 4 kartu statistik verifikasi perusahaan berdasarkan himpunan filter aktif.
     *
     * @param  Builder<Perusahaan>  $query  Query perusahaan tanpa filter status_verifikasi.
     * @return array{total_all: int, total_pending_all: int, total_verified: int, total_rejected: int}
     */
    /**
     * Mengambil ID perusahaan yang memiliki usulan pembaruan berstatus pending dalam 1 query ringan.
     *
     * @return array<int, int>
     */
    private function getPendingUpdateCompanyIds(): array
    {
        return LogActivity::query()
            ->where('model_type', Perusahaan::class)
            ->where('action', 'REQUEST_UPDATE_PERUSAHAAN')
            ->where('new_values->status', 'pending')
            ->distinct()
            ->pluck('model_id')
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->values()
            ->all();
    }

    /**
     * Menghitung 5 kartu statistik verifikasi perusahaan berdasarkan himpunan filter aktif.
     *
     * @param  Builder<Perusahaan>  $query  Query perusahaan tanpa filter status_verifikasi.
     * @param  array<int, int>  $pendingUpdateCompanyIds
     * @return array{total_all: int, total_pending_all: int, total_verified: int, total_rejected: int, total_update_requests: int}
     */
    private function buildStats(Builder $query, array $pendingUpdateCompanyIds = []): array
    {
        $pendingUpdateCount = empty($pendingUpdateCompanyIds)
            ? 0
            : (clone $query)->whereIn('id', $pendingUpdateCompanyIds)->count();

        $counts = $query
            ->selectRaw('COUNT(*) as total_all')
            ->selectRaw("SUM(CASE WHEN status_verifikasi = 'Menunggu Verifikasi' THEN 1 ELSE 0 END) as total_pending_all")
            ->selectRaw("SUM(CASE WHEN status_verifikasi = 'Terverifikasi' THEN 1 ELSE 0 END) as total_verified")
            ->selectRaw("SUM(CASE WHEN status_verifikasi = 'Ditolak' THEN 1 ELSE 0 END) as total_rejected")
            ->first();

        return [
            'total_all' => (int) ($counts->total_all ?? 0),
            'total_pending_all' => (int) ($counts->total_pending_all ?? 0),
            'total_verified' => (int) ($counts->total_verified ?? 0),
            'total_rejected' => (int) ($counts->total_rejected ?? 0),
            'total_update_requests' => (int) $pendingUpdateCount,
        ];
    }

    /**
     * Menyusun opsi dropdown filter secara cascading dari daftar perusahaan yang cocok dengan filter aktif.
     *
     * @param  Collection<int, Perusahaan>  $companies  Koleksi perusahaan hasil filter aktif.
     * @return array<string, mixed> Opsi cascading untuk Negara, Provinsi, Kabupaten, Skala, Bidang, dan Unit/Divisi.
     */
    private function buildCascadingFilterOptions(Collection $companies): array
    {
        $countryCodes = collect();
        $provinces = collect();
        $kabupatens = collect();
        $skalas = collect();
        $jenisPerusahaans = collect();
        $bidangs = collect();
        $units = collect();

        foreach ($companies as $company) {
            if ($company->jenis_lokasi === 'Luar Negeri' || ($company->kode_negara && $company->kode_negara !== 'ID')) {
                if ($company->kode_negara) {
                    $countryCodes->push(strtoupper((string) $company->kode_negara));
                }
            } else {
                $countryCodes->push('ID');
            }

            if ($company->propinsi) {
                $provinces->put($company->propinsi->kode_provinsi, [
                    'kode_provinsi' => $company->propinsi->kode_provinsi,
                    'nama_provinsi' => $company->propinsi->nama_provinsi,
                ]);
            }

            if ($company->kabupaten) {
                $kabupatens->put($company->kabupaten->kode_kabupaten, [
                    'kode_kabupaten' => $company->kabupaten->kode_kabupaten,
                    'kode_provinsi' => $company->kabupaten->kode_provinsi,
                    'nama_kabupaten' => $company->kabupaten->nama_kabupaten,
                ]);
            }

            if (filled($company->skala)) {
                $skalas->push(trim((string) $company->skala));
            }

            if (filled($company->jenis_perusahaan)) {
                $jenisPerusahaans->push(trim((string) $company->jenis_perusahaan));
            }

            foreach ($company->biodata as $bio) {
                /** @var Biodata $bio */
                if (filled($bio->bidang_pekerjaan)) {
                    $bidangs->push(trim((string) $bio->bidang_pekerjaan));
                }
                if (filled($bio->divisi)) {
                    $units->push(trim((string) $bio->divisi));
                }
            }
        }

        $uniqueCodes = $countryCodes->unique()->values();
        $refNegaraMap = RefNegara::query()
            ->whereIn('kode_negara', $uniqueCodes->filter(fn (string $code): bool => $code !== 'ID')->all())
            ->pluck('nama_negara', 'kode_negara');

        $negaraOptions = $uniqueCodes->map(fn (string $code): array => [
            'kode_negara' => $code,
            'nama_negara' => $code === 'ID' ? 'Indonesia' : ($refNegaraMap->get($code) ?? $code),
        ])->sortBy('nama_negara')->values()->all();

        return [
            'negara' => $negaraOptions,
            'provinsi' => $provinces->sortBy('nama_provinsi')->values()->all(),
            'kabupaten' => $kabupatens->sortBy('nama_kabupaten')->values()->all(),
            'skala' => $skalas->unique()->sort()->values()->all(),
            'jenis_perusahaan' => $jenisPerusahaans->unique()->sort()->values()->all(),
            'bidang' => $bidangs->unique()->sort()->values()->all(),
            'unit' => $units->unique()->sort()->values()->all(),
        ];
    }

    /**
     * Menentukan daftar kode prodi yang menjadi batas scope alumni untuk filter Bidang & Unit.
     *
     * @param  User  $user  Pengguna admin aktif.
     * @param  string  $selectedProdi  Kode prodi yang dipilih pada filter dropdown (opsional).
     * @return array<int, string>|null Array kode prodi pembatas atau null jika lintas universitas.
     */
    private function resolveScopedProdiIds(User $user, string $selectedProdi): ?array
    {
        if ($user->role === 'admin_prodi') {
            return [(string) $user->kode_prodi];
        }

        if ($selectedProdi !== '') {
            return [$selectedProdi];
        }

        if ($user->role === 'admin_fakultas') {
            return Prodi::query()
                ->where('kode_fakultas', $user->kode_fakultas)
                ->pluck('kode_prodi')
                ->all();
        }

        return null;
    }
}
