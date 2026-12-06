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
     * @return array<string, mixed> Payload chart, tabel, ringkasan, dan metodologi.
     */
    public function buildAeeChart(?string $selectedYear = null, ?string $prodiId = null, ?string $selectedAngkatan = null): array
    {
        $query = DB::table('v_iku_s1_aee')->where('status_mahasiswa', 'Lulus');
        $this->applyFilters($query, $selectedYear, $prodiId, null, $selectedAngkatan);
        $records = $query->orderBy('nama_prodi')->orderBy('nim')->get();
        $series = $records->groupBy('kode_prodi')->map(function (Collection $rows): array {
            $first = $rows->first();
            $population = $rows->count();
            $excluded = $rows->where('is_excluded', 1)->count();
            $eligibleRows = $rows->where('is_excluded', 0);
            $eligible = $eligibleRows->count();
            $onTime = $eligibleRows->where('is_lulus_tepat_waktu', 1)->count();
            $late = $eligibleRows
                ->where('status_mahasiswa', 'Lulus')
                ->where('is_lulus_tepat_waktu', 0)
                ->count();
            $unidentified = $eligible - $onTime - $late;
            $aeeIdeal = (float) config('iku.s1.aee_ideal', self::DEFAULT_AEE_IDEAL_S1);
            $realization = $this->percentage($onTime, $eligible);
            $achievement = $eligible > 0
                ? round(($realization / $aeeIdeal) * 100, 2)
                : 0.0;
            $status = $this->aeeStatus($realization);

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
        })->sortByDesc('achievement')->values();

        $eligibleRows = $records->where('is_excluded', 0);
        $eligible = $eligibleRows->count();
        $onTime = $eligibleRows->where('is_lulus_tepat_waktu', 1)->count();
        $late = $eligibleRows
            ->where('status_mahasiswa', 'Lulus')
            ->where('is_lulus_tepat_waktu', 0)
            ->count();
        $unidentified = $eligible - $onTime - $late;
        $aeeRealization = $this->percentage($onTime, $eligible);
        $programAchievements = $series->where('eligible', '>', 0)->pluck('achievement');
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
     * @return array<string, mixed> Payload chart bobot karier dan rincian responden.
     */
    public function buildOutcomeChart(?int $umpYear = null, ?string $selectedYear = null, ?string $prodiId = null, ?string $selectedAngkatan = null): array
    {
        $classified = $this->classifiedOutcomes($umpYear, $selectedYear, $prodiId, $selectedAngkatan);
        // Penyebut t mencakup seluruh responden bekerja, berwirausaha, atau studi lanjut,
        // termasuk yang bobotnya 0; baris berbobot 0 tidak menambah pembilang.
        $valid = $classified->whereIn('career_category', self::VALID_CAREER_CATEGORIES);
        $weightedRespondentCount = $valid->filter(fn (array $row): bool => $row['weight'] > 0)->count();
        $weightedScore = round($valid->sum('weight'), 4);
        $score = min($this->percentage($weightedScore, $valid->count()), 100.0);
        $series = collect(self::DISPLAY_CAREER_CATEGORIES)
            ->map(function (string $label) use ($classified, $valid): ?array {
                $categoryRows = $classified->where('career_category', $label);
                if ($categoryRows->isEmpty()) {
                    return null;
                }

                $validRows = $categoryRows->filter(fn (array $row): bool => $row['weight'] > 0);
                $weightedScore = round($validRows->sum('weight'), 4);
                $percentage = $this->percentage($weightedScore, $valid->count());
                $status = $this->outcomeContributionStatus($percentage, $validRows->count());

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
     * @return array<string, mixed> Payload perbandingan UMP berbobot.
     */
    public function buildUmpWeightedChart(?int $umpYear = null, ?string $selectedYear = null, ?string $prodiId = null, ?string $selectedAngkatan = null): array
    {
        $classified = $this->classifiedOutcomes($umpYear, $selectedYear, $prodiId, $selectedAngkatan);
        // Penyebut t mencakup seluruh responden bekerja, berwirausaha, atau studi lanjut,
        // termasuk yang bobotnya 0; baris berbobot 0 tidak menambah pembilang.
        $valid = $classified->whereIn('career_category', self::VALID_CAREER_CATEGORIES);
        $weightedRespondentCount = $valid->filter(fn (array $row): bool => $row['weight'] > 0)->count();
        // Pembanding UMP mencakup seluruh responden terklasifikasi yang memiliki data gaji dan UMP valid.
        $comparable = $classified->filter(fn (array $row): bool => $row['salary_above_threshold'] !== null);
        $above = $comparable->filter(fn (array $row): bool => $row['salary_above_threshold'] === true)->count();
        $roleStats = $classified->groupBy(fn (array $row): string => $row['career_category'] ?: 'Tidak memenuhi klasifikasi')
            ->map(function (Collection $categoryRows, string $label): array {
                $comparableRows = $categoryRows->filter(fn (array $row): bool => $row['salary_above_threshold'] !== null);
                $aboveRows = $comparableRows->filter(fn (array $row): bool => $row['salary_above_threshold'] === true);
                $weightedScore = round($categoryRows->sum('weight'), 4);
                $weightedCount = $categoryRows->filter(fn (array $row): bool => $row['weight'] > 0)->count();
                $count = $categoryRows->count();

                return [
                    'label' => $label,
                    'count' => $count,
                    'above_count' => $aboveRows->count(),
                    'below_count' => $comparableRows->count() - $aboveRows->count(),
                    'unavailable_count' => $count - $comparableRows->count(),
                    'above_percentage' => $this->percentage($aboveRows->count(), $count),
                    'below_percentage' => $this->percentage($comparableRows->count() - $aboveRows->count(), $count),
                    'unavailable_percentage' => $this->percentage($count - $comparableRows->count(), $count),
                    'weighted_score' => $weightedScore,
                    'weighted_count' => $weightedCount,
                    'average_weight' => $weightedCount > 0 ? round($weightedScore / $weightedCount, 4) : 0.0,
                ];
            });
        $categoryOrder = array_merge(self::DISPLAY_CAREER_CATEGORIES, ['Tidak memenuhi klasifikasi']);
        $sortByCategoryOrder = static fn (string $label): int => array_search($label, $categoryOrder, true) === false
            ? 99
            : (int) array_search($label, $categoryOrder, true);
        $waitCategories = ['Sebelum Lulus', '<6 bulan', '6–<12 bulan', '≥12 bulan', 'Masa Tunggu Tidak Tersedia'];
        $waitStats = $classified->groupBy(fn (array $row): string => $row['career_category'] ?: 'Tidak memenuhi klasifikasi')
            ->map(function (Collection $roleRows, string $role) use ($waitCategories): array {
                $counts = array_fill_keys($waitCategories, 0);
                foreach ($roleRows as $row) {
                    $category = $row['before_graduation'] === true
                        ? 'Sebelum Lulus'
                        : ($row['months'] === null
                            ? 'Masa Tunggu Tidak Tersedia'
                            : ($row['months'] < 6 ? '<6 bulan' : ($row['months'] < 12 ? '6–<12 bulan' : '≥12 bulan')));
                    $counts[$category]++;
                }

                return [
                    'role' => $role,
                    'total' => $roleRows->count(),
                    'counts' => $counts,
                    'percentages' => collect($counts)
                        ->map(fn (int $count): float => $this->percentage($count, $roleRows->count()))
                        ->all(),
                ];
            })
            ->sortBy(fn (array $item): int => $sortByCategoryOrder($item['role']))
            ->values()
            ->all();
        $series = $valid->groupBy('career_category')->map(function (Collection $categoryRows, string $label) use ($valid): array {
            $comparableRows = $categoryRows->filter(fn (array $row): bool => $row['salary_above_threshold'] !== null);
            $aboveRows = $comparableRows->filter(fn (array $row): bool => $row['salary_above_threshold'] === true);

            return [
                'label' => $label,
                'count' => $categoryRows->count(),
                'comparable_count' => $comparableRows->count(),
                'above_count' => $aboveRows->count(),
                'below_count' => $comparableRows->count() - $aboveRows->count(),
                'weighted_score' => round($categoryRows->sum('weight'), 4),
                'percentage' => $this->percentage($categoryRows->sum('weight'), $valid->count()),
            ];
        })->values()->all();

        return [
            'key' => 'iku_s1_ump_weighted',
            'type' => 'iku_s1_ump_weighted',
            'title' => 'Audit Pendapatan dan Masa Tunggu Lulusan S1',
            'subtitle' => 'Dua sudut audit untuk responden yang sama: status gaji terhadap 1,2× UMP dan masa tunggu kelulusan.',
            'summary' => [
                'population' => $classified->count(),
                'valid_respondents' => $valid->count(),
                'weighted_respondents' => $weightedRespondentCount,
                'comparable_count' => $comparable->count(),
                'above_threshold_count' => $above,
                'below_threshold_count' => $comparable->count() - $above,
                'above_threshold_percentage' => $this->percentage($above, $comparable->count()),
                'weighted_score' => round($valid->sum('weight'), 4),
                'percentage' => min($this->percentage($valid->sum('weight'), $valid->count()), 100.0),
                'ump_year' => $this->resolveUmpYear($umpYear),
                'weight_confirmation_status' => config('iku.s1.weight_confirmation_status'),
            ],
            'series' => $series,
            'role_stats' => $roleStats->sortBy(fn (array $item): int => array_search($item['label'], array_merge(self::DISPLAY_CAREER_CATEGORIES, ['Tidak memenuhi klasifikasi']), true) === false ? 99 : array_search($item['label'], array_merge(self::DISPLAY_CAREER_CATEGORIES, ['Tidak memenuhi klasifikasi']), true))->values()->all(),
            'wait_stats' => $waitStats,
            'records' => $classified->values()->all(),
            'methodology' => $this->outcomeMethodology(),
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
        $year = $this->resolveUmpYear($umpYear);

        return DB::table('ump')
            ->where('tahun', $year)
            ->pluck('besaran', 'kode_provinsi')
            ->map(fn (mixed $amount): float => (float) $amount);
    }

    /**
     * Mengambil tahun UMP aktif yang benar-benar tersedia.
     */
    private function resolveUmpYear(?int $umpYear): ?int
    {
        $availableYear = DB::table('ump')->max('tahun');

        return $umpYear ?? ($availableYear === null ? null : (int) $availableYear);
    }

    /**
     * Mengklasifikasikan seluruh lulusan S1 sekali untuk dipakai oleh dua
     * grafik IKU agar formula dan rincian individu tidak bercabang berbeda.
     */
    private function classifiedOutcomes(?int $umpYear, ?string $selectedYear = null, ?string $prodiId = null, ?string $selectedAngkatan = null): Collection
    {
        $umpRows = $this->umpRows($umpYear);
        $query = DB::table('v_iku_s1_lulusan as graduate')
            ->leftJoin('data_akademik as academic', 'academic.nim', '=', 'graduate.nim')
            ->leftJoin('biodata', 'biodata.id', '=', 'graduate.biodata_id')
            ->leftJoin('perusahaan as workplace', 'workplace.id', '=', 'biodata.perusahaan_id')
            ->leftJoin('atasan as supervisor', 'supervisor.id', '=', 'biodata.atasan_id')
            ->leftJoin('propinsi as workplace_province', 'workplace_province.kode_provinsi', '=', 'workplace.kode_provinsi')
            ->leftJoin('kabupaten as workplace_city', 'workplace_city.kode_kabupaten', '=', 'workplace.kode_kabupaten')
            ->select([
                'graduate.*',
                'academic.angkatan_masuk',
                'biodata.posisi_jabatan',
                'biodata.bidang_pekerjaan',
                'biodata.divisi',
                'biodata.kategori_pekerjaan as profile_career_status',
                'biodata.skills',
                'biodata.experience',
                'biodata.posisi_wiraswasta',
                'biodata.pendidikan_tingkat',
                'biodata.perguruan_tinggi',
                'biodata.pendidikan_prodi',
                'workplace.nama_perusahaan as profile_company_name',
                'workplace.alamat as workplace_address',
                'workplace.kode_pos as workplace_postal_code',
                'workplace_province.nama_provinsi as workplace_province_name',
                'workplace_city.nama_kabupaten as workplace_city_name',
                'supervisor.nama as supervisor_name',
                'supervisor.email as supervisor_email',
                'supervisor.telepon as supervisor_phone',
            ]);
        $this->applyFilters($query, $selectedYear, $prodiId, 'graduate', $selectedAngkatan);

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
        $yearColumn = $tableAlias ? $tableAlias.'.tahun_lulus' : 'tahun_lulus';
        $prodiColumn = $tableAlias ? $tableAlias.'.kode_prodi' : 'kode_prodi';
        $angkatanColumn = $tableAlias === 'graduate'
            ? 'academic.angkatan_masuk'
            : ($tableAlias ? $tableAlias.'.angkatan_masuk' : 'angkatan_masuk');

        if ($selectedYear !== null && $selectedYear !== 'ALL') {
            $query->where($yearColumn, (int) $selectedYear);
        }

        if ($prodiId !== null) {
            $query->where($prodiColumn, $prodiId);
        }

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
        $category = $this->careerCategory($row);
        $ump = $umpRows->get($row->kode_provinsi);
        $threshold = $ump === null ? null : $ump * (float) config('iku.s1.ump_multiplier', 1.2);
        $salary = $row->gaji === null ? null : (float) $row->gaji;
        $isFurtherStudy = $category === 'Melanjutkan Pendidikan';
        $salaryAboveThreshold = ($salary !== null && $threshold !== null)
            ? $salary > $threshold
            : null;
        $beforeGraduation = match (mb_strtolower(trim((string) $row->bekerja_sebelum_lulus))) {
            'ya' => true,
            'tidak' => false,
            default => null,
        };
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
        $months = $this->resolveWaitMonths($row, $beforeGraduation);
        $weight = $this->resolveWeight($category, $beforeGraduation, $months, $salaryAboveThreshold, $row);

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
        $status = mb_strtolower((string) ($row->profile_career_status ?: $row->status_karier));

        if ($this->isNotWorkingStatus($status)) {
            return 'Tidak memenuhi klasifikasi';
        }

        $positionValue = $row->posisi_wiraswasta;
        if ($positionValue === null && (str_contains($status, 'wiraswasta') || str_contains($status, 'wirausaha'))) {
            $positionValue = $row->posisi_jabatan;
        }
        $position = mb_strtolower((string) $positionValue);
        $hasWorkProfile = filled($row->profile_company_name)
            || filled($row->posisi_jabatan)
            || filled($row->bidang_pekerjaan)
            || filled($row->divisi);

        if (str_contains($position, 'freelance') || str_contains($position, 'konsultan mandiri') || str_contains($position, 'pekerja lepas')) {
            return 'Freelancer';
        }

        if (str_contains($position, 'founder') || str_contains($position, 'co-founder')) {
            return 'Founder / Co-Founder';
        }

        if (str_contains($status, 'wiraswasta') || str_contains($status, 'wirausaha')) {
            return 'Wirausaha Lainnya';
        }

        if (str_contains($status, 'bekerja') || str_contains($status, 'pekerja') || str_contains($status, 'karyawan')) {
            return 'Karyawan';
        }

        if (str_contains($status, 'pendidikan')) {
            $posisiJabatan = mb_strtolower((string) $row->posisi_jabatan);
            $isStudyRole = str_contains($posisiJabatan, 'mahasiswa')
                || str_contains($posisiJabatan, 'pascasarjana')
                || str_contains($posisiJabatan, 'awardee')
                || str_contains($posisiJabatan, 'beasiswa');
            $compName = mb_strtolower((string) $row->profile_company_name);
            $isCampus = str_contains($compName, 'universitas')
                || str_contains($compName, 'sekolah pascasarjana')
                || str_contains($compName, 'institut')
                || str_contains($compName, 'politeknik');

            $hasRealWorkProfile = (! $isStudyRole && ! $isCampus) && (
                filled($row->profile_company_name)
                || filled($row->posisi_jabatan)
                || filled($row->bidang_pekerjaan)
                || filled($row->divisi)
            );

            if ($hasRealWorkProfile) {
                return 'Karyawan';
            }

            return 'Melanjutkan Pendidikan';
        }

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
     */
    private function isNotWorkingStatus(string $status): bool
    {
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
        if ($beforeGraduation !== null) {
            $value = $beforeGraduation ? $row->bulan_sebelum_lulus : $row->bulan_setelah_lulus;
            if (is_numeric($value)) {
                return (float) $value;
            }
        }

        // Jika belum ada nilai bulan dari kuesioner bekerja, hitung dari tanggal studi lanjut vs kelulusan
        $studyStart = $this->validStudyStart($row->tanggal_mulai_studi);
        if ($studyStart && $row->tanggal_lulus) {
            try {
                $start = Carbon::parse($studyStart);
                $graduated = Carbon::parse($row->tanggal_lulus);
                $diffDays = $graduated->diffInDays($start, false);
                if ($diffDays < 0) {
                    return 0.0;
                }

                return round($diffDays / 30.4375, 1);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Menerapkan bobot resmi untuk kategori pekerjaan dan studi lanjut.
     *
     * @param  string  $category  Kategori karier kanonik.
     * @param  bool|null  $beforeGraduation  Status pekerjaan sebelum lulus.
     * @param  float|null  $months  Masa tunggu setelah atau sebelum lulus.
     * @param  bool  $salaryAboveThreshold  Gaji di atas 1,2× UMP.
     * @param  object  $row  Baris view lulusan untuk tanggal studi lanjut.
     * @return float Bobot, nol berarti tidak memenuhi kriteria.
     */
    private function resolveWeight(string $category, ?bool $beforeGraduation, ?float $months, ?bool $salaryAboveThreshold, object $row): float
    {
        // Hitung kelayakan bobot studi lanjut jika ada data tanggal mulai studi (sebelum lulus atau maksimal 1 tahun setelah lulus)
        $studyWeight = 0.0;
        $studyStart = $this->validStudyStart($row->tanggal_mulai_studi);
        if ($studyStart && $row->tanggal_lulus) {
            try {
                $start = Carbon::parse($studyStart);
                $graduated = Carbon::parse($row->tanggal_lulus);
                if ($start->lessThan($graduated->copy()->addYear())) {
                    $studyWeight = (float) config('iku.s1.weights.study_continuation', 0.6);
                }
            } catch (\Throwable) {
                $studyWeight = 0.0;
            }
        }

        if ($category === 'Melanjutkan Pendidikan') {
            return $studyWeight;
        }

        $workWeight = 0.0;
        if ($beforeGraduation !== null && $months !== null && $months >= 0 && $salaryAboveThreshold !== null && $months < 12) {
            $weights = config('iku.s1.weights', []);

            if ($beforeGraduation) {
                $workWeight = $salaryAboveThreshold
                    ? (float) ($weights['before_graduation_above_ump'] ?? 1.0)
                    : (float) ($weights['before_graduation_below_ump'] ?? 0.6);
            } else {
                $short = $months < 6;
                $high = $salaryAboveThreshold;

                if ($category === 'Founder / Co-Founder') {
                    $workWeight = $short && $high
                        ? (float) ($weights['founder_after_under_6_above_ump'] ?? 1.2)
                        : (! $short && $high
                            ? (float) ($weights['founder_after_6_plus_above_ump'] ?? 1.0)
                            : ($short
                                ? (float) ($weights['founder_after_under_6_below_ump'] ?? 0.8)
                                : (float) ($weights['founder_after_6_plus_below_ump'] ?? 0.6)));
                } elseif ($category === 'Freelancer') {
                    $workWeight = $short && $high
                        ? (float) ($weights['freelancer_after_under_6_above_ump'] ?? 0.5)
                        : (! $short && $high
                            ? (float) ($weights['freelancer_after_6_plus_above_ump'] ?? 0.4)
                            : ($short
                                ? (float) ($weights['freelancer_after_under_6_below_ump'] ?? 0.3)
                                : (float) ($weights['freelancer_after_6_plus_below_ump'] ?? 0.2)));
                } elseif ($category === 'Wirausaha Lainnya') {
                    $workWeight = 0.0;
                } else {
                    // Kategori Karyawan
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

        // Ambil bobot tertinggi yang memenuhi syarat (prinsip highest valid weight)
        return max($workWeight, $studyWeight);
    }

    /**
     * Menjelaskan formula capaian berbobot dan status konfirmasi aturan.
     *
     * @return array<string, string>
     */
    private function outcomeMethodology(): array
    {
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
        if ($validCount === 0) {
            return ['key' => 'unavailable', 'label' => 'Abu-abu: tidak berbobot', 'color' => '#CBD5E1'];
        }

        if ($percentage >= 50) {
            return ['key' => 'met', 'label' => 'Hijau: ≥ 50%', 'color' => '#0D542B'];
        }

        if ($percentage >= 30) {
            return ['key' => 'warning', 'label' => 'Kuning: 30%–<50%', 'color' => '#D97706'];
        }

        return ['key' => 'danger', 'label' => 'Merah: <30%', 'color' => '#DC2626'];
    }
}
