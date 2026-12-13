<?php

namespace App\Services\Alumni;

use App\Models\EvaluasiAtasan;
use App\Models\LinkedinSyncResult;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * AlumniDirectoryQueryService
 *
 * Layanan terpusat (Single Source of Truth) untuk membaca, memfilter, dan mengagregasi
 * data direktori alumni beserta status audit tracer study dan sinkronisasi LinkedIn.
 *
 * Digunakan oleh seluruh peran:
 * - Super Administrator (SuperAdmin\KelolaAlumni\DaftarAlumniSuperAdminController)
 * - Admin Fakultas (AdminFakultas\KelolaAlumni\DaftarAlumniFakultasController)
 * - Admin Program Studi (AdminProdi\KelolaAlumni\DaftarAlumniProdiController)
 * - Biro 3 Kemahasiswaan & Alumni (AdminBiroTiga\KelolaAlumni\DaftarAlumniController)
 *
 * Arsitektur: Zero-Cross Boundary & DRY (Don't Repeat Yourself).
 */
class AlumniDirectoryQueryService
{
    /**
     * Ambil data direktori alumni lengkap beserta statistik ringkasan, opsi filter cascading, dan paginasi.
     *
     * Sumber data utama:
     * - Database View `v_alumni_audit_rekap` (gabungan `biodata`, `data_akademik`, `ref_prodi`, `fakultas`,
     *   `perusahaan`, `atasan`, `propinsi`, `kabupaten`, `ref_negara`, dan status kelengkapan kuesioner).
     * - Tabel `linkedin_sync_results` (status sinkronisasi & preview profil LinkedIn terakhir).
     * - Tabel `evaluasi_atasan` (status pengisian kuesioner pengguna lulusan).
     *
     * @param  Request  $request  HTTP Request berisi query string filter dari `AlumniDirectoryShared.vue` (`applyFilters`).
     * @param  array<string, mixed>  $options  Opsi pembatasan scope (`prodi_id`, `fakultas_id`, atau `prodi_ids`) serta `server_pagination`.
     * @return array<string, mixed> Payload Inertia untuk halaman `AlumniDirectoryShared.vue`:
     *                              - `alumnis`: array baris alumni terformat
     *                              - `pagination`: metadata halaman (`current_page`, `last_page`, `per_page`, `total`)
     *                              - `daftarTahun` / `daftarTarget`: daftar tahun lulus & target tracer
     *                              - `filters`: nilai filter aktif untuk sinkronisasi UI
     *                              - `filterOptions`: opsi dropdown cascading (`wilayah`, `head_office`, `skills`, `bidang`, `unit`)
     *                              - `stats`: angka 5 kartu ringkasan (`total_alumni`, `total_selesai`, `total_belum_selesai`, `persentase_selesai`, `total_linkedin_synced`, `persentase_linkedin`)
     */
    public function getDirectoryData(Request $request, array $options = []): array
    {
        // 1. Ekstraksi parameter filter dari HTTP Request
        $pencarian = $request->input('search');
        $semesterTerpilih = $request->input('semester');
        $statusTerpilih = $request->input('status');
        $statusKarierTerpilih = $request->input('status_karier');
        $targetTerpilih = $request->input('target');
        $linkedinStatusTerpilih = $request->input('linkedin_status', 'all');
        $kodeNegaraTerpilih = $request->input('kode_negara');
        $kodeProvinsiTerpilih = $request->input('kode_provinsi');
        $kodeKabupatenTerpilih = $request->input('kode_kabupaten');
        $kodeProvinsiPerusahaanTerpilih = $request->input('kode_provinsi_perusahaan');
        $kodeKabupatenPerusahaanTerpilih = $request->input('kode_kabupaten_perusahaan');
        $headOfficeTerpilih = $request->input('head_office');
        $jenisPerusahaanTerpilih = $request->input('jenis_perusahaan');
        $skillsTerpilih = $request->input('skills');
        $bidangTerpilih = $request->input('bidang');
        $unitTerpilih = $request->input('unit');

        // Scope prodi / fakultas
        $scopedProdiId = $options['kode_prodi'] ?? null;
        $scopedFakultasId = $options['kode_fakultas'] ?? null;
        $scopedProdiIds = $options['prodi_ids'] ?? null;
        $serverPagination = (bool) ($options['server_pagination'] ?? false);
        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);

        // Prodis terpilih dari filter input (jika tidak discoped ketat oleh peran Prodi)
        $prodiIdTerpilih = $scopedProdiId ?: $request->input('kode_prodi');

        // 2. Ambil metadata tahun dan target langsung dari tabel kanonik data_akademik untuk performa instan
        $profileOptionsQuery = DB::table('data_akademik as da')
            ->select(['da.tahun_lulus', 'da.tahun_akademik_lulus'])
            ->where(function ($q) {
                $q->whereNotNull('da.tahun_lulus')
                    ->orWhereNotNull('da.tahun_akademik_lulus');
            });

        if ($scopedProdiId) {
            $profileOptionsQuery->where('da.kode_prodi', $scopedProdiId);
        } elseif (! empty($scopedProdiIds)) {
            $profileOptionsQuery->whereIn('da.kode_prodi', $scopedProdiIds);
        } elseif ($scopedFakultasId) {
            $profileOptionsQuery->join('ref_prodi as rp', 'rp.kode_prodi', '=', 'da.kode_prodi')
                ->where('rp.kode_fakultas', $scopedFakultasId);
        }

        $profileOptions = $profileOptionsQuery->get();

        $daftarTahun = $profileOptions->pluck('tahun_lulus')
            ->filter()
            ->map(function ($item) {
                if (preg_match('/(\d{4})/', (string) $item, $matches)) {
                    return $matches[1];
                }

                return trim((string) $item);
            })
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        // Tentukan default tahun kelulusan (tahun terbaru yang tersedia)
        $tahunTerbaru = $daftarTahun[0] ?? (string) date('Y');
        $tahunTerpilih = $request->input('tahun');

        if (empty($tahunTerpilih) || $tahunTerpilih === 'all') {
            $tahunTerpilih = $tahunTerbaru;
        }

        $tahunNormalized = preg_match('/(\d{4})/', (string) $tahunTerpilih, $matches) ? $matches[1] : $tahunTerpilih;

        // 3. Bentuk daftar target kelulusan yang relevan dengan tahun terpilih
        $targetFilteredOptions = $profileOptions;
        if ($tahunTerpilih && $tahunTerpilih !== 'all') {
            $targetFilteredOptions = $profileOptions->filter(function ($item) use ($tahunTerpilih, $tahunNormalized) {
                $itemTahun = (string) ($item->tahun_lulus ?? '');

                return $itemTahun === (string) $tahunTerpilih || $itemTahun === (string) $tahunNormalized;
            });
        }

        $daftarTarget = $targetFilteredOptions->pluck('tahun_akademik_lulus')
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        // 4. Kueri opsi filter (head office, skills, bidang, unit/divisi) disaring mengikuti SEMUA filter aktif
        // (tahun, prodi, target, semester, status kuesioner, status F8, LinkedIn, dan wilayah negara/provinsi/kabupaten).
        $baseFilterParams = [
            'pencarian' => $pencarian,
            'tahunTerpilih' => $tahunTerpilih,
            'tahunNormalized' => $tahunNormalized,
            'prodiIdTerpilih' => $scopedProdiId ? null : $prodiIdTerpilih,
            'targetTerpilih' => $targetTerpilih,
            'semesterTerpilih' => $semesterTerpilih,
            'statusTerpilih' => $statusTerpilih,
            'statusKarierTerpilih' => $statusKarierTerpilih,
            'kodeNegaraTerpilih' => $kodeNegaraTerpilih,
            'kodeProvinsiTerpilih' => $kodeProvinsiTerpilih,
            'kodeKabupatenTerpilih' => $kodeKabupatenTerpilih,
            'kodeProvinsiPerusahaanTerpilih' => $kodeProvinsiPerusahaanTerpilih,
            'kodeKabupatenPerusahaanTerpilih' => $kodeKabupatenPerusahaanTerpilih,
            'linkedinStatusTerpilih' => $serverPagination ? $linkedinStatusTerpilih : 'all',
        ];

        $directoryFilterRowsQuery = DB::table('v_alumni_audit_rekap')
            ->select([
                'kode_provinsi',
                'kode_kabupaten',
                'nama_provinsi',
                'nama_kabupaten',
                'perusahaan_id',
                'nama_perusahaan',
                'jenis_perusahaan',
                'bidang_pekerjaan',
                'divisi',
                'skills',
            ]);
        $this->applyScope($directoryFilterRowsQuery, $scopedProdiId, $scopedFakultasId, $scopedProdiIds);
        $this->applyBaseDirectoryFilters($directoryFilterRowsQuery, $baseFilterParams);

        $directoryFilterRows = $directoryFilterRowsQuery->get();
        $optionValues = static fn (string $field): array => $directoryFilterRows
            ->pluck($field)
            ->filter(fn (mixed $value): bool => filled($value))
            ->map(fn (mixed $value): string => trim((string) $value))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $availableHeadOffice = $optionValues('nama_perusahaan');
        $availableJenisPerusahaan = $optionValues('jenis_perusahaan');
        $availableSkills = $directoryFilterRows
            ->flatMap(fn (object $row): array => $this->normalizeSkills($row->skills))
            ->unique()
            ->sort()
            ->values()
            ->all();
        $availableBidang = $optionValues('bidang_pekerjaan');
        $availableUnit = $optionValues('divisi');

        // Otomatis reset parameter filter sekunder jika tidak lagi valid pada kohort tahun/prodi terpilih
        if ($headOfficeTerpilih && $headOfficeTerpilih !== 'all' && ! in_array($headOfficeTerpilih, $availableHeadOffice, true)) {
            $headOfficeTerpilih = null;
        }
        if ($jenisPerusahaanTerpilih && $jenisPerusahaanTerpilih !== 'all' && ! in_array($jenisPerusahaanTerpilih, $availableJenisPerusahaan, true)) {
            $jenisPerusahaanTerpilih = null;
        }
        if ($skillsTerpilih && $skillsTerpilih !== 'all' && ! in_array($skillsTerpilih, $availableSkills, true)) {
            $skillsTerpilih = null;
        }
        if ($bidangTerpilih && $bidangTerpilih !== 'all' && ! in_array($bidangTerpilih, $availableBidang, true)) {
            $bidangTerpilih = null;
        }
        if ($unitTerpilih && $unitTerpilih !== 'all' && ! in_array($unitTerpilih, $availableUnit, true)) {
            $unitTerpilih = null;
        }

        $wilayahNegaraOptions = DB::table('ref_negara')
            ->select(['kode_negara', 'nama_negara'])
            ->orderBy('nama_negara')
            ->get()
            ->map(fn (object $row): array => [
                'value' => (string) $row->kode_negara,
                'label' => (string) $row->nama_negara,
            ])
            ->all();

        $wilayahProvinsiOptions = DB::table('propinsi')
            ->select(['kode_provinsi', 'nama_provinsi'])
            ->orderBy('nama_provinsi')
            ->get()
            ->map(fn (object $row): array => [
                'value' => (string) $row->kode_provinsi,
                'label' => (string) $row->nama_provinsi,
            ])
            ->all();

        // Tambahkan opsi wilayah Luar Negeri untuk alumni yang berdomisili/bekerja di instansi mancanegara
        $wilayahProvinsiOptions[] = [
            'value' => 'LUAR_NEGERI',
            'label' => 'Luar Negeri',
        ];
        $wilayahKabupatenOptions = DB::table('kabupaten')
            ->select(['kode_kabupaten', 'kode_provinsi', 'nama_kabupaten'])
            ->orderBy('nama_kabupaten')
            ->get()
            ->map(fn (object $row): array => [
                'value' => (string) $row->kode_kabupaten,
                'label' => (string) $row->nama_kabupaten,
                'provinsi' => (string) $row->kode_provinsi,
            ])
            ->all();

        // Susun opsi wilayah Head Office (Provinsi & Kabupaten) secara cascading dari perusahaan pada data terfilter.
        $matchedPerusahaanIds = $directoryFilterRows->pluck('perusahaan_id')->filter()->unique()->values()->all();
        $headOfficeProvinsiOptions = [];
        $headOfficeKabupatenOptions = [];
        if ($matchedPerusahaanIds !== []) {
            $headOfficeProvinsiOptions = DB::table('perusahaan as c')
                ->join('propinsi as pr', 'pr.kode_provinsi', '=', 'c.kode_provinsi')
                ->whereIn('c.id', $matchedPerusahaanIds)
                ->whereNotNull('c.kode_provinsi')
                ->select(['pr.kode_provinsi', 'pr.nama_provinsi'])
                ->distinct()
                ->orderBy('pr.nama_provinsi')
                ->get()
                ->map(fn (object $row): array => [
                    'value' => (string) $row->kode_provinsi,
                    'label' => (string) $row->nama_provinsi,
                ])
                ->all();

            $headOfficeKabupatenOptions = DB::table('perusahaan as c')
                ->join('kabupaten as kb', 'kb.kode_kabupaten', '=', 'c.kode_kabupaten')
                ->whereIn('c.id', $matchedPerusahaanIds)
                ->whereNotNull('c.kode_kabupaten')
                ->select(['kb.kode_kabupaten', 'kb.kode_provinsi', 'kb.nama_kabupaten'])
                ->distinct()
                ->orderBy('kb.nama_kabupaten')
                ->get()
                ->map(fn (object $row): array => [
                    'value' => (string) $row->kode_kabupaten,
                    'label' => (string) $row->nama_kabupaten,
                    'provinsi' => (string) $row->kode_provinsi,
                ])
                ->all();
        }

        // 5. Bangun kueri utama dari database view v_alumni_audit_rekap
        $query = DB::table('v_alumni_audit_rekap');
        $this->applyScope($query, $scopedProdiId, $scopedFakultasId, $scopedProdiIds);
        $this->applyBaseDirectoryFilters($query, $baseFilterParams);

        if ($headOfficeTerpilih && $headOfficeTerpilih !== 'all') {
            $query->where('nama_perusahaan', $headOfficeTerpilih);
        }

        if ($jenisPerusahaanTerpilih && $jenisPerusahaanTerpilih !== 'all') {
            $query->where('jenis_perusahaan', $jenisPerusahaanTerpilih);
        }

        if ($skillsTerpilih && $skillsTerpilih !== 'all') {
            $query->where('skills', 'like', '%'.$skillsTerpilih.'%');
        }

        if ($bidangTerpilih && $bidangTerpilih !== 'all') {
            $query->where('bidang_pekerjaan', $bidangTerpilih);
        }

        if ($unitTerpilih && $unitTerpilih !== 'all') {
            $query->where('divisi', $unitTerpilih);
        }

        $pagination = null;
        $totalSemua = 0;
        $totalSelesai = 0;
        $totalBelumSelesai = 0;
        $totalLinkedinSynced = 0;

        if ($serverPagination) {
            $summary = (clone $query)
                ->selectRaw('COUNT(*) AS total_alumni, SUM(CASE WHEN is_complete_univ = 1 THEN 1 ELSE 0 END) AS total_selesai')
                ->first();

            $totalSemua = (int) ($summary->total_alumni ?? 0);
            $totalSelesai = (int) ($summary->total_selesai ?? 0);
            $totalBelumSelesai = $totalSemua - $totalSelesai;

            // Optimasi kueri LinkedIn: Ambil biodata_id dengan sinkronisasi terakhir berstatus approved
            $approvedSyncBiodataIds = DB::table('linkedin_sync_results as l1')
                ->where('l1.status', 'approved')
                ->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('linkedin_sync_results as l2')
                        ->whereColumn('l2.biodata_id', 'l1.biodata_id')
                        ->whereColumn('l2.id', '>', 'l1.id');
                })
                ->pluck('l1.biodata_id')
                ->all();

            if (empty($approvedSyncBiodataIds)) {
                $totalLinkedinSynced = 0;
            } else {
                // Hitung alumni tersinkron LinkedIn dari himpunan query aktif agar rasio selalu 0-100%.
                $totalLinkedinSynced = (int) (clone $query)
                    ->whereIn('biodata_id', $approvedSyncBiodataIds)
                    ->count();
            }

            $requestedPage = max((int) $request->input('page', 1), 1);
            $lastPage = max((int) ceil($totalSemua / $perPage), 1);
            $currentPage = min($requestedPage, $lastPage);

            $semuaAlumni = $query
                ->orderBy('nim', 'asc')
                ->forPage($currentPage, $perPage)
                ->get();
            $pagination = [
                'current_page' => $currentPage,
                'from' => $totalSemua > 0 ? (($currentPage - 1) * $perPage) + 1 : null,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'to' => $totalSemua > 0 ? min($currentPage * $perPage, $totalSemua) : null,
                'total' => $totalSemua,
            ];
        } else {
            $semuaAlumni = $query->orderBy('nim', 'asc')->get();
        }

        // 5. Muat data relasi eksternal (Evaluasi Atasan & Hasil Sinkronisasi LinkedIn)
        $biodataIds = $semuaAlumni->pluck('biodata_id')->filter()->all();

        $evaluasiMap = EvaluasiAtasan::whereIn('biodata_id', $biodataIds)
            ->get()
            ->keyBy('biodata_id');

        $syncMap = LinkedinSyncResult::whereIn('biodata_id', $biodataIds)
            ->with('reviewer:id,name,email')
            ->orderBy('id', 'desc')
            ->get()
            ->groupBy('biodata_id');

        // Ambil akun yang memulai sinkronisasi dari audit log, bukan dari reviewer hasilnya.
        $syncInitiatorMap = DB::table('log_activities as sync_log')
            ->leftJoin('users as sync_user', 'sync_user.id', '=', 'sync_log.user_id')
            ->where('sync_log.action', 'linkedin_sync_apify')
            ->whereIn('sync_log.model_id', $biodataIds)
            ->orderByDesc('sync_log.id')
            ->get([
                'sync_log.model_id',
                'sync_user.name as actor_name',
                'sync_user.username as actor_username',
            ])
            ->unique('model_id')
            ->keyBy('model_id');

        // 6. Mapping data reaktif untuk Frontend
        $alumniList = [];

        foreach ($semuaAlumni as $item) {
            $isComplete = (bool) $item->is_complete_univ;
            if (! $serverPagination) {
                if ($isComplete) {
                    $totalSelesai++;
                } else {
                    $totalBelumSelesai++;
                }
            }

            // Parsing semester kelulusan
            $rawSemesterLulus = $item->tahun_akademik_lulus ?? '-';
            $semesterLabel = 'Gasal';
            if (stripos($rawSemesterLulus, 'genap') !== false) {
                $semesterLabel = 'Genap';
            } elseif (stripos($rawSemesterLulus, 'gasal') !== false) {
                $semesterLabel = 'Gasal';
            }

            // Data evaluasi atasan
            $ev = $evaluasiMap->get($item->biodata_id);
            $evaluasiStatus = 'none';
            if ($ev) {
                $evaluasiStatus = $ev->is_submitted ? 'submitted' : 'pending';
            }

            // Data sinkronisasi LinkedIn
            $syncList = $syncMap->get($item->biodata_id);
            $latestSync = $syncList ? $syncList->first() : null;
            $syncCount = $syncList ? $syncList->count() : 0;
            $currentLinkedinStatus = $latestSync?->status ?? 'belum_sinkron';
            $syncInitiator = $syncInitiatorMap->get($item->biodata_id);
            $syncInitiatorName = $syncInitiator?->actor_name ?: ($syncInitiator?->actor_username ?: null);

            if (! $serverPagination && $currentLinkedinStatus === 'approved') {
                $totalLinkedinSynced++;
            }

            // Filter status LinkedIn di level memori
            if (! $serverPagination && $linkedinStatusTerpilih && $linkedinStatusTerpilih !== 'all') {
                if ($linkedinStatusTerpilih === 'sudah_sinkron' && $currentLinkedinStatus !== 'approved') {
                    continue;
                }
                if ($linkedinStatusTerpilih === 'pending' && $currentLinkedinStatus !== 'pending') {
                    continue;
                }
                if ($linkedinStatusTerpilih === 'belum_sinkron' && $currentLinkedinStatus !== 'belum_sinkron') {
                    continue;
                }
                if ($linkedinStatusTerpilih === 'ditolak' && $currentLinkedinStatus !== 'rejected') {
                    continue;
                }
            }

            // Nama reviewer sinkronisasi
            $reviewerName = null;
            if ($latestSync) {
                if ($latestSync->reviewer) {
                    $reviewerName = $latestSync->reviewer->name;
                } elseif ($latestSync->status === 'approved') {
                    $reviewerName = 'Administrator';
                } elseif ($latestSync->status === 'pending') {
                    $reviewerName = $syncInitiatorName ?: 'Sistem (Scraper)';
                }
            }

            // Format tanggal audit terakhir
            $waktuTerakhir = null;
            if ($latestSync) {
                if ($latestSync->getRawOriginal('reviewed_at')) {
                    $waktuTerakhir = $this->formatStoredTimestamp($latestSync->getRawOriginal('reviewed_at'));
                } elseif ($latestSync->getRawOriginal('scraped_at')) {
                    $waktuTerakhir = $this->formatStoredTimestamp($latestSync->getRawOriginal('scraped_at'));
                } elseif ($latestSync->getRawOriginal('updated_at')) {
                    $waktuTerakhir = $this->formatStoredTimestamp($latestSync->getRawOriginal('updated_at'));
                }
            }

            $alumniList[] = [
                'id' => $item->biodata_id,
                'biodata_id' => $item->biodata_id,
                'nim' => $item->nim,
                'nama' => $item->nama ?? 'Mahasiswa UKDW',
                'foto' => $item->foto ?? null,
                'email' => $item->email_pribadi ?: ($item->email ?: null),
                'nomor_telepon' => $item->nomor_telepon ?: null,
                'linkedin_url' => $item->linkedin_url ?? null,
                'linkedin_username' => $item->linkedin_username ?? null,
                'prodi' => $item->nama_prodi ?? '-',
                'nama_prodi' => $item->nama_prodi ?? '-',
                'kode_prodi' => $item->kode_prodi ?? '',
                'prodi_kode' => $item->kode_prodi ?? '',
                'prodi_id' => $item->kode_prodi,
                'fakultas' => $item->nama_fakultas ?? '-',
                'nama_fakultas' => $item->nama_fakultas ?? '-',
                'kode_fakultas' => $item->kode_fakultas,
                'tahun_akademik_lulus' => $rawSemesterLulus,
                'semester' => $semesterLabel,
                'tahun_lulus' => $item->tahun_lulus ?? '-',
                'ipk' => $item->ipk ?? '-',
                'status_yudisium' => $item->status_yudisium ?? ($item->status_mahasiswa ?? 'Lulus'),
                'perusahaan' => $item->nama_perusahaan ?? '-',
                'nama_perusahaan' => $item->nama_perusahaan ?? '-',
                'domisili' => $this->formatDomicile($item),
                'nama_kabupaten' => $item->nama_kabupaten ?? null,
                'nama_provinsi' => $item->nama_provinsi ?? null,
                'bidang_pekerjaan' => $item->bidang_pekerjaan ?? '-',
                'divisi' => $item->divisi ?? '-',
                'posisi_jabatan' => $item->posisi_jabatan ?? '-',
                'skills' => $item->skills ?? '',
                'skills_list' => $this->normalizeSkills($item->skills),
                'experience' => $item->experience ?? '',
                'kategori_pekerjaan' => $item->kategori_pekerjaan ?? null,
                'posisi_wiraswasta' => $item->posisi_wiraswasta ?? null,
                'pendidikan_tingkat' => $item->pendidikan_tingkat ?? null,
                'perguruan_tinggi' => $item->perguruan_tinggi ?? null,
                'pendidikan_prodi' => $item->pendidikan_prodi ?? null,
                'status_pengisian' => $isComplete ? 'Selesai' : 'Belum Selesai',
                'is_complete' => $isComplete,
                'univ_percentage' => (int) ($item->univ_percentage ?? 0),
                'is_complete_univ' => (bool) ($item->is_complete_univ ?? false),
                'prodi_percentage' => $item->prodi_percentage !== null ? (int) $item->prodi_percentage : null,
                'is_complete_prodi' => $item->is_complete_prodi !== null ? (bool) $item->is_complete_prodi : null,
                'total_prodi_questions' => (int) ($item->total_prodi_questions ?? 0),
                'answered_prodi_questions' => (int) ($item->answered_prodi_questions ?? 0),
                'is_profile_complete' => (bool) ($item->is_profile_complete ?? false),
                'evaluasi_atasan_status' => $evaluasiStatus,
                'linkedin_sync_status' => $currentLinkedinStatus,
                'progress' => [
                    'profile' => [
                        'is_complete' => (bool) $item->is_profile_complete,
                        'percentage' => $item->is_profile_complete ? 100 : 50,
                    ],
                    'questionnaire' => [
                        'is_complete' => (bool) $item->is_complete_univ,
                        'percentage' => (int) $item->univ_percentage,
                        'answered_count' => (int) $item->answered_mandatory_univ,
                        'total_mandatory' => (int) $item->total_mandatory_univ,
                    ],
                    'prodi' => [
                        'is_complete' => (bool) $item->is_complete_prodi,
                        'percentage' => (int) $item->prodi_percentage,
                        'answered_count' => (int) $item->answered_prodi_questions,
                        'total_questions' => (int) $item->total_prodi_questions,
                    ],
                ],
                'kelengkapan' => [
                    'is_complete' => $isComplete,
                    'status' => $isComplete ? 'Selesai' : 'Belum Selesai',
                    'percentage' => (int) $item->univ_percentage,
                    'profile' => [
                        'is_complete' => (bool) $item->is_profile_complete,
                        'percentage' => $item->is_profile_complete ? 100 : 50,
                    ],
                    'questionnaire' => [
                        'is_complete' => (bool) $item->is_complete_univ,
                        'percentage' => (int) $item->univ_percentage,
                        'answered_count' => (int) $item->answered_mandatory_univ,
                        'total_mandatory' => (int) $item->total_mandatory_univ,
                    ],
                    'prodi' => [
                        'is_complete' => (bool) $item->is_complete_prodi,
                        'percentage' => (int) $item->prodi_percentage,
                        'answered_count' => (int) $item->answered_prodi_questions,
                        'total_questions' => (int) $item->total_prodi_questions,
                    ],
                ],
                'evaluasi_atasan' => [
                    'has_evaluasi' => (bool) $ev,
                    'is_submitted' => (bool) ($ev?->is_submitted),
                    'status' => $evaluasiStatus,
                    'status_label' => $ev ? ($ev->is_submitted ? 'Sudah Diisi' : 'Menunggu Respon') : 'Belum Ada Atasan',
                    'submitted_at' => $ev?->submitted_at ? $ev->submitted_at->format('d/m/Y H:i') : null,
                    'token' => $ev?->token,
                ],
                'linkedin_sync' => [
                    'has_sync' => (bool) $latestSync,
                    'sync_count' => $syncCount,
                    'status' => $currentLinkedinStatus,
                    'status_label' => match ($currentLinkedinStatus) {
                        'approved' => 'Sudah Disinkronkan',
                        'pending' => 'Pending Review',
                        'rejected' => 'Ditolak',
                        default => 'Belum Disinkron'
                    },
                    'scraped_at' => $latestSync?->getRawOriginal('scraped_at')
                        ? $this->formatStoredTimestamp($latestSync->getRawOriginal('scraped_at'))
                        : null,
                    'reviewed_at' => $latestSync?->getRawOriginal('reviewed_at')
                        ? $this->formatStoredTimestamp($latestSync->getRawOriginal('reviewed_at'))
                        : null,
                    'waktu_terakhir' => $waktuTerakhir,
                    'initiator_name' => $syncInitiatorName,
                    'reviewer_name' => $reviewerName,
                    'last_job' => $latestSync?->preview['current_job'] ?? null,
                    'last_company' => $latestSync?->preview['current_company'] ?? null,
                    'sync_id' => $latestSync?->id,
                ],
            ];
        }

        // 7. Hitung rasio & kartu statistik
        if (! $serverPagination) {
            $totalSemua = count($semuaAlumni);
        }
        $rasioSelesai = $totalSemua > 0 ? (int) round(($totalSelesai / $totalSemua) * 100) : 0;
        $rasioLinkedin = $totalSemua > 0 ? (int) round(($totalLinkedinSynced / $totalSemua) * 100) : 0;

        return [
            'alumnis' => $alumniList,
            'pagination' => $pagination,
            'daftarTahun' => $daftarTahun,
            'daftarTarget' => $daftarTarget,
            'filters' => [
                'search' => $pencarian ?? '',
                'tahun' => $tahunTerpilih,
                'semester' => $semesterTerpilih,
                'target' => $targetTerpilih ?? 'all',
                'status' => $statusTerpilih,
                'status_karier' => $statusKarierTerpilih ?? 'all',
                'kode_prodi' => $prodiIdTerpilih,
                'linkedin_status' => $linkedinStatusTerpilih,
                'kode_negara' => $kodeNegaraTerpilih ?? 'all',
                'kode_provinsi' => $kodeProvinsiTerpilih ?? 'all',
                'kode_kabupaten' => $kodeKabupatenTerpilih ?? 'all',
                'kode_provinsi_perusahaan' => $kodeProvinsiPerusahaanTerpilih ?? 'all',
                'kode_kabupaten_perusahaan' => $kodeKabupatenPerusahaanTerpilih ?? 'all',
                'head_office' => $headOfficeTerpilih ?? 'all',
                'jenis_perusahaan' => $jenisPerusahaanTerpilih ?? 'all',
                'skills' => $skillsTerpilih ?? 'all',
                'bidang' => $bidangTerpilih ?? 'all',
                'unit' => $unitTerpilih ?? 'all',
            ],
            'filterOptions' => [
                'wilayah' => [
                    'negara' => $wilayahNegaraOptions,
                    'provinsi' => $wilayahProvinsiOptions,
                    'kabupaten' => $wilayahKabupatenOptions,
                    'head_office_provinsi' => $headOfficeProvinsiOptions,
                    'head_office_kabupaten' => $headOfficeKabupatenOptions,
                ],
                'head_office' => $availableHeadOffice,
                'jenis_perusahaan' => $availableJenisPerusahaan,
                'skills' => $availableSkills,
                'bidang' => $availableBidang,
                'unit' => $availableUnit,
            ],
            'stats' => [
                'total_alumni' => $totalSemua,
                'total_selesai' => $totalSelesai,
                'total_belum_selesai' => $totalBelumSelesai,
                'persentase_selesai' => $rasioSelesai,
                'total_linkedin_synced' => $totalLinkedinSynced,
                'persentase_linkedin' => $rasioLinkedin,
            ],
        ];
    }

    /**
     * Memformat timestamp yang tersimpan dalam UTC ke timezone aplikasi.
     *
     * @param  string|null  $timestamp  Nilai timestamp mentah dari database
     * @return string|null Timestamp siap tampil atau null jika nilai kosong
     */
    protected function formatStoredTimestamp(?string $timestamp): ?string
    {
        if (blank($timestamp)) {
            return null;
        }

        return Carbon::parse($timestamp, 'UTC')
            ->setTimezone(config('app.timezone'))
            ->format('d/m/Y H:i');
    }

    /**
     * Membentuk label lokasi domisili alumni dari master wilayah aktif.
     *
     * @param  object  $item  Baris view profil alumni.
     * @return string Label kabupaten/provinsi atau alamat jika master wilayah belum tersedia.
     */
    protected function formatDomicile(object $item): string
    {
        $parts = collect([$item->nama_kabupaten ?? null, $item->nama_provinsi ?? null])
            ->filter(fn (mixed $value): bool => filled($value))
            ->unique()
            ->values();

        return $parts->isNotEmpty()
            ? $parts->implode(', ')
            : ($item->alamat ?? '-');
    }

    /**
     * Menormalisasi skills menjadi token frasa agar UI tidak memotong skill majemuk per kata.
     *
     * @param  string|null  $skills  String skills dari profil atau hasil LinkedIn.
     * @return array<int, string> Daftar skills unik dan siap ditampilkan sebagai chip.
     */
    protected function normalizeSkills(?string $skills): array
    {
        if (blank($skills)) {
            return [];
        }

        return collect(preg_split('/[,;|\n\r•]+/u', $skills) ?: [])
            ->map(fn (string $skill): string => trim($skill))
            ->filter()
            ->unique(fn (string $skill): string => mb_strtolower($skill))
            ->values()
            ->all();
    }

    /**
     * Menerapkan filter dasar direktori alumni (tahun, prodi, target, semester, pencarian,
     * status kuesioner, status F8, status LinkedIn, serta wilayah negara/provinsi/kabupaten).
     * Dipakai bersama oleh kueri tabel utama dan kueri pembentuk opsi cascading dropdown.
     *
     * @param  Builder  $query  Query builder target
     * @param  array<string, mixed>  $params  Parameter filter aktif
     */
    protected function applyBaseDirectoryFilters(Builder $query, array $params): void
    {
        $prodiIdTerpilih = $params['prodiIdTerpilih'] ?? null;
        $targetTerpilih = $params['targetTerpilih'] ?? null;
        $pencarian = $params['pencarian'] ?? null;
        $tahunTerpilih = $params['tahunTerpilih'] ?? null;
        $tahunNormalized = $params['tahunNormalized'] ?? null;
        $semesterTerpilih = $params['semesterTerpilih'] ?? null;
        $kodeNegaraTerpilih = $params['kodeNegaraTerpilih'] ?? null;
        $kodeProvinsiTerpilih = $params['kodeProvinsiTerpilih'] ?? null;
        $kodeKabupatenTerpilih = $params['kodeKabupatenTerpilih'] ?? null;
        $kodeProvinsiPerusahaanTerpilih = $params['kodeProvinsiPerusahaanTerpilih'] ?? null;
        $kodeKabupatenPerusahaanTerpilih = $params['kodeKabupatenPerusahaanTerpilih'] ?? null;
        $statusTerpilih = $params['statusTerpilih'] ?? null;
        $statusKarierTerpilih = $params['statusKarierTerpilih'] ?? null;
        $linkedinStatusTerpilih = $params['linkedinStatusTerpilih'] ?? 'all';

        // Filter Program Studi (hanya berlaku jika bukan scoped prodi tunggal)
        if ($prodiIdTerpilih && $prodiIdTerpilih !== 'all') {
            $query->where('kode_prodi', $prodiIdTerpilih);
        }

        // Filter Target Kelulusan (Semester + Tahun Lulus)
        if ($targetTerpilih && $targetTerpilih !== 'all') {
            $query->where('tahun_akademik_lulus', $targetTerpilih);
        }

        // Filter Pencarian Universal (NIM, Nama, Email)
        if ($pencarian) {
            $query->where(function ($w) use ($pencarian) {
                $w->where('nim', 'like', "%{$pencarian}%")
                    ->orWhere('nama', 'like', "%{$pencarian}%")
                    ->orWhere('email', 'like', "%{$pencarian}%");
            });
        }

        // Filter Tahun Kelulusan
        if ($tahunTerpilih && $tahunTerpilih !== 'all') {
            $query->where(function ($q) use ($tahunTerpilih, $tahunNormalized) {
                $q->where('tahun_lulus', $tahunNormalized)
                    ->orWhere('tahun_lulus', $tahunTerpilih);
            });
        }

        // Filter Semester Kelulusan (Gasal / Genap)
        if ($semesterTerpilih && $semesterTerpilih !== 'all') {
            $query->where('tahun_akademik_lulus', 'like', "%{$semesterTerpilih}%");
        }

        // Filter Wilayah: Negara
        if ($kodeNegaraTerpilih && $kodeNegaraTerpilih !== 'all') {
            if ($kodeNegaraTerpilih === 'Luar Negeri' || $kodeNegaraTerpilih === 'LUAR_NEGERI') {
                $query->where(function ($w): void {
                    $w->where('jenis_lokasi_perusahaan', 'Luar Negeri')
                        ->orWhere(function ($sub): void {
                            $sub->whereNotNull('kode_negara_perusahaan')
                                ->where('kode_negara_perusahaan', '!=', 'ID');
                        });
                });
            } elseif ($kodeNegaraTerpilih === 'ID') {
                $query->where(function ($w): void {
                    $w->where('jenis_lokasi_perusahaan', 'Dalam Negeri')
                        ->orWhere('kode_negara_perusahaan', 'ID')
                        ->orWhereNull('kode_negara_perusahaan');
                });
            } else {
                $query->where('kode_negara_perusahaan', $kodeNegaraTerpilih);
            }
        }

        // Filter Wilayah: Provinsi / Luar Negeri
        if ($kodeProvinsiTerpilih === 'LUAR_NEGERI' || $kodeProvinsiTerpilih === 'Luar Negeri') {
            $query->where(function ($w): void {
                $w->where('jenis_lokasi_perusahaan', 'Luar Negeri')
                    ->orWhere(function ($sub): void {
                        $sub->whereNotNull('kode_negara_perusahaan')
                            ->where('kode_negara_perusahaan', '!=', 'ID');
                    });
            });
        } elseif ($kodeProvinsiTerpilih && $kodeProvinsiTerpilih !== 'all') {
            $query->where('kode_provinsi', $kodeProvinsiTerpilih);
        }

        // Filter Wilayah Alumni: Kabupaten / Kota (domisili/lokasi saat ini di `biodata`)
        if ($kodeKabupatenTerpilih && $kodeKabupatenTerpilih !== 'all') {
            $query->where('kode_kabupaten', $kodeKabupatenTerpilih);
        }

        // Filter Wilayah Head Office (Perusahaan): Provinsi & Kabupaten/Kota kantor pusat di tabel `perusahaan`
        if ($kodeProvinsiPerusahaanTerpilih && $kodeProvinsiPerusahaanTerpilih !== 'all') {
            $query->whereIn('perusahaan_id', function ($sub) use ($kodeProvinsiPerusahaanTerpilih): void {
                $sub->select('id')
                    ->from('perusahaan')
                    ->where('kode_provinsi', $kodeProvinsiPerusahaanTerpilih);
            });
        }

        if ($kodeKabupatenPerusahaanTerpilih && $kodeKabupatenPerusahaanTerpilih !== 'all') {
            $query->whereIn('perusahaan_id', function ($sub) use ($kodeKabupatenPerusahaanTerpilih): void {
                $sub->select('id')
                    ->from('perusahaan')
                    ->where('kode_kabupaten', $kodeKabupatenPerusahaanTerpilih);
            });
        }

        // Filter Status Kelengkapan Kuesioner (Selesai vs Belum Selesai berdasarkan kuesioner universitas)
        if ($statusTerpilih === 'selesai') {
            $query->where('is_complete_univ', 1);
        } elseif ($statusTerpilih === 'belum_selesai') {
            $query->where('is_complete_univ', 0);
        }

        // Filter Status Karier / F8 (Bekerja, Wiraswasta, Melanjutkan Pendidikan, Mencari Kerja, Belum Memungkinkan)
        if ($statusKarierTerpilih && $statusKarierTerpilih !== 'all') {
            $query->where(function ($w) use ($statusKarierTerpilih): void {
                if ($statusKarierTerpilih === 'bekerja') {
                    $w->where(function ($sub): void {
                        $sub->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%bekerja%'])
                            ->whereRaw('LOWER(kategori_pekerjaan) NOT LIKE ?', ['%belum memungkinkan%'])
                            ->whereRaw('LOWER(kategori_pekerjaan) NOT LIKE ?', ['%tidak bekerja%']);
                    })->orWhereRaw('LOWER(kategori_pekerjaan) = ?', ['pekerja']);
                } elseif ($statusKarierTerpilih === 'wiraswasta') {
                    $w->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%wiraswasta%'])
                        ->orWhereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%wirausaha%']);
                } elseif ($statusKarierTerpilih === 'melanjutkan') {
                    $w->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%melanjutkan%']);
                } elseif ($statusKarierTerpilih === 'mencari_kerja') {
                    $w->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%mencari kerja%']);
                } elseif ($statusKarierTerpilih === 'belum_memungkinkan') {
                    $w->whereRaw('LOWER(kategori_pekerjaan) LIKE ?', ['%belum memungkinkan%'])
                        ->orWhereRaw('LOWER(kategori_pekerjaan) IN (?, ?)', ['tidak bekerja', 'belum bekerja']);
                }
            });
        }

        // Filter Status Sinkronisasi LinkedIn
        $this->applyLinkedinStatusFilter($query, (string) $linkedinStatusTerpilih);
    }

    /**
     * Terapkan filter status LinkedIn pada query utama sebelum pagination server.
     *
     * @param  Builder  $query  Query direktori alumni yang sedang dibangun
     * @param  string  $status  Kode status LinkedIn dari filter pengguna
     */
    protected function applyLinkedinStatusFilter(Builder $query, string $status): void
    {
        if ($status === '' || $status === 'all') {
            return;
        }

        $latestSyncIds = DB::table('linkedin_sync_results as latest_sync')
            ->selectRaw('MAX(latest_sync.id)')
            ->groupBy('latest_sync.biodata_id');

        if ($status === 'belum_sinkron') {
            $query->whereNotIn(
                'biodata_id',
                DB::table('linkedin_sync_results')
                    ->select('biodata_id')
                    ->whereIn('id', $latestSyncIds),
            );

            return;
        }

        $statusMap = [
            'sudah_sinkron' => 'approved',
            'pending' => 'pending',
            'ditolak' => 'rejected',
        ];

        if (isset($statusMap[$status])) {
            $query->whereIn(
                'biodata_id',
                DB::table('linkedin_sync_results')
                    ->select('biodata_id')
                    ->whereIn('id', $latestSyncIds)
                    ->where('status', $statusMap[$status]),
            );
        }
    }

    /**
     * Terapkan pembatasan hak akses / scope program studi atau fakultas pada kueri.
     *
     * @param  Builder  $query
     * @param  int|string|null  $prodiId
     * @param  int|string|null  $fakultasId
     * @param  array<int|string>|null  $prodiIds
     */
    protected function applyScope($query, $prodiId = null, $fakultasId = null, ?array $prodiIds = null): void
    {
        if ($prodiId) {
            $query->where('kode_prodi', $prodiId);
        } elseif (! empty($prodiIds)) {
            $query->whereIn('kode_prodi', $prodiIds);
        } elseif ($fakultasId) {
            $query->where('kode_fakultas', $fakultasId);
        }
    }
}
