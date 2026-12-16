<?php

namespace App\Services\Analytics;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung indikator IKU S1 dari read-model database.
 *
 * View hanya menormalisasi sumber data lulusan. Formula AEE dan bobot lulusan tetap
 * berada di service agar aturan bisnis dapat diuji tanpa menaruh logika pada
 * Vue atau query agregasi yang sulit diaudit.
 */
class IkuS1AnalyticsService
{
    private const DEFAULT_AEE_IDEAL_S1 = 100.0;

    private const VALID_CAREER_CATEGORIES = [
        'Karyawan',
        'Founder / Co-Founder',
        'Freelancer',
        'Melanjutkan Pendidikan',
    ];

    /**
     * Kategori yang boleh ditampilkan pada grafik, termasuk usaha yang belum
     * mempunyai role terstruktur sehingga tidak boleh diberi bobot otomatis.
     */
    public const DISPLAY_CAREER_CATEGORIES = [
        'Karyawan',
        'Founder / Co-Founder',
        'Freelancer',
        'Wirausaha Lainnya',
        'Melanjutkan Pendidikan',
        'Tidak memenuhi klasifikasi',
    ];

    /**
     * Menentukan apakah kunci grafik ditangani service IKU S1.
     *
     * @param  string  $chartKey  Kunci grafik dari route analitik.
     * @return bool True jika indikator termasuk paket IKU S1.
     */
    public function supports(string $chartKey): bool
    {
        return in_array($chartKey, ['iku_s1_aee', 'iku_s1_ump_weighted', 'iku_s1_outcomes'], true);
    }

    /**
     * Membuat payload Angka Efisiensi Edukasi perguruan tinggi untuk S1.
     *
     * Hanya mahasiswa dengan status akademik Lulus yang masuk populasi. Status
     * aktif, AR, AK, Drop Out, Pindah, dan Cuti tidak ikut dalam denominator.
     *
     * @param  string|null  $selectedYear  Filter tahun kelulusan atau 'ALL'.
     * @param  string|null  $prodiId  Filter kode program studi opsional.
     * @param  string|null  $selectedAngkatan  Filter tahun angkatan masuk atau 'ALL'.
     * @return array<string, mixed> Payload chart, tabel, ringkasan, dan metodologi.
     */
    public function buildAeeChart(?string $selectedYear = null, ?string $prodiId = null, ?string $selectedAngkatan = null): array
    {
        // Sumber SQL view: `v_iku_s1_aee` (migration `create_v_iku_s1_aee_view.php`), disaring `status_mahasiswa = 'Lulus'`
        // dan wajib terdaftar di `biodata` (`whereExists` pada `biodata.nim`) agar populasinya selaras dengan Response Rate & Direktori Alumni.
        // Cara ubah rumus/batas masa studi: cek `config('iku.s1.aee_ideal')` dan definisi kolom `is_lulus_tepat_waktu` pada view `v_iku_s1_aee`.
        $query = DB::table('v_iku_s1_aee')
            ->where('status_mahasiswa', 'Lulus')
            ->whereExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('biodata')
                    ->whereColumn('biodata.nim', 'v_iku_s1_aee.nim');
            });
        $this->applyFilters($query, $selectedYear, $prodiId, null, $selectedAngkatan); // Terapkan filter tahun lulus, prodi, dan angkatan.
        $records = $query->orderBy('nama_prodi')->orderBy('nim')->get();

        // Kelompokkan lulusan per program studi untuk menghitung realisasi & capaian AEE masing-masing prodi.
        $series = $records->groupBy('kode_prodi')->map(function (Collection $rows): array {
            $first = $rows->first();
            $population = $rows->count(); // Total lulusan S1 di prodi ini.
            $excluded = $rows->where('is_excluded', 1)->count(); // Lulusan yang dikecualikan dari denominator.
            $eligibleRows = $rows->where('is_excluded', 0); // Baris lulusan yang masuk denominator AEE.
            $eligible = $eligibleRows->count(); // Jumlah denominator (pembagi) AEE.
            $onTime = $eligibleRows->where('is_lulus_tepat_waktu', 1)->count(); // Lulusan tepat waktu (<= 4 tahun).
            $late = $eligibleRows
                ->where('status_mahasiswa', 'Lulus')
                ->where('is_lulus_tepat_waktu', 0)
                ->count(); // Lulusan lewat masa studi (> 4 tahun).
            $unidentified = $eligible - $onTime - $late;
            $aeeIdeal = (float) config('iku.s1.aee_ideal', self::DEFAULT_AEE_IDEAL_S1); // Target ideal AEE S1 (default 100%).
            $realization = $this->percentage($onTime, $eligible); // Rumus: (tepat waktu / denominator) * 100%.
            $achievement = $eligible > 0
                ? round(($realization / $aeeIdeal) * 100, 2) // Normalisasi capaian terhadap target ideal AEE.
                : 0.0;
            $status = $this->aeeStatus($realization); // Tentukan warna status (Hijau/Kuning/Merah).

            return [
                'kode_prodi' => $first->kode_prodi,
                'label' => $first->nama_prodi,
                'nama_prodi' => $first->nama_prodi,
                'jenjang' => $first->jenjang,
                'population' => $population,
                'excluded' => $excluded,
                'eligible' => $eligible,
                'on_time' => $onTime,
                'late' => $late,
                'unidentified' => $unidentified,
                'aee_realization' => $realization,
                'aee_ideal' => $aeeIdeal,
                'achievement' => $achievement,
                'status_key' => $status['key'],
                'status_label' => $status['label'],
                'status_color' => $status['color'],
                'count_label' => $onTime.'/'.$eligible,
            ];
        })->sortByDesc('achievement')->values(); // Urutkan prodi dari capaian AEE tertinggi.

        // Hitung ringkasan AEE agregat seluruh prodi yang lolos filter.
        $eligibleRows = $records->where('is_excluded', 0);
        $eligible = $eligibleRows->count();
        $onTime = $eligibleRows->where('is_lulus_tepat_waktu', 1)->count(); // Total lulusan tepat waktu (masa studi <= 4 tahun).
        $late = $eligibleRows
            ->where('status_mahasiswa', 'Lulus')
            ->where('is_lulus_tepat_waktu', 0)
            ->count();
        $unidentified = $eligible - $onTime - $late;
        $aeeRealization = $this->percentage($onTime, $eligible); // Realisasi agregat: (total tepat waktu / total denominator) * 100%.
        $programAchievements = $series->where('eligible', '>', 0)->pluck('achievement'); // Ambil capaian tiap prodi yang memiliki denominator > 0 untuk rata-rata AEE PT.
        $topProgram = $series->first();
        $overallAeeIdeal = (float) config('iku.s1.aee_ideal', self::DEFAULT_AEE_IDEAL_S1);

        return [
            'key' => 'iku_s1_aee',
            'type' => 'iku_s1_aee',
            'title' => 'Angka Efisiensi Edukasi S1',
            'subtitle' => 'Mahasiswa S1 yang lulus tepat waktu dibandingkan populasi masuk per program studi.',
            'summary' => [
                'population' => $records->count(),
                'excluded_count' => $records->where('is_excluded', 1)->count(),
                'eligible_count' => $eligible,
                'on_time_count' => $onTime,
                'late_count' => $late,
                'unidentified_count' => $unidentified,
                'aee_realization' => $aeeRealization,
                'aee_ideal' => $overallAeeIdeal,
                'aee_pt' => $programAchievements->isNotEmpty() ? round($programAchievements->avg(), 2) : 0.0,
                'program_count' => $series->count(),
                'top_program_id' => $topProgram['kode_prodi'] ?? null,
                'top_program_label' => $topProgram['nama_prodi'] ?? null,
                'top_program_aee' => $topProgram['aee_realization'] ?? null,
                'status_target' => (float) config('iku.s1.aee_status_target', 60.0),
                'status_legend' => [
                    ['key' => 'green', 'label' => 'Hijau: ≥ target', 'color' => '#0D542B'],
                    ['key' => 'yellow', 'label' => 'Kuning: 75%–<100% target', 'color' => '#D97706'],
                    ['key' => 'red', 'label' => 'Merah: <75% target', 'color' => '#DC2626'],
                ],
            ],
            'series' => $series->all(),
            'records' => $records->map(fn (object $row): array => [
                'academic_id' => (int) $row->academic_id,
                'nim' => $row->nim,
                'nama' => $row->nama,
                'kode_prodi' => $row->kode_prodi,
                'nama_prodi' => $row->nama_prodi,
                'angkatan_masuk' => $row->angkatan_masuk,
                'tahun_akademik_masuk' => $row->tahun_akademik_masuk,
                'status_mahasiswa' => $row->status_mahasiswa,
                'is_excluded' => (bool) $row->is_excluded,
                'is_lulus_tepat_waktu' => (bool) $row->is_lulus_tepat_waktu,
            ])->values()->all(),
            'methodology' => [
                'formula' => 'AEE = lulusan tepat waktu / seluruh lulusan S1 dengan status akademik Lulus × 100%. Lulusan tepat waktu jika tahun lulus - angkatan masuk ≤ 4 tahun. Target 100% (persentase lulusan tepat waktu), sehingga capaian = realisasi dan tidak melebihi 100%. AEE PT = rata-rata capaian AEE setiap program pendidikan.',
                'denominator' => 'Lulusan S1 dengan status akademik Lulus; status aktif, AR, AK, Drop Out, Pindah, dan Cuti tidak masuk populasi.',
                'source' => 'v_iku_s1_aee dan data_akademik.prodi_id',
            ],
        ];
    }

    /**
     * Membuat payload persentase lulusan S1 yang bekerja, berwirausaha, atau studi lanjut.
     *
     * @param  int|null  $umpYear  Tahun UMP yang dipakai sebagai ambang gaji.
     * @param  string|null  $selectedYear  Filter tahun kelulusan atau 'ALL'.
     * @param  string|null  $prodiId  Filter kode program studi opsional.
     * @param  string|null  $selectedAngkatan  Filter tahun angkatan masuk atau 'ALL'.
     * @return array<string, mixed> Payload chart bobot karier dan rincian responden.
     */
    public function buildOutcomeChart(?int $umpYear = null, ?string $selectedYear = null, ?string $prodiId = null, ?string $selectedAngkatan = null): array
    {
        // Klasifikasikan seluruh lulusan S1 sekaligus dengan prinsip single counting (satu alumni satu kategori utama).
        $classified = $this->classifiedOutcomes($umpYear, $selectedYear, $prodiId, $selectedAngkatan);
        // Penyebut t mencakup seluruh responden bekerja, berwirausaha, atau studi lanjut (single counting),
        // termasuk yang bobotnya 0; baris berbobot 0 tetap masuk t tetapi tidak menambah pembilang.
        $valid = $classified->whereIn('career_category', self::VALID_CAREER_CATEGORIES);
        $weightedRespondentCount = $valid->filter(fn (array $row): bool => $row['weight'] > 0)->count(); // Jumlah alumni yang mendapat bobot > 0.
        $weightedScore = round($valid->sum('weight'), 4); // Total poin pembilang Σ(n_i * k_i).
        $score = min($this->percentage($weightedScore, $valid->count()), 100.0); // Rumus IKU = (Σ bobot / t) * 100%, dibatasi maksimal 100%.

        // Hitung kontribusi per kategori karier sesuai urutan baku DISPLAY_CAREER_CATEGORIES.
        $series = collect(self::DISPLAY_CAREER_CATEGORIES)
            ->map(function (string $label) use ($classified, $valid): ?array {
                $categoryRows = $classified->where('career_category', $label);
                if ($categoryRows->isEmpty()) {
                    return null;
                }

                $validRows = $categoryRows->filter(fn (array $row): bool => $row['weight'] > 0);
                $weightedScore = round($validRows->sum('weight'), 4);
                $percentage = $this->percentage($weightedScore, $valid->count()); // Kontribusi kategori terhadap total t.
                $status = $this->outcomeContributionStatus($percentage, $validRows->count()); // Tentukan warna status (Hijau/Kuning/Merah/Abu-abu).

                return [
                    'label' => $label,
                    'count' => $categoryRows->count(),
                    'valid_count' => $validRows->count(),
                    'weighted_score' => $weightedScore,
                    'percentage' => $percentage,
                    'percentage_denominator' => 'valid_respondents',
                    'percentage_denominator_count' => $valid->count(),
                    'status_key' => $status['key'],
                    'status_label' => $status['label'],
                    'status_color' => $status['color'],
                ];
            })->filter()->values()->all();

        return [
            'key' => 'iku_s1_outcomes',
            'type' => 'iku_s1_outcomes',
            'title' => 'Lulusan S1 bekerja, berwirausaha, atau studi lanjut',
            'subtitle' => 'Persentase berbobot berdasarkan masa tunggu, 1,2× UMP, posisi usaha, dan studi lanjut maksimal satu tahun.',
            'summary' => [
                'population' => $classified->count(),
                'valid_respondents' => $valid->count(),
                'weighted_respondents' => $weightedRespondentCount,
                'weighted_score' => $weightedScore,
                'percentage' => $score,
                'ump_year' => $this->resolveUmpYear($umpYear),
                'percentage_denominator' => 'valid_respondents',
                'percentage_denominator_count' => $valid->count(),
                'status_legend' => [
                    ['key' => 'met', 'label' => 'Hijau: ≥ 50%', 'color' => '#0D542B'],
                    ['key' => 'warning', 'label' => 'Kuning: 30%–<50%', 'color' => '#D97706'],
                    ['key' => 'danger', 'label' => 'Merah: <30%', 'color' => '#DC2626'],
                    ['key' => 'unavailable', 'label' => 'Abu-abu: tidak berbobot', 'color' => '#CBD5E1'],
                ],
            ],
            'series' => $series,
            'records' => $classified->values()->all(),
            'methodology' => [
                'formula' => 'IKU = Σ(nᵢ × kᵢ) / t × 100%. t adalah responden lulusan S1 dengan status bekerja, berwirausaha, atau melanjutkan studi.',
                'denominator' => 'Seluruh lulusan S1 berstatus bekerja, berwirausaha (founder/freelancer), atau melanjutkan studi, termasuk yang bobotnya 0; data tanpa status karier atau berstatus tidak/belum bekerja tidak masuk t. Skor dibatasi maksimal 100%.',
                'source' => 'v_iku_s1_lulusan, kuesioner_jawaban F8/F504/F502/F506/F18d, biodata.gaji, dan ump.',
            ],
        ];
    }

    /**
     * Membuat payload rincian perbandingan pendapatan terhadap 1,2 kali UMP.
     *
     * Grafik ini menjadi tempat audit utama untuk gaji, masa tunggu, role,
     * status sebelum/sesudah lulus, dan bobot yang kemudian direkap oleh IKU.
     *
     * @param  int|null  $umpYear  Tahun UMP yang dipakai sebagai ambang.
     * @param  string|null  $selectedYear  Filter tahun kelulusan atau 'ALL'.
     * @param  string|null  $prodiId  Filter kode program studi opsional.
     * @param  string|null  $selectedAngkatan  Filter tahun angkatan masuk atau 'ALL'.
     * @return array<string, mixed> Payload perbandingan UMP berbobot.
     */
    public function buildUmpWeightedChart(?int $umpYear = null, ?string $selectedYear = null, ?string $prodiId = null, ?string $selectedAngkatan = null): array
    {
        // Mengambil seluruh data responden S1 yang sudah diklasifikasikan karier, gaji vs UMP, masa tunggu, dan bobotnya.
        $classified = $this->classifiedOutcomes($umpYear, $selectedYear, $prodiId, $selectedAngkatan);
        // Penyebut t mencakup seluruh responden bekerja, berwirausaha, atau studi lanjut,
        // termasuk yang bobotnya 0; baris berbobot 0 tidak menambah pembilang.
        $valid = $classified->whereIn('career_category', self::VALID_CAREER_CATEGORIES);
        // Menghitung jumlah responden valid yang benar-benar memperoleh bobot positif (> 0).
        $weightedRespondentCount = $valid->filter(fn (array $row): bool => $row['weight'] > 0)->count();
        // Pembanding UMP mencakup seluruh responden terklasifikasi yang memiliki data gaji dan UMP valid (tidak null).
        $comparable = $classified->filter(fn (array $row): bool => $row['salary_above_threshold'] !== null);
        // Menghitung jumlah responden yang gajinya >= 1,2x UMP provinsi tempat kerja.
        $above = $comparable->filter(fn (array $row): bool => $row['salary_above_threshold'] === true)->count();
        // Mengelompokkan data berdasarkan kategori karier (atau 'Tidak memenuhi klasifikasi' jika kosong) untuk statistik per role.
        $roleStats = $classified->groupBy(fn (array $row): string => $row['career_category'] ?: 'Tidak memenuhi klasifikasi')
            ->map(function (Collection $categoryRows, string $label): array {
                // Menyaring baris dalam kategori ini yang memiliki status perbandingan UMP valid.
                $comparableRows = $categoryRows->filter(fn (array $row): bool => $row['salary_above_threshold'] !== null);
                // Menyaring baris yang gajinya memenuhi ambang >= 1,2x UMP.
                $aboveRows = $comparableRows->filter(fn (array $row): bool => $row['salary_above_threshold'] === true);
                // Menjumlahkan total bobot seluruh responden dalam kategori ini (dibulatkan 4 desimal).
                $weightedScore = round($categoryRows->sum('weight'), 4);
                // Menghitung berapa responden dalam kategori ini yang mendapat bobot > 0.
                $weightedCount = $categoryRows->filter(fn (array $row): bool => $row['weight'] > 0)->count();
                // Menghitung total seluruh responden dalam kategori ini.
                $count = $categoryRows->count();

                return [
                    'label' => $label, // Nama kategori karier/role.
                    'count' => $count, // Total responden di kategori ini.
                    'above_count' => $aboveRows->count(), // Jumlah responden dengan gaji >= 1,2x UMP.
                    'below_count' => $comparableRows->count() - $aboveRows->count(), // Jumlah responden dengan gaji < 1,2x UMP.
                    'unavailable_count' => $count - $comparableRows->count(), // Jumlah responden tanpa data gaji atau UMP.
                    'above_percentage' => $this->percentage($aboveRows->count(), $count), // Persentase gaji >= 1,2x UMP terhadap total kategori.
                    'below_percentage' => $this->percentage($comparableRows->count() - $aboveRows->count(), $count), // Persentase gaji < 1,2x UMP terhadap total kategori.
                    'unavailable_percentage' => $this->percentage($count - $comparableRows->count(), $count), // Persentase data UMP tidak tersedia terhadap total kategori.
                    'weighted_score' => $weightedScore, // Akumulasi nilai bobot kategori.
                    'weighted_count' => $weightedCount, // Jumlah responden berbobot > 0.
                    'average_weight' => $weightedCount > 0 ? round($weightedScore / $weightedCount, 4) : 0.0, // Rata-rata bobot responden yang berbobot > 0.
                ];
            });
        // Menentukan urutan baku tampilan kategori karier agar konsisten di grafik dan tabel.
        $categoryOrder = array_merge(self::DISPLAY_CAREER_CATEGORIES, ['Tidak memenuhi klasifikasi']);
        // Fungsi helper untuk mencari indeks urutan kategori (yang tidak dikenal diletakkan di posisi 99).
        $sortByCategoryOrder = static fn (string $label): int => array_search($label, $categoryOrder, true) === false
            ? 99
            : (int) array_search($label, $categoryOrder, true);
        // Daftar bucket kategori masa tunggu untuk audit waktu tunggu per role.
        $waitCategories = ['Sebelum Lulus', '<6 bulan', '6–<12 bulan', '≥12 bulan', 'Masa Tunggu Tidak Tersedia'];
        // Menghitung distribusi masa tunggu (jumlah dan persentase) untuk setiap role karier.
        $waitStats = $classified->groupBy(fn (array $row): string => $row['career_category'] ?: 'Tidak memenuhi klasifikasi')
            ->map(function (Collection $roleRows, string $role) use ($waitCategories): array {
                // Menyiapkan array penghitung awal bernilai 0 untuk tiap bucket masa tunggu.
                $counts = array_fill_keys($waitCategories, 0);
                // Mengklasifikasikan setiap responden di role ini ke salah satu bucket masa tunggu.
                foreach ($roleRows as $row) {
                    $category = $row['before_graduation'] === true
                        ? 'Sebelum Lulus' // Sudah bekerja sebelum tanggal kelulusan.
                        : ($row['months'] === null
                            ? 'Masa Tunggu Tidak Tersedia' // Data bulan tunggu kosong/tidak valid.
                            : ($row['months'] < 6 ? '<6 bulan' : ($row['months'] < 12 ? '6–<12 bulan' : '≥12 bulan')));
                    $counts[$category]++; // Menambah penghitung bucket yang sesuai.
                }

                return [
                    'role' => $role, // Nama kategori karier/role.
                    'total' => $roleRows->count(), // Total responden di role ini.
                    'counts' => $counts, // Jumlah responden per bucket masa tunggu.
                    'percentages' => collect($counts) // Persentase tiap bucket terhadap total responden role ini.
                        ->map(fn (int $count): float => $this->percentage($count, $roleRows->count()))
                        ->all(),
                ];
            })
            ->sortBy(fn (array $item): int => $sortByCategoryOrder($item['role'])) // Mengurutkan sesuai urutan baku kategori.
            ->values()
            ->all();
        // Menyusun seri grafik utama hanya untuk kategori karier yang masuk perhitungan IKU valid.
        $series = $valid->groupBy('career_category')->map(function (Collection $categoryRows, string $label) use ($valid): array {
            // Menyaring responden dalam kategori ini yang punya perbandingan gaji vs UMP valid.
            $comparableRows = $categoryRows->filter(fn (array $row): bool => $row['salary_above_threshold'] !== null);
            // Menyaring responden yang gajinya >= 1,2x UMP.
            $aboveRows = $comparableRows->filter(fn (array $row): bool => $row['salary_above_threshold'] === true);

            return [
                'label' => $label, // Nama kategori karier.
                'count' => $categoryRows->count(), // Total responden kategori ini.
                'comparable_count' => $comparableRows->count(), // Jumlah yang bisa dibandingkan dengan UMP.
                'above_count' => $aboveRows->count(), // Jumlah gaji >= 1,2x UMP.
                'below_count' => $comparableRows->count() - $aboveRows->count(), // Jumlah gaji < 1,2x UMP.
                'weighted_score' => round($categoryRows->sum('weight'), 4), // Total bobot kategori ini.
                'percentage' => $this->percentage($categoryRows->sum('weight'), $valid->count()), // Kontribusi persentase bobot kategori terhadap total responden valid.
            ];
        })->values()->all();

        // Mengembalikan payload lengkap grafik Audit Pendapatan & Masa Tunggu untuk frontend.
        return [
            'key' => 'iku_s1_ump_weighted', // Kunci unik grafik di dashboard.
            'type' => 'iku_s1_ump_weighted', // Tipe komponen grafik di Vue.
            'title' => 'Audit Pendapatan dan Masa Tunggu Lulusan S1', // Judul utama grafik.
            'subtitle' => 'Dua sudut audit untuk responden yang sama: status gaji terhadap 1,2× UMP dan masa tunggu kelulusan.', // Subjudul penjelas.
            'summary' => [
                'population' => $classified->count(), // Total seluruh lulusan S1 pada filter aktif.
                'valid_respondents' => $valid->count(), // Penyebut t IKU (bekerja, wirausaha, atau studi lanjut).
                'weighted_respondents' => $weightedRespondentCount, // Jumlah responden yang memiliki bobot > 0.
                'comparable_count' => $comparable->count(), // Jumlah responden yang memiliki data gaji & UMP.
                'above_threshold_count' => $above, // Jumlah responden dengan gaji >= 1,2x UMP.
                'below_threshold_count' => $comparable->count() - $above, // Jumlah responden dengan gaji < 1,2x UMP.
                'above_threshold_percentage' => $this->percentage($above, $comparable->count()), // Persentase >= 1,2x UMP dari yang terbandingkan.
                'weighted_score' => round($valid->sum('weight'), 4), // Total pembilang bobot IKU.
                'percentage' => min($this->percentage($valid->sum('weight'), $valid->count()), 100.0), // Skor akhir IKU (dibatasi maksimal 100%).
                'ump_year' => $this->resolveUmpYear($umpYear), // Tahun UMP yang digunakan sebagai patokan.
                'weight_confirmation_status' => config('iku.s1.weight_confirmation_status'), // Status konfirmasi aturan bobot dari config.
            ],
            'series' => $series, // Data seri utama per kategori karier.
            'role_stats' => $roleStats->sortBy(fn (array $item): int => array_search($item['label'], array_merge(self::DISPLAY_CAREER_CATEGORIES, ['Tidak memenuhi klasifikasi']), true) === false ? 99 : array_search($item['label'], array_merge(self::DISPLAY_CAREER_CATEGORIES, ['Tidak memenuhi klasifikasi']), true))->values()->all(), // Statistik detail per role yang sudah diurutkan.
            'wait_stats' => $waitStats, // Statistik distribusi masa tunggu per role.
            'records' => $classified->values()->all(), // Daftar rincian individu alumni untuk tabel drill-down.
            'methodology' => $this->outcomeMethodology(), // Metadata rumus dan sumber data untuk tab metodologi.
        ];
    }

    /**
     * Mengambil UMP berdasarkan tahun yang dipilih atau tahun terbaru.
     *
     * @param  int|null  $umpYear  Tahun acuan opsional.
     * @return Collection<string, float> Peta kode provinsi ke besaran UMP.
     */
    private function umpRows(?int $umpYear): Collection
    {
        // Menentukan tahun UMP yang akan dipakai (input user atau tahun paling baru di tabel).
        $year = $this->resolveUmpYear($umpYear);

        // Mengambil daftar besaran UMP dari tabel `ump` dipetakan per `kode_provinsi`.
        return DB::table('ump')
            ->where('tahun', $year)
            ->pluck('besaran', 'kode_provinsi')
            ->map(fn (mixed $amount): float => (float) $amount); // Mengonversi nominal ke tipe float.
    }

    /**
     * Mengambil tahun UMP aktif yang benar-benar tersedia.
     *
     * @param  int|null  $umpYear  Tahun UMP pilihan caller (opsional).
     * @return int|null Tahun UMP terpilih atau tahun terbaru di database.
     */
    private function resolveUmpYear(?int $umpYear): ?int
    {
        // Mencari tahun UMP paling tinggi/terbaru yang tersedia di database.
        $availableYear = DB::table('ump')->max('tahun');

        // Jika caller tidak menentukan tahun UMP, gunakan tahun terbaru yang tersedia (jika ada).
        return $umpYear ?? ($availableYear === null ? null : (int) $availableYear);
    }

    /**
     * Mengklasifikasikan seluruh lulusan S1 sekali untuk dipakai oleh dua
     * grafik IKU agar formula dan rincian individu tidak bercabang berbeda.
     *
     * @param  int|null  $umpYear  Tahun UMP acuan opsional.
     * @param  string|null  $selectedYear  Filter tahun kelulusan atau 'ALL'.
     * @param  string|null  $prodiId  Filter kode program studi opsional.
     * @param  string|null  $selectedAngkatan  Filter tahun angkatan masuk atau 'ALL'.
     * @return Collection<int, array<string, mixed>> Koleksi hasil klasifikasi individu lulusan.
     */
    private function classifiedOutcomes(?int $umpYear, ?string $selectedYear = null, ?string $prodiId = null, ?string $selectedAngkatan = null): Collection
    {
        // Memuat peta besaran UMP provinsi untuk tahun acuan aktif.
        $umpRows = $this->umpRows($umpYear);
        // Query view lulusan S1 digabung dengan data akademik, biodata, tempat kerja, atasan, dan wilayah kerja.
        $query = DB::table('v_iku_s1_lulusan as graduate')
            ->leftJoin('data_akademik as academic', 'academic.nim', '=', 'graduate.nim') // Ambil angkatan masuk.
            ->join('biodata', 'biodata.id', '=', 'graduate.biodata_id') // Selaraskan populasi dengan alumni yang terdaftar di `biodata`.
            ->leftJoin('perusahaan as workplace', 'workplace.id', '=', 'biodata.perusahaan_id') // Ambil info perusahaan tempat kerja.
            ->leftJoin('atasan as supervisor', 'supervisor.id', '=', 'biodata.atasan_id') // Ambil kontak atasan untuk audit.
            ->leftJoin('propinsi as workplace_province', 'workplace_province.kode_provinsi', '=', 'workplace.kode_provinsi') // Nama provinsi kantor.
            ->leftJoin('kabupaten as workplace_city', 'workplace_city.kode_kabupaten', '=', 'workplace.kode_kabupaten') // Nama kabupaten/kota kantor.
            ->select([
                'graduate.*', // Seluruh kolom dasar dari view `v_iku_s1_lulusan`.
                'academic.angkatan_masuk', // Tahun masuk mahasiswa.
                'biodata.posisi_jabatan', // Jabatan pekerjaan alumni.
                'biodata.bidang_pekerjaan', // Bidang pekerjaan alumni.
                'biodata.divisi', // Divisi/departemen kerja.
                'biodata.kategori_pekerjaan as profile_career_status', // Status karier dari profil biodata.
                'biodata.skills', // Daftar keahlian alumni.
                'biodata.experience', // Ringkasan pengalaman kerja.
                'biodata.posisi_wiraswasta', // Peran spesifik jika berwirausaha (Founder/Freelancer/dll).
                'biodata.pendidikan_tingkat', // Jenjang studi lanjut (jika melanjutkan pendidikan).
                'biodata.perguruan_tinggi', // Nama kampus studi lanjut.
                'biodata.pendidikan_prodi', // Program studi lanjut.
                'workplace.nama_perusahaan as profile_company_name', // Nama perusahaan dari tabel perusahaan.
                'workplace.alamat as workplace_address', // Alamat tempat kerja.
                'workplace.kode_pos as workplace_postal_code', // Kode pos tempat kerja.
                'workplace_province.nama_provinsi as workplace_province_name', // Nama provinsi tempat kerja.
                'workplace_city.nama_kabupaten as workplace_city_name', // Nama kabupaten/kota tempat kerja.
                'supervisor.nama as supervisor_name', // Nama atasan langsung.
                'supervisor.email as supervisor_email', // Email atasan langsung.
                'supervisor.telepon as supervisor_phone', // Nomor telepon atasan langsung.
            ]);
        // Menerapkan filter tahun lulus, kode prodi, dan angkatan masuk ke query utama.
        $this->applyFilters($query, $selectedYear, $prodiId, 'graduate', $selectedAngkatan);

        // Mengeksekusi query lalu memetakan setiap baris menjadi struktur klasifikasi IKU standar.
        return $query->get()
            ->map(fn (object $row): array => $this->classifyOutcome($row, $umpRows));
    }

    /**
     * Menerapkan filter periode, program studi, dan angkatan masuk pada read-model IKU.
     *
     * @param  Builder  $query  Query read-model.
     * @param  string|null  $selectedYear  Tahun kelulusan atau ALL.
     * @param  string|null  $prodiId  Program studi opsional.
     * @param  string|null  $tableAlias  Alias read-model untuk kolom filter.
     * @param  string|null  $selectedAngkatan  Tahun angkatan masuk atau ALL.
     */
    private function applyFilters(Builder $query, ?string $selectedYear, ?string $prodiId, ?string $tableAlias = null, ?string $selectedAngkatan = null): void
    {
        // Menentukan nama kolom tahun lulus sesuai ada/tidaknya alias tabel.
        $yearColumn = $tableAlias ? $tableAlias.'.tahun_lulus' : 'tahun_lulus';
        // Menentukan nama kolom kode prodi sesuai ada/tidaknya alias tabel.
        $prodiColumn = $tableAlias ? $tableAlias.'.kode_prodi' : 'kode_prodi';
        // Jika memakai alias `graduate` (query join), kolom angkatan diambil dari tabel `academic`.
        $angkatanColumn = $tableAlias === 'graduate'
            ? 'academic.angkatan_masuk'
            : ($tableAlias ? $tableAlias.'.angkatan_masuk' : 'angkatan_masuk');

        // Filter tahun kelulusan jika tidak bernilai null dan bukan 'ALL'.
        if ($selectedYear !== null && $selectedYear !== 'ALL') {
            $query->where($yearColumn, (int) $selectedYear);
        }

        // Filter program studi jika kode prodi spesifik diberikan.
        if ($prodiId !== null) {
            $query->where($prodiColumn, $prodiId);
        }

        // Filter tahun angkatan masuk jika tidak bernilai null, 'ALL', atau string kosong.
        if ($selectedAngkatan !== null && $selectedAngkatan !== 'ALL' && $selectedAngkatan !== '') {
            $query->where($angkatanColumn, (int) $selectedAngkatan);
        }
    }

    /**
     * Mengubah satu baris lulusan menjadi kategori dan bobot IKU.
     *
     * @param  object  $row  Baris dari view lulusan S1.
     * @param  Collection<string, float>  $umpRows  Ambang UMP per provinsi.
     * @return array<string, mixed> Fakta klasifikasi yang dapat diaudit.
     */
    private function classifyOutcome(object $row, Collection $umpRows): array
    {
        // Aturan single counting: tentukan tepat satu kategori karier kanonik per alumni.
        $category = $this->careerCategory($row);
        $ump = $umpRows->get($row->kode_provinsi); // Ambil nominal UMP provinsi tempat kerja alumni.
        $threshold = $ump === null ? null : $ump * (float) config('iku.s1.ump_multiplier', 1.2); // Hitung ambang batas gaji = 1,2x UMP provinsi.
        $salary = $row->gaji === null ? null : (float) $row->gaji; // Nominal gaji alumni dari biodata/kuesioner.
        $isFurtherStudy = $category === 'Melanjutkan Pendidikan';
        // Bandingkan apakah gaji alumni secara ketat di atas ambang 1,2x UMP (null jika gaji/UMP belum tersedia).
        $salaryAboveThreshold = ($salary !== null && $threshold !== null)
            ? $salary > $threshold
            : null;
        // Konversi jawaban F504 bekerja sebelum lulus ('ya' -> true, 'tidak' -> false).
        $beforeGraduation = match (mb_strtolower(trim((string) $row->bekerja_sebelum_lulus))) {
            'ya' => true,
            'tidak' => false,
            default => null,
        };
        // Jika alumni melanjutkan studi dan status sebelum lulus kosong, cek apakah tanggal mulai studi < tanggal lulus.
        if ($beforeGraduation === null && $isFurtherStudy) {
            $studyStart = $this->validStudyStart($row->tanggal_mulai_studi);
            if ($studyStart && $row->tanggal_lulus) {
                try {
                    $start = Carbon::parse($studyStart);
                    $graduated = Carbon::parse($row->tanggal_lulus);
                    $beforeGraduation = $start->lessThan($graduated);
                } catch (\Throwable) {
                    $beforeGraduation = null;
                }
            }
        }
        $months = $this->resolveWaitMonths($row, $beforeGraduation); // Hitung masa tunggu dalam bulan.
        $weight = $this->resolveWeight($category, $beforeGraduation, $months, $salaryAboveThreshold, $row); // Hitung bobot IKU S1 dengan prinsip highest valid weight.

        return [
            'academic_id' => (int) $row->academic_id,
            'biodata_id' => $row->biodata_id ? (int) $row->biodata_id : null,
            'nim' => $row->nim,
            'nama' => $row->nama,
            'kode_prodi' => $row->kode_prodi,
            'nama_prodi' => $row->nama_prodi,
            'angkatan_masuk' => isset($row->angkatan_masuk) && $row->angkatan_masuk !== null ? (int) $row->angkatan_masuk : null,
            'career_category' => $category,
            'status_karier' => $row->status_karier,
            'before_graduation' => $beforeGraduation,
            'months' => $months,
            'salary' => $salary,
            'ump' => $ump,
            'threshold' => $threshold,
            'weight' => $weight,
            'qualifies' => $weight > 0,
            'study_start' => $row->tanggal_mulai_studi,
            'salary_above_threshold' => $salaryAboveThreshold,
            'salary_comparison' => $salaryAboveThreshold === true
                ? 'above'
                : ($salaryAboveThreshold === false ? 'below' : 'unavailable'),
            'career_role' => $this->careerRole($category, $row),
            'career_status_label' => $this->careerStatusLabel($category, $row),
            'nama_perusahaan' => $row->profile_company_name ?: ($row->perguruan_tinggi ?: '-'),
            'lokasi_kerja' => $this->workplaceLocation($row),
            'nama_atasan' => $row->supervisor_name,
            'email_atasan' => $row->supervisor_email,
            'telepon_atasan' => $row->supervisor_phone,
            'skills' => $row->skills,
            'posisi_jabatan' => $row->posisi_jabatan,
            'bidang_pekerjaan' => $row->bidang_pekerjaan,
            'divisi' => $row->divisi,
            'study_detail' => $this->studyDetail($row),
        ];
    }

    /**
     * Menentukan status visual AEE dari realisasi dan target yang dikonfigurasi.
     *
     * @param  float  $realization  Persentase realisasi AEE.
     * @return array{key: string, label: string, color: string}
     */
    private function aeeStatus(float $realization): array
    {
        $target = (float) config('iku.s1.aee_status_target', 60.0);

        if ($realization >= $target) {
            return ['key' => 'green', 'label' => 'Hijau: ≥ target', 'color' => '#0D542B'];
        }

        if ($realization >= $target * 0.75) {
            return ['key' => 'yellow', 'label' => 'Kuning: 75%–<100% target', 'color' => '#D97706'];
        }

        return ['key' => 'red', 'label' => 'Merah: <75% target', 'color' => '#DC2626'];
    }

    /**
     * Menampilkan status karier gabungan ketika alumni bekerja sekaligus memiliki data studi lanjut.
     *
     * @param  string  $category  Kategori karier utama yang sudah diklasifikasikan.
     * @param  object  $row  Fakta lulusan dan profil karier.
     * @return string Label status karier untuk drill-down grafik.
     */
    private function careerStatusLabel(string $category, object $row): string
    {
        $hasFurtherStudy = $this->validStudyStart($row->tanggal_mulai_studi) !== null
            || filled($row->pendidikan_tingkat)
            || filled($row->perguruan_tinggi)
            || filled($row->pendidikan_prodi);

        // Jika kategori utama Melanjutkan Pendidikan, periksa apakah ada pekerjaan nyata di luar studi lanjut
        if ($category === 'Melanjutkan Pendidikan') {
            $position = mb_strtolower((string) $row->posisi_jabatan);
            $isStudentRole = str_contains($position, 'mahasiswa') || str_contains($position, 'pascasarjana') || str_contains($position, 'awardee') || str_contains($position, 'beasiswa');
            $company = mb_strtolower((string) $row->profile_company_name);
            $isCampus = str_contains($company, 'universitas') || str_contains($company, 'pascasarjana') || str_contains($company, 'sekolah') || str_contains($company, 'fakultas');
            $status = mb_strtolower((string) ($row->profile_career_status ?: $row->status_karier));
            $hasExplicitWork = (str_contains($status, 'bekerja') || str_contains($status, 'karyawan') || str_contains($status, 'wirausaha')) && ! $isStudentRole && ! $isCampus;

            return $hasExplicitWork ? 'Bekerja + Studi Lanjut' : 'Melanjutkan Pendidikan';
        }

        if ($hasFurtherStudy && $category !== 'Melanjutkan Pendidikan') {
            return $category.' + Studi Lanjut';
        }

        return $category;
    }

    /**
     * Menggabungkan alamat cabang, kabupaten/kota, provinsi, dan kode pos tempat kerja.
     *
     * @param  object  $row  Fakta perusahaan dan wilayah kerja.
     * @return string Lokasi kerja yang siap ditampilkan.
     */
    private function workplaceLocation(object $row): string
    {
        return collect([
            $row->workplace_address,
            $row->workplace_city_name,
            $row->workplace_province_name,
            $row->workplace_postal_code,
        ])->filter(fn (mixed $value): bool => filled($value))->implode(', ');
    }

    /**
     * Merangkum jenjang, kampus, program studi, dan tanggal studi lanjut alumni.
     *
     * @param  object  $row  Fakta pendidikan lanjut dari profil alumni.
     * @return string Ringkasan studi lanjut.
     */
    private function studyDetail(object $row): string
    {
        return collect([
            $row->pendidikan_tingkat,
            $row->perguruan_tinggi,
            $row->pendidikan_prodi,
            $this->validStudyStart($row->tanggal_mulai_studi),
        ])->filter(fn (mixed $value): bool => filled($value))->implode(' | ');
    }

    /**
     * Mengambil peran wirausaha asli dari field khusus atau jabatan fixture.
     *
     * @param  string  $category  Kategori karier kanonik.
     * @param  object  $row  Fakta profil karier alumni.
     * @return string Peran yang ditampilkan pada drill-down.
     */
    private function careerRole(string $category, object $row): string
    {
        if (filled($row->posisi_wiraswasta)) {
            return (string) $row->posisi_wiraswasta;
        }

        $status = mb_strtolower((string) ($row->profile_career_status ?: $row->status_karier));
        if ((str_contains($status, 'wiraswasta') || str_contains($status, 'wirausaha')) && filled($row->posisi_jabatan)) {
            return (string) $row->posisi_jabatan;
        }

        if (in_array($category, ['Founder / Co-Founder', 'Wirausaha Lainnya'], true)) {
            return $category;
        }

        return '-';
    }

    /**
     * Memastikan jawaban F18d benar-benar tanggal studi lanjut, bukan kode opsi.
     *
     * @param  string|null  $value  Nilai jawaban tanggal dari read-model.
     * @return string|null Tanggal ISO atau null jika jawaban bukan tanggal valid.
     */
    private function validStudyStart(?string $value): ?string
    {
        $value = trim((string) $value);

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Menentukan kategori karier terstruktur dari profil dan jawaban tracer.
     *
     * @param  object  $row  Baris view lulusan.
     * @return string Kategori karier kanonik.
     */
    private function careerCategory(object $row): string
    {
        // Mengambil status karier dari profil biodata (jika ada) atau jawaban kuesioner, lalu ubah ke huruf kecil.
        $status = mb_strtolower((string) ($row->profile_career_status ?: $row->status_karier));

        // Jika status menyatakan tidak/belum bekerja, langsung kembalikan 'Tidak memenuhi klasifikasi'.
        if ($this->isNotWorkingStatus($status)) {
            return 'Tidak memenuhi klasifikasi';
        }

        // Mengambil posisi wiraswasta dari biodata untuk membedakan Founder vs Freelancer.
        $positionValue = $row->posisi_wiraswasta;
        // Fallback: jika posisi wiraswasta kosong padahal statusnya wiraswasta/wirausaha, cek kolom posisi_jabatan.
        if ($positionValue === null && (str_contains($status, 'wiraswasta') || str_contains($status, 'wirausaha'))) {
            $positionValue = $row->posisi_jabatan;
        }
        // Mengubah teks posisi menjadi huruf kecil agar pencocokan kata kunci konsisten.
        $position = mb_strtolower((string) $positionValue);
        // Penanda apakah alumni memiliki profil kerja terisi di biodata.
        $hasWorkProfile = filled($row->profile_company_name)
            || filled($row->posisi_jabatan)
            || filled($row->bidang_pekerjaan)
            || filled($row->divisi);

        // Deteksi kategori Freelancer berdasarkan kata kunci posisi.
        if (str_contains($position, 'freelance') || str_contains($position, 'konsultan mandiri') || str_contains($position, 'pekerja lepas')) {
            return 'Freelancer';
        }

        // Deteksi kategori Founder / Co-Founder berdasarkan seluruh posisi pendiri/pengelola usaha pada dropdown wiraswasta.
        if (
            str_contains($position, 'founder')
            || str_contains($position, 'co-founder')
            || str_contains($position, 'owner')
            || str_contains($position, 'pemilik')
            || str_contains($position, 'direktur utama')
            || str_contains($position, 'pengelola usaha')
        ) {
            return 'Founder / Co-Founder';
        }

        // Jika statusnya wiraswasta/wirausaha tetapi bukan Founder/Freelancer, masuk ke 'Wirausaha Lainnya'.
        if (str_contains($status, 'wiraswasta') || str_contains($status, 'wirausaha')) {
            return 'Wirausaha Lainnya';
        }

        // Jika status mengandung kata bekerja/pekerja/karyawan, klasifikasikan sebagai 'Karyawan'.
        if (str_contains($status, 'bekerja') || str_contains($status, 'pekerja') || str_contains($status, 'karyawan')) {
            return 'Karyawan';
        }

        // Penanganan khusus untuk status 'Melanjutkan Pendidikan': cek apakah sebenarnya juga bekerja di perusahaan non-kampus.
        if (str_contains($status, 'pendidikan')) {
            // Memeriksa apakah posisi jabatan merujuk pada status mahasiswa/penerima beasiswa.
            $posisiJabatan = mb_strtolower((string) $row->posisi_jabatan);
            $isStudyRole = str_contains($posisiJabatan, 'mahasiswa')
                || str_contains($posisiJabatan, 'pascasarjana')
                || str_contains($posisiJabatan, 'awardee')
                || str_contains($posisiJabatan, 'beasiswa');
            // Memeriksa apakah nama tempat di biodata adalah institusi kampus/pendidikan tinggi.
            $compName = mb_strtolower((string) $row->profile_company_name);
            $isCampus = str_contains($compName, 'universitas')
                || str_contains($compName, 'sekolah pascasarjana')
                || str_contains($compName, 'institut')
                || str_contains($compName, 'politeknik');

            // Alumni dianggap memiliki profil kerja nyata jika jabatan/perusahaan bukan kampus dan field kerja terisi.
            $hasRealWorkProfile = (! $isStudyRole && ! $isCampus) && (
                filled($row->profile_company_name)
                || filled($row->posisi_jabatan)
                || filled($row->bidang_pekerjaan)
                || filled($row->divisi)
            );

            // Jika punya profil kerja nyata sambil studi, prioritaskan kategori 'Karyawan'.
            if ($hasRealWorkProfile) {
                return 'Karyawan';
            }

            // Jika murni studi lanjut, kembalikan 'Melanjutkan Pendidikan'.
            return 'Melanjutkan Pendidikan';
        }

        // Default jika status tidak cocok dengan kategori IKU mana pun.
        return 'Tidak memenuhi klasifikasi';
    }

    /**
     * Mendeteksi status karier yang menyatakan alumni tidak atau belum bekerja.
     *
     * Status seperti "Tidak Bekerja", "Belum Bekerja", "Belum memungkinkan bekerja",
     * dan "Tidak Kerja tetapi sedang mencari kerja" mengandung kata kerja/bekerja,
     * sehingga harus disaring sebelum pencocokan kategori Karyawan.
     *
     * @param  string  $status  Status karier dalam huruf kecil.
     * @return bool True jika status menyatakan tidak/belum bekerja.
     */
    private function isNotWorkingStatus(string $status): bool
    {
        // Mengembalikan true jika terdapat kata utuh 'tidak' atau 'belum', atau frasa 'mencari kerja'.
        return preg_match('/\b(tidak|belum)\b/u', $status) === 1
            || str_contains($status, 'mencari kerja');
    }

    /**
     * Mengambil masa tunggu dari kolom sebelum atau sesudah lulus atau tanggal mulai studi lanjut.
     *
     * @param  object  $row  Baris view lulusan.
     * @param  bool|null  $beforeGraduation  Apakah pekerjaan diperoleh sebelum lulus.
     * @return float|null Masa tunggu dalam bulan.
     */
    private function resolveWaitMonths(object $row, ?bool $beforeGraduation): ?float
    {
        // Jika status sebelum/sesudah lulus diketahui, ambil angka bulan dari kolom yang sesuai.
        if ($beforeGraduation !== null) {
            $value = $beforeGraduation ? $row->bulan_sebelum_lulus : $row->bulan_setelah_lulus;
            // Kembalikan dalam tipe float jika nilainya numerik valid.
            if (is_numeric($value)) {
                return (float) $value;
            }
        }

        // Jika belum ada nilai bulan dari kuesioner bekerja, hitung dari tanggal studi lanjut vs kelulusan.
        $studyStart = $this->validStudyStart($row->tanggal_mulai_studi);
        if ($studyStart && $row->tanggal_lulus) {
            try {
                // Parse tanggal mulai studi dan tanggal lulus dengan Carbon.
                $start = Carbon::parse($studyStart);
                $graduated = Carbon::parse($row->tanggal_lulus);
                // Hitung selisih hari dari kelulusan hingga mulai studi (negatif berarti mulai sebelum lulus).
                $diffDays = $graduated->diffInDays($start, false);
                // Jika studi dimulai sebelum atau tepat saat lulus, masa tunggu dihitung 0 bulan.
                if ($diffDays < 0) {
                    return 0.0;
                }

                // Konversi selisih hari ke bulan (rata-rata 30.4375 hari/bulan) dibulatkan 1 desimal.
                return round($diffDays / 30.4375, 1);
            } catch (\Throwable) {
                // Kembalikan null jika format tanggal gagal diparse.
                return null;
            }
        }

        // Kembalikan null jika masa tunggu tidak dapat ditentukan.
        return null;
    }

    /**
     * Menerapkan bobot resmi untuk kategori pekerjaan dan studi lanjut.
     *
     * @param  string  $category  Kategori karier kanonik.
     * @param  bool|null  $beforeGraduation  Status pekerjaan sebelum lulus.
     * @param  float|null  $months  Masa tunggu setelah atau sebelum lulus.
     * @param  bool|null  $salaryAboveThreshold  Gaji di atas 1,2× UMP (null jika data gaji/UMP tidak tersedia).
     * @param  object  $row  Baris view lulusan untuk tanggal studi lanjut.
     * @return float Bobot, nol berarti tidak memenuhi kriteria.
     */
    private function resolveWeight(string $category, ?bool $beforeGraduation, ?float $months, ?bool $salaryAboveThreshold, object $row): float
    {
        // Hitung kelayakan bobot studi lanjut (0.6): tanggal mulai studi harus sebelum lulus atau < 1 tahun setelah lulus.
        $studyWeight = 0.0;
        $studyStart = $this->validStudyStart($row->tanggal_mulai_studi);
        if ($studyStart && $row->tanggal_lulus) {
            try {
                $start = Carbon::parse($studyStart);
                $graduated = Carbon::parse($row->tanggal_lulus);
                if ($start->lessThan($graduated->copy()->addYear())) {
                    $studyWeight = (float) config('iku.s1.weights.study_continuation', 0.6); // Default bobot studi lanjut: 0.6.
                }
            } catch (\Throwable) {
                $studyWeight = 0.0;
            }
        }

        // Jika kategori utama 'Melanjutkan Pendidikan', langsung kembalikan bobot studi lanjut.
        if ($category === 'Melanjutkan Pendidikan') {
            return $studyWeight;
        }

        // Hitung bobot pekerjaan/wirausaha: syarat wajib masa tunggu < 12 bulan dan data gaji vs UMP valid.
        $workWeight = 0.0;
        if ($beforeGraduation !== null && $months !== null && $months >= 0 && $salaryAboveThreshold !== null && $months < 12) {
            $weights = config('iku.s1.weights', []);

            if ($beforeGraduation) {
                // Bekerja sebelum lulus: bobot 1.0 jika gaji > 1,2x UMP, atau 0.6 jika <= 1,2x UMP.
                $workWeight = $salaryAboveThreshold
                    ? (float) ($weights['before_graduation_above_ump'] ?? 1.0)
                    : (float) ($weights['before_graduation_below_ump'] ?? 0.6);
            } else {
                $short = $months < 6; // Masa tunggu cepat (< 6 bulan).
                $high = $salaryAboveThreshold; // Gaji memenuhi ambang (> 1,2x UMP).

                if ($category === 'Founder / Co-Founder') {
                    // Founder: tunggu <6 bln & >1,2x UMP = 1.2; >=6 bln & >1,2x UMP = 1.0; <6 bln & <=UMP = 0.8; >=6 bln & <=UMP = 0.6.
                    $workWeight = $short && $high
                        ? (float) ($weights['founder_after_under_6_above_ump'] ?? 1.2)
                        : (! $short && $high
                            ? (float) ($weights['founder_after_6_plus_above_ump'] ?? 1.0)
                            : ($short
                                ? (float) ($weights['founder_after_under_6_below_ump'] ?? 0.8)
                                : (float) ($weights['founder_after_6_plus_below_ump'] ?? 0.6)));
                } elseif ($category === 'Freelancer') {
                    // Freelancer: bobot proporsional 0.5 / 0.4 / 0.3 / 0.2 sesuai masa tunggu (<6 vs >=6 bln) & ambang 1,2x UMP.
                    $workWeight = $short && $high
                        ? (float) ($weights['freelancer_after_under_6_above_ump'] ?? 0.5)
                        : (! $short && $high
                            ? (float) ($weights['freelancer_after_6_plus_above_ump'] ?? 0.4)
                            : ($short
                                ? (float) ($weights['freelancer_after_under_6_below_ump'] ?? 0.3)
                                : (float) ($weights['freelancer_after_6_plus_below_ump'] ?? 0.2)));
                } elseif ($category === 'Wirausaha Lainnya') {
                    // Wirausaha tanpa role terstruktur tidak diberi bobot otomatis (0.0).
                    $workWeight = 0.0;
                } else {
                    // Kategori Karyawan: <6 bln & >1,2x UMP = 1.0; 6-<12 bln & >1,2x UMP = 0.8; <=1,2x UMP = 0.6.
                    if ($short && $high) {
                        $workWeight = (float) ($weights['employee_after_under_6_above_ump'] ?? 1.0);
                    } elseif ($high) {
                        $workWeight = (float) ($weights['employee_after_6_under_12_above_ump'] ?? 0.8);
                    } else {
                        $workWeight = (float) ($weights['employee_after_under_12_below_ump'] ?? 0.6);
                    }
                }
            }
        }

        // Aturan highest valid weight: ambil bobot tertinggi antara pekerjaan vs studi lanjut (untuk kasus bekerja sambil studi lanjut).
        return max($workWeight, $studyWeight);
    }

    /**
     * Menjelaskan formula capaian berbobot dan status konfirmasi aturan.
     *
     * @return array<string, string>
     */
    private function outcomeMethodology(): array
    {
        // Mengembalikan daftar definisi rumus, penyebut, sumber tabel, status bobot, dan rumus Slovin.
        return [
            'formula' => 'IKU = Σ(nᵢ × kᵢ) / t × 100%. nᵢ adalah jumlah responden kategori i, kᵢ bobot, dan t total responden valid.',
            'denominator' => 'Lulusan S1 dengan status Karyawan, Founder/Co-Founder, Freelancer, atau Melanjutkan Pendidikan yang memenuhi syarat waktu dan data minimum. Wirausaha Lainnya ditampilkan untuk audit tetapi tidak diberi bobot tanpa role terstruktur.',
            'source' => 'v_iku_s1_lulusan, kuesioner_jawaban F8/F504/F502/F506/F18d, biodata.gaji, dan ump.',
            'weight_confirmation_status' => (string) config('iku.s1.weight_confirmation_status'),
            'slovin' => 'n_min = ceil(N / (1 + N × 0,023²)).',
        ];
    }

    /**
     * Menghitung persentase tanpa pembagian nol.
     *
     * @param  float|int  $numerator  Pembilang.
     * @param  float|int  $denominator  Penyebut.
     * @return float Persentase dua angka desimal.
     */
    private function percentage(float|int $numerator, float|int $denominator): float
    {
        // Jika penyebut > 0 hitung (pembilang / penyebut) * 100 dibulatkan 2 desimal; jika 0 kembalikan 0.0 agar aman.
        return $denominator > 0 ? round(((float) $numerator / (float) $denominator) * 100, 2) : 0.0;
    }

    /**
     * Menentukan warna kontribusi kategori dengan ambang yang sama seperti response rate.
     *
     * @param  float  $percentage  Kontribusi kategori terhadap responden valid IKU.
     * @param  int  $validCount  Jumlah baris kategori yang memiliki bobot positif.
     * @return array{key: string, label: string, color: string}
     */
    private function outcomeContributionStatus(float $percentage, int $validCount): array
    {
        // Jika tidak ada responden berbobot positif di kategori ini -> Abu-abu (#CBD5E1).
        if ($validCount === 0) {
            return ['key' => 'unavailable', 'label' => 'Abu-abu: tidak berbobot', 'color' => '#CBD5E1'];
        }

        // Jika kontribusi >= 50% -> Hijau institusi UKDW (#0D542B).
        if ($percentage >= 50) {
            return ['key' => 'met', 'label' => 'Hijau: ≥ 50%', 'color' => '#0D542B'];
        }

        // Jika kontribusi 30% sampai < 50% -> Amber/Kuning (#D97706).
        if ($percentage >= 30) {
            return ['key' => 'warning', 'label' => 'Kuning: 30%–<50%', 'color' => '#D97706'];
        }

        // Jika kontribusi < 30% -> Merah (#DC2626).
        return ['key' => 'danger', 'label' => 'Merah: <30%', 'color' => '#DC2626'];
    }
}
