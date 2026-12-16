<?php

// Mendefinisikan namespace service analitik agar terstruktur di bawah App\Services\Analytics.

namespace App\Services\Analytics;

// Mengimpor model Kuesioner untuk membaca target response rate dari tabel `kuesioner`.
use App\Models\Kuesioner;
// Mengimpor model Prodi untuk mengambil daftar master program studi dari tabel `prodi`.
use App\Models\Prodi;
// Mengimpor parser khusus F3 untuk menormalisasi jawaban waktu mulai mencari kerja.
use App\Services\Kuesioner\F3AnswerParser;
// Mengimpor Collection Laravel untuk manipulasi data array/koleksi secara fungsional.
use Illuminate\Support\Collection;
// Mengimpor Facade DB untuk menjalankan query langsung ke tabel dan SQL view analitik.
use Illuminate\Support\Facades\DB;

/**
 * Menyediakan dataset analitik Tracer Study untuk halaman analitik Superadmin.
 *
 * Service ini membentuk payload satu indikator dari database read-model kanonik.
 * Ia tidak menyimpan data baru; proyeksi umum berasal dari view, sedangkan
 * normalisasi format jawaban khusus dilakukan oleh parser backend terkait.
 */
class TracerAnalyticsService
{
    /**
     * Dependensi formula IKU S1 yang membaca read-model akademik dan tracer.
     * Injeksi dilakukan otomatis oleh Laravel Service Container (dependency injection).
     */
    public function __construct(
        // Service khusus untuk menghitung indikator IKU S1 (AEE, Outcome Berbobot, Audit UMP).
        private IkuS1AnalyticsService $ikuS1Analytics,
        // Parser untuk memecah teks/JSON jawaban F3 menjadi fase dan bulan tunggu.
        private F3AnswerParser $f3AnswerParser,
    ) {}

    /** Sentinel filter value that includes every available graduation year. */
    // Nilai konstanta 'ALL' dipakai sebagai penanda filter "semua tahun / semua angkatan".
    private const ALL_YEARS = 'ALL';

    /**
     * Kode pertanyaan yang dipakai untuk indikator analitik tahap pertama.
     * Digunakan oleh responsesByAlumni() untuk membatasi query ke tabel `kuesioner_jawaban`.
     *
     * @var array<int, string>
     */
    private const ANALYTICS_QUESTION_CODES = [
        // F3: waktu mulai cari kerja, F4: cara cari kerja, F6/F7/F7A: lamaran/respons/wawancara, F8: status kerja, F10-F16: aktivitas/instansi/studi/keselarasan.
        'F3', 'F4', 'F6', 'F7', 'F7A', 'F8', 'F10', 'F11', 'F12',
        'F14', 'F15', 'F16', 'F502', 'F504', 'F506', 'F21', 'F22',
        // F23-F27: metode pembelajaran, F18b-F18d: detail studi lanjut.
        'F23', 'F24', 'F25', 'F26', 'F27', 'F18b', 'F18c', 'F18d',
        // F17a1-F17b7: pasangan kompetensi saat lulus (a) dan kebutuhan kerja (b) untuk 7 aspek.
        'F17a1', 'F17b1', 'F17a2', 'F17b2', 'F17a3', 'F17b3', 'F17a4',
        'F17b4', 'F17a5', 'F17b5', 'F17a6', 'F17b6', 'F17a7', 'F17b7',
    ];

    /**
     * Daftar grafik universitas yang tersedia pada halaman analitik terpilah.
     *
     * @var array<int, array{key: string, label: string, description: string}>
     */
    private const UNIVERSITY_CHARTS = [
        [
            'key' => 'wait_time',
            'label' => 'Waktu memperoleh pekerjaan',
            'description' => 'Median waktu dan daftar alumni yang lebih cepat, sama, atau lebih lama dari median.',
        ],
        [
            'key' => 'salary_vs_ump',
            'label' => 'Pendapatan per bulan dibandingkan 1,2× UMP',
            'description' => 'Perbandingan gaji alumni dengan ambang kewajaran 1,2 kali UMP provinsi tempat kerja.',
        ],
        [
            'key' => 'work_location',
            'label' => 'Sebaran wilayah kerja',
            'description' => 'Sebaran provinsi perusahaan tempat alumni bekerja, bukan alamat domisili alumni.',
            'visible' => false,
        ],
        [
            'key' => 'employment_status',
            'label' => 'Status pekerjaan dan IKU 1',
            'description' => 'Distribusi status alumni dari pertanyaan F8 dan indikator awal IKU 1.',
        ],
        [
            'key' => 'field_alignment',
            'label' => 'Hubungan bidang studi dengan pekerjaan',
            'description' => 'Distribusi tingkat hubungan bidang studi dengan pekerjaan dari pertanyaan F14.',
        ],
        [
            'key' => 'education_alignment',
            'label' => 'Keselarasan tingkat pendidikan per prodi',
            'description' => 'Perbandingan tingkat pendidikan yang dianggap sesuai untuk pekerjaan dari pertanyaan F15 antarprogram studi.',
        ],
        [
            'key' => 'education_alignment_university',
            'label' => 'Keselarasan tingkat pendidikan universitas',
            'description' => 'Komposisi tingkat pendidikan yang dianggap sesuai untuk pekerjaan dari pertanyaan F15 pada tingkat universitas.',
            'visible' => false,
        ],
        [
            'key' => 'response_rate',
            'label' => 'Response rate universitas',
            'description' => 'Perbandingan alumni terdata dan alumni yang mengisi kuesioner universitas.',
        ],
        [
            'key' => 'iku_s1_aee',
            'label' => 'AEE S1: Rasio kelulusan tepat waktu (maks. 4 tahun)',
            'description' => 'Populasi seluruh mahasiswa S1 dibandingkan dengan kelulusan tepat waktu (AEE maks. 4 tahun) per program studi.',
            'visual_plan' => 'Stacked bar horizontal AEE rasio kelulusan tepat waktu per prodi, segmen tepat waktu dibanding sisa denominator, dan tabel data.',
        ],
        [
            'key' => 'iku_s1_outcomes',
            'label' => 'IKU S1: bekerja, berwirausaha, atau studi lanjut',
            'description' => 'Persentase berbobot masa tunggu, 1,2× UMP, posisi usaha, dan studi lanjut maksimal satu tahun.',
            'visual_plan' => 'Batang bobot per kategori karier, ringkasan capaian, dan rincian formula per lulusan.',
        ],
        [
            'key' => 'iku_s1_ump_weighted',
            'label' => 'IKU S1: perbandingan UMP dan bobot',
            'description' => 'Rincian gaji dibandingkan 1,2 kali UMP, masa tunggu, role karier, dan bobot setiap responden.',
            'visual_plan' => 'Batang status UMP per role, tabel formula individu, dan metadata konfirmasi bobot.',
        ],
        [
            'key' => 'profile_completion',
            'label' => 'Kelengkapan profil alumni',
            'description' => 'Kelengkapan profil berdasarkan status audit profil pada tahun lulusan terpilih.',
            'visible' => false,
        ],
        [
            'key' => 'learning_methods',
            'label' => 'Penekanan metode pembelajaran',
            'description' => 'Median penilaian alumni atas metode pembelajaran program studi.',
            'visual_plan' => 'Radar skor metode, batang Likert, dan heatmap per program studi.',
        ],
        [
            'key' => 'job_search_start',
            'label' => 'Waktu mulai mencari pekerjaan',
            'description' => 'Distribusi waktu alumni mulai mencari pekerjaan setelah memperhatikan kategori sebelum atau sesudah lulus.',
            'visual_plan' => 'Stacked bar berbasis jumlah fase, distribusi rentang waktu, dan tabel ringkasan.',
        ],
        [
            'key' => 'job_search_methods',
            'label' => 'Cara mencari pekerjaan',
            'description' => 'Saluran yang digunakan alumni untuk mendapatkan pekerjaan.',
            'visual_plan' => 'Batang horizontal, treemap proporsi, dan heatmap program studi.',
        ],
        [
            'key' => 'application_pipeline',
            'label' => 'Lamaran, respons, dan wawancara',
            'description' => 'Hubungan IPK, jumlah lamaran, respons, wawancara, dan persentase konversi tahapan rekrutmen.',
            'visual_plan' => 'Scatter plot lamaran vs respons (warna IPK), scatter plot respons vs wawancara (warna IPK), dan diagram batang horizontal konversi tahapan.',
        ],
        [
            'key' => 'job_search_activity',
            'label' => 'Aktivitas mencari pekerjaan',
            'description' => 'Status aktivitas pencarian pekerjaan dalam empat minggu terakhir.',
            'visual_plan' => 'Donut proporsi, batang bertumpuk, dan heatmap program studi.',
        ],
        [
            'key' => 'workplace_type',
            'label' => 'Jenis tempat kerja',
            'description' => 'Distribusi jenis perusahaan, instansi, atau institusi tempat alumni bekerja.',
            'visual_plan' => 'Treemap kategori, donut proporsi, dan perbandingan program studi.',
        ],
        [
            'key' => 'further_study',
            'label' => 'Studi lanjut dan sumber biaya',
            'description' => 'Sumber pembiayaan studi lanjut yang dilaporkan alumni.',
            'visual_plan' => 'Sankey sumber biaya, batang proporsi, dan tabel studi lanjut.',
        ],
        [
            'key' => 'mismatch_reasons',
            'label' => 'Alasan ketidaksesuaian pekerjaan',
            'description' => 'Alasan alumni mengambil pekerjaan yang tidak sesuai dengan pendidikan.',
            'visual_plan' => 'Batang horizontal, treemap proporsi, dan heatmap program studi.',
        ],
        [
            'key' => 'competency_gap',
            'label' => 'Gap kompetensi lulusan',
            'description' => 'Perbandingan kompetensi yang dikuasai saat lulus dan yang diperlukan di pekerjaan.',
            'visual_plan' => 'Batang rata-rata, radar kompetensi, dan heatmap gap.',
        ],
    ];

    // Pengali standar nasional untuk ambang gaji layak: 1,2 kali Upah Minimum Provinsi (UMP).
    private const SALARY_UMP_MULTIPLIER = 1.2;

    // Toleransi selisih (epsilon) dalam bulan untuk menganggap waktu tunggu alumni "sama dengan median".
    private const WAIT_TIME_MEDIAN_EPSILON = 0.01;

    /**
     * Kode pertanyaan yang dibaca dari satu view jawaban tracer kanonik (`v_analytics_tracer_answers`).
     *
     * View filter-tipis lama tetap dapat ada pada database lama, tetapi service
     * tidak lagi bergantung padanya agar sumber query indikator lebih mudah diaudit.
     *
     * @var array<string, array<int, string>>
     */
    private const QUESTION_CHART_CODES = [
        // Pemetaan key grafik -> daftar kode pertanyaan di tabel `kuesioner_pertanyaan`.
        'learning_methods' => ['F21', 'F22', 'F23', 'F24', 'F25', 'F26', 'F27'],
        'job_search_start' => ['F3'],
        'job_search_methods' => ['F4'],
        'application_pipeline' => ['F6', 'F7', 'F7A'],
        'job_search_activity' => ['F10'],
        'workplace_type' => ['F11'],
        'further_study' => ['F12', 'F18b', 'F18c', 'F18d'],
        'mismatch_reasons' => ['F16'],
        'competency_gap' => [
            // Pasangan F17a (saat lulus) dan F17b (kebutuhan kerja) untuk 7 dimensi kompetensi.
            'F17a1', 'F17b1', 'F17a2', 'F17b2', 'F17a3', 'F17b3',
            'F17a4', 'F17b4', 'F17a5', 'F17b5', 'F17a6', 'F17b6',
            'F17a7', 'F17b7',
        ],
    ];

    /**
     * Membangun seluruh dataset analitik berdasarkan tahun lulusan dan prodi.
     *
     * @return array<string, mixed>
     */
    public function build(?string $requestedYear = null, ?int $requestedUmpYear = null, ?string $prodiId = null): array
    {
        // Mengambil daftar tahun kelulusan yang tersedia di data akademik.
        $availableYears = $this->availableYears();
        // Menentukan tahun kelulusan aktif dari permintaan user atau default tahun terbaru.
        $selectedYear = $this->resolveYear($requestedYear, $availableYears);
        // Mengambil daftar tahun UMP yang tersedia di tabel master UMP.
        $availableUmpYears = $this->availableUmpYears();
        // Menentukan tahun UMP aktif yang cocok dengan filter tahun atau tahun terbaru.
        $selectedUmpYear = $this->resolveUmpYear($requestedUmpYear, $selectedYear, $availableUmpYears);

        // Mengambil baris data alumni beserta profil karier dan perusahaan sesuai filter tahun & prodi.
        $rows = $this->alumniRows($selectedYear, $prodiId);
        // Mengambil seluruh jawaban kuesioner dari alumni-alumni tersebut, dikelompokkan per biodata_id.
        $responses = $this->responsesByAlumni($rows->pluck('biodata_id')->map(fn (mixed $id): int => (int) $id)->all());
        // Mengambil data besaran UMP per provinsi untuk tahun UMP aktif (kosong jika tahun UMP null).
        $umpRows = $selectedUmpYear === null
            ? collect()
            : DB::table('ump')->where('tahun', $selectedUmpYear)->get(['kode_provinsi', 'besaran']);
        // Menghitung statistik perbandingan gaji alumni terhadap ambang 1,2x UMP provinsi.
        $salary = $this->salaryVsUmp($rows, $umpRows);

        // Mengembalikan bundel lengkap ringkasan eksekutif & seluruh indikator lama (kompatibilitas).
        return [
            // Objek `filters` berisi opsi dropdown dan nilai filter yang sedang terpilih.
            'filters' => [
                'available_years' => $availableYears, // Opsi tahun kelulusan untuk dropdown filter.
                'selected_year' => $selectedYear, // Tahun kelulusan yang sedang aktif.
                'available_ump_years' => $availableUmpYears, // Opsi tahun UMP untuk dropdown filter.
                'selected_ump_year' => $selectedUmpYear, // Tahun UMP yang sedang aktif.
                'selected_kode_prodi' => $prodiId, // Kode prodi yang sedang aktif (null = semua prodi).
                'prodis' => Prodi::query() // Daftar seluruh program studi urut kode prodi.
                    ->orderBy('kode_prodi') // Urutkan ascending berdasarkan kode_prodi.
                    ->get(['kode_prodi', 'nama_prodi']) // Ambil hanya kolom kode dan nama prodi.
                    ->map(fn (Prodi $prodi): array => [ // Bentuk ulang menjadi format {id, kode, nama} untuk UI.
                        'id' => $prodi->kode_prodi, // ID prodi memakai kode_prodi.
                        'kode' => $prodi->kode_prodi, // Kode prodi untuk value filter.
                        'nama' => $prodi->nama_prodi, // Nama prodi untuk label dropdown.
                    ])
                    ->values() // Reset indeks array agar menjadi JSON list berurutan.
                    ->all(), // Konversi Collection ke array PHP standar.
            ],
            'summary' => $this->summary($rows, $responses, $salary), // KPI ringkasan populasi & partisipasi.
            'response_by_prodi' => $this->responseByProdi($rows, $this->resolveTargetResponseRate($selectedYear)), // Response rate per prodi.
            'wait_time' => $this->waitTime($rows, $responses), // Statistik masa tunggu kerja.
            'salary_vs_ump' => $salary, // Statistik gaji vs UMP.
            'work_location' => $this->workLocation($rows), // Statistik sebaran lokasi kerja.
            'employment_status' => $this->employmentStatus($rows, $responses), // Statistik status pekerjaan.
            'definitions' => $this->definitions(), // Daftar definisi operasional & rumus.
        ];
    }

    /**
     * Mengambil satu grafik universitas beserta data detailnya.
     *
     * Pemisahan ini mencegah halaman memuat seluruh indikator, pertanyaan, dan
     * daftar detail ketika administrator hanya sedang membuka satu grafik.
     *
     * @return array<string, mixed>
     */
    public function buildUniversityChart(
        ?string $requestedChart,
        ?string $requestedYear = null,
        ?int $requestedUmpYear = null,
        ?string $prodiId = null,
        ?string $requestedAngkatan = null,
    ): array {
        $chartKey = $this->resolveChartKey($requestedChart); // Validasi key grafik (default ke 'response_rate' jika tidak valid).
        $availableYears = $this->availableYears(); // Daftar tahun lulus yang tersedia di database (`data_akademik`).
        $selectedYear = $this->resolveYear($requestedYear, $availableYears); // Tahun lulus aktif setelah divalidasi.
        $availableUmpYears = $this->availableUmpYears(); // Daftar tahun UMP yang tersedia di tabel `ump`.
        $selectedUmpYear = $this->resolveUmpYear($requestedUmpYear, $selectedYear, $availableUmpYears); // Tahun UMP aktif yang paling sesuai.
        $availableAngkatan = $this->availableAngkatan($selectedYear, $prodiId); // Daftar angkatan masuk aktif sesuai filter tahun lulus & prodi.
        $selectedAngkatan = $this->resolveAngkatan($requestedAngkatan, $availableAngkatan); // Angkatan aktif (default 'ALL').

        // Jika key termasuk paket IKU S1 (`iku_s1_aee`, `iku_s1_outcomes`, `iku_s1_ump_weighted`), delegasikan ke IkuS1AnalyticsService.
        if ($this->ikuS1Analytics->supports($chartKey)) {
            // Kembalikan payload khusus IKU S1 yang dibungkus kontrak standar GrafikUniv.vue.
            return $this->buildIkuChartPayload($chartKey, $selectedYear, $selectedUmpYear, $prodiId, $availableYears, $availableUmpYears, $availableAngkatan, $selectedAngkatan);
        }

        // Ambil baris data alumni/jawaban dari SQL view kanonik (`v_analytics_*`) sesuai filter indikator, tahun, prodi, dan angkatan.
        $rows = $this->analyticsRows($chartKey, $selectedYear, $selectedUmpYear, $prodiId, $selectedAngkatan);
        // Khusus `employment_status`, ambil detail jawaban tambahan (F18 studi lanjut, F11, F5B/F5C jabatan) dari `kuesioner_jawaban`.
        $responses = $chartKey === 'employment_status'
            ? $this->responsesByAlumni($rows->pluck('biodata_id')->all(), ['F8', 'F18a', 'F18b', 'F18c', 'F18d', 'F11', 'F5B', 'F5C', 'F2E', 'F2G'])
            : [];
        // Koleksi UMP kosong karena view `v_analytics_salary_ump` sudah melakukan join ke tabel `ump` di database.
        $umpRows = collect();

        // Arahkan perhitungan agregasi & pembentukan payload ke builder indikator masing-masing berdasarkan $chartKey.
        $chart = match ($chartKey) {
            'wait_time' => $this->waitTimeChart($rows, $responses), // Grafik masa tunggu kerja (F502/F506) & kuartil prodi.
            'salary_vs_ump' => $this->salaryChart($rows, $umpRows), // Grafik perbandingan gaji vs 1,2x UMP provinsi.
            'work_location' => $this->workLocationChart($rows), // Grafik sebaran provinsi perusahaan tempat kerja.
            'employment_status' => $this->employmentStatusChart($rows, $responses), // Grafik distribusi status F8 & IKU 1 awal.
            'field_alignment' => $this->alignmentChart($rows, $responses, 'F14', 'Hubungan bidang studi dengan pekerjaan'), // Keselarasan horizontal (F14).
            'education_alignment' => $this->alignmentChart(
                $rows,
                $responses,
                'F15',
                'Keselarasan tingkat pendidikan per program studi', // Keselarasan vertikal tingkat pendidikan (F15).
            ),
            'response_rate' => $this->responseRateChart($rows, $this->resolveTargetResponseRate($selectedYear)), // Partisipasi pengisian & batas Slovin.
            'profile_completion' => $this->profileCompletionChart($rows), // Audit kelengkapan kontak biodata alumni.
            'learning_methods', 'job_search_start', 'job_search_methods', 'application_pipeline',
            'job_search_activity', 'workplace_type', 'further_study', 'mismatch_reasons', 'competency_gap' => $this->questionChart($rows, $chartKey), // Indikator berbasis `v_analytics_tracer_answers`.
            default => throw new \LogicException('Grafik analitik tidak tersedia.'), // Pengaman jika ada key yang lolos validasi.
        };
        $populationCount = $this->populationCount($selectedYear, $prodiId, $selectedAngkatan); // Total populasi kohort (`biodata` JOIN `data_akademik`).
        // Gabungkan metadata rumus matematika, denominator, dan sumber tabel SQL untuk akordeon Metodologi di UI.
        $chart['methodology'] = array_merge(
            $chart['methodology'] ?? [],
            $this->chartMethodology($chartKey, $this->resolveTargetResponseRate($selectedYear), $selectedUmpYear),
        );
        // Tentukan status ketersediaan data ('available', 'no_population', 'not_applicable_or_unanswered', atau 'no_valid_answers').
        $chart['data_availability'] = $this->dataAvailability($chartKey, $chart, $populationCount);
        // Hitung jumlah responden unik (berdasarkan `biodata_id`) yang tercatat pada `records`.
        $validRespondentCount = collect($chart['records'] ?? [])
            ->pluck('biodata_id')
            ->filter()
            ->unique()
            ->count();
        // Lengkapi blok metadata audit yang dikirim ke GrafikUniv.vue.
        $chart['metadata'] = [
            'generated_at' => now()->toIso8601String(), // Timestamp ISO-8601 saat payload dibentuk.
            'population_count' => $populationCount, // Total populasi alumni pada filter aktif (N).
            'valid_respondent_count' => $validRespondentCount, // Jumlah responden unik yang datanya valid (n).
            'missing_count' => max($populationCount - $validRespondentCount, 0), // Selisih populasi yang belum memiliki data valid (N - n).
            'data_type' => $this->analyticsDataType($chartKey), // Tipe data statistik indikator (numerik, Likert, kategorikal, dll).
            'percentage_basis' => in_array($chartKey, ['job_search_methods', 'mismatch_reasons'], true) // Keterangan basis persentase untuk UI.
                ? 'Persentase responden dapat berjumlah lebih dari 100% karena pertanyaan menerima lebih dari satu pilihan.'
                : 'Setiap alumni dihitung satu kali pada kategori yang berlaku, kecuali jika metodologi menyatakan lain.',
        ];

        // Kembalikan struktur payload Inertia/JSON lengkap yang diterima oleh komponen `GrafikUniv.vue`.
        return [
            'filters' => [
                'available_years' => $availableYears, // Opsi filter tahun lulus.
                'selected_year' => $selectedYear, // Tahun lulus aktif.
                'available_ump_years' => $availableUmpYears, // Opsi filter tahun UMP.
                'selected_ump_year' => $selectedUmpYear, // Tahun UMP aktif.
                'available_angkatan' => $availableAngkatan, // Opsi filter angkatan masuk.
                'selected_angkatan' => $selectedAngkatan, // Angkatan masuk aktif.
                'selected_kode_prodi' => $prodiId, // Kode prodi aktif (null = semua prodi).
                'prodis' => Prodi::query() // Daftar prodi urut kode_prodi untuk dropdown filter.
                    ->orderBy('kode_prodi')
                    ->get(['kode_prodi', 'nama_prodi'])
                    ->map(fn (Prodi $prodi): array => [
                        'id' => $prodi->kode_prodi,
                        'kode' => $prodi->kode_prodi,
                        'nama' => $prodi->nama_prodi,
                    ])
                    ->values()
                    ->all(),
            ],
            'chart_options' => $this->universityChartOptions(), // Daftar menu tab grafik yang aktif (visible != false).
            'selected_chart' => $chartKey, // Key grafik yang sedang aktif.
            'chart' => $chart, // Payload utama grafik (summary, series, prodi_series, records, methodology, metadata).
        ];
    }

    /**
     * Menyediakan metadata grafik untuk navigasi dan dokumentasi UI.
     *
     * @return array<int, array{key: string, label: string, description: string}>
     */
    public function universityChartOptions(): array
    {
        // Mengambil daftar konstanta UNIVERSITY_CHARTS dan menyaring keluar grafik yang ditandai visible = false.
        return collect(self::UNIVERSITY_CHARTS)
            ->reject(fn (array $chart): bool => ($chart['visible'] ?? true) === false)
            ->values()
            ->all();
    }

    /**
     * Membungkus payload IKU S1 ke kontrak halaman grafik universitas.
     *
     * @param  string  $chartKey  Kunci indikator IKU.
     * @param  string  $selectedYear  Tahun filter global halaman.
     * @param  int|null  $selectedUmpYear  Tahun UMP aktif.
     * @param  int|null  $prodiId  Filter prodi opsional.
     * @param  array<int, string>  $availableYears  Tahun filter yang tersedia.
     * @param  array<int, int>  $availableUmpYears  Tahun UMP yang tersedia.
     * @return array<string, mixed> Payload Inertia/JSON untuk grafik IKU.
     */
    private function buildIkuChartPayload(
        string $chartKey,
        string $selectedYear,
        ?int $selectedUmpYear,
        ?string $prodiId,
        array $availableYears,
        array $availableUmpYears,
        array $availableAngkatan = [self::ALL_YEARS],
        string $selectedAngkatan = self::ALL_YEARS,
    ): array {
        // Mendelegasikan perhitungan ke IkuS1AnalyticsService sesuai kunci grafik IKU yang diminta.
        $chart = match ($chartKey) {
            'iku_s1_aee' => $this->ikuS1Analytics->buildAeeChart($selectedYear, $prodiId, $selectedAngkatan), // IKU AEE.
            'iku_s1_ump_weighted' => $this->ikuS1Analytics->buildUmpWeightedChart($selectedUmpYear, $selectedYear, $prodiId, $selectedAngkatan), // Audit UMP & masa tunggu.
            default => $this->ikuS1Analytics->buildOutcomeChart($selectedUmpYear, $selectedYear, $prodiId, $selectedAngkatan), // IKU 1.1 Outcome Berbobot.
        };
        // Mengambil total populasi S1 dari summary hasil perhitungan IKU.
        $populationCount = (int) ($chart['summary']['population'] ?? 0);
        // Menentukan jumlah responden valid (untuk IKU 1.1/UMP pakai valid_respondents, untuk AEE pakai eligible_count).
        $validRespondentCount = in_array($chartKey, ['iku_s1_outcomes', 'iku_s1_ump_weighted'], true)
            ? (int) ($chart['summary']['valid_respondents'] ?? 0) // Responden S1 dengan kategori outcome valid.
            : (int) ($chart['summary']['eligible_count'] ?? 0); // Lulusan S1 tepat waktu (AEE <= 4 tahun).
        // Menghitung jumlah baris record individu yang tersedia untuk tabel detail.
        $recordCount = count($chart['records'] ?? []);
        // Menyiapkan pesan status ketersediaan data yang ramah pengguna sesuai jenis indikator IKU.
        $availabilityMessage = $recordCount > 0
            ? ($chartKey === 'iku_s1_aee'
                ? 'Data akademik lulusan S1 tersedia untuk perhitungan AEE.'
                : 'Data akademik S1 dan jawaban tracer valid tersedia untuk perhitungan.')
            : ($chartKey === 'iku_s1_aee'
                ? 'Belum ada data akademik lulusan S1 yang dapat dihitung.'
                : 'Belum ada data akademik atau jawaban tracer S1 yang dapat dihitung.');
        // Menyisipkan blok status ketersediaan data ke payload chart.
        $chart['data_availability'] = [
            'status' => $recordCount > 0 ? 'available' : 'no_population', // Status ketersediaan untuk empty-state UI.
            'population_count' => $populationCount, // Total populasi S1.
            'record_count' => $recordCount, // Jumlah baris detail alumni.
            'message' => $availabilityMessage, // Pesan informatif untuk pengguna.
        ];
        // Menyisipkan metadata audit waktu generasi & jenis data ke payload chart.
        $chart['metadata'] = [
            'generated_at' => now()->toIso8601String(), // Waktu generasi payload.
            'population_count' => $populationCount, // Populasi total S1.
            'valid_respondent_count' => $validRespondentCount, // Jumlah responden/lulusan valid.
            'missing_count' => max($populationCount - $validRespondentCount, 0), // Sisa populasi yang tidak masuk hitungan valid.
            'data_type' => $chartKey === 'iku_s1_aee' // Deskripsi tipe data statistik.
                ? 'Populasi akademik dan status kelulusan'
                : ($chartKey === 'iku_s1_ump_weighted' ? 'Perbandingan UMP dan bobot per role karier' : 'Numerik berbobot berdasarkan kategori karier'),
            'percentage_basis' => 'Formula dihitung di service backend berdasarkan read-model IKU; Vue hanya menyajikan hasil.',
        ];

        // Mengembalikan kontrak payload standar halaman GrafikUniv.vue.
        return [
            'filters' => [
                'available_years' => $availableYears, // Opsi tahun lulus.
                'selected_year' => $selectedYear, // Tahun lulus terpilih.
                'available_ump_years' => $availableUmpYears, // Opsi tahun UMP.
                'selected_ump_year' => $selectedUmpYear, // Tahun UMP terpilih.
                'available_angkatan' => $availableAngkatan, // Opsi angkatan masuk.
                'selected_angkatan' => $selectedAngkatan, // Angkatan masuk terpilih.
                'selected_kode_prodi' => $prodiId, // Kode prodi terpilih.
                'prodis' => Prodi::query() // Daftar prodi untuk filter dropdown.
                    ->orderBy('kode_prodi')
                    ->get(['kode_prodi', 'nama_prodi'])
                    ->map(fn (Prodi $prodi): array => [
                        'id' => $prodi->kode_prodi,
                        'kode' => $prodi->kode_prodi,
                        'nama' => $prodi->nama_prodi,
                    ])
                    ->values()
                    ->all(),
            ],
            'chart_options' => $this->universityChartOptions(), // Daftar tab grafik yang aktif.
            'selected_chart' => $chartKey, // Key grafik IKU yang sedang aktif.
            'chart' => $chart, // Payload grafik dari IkuS1AnalyticsService.
        ];
    }

    /**
     * Menjelaskan apakah indikator benar-benar kosong, tidak berlaku karena
     * percabangan, atau tersedia untuk dianalisis.
     *
     * @param  array<string, mixed>  $chart
     * @return array{status: string, population_count: int, record_count: int, message: string}
     */
    private function dataAvailability(string $chartKey, array $chart, int $populationCount): array
    {
        // Hitung jumlah record valid yang berhasil dibentuk untuk indikator ini.
        $recordCount = count($chart['records'] ?? []);
        // Jika ada minimal 1 record, tandai data tersedia ('available').
        if ($recordCount > 0) {
            return [
                'status' => 'available',
                'population_count' => $populationCount,
                'record_count' => $recordCount,
                'message' => 'Data valid tersedia dan masuk ke perhitungan indikator.',
            ];
        }

        // Jika populasi alumni pada filter aktif memang 0, tandai 'no_population'.
        if ($populationCount === 0) {
            return [
                'status' => 'no_population',
                'population_count' => 0,
                'record_count' => 0,
                'message' => 'Belum ada alumni pada tahun lulusan dan program studi yang dipilih.',
            ];
        }

        // Daftar indikator yang hanya muncul jika alumni melewati percabangan status tertentu (misal bekerja/studi lanjut).
        $branchDependent = in_array($chartKey, [
            'wait_time', 'job_search_start', 'job_search_methods', 'application_pipeline',
            'job_search_activity', 'workplace_type', 'further_study', 'mismatch_reasons',
        ], true);

        // Bedakan pesan antara indikator percabangan vs indikator umum yang belum dijawab.
        return [
            'status' => $branchDependent ? 'not_applicable_or_unanswered' : 'no_valid_answers',
            'population_count' => $populationCount,
            'record_count' => 0,
            'message' => $branchDependent
                ? 'Populasi tersedia, tetapi belum ada jawaban valid yang berlaku setelah percabangan pertanyaan.'
                : 'Populasi tersedia, tetapi belum ada jawaban valid untuk indikator ini.',
        ];
    }

    /**
     * Menjelaskan bentuk data indikator untuk metadata audit pada antarmuka.
     */
    private function analyticsDataType(string $chartKey): string
    {
        // Mengembalikan deskripsi jenis data statistik untuk ditampilkan di tab Metodologi.
        $dataType = match ($chartKey) {
            'wait_time', 'salary_vs_ump', 'application_pipeline' => 'Numerik kontinu atau diskrit',
            'iku_s1_aee' => 'Populasi akademik dengan status dan periode kelulusan',
            'iku_s1_ump_weighted' => 'Perbandingan UMP dan bobot per role karier',
            'iku_s1_outcomes' => 'Numerik berbobot berdasarkan kategori karier',
            'learning_methods', 'competency_gap' => 'Skala ordinal Likert',
            'job_search_methods', 'mismatch_reasons' => 'Kategorikal pilihan jamak',
            'work_location' => 'Kategorikal geografis',
            default => 'Kategorikal pilihan tunggal',
        };

        return $dataType;
    }

    /**
     * Mengambil tahun lulusan yang tersedia pada populasi analitik.
     *
     * Daftar tahun bersumber dari data, bukan menambahkan tahun kalender
     * berjalan secara sintetis. Dengan begitu filter tidak membuka kohort
     * kosong dan tidak menghasilkan opsi tahun duplikat.
     *
     * @return array<int, string>
     */
    private function availableYears(): array
    {
        // Mengambil seluruh tahun_lulus unik yang ada di tabel `data_akademik`, diurutkan dari terbaru ke terlama.
        $years = DB::table('data_akademik')
            ->whereNotNull('tahun_lulus') // Abaikan baris yang tahun lulusnya masih NULL.
            ->pluck('tahun_lulus') // Ambil kolom `tahun_lulus` saja.
            ->filter() // Buang nilai kosong/falsy.
            ->map(fn (mixed $year): string => (string) $year) // Konversi ke string agar seragam dengan konstanta 'ALL'.
            ->unique() // Hilangkan duplikasi tahun lulus.
            ->sortDesc() // Urutkan dari tahun terbaru ke terlama.
            ->values() // Reset indeks koleksi.
            ->all(); // Konversi ke array PHP.

        // Menambahkan opsi 'ALL' di urutan paling awal sebagai pilihan semua tahun.
        return [self::ALL_YEARS, ...$years];
    }

    /**
     * Mengambil daftar tahun angkatan masuk (tahun masuk) yang tersedia pada populasi akademik.
     *
     * @return array<int, string>
     */
    /**
     * Mengambil daftar angkatan masuk yang benar-benar aktif pada filter tahun lulus dan prodi terpilih.
     */
    private function availableAngkatan(?string $selectedYear = null, ?string $prodiId = null): array
    {
        // Mengambil angkatan_masuk unik dari alumni yang memiliki biodata aktif sesuai filter tahun lulus & prodi.
        $query = DB::table('biodata')
            ->join('data_akademik', 'data_akademik.nim', '=', 'biodata.nim')
            ->whereNotNull('data_akademik.angkatan_masuk');

        if ($selectedYear !== null && $selectedYear !== self::ALL_YEARS) {
            $query->where('data_akademik.tahun_lulus', (int) $selectedYear);
        }

        if (filled($prodiId)) {
            $query->where('biodata.kode_prodi', $prodiId);
        }

        $angkatan = $query
            ->distinct()
            ->orderByDesc('data_akademik.angkatan_masuk')
            ->pluck('data_akademik.angkatan_masuk')
            ->filter()
            ->map(fn (mixed $year): string => (string) $year)
            ->unique()
            ->values()
            ->all();

        // Menambahkan opsi 'ALL' di urutan paling awal.
        return [self::ALL_YEARS, ...$angkatan];
    }

    /**
     * Menentukan angkatan masuk aktif dengan default seluruh angkatan (ALL).
     *
     * @param  array<int, string>  $availableAngkatan
     */
    private function resolveAngkatan(?string $requestedAngkatan, array $availableAngkatan): string
    {
        // Rapikan input angkatan dari request (default 'ALL' jika kosong).
        $angkatan = trim((string) ($requestedAngkatan ?: self::ALL_YEARS));

        // Kembalikan angkatan jika valid ada di daftar; jika tidak, fallback ke 'ALL'.
        return in_array($angkatan, $availableAngkatan, true)
            ? $angkatan
            : self::ALL_YEARS;
    }

    /**
     * Menghitung denominator kohort langsung dari sumber akademik dan biodata.
     *
     * Query ini sengaja tidak memakai view indikator agar metadata populasi
     * tidak memicu evaluasi ulang jawaban tracer pada setiap permintaan.
     */
    private function populationCount(string $selectedYear, ?string $prodiId, string $selectedAngkatan = self::ALL_YEARS): int
    {
        // Menghitung total populasi alumni (N) dengan menggabungkan `biodata` dan `data_akademik` sesuai filter.
        return DB::table('biodata')
            ->join('data_akademik', 'data_akademik.nim', '=', 'biodata.nim') // Relasi 1-1 berdasarkan NIM mahasiswa/alumni.
            ->when($selectedYear !== self::ALL_YEARS, fn ($query) => $query->where('data_akademik.tahun_lulus', $selectedYear)) // Filter tahun lulus jika bukan 'ALL'.
            ->when($prodiId, fn ($query) => $query->where('biodata.kode_prodi', $prodiId)) // Filter kode program studi jika dipilih.
            ->when($selectedAngkatan !== self::ALL_YEARS, fn ($query) => $query->where('data_akademik.angkatan_masuk', (int) $selectedAngkatan)) // Filter angkatan masuk jika bukan 'ALL'.
            ->count(); // Kembalikan jumlah baris populasi.
    }

    /**
     * Mengambil tahun UMP yang tersedia di master wilayah.
     *
     * @return array<int, int>
     */
    private function availableUmpYears(): array
    {
        // Mengambil daftar tahun UMP unik dari tabel `ump`, urut terbaru ke terlama.
        return DB::table('ump')
            ->whereNotNull('tahun') // Pastikan kolom tahun tidak NULL.
            ->orderByDesc('tahun') // Urutkan dari tahun UMP terbaru.
            ->distinct() // Ambil tahun yang unik saja.
            ->pluck('tahun') // Ekstrak kolom `tahun`.
            ->map(fn (mixed $year): int => (int) $year) // Casting ke integer.
            ->values() // Reset indeks.
            ->all(); // Kembalikan sebagai array integer.
    }

    /**
     * Menentukan tahun lulusan aktif dengan default tahun data terbaru.
     *
     * @param  array<int, string>  $availableYears
     */
    private function resolveYear(?string $requestedYear, array $availableYears): string
    {
        // Cari tahun data terbaru (elemen pertama selain 'ALL') sebagai tahun default.
        $defaultYear = collect($availableYears)
            ->reject(fn (string $availableYear): bool => $availableYear === self::ALL_YEARS)
            ->first() ?? self::ALL_YEARS;
        // Gunakan tahun dari request jika ada, jika tidak pakai defaultYear.
        $year = $requestedYear ?: $defaultYear;

        // Pastikan tahun yang dipilih benar-benar ada di daftar tahun tersedia.
        if (in_array($year, $availableYears, true)) {
            return $year;
        }

        // Fallback ke elemen pertama (biasanya 'ALL') jika tahun request tidak valid.
        return $availableYears[0] ?? self::ALL_YEARS;
    }

    /**
     * Menentukan tahun UMP aktif dan menghindari perbandingan dengan tahun yang tidak tersedia.
     *
     * @param  array<int, int>  $availableUmpYears
     */
    private function resolveUmpYear(?int $requestedUmpYear, string $selectedYear, array $availableUmpYears): ?int
    {
        // Jika tabel UMP kosong, kembalikan null.
        if ($availableUmpYears === []) {
            return null;
        }

        // Jika user memilih tahun UMP spesifik yang valid, pakai tahun tersebut.
        if ($requestedUmpYear !== null && in_array($requestedUmpYear, $availableUmpYears, true)) {
            return $requestedUmpYear;
        }

        // Jika tahun lulus yang dipilih ada di daftar tahun UMP, samakan; jika tidak, pakai tahun UMP terbaru.
        return in_array((int) $selectedYear, $availableUmpYears, true)
            ? (int) $selectedYear
            : $availableUmpYears[0];
    }

    /**
     * Menjamin hanya kunci grafik yang dikenal yang dapat diminta melalui URL.
     */
    private function resolveChartKey(?string $requestedChart): string
    {
        $requestedChart = trim((string) $requestedChart);

        // Mengambil seluruh daftar key grafik resmi dari konstanta UNIVERSITY_CHARTS.
        $availableKeys = array_column(self::UNIVERSITY_CHARTS, 'key');

        // Kembalikan key jika valid, atau fallback ke grafik pertama ('response_rate').
        return in_array($requestedChart, $availableKeys, true)
            ? $requestedChart
            : 'response_rate';
    }

    /**
     * Mengambil hanya view analitik yang dibutuhkan indikator aktif.
     *
     * View ini menjaga proyeksi dan normalisasi data tetap berada di database,
     * sementara service hanya bertugas membentuk metadata, statistik agregat, dan payload UI.
     *
     * @return Collection<int, object>
     */
    private function analyticsRows(string $chartKey, string $selectedYear, ?int $selectedUmpYear, ?string $prodiId, string $selectedAngkatan = self::ALL_YEARS): Collection
    {
        // Jika filter angkatan masuk aktif (bukan 'ALL'), ambil daftar NIM dari `data_akademik` terlebih dahulu.
        $allowedNims = $selectedAngkatan !== self::ALL_YEARS
            ? DB::table('data_akademik')
                ->where('angkatan_masuk', (int) $selectedAngkatan)
                ->pluck('nim')
                ->all()
            : null; // Null berarti tidak ada pembatasan angkatan masuk.

        // Untuk grafik response_rate, gunakan helper khusus responseRateRows lalu saring NIM jika ada filter angkatan.
        if ($chartKey === 'response_rate') {
            $rows = $this->responseRateRows($selectedYear, $prodiId); // Baca dari `v_analytics_response_rate`.

            return $allowedNims !== null
                ? $rows->whereIn('nim', $allowedNims)->values() // Filter koleksi berdasarkan NIM angkatan terpilih.
                : $rows;
        }

        // Untuk grafik berbasis kode pertanyaan tracer (F3, F4, F6, F7, F17, dll), baca dari view `v_analytics_tracer_answers`.
        if (isset(self::QUESTION_CHART_CODES[$chartKey])) {
            return DB::table('v_analytics_tracer_answers')
                ->whereIn('kode_pertanyaan', self::QUESTION_CHART_CODES[$chartKey]) // Ambil hanya kode pertanyaan milik indikator ini.
                ->when($selectedYear !== self::ALL_YEARS, fn ($query) => $query->where('tahun_lulus', $selectedYear)) // Filter tahun lulus.
                ->when($prodiId, fn ($query) => $query->where('kode_prodi', $prodiId)) // Filter prodi.
                ->when($allowedNims !== null, fn ($query) => $query->whereIn('nim', $allowedNims ?: ['__NONE__'])) // Filter angkatan (pakai sentinel jika kosong).
                ->get();
        }

        // Memilih nama SQL view kanonik yang sesuai dengan indikator aktif.
        $view = match ($chartKey) {
            'wait_time' => 'v_analytics_wait_time', // View masa tunggu kerja (F502/F506).
            'salary_vs_ump' => 'v_analytics_salary_ump', // View gaji alumni vs 1,2x UMP provinsi.
            'work_location' => 'v_analytics_work_location', // View provinsi perusahaan tempat bekerja.
            'employment_status' => 'v_analytics_employment_status', // View status pekerjaan F8.
            'field_alignment', 'education_alignment' => 'v_analytics_alignment', // View keselarasan F14 & F15.
            'profile_completion' => 'v_analytics_profile_completion', // View audit kelengkapan profil.
            default => 'v_analytics_population', // View dasar populasi alumni.
        };

        // Eksekusi query ke SQL view terpilih dengan filter tahun, prodi, angkatan, tahun UMP, dan kode F14/F15.
        return DB::table($view)
            ->when($selectedYear !== self::ALL_YEARS, fn ($query) => $query->where('tahun_lulus', $selectedYear)) // Filter tahun kelulusan.
            ->when($prodiId, fn ($query) => $query->where('kode_prodi', $prodiId)) // Filter program studi.
            ->when($allowedNims !== null, fn ($query) => $query->whereIn('nim', $allowedNims ?: ['__NONE__'])) // Filter angkatan masuk.
            ->when($chartKey === 'salary_vs_ump', fn ($query) => $query->where(function ($umpQuery) use ($selectedUmpYear): void {
                // Sertakan baris dengan tahun UMP cocok atau UMP NULL (alumni yang belum bisa dibandingkan).
                $umpQuery->where('ump_year', $selectedUmpYear)->orWhereNull('ump_year');
            }))
            ->when(in_array($chartKey, ['field_alignment', 'education_alignment'], true), fn ($query) => $query->where('indicator_code', $chartKey === 'field_alignment' ? 'F14' : 'F15')) // Pisahkan F14 vs F15 di `v_analytics_alignment`.
            ->get();
    }

    /**
     * Mengambil populasi dan status respons hanya untuk kohort yang aktif.
     *
     * View response-rate lama mengagregasi seluruh tabel tracer sebelum filter
     * tahun atau prodi dari halaman diterapkan. Dua query terarah di bawah
     * mempertahankan definisi responden yang sama, tetapi membatasi agregasi
     * jawaban ke biodata yang memang sedang ditampilkan.
     *
     * @return Collection<int, object>
     */
    private function responseRateRows(string $selectedYear, ?string $prodiId): Collection
    {
        // Mengambil baris status pengisian alumni dari view `v_analytics_response_rate`.
        return DB::table('v_analytics_response_rate')
            ->when($selectedYear !== self::ALL_YEARS, fn ($query) => $query->where('tahun_lulus', $selectedYear))
            ->when($prodiId, fn ($query) => $query->where('kode_prodi', $prodiId))
            ->get();
    }

    /**
     * Menyusun indikator yang sumbernya berasal dari jawaban tracer generik.
     *
     * Satu payload membawa tiga lapisan informasi: seri distribusi utama,
     * rencana kombinasi visualisasi, serta record individu untuk tab Data.
     * Perhitungan tetap dilakukan dari view jawaban terbaru agar pengisian
     * ulang tidak membuat jawaban lama ikut terhitung.
     *
     * @return array<string, mixed>
     */
    private function questionChart(Collection $rows, string $chartKey): array
    {
        // Arahkan indikator yang punya struktur grafik khusus ke method pembangunnya masing-masing.
        if ($chartKey === 'job_search_start') {
            return $this->jobSearchStartChart($rows);
        }

        if ($chartKey === 'competency_gap') {
            return $this->competencyGapChart($rows);
        }

        if ($chartKey === 'application_pipeline') {
            return $this->applicationPipelineChart($rows);
        }

        if ($chartKey === 'learning_methods') {
            return $this->learningMethodsChart($rows);
        }

        if ($chartKey === 'further_study') {
            return $this->furtherStudyChart($rows);
        }

        // Metadata judul, subjudul, tipe, dan rumus untuk grafik pilihan tunggal/jamak standar.
        $metadata = [
            'job_search_start' => [
                'title' => 'Waktu mulai mencari pekerjaan',
                'subtitle' => 'Distribusi waktu alumni mulai mencari pekerjaan berdasarkan F3.',
                'type' => 'categorical',
                'formula' => 'Setiap kategori jawaban valid dihitung satu kali.',
            ],
            'job_search_methods' => [
                'title' => 'Cara mencari pekerjaan',
                'subtitle' => 'Saluran pencarian pekerjaan dari jawaban pilihan jamak F4.',
                'type' => 'categorical',
                'formula' => 'Jawaban pilihan jamak dihitung satu kali pada setiap kategori yang dipilih.',
            ],
            'job_search_activity' => [
                'title' => 'Aktivitas mencari pekerjaan',
                'subtitle' => 'Apakah anda aktif mencari pekerjaan dalam 4 minggu terakhir? Pilihlah Satu Jawaban. KEMUDIAN LANJUT KE F17 (Instrumen F10).',
                'type' => 'categorical',
                'formula' => 'Setiap jawaban valid F10 dihitung satu kali.',
            ],
            'workplace_type' => [
                'title' => 'Jenis tempat kerja',
                'subtitle' => 'Jenis perusahaan, instansi, atau institusi dari F11.',
                'type' => 'categorical',
                'formula' => 'Setiap kategori jawaban valid F11 dihitung satu kali.',
            ],
            'mismatch_reasons' => [
                'title' => 'Alasan ketidaksesuaian pekerjaan',
                'subtitle' => 'Alasan pekerjaan tidak sesuai dengan pendidikan dari F16.',
                'type' => 'categorical',
                'formula' => 'Jawaban pilihan jamak dihitung satu kali pada setiap alasan yang dipilih.',
            ],
        ][$chartKey];
        // Mengonversi baris view jawaban menjadi record individu (memecah pilihan jamak jika ada).
        $records = $this->questionRecords($rows);
        // Khusus grafik jenis tempat kerja (F11), perkaya record dengan detail perusahaan & lokasi geografis.
        if ($chartKey === 'workplace_type') {
            $biodataIds = $records->pluck('biodata_id')->unique()->all(); // Kumpulkan semua ID biodata unik untuk batch query.
            $perusahaanInfo = DB::table('biodata') // Query ke tabel `biodata` untuk relasi `perusahaan_id`.
                ->leftJoin('perusahaan', 'biodata.perusahaan_id', '=', 'perusahaan.id') // Join ke master `perusahaan`.
                ->leftJoin('propinsi', 'perusahaan.kode_provinsi', '=', 'propinsi.kode_provinsi') // Join ke master `propinsi` lokasi perusahaan.
                ->leftJoin('kabupaten', 'perusahaan.kode_kabupaten', '=', 'kabupaten.kode_kabupaten') // Join ke master `kabupaten` lokasi perusahaan.
                ->leftJoin('ref_negara', 'perusahaan.kode_negara', '=', 'ref_negara.kode_negara') // Join ke master `ref_negara` untuk luar negeri.
                ->whereIn('biodata.id', $biodataIds) // Batasi hanya pada alumni yang muncul di F11.
                ->select(
                    'biodata.id as biodata_id',
                    'perusahaan.nama_perusahaan',
                    'perusahaan.jenis_perusahaan_lainnya',
                    'perusahaan.skala',
                    'perusahaan.jenis_lokasi',
                    'perusahaan.kode_negara',
                    'ref_negara.nama_negara',
                    'propinsi.nama_provinsi',
                    'kabupaten.nama_kabupaten'
                )
                ->get()
                ->keyBy('biodata_id'); // Index hasil berdasarkan `biodata_id` agar lookup O(1) di loop.

            // Sisipkan nama perusahaan, skala, negara, provinsi, dan kabupaten ke tiap baris record.
            $records = $records->map(function (array $rec) use ($perusahaanInfo): array {
                $info = $perusahaanInfo->get($rec['biodata_id']); // Ambil info perusahaan milik alumni ini.
                $rec['nama_perusahaan'] = $info?->nama_perusahaan ?: '-'; // Fallback '-' jika belum tercatat.
                $rec['jenis_perusahaan_lainnya'] = $info?->jenis_perusahaan_lainnya ?: '-'; // Isian teks bebas jika jenis perusahaan 'Lainnya'.

                // Pemecahan entitas wilayah perusahaan: Negara, Provinsi, Kabupaten/Kota.
                $isLuarNegeri = ($info?->jenis_lokasi === 'Luar Negeri'); // Tandai apakah perusahaan berlokasi di luar negeri.
                $rec['jenis_lokasi'] = $info?->jenis_lokasi ?: 'Dalam Negeri'; // Default 'Dalam Negeri' jika kosong.
                $rec['kode_negara'] = $info?->kode_negara ?: 'ID'; // Default kode negara 'ID'.
                $rec['nama_negara'] = $isLuarNegeri ? ($info?->nama_negara ?: 'Luar Negeri') : 'Indonesia'; // Nama negara tujuan.
                $rec['provinsi'] = $isLuarNegeri ? '-' : ($info?->nama_provinsi ?: '-'); // Provinsi hanya relevan untuk dalam negeri.
                $rec['kabupaten'] = $isLuarNegeri ? '-' : ($info?->nama_kabupaten ?: '-'); // Kabupaten/kota hanya relevan untuk dalam negeri.

                // Tentukan nama wilayah/region operasional terpadu (backward compatibility).
                $regionParts = [];
                if ($isLuarNegeri) {
                    $regionParts[] = $rec['nama_negara']; // Untuk luar negeri, tampilkan nama negaranya.
                } else {
                    if ($info?->nama_kabupaten) {
                        $regionParts[] = $info->nama_kabupaten; // Tambahkan kabupaten jika ada.
                    }
                    if ($info?->nama_provinsi) {
                        $regionParts[] = $info->nama_provinsi; // Tambahkan provinsi jika ada.
                    }
                }

                $rec['wilayah'] = ! empty($regionParts) ? implode(', ', $regionParts) : ($info?->skala ?: '-'); // Gabungkan wilayah atau fallback ke skala.
                $rec['skala'] = $info?->skala ?: '-'; // Skala perusahaan (Lokal/Nasional/Multinasional).

                return $rec;
            });
        }
        // Menentukan kode pertanyaan master untuk mengambil daftar opsi resmi beserta label singkatnya.
        $questionCode = match ($chartKey) {
            'job_search_methods' => 'F4',
            'mismatch_reasons' => 'F16',
            'workplace_type' => 'F11',
            'job_search_activity' => 'F10',
            default => null,
        };

        // Normalisasi teks jawaban F10 (Aktivitas mencari kerja) agar variasi instrumen lama tetap seragam.
        if ($chartKey === 'job_search_activity') {
            $records = $records->map(function (array $rec): array {
                $raw = trim((string) ($rec['answer'] ?? ''));
                $hasOtherDetail = preg_match('/^(?:lainnya|other)\s*:\s*.+$/iu', $raw) === 1;
                $norm = match (true) {
                    // Pertahankan teks bebas agar opsi F10 "Lainnya" dapat ditelusuri melalui awan kata.
                    $hasOtherDetail => $raw,
                    str_starts_with(strtolower($raw), 'tidak, tetapi') || str_starts_with(strtolower($raw), 'tidak, tapi') => 'Tidak, tapi saya sedang menunggu hasil lamaran kerja',
                    str_starts_with(strtolower($raw), 'ya, saya akan mulai') => 'Ya, saya akan mulai bekerja dalam 2 minggu ke depan',
                    str_starts_with(strtolower($raw), 'ya, tapi saya belum') || str_starts_with(strtolower($raw), 'ya, tetapi saya belum') => 'Ya, tapi saya belum pasti akan bekerja dalam 2 minggu ke depan',
                    str_starts_with(strtolower($raw), 'ya, saya aktif') => 'Tidak, tapi saya sedang menunggu hasil lamaran kerja',
                    $raw === '1' || strtolower($raw) === 'tidak' => 'Tidak',
                    $raw === '2' => 'Tidak, tapi saya sedang menunggu hasil lamaran kerja',
                    $raw === '3' => 'Ya, saya akan mulai bekerja dalam 2 minggu ke depan',
                    $raw === '4' => 'Ya, tapi saya belum pasti akan bekerja dalam 2 minggu ke depan',
                    $raw === '5' || str_starts_with(strtolower($raw), 'lainnya') || str_starts_with(strtolower($raw), 'other') => 'Lainnya',
                    default => $raw,
                };
                $rec['answer'] = $norm;

                return $rec;
            });
        }

        // Menyeragamkan label 'Wiraswasta' lama menjadi 'Wiraswasta/perusahaan sendiri' pada F11.
        if ($chartKey === 'workplace_type') {
            $records = $records->map(function (array $rec): array {
                $raw = trim((string) ($rec['answer'] ?? ''));
                if ($raw === 'Wiraswasta') {
                    $rec['answer'] = 'Wiraswasta/perusahaan sendiri';
                }

                return $rec;
            });
        }

        // Memisahkan jawaban 'Lainnya: detail' menjadi kategori 'Lainnya' dan kolom 'detail' untuk word cloud.
        $records = $records->map(function (array $rec): array {
            $raw = $rec['answer'] ?? '';
            if (preg_match('/^(?:lainnya|other)\s*:\s*(.+)$/i', $raw, $m)) {
                $rec['category'] = 'Lainnya';
                $rec['detail'] = trim($m[1]);
            } else {
                $rec['category'] = $raw;
                $rec['detail'] = null;
            }

            return $rec;
        });

        // Kelompokkan record berdasarkan kategori jawaban.
        $grouped = $records->groupBy('category');
        $officialOptions = [];
        $shortLabelMap = [];

        // Jika kode pertanyaan diketahui, ambil daftar opsi resmi & label singkat dari master kuesioner_opsi.
        if ($questionCode) {
            $optionsRows = DB::table('kuesioner_opsi as o')
                ->join('kuesioner_pertanyaan as p', 'p.id', '=', 'o.pertanyaan_id')
                ->where('p.kode_pertanyaan', $questionCode)
                ->orderBy('o.order')
                ->get(['o.label', 'o.label_singkat', 'o.kode_opsi']);

            foreach ($optionsRows as $row) {
                if ($row->label) {
                    $officialOptions[$row->label] = $row;
                    if ($row->label_singkat) {
                        $shortLabelMap[$row->label] = $row->label_singkat;
                    }
                }
            }
        }

        // Susun array seri grafik (prioritaskan opsi resmi, lalu tambahkan jawaban di luar opsi jika ada).
        $seriesCollection = collect();
        if (! empty($officialOptions)) {
            // Masukkan seluruh opsi resmi kuesioner dengan dukungan label singkat.
            foreach ($officialOptions as $optText => $optRow) {
                $group = $grouped->get($optText);
                $cnt = $group ? $group->count() : 0;
                $short = $optRow->label_singkat ?: $optText;
                $seriesCollection->push([
                    'label' => $short,
                    'short_label' => $short,
                    'full_label' => $optText,
                    'kode_opsi' => $optRow->kode_opsi,
                    'count' => $cnt,
                    'percentage' => $this->percentage($cnt, max($records->count(), 1)),
                ]);
            }
            // Tambahkan jawaban alumni di luar opsi resmi jika ada (misal teks bebas lainnya).
            foreach ($grouped as $label => $group) {
                if (! isset($officialOptions[$label])) {
                    $cnt = $group->count();
                    $seriesCollection->push([
                        'label' => $label,
                        'short_label' => $label,
                        'full_label' => $label,
                        'kode_opsi' => null,
                        'count' => $cnt,
                        'percentage' => $this->percentage($cnt, max($records->count(), 1)),
                    ]);
                }
            }
            // Urutkan seluruh kategori dari jumlah pemilih terbanyak ke paling sedikit.
            $series = $seriesCollection->sortByDesc('count')->values()->all();
        } else {
            // Jika tidak ada master opsi resmi, bangun seri langsung dari pengelompokan jawaban.
            $series = $grouped->map(fn (Collection $group, string $label): array => [
                'label' => $label,
                'short_label' => $label,
                'full_label' => $label,
                'count' => $group->count(),
                'percentage' => $this->percentage($group->count(), max($records->count(), 1)),
            ])->sortByDesc('count')->values()->all();
        }

        // Sisipkan label singkat ke tiap record individu jika tersedia di master opsi.
        if (! empty($shortLabelMap)) {
            $records = $records->map(function (array $rec) use ($shortLabelMap): array {
                $ans = $rec['answer'] ?? null;
                $rec['short_label'] = $shortLabelMap[$ans] ?? $ans;

                return $rec;
            });
        }

        // Pada F16 & F11, sembunyikan kategori bernilai 0 agar grafik lebih bersih.
        if (in_array($chartKey, ['mismatch_reasons', 'workplace_type'], true)) {
            // Opsi bernilai nol tidak menjadi batang kosong agar seluruh kategori aktif tampil (total 100%).
            $series = collect($series)
                ->filter(fn (array $item): bool => (int) ($item['count'] ?? 0) > 0)
                ->values()
                ->all();
        }
        // Hitung distribusi kategori per program studi untuk sub-analisis prodi.
        $prodiSeries = $records->groupBy('nama_prodi')->map(function (Collection $prodiRows, string $prodi): array {
            $total = $prodiRows->count();

            return [
                'prodi' => $prodi,
                'total' => $total,
                'items' => $prodiRows->groupBy('category')->map(fn (Collection $group, string $label): array => [
                    'label' => $label,
                    'count' => $group->count(),
                    'percentage' => $this->percentage($group->count(), $total),
                ])->values()->all(),
            ];
        })->values()->all();

        // Kembalikan payload lengkap grafik pertanyaan kategorikal untuk GrafikUniv.vue.
        return [
            'key' => $chartKey, // Key unik indikator (misal 'job_search_methods', 'workplace_type').
            'type' => $metadata['type'], // Tipe chart ('categorical').
            'title' => $metadata['title'], // Judul grafik yang tampil di header.
            'subtitle' => $metadata['subtitle'], // Subjudul penjelasan pertanyaan.
            'visual_plan' => $this->visualPlan($chartKey), // Rencana kombinasi visualisasi untuk UI.
            'summary' => [
                'answered_count' => $records->pluck('biodata_id')->unique()->count(), // Jumlah alumni unik yang menjawab.
                'response_count' => $records->count(), // Total pilihan jawaban (bisa > answered_count untuk pilihan jamak F4/F16).
                'leading_category' => collect($series)->sortByDesc('count')->first()['label'] ?? null, // Kategori dengan jumlah pemilih terbanyak.
                'leading_percentage' => collect($series)->sortByDesc('count')->first()['percentage'] ?? 0, // Persentase kategori teratas.
            ],
            'series' => $series, // Array seri utama: [{label, short_label, full_label, count, percentage}].
            'prodi_series' => $prodiSeries, // Agregasi per program studi untuk perbandingan antar prodi.
            'records' => $records->values()->all(), // Daftar record individu untuk tabel tab Data.
            'methodology' => [
                'formula' => $metadata['formula'], // Rumus penghitungan indikator.
                'denominator' => 'Alumni dengan jawaban valid pada indikator aktif.', // Penjelasan penyebut.
                'source' => 'v_analytics_tracer_answers (tracer terbaru per alumni dan kode pertanyaan)', // Sumber SQL view.
            ],
        ];
    }

    /**
     * Menyusun indikator F3 dari fase dan angka masa tunggu yang dinormalisasi backend.
     *
     * @return array<string, mixed>
     */
    private function jobSearchStartChart(Collection $rows): array
    {
        // Ubah baris F3 menjadi record, parse fase & bulan tunggu dengan F3AnswerParser, lalu buang yang 'unknown'.
        $records = $this->questionRecords($rows)
            ->map(function (array $record): array {
                // Prioritaskan raw_answer, atau gabungkan answer + answer_input jika ada.
                $f3Source = ($record['raw_answer'] ?? '') !== ''
                    ? $record['raw_answer']
                    : (($record['answer_input'] ?? '') !== ''
                        ? $record['answer'].': '.$record['answer_input']
                        : $record['answer']);
                // Ekstrak {phase_key, phase, range_key, range, segment_key, label, months} lewat F3AnswerParser.
                $parsed = $this->f3AnswerParser->parse($f3Source);

                return [
                    ...$record, // Pertahankan identitas alumni (biodata_id, nim, nama, nama_prodi).
                    ...$parsed, // Gabungkan seluruh hasil parsing F3 ke record.
                    'answer' => $f3Source, // Simpan sumber teks F3 asli untuk audit.
                    'category' => $parsed['label'], // Label kategori terstandar.
                ];
            })
            ->filter(fn (array $record): bool => $record['phase_key'] !== 'unknown') // Buang jawaban F3 yang tidak dapat dikenali.
            ->values();

        // Ambil nama perusahaan tempat kerja alumni dari tabel biodata + perusahaan.
        $companyNames = $records->isNotEmpty()
            ? DB::table('biodata')
                ->leftJoin('perusahaan', 'perusahaan.id', '=', 'biodata.perusahaan_id')
                ->whereIn('biodata.id', $records->pluck('biodata_id')->unique()->all())
                ->pluck('perusahaan.nama_perusahaan', 'biodata.id')
            : collect();

        // Sisipkan `nama_perusahaan` ke masing-masing record responden.
        $records = $records->map(fn (array $record): array => [
            ...$record,
            'nama_perusahaan' => $companyNames->get($record['biodata_id']),
        ]);

        // Urutan baku segmen fase & rentang waktu pencarian kerja F3.
        $segmentOrder = [
            'before_graduation',
            'after_under_6',
            'after_6_to_12',
            'after_over_12',
            'after_unavailable',
            'not_searching',
        ];
        // Kelompokkan record berdasarkan segment_key, lalu susun seri sesuai urutan baku.
        $grouped = $records->groupBy('segment_key');
        $series = collect($segmentOrder)
            ->map(function (string $segmentKey) use ($grouped, $records): ?array {
                $group = $grouped->get($segmentKey);
                if (! $group || $group->isEmpty()) {
                    return null;
                }

                $first = $group->first();
                $count = $group->count();

                return [
                    'label' => $first['label'],
                    'short_label' => $first['label'],
                    'full_label' => $first['label'],
                    'phase_key' => $first['phase_key'],
                    'phase' => $first['phase'],
                    'range_key' => $first['range_key'],
                    'range' => $first['range'],
                    'segment_key' => $segmentKey,
                    'count' => $count,
                    'percentage' => $this->percentage($count, max($records->count(), 1)), // Persentase segmen terhadap total F3 valid.
                ];
            })
            ->filter()
            ->values()
            ->all();
        // Hitung ringkasan jumlah alumni yang mencari kerja sebelum lulus, setelah lulus, dan tidak mencari kerja.
        $beforeCount = collect($series)->where('segment_key', 'before_graduation')->sum('count');
        $afterCount = collect($series)->whereIn('segment_key', ['after_under_6', 'after_6_to_12', 'after_over_12', 'after_unavailable'])->sum('count');
        $notSearchingCount = collect($series)->where('segment_key', 'not_searching')->sum('count');
        $totalCount = $records->count();
        // Susun baris rentang waktu untuk grafik batang per rentang.
        $timingRangeRows = collect($series)->map(fn (array $item): array => [
            'phase' => $item['phase'],
            'range' => $item['range'],
            'segment_key' => $item['segment_key'],
            'label' => $item['range'] ? $item['phase']."\n".$item['range'] : $item['phase'],
            'count' => $item['count'],
            'percentage' => $this->percentage($item['count'], $totalCount),
        ])->values()->all();
        // Susun data stacked bar berdasarkan 3 fase utama (Sebelum lulus, Setelah lulus, Tidak mencari kerja).
        $timingStackGroups = collect([
            ['phase' => 'Sebelum lulus', 'segment_keys' => ['before_graduation']],
            ['phase' => 'Setelah lulus', 'segment_keys' => ['after_under_6', 'after_6_to_12', 'after_over_12', 'after_unavailable']],
            ['phase' => 'Tidak mencari kerja', 'segment_keys' => ['not_searching']],
        ])->map(function (array $group) use ($series, $segmentOrder): array {
            $counts = array_fill_keys($segmentOrder, 0);
            foreach ($group['segment_keys'] as $segmentKey) {
                $counts[$segmentKey] = (int) collect($series)->where('segment_key', $segmentKey)->sum('count');
            }

            return [
                'phase' => $group['phase'],
                'counts' => $counts,
                'total' => array_sum($counts),
                // Hitung persentase masing-masing segmen relatif terhadap total di dalam fase ini.
                'percentages' => collect($counts)->mapWithKeys(fn (int $count, string $key): array => [$key => $this->percentage($count, array_sum($counts))])->all(),
            ];
        })->all();
        // Susun data diverging bar (sebelum lulus bernilai negatif ke kiri, setelah lulus bernilai positif ke kanan).
        $divergingRows = collect($series)->map(fn (array $item): array => [
            'name' => $item['label'],
            'natural_label' => $item['full_label'] ?? $item['label'],
            'short_label' => $item['short_label'] ?? $item['label'],
            'display_label' => ($item['short_label'] ?? $item['label']).' ('.($item['phase_key'] === 'before_graduation' ? 'Sebelum' : 'Setelah').')',
            'value' => $item['phase_key'] === 'before_graduation' ? -$item['count'] : $item['count'],
            'absolute_value' => $item['count'],
            'percentage' => $this->percentage($item['count'], $totalCount),
            'phase_key' => $item['phase_key'],
        ])->values()->all();
        // Susun daftar kategori terurut dari jumlah terbanyak ke tersedikit.
        $sortedCategories = collect($series)->map(fn (array $item): array => [
            'name' => $item['label'],
            'natural_label' => $item['full_label'] ?? $item['label'],
            'value' => $item['count'],
            'percentage' => $this->percentage($item['count'], $totalCount),
            'phase_key' => $item['phase_key'],
        ])->sortByDesc('value')->values()->all();

        // Kembalikan payload lengkap F3 ke frontend.
        return [
            'key' => 'job_search_start',
            'type' => 'categorical',
            'title' => 'Waktu mulai mencari pekerjaan',
            'subtitle' => 'Distribusi fase pencarian kerja dan angka masa tunggu hasil normalisasi jawaban F3.',
            'visual_plan' => $this->visualPlan('job_search_start'),
            'summary' => [
                'answered_count' => $records->pluck('biodata_id')->unique()->count(),
                'response_count' => $records->count(),
                'leading_category' => $series[0]['label'] ?? null,
                'leading_percentage' => $series[0]['percentage'] ?? 0,
                'before_count' => $beforeCount,
                'after_count' => $afterCount,
                'not_searching_count' => $notSearchingCount,
                'before_percentage' => $this->percentage($beforeCount, $totalCount),
                'after_percentage' => $this->percentage($afterCount, $totalCount),
            ],
            'series' => $series,
            'timing_range_rows' => $timingRangeRows,
            'timing_stack_groups' => $timingStackGroups,
            'diverging_rows' => $divergingRows,
            'sorted_categories' => $sortedCategories,
            'records' => $records->all(),
            'methodology' => [
                'formula' => 'Jawaban F3 dinormalisasi menjadi fase, angka bulan, dan rentang masa tunggu di backend sebelum dihitung.',
                'denominator' => 'Alumni dengan jawaban F3 yang dapat diidentifikasi.',
                'source' => 'kuesioner_jawaban melalui v_analytics_tracer_answers dan F3AnswerParser',
            ],
        ];
    }

    /**
     * Mengubah baris jawaban view menjadi record individu yang bisa ditelusuri.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function questionRecords(Collection $rows): Collection
    {
        // Memecah setiap baris jawaban dari `v_analytics_tracer_answers` (termasuk pilihan jamak) menjadi satu record per nilai jawaban.
        return $rows->flatMap(function (object $row): array {
            $decodedJson = $this->decodeJson($row->answer_json ?? null); // Decode kolom `jawaban_json` jika ada.
            $values = $this->answerValues($row->answer ?? null, $decodedJson); // Ekstrak array nilai jawaban (pecah multiple-choice).
            $rawAnswer = is_scalar($row->answer ?? null) ? trim((string) $row->answer) : ''; // Simpan teks mentah `jawaban_teks`.
            $answerInput = is_array($decodedJson) && is_scalar($decodedJson['input'] ?? null) // Ambil teks tambahan 'Lainnya: ...' dari JSON.
                ? trim((string) $decodedJson['input'])
                : '';

            // Petakan setiap nilai jawaban menjadi struktur record individu untuk analisis & tabel Data.
            return array_map(fn (string $value): array => [
                'biodata_id' => (int) $row->biodata_id, // ID unik alumni di tabel `biodata`.
                'nim' => $row->nim, // NIM alumni.
                'nama' => $row->nama ?: 'Tanpa nama', // Nama lengkap alumni.
                'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi', // Nama program studi.
                'kode_pertanyaan' => $row->kode_pertanyaan, // Kode pertanyaan tracer (misal F3, F4, F17a1).
                'answer' => $value, // Nilai jawaban tunggal yang sudah diekstrak.
                'raw_answer' => $rawAnswer, // Jawaban mentah sebelum pemecahan.
                'answer_input' => $answerInput, // Teks input tambahan (jika ada).
                'ipk' => isset($row->ipk) && $row->ipk !== null ? (float) $row->ipk : null, // IPK dari `data_akademik.ip_kumulatif`.
            ], $values);
        })->filter(fn (array $record): bool => $record['answer'] !== '')->values(); // Buang record dengan jawaban kosong.
    }

    /**
     * Menyusun tahapan lamaran dengan scatter plot hubungan IPK, korelasi Spearman,
     * serta persentase konversi berbobot (weighted conversion rate).
     *
     * @return array<string, mixed>
     */
    private function applicationPipelineChart(Collection $rows): array
    {
        // Label tahapan pencarian kerja: F6 (Lamaran), F7 (Respons), F7A (Wawancara).
        $labels = ['F6' => 'Lamaran', 'F7' => 'Mendapat respons', 'F7A' => 'Mendapat undangan wawancara'];
        // Konversi jawaban teks ke angka non-negatif; buang jawaban kosong atau negatif.
        $records = $this->questionRecords($rows)->map(function (array $record): array {
            $record['value'] = $this->numericValue($record['answer']);

            return $record;
        })->filter(fn (array $record): bool => $record['value'] !== null && $record['value'] >= 0)->values();

        // Hitung jumlah responden valid, median, dan persentase partisipasi untuk tiap tahap F6/F7/F7A.
        $series = collect($labels)->map(function (string $label, string $code) use ($records): array {
            $values = $records->where('kode_pertanyaan', $code)->pluck('value')->all();

            return [
                'key' => $code,
                'label' => $label,
                'count' => count($values),
                'median' => $this->median($values),
                'percentage' => $this->percentage(count($values), $records->where('kode_pertanyaan', 'F6')->count()), // Persentase relatif terhadap total responden F6.
            ];
        })->values()->all();

        // Rekonstruksi struktur data per alumni untuk scatter plot dan analisis konversi
        $alumniMap = [];
        foreach ($records as $record) {
            $id = $record['biodata_id'];
            if (! isset($alumniMap[$id])) {
                $alumniMap[$id] = [
                    'biodata_id' => $id,
                    'nim' => $record['nim'] ?? '',
                    'nama' => $record['nama'] ?? 'Tanpa nama',
                    'nama_prodi' => $record['nama_prodi'] ?? 'Tanpa prodi',
                    'ipk' => $record['ipk'] ?? null,
                    'f6' => null,
                    'f7' => null,
                    'f7a' => null,
                ];
            }
            $val = $record['value'];
            $code = strtoupper(trim((string) $record['kode_pertanyaan']));
            if ($code === 'F6') {
                $alumniMap[$id]['f6'] = $val;
            } elseif ($code === 'F7') {
                $alumniMap[$id]['f7'] = $val;
            } elseif ($code === 'F7A') {
                $alumniMap[$id]['f7a'] = $val;
            }
        }
        $alumniList = array_values($alumniMap);
        $alumniCollection = collect($alumniList);
        // Hitung median F6, F7, F7a per program studi untuk perbandingan antar prodi.
        $prodiPipeline = $alumniCollection->groupBy('nama_prodi')->map(function (Collection $prodiRows, string $prodi): array {
            return [
                'prodi' => $prodi,
                'count' => $prodiRows->count(),
                'dilamar' => $this->median($prodiRows->pluck('f6')->filter(fn (mixed $value): bool => $value !== null)->all()),
                'merespon' => $this->median($prodiRows->pluck('f7')->filter(fn (mixed $value): bool => $value !== null)->all()),
                'wawancara' => $this->median($prodiRows->pluck('f7a')->filter(fn (mixed $value): bool => $value !== null)->all()),
            ];
        })->sortByDesc('count')->values()->all();

        // 1. Scatter Plot 1: Lamaran vs Respons Perusahaan (F6 vs F7)
        $s1Alumni = array_values(array_filter($alumniList, fn (array $a): bool => $a['f6'] !== null && $a['f7'] !== null));
        $x1 = array_map(fn (array $a): float => (float) $a['f6'], $s1Alumni); // Sumbu X = jumlah lamaran (F6).
        $y1 = array_map(fn (array $a): float => (float) $a['f7'], $s1Alumni); // Sumbu Y = jumlah respons (F7).
        $stat1 = $this->spearmanCorrelation($x1, $y1); // Korelasi rank Spearman (rho & p-value).
        $trend1 = $this->calculateTrendline($x1, $y1); // Garis regresi linear trendline.
        $scatter1Data = array_map(fn (array $a): array => [ // Titik scatter [X, Y, IPK] untuk pewarnaan IPK.
            'value' => [(float) $a['f6'], (float) $a['f7'], $a['ipk']],
            'name' => $a['nama'],
            'nim' => $a['nim'],
            'prodi' => $a['nama_prodi'],
            'ipk' => $a['ipk'],
            'f6' => $a['f6'],
            'f7' => $a['f7'],
            'biodata_id' => $a['biodata_id'],
        ], $s1Alumni);
        $ipk1 = array_values(array_filter(array_map(fn (array $a) => $a['ipk'], $s1Alumni), fn ($v): bool => $v !== null));

        // 2. Scatter Plot 2: Respons vs Undangan Wawancara (F7 vs F7a)
        $s2Alumni = array_values(array_filter($alumniList, fn (array $a): bool => $a['f7'] !== null && $a['f7a'] !== null));
        $x2 = array_map(fn (array $a): float => (float) $a['f7'], $s2Alumni); // Sumbu X = jumlah respons (F7).
        $y2 = array_map(fn (array $a): float => (float) $a['f7a'], $s2Alumni); // Sumbu Y = jumlah wawancara (F7a).
        $stat2 = $this->spearmanCorrelation($x2, $y2); // Korelasi rank Spearman F7 vs F7a.
        $trend2 = $this->calculateTrendline($x2, $y2); // Garis regresi linear F7 vs F7a.
        $scatter2Data = array_map(fn (array $a): array => [
            'value' => [(float) $a['f7'], (float) $a['f7a'], $a['ipk']],
            'name' => $a['nama'],
            'nim' => $a['nim'],
            'prodi' => $a['nama_prodi'],
            'ipk' => $a['ipk'],
            'f7' => $a['f7'],
            'f7a' => $a['f7a'],
            'biodata_id' => $a['biodata_id'],
        ], $s2Alumni);
        $ipk2 = array_values(array_filter(array_map(fn (array $a) => $a['ipk'], $s2Alumni), fn ($v): bool => $v !== null));

        // 3. Persentase Konversi Berbobot (Weighted Conversion Rate)
        // Tahap 1: Lamaran -> Respons (eksklusi F6 = 0 agar tidak membagi nol).
        $c1Alumni = array_values(array_filter($alumniList, fn (array $a): bool => $a['f6'] !== null && $a['f6'] > 0 && $a['f7'] !== null)); // Alumni valid tahap 1.
        $totF6_c1 = (int) array_sum(array_map(fn (array $a) => $a['f6'], $c1Alumni)); // Total lamaran terkirim (denominator).
        $totF7_c1 = (int) array_sum(array_map(fn (array $a) => $a['f7'], $c1Alumni)); // Total respons diterima (numerator).
        $rate1 = $totF6_c1 > 0 ? round(($totF7_c1 / $totF6_c1) * 100, 1) : 0.0; // Rumus konversi: (Total F7 / Total F6) * 100%.

        // Tahap 2: Respons -> Wawancara (eksklusi F7 = 0 agar tidak membagi nol).
        $c2Alumni = array_values(array_filter($alumniList, fn (array $a): bool => $a['f7'] !== null && $a['f7'] > 0 && $a['f7a'] !== null)); // Alumni valid tahap 2.
        $totF7_c2 = (int) array_sum(array_map(fn (array $a) => $a['f7'], $c2Alumni)); // Total respons (denominator).
        $totF7a_c2 = (int) array_sum(array_map(fn (array $a) => $a['f7a'], $c2Alumni)); // Total undangan wawancara (numerator).
        $rate2 = $totF7_c2 > 0 ? round(($totF7a_c2 / $totF7_c2) * 100, 1) : 0.0; // Rumus konversi: (Total F7a / Total F7) * 100%.

        // Tahap 3: Lamaran -> Wawancara (eksklusi F6 = 0 agar tidak membagi nol).
        $c3Alumni = array_values(array_filter($alumniList, fn (array $a): bool => $a['f6'] !== null && $a['f6'] > 0 && $a['f7a'] !== null)); // Alumni valid tahap 3.
        $totF6_c3 = (int) array_sum(array_map(fn (array $a) => $a['f6'], $c3Alumni)); // Total lamaran (denominator).
        $totF7a_c3 = (int) array_sum(array_map(fn (array $a) => $a['f7a'], $c3Alumni)); // Total wawancara (numerator).
        $rate3 = $totF6_c3 > 0 ? round(($totF7a_c3 / $totF6_c3) * 100, 1) : 0.0; // Rumus konversi: (Total F7a / Total F6) * 100%.

        // Hitung total keseluruhan F6, F7, F7a dan daftar IPK valid untuk ringkasan KPI.
        $allF6 = (int) array_sum(array_filter(array_map(fn (array $a) => $a['f6'], $alumniList), fn ($v): bool => $v !== null)); // Total lamaran seluruh alumni.
        $allF7 = (int) array_sum(array_filter(array_map(fn (array $a) => $a['f7'], $alumniList), fn ($v): bool => $v !== null)); // Total respons seluruh alumni.
        $allF7a = (int) array_sum(array_filter(array_map(fn (array $a) => $a['f7a'], $alumniList), fn ($v): bool => $v !== null)); // Total wawancara seluruh alumni.
        $allIpk = array_values(array_filter(array_map(fn (array $a) => $a['ipk'], $alumniList), fn ($v): bool => $v !== null)); // Daftar nilai IPK non-null.
        // Bangun 3 tabel hubungan dua tahap (individu & pivot prodi) untuk modal/tab Data.
        $relationTables = [
            'applications_responses' => $this->pipelineRelationTable($alumniCollection, 'f6', 'f7', 'Lamaran (F6)', 'Respons (F7)'), // Tabel F6 -> F7.
            'responses_interviews' => $this->pipelineRelationTable($alumniCollection, 'f7', 'f7a', 'Respons (F7)', 'Wawancara (F7a)'), // Tabel F7 -> F7a.
            'applications_interviews' => $this->pipelineRelationTable($alumniCollection, 'f6', 'f7a', 'Lamaran (F6)', 'Wawancara (F7a)'), // Tabel F6 -> F7a.
        ];
        // Hitung statistik konversi berdasarkan kelompok predikat IPK.
        $conversionIpkStats = $this->conversionIpkStats($alumniCollection);

        // Kembalikan payload lengkap grafik Pipeline Lamaran ke GrafikUniv.vue.
        return [
            'key' => 'application_pipeline', // Key indikator.
            'type' => 'application_pipeline', // Tipe visualisasi khusus pipeline (scatter + bar konversi).
            'title' => 'Lamaran, respons, dan wawancara', // Judul utama.
            'subtitle' => 'Analisis proses pencarian kerja alumni serta efisiensi konversi tahapan lamaran hingga wawancara.', // Subjudul.
            'visual_plan' => $this->visualPlan('application_pipeline'), // Rencana kombinasi visual.
            'summary' => [
                'answered_count' => count($alumniList), // Jumlah alumni dengan minimal satu jawaban F6/F7/F7a.
                'valid_alumni_count' => count($alumniList), // Alias jumlah alumni valid.
                'total_applications' => $allF6, // Total lamaran (F6).
                'total_responses' => $allF7, // Total respons (F7).
                'total_interviews' => $allF7a, // Total wawancara (F7a).
                'median_applications' => $series[0]['median'] ?? null, // Median lamaran per alumni.
                'median_responses' => $series[1]['median'] ?? null, // Median respons per alumni.
                'median_interviews' => $series[2]['median'] ?? null, // Median wawancara per alumni.
                'median_ipk' => $this->median($allIpk), // Median IPK responden.
                'mean_ipk' => count($allIpk) > 0 ? round(array_sum($allIpk) / count($allIpk), 2) : null, // Rata-rata IPK responden.
            ],
            'scatter_applications_responses' => [
                'title' => 'Hubungan Jumlah Lamaran dengan Jumlah Respons Perusahaan', // Judul scatter 1.
                'x_label' => 'Jumlah Perusahaan Dilamar (F6)', // Label sumbu X.
                'y_label' => 'Jumlah Perusahaan Merespons (F7)', // Label sumbu Y.
                'data' => $scatter1Data, // Titik scatter [F6, F7, IPK].
                'stats' => $stat1, // Hasil uji Spearman (rho, p_value, n).
                'trendline' => $trend1, // Garis tren regresi OLS (slope, intercept, start, end).
                'summary' => [
                    'valid_n' => count($s1Alumni), // Jumlah pasangan data F6 & F7 lengkap.
                    'total_applications' => (int) array_sum($x1), // Total F6 pada scatter 1.
                    'total_responses' => (int) array_sum($y1), // Total F7 pada scatter 1.
                    'median_ipk' => $this->median($ipk1), // Median IPK pada scatter 1.
                    'mean_ipk' => count($ipk1) > 0 ? round(array_sum($ipk1) / count($ipk1), 2) : null, // Rata-rata IPK pada scatter 1.
                    'rho' => $stat1['rho'], // Koefisien korelasi Spearman.
                    'p_value' => $stat1['p_value'], // Signifikansi dua sisi.
                ],
            ],
            'scatter_responses_interviews' => [
                'title' => 'Hubungan Jumlah Respons Perusahaan dengan Undangan Wawancara', // Judul scatter 2.
                'x_label' => 'Jumlah Perusahaan Merespons (F7)', // Label sumbu X.
                'y_label' => 'Jumlah Undangan Wawancara (F7a)', // Label sumbu Y.
                'data' => $scatter2Data, // Titik scatter [F7, F7a, IPK].
                'stats' => $stat2, // Hasil uji Spearman F7 vs F7a.
                'trendline' => $trend2, // Garis tren regresi OLS F7 vs F7a.
                'summary' => [
                    'valid_n' => count($s2Alumni), // Jumlah pasangan data F7 & F7a lengkap.
                    'total_responses' => (int) array_sum($x2), // Total F7 pada scatter 2.
                    'total_interviews' => (int) array_sum($y2), // Total F7a pada scatter 2.
                    'median_ipk' => $this->median($ipk2), // Median IPK pada scatter 2.
                    'mean_ipk' => count($ipk2) > 0 ? round(array_sum($ipk2) / count($ipk2), 2) : null, // Rata-rata IPK pada scatter 2.
                    'rho' => $stat2['rho'], // Koefisien korelasi Spearman.
                    'p_value' => $stat2['p_value'], // Signifikansi dua sisi.
                ],
            ],
            'conversion_stages' => [
                'title' => 'Persentase Konversi Lamaran hingga Wawancara', // Judul chart batang konversi.
                'stages' => [
                    [
                        'key' => 'app_to_resp', // Tahap 1: F6 -> F7.
                        'label' => 'Lamaran → Respons',
                        'from_label' => 'Total Lamaran (F6)',
                        'to_label' => 'Total Respons (F7)',
                        'from_count' => $totF6_c1,
                        'to_count' => $totF7_c1,
                        'percentage' => $rate1,
                        'formula' => '(Total Respons / Total Lamaran) × 100%',
                        'denominator_note' => 'Hanya memperhitungkan alumni dengan jumlah lamaran (F6) > 0',
                    ],
                    [
                        'key' => 'resp_to_intv', // Tahap 2: F7 -> F7a.
                        'label' => 'Respons → Wawancara',
                        'from_label' => 'Total Respons (F7)',
                        'to_label' => 'Total Wawancara (F7a)',
                        'from_count' => $totF7_c2,
                        'to_count' => $totF7a_c2,
                        'percentage' => $rate2,
                        'formula' => '(Total Wawancara / Total Respons) × 100%',
                        'denominator_note' => 'Hanya memperhitungkan alumni dengan jumlah respons (F7) > 0',
                    ],
                    [
                        'key' => 'app_to_intv', // Tahap 3: F6 -> F7a.
                        'label' => 'Lamaran → Wawancara',
                        'from_label' => 'Total Lamaran (F6)',
                        'to_label' => 'Total Wawancara (F7a)',
                        'from_count' => $totF6_c3,
                        'to_count' => $totF7a_c3,
                        'percentage' => $rate3,
                        'formula' => '(Total Wawancara / Total Lamaran) × 100%',
                        'denominator_note' => 'Hanya memperhitungkan alumni dengan jumlah lamaran (F6) > 0',
                    ],
                ],
                'summary' => [
                    'total_applications' => $allF6,
                    'total_responses' => $allF7,
                    'total_interviews' => $allF7a,
                ],
            ],
            'series' => $series, // Ringkasan median & count tiap kode F6/F7/F7A.
            'records' => $records->all(), // Record mentah per jawaban.
            'alumni_list' => $alumniList, // Daftar teragregasi per alumni (1 baris per alumni).
            'prodi_pipeline' => $prodiPipeline, // Median F6, F7, F7a per program studi.
            'relation_tables' => $relationTables, // Tabel relasi 2 tahap untuk drill-down.
            'conversion_ipk_stats' => $conversionIpkStats, // Perbandingan rasio konversi per kelompok IPK.
            'methodology' => [
                'formula' => 'Korelasi Spearman (ρ) & signifikansi p-value untuk hubungan F6 vs F7 dan F7 vs F7A dengan pemetaan warna IPK kontinum. Rasio konversi berbobot: Konversi = (Total Tahap Akhir / Total Tahap Awal) × 100%.',
                'denominator' => 'Alumni dengan jawaban numerik valid pada masing-masing tahapan (F6 > 0 untuk konversi lamaran, F7 > 0 untuk konversi respons).',
                'source' => 'v_analytics_tracer_answers (kuesioner F6, F7, F7A dan data akademik IPK)',
            ],
        ];
    }

    /**
     * Menyusun skor rata-rata (INT) metode pembelajaran F21 sampai F27.
     *
     * @return array<string, mixed>
     */
    /**
     * Menyusun tabel hubungan dua tahap pipeline per alumni, pivot prodi, dan pivot kategori IPK.
     *
     * @param  Collection<int, array<string, mixed>>  $alumniRows  Data numerik per alumni.
     * @param  string  $firstKey  Kolom tahap awal.
     * @param  string  $secondKey  Kolom tahap lanjutan.
     * @param  string  $firstLabel  Label tahap awal.
     * @param  string  $secondLabel  Label tahap lanjutan.
     * @return array<string, mixed> Baris individu, pivot prodi, dan pivot IPK yang siap dirender.
     */
    private function pipelineRelationTable(Collection $alumniRows, string $firstKey, string $secondKey, string $firstLabel, string $secondLabel): array
    {
        // Saring alumni yang memiliki nilai di kedua tahap, lalu hitung rasio persentase individu.
        $detail = $alumniRows
            ->filter(fn (array $row): bool => $row[$firstKey] !== null && $row[$secondKey] !== null)
            ->map(function (array $row) use ($firstKey, $secondKey): array {
                $firstValue = (float) $row[$firstKey];
                $secondValue = (float) $row[$secondKey];

                return [
                    'nama_alumni' => $row['nama'],
                    'nim' => $row['nim'],
                    'prodi' => $row['nama_prodi'],
                    'ipk' => $row['ipk'],
                    'tahap_awal' => $firstValue,
                    'tahap_akhir' => $secondValue,
                    'persentase' => $firstValue > 0 ? (int) ceil(($secondValue / $firstValue) * 100) : null,
                ];
            })->sortByDesc(fn (array $row): float => $row['persentase'] ?? -1)->values();

        // 1. Pivot per Program Studi (Menggunakan metrik Median sesuai visualisasi grafik, dibulatkan ke atas)
        $pivot = $detail->groupBy('prodi')->map(function (Collection $rows, string $prodi): array {
            $validPercentages = $rows->pluck('persentase')->filter(fn (mixed $value): bool => $value !== null)->all();

            $medAwal = $this->median($rows->pluck('tahap_awal')->all());
            $medAkhir = $this->median($rows->pluck('tahap_akhir')->all());
            $medPersentase = $this->median($validPercentages);

            return [
                'prodi' => $prodi,
                'alumni_valid' => $rows->count(),
                'rata_awal' => $medAwal !== null ? (int) ceil($medAwal) : null,
                'rata_akhir' => $medAkhir !== null ? (int) ceil($medAkhir) : null,
                'rata_persentase' => $medPersentase !== null ? (int) ceil($medPersentase).'%' : null,
            ];
        })->sortByDesc('alumni_valid')->values()->all();

        // Baris Total Universitas untuk Pivot Program Studi
        $allValidPercentages = $detail->pluck('persentase')->filter(fn (mixed $value): bool => $value !== null)->all();
        $allMedAwal = $this->median($detail->pluck('tahap_awal')->all());
        $allMedAkhir = $this->median($detail->pluck('tahap_akhir')->all());
        $allMedPersentase = $this->median($allValidPercentages);

        $totalProdiRow = [
            'prodi' => 'Semua Program Studi (Universitas)',
            'alumni_valid' => $detail->count(),
            'rata_awal' => $allMedAwal !== null ? (int) ceil($allMedAwal) : null,
            'rata_akhir' => $allMedAkhir !== null ? (int) ceil($allMedAkhir) : null,
            'rata_persentase' => $allMedPersentase !== null ? (int) ceil($allMedPersentase).'%' : null,
            'is_total' => true,
        ];

        // Kembalikan konfigurasi kolom & baris tabel individu maupun tabel ringkasan pivot prodi.
        return [
            'columns' => [
                ['key' => 'nama_alumni', 'label' => 'Nama Alumni'],
                ['key' => 'nim', 'label' => 'NIM'],
                ['key' => 'prodi', 'label' => 'Program Studi'],
                ['key' => 'tahap_awal', 'label' => $firstLabel, 'align' => 'right'],
                ['key' => 'tahap_akhir', 'label' => $secondLabel, 'align' => 'right'],
                ['key' => 'persentase', 'label' => 'Persentase (%)', 'align' => 'right'],
            ],
            'rows' => $detail->all(),
            'summary' => [
                'columns' => [
                    ['key' => 'prodi', 'label' => 'Program Studi'],
                    ['key' => 'alumni_valid', 'label' => 'Alumni Valid', 'align' => 'right'],
                    ['key' => 'rata_awal', 'label' => 'Median '.$firstLabel, 'align' => 'right'],
                    ['key' => 'rata_akhir', 'label' => 'Median '.$secondLabel, 'align' => 'right'],
                    ['key' => 'rata_persentase', 'label' => 'Median Persentase', 'align' => 'right'],
                ],
                'rows' => $pivot,
                'total_row' => $totalProdiRow,
            ],
        ];
    }

    /**
     * Menghitung statistik tiga tahap konversi rekrutmen per kelompok IPK akademik.
     *
     * Tahap 1: Lamaran -> Respons (F6 -> F7)
     * Tahap 2: Respons -> Wawancara (F7 -> F7a)
     * Tahap 3: Lamaran -> Wawancara (F6 -> F7a)
     *
     * Setiap tahapan menghitung rasio konversi aktual (to_count / from_count) untuk masing-masing
     * kelompok IPK yang aktif sehingga dapat disajikan sebagai grouped horizontal comparison bar.
     *
     * @param  Collection<int, array<string, mixed>>  $alumniRows  Data numerik per alumni.
     * @return array<int, array<string, mixed>> Statistik konversi komparatif per kategori IPK.
     */
    private function conversionIpkStats(Collection $alumniRows): array
    {
        // Definisi 5 kelompok predikat IPK beserta warna seri dan fungsi filternya.
        $allBands = [
            [
                'key' => 'ipk_cumlaude',
                'label' => 'IPK ≥ 3.50 (Dengan Pujian)',
                'short_label' => 'IPK ≥ 3.50',
                'color' => '#0D542B', // Hijau institusi UKDW.
                'filter' => fn ($ipk): bool => $ipk !== null && $ipk >= 3.50,
            ],
            [
                'key' => 'ipk_sangat_memuaskan',
                'label' => 'IPK 3.00 – 3.49 (Sangat Memuaskan)',
                'short_label' => 'IPK 3.00–3.49',
                'color' => '#2563EB', // Biru tegas.
                'filter' => fn ($ipk): bool => $ipk !== null && $ipk >= 3.00 && $ipk < 3.50,
            ],
            [
                'key' => 'ipk_memuaskan',
                'label' => 'IPK 2.50 – 2.99 (Memuaskan)',
                'short_label' => 'IPK 2.50–2.99',
                'color' => '#0D9488', // Teal.
                'filter' => fn ($ipk): bool => $ipk !== null && $ipk >= 2.50 && $ipk < 3.00,
            ],
            [
                'key' => 'ipk_cukup',
                'label' => 'IPK < 2.50 (Cukup)',
                'short_label' => 'IPK < 2.50',
                'color' => '#D97706', // Amber.
                'filter' => fn ($ipk): bool => $ipk !== null && $ipk < 2.50,
            ],
            [
                'key' => 'ipk_unavailable',
                'label' => 'IPK Tidak Tersedia',
                'short_label' => 'IPK Tidak Tersedia',
                'color' => '#64748B', // Slate netral.
                'filter' => fn ($ipk): bool => $ipk === null,
            ],
        ];

        // Saring kategori yang memiliki data responden pada populasi alumni
        $activeBands = [];
        foreach ($allBands as $band) {
            $matchingCount = $alumniRows->filter(fn (array $r): bool => ($band['filter'])($r['ipk']))->count();
            if ($matchingCount > 0) {
                $band['total_alumni'] = $matchingCount;
                $activeBands[] = $band;
            }
        }
        // Fallback minimal 2 band pertama jika seluruh band kosong agar struktur chart tidak error.
        if (empty($activeBands)) {
            $activeBands = array_slice($allBands, 0, 2);
        }

        // Tiga tahapan konversi rekrutmen yang dihitung per band IPK.
        $stages = [
            ['key' => 'app_to_resp', 'label' => 'Lamaran → Respons', 'from_key' => 'f6', 'to_key' => 'f7'],
            ['key' => 'resp_to_intv', 'label' => 'Respons → Wawancara', 'from_key' => 'f7', 'to_key' => 'f7a'],
            ['key' => 'app_to_intv', 'label' => 'Lamaran → Wawancara', 'from_key' => 'f6', 'to_key' => 'f7a'],
        ];

        // Hitung rasio konversi keseluruhan dan rasio per band IPK untuk tiap tahapan.
        return collect($stages)->map(function (array $stage) use ($alumniRows, $activeBands): array {
            $eligible = $alumniRows->filter(fn (array $row): bool => $row[$stage['from_key']] !== null && $row[$stage['from_key']] > 0 && $row[$stage['to_key']] !== null);
            $fromCount = (int) $eligible->sum($stage['from_key']);
            $toCount = (int) $eligible->sum($stage['to_key']);
            $overallConversion = $fromCount > 0 ? round(($toCount / $fromCount) * 100, 1) : 0.0;

            $bandList = [];
            $rates = [];
            $counts = [];

            foreach ($activeBands as $band) {
                $bandEligible = $eligible->filter(fn (array $r): bool => ($band['filter'])($r['ipk']));
                $bandFrom = (int) $bandEligible->sum($stage['from_key']);
                $bandTo = (int) $bandEligible->sum($stage['to_key']);
                $bandRate = $bandFrom > 0 ? round(($bandTo / $bandFrom) * 100, 1) : 0.0;
                $alumniCount = $bandEligible->count();

                $bandList[] = [
                    'key' => $band['key'],
                    'label' => $band['label'],
                    'short_label' => $band['short_label'],
                    'color' => $band['color'],
                    'alumni_count' => $alumniCount,
                    'from_count' => $bandFrom,
                    'to_count' => $bandTo,
                    'conversion_percentage' => $bandRate,
                ];
                $rates[$band['key']] = $bandRate;
                $counts[$band['key']] = $bandTo;
            }

            return [
                ...$stage,
                'from_count' => $fromCount,
                'to_count' => $toCount,
                'conversion_percentage' => $overallConversion,
                'bands' => $bandList,
                'rates' => $rates,
                'counts' => $counts,
                'segment_percentages' => collect($counts)->map(fn (int $count): float => $this->percentage($count, $toCount))->all(),
            ];
        })->all();
    }

    /**
     * Menyusun skor rata-rata (INT) dan distribusi skala Likert metode pembelajaran F21 sampai F27.
     *
     * @param  Collection<int, object>  $rows  Baris jawaban F21–F27 dari v_analytics_tracer_answers.
     * @return array<string, mixed> Payload grafik metode pembelajaran beserta agregasi prodi dan record individu.
     */
    private function learningMethodsChart(Collection $rows): array
    {
        // Kamus 7 metode pembelajaran resmi pada instrumen tracer study F21 sampai F27.
        $labels = [
            'F21' => 'Perkuliahan',
            'F22' => 'Demonstrasi',
            'F23' => 'Partisipasi dalam proyek riset',
            'F24' => 'Magang',
            'F25' => 'Praktikum',
            'F26' => 'Kerja Lapangan',
            'F27' => 'Diskusi',
        ];

        // Deskripsi label resmi skala Likert 1-5 sesuai buku pedoman tracer study.
        $scaleDescriptions = [
            1 => 'Tidak Sama Sekali',
            2 => 'Kurang',
            3 => 'Cukup Besar',
            4 => 'Besar',
            5 => 'Sangat Besar',
        ];

        // Ubah baris `v_analytics_tracer_answers` menjadi record dengan skor Likert bulat (1-5) dan labelnya.
        $records = $this->questionRecords($rows)->map(function (array $record) use ($labels, $scaleDescriptions): array {
            $record['method'] = $labels[$record['kode_pertanyaan']] ?? $record['kode_pertanyaan']; // Nama metode pembelajaran.
            $score = $this->scaleValue($record['answer']); // Konversi teks/angka jawaban ke skala 1.0 - 5.0.
            $record['score'] = $score !== null ? (int) round($score) : null; // Bulatkan ke integer 1-5.
            $record['score_label'] = $record['score'] !== null ? ($scaleDescriptions[$record['score']] ?? null) : null; // Label deskriptif skala.

            return $record;
        })->filter(fn (array $record): bool => $record['score'] !== null)->values(); // Buang jawaban tidak valid/kosong.

        // Hitung rata-rata, skor bulat (INT), dan distribusi frekuensi skala 1..5 untuk tiap metode F21-F27.
        $series = collect($labels)->map(function (string $label, string $code) use ($records, $scaleDescriptions): array {
            $group = $records->where('kode_pertanyaan', $code); // Ambil semua jawaban untuk kode metode ini.
            $scores = $group->pluck('score')->filter(); // Kumpulkan nilai skor 1-5.
            $count = $scores->count(); // Jumlah responden pada metode ini.
            $avgFloat = $count > 0 ? (float) $scores->avg() : 0.0; // Rerata desimal: sum(skor) / n.
            $avgInt = $count > 0 ? (int) round($avgFloat) : 0; // Skor bulat terdekat (INT) untuk diagram radar.

            // Distribusi frekuensi per skala (1 s.d. 5) untuk stacked bar 100%.
            $distribution = [];
            for ($i = 1; $i <= 5; $i++) {
                $c = $scores->filter(fn ($s) => (int) $s === $i)->count(); // Hitung pemilih skala $i.
                $distribution[$i] = [
                    'score' => $i,
                    'label' => $scaleDescriptions[$i],
                    'count' => $c,
                    'percentage' => $count > 0 ? (float) number_format(($c / $count) * 100, 1, '.', '') : 0.0, // Persentase skala $i.
                ];
            }

            return [
                'key' => $code,
                'label' => $label,
                'count' => $count,
                'score' => $avgInt, // INT sesuai instruksi user (rentang 1 - 5)
                'average' => (float) number_format($avgFloat, 2, '.', ''), // Rata-rata 2 angka desimal.
                'score_label' => $scaleDescriptions[$avgInt] ?? 'Tidak Diketahui', // Label dari skor bulat.
                'distribution' => array_values($distribution), // Array distribusi 5 skala.
                'percentage' => $this->percentage($count, $records->count()), // Proporsi terhadap total jawaban.
            ];
        })->values()->all();

        // Rata-rata keseluruhan (overall) dari seluruh jawaban F21-F27.
        $allScores = $records->pluck('score')->filter();
        $overallAvg = $allScores->count() > 0 ? (float) $allScores->avg() : 0.0;
        $overallInt = $allScores->count() > 0 ? (int) round($overallAvg) : 0;

        // Dalam skala ini: 5 = Sangat Besar (penekanan tertinggi), 1 = Tidak Sama Sekali (penekanan terendah).
        $sortedByEmphasis = collect($series)->filter(fn ($item) => $item['count'] > 0)->sortByDesc('average')->values();
        $leading = $sortedByEmphasis->first(); // Metode dengan penekanan rata-rata tertinggi.
        $least = $sortedByEmphasis->last(); // Metode dengan penekanan rata-rata terendah.
        // Agregasi skor rata-rata metode pembelajaran per program studi untuk perbandingan antar prodi.
        $prodiSeries = $records->groupBy('nama_prodi')->map(function (Collection $prodiRows, string $prodi) use ($labels, $scaleDescriptions): array {
            $methods = collect($labels)->map(function (string $label, string $code) use ($prodi, $prodiRows, $scaleDescriptions): array {
                $scores = $prodiRows->where('kode_pertanyaan', $code)->pluck('score')->filter()->all();
                $average = $this->average($scores) ?? 0.0;

                return [
                    'prodi' => $prodi,
                    'key' => $code,
                    'label' => $label,
                    'count' => count($scores),
                    'average' => round($average, 2),
                    'score_int' => (int) round($average),
                    'score_label' => $scaleDescriptions[$average > 0 ? (int) round($average) : 0] ?? '-',
                ];
            })->values()->all();

            return ['prodi' => $prodi, 'methods' => $methods];
        })->values()->all();

        // Kembalikan payload lengkap metode pembelajaran F21-F27 ke frontend.
        return [
            'key' => 'learning_methods',
            'type' => 'learning_methods',
            'title' => 'Penekanan metode pembelajaran',
            'subtitle' => 'Rata-rata skor respon alumni atas penekanan metode pembelajaran selama studi di UKDW (skala Likert 1 - 5).',
            'visual_plan' => $this->visualPlan('learning_methods'),
            'scale_reference' => [
                'min' => 1,
                'max' => 5,
                'step' => 1,
                'levels' => $scaleDescriptions,
                'legend' => '1 = Tidak Sama Sekali | 2 = Kurang | 3 = Cukup Besar | 4 = Besar | 5 = Sangat Besar',
            ],
            'summary' => [
                'answered_count' => $records->pluck('biodata_id')->unique()->count(),
                'overall_average' => (float) number_format($overallAvg, 2, '.', ''),
                'overall_score_int' => $overallInt,
                'overall_score_label' => $scaleDescriptions[$overallInt] ?? '-',
                'leading_category' => $leading['label'] ?? null,
                'leading_score' => $leading['score'] ?? null,
                'leading_score_label' => $leading['score_label'] ?? null,
                'least_category' => $least['label'] ?? null,
                'least_score' => $least['score'] ?? null,
                'least_score_label' => $least['score_label'] ?? null,
            ],
            'series' => $series,
            'prodi_series' => $prodiSeries,
            'records' => $records->all(),
            'methodology' => [
                'formula' => 'Nilai rerata respon alumni dihitung per metode pembelajaran pada skala Likert 1 (Tidak Sama Sekali) sampai 5 (Sangat Besar) dengan pembulatan bilangan bulat (INT).',
                'scale_legend' => '1 = Tidak Sama Sekali | 2 = Kurang | 3 = Cukup Besar | 4 = Besar | 5 = Sangat Besar',
                'denominator' => 'Jawaban valid alumni pada instrumen tracer F21 sampai F27.',
                'source' => 'kuesioner_jawaban.F21 sampai kuesioner_jawaban.F27 melalui v_analytics_tracer_answers',
            ],
        ];
    }

    /**
     * Menyusun data studi lanjut dengan pemisahan tegas jenjang studi, perguruan tinggi, dan pembiayaan.
     *
     * @return array<string, mixed>
     */
    private function furtherStudyChart(Collection $rows): array
    {
        // Mengambil info jenjang, perguruan tinggi, dan prodi studi lanjut dari tabel biodata.
        $biodataIds = $rows->pluck('biodata_id')->unique()->filter()->all();
        $biodataInfo = DB::table('biodata')
            ->whereIn('id', $biodataIds)
            ->get(['id', 'pendidikan_tingkat', 'perguruan_tinggi', 'pendidikan_prodi'])
            ->keyBy('id');

        // Mengelompokkan jawaban kuesioner per alumni (karena satu alumni bisa punya F12, F18b, F18c).
        $groupedByAlumni = $rows->groupBy('biodata_id');
        $alumniList = collect();

        foreach ($groupedByAlumni as $bioId => $items) {
            $first = $items->first();
            $bio = $biodataInfo->get($bioId);

            // Ambil jawaban F12 (sumber biaya), F18b (perguruan tinggi), F18c (program studi lanjut).
            $f12Item = $items->firstWhere('kode_pertanyaan', 'F12');
            $f18bItem = $items->firstWhere('kode_pertanyaan', 'F18b');
            $f18cItem = $items->firstWhere('kode_pertanyaan', 'F18c');

            $f12Answer = $f12Item ? $f12Item->answer : null;
            $f18bAnswer = $f18bItem ? $f18bItem->answer : null;
            $f18cAnswer = $f18cItem ? $f18cItem->answer : null;

            // Prioritaskan jenjang pendidikan dari profil biodata; jika kosong, inferensi dari teks F18c.
            $degree = ! empty($bio?->pendidikan_tingkat) ? trim($bio->pendidikan_tingkat) : null;
            if (empty($degree) && ! empty($f18cAnswer)) {
                $lower = strtolower($f18cAnswer);
                if (str_contains($lower, 'magister') || str_contains($lower, 's2')) {
                    $degree = 'S2';
                } elseif (str_contains($lower, 'doktor') || str_contains($lower, 's3')) {
                    $degree = 'S3';
                } elseif (str_contains($lower, 'profesi')) {
                    $degree = 'Profesi';
                } elseif (str_contains($lower, 'spesialis')) {
                    $degree = 'Spesialis';
                } elseif (str_contains($lower, 'sarjana') || str_contains($lower, 's1')) {
                    $degree = 'S1';
                }
            }

            // Normalisasi jenjang studi lanjut ke klasifikasi kanonik: S2, S3, Spesialis, Profesi, atau Lainnya.
            if (! empty($degree)) {
                $degLower = strtolower($degree);
                if ($degree === 'S2' || str_contains($degLower, 'magister')) {
                    $degree = 'S2';
                } elseif ($degree === 'S3' || str_contains($degLower, 'doktor')) {
                    $degree = 'S3';
                } elseif (str_contains($degLower, 'spesialis')) {
                    $degree = 'Spesialis';
                } elseif (str_contains($degLower, 'profesi')) {
                    $degree = 'Profesi';
                } else {
                    // Jenjang non-perguruan tinggi (misal High School Diploma) dipetakan sebagai 'Lainnya'.
                    $degree = 'Lainnya';
                }
            } else {
                $degree = ! empty($f18cAnswer) ? 'Lainnya' : 'S2';
            }

            // Perguruan tinggi tujuan studi lanjut (fallback jika kode angka/kosong).
            $university = ! empty($bio?->perguruan_tinggi) ? trim($bio->perguruan_tinggi) : (! empty($f18bAnswer) ? trim($f18bAnswer) : 'Universitas Mitra');
            if ($university === '4' || is_numeric($university) || empty($university)) {
                $university = 'Universitas Mitra / Lembaga Profesi';
            }

            // Program studi tujuan (jika kosong/angka, berikan fallback relevan sesuai prodi asal alumni).
            $studyProgram = ! empty($bio?->pendidikan_prodi) ? trim($bio->pendidikan_prodi) : (! empty($f18cAnswer) ? trim($f18cAnswer) : '-');
            if ($studyProgram === '4' || is_numeric($studyProgram) || empty($studyProgram) || $studyProgram === '-') {
                $prodiName = (string) ($first->nama_prodi ?: '');
                $studyProgram = match (true) {
                    str_contains($prodiName, 'Kedokteran') => 'Pendidikan Profesi Dokter (Profesi)',
                    str_contains($prodiName, 'Akuntansi') => 'Pendidikan Profesi Akuntan (PPAk / Profesi)',
                    str_contains($prodiName, 'Arsitektur') => 'Pendidikan Profesi Arsitek (PPAr / Profesi)',
                    str_contains($prodiName, 'Pendidikan Bahasa Inggris') => 'Pendidikan Profesi Guru (PPG / Profesi)',
                    str_contains($prodiName, 'Informatika') || str_contains($prodiName, 'Sistem Informasi') => 'Program Profesi / Sertifikasi Keahlian TI',
                    str_contains($prodiName, 'Manajemen') => 'Program Profesi / Sertifikasi Manajemen Bisnis',
                    str_contains($prodiName, 'Desain') => 'Program Profesi Desain Industri & Kreatif',
                    str_contains($prodiName, 'Biologi') || str_contains($prodiName, 'Pangan') => 'Program Profesi / Pengendalian Mutu & Riset',
                    str_contains($prodiName, 'Filsafat') || str_contains($prodiName, 'Humanitas') => 'Pendidikan Profesi Kependetaan / Pelayanan Gerejawi',
                    default => 'Pendidikan Profesi / Program Keahlian Khusus',
                };
            }

            // Sumber pembiayaan studi lanjut dari F12 (default: Biaya Sendiri / Keluarga).
            $funding = ! empty($f12Answer) ? trim($f12Answer) : 'Biaya Sendiri / Keluarga';

            $alumniList->push([
                'biodata_id' => (int) $bioId,
                'nim' => $first->nim,
                'nama' => $first->nama ?: 'Tanpa nama',
                'nama_prodi' => $first->nama_prodi ?: 'Tanpa prodi',
                'tahun_lulus' => (string) ($first->tahun_lulus ?? ''),
                'degree' => $degree,
                'university' => $university,
                'study_program' => $studyProgram,
                'funding_source' => $funding,
                'answer' => $degree,
            ]);
        }

        // Hitung seri distribusi jenjang studi lanjut (buang yang 0 dan urutkan terbanyak).
        $allDegrees = ['S1', 'S2', 'S3', 'Profesi', 'Spesialis', 'Lainnya'];
        $degreeCounts = $alumniList->groupBy('degree');
        $degreeSeries = collect($allDegrees)->map(function (string $deg) use ($degreeCounts, $alumniList): array {
            $group = $degreeCounts->get($deg, collect());

            return [
                'label' => $deg,
                'count' => $group->count(),
                'percentage' => $this->percentage($group->count(), max($alumniList->count(), 1)),
            ];
        })->filter(fn (array $item): bool => $item['count'] > 0)->sortByDesc('count')->values()->all();

        // Seluruh opsi resmi F12 dibaca dari metadata kuesioner terpadu agar grafik mengikuti instrumen aktif.
        $allFundings = DB::table('kuesioner_opsi as o')
            ->join('kuesioner_pertanyaan as p', 'p.id', '=', 'o.pertanyaan_id')
            ->where('p.kode_pertanyaan', 'F12')
            ->orderBy('o.order')
            ->pluck('o.label')
            ->filter()
            ->unique()
            ->values()
            ->all();
        // Hitung seri distribusi sumber pembiayaan studi lanjut.
        $fundingCounts = $alumniList->groupBy('funding_source');
        $fundingSeries = collect($allFundings)->map(function (string $fnd) use ($fundingCounts, $alumniList): array {
            $group = $fundingCounts->get($fnd, collect());

            return [
                'label' => $fnd,
                'count' => $group->count(),
                'percentage' => $this->percentage($group->count(), max($alumniList->count(), 1)),
            ];
        })->sortByDesc('count')->values()->all();

        // Susun peta perguruan tinggi tujuan dan program studi untuk drill-down per jenjang.
        $universityByDegree = [];
        $recordedDegrees = collect($allDegrees)->merge($degreeCounts->keys())->unique();
        foreach ($recordedDegrees as $deg) {
            $items = $degreeCounts->get($deg, collect());
            $universityByDegree[$deg] = $items->groupBy(function ($item) {
                return $item['university'] ?: 'Universitas Mitra';
            })->map(fn (Collection $group, string $univ): array => [
                'university' => $univ,
                'count' => $group->count(),
                'percentage' => $this->percentage($group->count(), max($items->count(), 1)),
                'programs' => $group->pluck('study_program')->filter(fn ($p) => $p && $p !== '-')->unique()->values()->all(),
            ])->sortByDesc('count')->values()->all();
        }

        // Kembalikan payload lengkap Studi Lanjut.
        return [
            'key' => 'further_study',
            'type' => 'further_study',
            'title' => 'Studi lanjut dan sumber pembiayaan',
            'subtitle' => 'Distribusi jenjang studi lanjut, perguruan tinggi tujuan, dan sumber pembiayaan alumni.',
            'visual_plan' => $this->visualPlan('further_study'),
            'summary' => [
                'answered_count' => $alumniList->count(),
                'response_count' => $alumniList->count(),
                'leading_category' => $degreeSeries[0]['label'] ?? null,
                'leading_percentage' => $degreeSeries[0]['percentage'] ?? 0,
                'leading_degree' => $degreeSeries[0]['label'] ?? '-',
                'leading_funding' => $fundingSeries[0]['label'] ?? '-',
            ],
            'series' => $degreeSeries,
            'funding_series' => $fundingSeries,
            'university_by_degree' => $universityByDegree,
            'records' => $alumniList->values()->all(),
            'methodology' => [
                'formula' => 'Jenjang pendidikan dihitung dari F18/biodata, didukung drill-down perguruan tinggi dan sumber biaya F12.',
                'denominator' => 'Alumni dengan riwayat studi lanjut valid.',
                'source' => 'v_analytics_tracer_answers, biodata.pendidikan_tingkat, dan kuesioner_jawaban.F12',
            ],
        ];
    }

    /**
     * Menyusun perbandingan kompetensi saat lulus dan kebutuhan di pekerjaan.
     *
     * @return array<string, mixed>
     */
    private function competencyGapChart(Collection $rows): array
    {
        // Daftar 7 kompetensi inti F17a (saat lulus) & F17b (kebutuhan kerja).
        $labels = [1 => 'Etika', 2 => 'Keahlian bidang ilmu', 3 => 'Bahasa Inggris', 4 => 'Teknologi informasi', 5 => 'Komunikasi', 6 => 'Kerja sama tim', 7 => 'Pengembangan diri'];
        // Indeks jawaban berpasangan (a = saat lulus, b = kebutuhan kerja) per alumni dan indeks kompetensi 1..7.
        $indexed = [];
        foreach ($rows as $row) {
            if (preg_match('/^F17([ab])(\d)$/i', (string) $row->kode_pertanyaan, $matches) !== 1) {
                continue;
            }

            $indexed[(int) $row->biodata_id][(int) $matches[2]][strtolower($matches[1])] = [
                'record' => $row,
                'score' => $this->scaleValue($this->answerText($row->answer ?? null, $this->decodeJson($row->answer_json ?? null))),
            ];
        }
        // Hanya masukkan alumni yang memiliki skor lengkap untuk F17a dan F17b pada kompetensi yang sama.
        $records = collect();
        foreach ($indexed as $biodataId => $items) {
            foreach ($items as $index => $scores) {
                // Jika salah satu pasangan (a = saat lulus, b = kebutuhan kerja) tidak ada, lewati agar perbandingan adil (paired).
                if (! isset($scores['a']['score'], $scores['b']['score'])) {
                    continue;
                }

                $row = $scores['a']['record']; // Ambil metadata identitas alumni dari baris F17a.
                $records->push([
                    'biodata_id' => (int) $biodataId, // ID biodata alumni.
                    'nim' => $row->nim, // NIM alumni.
                    'nama' => $row->nama ?: 'Tanpa nama', // Nama alumni.
                    'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi', // Program studi alumni.
                    'competency' => $labels[$index] ?? 'Kompetensi '.$index, // Nama dimensi kompetensi (1..7).
                    'graduation_score' => $scores['a']['score'], // Skor penguasaan saat lulus (F17a).
                    'need_score' => $scores['b']['score'], // Skor kebutuhan di pekerjaan (F17b).
                    // Skor Likert dan selisih visual selalu dikirim sebagai bilangan bulat (Gap = A - B; negatif = defisit).
                    'gap' => (int) round($scores['a']['score'] - $scores['b']['score']),
                ]);
            }
        }
        // Hitung rata-rata skor penguasaan (A), kebutuhan kerja (B), dan gap (A - B) per kompetensi.
        $series = $records->groupBy('competency')->map(function (Collection $group, string $label): array {
            $gradAverage = $this->average($group->pluck('graduation_score')->all()); // Rata-rata desimal penguasaan saat lulus (A).
            $needAverage = $this->average($group->pluck('need_score')->all()); // Rata-rata desimal kebutuhan kerja (B).
            $gradScore = $gradAverage === null ? null : (int) round($gradAverage); // Bulatkan A ke bilangan bulat terdekat.
            $needScore = $needAverage === null ? null : (int) round($needAverage); // Bulatkan B ke bilangan bulat terdekat.
            // Hitung gap langsung dari skor bulat (A - B) agar selisih yang tampil di grafik selalu konsisten (mis. 2 - 4 = -2).
            $gap = ($gradScore !== null && $needScore !== null) ? ($gradScore - $needScore) : 0;

            return [
                'label' => $label, // Nama dimensi kompetensi.
                'count' => $group->count(), // Jumlah responden dengan pasangan jawaban F17a & F17b valid.
                'graduation_score' => $gradScore, // Skor bulat saat lulus.
                'need_score' => $needScore, // Skor bulat kebutuhan kerja.
                'gap' => $gap, // Nilai gap bulat (A - B).
                'is_deficit' => $gap < 0, // Penanda apakah penguasaan saat lulus masih di bawah tuntutan kerja.
                'is_neutral' => $gap === 0, // Penanda apakah penguasaan tepat setara tuntutan kerja.
            ];
        })->values()->all();

        // Cari kompetensi dengan selisih gap terbesar.
        $sortedByGap = collect($series)->sortByDesc('gap')->values();
        $largestGapItem = $sortedByGap->first();

        // Kembalikan payload lengkap Gap Kompetensi.
        return [
            'key' => 'competency_gap',
            'type' => 'competency',
            'title' => 'Gap kompetensi lulusan',
            'subtitle' => 'Perbandingan kompetensi yang dikuasai saat lulus dengan kompetensi yang diperlukan dalam pekerjaan.',
            'visual_plan' => $this->visualPlan('competency_gap'),
            'summary' => [
                'answered_count' => $records->pluck('biodata_id')->unique()->count(),
                'average_gap' => $this->averageInteger(collect($series)->pluck('gap')->all()),
                'largest_gap_label' => $largestGapItem['label'] ?? null,
                'largest_gap' => $largestGapItem['gap'] ?? null,
                'leading_category' => $largestGapItem['label'] ?? null,
            ],
            'series' => $series,
            'records' => $records->all(),
            'methodology' => [
                'formula' => 'Rata-rata skor A = Σ skor penguasaan saat lulus / n; rata-rata skor B = Σ skor kebutuhan kerja / n; Gap = rata-rata A - rata-rata B.',
                'rounding' => 'Skor A dan skor B dibulatkan ke bilangan bulat terdekat, dan selisih gap (A - B) dihitung dari kedua skor bulat tersebut agar selalu konsisten secara visual.',
                'denominator' => 'Pasangan jawaban F17a dan F17b yang lengkap pada kompetensi yang sama.',
                'source' => 'kuesioner_jawaban.F17a1-F17a7 dan kuesioner_jawaban.F17b1-F17b7 melalui v_analytics_tracer_answers',
            ],
        ];
    }

    /**
     * Mengambil rencana kombinasi visual dari metadata grafik.
     */
    private function visualPlan(string $chartKey): string
    {
        // Cari kunci grafik di konstanta UNIVERSITY_CHARTS untuk mengambil rencana kombinasi visualnya.
        foreach (self::UNIVERSITY_CHARTS as $chart) {
            if ($chart['key'] === $chartKey) {
                return $chart['visual_plan'] ?? 'Distribusi utama, perbandingan, dan tabel individu.';
            }
        }

        // Fallback jika tidak didefinisikan di konstanta.
        return 'Distribusi utama, perbandingan, dan tabel individu.';
    }

    /**
     * Mengambil alumni dari view populasi analitik yang sudah diproyeksikan ringan.
     *
     * @return Collection<int, object>
     */
    private function alumniRows(string $selectedYear, ?string $prodiId): Collection
    {
        // Mengambil seluruh baris alumni dari view `v_analytics_response_rate` sesuai filter tahun & prodi.
        return DB::table('v_analytics_response_rate')
            ->when($selectedYear !== self::ALL_YEARS, fn ($query) => $query->where('tahun_lulus', $selectedYear))
            ->when($prodiId, fn ($query) => $query->where('kode_prodi', $prodiId))
            ->get();
    }

    /**
     * Mengindeks satu jawaban terbaru untuk setiap alumni dan kode pertanyaan.
     *
     * @param  array<int, int>  $biodataIds
     * @return array<int, array<string, array{answer: string, json: mixed}>>
     */
    private function responsesByAlumni(array $biodataIds, ?array $questionCodes = null): array
    {
        // Jika daftar biodata kosong, kembalikan array kosong tanpa query ke database.
        if ($biodataIds === []) {
            return [];
        }

        // Ambil jawaban terbaru (orderByDesc id) untuk daftar biodata dan kode pertanyaan analitik.
        $responses = DB::table('kuesioner_jawaban as j')
            ->join('kuesioner_pertanyaan as p', 'p.id', '=', 'j.pertanyaan_id')
            ->whereIn('j.biodata_id', $biodataIds)
            ->whereIn('p.kode_pertanyaan', $questionCodes ?: self::ANALYTICS_QUESTION_CODES)
            ->orderByDesc('j.id')
            ->get(['j.biodata_id', 'p.kode_pertanyaan', 'j.jawaban_teks as answer', 'j.jawaban_json as answer_json']);

        $indexed = [];
        foreach ($responses as $response) {
            $biodataId = (int) $response->biodata_id;
            $code = (string) $response->kode_pertanyaan;

            // Karena sudah diurutkan terbaru dulu, lewati jika kode pertanyaan ini sudah terisi untuk alumni tersebut.
            if (isset($indexed[$biodataId][$code])) {
                continue;
            }

            $json = $this->decodeJson($response->answer_json);
            $indexed[$biodataId][$code] = [
                'answer' => $this->answerText($response->answer, $json),
                'json' => $json,
            ];
        }

        return $indexed;
    }

    /**
     * Menyusun grafik waktu tunggu dan klasifikasi terhadap median universitas.
     *
     * @return array<string, mixed>
     */
    private function waitTimeChart(Collection $rows, array $responses): array
    {
        // Ambil daftar record waktu tunggu numerik yang valid per alumni.
        $records = $this->waitTimeRecords($rows, $responses);
        $values = $records->pluck('months')->all();
        // Hitung median waktu tunggu universitas (dalam bulan).
        $median = $this->median($values);
        // Klasifikasikan setiap alumni apakah waktu tunggunya lebih cepat, sama, atau lebih lama dari median.
        $records = $records->map(function (array $record) use ($median): array {
            $record['comparison'] = $median === null
                ? 'Belum dapat dibandingkan'
                // Gunakan toleransi epsilon untuk perbandingan float agar nilai yang setara median tidak meleset karena pembulatan.
                : (abs($record['months'] - $median) <= self::WAIT_TIME_MEDIAN_EPSILON
                    ? 'Sama dengan median'
                    : ($record['months'] < $median ? 'Lebih cepat' : 'Lebih lama'));

            return $record;
        });
        // Hitung statistik kuartil (Q1, Median/Q2, Q3, IQR, Min, Max) per program studi untuk boxplot/tabel.
        $prodiStats = $records->groupBy('nama_prodi')->map(function (Collection $prodiRecords, string $prodi): array {
            $prodiValues = $prodiRecords->pluck('months')->all(); // Ambil daftar bulan tunggu di prodi ini.
            $q1 = $this->percentile($prodiValues, 25); // Kuartil 1 (P25): 25% alumni tercepat.
            $q2 = $this->percentile($prodiValues, 50); // Kuartil 2 (P50 / Median): titik tengah masa tunggu.
            $q3 = $this->percentile($prodiValues, 75); // Kuartil 3 (P75): 75% alumni tercepat.

            return [
                'prodi' => $prodi, // Nama program studi.
                'count' => count($prodiValues), // Jumlah alumni valid di prodi.
                'q1' => $q1, // Kuartil bawah (bulan).
                'median' => $q2, // Median (bulan).
                'q3' => $q3, // Kuartil atas (bulan).
                'iqr' => $q1 === null || $q3 === null ? null : round($q3 - $q1, 1), // Interquartile Range (Q3 - Q1) sebagai ukuran sebaran.
                'min' => min($prodiValues), // Waktu tunggu tercepat (bulan).
                'max' => max($prodiValues), // Waktu tunggu terlama (bulan).
            ];
        })->sortBy(fn (array $item): array => [$item['median'] ?? 0, -$item['count']])->values()->all(); // Urutkan dari median tercepat.

        // Hitung jumlah & persentase untuk 3 kategori perbandingan terhadap median.
        $categories = ['Lebih cepat', 'Sama dengan median', 'Lebih lama'];
        $series = array_map(function (string $category) use ($records): array {
            $count = $records->where('comparison', $category)->count(); // Hitung alumni di kategori ini.

            return [
                'label' => $category, // Nama kategori perbandingan.
                'count' => $count, // Jumlah alumni.
                'percentage' => $this->percentage($count, $records->count()), // Persentase dari total responden valid.
            ];
        }, $categories);

        // Kembalikan payload lengkap grafik Waktu Tunggu ke GrafikUniv.vue.
        return [
            'key' => 'wait_time', // Key indikator.
            'type' => 'wait_time', // Tipe chart waktu tunggu.
            'title' => 'Waktu memperoleh pekerjaan', // Judul grafik.
            'subtitle' => 'Perbandingan setiap alumni terhadap median waktu memperoleh pekerjaan.', // Subjudul.
            'summary' => [
                'median_months' => $median, // Median universitas (bulan).
                'response_count' => $records->count(), // Total responden valid.
                'p25_months' => $this->percentile($values, 25), // Kuartil 1 universitas (P25).
                'p75_months' => $this->percentile($values, 75), // Kuartil 3 universitas (P75).
            ],
            'series' => $series, // Distribusi 3 kategori vs median.
            'prodi_stats' => $prodiStats, // Statistik kuartil per program studi.
            'records' => $records->sortBy('months')->values()->all(), // Daftar individu terurut dari tercepat.
            'methodology' => [
                'formula' => 'Median dihitung dari F502 atau F506 yang berlaku setelah percabangan F504.',
                'denominator' => 'Alumni dengan jawaban waktu tunggu numerik yang valid.',
                'source' => 'kuesioner_jawaban.F502, kuesioner_jawaban.F504, kuesioner_jawaban.F506',
            ],
        ];
    }

    /**
     * Menyusun data detail waktu tunggu per alumni tanpa memuat data grafik lain.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function waitTimeRecords(Collection $rows, array $responses): Collection
    {
        // Ekstrak angka bulan tunggu dari kolom view `wait_months` atau jawaban F502/F506; buang nilai null/negatif.
        return $rows->map(function (object $row) use ($responses): ?array {
            $answers = $responses[(int) $row->biodata_id] ?? [];
            $value = property_exists($row, 'wait_months')
                ? $this->numericValue($row->wait_months)
                : $this->numericValue($answers['F502']['answer'] ?? null);
            $source = property_exists($row, 'wait_source') ? $row->wait_source : 'F502';

            if ($value === null && ! property_exists($row, 'wait_months')) {
                $value = $this->numericValue($answers['F506']['answer'] ?? null);
                $source = 'F506';
            }

            if ($value === null || $value < 0) {
                return null;
            }

            return [
                'biodata_id' => (int) $row->biodata_id,
                'nim' => $row->nim,
                'nama' => $row->nama ?: 'Tanpa nama',
                'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi',
                'nama_perusahaan' => $row->nama_perusahaan ?: 'Belum tercatat',
                'months' => round($value, 2),
                'source' => $source,
            ];
        })->filter()->values();
    }

    /**
     * Menyusun grafik pendapatan dengan ambang 1,2 kali UMP provinsi kerja.
     *
     * @return array<string, mixed>
     */
    private function salaryChart(Collection $rows, Collection $umpRows): array
    {
        // Jika data berasal dari SQL view `v_analytics_salary_ump` (punya `ump_year`), gunakan formatter view; selainnya hitung manual.
        $salary = $rows->first() && property_exists($rows->first(), 'ump_year')
            ? $this->salaryFromAnalyticsView($rows)
            : $this->salaryVsUmp($rows, $umpRows);
        $records = collect($salary['records']);
        // Saring hanya alumni yang memiliki perbandingan UMP valid (boolean true/false).
        $comparableRecords = collect($salary['comparable_records'] ?? $records->filter(fn (array $record): bool => is_bool($record['meets_ump'] ?? null)));
        $meeting = $comparableRecords->where('meets_ump', true)->count();
        $comparable = $comparableRecords->count();

        // Kembalikan payload lengkap grafik Pendapatan vs 1,2x UMP ke GrafikUniv.vue.
        return [
            'key' => 'salary_vs_ump', // Key indikator.
            'type' => 'salary', // Tipe chart gaji vs UMP.
            'title' => 'Pendapatan per bulan dibandingkan 1,2× UMP', // Judul utama.
            'subtitle' => 'Data gaji menggunakan biodata.gaji dan dibandingkan dengan 1,2 kali UMP provinsi tempat kerja.', // Subjudul.
            'summary' => [
                'population' => $rows->count(), // Total populasi alumni pada filter aktif.
                'comparable_count' => $comparable, // Jumlah alumni yang punya gaji > 0 dan UMP provinsi valid.
                'meeting_count' => $meeting, // Jumlah alumni dengan gaji >= 1,2x UMP provinsi.
                'below_count' => $comparable - $meeting, // Jumlah alumni dengan gaji < 1,2x UMP provinsi.
                'not_comparable_count' => max($rows->count() - $comparable, 0), // Alumni yang gaji atau UMP provinsinya belum terdata.
                'meeting_percentage' => $this->percentage($meeting, $comparable), // Persentase pemenuhan = (meeting / comparable) * 100%.
                'median_salary' => $this->median($records->pluck('salary')->all()), // Median gaji keseluruhan (Rp).
                'lowest_salary' => $records->min('salary'), // Gaji terendah tercatat (Rp).
                'highest_salary' => $records->max('salary'), // Gaji tertinggi tercatat (Rp).
            ],
            'series' => collect($salary['by_prodi'])->values()->all(), // Kuartil gaji (min, Q1, median, Q3, max) per prodi.
            'regions' => collect($salary['by_province'])->values()->all(), // Kuartil gaji per provinsi tempat kerja.
            'ump_by_prodi' => collect($salary['by_prodi_ump'] ?? [])->values()->all(), // Status pemenuhan 1,2x UMP per prodi (stacked bar).
            'ump_by_province' => collect($salary['by_province_ump'] ?? [])->values()->all(), // Status pemenuhan 1,2x UMP per provinsi.
            'records' => $records->sortByDesc('salary')->values()->all(), // Record individu terurut gaji tertinggi.
            'below_threshold' => $comparableRecords->where('meets_ump', false)->sortBy('salary')->values()->all(), // Daftar alumni di bawah 1,2x UMP.
            'top_salary' => $comparableRecords->sortByDesc('salary')->take(10)->values()->all(), // 10 alumni dengan gaji tertinggi.
            'methodology' => [
                'formula' => 'Memenuhi jika gaji >= 1,2 × UMP provinsi tempat kerja pada tahun UMP terpilih.',
                'denominator' => 'Alumni dengan gaji, provinsi kerja, dan UMP yang tersedia.',
                'source' => 'biodata.gaji, perusahaan.kode_provinsi, propinsi.kode_provinsi, ump.besaran',
            ],
        ];
    }

    /**
     * Mengubah baris view gaji-UMP menjadi payload yang sama dengan kalkulasi lama.
     *
     * @return array<string, mixed>
     */
    private function salaryFromAnalyticsView(Collection $rows): array
    {
        // Petakan setiap baris dari view `v_analytics_salary_ump` ke format standar gaji vs UMP.
        $allRows = $rows->map(function (object $row): array {
            $salary = $this->numericValue($row->gaji);
            $ump = $this->numericValue($row->ump);
            $threshold = $this->numericValue($row->threshold);
            // Alumni dapat dibandingkan jika gaji > 0 serta nilai UMP dan ambang 1,2x UMP tersedia.
            $isComparable = $salary !== null
                && $salary > 0
                && $ump !== null
                && $threshold !== null;

            return [
                'kode_prodi' => $row->kode_prodi,
                'biodata_id' => (int) $row->biodata_id,
                'nim' => $row->nim,
                'nama' => $row->nama ?: 'Tanpa nama',
                'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi',
                'nama_perusahaan' => $row->nama_perusahaan ?: 'Belum tercatat',
                'kode_provinsi' => $row->workplace_kode_provinsi,
                'province_code' => $row->workplace_kode_provinsi,
                'province_name' => $row->workplace_nama_provinsi ?: 'Tidak teridentifikasi',
                'salary' => $salary,
                'ump' => $ump,
                'threshold' => $threshold,
                'meets_ump' => $isComparable ? (int) $row->meets_ump === 1 : null,
            ];
        })->values();
        $comparableRows = $allRows->filter(fn (array $row): bool => is_bool($row['meets_ump']))->values();

        return [
            'summary' => $this->salarySummary($comparableRows, $rows->count()),
            'by_prodi' => $this->aggregateSalary($comparableRows, 'kode_prodi', 'nama_prodi'),
            'by_province' => $this->aggregateSalary($comparableRows, 'province_code', 'province_name'),
            'by_prodi_ump' => $this->aggregateUmpStatus($allRows, 'kode_prodi', 'nama_prodi'),
            'by_province_ump' => $this->aggregateUmpStatus($allRows, 'province_code', 'province_name'),
            'records' => $allRows->all(),
            'comparable_records' => $comparableRows->all(),
        ];
    }

    /**
     * Menyusun grafik sebaran lokasi kerja dari alamat perusahaan (belum digunakan).
     *
     * @return array<string, mixed>
     */
    private function workLocationChart(Collection $rows): array
    {
        // Agregasi jumlah alumni per provinsi tempat kerja dan ambil daftar record individunya.
        $locations = $this->workLocation($rows);
        $records = $this->workLocationRecords($rows);

        return [
            'key' => 'work_location',
            'type' => 'location',
            'title' => 'Sebaran wilayah kerja alumni',
            'subtitle' => 'Lokasi diambil dari provinsi pada data perusahaan, bukan alamat domisili alumni.',
            'summary' => [
                'mapped_count' => $records->count(),
                'province_count' => count($locations),
                'top_province' => $locations[0]['province_name'] ?? null,
            ],
            'series' => $locations,
            'regions' => $locations,
            'records' => $records->sortByDesc('province_name')->values()->all(),
            'methodology' => [
                'formula' => 'Jumlah alumni dikelompokkan berdasarkan provinsi perusahaan yang terhubung ke biodata.',
                'denominator' => 'Alumni dengan provinsi perusahaan yang terisi.',
                'source' => 'biodata.perusahaan_id, perusahaan.kode_provinsi, propinsi',
            ],
        ];
    }

    /**
     * Menyusun data detail wilayah kerja per alumni.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function workLocationRecords(Collection $rows): Collection
    {
        // Saring alumni yang memiliki kode provinsi perusahaan terisi, lalu petakan ke record lokasi kerja.
        return $rows
            ->filter(fn (object $row): bool => ! empty($row->workplace_kode_provinsi))
            ->map(fn (object $row): array => [
                'biodata_id' => (int) $row->biodata_id,
                'nim' => $row->nim,
                'nama' => $row->nama ?: 'Tanpa nama',
                'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi',
                'nama_perusahaan' => $row->nama_perusahaan ?: 'Belum tercatat',
                'province_code' => $row->workplace_kode_provinsi,
                'province_name' => $row->workplace_nama_provinsi ?: 'Tidak teridentifikasi',
            ])
            ->values();
    }

    /**
     * Menyusun grafik status pekerjaan dan indikator awal IKU 1.
     *
     * @return array<string, mixed>
     */
    private function employmentStatusChart(Collection $rows, array $responses): array
    {
        // Hitung statistik agregat status pekerjaan (F8) dan persentase IKU 1 awal.
        $status = $this->employmentStatus($rows, $responses);
        // Ambil info pendidikan lanjut tambahan dari tabel biodata.
        $biodataIds = $rows->pluck('biodata_id')->unique()->filter()->all();
        $biodataExtra = DB::table('biodata')
            ->whereIn('id', $biodataIds)
            ->get(['id', 'pendidikan_tingkat', 'perguruan_tinggi', 'pendidikan_prodi'])
            ->keyBy('id');

        // Bentuk record individu per alumni dengan menormalisasi label F8 dan melengkapi detail tempat kerja/studi.
        $records = $rows->map(function (object $row) use ($responses, $biodataExtra): ?array {
            $answer = property_exists($row, 'f8_answer')
                ? $row->f8_answer
                : ($responses[(int) $row->biodata_id]['F8']['answer'] ?? null);
            $label = $this->normalizeEmploymentStatus($answer);

            if ($label === null) {
                return null;
            }

            $alumniResponses = $responses[(int) $row->biodata_id] ?? [];
            $bioExtra = $biodataExtra->get((int) $row->biodata_id);
            $studyUniv = $alumniResponses['F18b']['answer'] ?? $alumniResponses['F18a']['answer'] ?? ($bioExtra?->perguruan_tinggi ?: null);
            $studyProdi = $alumniResponses['F18c']['answer'] ?? ($bioExtra?->pendidikan_prodi ?: null);
            $studyJenjang = $bioExtra?->pendidikan_tingkat ?: null;
            $studyTanggalMasuk = $alumniResponses['F18d']['answer'] ?? null;
            $companyName = property_exists($row, 'nama_perusahaan') && $row->nama_perusahaan
                ? $row->nama_perusahaan
                : ($alumniResponses['F5B']['answer'] ?? $alumniResponses['F2E']['answer'] ?? null);
            $position = $alumniResponses['F5C']['answer'] ?? $alumniResponses['F2G']['answer'] ?? null;
            $workplaceType = $alumniResponses['F11']['answer'] ?? null;
            $provinceName = property_exists($row, 'workplace_nama_provinsi') && $row->workplace_nama_provinsi
                ? $row->workplace_nama_provinsi
                : null;

            return [
                'biodata_id' => (int) $row->biodata_id,
                'nim' => $row->nim,
                'nama' => $row->nama ?: 'Tanpa nama',
                'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi',
                'status' => $label,
                'nama_perusahaan' => $companyName,
                'posisi_jabatan' => $position,
                'workplace_nama_provinsi' => $provinceName,
                'workplace_type' => $workplaceType ?: '-',
                'study_univ' => $studyUniv,
                'study_prodi' => $studyProdi,
                'study_jenjang' => $studyJenjang,
                'tanggal_masuk_studi' => $studyTanggalMasuk,
            ];
        })->filter()->values();
        // Agregasi distribusi status F8 per program studi.
        $prodiSeries = $records->groupBy('nama_prodi')->map(function (Collection $prodiRows, string $prodi): array {
            $total = $prodiRows->count();
            $items = $prodiRows->groupBy('status')->map(fn (Collection $group, string $label): array => [
                'label' => $label,
                'count' => $group->count(),
                'percentage' => $this->percentage($group->count(), $total),
            ])->values()->all();

            return ['prodi' => $prodi, 'total' => $total, 'items' => $items];
        })->values()->all();

        // Kembalikan payload lengkap grafik Status Pekerjaan (F8) ke GrafikUniv.vue.
        return [
            'key' => 'employment_status', // Key indikator.
            'type' => 'categorical', // Tipe chart kategorikal (donut + stacked bar + sankey).
            'title' => 'Status pekerjaan dan IKU 1', // Judul utama.
            'subtitle' => 'Distribusi status alumni berdasarkan F8.', // Subjudul.
            'summary' => [
                'answered_count' => $records->count(), // Total alumni dengan status F8 valid.
                'iku1_positive_count' => $status['iku1_positive_count'], // Jumlah alumni bekerja + wiraswasta + studi lanjut.
                'iku1_positive_percentage' => $status['iku1_positive_percentage'], // Persentase capaian awal IKU 1 terhadap total responden F8.
            ],
            'series' => $status['items'], // Distribusi 5 kategori F8 tingkat universitas.
            'prodi_series' => $prodiSeries, // Distribusi 5 kategori F8 per program studi.
            'records' => $records->all(), // Record individu lengkap dengan nama perusahaan, jabatan, & studi lanjut.
            'methodology' => [
                'formula' => 'IKU 1 awal menghitung alumni bekerja, wiraswasta, atau melanjutkan pendidikan.',
                'denominator' => 'Alumni yang memberikan jawaban F8.',
                'source' => 'kuesioner_jawaban.F8',
            ],
        ];
    }

    /**
     * Menyusun grafik kategori F14 atau F15 sekaligus detail nama alumni.
     *
     * @return array<string, mixed>
     */
    private function alignmentChart(
        Collection $rows,
        array $responses,
        string $code,
        string $title,
        ?string $chartKey = null,
    ): array {
        // Ambil jawaban F14/F15 dari view atau index jawaban, normalisasi ke label kanonik, dan buang yang tidak valid.
        $records = $rows->map(function (object $row) use ($responses, $code): ?array {
            $answer = property_exists($row, 'answer_value')
                ? $row->answer_value
                : ($responses[(int) $row->biodata_id][$code]['answer'] ?? null);
            $label = $this->normalizeAlignmentAnswer($code, $answer);

            return $label === null ? null : [
                'biodata_id' => (int) $row->biodata_id,
                'nim' => $row->nim,
                'nama' => $row->nama ?: 'Tanpa nama',
                'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi',
                'answer' => $label,
            ];
        })->filter()->values();
        // Hitung distribusi frekuensi tiap kategori jawaban, urutkan dari terbanyak.
        $series = $records->groupBy('answer')->map(fn (Collection $group, string $label): array => [
            'label' => $label,
            'count' => $group->count(),
            'percentage' => $this->percentage($group->count(), $records->count()),
        ])->sortByDesc('count')->values()->all();
        // Hitung tingkat kesesuaian per prodi (untuk F14: Sangat erat + Erat; untuk F15: Tingkat yang sama).
        $prodiSeries = $records->groupBy('nama_prodi')->map(function (Collection $prodiRows, string $prodi) use ($code): array {
            $total = $prodiRows->count();
            $items = $prodiRows->groupBy('answer')->map(fn (Collection $group, string $label): array => [
                'label' => $label,
                'count' => $group->count(),
                'percentage' => $this->percentage($group->count(), $total),
            ])->values()->all();
            $matchLabels = $code === 'F14' ? ['Sangat erat', 'Erat'] : ['Tingkat yang sama'];
            $matchCount = $prodiRows->whereIn('answer', $matchLabels)->count();

            return [
                'prodi' => $prodi,
                'total' => $total,
                'items' => $items,
                'match_count' => $matchCount,
                'match_percentage' => $this->percentage($matchCount, $total),
            ];
        })->sortByDesc('match_percentage')->values()->all();

        // Kembalikan payload lengkap grafik Keselarasan Bidang (F14) atau Tingkat Pendidikan (F15) ke GrafikUniv.vue.
        return [
            'key' => $chartKey ?? ($code === 'F14' ? 'field_alignment' : 'education_alignment'), // Key indikator F14 / F15.
            'type' => 'categorical', // Tipe chart kategorikal.
            'title' => $title, // Judul grafik.
            'subtitle' => 'Distribusi jawaban kuesioner universitas dan daftar alumni per kategori.', // Subjudul.
            'summary' => [
                'answered_count' => $records->count(), // Jumlah responden valid.
                'leading_category' => $series[0]['label'] ?? null, // Kategori jawaban terbanyak.
                'leading_percentage' => $series[0]['percentage'] ?? 0, // Persentase kategori terbanyak.
            ],
            'series' => $series, // Distribusi kategori jawaban tingkat universitas.
            'prodi_series' => $prodiSeries, // Distribusi & persentase kesesuaian (horizontal/vertical match) per prodi.
            'records' => $records->all(), // Daftar individu responden F14/F15.
            'methodology' => [
                'formula' => 'Setiap jawaban valid dihitung satu kali berdasarkan kategori pilihan.',
                'denominator' => 'Alumni yang menjawab '.$code.'.',
                'source' => 'kuesioner_jawaban.kode_pertanyaan = '.$code.', kuesioner_opsi',
            ],
        ];
    }

    /**
     * Cache memori lokal target response rate per tahun dalam satu lifecycle request.
     *
     * @var array<string, float>
     */
    protected array $targetResponseRateCache = [];

    /**
     * Mengambil target response rate dinamis berdasarkan tahun atau kuesioner aktif.
     */
    public function resolveTargetResponseRate(?string $year = null): float
    {
        // Gunakan cache per tahun agar query database tidak berulang dalam satu request.
        $cacheKey = (string) ($year ?? 'active');
        if (isset($this->targetResponseRateCache[$cacheKey])) {
            return $this->targetResponseRateCache[$cacheKey];
        }

        // Cari target_response_rate dari konfigurasi kuesioner tahun yang dipilih.
        $target = null;
        if ($year !== null && is_numeric($year)) {
            $target = Kuesioner::where('year', (int) $year)->value('target_response_rate');
        }

        // Jika tahun tidak spesifik atau belum punya target, ambil dari kuesioner yang sedang aktif.
        if ($target === null) {
            $target = Kuesioner::where('is_active', true)->value('target_response_rate');
        }

        // Default fallback target adalah 60.0% jika belum dikonfigurasi di database.
        return $this->targetResponseRateCache[$cacheKey] = (float) ($target ?? 60.0);
    }

    /**
     * Menyusun response rate per prodi tanpa menghitung indikator lain.
     *
     * @return array<string, mixed>
     */
    private function responseRateChart(Collection $rows, float $target = 60.0): array
    {
        // Hitung capaian response rate per prodi.
        $series = $this->responseByProdi($rows, $target);
        // Ambil detail profil kerja, domisili, dan pendidikan untuk tabel drill-down alumni.
        $profileDetails = $this->responseRateProfileDetails($rows);
        $population = $rows->count(); // Total populasi alumni pada filter aktif (N).
        $respondents = $rows->where('answered', '>', 0)->count(); // Total alumni yang sudah mengisi (t).
        $unanswered = max($population - $respondents, 0); // Total alumni yang belum mengisi.
        $rate = $this->percentage($respondents, $population); // Persentase response rate keseluruhan.
        $unansweredRate = $this->percentage($unanswered, $population); // Persentase belum mengisi.
        // Hitung batas minimal responden berdasarkan rumus Slovin: n_min = ceil(N / (1 + N * e^2)).
        $slovinError = (float) config('iku.s1.slovin_error', 0.023);
        $minimumRespondents = $population > 0
            ? (int) ceil($population / (1 + ($population * ($slovinError ** 2))))
            : 0;

        // Kembalikan payload lengkap Response Rate Universitas beserta tabel rincian alumni ke GrafikUniv.vue.
        return [
            'key' => 'response_rate', // Key indikator.
            'type' => 'response_rate', // Tipe chart response rate.
            'title' => 'Response rate universitas', // Judul utama.
            'subtitle' => 'Perbandingan partisipasi alumni antarprogram studi.', // Subjudul.
            'summary' => [
                'population' => $population, // Total populasi kohort (N).
                'respondents' => $respondents, // Total alumni yang sudah mengisi kuesioner (t).
                'unanswered' => $unanswered, // Total alumni belum mengisi (N - t).
                'response_rate' => $rate, // Persentase response rate: (t / N) * 100%.
                'unanswered_rate' => $unansweredRate, // Persentase belum mengisi.
                'target' => $target, // Target response rate dinamis dari tabel `kuesioner`.
                'target_gap' => round($rate - $target, 1), // Selisih capaian terhadap target.
                'minimum_respondents' => $minimumRespondents, // Sampel minimal rumus Slovin: ceil(N / (1 + N * e^2)).
                'slovin_error' => $slovinError, // Batas galat Slovin (default 0.023 = 2.3%).
            ],
            'series' => $series, // Data capaian response rate per program studi.
            'records' => $rows->map(function (object $row) use ($profileDetails): array {
                $profile = $profileDetails->get((int) $row->biodata_id); // Ambil detail profil kerja/domisili/studi hasil batch query.

                return [
                    'biodata_id' => (int) $row->biodata_id, // ID biodata.
                    'user_id' => (int) $row->user_id, // ID user akun alumni.
                    'nim' => $row->nim, // NIM alumni.
                    'nama' => $row->nama ?: 'Tanpa nama', // Nama alumni.
                    'kode_prodi' => $row->kode_prodi, // Kode prodi.
                    'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi', // Nama prodi.
                    'tahun_lulus' => (string) ($row->tahun_lulus ?? ''), // Tahun kelulusan.
                    'status' => (int) $row->answered > 0 ? 'Sudah Mengisi' : 'Belum Mengisi', // Label status pengisian.
                    'answered' => (int) $row->answered > 0, // Boolean sudah mengisi atau belum.
                    'nomor_telepon' => $row->nomor_telepon ?? null, // Kontak telepon untuk follow-up.
                    'linkedin_url' => $row->linkedin_url ?? null, // Tautan profil LinkedIn.
                    'email' => $row->email ?? null, // Alamat email alumni.
                    'nama_perusahaan' => $profile?->nama_perusahaan, // Nama perusahaan tempat kerja.
                    'head_office_alamat' => $profile?->head_office_alamat, // Alamat kantor pusat perusahaan.
                    'head_office_lokasi' => $this->locationLabel(
                        $profile?->head_office_city,
                        $profile?->head_office_province,
                        $profile?->head_office_country,
                    ), // Label ringkas lokasi perusahaan (Kota, Provinsi, Negara).
                    'head_office_kode_pos' => $profile?->head_office_kode_pos, // Kode pos perusahaan.
                    'domisili_alamat' => $profile?->domisili_alamat, // Alamat domisili aktif alumni.
                    'domisili_saat_ini' => $this->locationLabel(
                        $profile?->domisili_city,
                        $profile?->domisili_province,
                    ), // Label ringkas kota & provinsi domisili alumni.
                    'domisili_kode_pos' => $profile?->domisili_kode_pos, // Kode pos domisili.
                    'bidang_pekerjaan' => $profile?->bidang_pekerjaan, // Bidang pekerjaan alumni.
                    'divisi' => $profile?->divisi, // Divisi/departemen kerja.
                    'posisi_jabatan' => $profile?->posisi_jabatan ?: $profile?->posisi_wiraswasta, // Jabatan kerja atau posisi wiraswasta.
                    'skills' => $profile?->skills, // Daftar keahlian dari profil/LinkedIn.
                    'experience' => $profile?->experience, // Pengalaman kerja.
                    'kategori_pekerjaan' => $profile?->kategori_pekerjaan, // Kategori pekerjaan.
                    'pendidikan_tingkat' => $profile?->pendidikan_tingkat, // Jenjang studi lanjut.
                    'perguruan_tinggi' => $profile?->perguruan_tinggi, // Kampus studi lanjut.
                    'pendidikan_prodi' => $profile?->pendidikan_prodi, // Prodi studi lanjut.
                    'last_response_at' => $row->last_response_at ? date('d-m-Y H:i', strtotime($row->last_response_at)) : null, // Waktu pengisian terakhir.
                ];
            })->values()->all(),
            'methodology' => [
                'formula' => 'Alumni unik yang memenuhi kriteria responden dibagi seluruh populasi kohort × 100%.',
                'formula_detail' => 'R = (t / N) x 100%; n_min = ceil(N / (1 + N x e^2)), e = 0.023.',
                'denominator' => 'Seluruh alumni pada tahun kelulusan dan program studi terpilih.',
                'source' => 'v_analytics_response_rate (answered dan last_response_at)',
            ],
        ];
    }

    /**
     * Mengambil detail profil untuk tabel drill-down response rate dalam satu query.
     *
     * Data perusahaan memakai master head office, sedangkan lokasi alumni memakai
     * domisili aktif pada biodata. Query dibatasi pada biodata yang sudah masuk
     * kohort agar halaman analitik tetap read-only dan tidak memicu N+1 query.
     *
     * @return Collection<int, object>
     */
    private function responseRateProfileDetails(Collection $rows): Collection
    {
        // Kumpulkan semua biodata_id unik dari baris response rate.
        $biodataIds = $rows->pluck('biodata_id')->filter()->unique()->values();

        if ($biodataIds->isEmpty()) {
            return collect();
        }

        // Ambil profil lengkap (pekerjaan, perusahaan, domisili, pendidikan) dalam satu batch query.
        return DB::table('biodata')
            ->leftJoin('perusahaan as company', 'biodata.perusahaan_id', '=', 'company.id')
            ->leftJoin('propinsi as office_province', 'company.kode_provinsi', '=', 'office_province.kode_provinsi')
            ->leftJoin('kabupaten as office_city', 'company.kode_kabupaten', '=', 'office_city.kode_kabupaten')
            ->leftJoin('ref_negara as office_country', 'company.kode_negara', '=', 'office_country.kode_negara')
            ->leftJoin('propinsi as domicile_province', 'biodata.kode_provinsi', '=', 'domicile_province.kode_provinsi')
            ->leftJoin('kabupaten as domicile_city', 'biodata.kode_kabupaten', '=', 'domicile_city.kode_kabupaten')
            ->whereIn('biodata.id', $biodataIds)
            ->get([
                'biodata.id as biodata_id',
                'biodata.alamat_saat_ini as domisili_alamat',
                'biodata.kode_pos as domisili_kode_pos',
                'biodata.bidang_pekerjaan',
                'biodata.divisi',
                'biodata.posisi_jabatan',
                'biodata.posisi_wiraswasta',
                'biodata.skills',
                'biodata.experience',
                'biodata.kategori_pekerjaan',
                'biodata.pendidikan_tingkat',
                'biodata.perguruan_tinggi',
                'biodata.pendidikan_prodi',
                'company.nama_perusahaan',
                'company.alamat as head_office_alamat',
                'company.kode_pos as head_office_kode_pos',
                'office_province.nama_provinsi as head_office_province',
                'office_city.nama_kabupaten as head_office_city',
                'office_country.nama_negara as head_office_country',
                'domicile_province.nama_provinsi as domisili_province',
                'domicile_city.nama_kabupaten as domisili_city',
            ])
            ->keyBy('biodata_id');
    }

    /**
     * Membentuk label wilayah yang ringkas untuk tabel analitik (termasuk negara untuk luar negeri).
     */
    private function locationLabel(?string $city, ?string $province, ?string $country = null): ?string
    {
        // Gabungkan bagian lokasi yang tidak kosong dengan koma (Kota, Provinsi, Negara).
        $parts = array_values(array_filter([$city, $province, $country], fn (?string $value): bool => filled($value)));

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * Menyusun grafik audit kelengkapan profil alumni (belum digunakan).
     *
     * @return array<string, mixed>
     */
    private function profileCompletionChart(Collection $rows): array
    {
        // Hitung jumlah alumni dengan profil lengkap vs belum lengkap.
        $complete = $rows->where('is_profile_complete', 1)->count();
        $incomplete = max($rows->count() - $complete, 0);

        return [
            'key' => 'profile_completion',
            'type' => 'categorical',
            'title' => 'Kelengkapan profil alumni',
            'subtitle' => 'Status kelengkapan identitas dan kontak dasar alumni (nama, NIM, telepon, email) pada tahun lulusan terpilih.',
            'summary' => [
                'population' => $rows->count(),
                'complete_count' => $complete,
                'percentage' => $this->percentage($complete, $rows->count()),
            ],
            'series' => [
                ['label' => 'Lengkap', 'count' => $complete, 'percentage' => $this->percentage($complete, $rows->count())],
                ['label' => 'Belum lengkap', 'count' => $incomplete, 'percentage' => $this->percentage($incomplete, $rows->count())],
            ],
            'records' => $rows->map(fn (object $row): array => [
                'biodata_id' => (int) $row->biodata_id,
                'nim' => $row->nim,
                'nama' => $row->nama ?: 'Tanpa nama',
                'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi',
                'status' => (int) $row->is_profile_complete === 1 ? 'Lengkap' : 'Belum lengkap',
            ])->values()->all(),
            'methodology' => [
                'formula' => 'Profil lengkap mengikuti status audit profil pada view rekap alumni.',
                'denominator' => 'Seluruh alumni pada tahun lulusan dan prodi terpilih.',
                'source' => 'v_analytics_population.is_profile_complete',
            ],
        ];
    }

    /**
     * Membuat KPI ringkas dan denominator setiap indikator.
     *
     * @param  array<int, array<string, array{answer: string, json: mixed}>>  $responses
     * @param  array<string, mixed>  $salary
     * @return array<string, mixed>
     */
    private function summary(Collection $rows, array $responses, array $salary): array
    {
        // Ringkasan KPI utama dari populasi, responden wajib univ, median masa tunggu, dan gaji vs UMP.
        $population = $rows->count();
        $respondents = $rows->where('answered_mandatory_univ', '>', 0)->count();
        $waitValues = $this->waitValues($rows, $responses);

        return [
            'population' => $population,
            'respondents' => $respondents,
            'response_rate' => $this->percentage($respondents, $population),
            'median_wait_months' => $this->median($waitValues),
            'wait_response_count' => count($waitValues),
            'median_salary' => $salary['summary']['median_salary'],
            'salary_comparable_count' => $salary['summary']['comparable_count'],
            'salary_meeting_ump_percentage' => $salary['summary']['meeting_percentage'],
            'salary_missing_count' => $salary['summary']['not_comparable_count'],
        ];
    }

    /**
     * Menghitung response rate untuk setiap program studi dengan target dinamis.
     *
     * @return array<int, array<string, mixed>>
     */
    private function responseByProdi(Collection $rows, float $target = 60.0): array
    {
        return $rows->groupBy('kode_prodi')->map(function (Collection $prodiRows) use ($target): array {
            $population = $prodiRows->count(); // Total populasi alumni di prodi ini.
            $respondents = $prodiRows->where('answered', '>', 0)->count(); // Jumlah alumni yang sudah mengisi kuesioner.
            $unanswered = max($population - $respondents, 0); // Jumlah alumni yang belum mengisi.
            $rate = $this->percentage($respondents, $population); // Rumus: (respondents / population) * 100%.
            $unansweredRate = $this->percentage($unanswered, $population); // Persentase belum mengisi.
            $gap = round($rate - $target, 1); // Selisih capaian terhadap target standar (positif = melampaui target).
            $targetLabel = $this->formatPercentLabel($target);
            $warningFloor = min(30.0, $target);
            // Tentukan status capaian & warna batang: Hijau (>= target), Kuning (30%-<target), Merah (<30%).
            $status = $rate >= $target
                ? ['key' => 'met', 'label' => 'Capaian Baik', 'meaning' => "{$targetLabel} atau lebih", 'color' => '#0D542B']
                : ($rate >= $warningFloor
                    ? ['key' => 'warning', 'label' => 'Perlu Ditingkatkan', 'meaning' => "30% hingga kurang dari {$targetLabel}", 'color' => '#D97706']
                    : ['key' => 'danger', 'label' => 'Perlu Perhatian', 'meaning' => 'Kurang dari 30%', 'color' => '#DC2626']);

            return [
                'kode_prodi' => $prodiRows->first()->kode_prodi,
                'nama_prodi' => $prodiRows->first()->nama_prodi ?: 'Tanpa prodi',
                'population' => $population,
                'respondents' => $respondents,
                'unanswered' => $unanswered,
                'response_rate' => $rate,
                'unanswered_rate' => $unansweredRate,
                'target' => $target,
                'target_gap' => $gap,
                'status_key' => $status['key'],
                'status_label' => $status['label'],
                'status_meaning' => $status['meaning'],
                'status_color' => $status['color'],
            ];
        })->sortByDesc('response_rate')->values()->all();
    }

    /**
     * Memformat persentase target untuk label status, misalnya 50 menjadi "50%" dan 62.5 menjadi "62,5%".
     */
    private function formatPercentLabel(float $value): string
    {
        // Format angka desimal dengan koma (1 angka belakang koma) dan hapus nol berlebih di akhir.
        return rtrim(rtrim(number_format($value, 1, ',', ''), '0'), ',').'%';
    }

    /**
     * Mengubah F502/F506 menjadi bulan tunggal sesuai alur percabangan.
     *
     * @param  array<int, array<string, array{answer: string, json: mixed}>>  $responses
     * @return array<string, mixed>
     */
    private function waitTime(Collection $rows, array $responses): array
    {
        // Kumpulkan seluruh nilai bulan tunggu valid (F502 atau F506).
        $values = $this->waitValues($rows, $responses);
        // Kelompok rentang bulan masa tunggu untuk distribusi ringkas.
        $distribution = [
            ['label' => '0–3 bulan', 'min' => 0, 'max' => 3],
            ['label' => '4–6 bulan', 'min' => 4, 'max' => 6],
            ['label' => '7–12 bulan', 'min' => 7, 'max' => 12],
            ['label' => '>12 bulan', 'min' => 13, 'max' => null],
        ];

        // Hitung jumlah dan persentase alumni pada tiap bucket rentang masa tunggu.
        $buckets = array_map(function (array $bucket) use ($values): array {
            $count = count(array_filter($values, function (float $value) use ($bucket): bool {
                return $value >= $bucket['min'] && ($bucket['max'] === null || $value <= $bucket['max']);
            }));

            return [
                'label' => $bucket['label'],
                'count' => $count,
                'percentage' => $this->percentage($count, count($values)),
            ];
        }, $distribution);

        // Hitung median masa tunggu per program studi, diurutkan dari median terbesar.
        $byProdi = $rows->groupBy('kode_prodi')->map(function (Collection $prodiRows) use ($responses): array {
            $prodiValues = $this->waitValues($prodiRows, $responses);

            return [
                'kode_prodi' => $prodiRows->first()->kode_prodi,
                'nama_prodi' => $prodiRows->first()->nama_prodi ?: 'Tanpa prodi',
                'response_count' => count($prodiValues),
                'median_months' => $this->median($prodiValues),
            ];
        })->sortByDesc('median_months')->values()->all();

        return [
            'response_count' => count($values),
            'median_months' => $this->median($values),
            'p25_months' => $this->percentile($values, 25),
            'p75_months' => $this->percentile($values, 75),
            'distribution' => $buckets,
            'by_prodi' => $byProdi,
        ];
    }

    /**
     * Mengambil angka bulan dari jawaban F502 atau F506 yang berlaku.
     *
     * @param  array<int, array<string, array{answer: string, json: mixed}>>  $responses
     * @return array<int, float>
     */
    private function waitValues(Collection $rows, array $responses): array
    {
        // Ambil nilai numerik dari F502 (sebelum/sesudah lulus) atau fallback ke F506 jika F502 kosong.
        $values = [];
        foreach ($rows as $row) {
            $answers = $responses[(int) $row->biodata_id] ?? [];
            $value = $this->numericValue($answers['F502']['answer'] ?? null);
            $value ??= $this->numericValue($answers['F506']['answer'] ?? null);

            if ($value !== null && $value >= 0) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * Membandingkan gaji dengan UMP berdasarkan provinsi tempat bekerja.
     *
     * @return array<string, mixed>
     */
    private function salaryVsUmp(Collection $rows, Collection $umpRows): array
    {
        $umpByProvince = $umpRows->keyBy('kode_provinsi'); // Peta besaran UMP berdasarkan kode provinsi tempat bekerja.
        $allRows = $rows->map(function (object $row) use ($umpByProvince): array {
            $salary = $this->numericValue($row->gaji); // Gaji bulanan alumni dalam Rupiah.
            $ump = $row->workplace_kode_provinsi ? $umpByProvince->get($row->workplace_kode_provinsi) : null;
            $umpValue = $ump ? (float) $ump->besaran : null; // Nominal UMP provinsi tempat kerja.
            // Rumus ambang kelayakan gaji: 1,2 x UMP provinsi tempat kerja.
            $threshold = $umpValue !== null ? round($umpValue * self::SALARY_UMP_MULTIPLIER, 2) : null;
            $isComparable = $salary !== null && $salary > 0 && $threshold !== null; // Dapat dibandingkan jika gaji & UMP sama-sama valid.

            return [
                'kode_prodi' => $row->kode_prodi,
                'biodata_id' => (int) $row->biodata_id,
                'nim' => $row->nim,
                'nama' => $row->nama ?: 'Tanpa nama',
                'nama_prodi' => $row->nama_prodi ?: 'Tanpa prodi',
                'nama_perusahaan' => $row->nama_perusahaan ?: 'Belum tercatat',
                'kode_provinsi' => $row->workplace_kode_provinsi,
                'province_code' => $row->workplace_kode_provinsi,
                'province_name' => $row->workplace_nama_provinsi ?: 'Tidak teridentifikasi',
                'salary' => $salary,
                'ump' => $umpValue,
                'threshold' => $threshold,
                'meets_ump' => $isComparable ? $salary >= $threshold : null, // True jika gaji >= 1,2x UMP, false jika di bawah, null jika tidak bisa dibandingkan.
            ];
        })->values();
        $comparableRows = $allRows->filter(fn (array $row): bool => is_bool($row['meets_ump']))->values();

        return [
            'summary' => $this->salarySummary($comparableRows, $rows->count()),
            'by_prodi' => $this->aggregateSalary($comparableRows, 'kode_prodi', 'nama_prodi'),
            'by_province' => $this->aggregateSalary($comparableRows, 'province_code', 'province_name'),
            'by_prodi_ump' => $this->aggregateUmpStatus($allRows, 'kode_prodi', 'nama_prodi'),
            'by_province_ump' => $this->aggregateUmpStatus($allRows, 'province_code', 'province_name'),
            'records' => $allRows->all(),
            'comparable_records' => $comparableRows->all(),
        ];
    }

    /**
     * Menghasilkan ringkasan gaji yang dapat dan belum dapat dinilai.
     *
     * @return array<string, mixed>
     */
    private function salarySummary(Collection $rows, int $population): array
    {
        // Hitung jumlah alumni yang memenuhi >= 1,2x UMP dari total yang bisa dibandingkan.
        $meeting = $rows->where('meets_ump', true)->count();
        $comparable = $rows->count();

        return [
            'median_salary' => $this->median($rows->pluck('salary')->all()),
            'comparable_count' => $comparable,
            'meeting_count' => $meeting,
            'below_count' => $comparable - $meeting,
            'meeting_percentage' => $this->percentage($meeting, $comparable),
            'not_comparable_count' => max($population - $comparable, 0),
        ];
    }

    /**
     * Mengagregasi median dan status UMP untuk prodi atau provinsi.
     *
     * @return array<int, array<string, mixed>>
     */
    private function aggregateSalary(Collection $rows, string $groupKey, string $labelKey): array
    {
        // Kelompokkan data gaji per prodi atau per provinsi, hitung min/Q1/median/Q3/max untuk boxplot & tabel.
        return $rows->groupBy($groupKey)->map(function (Collection $group) use ($groupKey, $labelKey): array {
            $comparable = $group->count(); // Jumlah alumni comparable pada kelompok ini.
            $meeting = $group->where('meets_ump', true)->count(); // Jumlah yang gajinya >= 1,2x UMP.
            $first = $group->first(); // Baris contoh untuk mengambil key & label kelompok.

            return [
                'key' => (string) data_get($first, $groupKey, ''), // Kode prodi atau kode provinsi.
                'label' => data_get($first, $labelKey, 'Tanpa label'), // Nama prodi atau nama provinsi.
                'count' => $comparable, // Jumlah responden comparable.
                'meeting_count' => $meeting, // Jumlah memenuhi ambang UMP.
                'below_count' => $comparable - $meeting, // Jumlah di bawah ambang UMP.
                'meeting_percentage' => $this->percentage($meeting, $comparable), // Persentase memenuhi 1,2x UMP.
                'median_salary' => $this->median($group->pluck('salary')->all()), // Median gaji (Q2).
                'min_salary' => min($group->pluck('salary')->all()), // Gaji minimum.
                'q1_salary' => $this->percentile($group->pluck('salary')->all(), 25), // Kuartil bawah gaji (P25).
                'q3_salary' => $this->percentile($group->pluck('salary')->all(), 75), // Kuartil atas gaji (P75).
                'max_salary' => max($group->pluck('salary')->all()), // Gaji maksimum.
                'ump' => $this->median($group->pluck('ump')->all()), // Nilai median UMP referensi di kelompok ini.
            ];
        })->sortByDesc('count')->values()->all();
    }

    /**
     * Mengagregasi status pembanding UMP termasuk alumni yang belum dapat dibandingkan.
     *
     * @return array<int, array<string, mixed>> Statistik status UMP per kelompok.
     */
    private function aggregateUmpStatus(Collection $rows, string $groupKey, string $labelKey): array
    {
        // Agregasi 3 status UMP (Memenuhi, Di Bawah, Belum Dapat Dibandingkan) per prodi atau per provinsi.
        return $rows->groupBy($groupKey)->map(function (Collection $group) use ($groupKey, $labelKey): array {
            $total = $group->count();
            $meets = $group->whereStrict('meets_ump', true)->count();
            $below = $group->whereStrict('meets_ump', false)->count();
            $unavailable = $group->filter(fn (mixed $r): bool => data_get($r, 'meets_ump') === null)->count();
            $salaries = $group->pluck('salary')->filter(fn (mixed $salary): bool => $salary !== null && $salary > 0)->all();
            $first = $group->first();

            return [
                'key' => (string) data_get($first, $groupKey, ''),
                'label' => data_get($first, $labelKey, 'Tanpa label'),
                'total' => $total,
                'meets' => $meets,
                'below' => $below,
                'not_comparable' => $unavailable,
                'meets_percentage' => $this->percentage($meets, $total),
                'below_percentage' => $this->percentage($below, $total),
                'not_comparable_percentage' => $this->percentage($unavailable, $total),
                'median_salary' => $this->median($salaries),
                'status_label' => $this->umpStatusLabel($meets, $total),
            ];
        })->sortByDesc('total')->values()->all();
    }

    /**
     * Menghasilkan label ringkas status pemenuhan UMP.
     */
    private function umpStatusLabel(int $meetingCount, int $total): string
    {
        // Klasifikasi label status UMP: >=80% Memenuhi Mayoritas, >=50% Sebagian Memenuhi, <50% Perlu Perhatian.
        $percentage = $this->percentage($meetingCount, $total);

        return $percentage >= 80 ? 'Memenuhi Mayoritas' : ($percentage >= 50 ? 'Sebagian Memenuhi' : 'Perlu Perhatian');
    }

    /**
     * Menghitung jumlah alumni per wilayah tempat bekerja untuk peta.
     *
     * @return array<int, array<string, mixed>>
     */
    private function workLocation(Collection $rows): array
    {
        // Kelompokkan alumni berdasarkan kode provinsi tempat bekerja, urutkan dari jumlah terbanyak.
        return $rows
            ->filter(fn (object $row): bool => ! empty($row->workplace_kode_provinsi))
            ->groupBy('workplace_kode_provinsi')
            ->map(fn (Collection $group): array => [
                'province_code' => $group->first()->workplace_kode_provinsi,
                'province_name' => $group->first()->workplace_nama_provinsi,
                'label' => $group->first()->workplace_nama_provinsi,
                'count' => $group->count(),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * Menghitung distribusi F8 serta pendekatan awal capaian IKU 1.
     *
     * IKU 1 di sini ditampilkan sebagai indikator awal berbasis status F8;
     * definisi resmi target dan periode perlu dikunci dari ketentuan institusi.
     *
     * @param  array<int, array<string, array{answer: string, json: mixed}>>  $responses
     * @return array<string, mixed>
     */
    private function employmentStatus(Collection $rows, array $responses): array
    {
        // Lima kategori baku status pekerjaan F8.
        $labels = [
            'Bekerja',
            'Belum memungkinkan bekerja',
            'Wiraswasta',
            'Melanjutkan pendidikan',
            'Sedang mencari kerja',
        ];
        $counts = array_fill_keys($labels, 0);

        // Hitung jumlah alumni pada masing-masing kategori status F8.
        foreach ($rows as $row) {
            $answer = property_exists($row, 'f8_answer')
                ? $row->f8_answer
                : ($responses[(int) $row->biodata_id]['F8']['answer'] ?? null);
            $status = $this->normalizeEmploymentStatus($answer);
            if ($status && array_key_exists($status, $counts)) {
                $counts[$status]++;
            }
        }

        $answered = array_sum($counts);
        // Hitung capaian positif awal IKU 1: Bekerja + Wiraswasta + Melanjutkan pendidikan.
        $positive = $counts['Bekerja'] + $counts['Wiraswasta'] + $counts['Melanjutkan pendidikan'];

        return [
            'items' => array_map(fn (string $label): array => [
                'label' => $label,
                'count' => $counts[$label],
                'percentage' => $this->percentage($counts[$label], $answered),
            ], $labels),
            'answered_count' => $answered,
            'iku1_positive_count' => $positive,
            'iku1_positive_percentage' => $this->percentage($positive, $answered),
            'iku1_basis' => 'Status F8: bekerja, wiraswasta, atau melanjutkan pendidikan.',
        ];
    }

    /**
     * Menyediakan definisi, formula, dan batasan untuk panel penjelasan grafik.
     *
     * @return array<string, array<string, mixed>>
     */
    private function definitions(): array
    {
        return [
            'wait_time' => [
                'title' => 'Waktu memperoleh pekerjaan',
                'formula' => 'Nilai bulan diambil dari F502 atau F506 yang berlaku setelah percabangan F504.',
                'denominator' => 'Alumni dengan jawaban bulan yang valid.',
                'source' => 'kuesioner_jawaban.F502, kuesioner_jawaban.F504, kuesioner_jawaban.F506',
            ],
            'salary_vs_ump' => [
                'title' => 'Gaji dibandingkan UMP',
                'formula' => 'Memenuhi jika biodata.gaji >= 1,2 × UMP provinsi tempat bekerja pada tahun UMP terpilih.',
                'denominator' => 'Hanya alumni dengan gaji, provinsi kerja, dan UMP yang tersedia.',
                'source' => 'biodata.gaji, perusahaan.kode_provinsi, ump',
            ],
            'work_location' => [
                'title' => 'Wilayah kerja',
                'formula' => 'Jumlah alumni dikelompokkan berdasarkan provinsi pada perusahaan terpilih.',
                'denominator' => 'Alumni dengan provinsi tempat kerja yang terisi.',
                'source' => 'perusahaan.kode_provinsi, propinsi',
            ],
            'employment_status' => [
                'title' => 'Status pekerjaan dan IKU 1',
                'formula' => 'Distribusi berdasarkan F8. Indikator IKU 1 tahap awal menghitung bekerja, wiraswasta, dan melanjutkan pendidikan.',
                'denominator' => 'Alumni yang menjawab F8.',
                'source' => 'kuesioner_jawaban.F8',
            ],
            'response_rate' => [
                'title' => 'Response rate per program studi',
                'formula' => 'Jumlah alumni dengan minimal satu jawaban wajib kuesioner universitas dibagi populasi alumni pada tahun terpilih.',
                'denominator' => 'Seluruh alumni pada tahun lulusan terpilih.',
                'source' => 'v_analytics_response_rate.answered_mandatory_univ',
            ],
        ];
    }

    /**
     * Menyusun rumus matematis eksplisit, asal tabel/kolom database, view SQL,
     * serta rincian metodologi per grafik untuk setiap indikator analitik.
     *
     * @return array<string, mixed>
     */
    private function chartMethodology(string $chartKey, float $targetResponseRate = 60.0, ?int $umpYear = null): array
    {
        $targetFormatted = number_format($targetResponseRate, 1, ',', '.');
        $umpYearLabel = $umpYear !== null ? (string) $umpYear : 'terpilih';

        $methodology = match ($chartKey) {
            'response_rate' => [
                'formula' => "Response Rate (%) = (Σ Alumni Responden Valid / Σ Populasi Kohort) × 100%  |  Belum Mengisi (%) = 100% - Response Rate (%)  |  Selisih Target (Gap) = Response Rate (%) - Target ({$targetFormatted}%)",
                'denominator' => 'N_populasi = seluruh baris alumni pada tabel biodata yang berelasi dengan data_akademik pada tahun lulusan & program studi terpilih.',
                'source' => 'Tabel: biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi), kuesioner_jawaban (biodata_id, pertanyaan_id, kode_pertanyaan, jawaban_teks, jawaban_json, updated_at), kuesioner_section_pertanyaan (pertanyaan_id, wajib), kuesioner_pertanyaan (id, kode_pertanyaan, tipe, is_active), kuesioner (year, target_response_rate) — View: v_analytics_response_rate, v_analytics_population',
                'tables' => [
                    ['table' => 'biodata', 'columns' => 'id, user_id, nim, prodi_id, nomor_telepon, email_pribadi', 'role' => 'Master identitas populasi alumni'],
                    ['table' => 'data_akademik', 'columns' => 'nim, nama, tahun_lulus', 'role' => 'Filter kohort tahun kelulusan'],
                    ['table' => 'prodi', 'columns' => 'id, kode_prodi, nama_prodi', 'role' => 'Pengelompokan program studi'],
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, pertanyaan_id, kode_pertanyaan, jawaban_teks, jawaban_json, updated_at', 'role' => 'Jawaban kuesioner universitas per alumni'],
                    ['table' => 'kuesioner_section_pertanyaan', 'columns' => 'section_id, pertanyaan_id, wajib, is_active', 'role' => 'Penempatan dan status wajib pertanyaan'],
                    ['table' => 'kuesioner_pertanyaan', 'columns' => 'id, kode_pertanyaan, tipe, is_active', 'role' => 'Definisi dan status pertanyaan'],
                    ['table' => 'kuesioner', 'columns' => 'year, is_active, target_response_rate', 'role' => "Ambang target response rate ({$targetFormatted}%)"],
                ],
                'views' => ['v_analytics_response_rate', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'stacked',
                        'title' => 'Distribusi Komposisi Responden (100% Stacked Bar)',
                        'formula' => 'Sudah Mengisi_p (%) = (n_responden,p / N_populasi,p) × 100% ; Belum Mengisi_p (%) = ((N_populasi,p - n_responden,p) / N_populasi,p) × 100%',
                        'source' => 'v_analytics_response_rate (kolom answered, prodi_id, nama_prodi)',
                    ],
                    [
                        'key' => 'ranking',
                        'title' => 'Ranking Response Rate & Target Standar',
                        'formula' => "Response Rate_p (%) = (n_responden,p / N_populasi,p) × 100% ; Gap Target_p = Response Rate_p (%) - {$targetFormatted}%",
                        'source' => 'v_analytics_response_rate + kuesioner.target_response_rate',
                    ],
                ],
            ],
            'learning_methods' => [
                'formula' => 'Rerata Skor Metode (x̄_k) = (Σ_{i=1..n_k} Skor_{i,k}) / n_k  |  Skor Bulat (INT) = ROUND(x̄_k) pada Skala Likert 1..5  |  Proporsi Skala s (%) = (n_{k,s} / n_k) × 100%',
                'scale_legend' => '1 = Tidak Sama Sekali | 2 = Kurang | 3 = Cukup Besar | 4 = Besar | 5 = Sangat Besar',
                'denominator' => 'n_k = jumlah alumni yang memberikan jawaban valid skala 1–5 pada metode pembelajaran ke-k (instrumen F21 s.d. F27).',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan IN [F21..F27], jawaban_teks, jawaban_json), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_tracer_answers, v_analytics_tracer_answers, v_analytics_population',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F21..F27), jawaban_teks, jawaban_json', 'role' => 'Skor penilaian 7 metode pembelajaran (1–5)'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Relasi responden ke program studi'],
                    ['table' => 'data_akademik', 'columns' => 'nim, tahun_lulus', 'role' => 'Filter kohort tahun lulusan'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Agregasi per program studi'],
                ],
                'views' => ['v_analytics_tracer_answers', 'v_analytics_tracer_answers', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'radar',
                        'title' => 'Diagram Radar Penekanan 7 Metode Pembelajaran',
                        'formula' => 'Skor_k = ROUND((Σ Skor_{i,k}) / n_k) untuk k ∈ {F21..F27}',
                        'source' => 'v_analytics_tracer_answers (kode_pertanyaan F21–F27)',
                    ],
                    [
                        'key' => 'line',
                        'title' => 'Diagram Garis Rata-rata Skor Penekanan Belajar (Gambar 4.3)',
                        'formula' => 'x̄_k = (Σ Skor_{i,k}) / n_k ; Skor INT_k = ROUND(x̄_k)',
                        'source' => 'v_analytics_tracer_answers (kode_pertanyaan F21–F27)',
                    ],
                    [
                        'key' => 'stacked',
                        'title' => 'Distribusi Pilihan Skala Responden (100% Stacked Bar)',
                        'formula' => 'Proporsi_{k,s} (%) = (Jumlah Alumni memilih skala s pada metode k / n_k) × 100%, dengan Σ_{s=1..5} Proporsi_{k,s} = 100%',
                        'source' => 'v_analytics_tracer_answers (distribusi skala 1–5 per kode_pertanyaan)',
                    ],
                    [
                        'key' => 'heatmap',
                        'title' => 'Peta Panas (Heatmap) Penekanan Antarprogram Studi',
                        'formula' => 'Skor_{p,k} = ROUND((Σ_{i ∈ prodi p} Skor_{i,k}) / n_{p,k})',
                        'source' => 'v_analytics_tracer_answers dikelompokkan per (nama_prodi, kode_pertanyaan)',
                    ],
                ],
            ],
            'job_search_start' => [
                'formula' => 'Proporsi Fase f & Rentang r (%) = (n_{f,r} / N_valid_F3) × 100%  |  Proporsi Fase f (%) = (Σ_r n_{f,r} / N_valid_F3) × 100%',
                'denominator' => 'N_valid_F3 = jumlah alumni dengan jawaban valid pada instrumen waktu mulai mencari pekerjaan (F3).',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan = F3, jawaban_teks, jawaban_json), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_tracer_answers, v_analytics_tracer_answers',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F3), jawaban_teks, jawaban_json', 'role' => 'Jawaban waktu mulai mencari kerja (sebelum/setelah lulus & bulan)'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Identitas alumni'],
                    ['table' => 'data_akademik', 'columns' => 'nim, tahun_lulus', 'role' => 'Filter kohort tahun lulusan'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Master program studi'],
                ],
                'views' => ['v_analytics_tracer_answers', 'v_analytics_tracer_answers', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'timing_stacked',
                        'title' => 'Diagram Batang Bertumpuk Rentang Waktu Mulai Mencari Kerja',
                        'formula' => 'Panjang batang fase = Σ n_{f,r}; label segmen (%) = (n_{f,r} / Σ_r n_{f,r}) × 100%. Fase sebelum lulus dan tidak mencari kerja tidak dipecah; fase setelah lulus memakai r ∈ {< 6 bulan, 6–12 bulan, > 12 bulan}.',
                        'source' => 'v_analytics_tracer_answers (kuesioner_jawaban.kode_pertanyaan = F3)',
                    ],
                ],
            ],
            'job_search_methods' => [
                'formula' => 'Frekuensi Saluran m = n_m (jumlah pilihan pada opsi m)  |  Proporsi Pilihan m (%) = (n_m / Σ_j n_j) × 100% (Pertanyaan Pilihan Jamak / Multiple Response F4)',
                'denominator' => 'N_respon_F4 = total catatan pilihan saluran pencarian kerja valid yang dipilih alumni pada instrumen F4 (N_alumni = jumlah responden unik).',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan = F4, jawaban_teks, jawaban_json), kuesioner_opsi (pertanyaan_id, label, urutan), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_tracer_answers, v_analytics_tracer_answers',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F4), jawaban_teks, jawaban_json', 'role' => 'Jawaban pilihan jamak saluran pencarian kerja'],
                    ['table' => 'kuesioner_opsi', 'columns' => 'pertanyaan_id, label, urutan', 'role' => 'Referensi opsi saluran resmi kuesioner F4'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Identitas alumni'],
                    ['table' => 'data_akademik', 'columns' => 'nim, tahun_lulus', 'role' => 'Filter kohort tahun lulusan'],
                ],
                'views' => ['v_analytics_tracer_answers', 'v_analytics_tracer_answers', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'distribution',
                        'title' => 'Diagram Batang Horizontal Distribusi Saluran Pencarian Pekerjaan',
                        'formula' => 'n_m = COUNT(biodata_id memilih saluran m) ; Persentase_m (%) = (n_m / Total Respon F4) × 100%',
                        'source' => 'v_analytics_tracer_answers + kuesioner_opsi (F4)',
                    ],
                    [
                        'key' => 'lainnya_detail',
                        'title' => 'Tabel Rincian Isian Saluran Lainnya',
                        'formula' => 'Filter baris dengan answer LIKE "%lain%" atau jawaban bebas di luar opsi baku F4',
                        'source' => 'v_analytics_tracer_answers (kolom nim, nama, nama_prodi, answer)',
                    ],
                ],
            ],
            'wait_time' => [
                'formula' => 'Bulan Tunggu (W_i) = COALESCE(F502_i, F506_i)  |  Median (Q2) = P_50(W)  |  Kuartil Bawah (Q1) = P_25(W)  |  Kuartil Atas (Q3) = P_75(W)  |  IQR = Q3 - Q1',
                'denominator' => 'n_valid = jumlah alumni yang memiliki nilai numerik masa tunggu kerja (W_i >= 0 bulan) pada instrumen F502 atau F506.',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan IN [F502, F504, F506], jawaban_teks), biodata (id, nim, prodi_id, perusahaan_id), perusahaan (id, nama_perusahaan), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_wait_time, v_analytics_population',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F502, F504, F506), jawaban_teks', 'role' => 'Nilai bulan memperoleh pekerjaan pertama (F502 ≤ 6 bln, F506 > 6 bln)'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id, perusahaan_id', 'role' => 'Identitas alumni & relasi perusahaan'],
                    ['table' => 'perusahaan', 'columns' => 'id, nama_perusahaan', 'role' => 'Nama tempat bekerja alumni'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Pengelompokan kuartil per program studi'],
                ],
                'views' => ['v_analytics_wait_time', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'prodi_quartiles',
                        'title' => 'Diagram Garis Kuartil & Median Waktu Tunggu per Program Studi',
                        'formula' => 'Pos(p) = (p/100) × (n_prodi - 1) ; Q1 = P_25(W_prodi), Median (Q2) = P_50(W_prodi), Q3 = P_75(W_prodi), IQR = Q3 - Q1',
                        'source' => 'v_analytics_wait_time (kolom wait_months, wait_source, nama_prodi)',
                    ],
                ],
            ],
            'application_pipeline' => [
                'formula' => 'Spearman Rank Correlation ρ(F6, F7) & ρ(F7, F7A) | Rasio Konversi Berbobot (Weighted Conversion Rate) = (Total Tahap Akhir / Total Tahap Awal) × 100%',
                'denominator' => 'n_t = responden valid dengan jawaban numerik pada tahap terkait (F6 > 0 untuk konversi lamaran, F7 > 0 untuk konversi respons).',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan IN [F6, F7, F7A], jawaban_teks), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus, ip_kumulatif), prodi (id, nama_prodi) — View: v_analytics_tracer_answers, v_analytics_tracer_answers, v_analytics_population',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F6, F7, F7A), jawaban_teks', 'role' => 'Jumlah perusahaan dilamar (F6), merespon (F7), dan mewawancara (F7A)'],
                    ['table' => 'data_akademik', 'columns' => 'nim, tahun_lulus, ip_kumulatif', 'role' => 'Skala warna kontinu IPK (0–4) dan filter tahun kelulusan'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Identitas responden'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Filter program studi'],
                ],
                'views' => ['v_analytics_tracer_answers', 'v_analytics_tracer_answers', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'scatter_applications_responses',
                        'title' => 'Scatter Plot Hubungan Jumlah Lamaran dengan Jumlah Respons (F6 vs F7)',
                        'formula' => 'Spearman ρ(F6, F7) & p-value | Garis tren linier y = mx + c | Titik diwarnai gradasi IPK (0–4)',
                        'source' => 'v_analytics_tracer_answers (kolom answer F6, F7, dan ipk)',
                    ],
                    [
                        'key' => 'scatter_responses_interviews',
                        'title' => 'Scatter Plot Hubungan Jumlah Respons dengan Undangan Wawancara (F7 vs F7A)',
                        'formula' => 'Spearman ρ(F7, F7A) & p-value | Garis tren linier y = mx + c | Titik diwarnai gradasi IPK (0–4)',
                        'source' => 'v_analytics_tracer_answers (kolom answer F7, F7A, dan ipk)',
                    ],
                    [
                        'key' => 'conversion_stages',
                        'title' => 'Diagram Batang Horizontal Persentase Konversi Lamaran hingga Wawancara',
                        'formula' => 'Konversi Lamaran→Respons = (ΣF7/ΣF6)×100% ; Konversi Respons→Wawancara = (ΣF7A/ΣF7)×100% ; Konversi Lamaran→Wawancara = (ΣF7A/ΣF6)×100%',
                        'source' => 'v_analytics_tracer_answers (total F6, F7, F7A berbobot)',
                    ],
                ],
            ],
            'employment_status' => [
                'formula' => 'Proporsi Status s (%) = (n_s / N_valid_F8) × 100%  |  Capaian IKU 1 Awal (%) = ((n_Bekerja + n_Wiraswasta + n_StudiLanjut) / N_valid_F8) × 100%',
                'denominator' => 'N_valid_F8 = jumlah alumni yang memberikan jawaban status pekerjaan valid pada instrumen F8.',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan IN [F8, F5B, F5C, F11, F18a..F18d], jawaban_teks), biodata (id, nim, prodi_id, perusahaan_id), perusahaan (id, nama_perusahaan, kode_provinsi), propinsi (kode_provinsi, nama_provinsi), prodi (id, nama_prodi) — View: v_analytics_employment_status, v_analytics_population',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F8, F5B, F5C, F11, F18a–F18d), jawaban_teks', 'role' => 'Status aktivitas saat ini (F8) & detail pekerjaan/studi lanjut'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id, perusahaan_id', 'role' => 'Identitas alumni & relasi perusahaan'],
                    ['table' => 'perusahaan', 'columns' => 'id, nama_perusahaan, kode_provinsi', 'role' => 'Perusahaan/usaha tempat alumni bekerja'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Komposisi dan aliran status per prodi'],
                ],
                'views' => ['v_analytics_employment_status', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'donut',
                        'title' => 'Diagram Donat Proporsi Status Pekerjaan Universitas',
                        'formula' => 'Proporsi_s (%) = (n_s / N_valid_F8) × 100% ; IKU 1 (%) = ((n_Bekerja + n_Wiraswasta + n_MelanjutkanPendidikan) / N_valid_F8) × 100%',
                        'source' => 'v_analytics_employment_status (kolom f8_answer)',
                    ],
                    [
                        'key' => 'stacked',
                        'title' => 'Diagram Batang Bertumpuk 100% Komposisi Status per Prodi',
                        'formula' => 'Proporsi_{p,s} (%) = (n_{p,s} / n_p) × 100%, dengan n_p = total responden F8 pada prodi p',
                        'source' => 'v_analytics_employment_status dikelompokkan per (nama_prodi, status)',
                    ],
                    [
                        'key' => 'sankey',
                        'title' => 'Diagram Aliran Sankey Program Studi ke Status Pekerjaan',
                        'formula' => 'Bobot Aliran w(Prodi p → Status s) = COUNT(alumni ∈ prodi p dengan status F8 = s)',
                        'source' => 'v_analytics_employment_status (pasangan node nama_prodi → status)',
                    ],
                ],
            ],
            'job_search_activity' => [
                'formula' => 'Proporsi Keaktifan k (%) = (n_k / N_valid_F10) × 100%',
                'denominator' => 'N_valid_F10 = jumlah alumni yang memberikan jawaban valid pada instrumen keaktifan mencari pekerjaan dalam 4 minggu terakhir (F10).',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan = F10, jawaban_teks, jawaban_json), kuesioner_opsi (pertanyaan_id, label), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_tracer_answers, v_analytics_tracer_answers',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F10), jawaban_teks, jawaban_json', 'role' => 'Jawaban status keaktifan mencari kerja 4 minggu terakhir'],
                    ['table' => 'kuesioner_opsi', 'columns' => 'pertanyaan_id, label, urutan', 'role' => 'Daftar opsi baku instrumen F10'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Identitas responden'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Program studi alumni'],
                ],
                'views' => ['v_analytics_tracer_answers', 'v_analytics_tracer_answers', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'activity_bar',
                        'title' => 'Diagram Batang Horizontal Keaktifan Mencari Pekerjaan (F10)',
                        'formula' => 'n_k = COUNT(alumni dengan jawaban F10 = k) ; Persentase_k (%) = (n_k / N_valid_F10) × 100%',
                        'source' => 'v_analytics_tracer_answers + kuesioner_opsi (F10)',
                    ],
                ],
            ],
            'workplace_type' => [
                'formula' => 'Proporsi Jenis Instansi j (%) = (n_j / N_valid_F11) × 100%  |  Proporsi per Prodi (p, j) (%) = (n_{p,j} / n_p) × 100%',
                'denominator' => 'N_valid_F11 = jumlah alumni yang menjawab jenis tempat/instansi bekerja pada instrumen F11.',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan = F11, jawaban_teks, jawaban_json), kuesioner_opsi (pertanyaan_id, label), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_tracer_answers, v_analytics_tracer_answers',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F11), jawaban_teks, jawaban_json', 'role' => 'Jawaban jenis instansi/perusahaan tempat bekerja'],
                    ['table' => 'kuesioner_opsi', 'columns' => 'pertanyaan_id, label, urutan', 'role' => 'Referensi kategori jenis tempat kerja F11'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Identitas responden'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Agregasi komposisi sektor per prodi'],
                ],
                'views' => ['v_analytics_tracer_answers', 'v_analytics_tracer_answers', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'univ_proportion',
                        'title' => 'Diagram Donat Proporsi Jenis Instansi Universitas',
                        'formula' => 'Proporsi_j (%) = (n_j / N_valid_F11) × 100%',
                        'source' => 'v_analytics_tracer_answers (kuesioner_jawaban.kode_pertanyaan = F11)',
                    ],
                    [
                        'key' => 'by_prodi',
                        'title' => 'Diagram Batang Bertumpuk 100% Komposisi Jenis Tempat Kerja per Prodi',
                        'formula' => 'Proporsi_{p,j} (%) = (n_{p,j} / n_p) × 100%, dengan Σ_j Proporsi_{p,j} = 100%',
                        'source' => 'v_analytics_tracer_answers dikelompokkan per (nama_prodi, answer)',
                    ],
                ],
            ],
            'further_study' => [
                'formula' => 'Proporsi Jenjang d (%) = (n_d / N_studi_lanjut) × 100%  |  Proporsi Sumber Biaya b (%) = (n_b / N_studi_lanjut) × 100%  |  Proporsi PT Tujuan u pada Jenjang d (%) = (n_{d,u} / n_d) × 100%',
                'denominator' => 'N_studi_lanjut = jumlah alumni unik yang memiliki rekaman studi lanjut valid pada instrumen F12/F18 dan profil pendidikan lanjut.',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan IN [F12, F18b, F18c, F18d], jawaban_teks), biodata (id, nim, prodi_id, pendidikan_tingkat, perguruan_tinggi, pendidikan_prodi), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_tracer_answers, v_analytics_tracer_answers',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F12, F18b, F18c, F18d), jawaban_teks', 'role' => 'Sumber biaya (F12), perguruan tinggi (F18b), prodi lanjut (F18c), jenjang (F18d)'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id, pendidikan_tingkat, perguruan_tinggi, pendidikan_prodi', 'role' => 'Atribut studi lanjut pada profil alumni'],
                    ['table' => 'data_akademik', 'columns' => 'nim, tahun_lulus', 'role' => 'Filter kohort tahun lulusan'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Program studi asal alumni di UKDW'],
                ],
                'views' => ['v_analytics_tracer_answers', 'v_analytics_tracer_answers', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'degree_view',
                        'title' => 'Diagram Batang Horizontal Distribusi Jenjang Studi Lanjut',
                        'formula' => 'Proporsi Jenjang d (%) = (n_d / N_studi_lanjut) × 100% ; Drill-down PT: Proporsi_{d,u} (%) = (n_{d,u} / n_d) × 100%',
                        'source' => 'v_analytics_tracer_answers + biodata (pendidikan_tingkat, perguruan_tinggi, F18b, F18c)',
                    ],
                    [
                        'key' => 'funding_view',
                        'title' => 'Diagram Batang Horizontal Sumber Pembiayaan Studi (F12)',
                        'formula' => 'Proporsi Biaya b (%) = (n_b / N_studi_lanjut) × 100%',
                        'source' => 'v_analytics_tracer_answers (kuesioner_jawaban.kode_pertanyaan = F12)',
                    ],
                    [
                        'key' => 'records_view',
                        'title' => 'Tabel Tabulasi Lengkap Responden Studi Lanjut',
                        'formula' => 'Proyeksi individu: COALESCE(biodata.perguruan_tinggi, F18b), COALESCE(biodata.pendidikan_prodi, F18c), F12',
                        'source' => 'v_analytics_tracer_answers JOIN biodata',
                    ],
                ],
            ],
            'salary_vs_ump' => [
                'formula' => "Ambang Provinsi = ROUND(1,2 × ump.besaran, 2)  |  Status Memenuhi = 1 jika biodata.gaji >= 1,2 × UMP (tahun {$umpYearLabel})  |  Persentase Memenuhi (%) = (n_memenuhi / n_comparable) × 100%  |  Kuartil Gaji: Q1 = P_25, Median (Q2) = P_50, Q3 = P_75",
                'denominator' => 'n_comparable = jumlah alumni yang memiliki biodata.gaji > 0, terhubung ke perusahaan.kode_provinsi, dan memiliki nilai ump.besaran pada tahun UMP terpilih.',
                'source' => 'Tabel: biodata (id, nim, prodi_id, gaji, perusahaan_id), perusahaan (id, nama_perusahaan, kode_provinsi), propinsi (kode_provinsi, nama_provinsi), ump (kode_provinsi, tahun, besaran), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_salary_ump, v_analytics_population',
                'tables' => [
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id, gaji, perusahaan_id', 'role' => 'Nominal pendapatan bulanan alumni (gaji > 0)'],
                    ['table' => 'perusahaan', 'columns' => 'id, nama_perusahaan, kode_provinsi', 'role' => 'Lokasi provinsi tempat bekerja'],
                    ['table' => 'propinsi', 'columns' => 'kode_provinsi, nama_provinsi', 'role' => 'Kode provinsi penghubung ke tabel UMP'],
                    ['table' => 'ump', 'columns' => 'kode_provinsi, tahun, besaran', 'role' => "Besaran Upah Minimum Provinsi tahun {$umpYearLabel}"],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Agregasi kuartil gaji & pemenuhan UMP per prodi'],
                ],
                'views' => ['v_analytics_salary_ump', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'prodi_salary',
                        'title' => 'Diagram Garis Kuartil & Median Pendapatan per Program Studi',
                        'formula' => 'Min_p = MIN(Gaji_p), Q1_p = P_25(Gaji_p), Median_p (Q2) = P_50(Gaji_p), Q3_p = P_75(Gaji_p), Max_p = MAX(Gaji_p)',
                        'source' => 'v_analytics_salary_ump (kolom gaji, nama_prodi)',
                    ],
                    [
                        'key' => 'prodi_ump',
                        'title' => 'Diagram Batang Bertumpuk 100% Pemenuhan 1,2× UMP per Prodi',
                        'formula' => 'Memenuhi_p (%) = (COUNT(gaji >= 1,2 × ump pada prodi p) / n_p) × 100% ; Belum Memenuhi_p (%) = 100% - Memenuhi_p (%)',
                        'source' => 'v_analytics_salary_ump (kolom gaji, ump, threshold, meets_ump, nama_prodi)',
                    ],
                    [
                        'key' => 'province_ump',
                        'title' => 'Diagram Batang Bertumpuk 100% Status Pemenuhan 1,2× UMP per Provinsi',
                        'formula' => 'Memenuhi_{prov} (%) = (COUNT(gaji >= 1,2 × ump_{prov}) / n_{prov}) × 100% ; Median_{prov} = P_50(Gaji_{prov})',
                        'source' => 'v_analytics_salary_ump dikelompokkan per workplace_nama_provinsi',
                    ],
                ],
            ],
            'field_alignment' => [
                'formula' => 'Proporsi Kategori k (%) = (n_k / N_valid_F14) × 100%  |  Horizontal Match Prodi p (%) = ((n_{p, Sangat Erat} + n_{p, Erat}) / n_p) × 100%',
                'denominator' => 'N_valid_F14 = jumlah alumni yang menjawab tingkat hubungan bidang studi dengan pekerjaan pada instrumen F14.',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan = F14, jawaban_teks), kuesioner_opsi (pertanyaan_id, label), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_alignment (indicator_code = F14), v_analytics_population',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F14), jawaban_teks', 'role' => 'Jawaban hubungan bidang studi dengan pekerjaan (Sangat Erat s.d. Tidak Sama Sekali)'],
                    ['table' => 'kuesioner_opsi', 'columns' => 'pertanyaan_id, label', 'role' => 'Kamus skala keselarasan horizontal F14'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Identitas responden'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Agregasi keselarasan per program studi'],
                ],
                'views' => ['v_analytics_alignment', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'stacked_prodi',
                        'title' => 'Diagram Batang Bertumpuk 100% Komposisi Keselarasan Bidang per Prodi',
                        'formula' => 'Proporsi_{p,k} (%) = (n_{p,k} / n_p) × 100% untuk k ∈ {Sangat erat, Erat, Cukup erat, Kurang erat, Tidak sama sekali}',
                        'source' => 'v_analytics_alignment WHERE indicator_code = "F14"',
                    ],
                    [
                        'key' => 'line_match',
                        'title' => 'Diagram Garis Persentase Horizontal Match per Program Studi',
                        'formula' => 'Horizontal Match_p (%) = ((n_{p, Sangat erat} + n_{p, Erat}) / n_p) × 100%',
                        'source' => 'v_analytics_alignment WHERE indicator_code = "F14" dikelompokkan per nama_prodi',
                    ],
                    [
                        'key' => 'univ_distribution',
                        'title' => 'Diagram Donat Distribusi Keselarasan Bidang Tingkat Universitas',
                        'formula' => 'Proporsi_k (%) = (n_k / N_valid_F14) × 100%',
                        'source' => 'v_analytics_alignment WHERE indicator_code = "F14"',
                    ],
                ],
            ],
            'education_alignment' => [
                'formula' => 'Vertical Match Prodi p (%) = (n_{p, Tingkat yang sama} / n_p) × 100%  |  Proporsi Kualifikasi k pada Prodi p (%) = (n_{p,k} / n_p) × 100%',
                'denominator' => 'n_p = jumlah alumni pada program studi p yang memberikan jawaban valid pada instrumen keselarasan tingkat pendidikan (F15).',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan = F15, jawaban_teks), kuesioner_opsi (pertanyaan_id, label), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_alignment (indicator_code = F15), v_analytics_population',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F15), jawaban_teks', 'role' => 'Jawaban tingkat pendidikan yang sesuai pekerjaan (F15)'],
                    ['table' => 'kuesioner_opsi', 'columns' => 'pertanyaan_id, label', 'role' => 'Opsi tingkat pendidikan (Setingkat lebih tinggi, Tingkat yang sama, Setingkat lebih rendah, Tidak perlu pendidikan tinggi)'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Identitas responden'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Agregasi vertical match per program studi'],
                ],
                'views' => ['v_analytics_alignment', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'vertical_match',
                        'title' => 'Diagram Garis Keselarasan Tingkat Pendidikan Sesuai Pekerjaan per Prodi',
                        'formula' => 'Vertical Match_p (%) = (COUNT(answer = "Tingkat yang sama" pada prodi p) / n_p) × 100%',
                        'source' => 'v_analytics_alignment WHERE indicator_code = "F15" per nama_prodi',
                    ],
                    [
                        'key' => 'stacked_kualifikasi',
                        'title' => 'Diagram Batang Bertumpuk 100% Komposisi Kualifikasi Pendidikan per Prodi',
                        'formula' => 'Proporsi_{p,k} (%) = (n_{p,k} / n_p) × 100%, dengan Σ_k Proporsi_{p,k} = 100%',
                        'source' => 'v_analytics_alignment WHERE indicator_code = "F15" per (nama_prodi, answer_value)',
                    ],
                ],
            ],
            'mismatch_reasons' => [
                'formula' => 'Frekuensi Alasan r = n_r (jumlah pilihan pada alasan r)  |  Proporsi Alasan r (%) = (n_r / Σ_j n_j) × 100% (Pertanyaan Pilihan Jamak F16)',
                'denominator' => 'N_respon_F16 = total pilihan alasan ketidaksesuaian pekerjaan yang dicantumkan alumni pada instrumen F16 (N_alumni = responden unik F16).',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan = F16, jawaban_teks, jawaban_json), kuesioner_opsi (pertanyaan_id, label, urutan), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_tracer_answers, v_analytics_tracer_answers',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F16), jawaban_teks, jawaban_json', 'role' => 'Jawaban pilihan jamak alasan mengambil pekerjaan tidak sesuai pendidikan'],
                    ['table' => 'kuesioner_opsi', 'columns' => 'pertanyaan_id, label, urutan', 'role' => 'Referensi opsi resmi alasan pada instrumen F16'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Identitas responden'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Program studi alumni'],
                ],
                'views' => ['v_analytics_tracer_answers', 'v_analytics_tracer_answers', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'reasons_bar',
                        'title' => 'Diagram Batang Horizontal Alasan Mengambil Pekerjaan Tidak Sesuai Pendidikan',
                        'formula' => 'n_r = COUNT(pilihan alasan r pada F16) ; Persentase_r (%) = (n_r / Total Respon F16) × 100%',
                        'source' => 'v_analytics_tracer_answers + kuesioner_opsi (F16)',
                    ],
                    [
                        'key' => 'lainnya_detail',
                        'title' => 'Tabel Rincian Isian Alasan Lainnya (F16)',
                        'formula' => 'Filter baris dengan answer LIKE "%lain%" atau isian teks bebas di luar opsi baku F16',
                        'source' => 'v_analytics_tracer_answers (kolom nim, nama, nama_prodi, answer)',
                    ],
                ],
            ],
            'competency_gap' => [
                'formula' => 'Saat Lulus (A_d) = Rata-rata(F17a_d)  |  Diperlukan Kerja (B_d) = Rata-rata(F17b_d)  |  Gap Visual (Surplus/Defisit) = A_d - B_d  |  Gap Kebutuhan = B_d - A_d (Skala Likert 1-5)',
                'denominator' => 'n_d = jumlah alumni yang memiliki pasangan jawaban lengkap F17a_d (saat lulus) dan F17b_d (kebutuhan kerja) pada dimensi kompetensi ke-d (d ∈ {1..7}).',
                'source' => 'Tabel: kuesioner_jawaban (biodata_id, kode_pertanyaan IN [F17a1..F17a7, F17b1..F17b7], jawaban_teks), biodata (id, nim, prodi_id), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_tracer_answers, v_analytics_tracer_answers',
                'tables' => [
                    ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, kode_pertanyaan (F17a1–F17a7 & F17b1–F17b7), jawaban_teks', 'role' => 'Skor penguasaan kompetensi saat lulus (F17a) & tuntutan pekerjaan (F17b)'],
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id', 'role' => 'Identitas responden'],
                    ['table' => 'data_akademik', 'columns' => 'nim, tahun_lulus', 'role' => 'Filter kohort tahun lulusan'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Program studi alumni'],
                ],
                'views' => ['v_analytics_tracer_answers', 'v_analytics_tracer_answers', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'unified_gap',
                        'title' => 'Diagram Kombinasi Batang & Garis Kompetensi Saat Lulus, Diperlukan Kerja, dan Gap',
                        'formula' => 'A_d = Rata-rata(F17a_d) ; B_d = Rata-rata(F17b_d) ; Selisih Surplus/Defisit = A_d - B_d (Surplus jika >= 0, Defisit jika < 0)',
                        'source' => 'v_analytics_tracer_answers (pasangan kode F17a1..7 dan F17b1..7)',
                    ],
                ],
            ],
            'profile_completion' => [
                'formula' => 'Status Lengkap (is_profile_complete = 1) ⇔ (nama IS NOT NULL ∧ nim IS NOT NULL ∧ nomor_telepon IS NOT NULL ∧ email IS NOT NULL)  |  Kelengkapan (%) = (n_lengkap / N_populasi) × 100%',
                'denominator' => 'N_populasi = seluruh alumni terdaftar pada kohort tahun lulusan dan program studi terpilih.',
                'source' => 'Tabel: biodata (id, user_id, nim, prodi_id, nomor_telepon, email_pribadi), users (id, name, email), data_akademik (nim, nama, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_profile_completion, v_analytics_population',
                'tables' => [
                    ['table' => 'biodata', 'columns' => 'id, user_id, nim, prodi_id, nomor_telepon, email_pribadi', 'role' => 'Atribut kontak dan NIM alumni yang diaudit'],
                    ['table' => 'users', 'columns' => 'id, name, email', 'role' => 'Fallback nama dan email akun alumni'],
                    ['table' => 'data_akademik', 'columns' => 'nim, nama, tahun_lulus', 'role' => 'Data akademik nama dan tahun kelulusan'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Agregasi kelengkapan profil per program studi'],
                ],
                'views' => ['v_analytics_profile_completion', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'donut',
                        'title' => 'Diagram Donat Proporsi Kelengkapan Profil Universitas',
                        'formula' => 'Lengkap (%) = (Σ is_profile_complete / N_populasi) × 100% ; Belum Lengkap (%) = ((N_populasi - Σ is_profile_complete) / N_populasi) × 100%',
                        'source' => 'v_analytics_profile_completion (kolom is_profile_complete)',
                    ],
                    [
                        'key' => 'stacked',
                        'title' => 'Diagram Batang Bertumpuk 100% Komposisi Kelengkapan per Prodi',
                        'formula' => 'Lengkap_p (%) = (n_{p,lengkap} / N_p) × 100% ; Belum Lengkap_p (%) = (n_{p,belum} / N_p) × 100%',
                        'source' => 'v_analytics_profile_completion dikelompokkan per nama_prodi',
                    ],
                    [
                        'key' => 'heatmap',
                        'title' => 'Peta Panas (Heatmap) Pola Kelengkapan Antarprogram Studi',
                        'formula' => 'Sel (p, status) = COUNT(alumni ∈ prodi p dengan status kelengkapan terkait)',
                        'source' => 'v_analytics_profile_completion (matriks nama_prodi × status)',
                    ],
                ],
            ],
            'work_location' => [
                'formula' => 'Jumlah Alumni Provinsi prov (n_{prov}) = COUNT(biodata_id dengan workplace_kode_provinsi = prov)  |  Proporsi Provinsi prov (%) = (n_{prov} / N_terpetakan) × 100%',
                'denominator' => 'N_terpetakan = jumlah alumni yang telah terhubung ke entitas perusahaan dengan provinsi tempat kerja teridentifikasi (workplace_kode_provinsi IS NOT NULL).',
                'source' => 'Tabel: biodata (id, nim, prodi_id, perusahaan_id), perusahaan (id, nama_perusahaan, kode_provinsi, kode_kabupaten, jenis_lokasi, kode_negara), ref_negara (kode_negara, nama_negara), propinsi (kode_provinsi, nama_provinsi), data_akademik (nim, tahun_lulus), prodi (id, nama_prodi) — View: v_analytics_work_location, v_analytics_population',
                'tables' => [
                    ['table' => 'biodata', 'columns' => 'id, nim, prodi_id, perusahaan_id', 'role' => 'Relasi alumni ke perusahaan tempat bekerja'],
                    ['table' => 'perusahaan', 'columns' => 'id, nama_perusahaan, kode_provinsi, jenis_lokasi, kode_negara', 'role' => 'Entitas perusahaan dan referensi provinsi kerja'],
                    ['table' => 'ref_negara', 'columns' => 'kode_negara, nama_negara', 'role' => 'Label negara untuk lokasi kerja luar negeri'],
                    ['table' => 'propinsi', 'columns' => 'kode_provinsi, nama_provinsi', 'role' => 'Master wilayah provinsi Indonesia'],
                    ['table' => 'prodi', 'columns' => 'id, nama_prodi', 'role' => 'Sebaran wilayah kerja per program studi'],
                ],
                'views' => ['v_analytics_work_location', 'v_analytics_population'],
                'charts' => [
                    [
                        'key' => 'bar',
                        'title' => 'Diagram Batang Horizontal Distribusi Provinsi Tempat Bekerja',
                        'formula' => 'n_{prov} = COUNT(biodata_id pada provinsi prov) ; Proporsi_{prov} (%) = (n_{prov} / N_terpetakan) × 100%',
                        'source' => 'v_analytics_work_location (kolom workplace_kode_provinsi, workplace_nama_provinsi)',
                    ],
                    [
                        'key' => 'treemap',
                        'title' => 'Treemap Komposisi Wilayah Kerja',
                        'formula' => 'Luas Area_{prov} ∝ n_{prov} / N_terpetakan',
                        'source' => 'v_analytics_work_location (agregasi per workplace_nama_provinsi)',
                    ],
                    [
                        'key' => 'heatmap',
                        'title' => 'Peta Panas (Heatmap) Sebaran Wilayah Kerja Antarprogram Studi',
                        'formula' => 'Sel (p, prov) = COUNT(alumni ∈ prodi p yang bekerja di provinsi prov)',
                        'source' => 'v_analytics_work_location (matriks nama_prodi × workplace_nama_provinsi)',
                    ],
                    [
                        'key' => 'map',
                        'title' => 'Peta Geospasial Interaktif Sebaran Wilayah Kerja',
                        'formula' => 'Titik Provinsi (kode_provinsi) = Σ Alumni bekerja pada perusahaan dengan propinsi.kode_provinsi terkait',
                        'source' => 'v_analytics_work_location JOIN propinsi (kode_provinsi)',
                    ],
                ],
            ],
            default => [],
        };

        return $methodology;
    }

    /**
     * Mengambil teks jawaban dari kolom teks dan proyeksi JSON.
     */
    private function answerText(mixed $answer, mixed $json): string
    {
        // Jika format JSON valid berbentuk array, ambil kunci pilihan utama ('selected'/'pilihan'/'value') dan gabungkan dengan input tambahan jika ada.
        if (is_array($json)) {
            $selected = $json['selected'] ?? $json['pilihan'] ?? $json['value'] ?? null;
            $input = $json['input'] ?? $json['text'] ?? null;

            if (is_scalar($selected)) {
                return trim((string) $selected.($input !== null && is_scalar($input) && trim((string) $input) !== '' ? ': '.$input : ''));
            }
        }

        // Fallback ke kolom teks biasa jika JSON tidak berisi pilihan skalar.
        return is_scalar($answer) ? trim((string) $answer) : '';
    }

    /**
     * Mengambil semua pilihan jawaban, termasuk format JSON pilihan jamak.
     *
     * @return array<int, string>
     */
    private function answerValues(mixed $answer, mixed $json): array
    {
        $values = [];
        // Fungsi rekursif untuk meratakan array bersarang menjadi daftar string ter-trim.
        $collect = function (mixed $value) use (&$collect, &$values): void {
            if (is_array($value)) {
                foreach ($value as $nestedValue) {
                    $collect($nestedValue);
                }

                return;
            }

            if (is_scalar($value) && trim((string) $value) !== '') {
                $values[] = trim((string) $value);
            }
        };

        // Ekstrak nilai dari JSON jika berbentuk list atau objek dengan kunci pilihan standar.
        if (is_array($json)) {
            if (array_is_list($json)) {
                $collect($json);
            } else {
                foreach (['selected', 'pilihan', 'values', 'options', 'value'] as $key) {
                    if (array_key_exists($key, $json)) {
                        $collect($json[$key]);
                    }
                }
            }
        }

        // Jika hasil ekstraksi JSON kosong, parsing dari teks biasa dengan menjaga frase resmi yang mengandung koma/titik-koma.
        if ($values === [] && is_scalar($answer)) {
            $answerText = trim((string) $answer);

            // Opsi pertanyaan resmi kuesioner yang mengandung tanda koma atau titik-koma di dalam kalimatnya.
            // Frase ini harus diekstraksi secara utuh agar tidak terpecah menjadi potongan aneh seperti 'dll)' atau terpisah di titik-koma.
            $knownPhrasesWithCommas = [
                'Pertanyaan tidak sesuai; pekerjaan saya sekarang sudah sesuai dengan pendidikan saya',
                'Melalui relasi (misalnya dosen, orang tua, saudara, teman, dll)',
                'Melalui iklan di koran/majalah, brosur',
                'Pekerjaan saya saat ini lebih memungkinkan saya mengambil pekerjaan tambahan/jadwal yang fleksibel, dll.',
                'Pada awal meniti karir ini, saya harus menerima pekerjaan yang tidak berhubungan dengan pendidikan saya',
                'Tidak, tetapi saya sedang menunggu hasil lamaran kerja',
                'Tidak, tapi saya sedang menunggu hasil lamaran kerja',
                'Ya, saya akan mulai bekerja dalam 2 minggu ke depan',
                'Ya, tapi saya belum pasti akan bekerja dalam 2 minggu ke depan',
            ];

            // Cek kecocokan persis satu frase utuh terlebih dahulu.
            $matched = false;
            foreach ($knownPhrasesWithCommas as $phrase) {
                if ($answerText === $phrase) {
                    $values = [$phrase];
                    $matched = true;
                    break;
                }
            }

            // Jika berisi gabungan beberapa pilihan, ekstrak frase utuh dulu baru pecah sisa teks berdasarkan koma/titik-koma/pipa.
            if (! $matched) {
                $remainingText = $answerText;
                $extracted = [];
                foreach ($knownPhrasesWithCommas as $phrase) {
                    if (str_contains($remainingText, $phrase)) {
                        $extracted[] = $phrase;
                        $remainingText = str_replace($phrase, '', $remainingText);
                    }
                }

                $remainingPieces = preg_split('/\s*[,;|]\s*/', $remainingText) ?: [];
                foreach ($remainingPieces as $piece) {
                    $piece = trim($piece);
                    if ($piece !== '') {
                        $extracted[] = $piece;
                    }
                }

                $values = ! empty($extracted) ? $extracted : (preg_split('/\s*[,;|]\s*/', $answerText) ?: [$answerText]);
            }
        }

        // Kembalikan nilai unik yang tidak kosong.
        return array_values(array_unique(array_filter($values, fn (string $value): bool => $value !== '')));
    }

    /**
     * Menormalisasi label skala Likert menjadi angka 1 sampai 5 bila memungkinkan.
     */
    private function scaleValue(mixed $value): ?float
    {
        // Jika sudah berupa angka 1-5 langsung kembalikan.
        $numeric = $this->numericValue($value);
        if ($numeric !== null && $numeric >= 1 && $numeric <= 5) {
            return $numeric;
        }

        // Peta label teks skala Likert ke angka 1.0 - 5.0.
        $normalized = mb_strtolower(trim((string) $value));
        $labels = [
            'sangat rendah' => 1.0,
            'rendah' => 2.0,
            'cukup' => 3.0,
            'tinggi' => 4.0,
            'sangat tinggi' => 5.0,
            'sangat besar' => 5.0,
            'cukup besar' => 3.0,
            'besar' => 4.0,
            'kurang' => 2.0,
            'tidak sama sekali' => 1.0,
            'sangat tidak setuju' => 1.0,
            'tidak setuju' => 2.0,
            'netral' => 3.0,
            'setuju' => 4.0,
            'sangat setuju' => 5.0,
        ];

        // Cek kecocokan persis, lalu fallback ke pencocokan substring.
        if (isset($labels[$normalized])) {
            return $labels[$normalized];
        }

        foreach ($labels as $label => $score) {
            if (str_contains($normalized, $label)) {
                return $score;
            }
        }

        return null;
    }

    /**
     * Mendekode jawaban JSON lama maupun jawaban yang sudah dicast.
     */
    private function decodeJson(mixed $value): mixed
    {
        // Jika bukan string atau kosong kembalikan apa adanya; jika string JSON valid decode ke array asosiatif.
        if (! is_string($value) || trim($value) === '') {
            return $value;
        }

        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
    }

    /**
     * Mengambil angka pertama dari jawaban numerik.
     */
    private function numericValue(mixed $value): ?float
    {
        // Kembalikan null jika kosong; langsung cast float jika numerik; atau ekstrak angka pertama via regex.
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        if (preg_match('/\d+(?:[.,]\d+)?/', (string) $value, $matches) !== 1) {
            return null;
        }

        return (float) str_replace(',', '.', $matches[0]);
    }

    /**
     * Menyamakan kode dan label jawaban F14/F15 dari data tracer lama maupun baru.
     */
    private function normalizeAlignmentAnswer(string $code, ?string $value): ?string
    {
        $normalized = mb_strtolower(trim((string) $value));
        if ($normalized === '') {
            return null;
        }

        // Peta kode angka ke label standar untuk F14 (keeratan bidang) dan F15 (tingkat pendidikan).
        if ($code === 'F14') {
            $labels = [
                '1' => 'Sangat erat',
                '2' => 'Erat',
                '3' => 'Cukup erat',
                '4' => 'Kurang erat',
                '5' => 'Tidak erat',
            ];
        } else {
            $labels = [
                '1' => 'Setingkat lebih tinggi',
                '2' => 'Tingkat yang sama',
                '3' => 'Setingkat lebih rendah',
                '4' => 'Tidak perlu pendidikan tinggi',
            ];
        }

        if (isset($labels[$normalized])) {
            return $labels[$normalized];
        }

        // Urutkan dari label terpanjang agar 'Sangat erat' dicek sebelum 'Erat'.
        $orderedLabels = collect($labels)->sortByDesc(fn (string $label): int => mb_strlen($label));
        foreach ($orderedLabels as $label) {
            if (mb_strtolower($label) === $normalized || str_contains($normalized, mb_strtolower($label))) {
                return $label;
            }
        }

        return trim((string) $value);
    }

    /**
     * Menormalkan label/status F8 agar data lama dan baru tetap terbaca.
     */
    private function normalizeEmploymentStatus(?string $value): ?string
    {
        $normalized = strtolower(trim((string) $value));
        if ($normalized === '') {
            return null;
        }

        // Cocokkan kode 1-5 atau kata kunci untuk 5 status utama F8.
        if (in_array($normalized, ['1', 'bekerja', 'pekerja'], true) || str_contains($normalized, 'bekerja')) {
            if (! str_contains($normalized, 'belum memungkinkan')) {
                return 'Bekerja';
            }
        }

        if (in_array($normalized, ['2', 'belum memungkinkan bekerja'], true) || str_contains($normalized, 'belum memungkinkan')) {
            return 'Belum memungkinkan bekerja';
        }

        if (in_array($normalized, ['3', 'wiraswasta'], true) || str_contains($normalized, 'wiraswasta')) {
            return 'Wiraswasta';
        }

        if (in_array($normalized, ['4', 'melanjutkan pendidikan'], true) || str_contains($normalized, 'melanjutkan')) {
            return 'Melanjutkan pendidikan';
        }

        if (in_array($normalized, ['5', 'sedang mencari kerja'], true) || str_contains($normalized, 'mencari')) {
            return 'Sedang mencari kerja';
        }

        return null;
    }

    /**
     * Mengambil nilai numerik yang terisi saja.
     *
     * Nilai kosong (NULL, string kosong, atau teks non-numerik) dibuang sebelum
     * dikonversi agar tidak berubah menjadi 0 dan ikut menggeser statistik.
     *
     * @param  array<int, mixed>  $values
     * @return array<int, float>
     */
    private function numericValues(array $values): array
    {
        // Saring hanya elemen numerik valid dan finite (bukan NaN/INF), lalu ubah ke float.
        return array_values(array_filter(
            array_map('floatval', array_filter($values, fn (mixed $value): bool => is_numeric($value))),
            fn (float $value): bool => is_finite($value),
        ));
    }

    /**
     * Menghitung median tanpa memaksakan nilai nol ke dalam distribusi.
     *
     * @param  array<int, mixed>  $values
     */
    private function median(array $values): ?float
    {
        $values = $this->numericValues($values);
        if ($values === []) {
            return null;
        }

        // Urutkan nilai; jika jumlah genap ambil rata-rata dua titik tengah, jika ganjil ambil titik tengah.
        sort($values);
        $middle = intdiv(count($values), 2);
        $median = count($values) % 2 === 0
            ? ($values[$middle - 1] + $values[$middle]) / 2
            : $values[$middle];

        return round($median, 2);
    }

    /**
     * Menghitung rata-rata skor numerik tanpa memasukkan nilai kosong ke distribusi.
     *
     * @param  array<int, mixed>  $values
     */
    private function average(array $values): ?float
    {
        $values = $this->numericValues($values);
        if ($values === []) {
            return null;
        }

        // Hitung mean aritmetika dibulatkan 2 angka desimal.
        return round(array_sum($values) / count($values), 2);
    }

    /**
     * Menghitung persentil interpolasi sederhana untuk rentang P25–P75.
     *
     * @param  array<int, mixed>  $values
     */
    /**
     * Menghitung rata-rata skor lalu membulatkannya ke bilangan bulat terdekat.
     *
     * @param  array<int, mixed>  $values
     */
    private function averageInteger(array $values): ?int
    {
        $average = $this->average($values);

        return $average === null ? null : (int) round($average);
    }

    /**
     * Menghitung nilai persentil dengan interpolasi linear untuk sebaran data numerik (misal P25–P75).
     *
     * @param  array<int, mixed>  $values  Daftar nilai mentah sebelum penyaringan numerik.
     * @param  int  $percentile  Target persentil (0–100).
     * @return float|null Nilai persentil yang dibulatkan 2 desimal, atau null jika data kosong.
     */
    private function percentile(array $values, int $percentile): ?float
    {
        // Saring hanya nilai numerik yang valid (buang null/teks kosong agar tidak jadi 0).
        $values = $this->numericValues($values);
        if ($values === []) {
            return null;
        }

        // Urutkan data secara ascending sebelum menghitung posisi persentil.
        sort($values);
        // Rumus posisi indeks berbasis 0: pos = (p / 100) * (n - 1).
        $position = (($percentile / 100) * (count($values) - 1));
        $lower = (int) floor($position); // Indeks batas bawah (pembulatan ke bawah).
        $upper = (int) ceil($position); // Indeks batas atas (pembulatan ke atas).

        // Jika posisi tepat berada di indeks bilangan bulat, langsung kembalikan nilainya.
        if ($lower === $upper) {
            return round($values[$lower], 2);
        }

        // Interpolasi linear antara batas bawah dan batas atas sesuai bobot desimalnya.
        $weight = $position - $lower;

        // Rumus interpolasi: val[lower] + (val[upper] - val[lower]) * weight.
        return round($values[$lower] + (($values[$upper] - $values[$lower]) * $weight), 2);
    }

    /**
     * Menghitung persentase dengan pembagi aman.
     */
    private function percentage(int $numerator, int $denominator): float
    {
        // Hindari division by zero jika penyebut <= 0.
        return $denominator > 0 ? round(($numerator / $denominator) * 100, 1) : 0.0;
    }

    /**
     * Menghitung ranking nilai dengan penanganan ikatan rata-rata (tied ranks).
     *
     * @param  array<int, float|int>  $values
     * @return array<int, float>
     */
    private function rankData(array $values): array
    {
        $n = count($values);
        // Simpan pasangan nilai dan indeks aslinya sebelum diurutkan.
        $indexed = [];
        foreach ($values as $i => $v) {
            $indexed[] = ['val' => (float) $v, 'orig' => $i];
        }
        usort($indexed, fn (array $a, array $b): int => $a['val'] <=> $b['val']);

        // Berikan rank 1..N; jika ada nilai kembar (tie), gunakan rata-rata rank kelompoknya.
        $ranks = array_fill(0, $n, 0.0);
        $i = 0;
        while ($i < $n) {
            $j = $i;
            while ($j < $n - 1 && $indexed[$j + 1]['val'] == $indexed[$j]['val']) {
                $j++;
            }
            $avgRank = ($i + 1 + $j + 1) / 2.0;
            for ($k = $i; $k <= $j; $k++) {
                $ranks[$indexed[$k]['orig']] = $avgRank;
            }
            $i = $j + 1;
        }

        return $ranks;
    }

    /**
     * Menghitung nilai Cumulative Distribution Function (CDF) normal standar
     * menggunakan rumus aproksimasi numerik presisi Abramowitz & Stegun 26.2.17.
     */
    private function normalCdf(float $x): float
    {
        // Aproksimasi polinomial standar untuk mencari probabilitas ekor distribusi normal dari skor z/t.
        $t = 1.0 / (1.0 + 0.2316419 * abs($x));
        $d = 0.3989422804014327; // 1 / sqrt(2 * pi)
        $prob = $d * exp(-$x * $x / 2.0) * ($t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429)))));

        return $x > 0 ? (1.0 - $prob) : $prob;
    }

    /**
     * Menghitung koefisien korelasi rank Spearman (rho) dan p-value dua sisi.
     *
     * @param  array<int, float|int>  $x
     * @param  array<int, float|int>  $y
     * @return array{rho: ?float, p_value: ?float, n: int}
     */
    private function spearmanCorrelation(array $x, array $y): array
    {
        $n = count($x);
        // Minimal butuh 3 pasang data agar korelasi & uji t bermakna.
        if ($n < 3 || count($y) !== $n) {
            return ['rho' => null, 'p_value' => null, 'n' => $n];
        }

        // Jika salah satu variabel konstan (tidak bervariasi), korelasi = 0 dan p = 1.
        if (count(array_unique($x)) <= 1 || count(array_unique($y)) <= 1) {
            return ['rho' => 0.0, 'p_value' => 1.0, 'n' => $n];
        }

        // Ubah data mentah X dan Y menjadi peringkat (rank) dengan tie-handling.
        $rx = $this->rankData($x); // Vektor peringkat X.
        $ry = $this->rankData($y); // Vektor peringkat Y.

        // Hitung rata-rata rank X dan Y.
        $meanRx = array_sum($rx) / $n; // Rata-rata rank X.
        $meanRy = array_sum($ry) / $n; // Rata-rata rank Y.

        // Hitung kovariansi rank (pembilang) dan variasi rank masing-masing (penyebut).
        $num = 0.0; // Sum((rx_i - meanRx) * (ry_i - meanRy)).
        $denX = 0.0; // Sum((rx_i - meanRx)^2).
        $denY = 0.0; // Sum((ry_i - meanRy)^2).
        for ($i = 0; $i < $n; $i++) {
            $dx = $rx[$i] - $meanRx; // Deviasi rank X.
            $dy = $ry[$i] - $meanRy; // Deviasi rank Y.
            $num += $dx * $dy; // Akumulasi hasil kali deviasi.
            $denX += $dx * $dx; // Akumulasi kuadrat deviasi X.
            $denY += $dy * $dy; // Akumulasi kuadrat deviasi Y.
        }

        // Pengaman jika salah satu varians rank bernilai 0.
        if ($denX <= 0.0 || $denY <= 0.0) {
            return ['rho' => 0.0, 'p_value' => 1.0, 'n' => $n];
        }

        // Hitung koefisien korelasi Spearman (rho) = kovariansi / akar(varX * varY), dijepit di rentang [-1, 1].
        $rho = $num / sqrt($denX * $denY);
        $rho = max(-1.0, min(1.0, $rho));

        // Hitung signifikansi dua sisi (p-value) menggunakan statistik uji t dengan derajat bebas df = n - 2.
        $df = $n - 2;
        if (abs($rho) >= 0.999999) {
            $p = 0.0001; // Hindari pembagian nol pada (1 - rho^2) jika korelasi sempurna.
        } else {
            $t = $rho * sqrt($df / (1.0 - $rho * $rho)); // Rumus t-statistik korelasi.
            $tail = 1.0 - $this->normalCdf(abs($t)); // Peluang satu ekor dari distribusi normal standar.
            $p = 2.0 * $tail; // Peluang dua sisi (two-tailed p-value).
            $p = max(0.0001, min(1.0, $p)); // Batasi p-value pada rentang [0.0001, 1.0].
        }

        return [
            'rho' => round($rho, 4), // Koefisien korelasi Spearman dibulatkan 4 desimal.
            'p_value' => round($p, 4), // Nilai signifikansi p-value dibulatkan 4 desimal.
            'n' => $n, // Jumlah pasangan data yang diuji.
        ];
    }

    /**
     * Menghitung garis tren linier (Ordinary Least Squares) untuk koordinat scatter plot.
     *
     * @param  array<int, float|int>  $x
     * @param  array<int, float|int>  $y
     * @return array{slope: float, intercept: float, start: array{float, float}, end: array{float, float}}|null
     */
    private function calculateTrendline(array $x, array $y): ?array
    {
        $n = count($x);
        if ($n < 2) {
            return null;
        }

        // Hitung rata-rata X dan Y untuk rumus regresi linier sederhana (OLS).
        $meanX = array_sum($x) / $n;
        $meanY = array_sum($y) / $n;

        // Hitung gradien (slope) = sum((xi - meanX)(yi - meanY)) / sum((xi - meanX)^2).
        $num = 0.0;
        $den = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $dx = $x[$i] - $meanX;
            $num += $dx * ($y[$i] - $meanY);
            $den += $dx * $dx;
        }

        if ($den == 0.0) {
            return null;
        }

        // Hitung slope dan titik potong Y (intercept): y = slope * x + intercept.
        $slope = $num / $den;
        $intercept = $meanY - $slope * $meanX;

        $minX = min($x);
        $maxX = max($x);

        // Kembalikan titik awal dan akhir garis trendline dari nilai X terkecil sampai X terbesar.
        return [
            'slope' => round($slope, 4),
            'intercept' => round($intercept, 4),
            'start' => [(float) $minX, round($slope * $minX + $intercept, 2)],
            'end' => [(float) $maxX, round($slope * $maxX + $intercept, 2)],
        ];
    }
}
