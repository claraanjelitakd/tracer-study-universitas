<?php

namespace App\Services\Dashboard;

use App\Models\KuesionerSection;
use App\Models\KuesionerSectionPertanyaan;
use App\Models\Perusahaan;
use App\Models\Prodi;
use App\Services\Analytics\TracerAnalyticsService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menyediakan kontrak data dashboard yang sama untuk role pengelola tracer study.
 *
 * Service ini hanya membaca view audit dan tabel master yang diperlukan. Scope
 * prodi atau fakultas diterapkan sebelum agregasi agar angka dan daftar yang
 * ditampilkan pada dashboard tidak melewati kewenangan role yang sedang login.
 */
class RoleDashboardDataService
{
    /** Batas bawah warna kuning; di bawahnya status merah. */
    private const RESPONSE_RATE_YELLOW_THRESHOLD = 50.0;

    /**
     * Menginisialisasi service analitik tracer untuk membaca target response rate dinamis.
     */
    public function __construct(private TracerAnalyticsService $tracerAnalytics) {}

    /**
     * Membentuk data dashboard berdasarkan lingkup universitas, fakultas, atau prodi.
     *
     * @return array<string, mixed>
     */
    public function build(string $scope, ?int $scopeId = null, ?string $requestedYear = null): array
    {
        // Sumber data utama: SQL view `v_alumni_audit_rekap` (dibuat di migration `create_v_alumni_audit_rekap_view.php`).
        // Rumus persentase:
        // - Response rate univ = (jumlah baris `is_complete_univ = 1` / total baris scope) * 100
        // - Kelengkapan profil = (jumlah baris `is_profile_complete = 1` / total baris scope) * 100
        // - Target response rate diambil dari `TracerAnalyticsService::resolveTargetResponseRate()` (tabel `kuesioner`).
        // Muat daftar tahun lulus tersedia (termasuk 'ALL' untuk Semua Tahun), tentukan tahun aktif, dan data audit sesuai scope role.
        $availableYears = $this->availableYears();
        $selectedYear = $this->resolveYear($requestedYear, $availableYears);
        $targetResponseRate = $this->tracerAnalytics->resolveTargetResponseRate($selectedYear);
        $auditRows = $this->scopedAuditQuery($scope, $scopeId, $selectedYear)->get();
        $prodis = $this->scopedProdis($scope, $scopeId);
        $prodiIds = $prodis->pluck('kode_prodi')->all();

        // Hitung statistik populasi, responden selesai kuesioner univ, response rate, serta kelengkapan profil.
        $totalAlumni = $auditRows->count();
        $totalRespondents = $auditRows->where('is_complete_univ', 1)->count();
        $responseRate = $this->percentage($totalRespondents, $totalAlumni);
        $profileComplete = $auditRows->where('is_profile_complete', 1)->count();
        $universityComplete = $auditRows->where('is_complete_univ', 1)->count();
        $overallComplete = $auditRows
            ->where('is_profile_complete', 1)
            ->where('is_complete_univ', 1)
            ->count();

        // Hitung jumlah pertanyaan & section sesuai scope ('prodi' vs 'univ').
        $totalQuestions = $scope === 'prodi'
            ? KuesionerSectionPertanyaan::whereHas('section', fn ($q) => $q->where('target', 'prodi')->where('kode_prodi', $scopeId))->distinct('pertanyaan_id')->count('pertanyaan_id')
            : KuesionerSectionPertanyaan::whereHas('section', fn ($q) => $q->where('target', 'univ'))->distinct('pertanyaan_id')->count('pertanyaan_id');
        $totalSections = $scope === 'prodi'
            ? KuesionerSection::where('target', 'prodi')->where('kode_prodi', $scopeId)->count()
            : KuesionerSection::where('target', 'univ')->count();

        // Hitung perusahaan yang masih berstatus 'Menunggu Verifikasi' dalam wewenang role aktif.
        $pendingCompaniesQuery = Perusahaan::where('status_verifikasi', 'Menunggu Verifikasi');
        if ($scope === 'prodi') {
            $pendingCompaniesQuery->where('created_by_kode_prodi', $scopeId);
        } elseif ($scope === 'fakultas') {
            $pendingCompaniesQuery->whereIn('created_by_kode_prodi', $prodiIds);
        }

        // Hitung jumlah alumni yang sudah memiliki URL atau username LinkedIn.
        $totalLinkedIn = $auditRows->filter(function (object $row): bool {
            return ! empty($row->linkedin_url) || ! empty($row->linkedin_username);
        })->count();

        return [
            'availableYears' => $availableYears,
            'selectedYear' => $selectedYear,
            'stats' => [
                'total_alumni' => $totalAlumni,
                'total_responden' => $totalRespondents,
                'response_rate' => $responseRate,
                'response_rate_target' => $targetResponseRate,
                'response_rate_status' => $this->responseRateStatus($responseRate, $targetResponseRate),
                'total_prodi' => $prodis->count(),
                'total_linkedin' => $totalLinkedIn,
                'total_pertanyaan' => $totalQuestions,
                'total_sections' => $totalSections,
                'total_pending_perusahaan' => $pendingCompaniesQuery->count(),
            ],
            'completionMetrics' => [
                'population' => $totalAlumni,
                'profile' => $this->completionMetric('Profil Alumni', $profileComplete, $totalAlumni),
                'university_questionnaire' => $this->completionMetric('Kuesioner Universitas', $universityComplete, $totalAlumni),
                'profile_and_university' => $this->completionMetric('Profil dan Kuesioner Universitas', $overallComplete, $totalAlumni),
            ],
            'companySummary' => $this->buildCompanySummary($auditRows),
            'prodiSummaries' => $this->buildProdiSummaries($prodis, $auditRows, $targetResponseRate),
            'recentAlumni' => $this->buildRecentAlumni($auditRows),
            'sectionsList' => $this->buildSections($scope, $scopeId),
        ];
    }

    /**
     * Mengambil tahun lulusan yang tersedia dan selalu menyertakan tahun berjalan.
     * Menggunakan tabel canonical data_akademik untuk performa instan tanpa membebani kalkulasi view audit.
     *
     * @return array<int, string>
     */
    private function availableYears(): array
    {
        $years = DB::table('data_akademik')
            ->whereNotNull('tahun_lulus')
            ->distinct()
            ->pluck('tahun_lulus')
            ->filter()
            ->map(fn (mixed $year): string => (string) $year)
            ->unique()
            ->push((string) now()->year)
            ->sortDesc()
            ->values()
            ->all();

        return array_values(array_unique(['ALL', ...$years]));
    }

    /**
     * Menentukan tahun aktif yang valid untuk filter dashboard.
     *
     * @param  array<int, string>  $availableYears
     */
    private function resolveYear(?string $requestedYear, array $availableYears): string
    {
        $defaultYear = (string) now()->year;
        $year = $requestedYear ?: $defaultYear;

        return in_array($year, $availableYears, true) ? $year : $defaultYear;
    }

    /**
     * Membuat query sumber audit dengan scope role dan tahun yang telah dipilih.
     */
    private function scopedAuditQuery(string $scope, ?int $scopeId, string $selectedYear): Builder
    {
        return DB::table('v_alumni_audit_rekap')
            ->when($selectedYear !== 'ALL', fn ($query) => $query->where('tahun_lulus', $selectedYear))
            ->when($scope === 'prodi', fn ($query) => $query->where('kode_prodi', $scopeId))
            ->when($scope === 'fakultas', fn ($query) => $query->where('kode_fakultas', $scopeId));
    }

    /**
     * Mengambil daftar program studi yang berada dalam scope dashboard.
     */
    private function scopedProdis(string $scope, ?int $scopeId): Collection
    {
        return Prodi::query()
            ->when($scope === 'prodi', fn ($query) => $query->whereKey($scopeId))
            ->when($scope === 'fakultas', fn ($query) => $query->where('kode_fakultas', $scopeId))
            ->orderBy('kode_prodi')
            ->get();
    }

    /**
     * Membuat ringkasan partisipasi per program studi dari baris audit yang telah scope.
     *
     * @param  Collection<int, object>  $auditRows
     * @return Collection<int, array<string, mixed>>
     */
    private function buildProdiSummaries(Collection $prodis, Collection $auditRows, float $targetResponseRate): Collection
    {
        return $prodis->map(function (Prodi $prodi) use ($auditRows, $targetResponseRate): array {
            $rows = $auditRows->where('kode_prodi', $prodi->kode_prodi);
            $total = $rows->count();
            $respondents = $rows->where('is_complete_univ', 1)->count();
            $rate = $this->percentage($respondents, $total);

            return [
                'kode_prodi' => $prodi->kode_prodi,
                'nama_prodi' => $prodi->nama_prodi,
                'total_alumni' => $total,
                'total_responden' => $respondents,
                'response_rate' => $rate,
                'response_rate_status' => $this->responseRateStatus($rate, $targetResponseRate),
            ];
        });
    }

    /**
     * Membentuk ringkasan perusahaan tempat alumni dalam scope bekerja.
     *
     * Perhitungan hanya memakai perusahaan yang sudah terhubung pada biodata,
     * sehingga kartu dashboard tidak mencampur master perusahaan yang belum
     * dipakai oleh alumni dalam tahun filter aktif.
     *
     * @param  Collection<int, object>  $auditRows
     * @return array{total_companies: int, mapped_alumni: int, unmapped_alumni: int, top_company: array<string, mixed>|null, top_companies: array<int, array<string, mixed>>}
     */
    private function buildCompanySummary(Collection $auditRows): array
    {
        $companies = $auditRows
            ->filter(fn (object $row): bool => ! empty($row->perusahaan_id) && ! empty($row->nama_perusahaan))
            ->groupBy('perusahaan_id')
            ->map(function (Collection $rows, mixed $companyId): array {
                $first = $rows->first();

                return [
                    'id' => (int) $companyId,
                    'name' => (string) $first->nama_perusahaan,
                    'alumni_count' => $rows->count(),
                ];
            })
            ->sort(function (array $first, array $second): int {
                return $second['alumni_count'] <=> $first['alumni_count']
                    ?: strcmp(mb_strtolower($first['name']), mb_strtolower($second['name']));
            })
            ->values();

        $topCompanies = $companies->take(5)->values()->all();

        return [
            'total_companies' => $companies->count(),
            'mapped_alumni' => $companies->sum('alumni_count'),
            'unmapped_alumni' => $auditRows->whereNull('perusahaan_id')->count(),
            'top_company' => $topCompanies[0] ?? null,
            'top_companies' => $topCompanies,
        ];
    }

    /**
     * Membatasi pratinjau alumni agar dashboard tetap ringan dan interaktif.
     *
     * @param  Collection<int, object>  $auditRows
     * @return Collection<int, array<string, mixed>>
     */
    private function buildRecentAlumni(Collection $auditRows): Collection
    {
        return $auditRows
            ->sortByDesc('biodata_id')
            ->take(8)
            ->values()
            ->map(function (object $alumni): array {
                return [
                    'id' => $alumni->biodata_id,
                    'nim' => $alumni->nim ?? '-',
                    'nama' => $alumni->nama ?? 'Mahasiswa',
                    'prodi' => $alumni->nama_prodi ?? '-',
                    'tahun_lulus' => $alumni->tahun_lulus ?? '-',
                    'has_responded' => ((int) ($alumni->answered_mandatory_univ ?? 0)) > 0,
                    'has_linkedin' => ! empty($alumni->linkedin_url) || ! empty($alumni->linkedin_username),
                    'is_profile_complete' => (bool) ($alumni->is_profile_complete ?? false),
                    'is_univ_complete' => (bool) ($alumni->is_complete_univ ?? false),
                ];
            });
    }

    /**
     * Menyediakan struktur section khusus prodi bila memang tersedia.
     *
     * @return Collection<int, array<string, mixed>>|array<int, mixed>
     */
    private function buildSections(string $scope, ?int $scopeId): Collection|array
    {
        if ($scope !== 'prodi' || ! $scopeId) {
            return [];
        }

        return KuesionerSection::where('target', 'prodi')
            ->where('kode_prodi', $scopeId)
            ->withCount('sectionPertanyaan')
            ->orderBy('order')
            ->get()
            ->map(fn (KuesionerSection $section): array => [
                'id' => $section->id,
                'title' => $section->judul,
                'questions_count' => $section->section_pertanyaan_count,
            ]);
    }

    /**
     * Menghitung persentase dengan pembagi aman saat populasi kosong.
     */
    private function percentage(int $numerator, int $denominator): float
    {
        return $denominator > 0 ? round(($numerator / $denominator) * 100, 1) : 0;
    }

    /**
     * Menentukan status warna response rate untuk indikator visual dashboard.
     *
     * Hijau mengikuti target response rate kuesioner (menu Pertanyaan, tab Kuesioner).
     * Kuning dimulai dari 50%, kecuali target lebih rendah dari 50%.
     *
     * @return array{code: string, label: string}
     */
    public function responseRateStatus(float $rate, float $targetResponseRate): array
    {
        $yellowThreshold = min(self::RESPONSE_RATE_YELLOW_THRESHOLD, $targetResponseRate);
        $yellowLabel = $this->formatPercentLabel($yellowThreshold);
        $targetLabel = $this->formatPercentLabel($targetResponseRate);

        if ($rate >= $targetResponseRate) {
            return ['code' => 'green', 'label' => "{$targetLabel} atau lebih"];
        }

        if ($rate >= $yellowThreshold) {
            return ['code' => 'yellow', 'label' => "{$yellowLabel} hingga kurang dari {$targetLabel}"];
        }

        return ['code' => 'red', 'label' => "Di bawah {$yellowLabel}"];
    }

    /**
     * Memformat persentase untuk label status, misalnya 50 menjadi "50%" dan 62.5 menjadi "62,5%".
     */
    private function formatPercentLabel(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, ',', ''), '0'), ',').'%';
    }

    /**
     * Membentuk metrik kelengkapan yang dipakai semua role.
     *
     * @return array{label: string, completed_count: int, population: int, percentage: float}
     */
    private function completionMetric(string $label, int $completedCount, int $population): array
    {
        return [
            'label' => $label,
            'completed_count' => $completedCount,
            'population' => $population,
            'percentage' => $this->percentage($completedCount, $population),
        ];
    }
}
