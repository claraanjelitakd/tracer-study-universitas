<?php

namespace App\Services\Atasan;

use App\Models\Biodata;
use App\Models\Prodi;
use App\Models\Propinsi;
use App\Models\RefNegara;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * AtasanDirectoryQueryService
 *
 * Layanan kueri untuk halaman Master Data Atasan (`Shared/DataAtasan/Index.vue`).
 * Dipanggil oleh: `DaftarAtasanController::index()` (rute GET `/superadmin/atasan`, `/fakultas/atasan`, `/prodi/atasan`).
 * Sumber data utama: tabel `biodata` (baris dengan `atasan_id` terisi), berelasi ke `atasan`, `perusahaan`,
 * `data_akademik`, `ref_prodi`, `propinsi`, `kabupaten`, `ref_negara`, dan `evaluasi_atasan`.
 *
 * Catatan bisnis: Satu baris direktori mewakili satu relasi alumni-atasan, sehingga atasan yang sama
 * dapat muncul lebih dari satu kali bila membawahi beberapa alumni.
 */
class AtasanDirectoryQueryService
{
    /**
     * Ambil daftar relasi alumni-atasan, statistik kartu ringkasan, opsi filter cascading, dan daftar prodi/wilayah.
     *
     * @param  Request  $request  Request HTTP berisi query filter dari `Shared/DataAtasan/Index.vue` (`applyFilters`).
     * @param  User  $user  Pengguna admin yang menentukan scope data (`superadmin`, `admin_fakultas`, `admin_prodi`).
     * @return array<string, mixed> Payload Inertia untuk `Shared/DataAtasan/Index.vue`:
     *                              - `atasans`: LengthAwarePaginator hasil `formatRecord()`
     *                              - `prodis`: Collection prodi dari tabel `ref_prodi`
     *                              - `provinces`: Collection provinsi dari tabel `propinsi`
     *                              - `filterOptions`: opsi dropdown cascading (`perusahaan`, `negara`, `provinsi`, `kabupaten`, `skala`, `bidang`, `unit`)
     *                              - `filters`: nilai filter aktif untuk sinkronisasi state Vue
     *                              - `stats`: angka 4-5 kartu ringkasan di bagian atas halaman
     */
    public function getDirectoryData(Request $request, User $user): array
    {
        // Parameter kata kunci pencarian bebas (nama/NIM alumni, nama/email/telepon atasan, nama perusahaan).
        $search = trim((string) $request->input('search', ''));
        // Parameter filter nama perusahaan (Head Office) dari dropdown searchable.
        $companySearch = trim((string) $request->input('company', ''));
        // Parameter filter negara perusahaan (`ID`, `LUAR_NEGERI`, atau kode negara 2 huruf).
        $kodeNegara = trim((string) $request->input('kode_negara', ''));
        // Parameter filter provinsi domisili kerja alumni (mendukung alias legacy `provinsi`).
        $kodeProvinsi = trim((string) $request->input('kode_provinsi', $request->input('provinsi', '')));
        // Parameter filter kabupaten/kota domisili kerja alumni dari tabel `kabupaten`.
        $kodeKabupaten = trim((string) $request->input('kode_kabupaten', ''));
        // Parameter filter tahun kelulusan alumni (`data_akademik.tahun_lulus`).
        $tahun = trim((string) $request->input('tahun', ''));
        // Parameter filter skala perusahaan (`Regional/Lokal`, `Nasional`, `Internasional`) dari tabel `perusahaan`.
        $skala = trim((string) $request->input('skala', ''));
        // Parameter filter jenis perusahaan (`perusahaan.jenis_perusahaan`).
        $jenisPerusahaan = trim((string) $request->input('jenis_perusahaan', ''));
        // Parameter filter provinsi & kabupaten kantor pusat perusahaan (`perusahaan.kode_provinsi`, `perusahaan.kode_kabupaten`).
        $kodeProvinsiPerusahaan = trim((string) $request->input('kode_provinsi_perusahaan', ''));
        $kodeKabupatenPerusahaan = trim((string) $request->input('kode_kabupaten_perusahaan', ''));
        // Parameter filter status karier F8 (`bekerja`, `wiraswasta`, `melanjutkan`, `mencari_kerja`, `belum_memungkinkan`) dari `biodata.kategori_pekerjaan`.
        $statusKarier = trim((string) $request->input('status_karier', ''));
        // Parameter filter bidang pekerjaan dari kolom `biodata.bidang_pekerjaan`.
        $bidang = trim((string) $request->input('bidang', ''));
        // Parameter filter unit/divisi kerja dari kolom `biodata.divisi`.
        $unit = trim((string) $request->input('unit', ''));
        // Parameter filter status pengisian kuesioner pengguna lulusan (`sudah` / `belum`) dari tabel `evaluasi_atasan`.
        $statusEvaluasi = trim((string) $request->input('status_evaluasi', ''));
        // Parameter filter kode program studi (hanya berlaku jika role bukan `admin_prodi`).
        $selectedProdiId = $request->input('kode_prodi');

        // Kumpulan seluruh parameter filter untuk diteruskan ke `buildQuery()`.
        $filterParams = [
            'search' => $search,
            'company' => $companySearch,
            'kode_negara' => $kodeNegara,
            'kode_provinsi' => $kodeProvinsi,
            'kode_kabupaten' => $kodeKabupaten,
            'kode_provinsi_perusahaan' => $kodeProvinsiPerusahaan,
            'kode_kabupaten_perusahaan' => $kodeKabupatenPerusahaan,
            'tahun' => $tahun,
            'skala' => $skala,
            'jenis_perusahaan' => $jenisPerusahaan,
            'status_karier' => $statusKarier,
            'bidang' => $bidang,
            'unit' => $unit,
            'status_evaluasi' => $statusEvaluasi,
            'kode_prodi' => $selectedProdiId,
        ];

        // Bangun query Eloquent dasar pada tabel `biodata` sesuai scope role dan seluruh filter aktif.
        $query = $this->buildQuery($user, $filterParams);
        // Ambil seluruh baris ringkas yang lolos filter untuk menghitung kartu statistik & opsi filter cascading.
        $matchedRecords = (clone $query)
            ->with([
                'atasan:id,nama,email,telepon,perusahaan_id',
                'atasan.perusahaan:id,nama_perusahaan,alamat,skala,jenis_perusahaan,jenis_lokasi,kode_negara,kode_provinsi,kode_kabupaten',
                'atasan.perusahaan.propinsi:kode_provinsi,nama_provinsi',
                'atasan.perusahaan.kabupaten:kode_kabupaten,kode_provinsi,nama_kabupaten',
                'perusahaan:id,nama_perusahaan,alamat,skala,jenis_perusahaan,jenis_lokasi,kode_negara,kode_provinsi,kode_kabupaten',
                'perusahaan.propinsi:kode_provinsi,nama_provinsi',
                'perusahaan.kabupaten:kode_kabupaten,kode_provinsi,nama_kabupaten',
                'dataAkademik:nim,tahun_lulus',
                'propinsi:kode_provinsi,nama_provinsi',
                'kabupaten:kode_kabupaten,kode_provinsi,nama_kabupaten',
                'evaluasiAtasan',
            ])
            ->get(['id', 'nim', 'atasan_id', 'perusahaan_id', 'kode_provinsi', 'kode_kabupaten', 'kategori_pekerjaan', 'bidang_pekerjaan', 'divisi']);

        // Batasi jumlah baris per halaman antara 10 hingga 50 agar query paginasi tetap ringan.
        $perPage = min(max((int) $request->input('per_page', 10), 10), 50);
        // Eksekusi paginasi server dengan eager loading relasi lengkap untuk isi tabel dan modal detail.
        $paginator = $query
            ->with($this->directoryRelations())
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        // Transformasikan tiap model `Biodata` pada halaman aktif menjadi array terstruktur untuk UI Vue.
        $paginator->setCollection($paginator->getCollection()->map(
            fn (Biodata $biodata): array => $this->formatRecord($biodata)
        ));

        // Ambil daftar program studi dari tabel `ref_prodi` sesuai scope admin.
        $prodisQuery = Prodi::query()->orderBy('kode_prodi');
        if ($user->role === 'admin_prodi') {
            $prodisQuery->whereKey($user->kode_prodi);
        } elseif ($user->role === 'admin_fakultas') {
            $prodisQuery->where('kode_fakultas', $user->kode_fakultas);
        }

        // Kembalikan payload lengkap yang di-spread ke props Inertia `Shared/DataAtasan/Index.vue`.
        return [
            'atasans' => $paginator,
            'prodis' => $prodisQuery->get(['kode_prodi', 'nama_prodi']),
            'provinces' => Propinsi::query()->orderBy('nama_provinsi')->get(['kode_provinsi', 'nama_provinsi']),
            'filterOptions' => $this->buildCascadingFilterOptions($matchedRecords),
            'filters' => [
                'search' => $search,
                'company' => $companySearch,
                'kode_negara' => $kodeNegara,
                'kode_provinsi' => $kodeProvinsi,
                'provinsi' => $kodeProvinsi,
                'kode_kabupaten' => $kodeKabupaten,
                'kode_provinsi_perusahaan' => $kodeProvinsiPerusahaan,
                'kode_kabupaten_perusahaan' => $kodeKabupatenPerusahaan,
                'tahun' => $tahun,
                'skala' => $skala,
                'jenis_perusahaan' => $jenisPerusahaan,
                'status_karier' => $statusKarier,
                'bidang' => $bidang,
                'unit' => $unit,
                'status_evaluasi' => $statusEvaluasi,
                'kode_prodi' => $selectedProdiId ?: '',
                'per_page' => $perPage,
            ],
            'stats' => $this->buildStats($matchedRecords),
        ];
    }

    /**
     * Bentuk kueri direktori relasi profil alumni dan atasan beserta seluruh filter aktif.
     *
     * @param  User  $user  Pengguna admin pemilik scope.
     * @param  array<string, mixed>  $filters  Parameter filter direktori.
     * @return Builder<Biodata> Kueri profil alumni yang memiliki atasan.
     */
    private function buildQuery(User $user, array $filters): Builder
    {
        $query = Biodata::query()->whereNotNull('atasan_id');

        $this->applyRoleScope($query, $user);

        $selectedProdiId = $filters['kode_prodi'] ?? null;
        $companySearch = (string) ($filters['company'] ?? '');
        $kodeNegara = (string) ($filters['kode_negara'] ?? '');
        $kodeProvinsi = (string) ($filters['kode_provinsi'] ?? '');
        $kodeKabupaten = (string) ($filters['kode_kabupaten'] ?? '');
        $kodeProvinsiPerusahaan = (string) ($filters['kode_provinsi_perusahaan'] ?? '');
        $kodeKabupatenPerusahaan = (string) ($filters['kode_kabupaten_perusahaan'] ?? '');
        $tahun = (string) ($filters['tahun'] ?? '');
        $skala = (string) ($filters['skala'] ?? '');
        $jenisPerusahaan = (string) ($filters['jenis_perusahaan'] ?? '');
        $statusKarier = (string) ($filters['status_karier'] ?? '');
        $bidang = (string) ($filters['bidang'] ?? '');
        $unit = (string) ($filters['unit'] ?? '');
        $statusEvaluasi = (string) ($filters['status_evaluasi'] ?? '');
        $search = (string) ($filters['search'] ?? '');

        if ($user->role !== 'admin_prodi' && filled($selectedProdiId) && $selectedProdiId !== 'all') {
            $query->where('kode_prodi', $selectedProdiId);
        }

        if ($tahun !== '' && $tahun !== 'all') {
            $query->whereHas('dataAkademik', fn (Builder $da) => $da->where('tahun_lulus', $tahun));
        }

        if ($companySearch !== '') {
            $query->where(function (Builder $q) use ($companySearch): void {
                $q->whereHas('perusahaan', fn (Builder $cq) => $cq->where('nama_perusahaan', 'like', "%{$companySearch}%"))
                    ->orWhereHas('atasan.perusahaan', fn (Builder $cq) => $cq->where('nama_perusahaan', 'like', "%{$companySearch}%"));
            });
        }

        // Filter Negara perusahaan (ID = Indonesia, LUAR_NEGERI = non-Indonesia, atau kode negara spesifik).
        if ($kodeNegara === 'LUAR_NEGERI') {
            $query->where(function (Builder $q): void {
                $q->whereHas('perusahaan', function (Builder $cq): void {
                    $cq->where('jenis_lokasi', 'Luar Negeri')
                        ->orWhere(fn (Builder $sq) => $sq->whereNotNull('kode_negara')->where('kode_negara', '!=', 'ID'));
                })->orWhereHas('atasan.perusahaan', function (Builder $cq): void {
                    $cq->where('jenis_lokasi', 'Luar Negeri')
                        ->orWhere(fn (Builder $sq) => $sq->whereNotNull('kode_negara')->where('kode_negara', '!=', 'ID'));
                });
            });
        } elseif ($kodeNegara === 'ID') {
            $query->where(function (Builder $q): void {
                $q->whereHas('perusahaan', function (Builder $cq): void {
                    $cq->where('jenis_lokasi', 'Dalam Negeri')
                        ->orWhere('kode_negara', 'ID')
                        ->orWhere(fn (Builder $sq) => $sq->whereNull('jenis_lokasi')->whereNull('kode_negara'));
                })->orWhereHas('atasan.perusahaan', function (Builder $cq): void {
                    $cq->where('jenis_lokasi', 'Dalam Negeri')
                        ->orWhere('kode_negara', 'ID')
                        ->orWhere(fn (Builder $sq) => $sq->whereNull('jenis_lokasi')->whereNull('kode_negara'));
                });
            });
        } elseif ($kodeNegara !== '' && $kodeNegara !== 'all') {
            $query->where(function (Builder $q) use ($kodeNegara): void {
                $q->whereHas('perusahaan', fn (Builder $cq) => $cq->where('kode_negara', $kodeNegara))
                    ->orWhereHas('atasan.perusahaan', fn (Builder $cq) => $cq->where('kode_negara', $kodeNegara));
            });
        }

        // Filter Provinsi & Kabupaten/Kota domisili kerja alumni.
        if ($kodeProvinsi === 'LUAR_NEGERI' || $kodeProvinsi === 'Luar Negeri') {
            $query->where(function (Builder $q): void {
                $q->whereHas('perusahaan', function (Builder $cq): void {
                    $cq->where('jenis_lokasi', 'Luar Negeri')
                        ->orWhere(fn (Builder $sq) => $sq->whereNotNull('kode_negara')->where('kode_negara', '!=', 'ID'));
                })->orWhereHas('atasan.perusahaan', function (Builder $cq): void {
                    $cq->where('jenis_lokasi', 'Luar Negeri')
                        ->orWhere(fn (Builder $sq) => $sq->whereNotNull('kode_negara')->where('kode_negara', '!=', 'ID'));
                });
            });
        } elseif ($kodeProvinsi !== '' && $kodeProvinsi !== 'all') {
            $query->where('kode_provinsi', $kodeProvinsi);
        }

        if ($kodeKabupaten !== '' && $kodeKabupaten !== 'all') {
            $query->where('kode_kabupaten', $kodeKabupaten);
        }

        // Filter Wilayah Head Office (Provinsi & Kabupaten/Kota kantor pusat pada tabel `perusahaan`).
        if ($kodeProvinsiPerusahaan !== '' && $kodeProvinsiPerusahaan !== 'all') {
            $query->where(function (Builder $q) use ($kodeProvinsiPerusahaan): void {
                $q->whereHas('perusahaan', fn (Builder $cq) => $cq->where('kode_provinsi', $kodeProvinsiPerusahaan))
                    ->orWhereHas('atasan.perusahaan', fn (Builder $cq) => $cq->where('kode_provinsi', $kodeProvinsiPerusahaan));
            });
        }

        if ($kodeKabupatenPerusahaan !== '' && $kodeKabupatenPerusahaan !== 'all') {
            $query->where(function (Builder $q) use ($kodeKabupatenPerusahaan): void {
                $q->whereHas('perusahaan', fn (Builder $cq) => $cq->where('kode_kabupaten', $kodeKabupatenPerusahaan))
                    ->orWhereHas('atasan.perusahaan', fn (Builder $cq) => $cq->where('kode_kabupaten', $kodeKabupatenPerusahaan));
            });
        }

        // Filter Skala & Jenis Perusahaan.
        if ($skala !== '' && $skala !== 'all') {
            $query->where(function (Builder $q) use ($skala): void {
                $q->whereHas('perusahaan', fn (Builder $cq) => $cq->where('skala', $skala))
                    ->orWhereHas('atasan.perusahaan', fn (Builder $cq) => $cq->where('skala', $skala));
            });
        }

        if ($jenisPerusahaan !== '' && $jenisPerusahaan !== 'all') {
            $query->where(function (Builder $q) use ($jenisPerusahaan): void {
                $q->whereHas('perusahaan', fn (Builder $cq) => $cq->where('jenis_perusahaan', $jenisPerusahaan))
                    ->orWhereHas('atasan.perusahaan', fn (Builder $cq) => $cq->where('jenis_perusahaan', $jenisPerusahaan));
            });
        }

        // Filter Status Karier / F8 alumni pengisi data atasan.
        if ($statusKarier !== '' && $statusKarier !== 'all') {
            $query->where(function (Builder $w) use ($statusKarier): void {
                if ($statusKarier === 'bekerja') {
                    $w->where(function (Builder $sub): void {
                        $sub->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%bekerja%'])
                            ->whereRaw('LOWER(kategori_pekerjaan) NOT LIKE ?', ['%belum memungkinkan%'])
                            ->whereRaw('LOWER(kategori_pekerjaan) NOT LIKE ?', ['%tidak bekerja%']);
                    })->orWhereRaw('LOWER(kategori_pekerjaan) = ?', ['pekerja']);
                } elseif ($statusKarier === 'wiraswasta') {
                    $w->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%wiraswasta%'])
                        ->orWhereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%wirausaha%']);
                } elseif ($statusKarier === 'melanjutkan') {
                    $w->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%melanjutkan%']);
                } elseif ($statusKarier === 'mencari_kerja') {
                    $w->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%mencari kerja%']);
                } elseif ($statusKarier === 'belum_memungkinkan') {
                    $w->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%belum memungkinkan%'])
                        ->orWhereRaw('LOWER(kategori_pekerjaan) IN (?, ?)', ['tidak bekerja', 'belum bekerja']);
                }
            });
        }

        // Filter Bidang Pekerjaan & Unit / Divisi.
        if ($bidang !== '' && $bidang !== 'all') {
            $query->where('bidang_pekerjaan', $bidang);
        }

        if ($unit !== '' && $unit !== 'all') {
            $query->where('divisi', $unit);
        }

        // Filter Status Kuesioner Pengguna Lulusan (Sudah isi vs Belum isi).
        if ($statusEvaluasi === 'sudah') {
            $query->whereHas('evaluasiAtasan', fn (Builder $eq) => $eq->where('is_submitted', true));
        } elseif ($statusEvaluasi === 'belum') {
            $query->where(function (Builder $q): void {
                $q->whereDoesntHave('evaluasiAtasan')
                    ->orWhereHas('evaluasiAtasan', fn (Builder $eq) => $eq->where('is_submitted', false));
            });
        }

        if ($search !== '') {
            $query->where(function (Builder $searchQuery) use ($search): void {
                $searchQuery
                    ->where('nim', 'like', "%{$search}%")
                    ->orWhereHas('dataAkademik', fn (Builder $academicQuery): Builder => $academicQuery->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('atasan', function (Builder $atasanQuery) use ($search): void {
                        $atasanQuery
                            ->where('nama', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('telepon', 'like', "%{$search}%");
                    })
                    ->orWhereHas('atasan.perusahaan', fn (Builder $companyQuery): Builder => $companyQuery->where('nama_perusahaan', 'like', "%{$search}%"))
                    ->orWhereHas('perusahaan', fn (Builder $companyQuery): Builder => $companyQuery->where('nama_perusahaan', 'like', "%{$search}%"));
            });
        }

        return $query;
    }

    /**
     * Terapkan scope admin prodi atau admin fakultas pada profil alumni.
     *
     * @param  Builder<Biodata>  $query  Kueri profil alumni yang akan dibatasi.
     * @param  User  $user  Pengguna admin pemilik scope.
     */
    private function applyRoleScope(Builder $query, User $user): void
    {
        if ($user->role === 'admin_prodi') {
            abort_if(! $user->kode_prodi, 403, 'Akun Anda belum dikaitkan dengan Program Studi.');
            $query->where('kode_prodi', $user->kode_prodi);
        }

        if ($user->role === 'admin_fakultas') {
            abort_if(! $user->kode_fakultas, 403, 'Akun Anda belum dikaitkan dengan Fakultas.');
            $query->whereHas('prodi', fn (Builder $prodiQuery): Builder => $prodiQuery->where('kode_fakultas', $user->kode_fakultas));
        }
    }

    /**
     * Daftar relasi yang dibutuhkan untuk satu baris relasi alumni-atasan.
     *
     * @return array<int, string> Relasi Eloquent untuk eager loading.
     */
    private function directoryRelations(): array
    {
        return [
            'atasan:id,nama,email,telepon,perusahaan_id',
            'atasan.perusahaan:id,nama_perusahaan,bentuk_perusahaan,skala,jumlah_pegawai',
            'perusahaan:id,nama_perusahaan,bentuk_perusahaan,skala,jumlah_pegawai',
            'dataAkademik:nim,nama,tahun_lulus',
            'prodi:kode_prodi,nama_prodi',
            'propinsi:kode_provinsi,nama_provinsi',
            'kabupaten:kode_kabupaten,nama_kabupaten',
            'evaluasiAtasan.respons.pertanyaan',
            'evaluasiAtasan.respons.opsi',
        ];
    }

    /**
     * Ubah satu profil alumni menjadi payload master Data Atasan lengkap dengan seluruh isi evaluasi.
     *
     * @param  Biodata  $biodata  Profil alumni dengan relasi atasan yang sudah dimuat.
     * @return array<string, mixed> Data satu relasi alumni-atasan.
     */
    private function formatRecord(Biodata $biodata): array
    {
        $company = $biodata->atasan?->perusahaan ?? $biodata->perusahaan;
        $evaluation = $biodata->evaluasiAtasan;

        $profilKarakteristik = [];
        $kinerjaKompetensi = [];
        $kesiapanKerja = null;
        $saranCatatan = null;

        if ($evaluation && $evaluation->is_submitted) {
            foreach ($evaluation->respons as $resp) {
                if (! empty($resp->catatan) && ! $saranCatatan) {
                    $saranCatatan = trim((string) $resp->catatan);
                }

                $p = $resp->pertanyaan;
                if (! $p) {
                    continue;
                }

                $kode = (string) ($p->kode_pertanyaan ?? '');
                $cleanKode = str_starts_with($kode, 'EVA_') ? substr($kode, 4) : $kode;
                $jawaban = trim((string) ($resp->jawaban_teks ?? ''));
                $skor = $resp->opsi?->nilai_skor;

                if (in_array($cleanKode, ['bentuk_perusahaan', 'skala_perusahaan', 'jumlah_pegawai', 'jumlah_alumni_ukdw', 'standar_gaji_pertama'], true)) {
                    $profilKarakteristik[$cleanKode] = [
                        'kode' => $cleanKode,
                        'pertanyaan' => $p->teks_pertanyaan,
                        'jawaban' => $jawaban,
                    ];
                } elseif ($cleanKode === 'tingkat_kesiapan_kerja') {
                    $kesiapanKerja = [
                        'pertanyaan' => $p->teks_pertanyaan,
                        'jawaban' => $jawaban,
                    ];
                } elseif ($p->tipe === 'likert_5') {
                    $kinerjaKompetensi[] = [
                        'kode' => $cleanKode,
                        'pertanyaan' => $p->teks_pertanyaan,
                        'jawaban' => $jawaban,
                        'skor' => $skor,
                    ];
                }
            }
        }

        return [
            'id' => $biodata->id,
            'alumni' => [
                'id' => $biodata->id,
                'nim' => $biodata->nim,
                'nama' => $biodata->dataAkademik?->nama ?? $biodata->nama ?? $biodata->nim,
                'prodi' => $biodata->prodi?->nama_prodi,
                'tahun_lulus' => $biodata->dataAkademik?->tahun_lulus,
                'domisili' => $biodata->kabupaten
                    ? "{$biodata->kabupaten->nama_kabupaten}, {$biodata->propinsi?->nama_provinsi}"
                    : ($biodata->propinsi?->nama_provinsi ?? (($company?->jenis_lokasi === 'Luar Negeri' || ($company?->kode_negara && $company?->kode_negara !== 'ID')) ? 'Luar Negeri' : null)),
                'kode_provinsi' => $biodata->kode_provinsi,
                'status_karier' => $biodata->kategori_pekerjaan ?: ($biodata->status_karier ?: null),
                'bidang_pekerjaan' => $biodata->bidang_pekerjaan ?: null,
                'divisi' => $biodata->divisi ?: null,
                'posisi' => $biodata->posisi_jabatan ?: ($biodata->posisi_wiraswasta ?: null),
            ],
            'atasan' => $biodata->atasan ? [
                'id' => $biodata->atasan->id,
                'perusahaan_id' => $biodata->atasan->perusahaan_id,
                'nama' => $biodata->atasan->nama,
                'email' => $biodata->atasan->email,
                'telepon' => $biodata->atasan->telepon,
            ] : null,
            'perusahaan' => $company ? [
                'id' => $company->id,
                'nama' => $company->nama_perusahaan,
                'bentuk_perusahaan' => $company->bentuk_perusahaan,
                'skala' => $company->skala,
            ] : null,
            'diisi_oleh' => 'Alumni',
            'sumber_data' => 'Profil alumni',
            'evaluasi' => [
                'status' => ! $evaluation
                    ? 'Belum ada evaluasi'
                    : ($evaluation->is_submitted ? 'Selesai' : 'Menunggu'),
                'submitted_at' => $evaluation?->submitted_at?->toIso8601String(),
                'is_submitted' => (bool) ($evaluation?->is_submitted),
                'bentuk_perusahaan' => $profilKarakteristik['bentuk_perusahaan']['jawaban'] ?? $company?->bentuk_perusahaan ?? null,
                'skala_perusahaan' => $profilKarakteristik['skala_perusahaan']['jawaban'] ?? $company?->skala ?? null,
                'jumlah_pegawai' => $profilKarakteristik['jumlah_pegawai']['jawaban'] ?? $company?->jumlah_pegawai ?? null,
                'jumlah_alumni_ukdw' => $profilKarakteristik['jumlah_alumni_ukdw']['jawaban'] ?? null,
                'standar_gaji_pertama' => $profilKarakteristik['standar_gaji_pertama']['jawaban'] ?? null,
                'kesiapan_kerja' => $kesiapanKerja['jawaban'] ?? null,
                'saran' => $saranCatatan,
                'karakteristik' => array_values($profilKarakteristik),
                'kompetensi' => $kinerjaKompetensi,
            ],
        ];
    }

    /**
     * Hitung statistik berdasarkan seluruh relasi yang sesuai scope dan filter.
     *
     * @param  Collection<int, Biodata>  $records  Profil alumni hasil query ringkasan.
     * @return array<string, int> Statistik master Data Atasan.
     */
    private function buildStats(Collection $records): array
    {
        $atasanIds = $records->pluck('atasan_id')->filter()->unique();
        $companyIds = $records
            ->flatMap(fn (Biodata $record): Collection => collect([$record->atasan?->perusahaan_id, $record->perusahaan_id]))
            ->filter()
            ->unique();

        return [
            'total_data_atasan' => $records->count(),
            'alumni_terhubung' => $records->pluck('id')->unique()->count(),
            'atasan_unik' => $atasanIds->count(),
            'perusahaan_terhubung' => $companyIds->count(),
            'evaluasi_selesai' => $records->filter(fn (Biodata $record): bool => (bool) $record->evaluasiAtasan?->is_submitted)->count(),
        ];
    }

    /**
     * Susun opsi dropdown filter secara cascading dari himpunan data hasil filter aktif.
     *
     * @param  Collection<int, Biodata>  $records  Rekaman biodata yang cocok dengan filter aktif.
     * @return array<string, mixed> Opsi dropdown Negara, Provinsi, Kabupaten, Head Office, Skala, Bidang, dan Unit.
     */
    private function buildCascadingFilterOptions(Collection $records): array
    {
        $companies = collect();
        $countryCodes = collect();
        $provinces = collect();
        $kabupatens = collect();
        $headOfficeProvinces = collect();
        $headOfficeKabupatens = collect();
        $years = collect();
        $skalas = collect();
        $jenisPerusahaans = collect();
        $statusKariers = collect();
        $bidangs = collect();
        $units = collect();

        foreach ($records as $record) {
            $company = $record->atasan?->perusahaan ?? $record->perusahaan;
            if ($company) {
                $companies->put($company->id, [
                    'id' => $company->id,
                    'nama_perusahaan' => $company->nama_perusahaan,
                    'alamat' => $company->alamat,
                    'skala' => $company->skala,
                ]);

                if ($company->jenis_lokasi === 'Luar Negeri' || ($company->kode_negara && $company->kode_negara !== 'ID')) {
                    if ($company->kode_negara) {
                        $countryCodes->push(strtoupper((string) $company->kode_negara));
                    }
                } else {
                    $countryCodes->push('ID');
                }

                if ($company->propinsi) {
                    $headOfficeProvinces->put($company->propinsi->kode_provinsi, [
                        'kode_provinsi' => $company->propinsi->kode_provinsi,
                        'nama_provinsi' => $company->propinsi->nama_provinsi,
                    ]);
                }

                if ($company->kabupaten) {
                    $headOfficeKabupatens->put($company->kabupaten->kode_kabupaten, [
                        'kode_kabupaten' => $company->kabupaten->kode_kabupaten,
                        'kode_provinsi' => $company->kabupaten->kode_provinsi,
                        'nama_kabupaten' => $company->kabupaten->nama_kabupaten,
                    ]);
                }

                if ($company->skala) {
                    $skalas->push($company->skala);
                }

                if (filled($company->jenis_perusahaan)) {
                    $jenisPerusahaans->push(trim((string) $company->jenis_perusahaan));
                }
            }

            if ($record->dataAkademik?->tahun_lulus) {
                $years->push((string) $record->dataAkademik->tahun_lulus);
            }

            $kat = strtolower(trim((string) ($record->kategori_pekerjaan ?? '')));
            if ($kat !== '') {
                if ((str_contains($kat, 'bekerja') && ! str_contains($kat, 'belum memungkinkan') && ! str_contains($kat, 'tidak bekerja')) || $kat === 'pekerja') {
                    $statusKariers->put('bekerja', ['value' => 'bekerja', 'label' => 'Bekerja']);
                } elseif (str_contains($kat, 'wiraswasta') || str_contains($kat, 'wirausaha')) {
                    $statusKariers->put('wiraswasta', ['value' => 'wiraswasta', 'label' => 'Wiraswasta']);
                } elseif (str_contains($kat, 'melanjutkan')) {
                    $statusKariers->put('melanjutkan', ['value' => 'melanjutkan', 'label' => 'Melanjutkan Pendidikan']);
                } elseif (str_contains($kat, 'mencari kerja')) {
                    $statusKariers->put('mencari_kerja', ['value' => 'mencari_kerja', 'label' => 'Sedang Mencari Kerja']);
                } elseif (str_contains($kat, 'belum memungkinkan') || in_array($kat, ['tidak bekerja', 'belum bekerja'], true)) {
                    $statusKariers->put('belum_memungkinkan', ['value' => 'belum_memungkinkan', 'label' => 'Belum Memungkinkan Bekerja']);
                }
            }

            if ($record->propinsi) {
                $provinces->put($record->propinsi->kode_provinsi, [
                    'kode_provinsi' => $record->propinsi->kode_provinsi,
                    'nama_provinsi' => $record->propinsi->nama_provinsi,
                ]);
            }

            if ($record->kabupaten) {
                $kabupatens->put($record->kabupaten->kode_kabupaten, [
                    'kode_kabupaten' => $record->kabupaten->kode_kabupaten,
                    'kode_provinsi' => $record->kabupaten->kode_provinsi,
                    'nama_kabupaten' => $record->kabupaten->nama_kabupaten,
                ]);
            }

            if (filled($record->bidang_pekerjaan)) {
                $bidangs->push(trim((string) $record->bidang_pekerjaan));
            }

            if (filled($record->divisi)) {
                $units->push(trim((string) $record->divisi));
            }
        }

        $uniqueCountryCodes = $countryCodes->unique()->values();
        $refNegaraMap = RefNegara::query()
            ->whereIn('kode_negara', $uniqueCountryCodes->filter(fn (string $code): bool => $code !== 'ID')->all())
            ->pluck('nama_negara', 'kode_negara');

        $negaraOptions = $uniqueCountryCodes->map(function (string $code) use ($refNegaraMap): array {
            return [
                'kode_negara' => $code,
                'nama_negara' => $code === 'ID' ? 'Indonesia' : ($refNegaraMap->get($code) ?? $code),
            ];
        })->sortBy('nama_negara')->values()->all();

        return [
            'perusahaan' => $companies->sortBy('nama_perusahaan', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'tahun' => $years->unique()->sortDesc()->values()->all(),
            'negara' => $negaraOptions,
            'provinsi' => $provinces->sortBy('nama_provinsi')->values()->all(),
            'kabupaten' => $kabupatens->sortBy('nama_kabupaten')->values()->all(),
            'head_office_provinsi' => $headOfficeProvinces->sortBy('nama_provinsi')->values()->all(),
            'head_office_kabupaten' => $headOfficeKabupatens->sortBy('nama_kabupaten')->values()->all(),
            'skala' => $skalas->unique()->sort()->values()->all(),
            'jenis_perusahaan' => $jenisPerusahaans->unique()->sort()->values()->all(),
            'status_karier' => $statusKariers->values()->all(),
            'bidang' => $bidangs->unique()->sort()->values()->all(),
            'unit' => $units->unique()->sort()->values()->all(),
        ];
    }
}
