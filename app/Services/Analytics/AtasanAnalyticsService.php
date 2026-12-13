<?php

namespace App\Services\Analytics;

use App\Models\EvaluasiAtasan;
use App\Models\KuesionerPertanyaan;
use App\Models\Prodi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * AtasanAnalyticsService
 *
 * Menyusun statistik evaluasi pengguna lulusan dari jawaban atasan
 * menggunakan master bank soal terpadu (`KuesionerPertanyaan` target `'atasan'`).
 *
 * Dipanggil oleh: `AtasanAnalyticsController` (rute GET `/superadmin/grafik-atasan`, `/fakultas/grafik-atasan`,
 * `/prodi/grafik-atasan`, `/biro3/grafik-atasan`, serta endpoint JSON filter dinamis).
 * Sumber data: tabel `evaluasi_atasan`, `kuesioner_jawaban`, `kuesioner_pertanyaan`, `kuesioner_opsi`,
 * `kuesioner_section_pertanyaan`, `biodata`, `data_akademik`, `ref_prodi`, `perusahaan`, dan `atasan`.
 */
class AtasanAnalyticsService
{
    /**
     * Membangun payload halaman grafik evaluasi atasan.
     *
     * @param  string|null  $requestedYear  Tahun lulusan terpilih atau `'ALL'`.
     * @param  string|null  $prodiId  Kode program studi terpilih (`ref_prodi.kode_prodi`).
     * @return array<string, mixed> Payload Inertia / JSON untuk `Shared/Analytics/GrafikAtasan.vue`:
     *                              - `filters`: `{ selected_year, selected_kode_prodi, available_years, prodis }`
     *                              - `summary`: `{ population, submitted, pending, response_rate, average_score, ... }`
     *                              - `question_stats`: statistik per butir aspek kompetensi Likert 1-5
     *                              - `readiness`: distribusi tingkat kesiapan kerja (`EVA_tingkat_kesiapan_kerja`)
     *                              - `prodi_metrics`: agregasi skor rata-rata per program studi
     *                              - `records`: daftar responden alumni-atasan-perusahaan untuk tabel drill-down
     */
    public function build(?string $requestedYear = null, ?string $prodiId = null, ?string $requestedAngkatan = null): array
    {
        // Sumber data langsung dari model `EvaluasiAtasan` (tabel `evaluasi_atasan`) + `kuesioner_jawaban` + `biodata.dataAkademik`.
        // Rumus persentase: `response_rate = (submitted / population) * 100`; skor rata-rata dari `kuesioner_opsi.nilai_skor` skala 1-5.
        $availableYears = $this->availableYears(); // Ambil daftar tahun lulusan yang punya data evaluasi atasan.
        $selectedYear = $this->resolveYear($requestedYear, $availableYears); // Validasi tahun terpilih (fallback ke 'ALL').
        $availableAngkatan = $this->availableAngkatan($selectedYear, $prodiId); // Ambil daftar angkatan masuk aktif sesuai filter tahun lulus & prodi.
        $selectedAngkatan = $this->resolveAngkatan($requestedAngkatan, $availableAngkatan); // Validasi angkatan terpilih (fallback ke 'ALL').
        $evaluations = $this->evaluations($selectedYear, $prodiId, $selectedAngkatan); // Ambil seluruh record evaluasi sesuai filter tahun, prodi, & angkatan.
        $submitted = $evaluations->where('is_submitted', true)->values(); // Saring hanya evaluasi yang sudah benar-benar dikirim atasan.

        // Ambil master pertanyaan evaluasi atasan dari bank soal terpadu (`kuesioner_section.target = 'atasan'`).
        $questions = KuesionerPertanyaan::query()
            ->join('kuesioner_section_pertanyaan as sp', 'sp.pertanyaan_id', '=', 'kuesioner_pertanyaan.id')
            ->join('kuesioner_section as s', 's.id', '=', 'sp.section_id')
            ->where('s.target', 'atasan')
            ->where('sp.is_active', true)
            ->where('kuesioner_pertanyaan.is_active', true)
            ->select('kuesioner_pertanyaan.*', 'sp.order as pivot_order')
            ->with('opsi')
            ->orderBy('sp.order')
            ->get()
            ->map(function ($q) {
                $q->kode = $q->kode_pertanyaan; // Alias kode pertanyaan untuk konsumsi frontend.
                $q->label_ringkas = $q->label_pertanyaan ?: Str::limit($q->teks_pertanyaan, 72); // Label pendek maks 72 karakter untuk sumbu Y grafik.
                $q->aspek = $q->teks_pertanyaan; // Teks lengkap aspek kompetensi.
                $q->deskripsi = $q->keterangan ?? '';
                $q->pilihan_jawaban = $q->opsi->pluck('label')->all(); // Daftar opsi jawaban berurutan dari master.
                // Tandai field profil perusahaan (bukan aspek kompetensi/kesiapan alumni) agar tidak ikut dihitung sebagai grafik Likert.
                $q->is_company_field = in_array($q->kode_pertanyaan, [
                    'EVA_bentuk_perusahaan',
                    'EVA_skala_perusahaan',
                    'EVA_jumlah_pegawai',
                    'EVA_jumlah_alumni_ukdw',
                    'EVA_standar_gaji_pertama',
                    'bentuk_perusahaan',
                    'skala_perusahaan',
                    'jumlah_pegawai',
                    'jumlah_alumni_ukdw',
                    'standar_gaji_pertama',
                ], true);

                return $q;
            })
            ->unique('id') // Pastikan tidak ada pertanyaan ganda jika terhubung ke lebih dari satu pivot.
            ->values();

        // Hitung distribusi jawaban dan skor rata-rata tiap butir pertanyaan (mengabaikan field profil perusahaan).
        $questionStats = $this->questionStats($questions, $submitted);
        // Ambil statistik khusus pertanyaan tingkat kesiapan kerja (Indikator 02 di GrafikAtasan).
        $readiness = $questionStats->firstWhere('kode', 'tingkat_kesiapan_kerja')
            ?? $questionStats->firstWhere('kode', 'EVA_tingkat_kesiapan_kerja');
        // Kumpulkan hanya pertanyaan bertipe skala Likert 1-5 (Indikator 01).
        $likertStats = $questionStats->filter(static fn (array $stat): bool => $stat['type'] === 'likert_5');
        // Gabungkan seluruh nilai skor Likert menjadi satu array datar untuk menghitung rata-rata keseluruhan.
        $allScores = $likertStats->flatMap(static fn (array $stat): array => $stat['scores'])->values()->all();
        // Hitung metrik agregat per program studi (dipakai untuk heatmap/ringkasan prodi).
        $prodiMetrics = $this->prodiMetrics($submitted, $questions);
        $population = $evaluations->count(); // Total undangan/evaluasi atasan pada filter aktif.
        $submittedCount = $submitted->count(); // Total evaluasi yang sudah diisi oleh atasan.

        return [
            // Data dropdown filter untuk halaman GrafikAtasan.vue.
            'filters' => [
                'selected_year' => $selectedYear,
                'selected_angkatan' => $selectedAngkatan,
                'selected_kode_prodi' => $prodiId ?? '',
                'available_years' => $availableYears,
                'available_angkatan' => $availableAngkatan,
                'prodis' => Prodi::query()->orderBy('nama_prodi')->get(['kode_prodi', 'nama_prodi'])->map(static fn (Prodi $prodi): array => [
                    'id' => $prodi->kode_prodi,
                    'kode_prodi' => $prodi->kode_prodi,
                    'nama_prodi' => $prodi->nama_prodi,
                ])->values()->all(),
            ],
            // Angka ringkasan KPI (populasi, terkirim, pending, response rate %, jawaban valid, rata-rata skor).
            'summary' => [
                'population' => $population,
                'submitted' => $submittedCount,
                'pending' => max(0, $population - $submittedCount),
                'response_rate' => $population > 0 ? round(($submittedCount / $population) * 100, 1) : 0, // Rumus response rate atasan.
                'valid_answers' => $likertStats->sum('valid_count'),
                'average_score' => $allScores !== [] ? (int) round(collect($allScores)->avg()) : null, // Pembulatan skor rata-rata keseluruhan (1-5).
                'question_count' => $questions->reject->is_company_field->count(),
            ],
            'question_stats' => $questionStats->values()->all(),
            'readiness' => $readiness ?? [
                'kode' => 'tingkat_kesiapan_kerja',
                'aspek' => 'Tingkat Kesiapan Alumni dalam Bekerja',
                'distribution' => [],
                'valid_count' => 0,
            ],
            'prodi_summary' => $prodiMetrics['summary'],
            'prodi_series' => $prodiMetrics['prodi_series'],
            'records' => $this->records($submitted, $questions), // Daftar baris responden untuk tabel drill-down.
            'methodology' => [
                'formula' => 'Rata-rata skor aspek = ROUND(Σ skor jawaban / n jawaban valid). Peringkat pilihan memakai frekuensi jawaban pada pertanyaan aktif.',
                'scale' => 'Nilai pilihan dibaca dari urutan opsi master pertanyaan; opsi pertama bernilai paling tinggi dan opsi terakhir paling rendah.',
                'denominator' => 'Response rate = evaluasi terkirim / seluruh evaluasi atasan pada filter aktif × 100%.',
                'source' => 'evaluasi_atasan, kuesioner_jawaban, kuesioner_pertanyaan, biodata, data_akademik, prodi, perusahaan, atasan.',
            ],
            'has_data' => $population > 0,
        ];
    }

    /**
     * Mengambil tahun lulusan yang benar-benar terhubung ke evaluasi atasan.
     *
     * @return list<string>
     */
    private function availableYears(): array
    {
        return DB::table('evaluasi_atasan')
            ->join('biodata', 'evaluasi_atasan.biodata_id', '=', 'biodata.id') // Hubungkan evaluasi dengan biodata alumni.
            ->join('data_akademik', 'biodata.nim', '=', 'data_akademik.nim')    // Hubungkan ke data akademik untuk ambil tahun_lulus.
            ->whereNotNull('data_akademik.tahun_lulus')                         // Abaikan alumni yang tahun lulusnya kosong.
            ->distinct()                                                        // Ambil nilai tahun yang unik saja.
            ->orderByDesc('data_akademik.tahun_lulus')                          // Urutkan dari tahun lulus terbaru ke terlama.
            ->pluck('data_akademik.tahun_lulus')
            ->map(static fn (mixed $year): string => (string) $year)            // Ubah ke string agar seragam dengan opsi 'ALL'.
            ->values()
            ->prepend('ALL')                                                    // Tambahkan opsi 'ALL' (Semua Tahun) di urutan paling atas.
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Menentukan tahun aktif dengan default tahun lulusan terakhir jika belum dipilih.
     *
     * @param  list<string>  $availableYears
     */
    private function resolveYear(?string $requestedYear, array $availableYears): string
    {
        $latestYear = collect($availableYears)->first(static fn (string $year): bool => $year !== 'ALL') ?? 'ALL';

        if ($requestedYear === null || $requestedYear === '') {
            return $latestYear;
        }

        if ($requestedYear === 'ALL') {
            return 'ALL';
        }

        // Jika tahun yang diminta valid ada di daftar $availableYears, pakai tahun tersebut; jika tidak, fallback ke tahun terakhir.
        return in_array($requestedYear, $availableYears, true) ? $requestedYear : $latestYear;
    }

    /**
     * Mengambil daftar angkatan masuk unik alumni yang memiliki data evaluasi atasan.
     *
     * @return list<string>
     */
    /**
     * Mengambil daftar angkatan masuk aktif pada evaluasi atasan sesuai filter tahun lulus dan prodi.
     */
    private function availableAngkatan(?string $selectedYear = null, ?string $prodiId = null): array
    {
        $query = DB::table('evaluasi_atasan')
            ->join('biodata', 'evaluasi_atasan.biodata_id', '=', 'biodata.id')
            ->join('data_akademik', 'biodata.nim', '=', 'data_akademik.nim')
            ->whereNotNull('data_akademik.angkatan_masuk');

        if ($selectedYear !== null && $selectedYear !== 'ALL') {
            $query->where('data_akademik.tahun_lulus', (int) $selectedYear);
        }

        if (filled($prodiId)) {
            $query->where('biodata.kode_prodi', $prodiId);
        }

        return $query
            ->distinct()
            ->orderByDesc('data_akademik.angkatan_masuk')
            ->pluck('data_akademik.angkatan_masuk')
            ->map(static fn (mixed $angkatan): string => (string) $angkatan)
            ->values()
            ->prepend('ALL')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Menentukan angkatan masuk aktif dengan default 'ALL'.
     *
     * @param  list<string>  $availableAngkatan
     */
    private function resolveAngkatan(?string $requestedAngkatan, array $availableAngkatan): string
    {
        if ($requestedAngkatan === 'ALL' || $requestedAngkatan === null || $requestedAngkatan === '') {
            return 'ALL';
        }

        return in_array($requestedAngkatan, $availableAngkatan, true) ? $requestedAngkatan : 'ALL';
    }

    /**
     * Mengambil evaluasi beserta relasi yang diperlukan dalam satu payload.
     *
     * @return Collection<int, EvaluasiAtasan>
     */
    private function evaluations(string $year, ?string $prodiId, string $angkatan = 'ALL'): Collection
    {
        return EvaluasiAtasan::query()
            ->with([
                'biodata.dataAkademik', // Eager load biodata & tahun lulus alumni.
                'biodata.prodi',        // Eager load nama program studi alumni.
                'perusahaan',           // Eager load nama perusahaan tempat alumni bekerja.
                'atasan',               // Eager load nama atasan langsung yang mengisi evaluasi.
                'respons.pertanyaan',   // Eager load seluruh jawaban atasan & master pertanyaannya.
            ])
            // Saring tahun lulus hanya jika filter bukan 'ALL'.
            ->when($year !== 'ALL', static fn ($query) => $query->whereHas('biodata.dataAkademik', static fn ($academic) => $academic->where('tahun_lulus', (int) $year)))
            // Saring angkatan masuk hanya jika filter bukan 'ALL'.
            ->when($angkatan !== 'ALL', static fn ($query) => $query->whereHas('biodata.dataAkademik', static fn ($academic) => $academic->where('angkatan_masuk', (int) $angkatan)))
            // Saring program studi jika filter $prodiId diisi.
            ->when($prodiId, static fn ($query) => $query->whereHas('biodata', static fn ($biodata) => $biodata->where('kode_prodi', $prodiId)))
            ->latest('updated_at') // Urutkan dari evaluasi yang paling baru diperbarui.
            ->get();
    }

    /**
     * Mengubah jawaban setiap butir menjadi distribusi dan skor yang dapat digambar.
     *
     * @param  Collection<int, mixed>  $questions
     * @param  Collection<int, EvaluasiAtasan>  $submitted
     * @return Collection<int, array<string, mixed>>
     */
    private function questionStats(Collection $questions, Collection $submitted): Collection
    {
        return $questions
            ->reject->is_company_field // Buang pertanyaan profil perusahaan; hanya hitung aspek kinerja & kesiapan kerja.
            ->map(function ($question) use ($submitted): array {
                // Kumpulkan semua jawaban teks/nilai yang diisi atasan untuk pertanyaan $question->id ini.
                $answers = $submitted
                    ->flatMap(fn (EvaluasiAtasan $evaluation): Collection => $evaluation->respons
                        ->filter(fn ($response): bool => $response->pertanyaan_id === $question->id)
                        ->map(static fn ($response): string => trim((string) ($response->jawaban_teks ?? ($response->nilai ?? '')))))
                    ->filter() // Buang jawaban yang kosong.
                    ->values();
                // Ambil daftar label opsi baku dari master pertanyaan.
                $options = collect($question->pilihan_jawaban ?? [])->map(static fn (mixed $option): string => trim((string) $option))->filter()->values();
                // Gabungkan opsi baku + jawaban aktual agar jawaban lama/kustom tetap ikut terhitung.
                $labels = $options->concat($answers)->filter()->unique()->values();
                // Hitung frekuensi (jumlah atasan yang memilih) untuk setiap label jawaban.
                $distribution = $labels->map(function (string $label) use ($answers): array {
                    return [
                        'label' => $label,
                        'count' => $answers->filter(static fn (string $answer): bool => $answer === $label)->count(),
                    ];
                })->values()->all();
                // Konversi setiap jawaban teks menjadi skor angka 1-5 memakai scoreFor().
                $scores = $answers
                    ->map(fn (string $answer): ?int => $this->scoreFor($answer, $options->all()))
                    ->filter(static fn (?int $score): bool => $score !== null)
                    ->map(static fn (int $score): int => $score)
                    ->values()
                    ->all();

                return [
                    'id' => $question->id,
                    'kode' => $question->kode,
                    'label' => $question->label_ringkas,
                    'aspek' => $question->aspek,
                    'deskripsi' => $question->deskripsi,
                    'type' => $question->tipe,
                    'options' => $options->all(),
                    'distribution' => $distribution,
                    'valid_count' => $answers->count(),
                    'scores' => $scores,
                    'average' => $scores !== [] ? (int) round(collect($scores)->avg()) : null, // Rata-rata skor bulat (INT) 1-5.
                    'top_choice' => $this->topChoice($distribution), // Pilihan jawaban yang paling banyak dipilih atasan.
                ];
            });
    }

    /**
     * Mengambil label dengan frekuensi jawaban tertinggi.
     *
     * @param  list<array{label:string,count:int}>  $distribution
     */
    private function topChoice(array $distribution): ?string
    {
        // Urutkan distribusi menurun berdasarkan count lalu ambil yang pertama jika count > 0.
        $top = collect($distribution)->sortByDesc('count')->firstWhere('count', '>', 0);

        return is_array($top) ? ($top['label'] ?? null) : null;
    }

    /**
     * Mengubah label jawaban menjadi skor berdasarkan opsi master pertanyaan.
     *
     * @param  list<string>  $options
     */
    private function scoreFor(string $answer, array $options): ?int
    {
        // Jika jawaban sudah berupa angka skala 1-5, langsung konversi ke integer.
        if (is_numeric($answer) && (int) $answer >= 1 && (int) $answer <= 5) {
            return (int) $answer;
        }

        // Cari posisi jawaban teks pada daftar opsi master (opsi indeks 0 = skor tertinggi, misal 5).
        $index = array_search($answer, $options, true);
        if ($index === false || $options === []) {
            return null;
        }

        // Hitung skor terbalik dari panjang opsi (contoh: 5 opsi -> indeks 0 bernilai 5, indeks 4 bernilai 1).
        return max(1, count($options) - $index);
    }

    /**
     * Menyusun ringkasan skor per program studi dan matriks per aspek untuk visualisasi heatmap.
     *
     * @param  Collection<int, EvaluasiAtasan>  $submitted
     * @param  Collection<int, mixed>  $questions
     * @return array{summary: list<array<string, mixed>>, prodi_series: list<array<string, mixed>>}
     */
    private function prodiMetrics(Collection $submitted, Collection $questions): array
    {
        // Petakan daftar opsi per ID pertanyaan agar lookup skor cepat.
        $optionsByQuestion = $questions->keyBy('id')->mapWithKeys(static fn ($question): array => [$question->id => $question->pilihan_jawaban ?? []]);
        // Ambil hanya pertanyaan bertipe likert_5 (13 butir aspek kompetensi).
        $likertQuestions = $questions->filter(static fn ($q): bool => ($q->tipe ?? '') === 'likert_5')->values();

        // Kamus predikat skala Likert 1-5 untuk label hasil pembulatan skor.
        $scaleDescriptions = [
            1 => 'Sangat Kurang',
            2 => 'Kurang',
            3 => 'Cukup',
            4 => 'Baik',
            5 => 'Sangat Baik',
        ];

        // Kelompokkan seluruh evaluasi yang masuk berdasarkan nama program studi alumni.
        $prodiGroups = $submitted
            ->groupBy(static fn (EvaluasiAtasan $evaluation): string => $evaluation->biodata?->prodi?->nama_prodi ?: 'Tanpa prodi');

        $summary = [];

        // Hitung skor rata-rata keseluruhan dan skor per aspek untuk tiap program studi.
        foreach ($prodiGroups as $prodi => $evaluations) {
            // Kumpulkan seluruh nilai skor Likert di prodi ini.
            $allProdiScores = $evaluations->flatMap(function (EvaluasiAtasan $evaluation) use ($optionsByQuestion): Collection {
                return $evaluation->respons
                    ->filter(static fn ($response): bool => ($response->pertanyaan?->tipe ?? '') === 'likert_5')
                    ->map(fn ($response): ?int => $this->scoreFor((string) ($response->jawaban_teks ?? ($response->nilai ?? '')), $optionsByQuestion->get($response->pertanyaan_id, [])))
                    ->filter()
                    ->values();
            })->values();

            // Hitung rata-rata desimal, skor bulat (INT), dan label predikat untuk tiap aspek kompetensi di prodi ini.
            $aspects = $likertQuestions->map(function ($q) use ($evaluations, $optionsByQuestion, $scaleDescriptions, $prodi): array {
                $scores = $evaluations->flatMap(function (EvaluasiAtasan $evaluation) use ($q, $optionsByQuestion): Collection {
                    return $evaluation->respons
                        ->filter(static fn ($response): bool => $response->pertanyaan_id === $q->id)
                        ->map(fn ($response): ?int => $this->scoreFor((string) ($response->jawaban_teks ?? ($response->nilai ?? '')), $optionsByQuestion->get($q->id, [])))
                        ->filter()
                        ->values();
                })->values();

                $rawAvg = $scores->isNotEmpty() ? round($scores->avg(), 2) : 0.0; // Rata-rata desimal 2 angka di belakang koma.
                $scoreInt = $scores->isNotEmpty() ? (int) round($rawAvg) : 0;      // Pembulatan ke bilangan bulat terdekat (1-5).

                return [
                    'prodi' => $prodi,
                    'key' => $q->kode,
                    'label' => $q->label_ringkas,
                    'aspek' => $q->aspek,
                    'count' => $scores->count(),
                    'average' => $rawAvg,
                    'score_int' => $scoreInt,
                    'score_label' => $scaleDescriptions[$scoreInt] ?? '-',
                ];
            })->values()->all();

            $avgScore = $allProdiScores->isNotEmpty() ? (int) round($allProdiScores->avg()) : null;
            $rawAvgScore = $allProdiScores->isNotEmpty() ? round($allProdiScores->avg(), 2) : null;

            $summary[] = [
                'prodi' => $prodi,
                'respondents' => $evaluations->count(),
                'average' => $avgScore,
                'raw_average' => $rawAvgScore,
                'aspects' => $aspects,
            ];
        }

        // Urutkan summary berdasarkan skor rata-rata tertinggi.
        usort($summary, static fn (array $a, array $b): int => ($b['average'] ?? 0) <=> ($a['average'] ?? 0));

        return [
            'summary' => $summary,
            'prodi_series' => $summary,
        ];
    }

    /**
     * Menyusun tabel responden yang menjadi sumber grafik.
     *
     * @param  Collection<int, EvaluasiAtasan>  $submitted
     * @param  Collection<int, mixed>  $questions
     * @return list<array<string, mixed>>
     */
    private function records(Collection $submitted, Collection $questions): array
    {
        $optionsByQuestion = $questions->keyBy('id')->mapWithKeys(static fn ($question): array => [$question->id => $question->pilihan_jawaban ?? []]);

        // Ubah tiap record EvaluasiAtasan menjadi baris data siap pakai untuk tabel drill-down Vue.
        return $submitted->map(function (EvaluasiAtasan $evaluation) use ($optionsByQuestion): array {
            // Hitung skor rata-rata Likert untuk satu alumni yang dinilai atasan ini.
            $scores = $evaluation->respons
                ->filter(fn ($response): bool => ($response->pertanyaan?->tipe ?? '') === 'likert_5')
                ->map(fn ($response): ?int => $this->scoreFor((string) ($response->jawaban_teks ?? ($response->nilai ?? '')), $optionsByQuestion->get($response->pertanyaan_id, [])))
                ->filter()
                ->values();

            // Simpan semua jawaban atasan dalam peta key-value (baik dengan prefix `EVA_` maupun tanpa prefix).
            $answers = $evaluation->respons->mapWithKeys(static function ($response): array {
                $rawKode = $response->pertanyaan?->kode_pertanyaan;
                $cleanKode = $response->pertanyaan?->kode;
                $val = trim((string) ($response->jawaban_teks ?? ($response->nilai ?? '')));

                $res = [];
                if ($rawKode) {
                    $res[$rawKode] = $val;
                }
                if ($cleanKode) {
                    $res[$cleanKode] = $val;
                }

                return $res;
            })->all();

            return [
                'evaluasi_id' => $evaluation->id,
                'biodata_id' => $evaluation->biodata_id,
                'nama' => $evaluation->biodata?->nama ?: $evaluation->biodata?->dataAkademik?->nama,
                'nim' => $evaluation->biodata?->nim,
                'nama_prodi' => $evaluation->biodata?->prodi?->nama_prodi,
                'linkedin_url' => $evaluation->biodata?->linkedin_url,
                'nama_perusahaan' => $evaluation->perusahaan?->nama_perusahaan,
                'nama_atasan' => $evaluation->atasan?->nama,
                'submitted_at' => $evaluation->submitted_at?->toIso8601String(),
                'answers_count' => $evaluation->respons->count(),
                'average_score' => $scores->isNotEmpty() ? (int) round($scores->avg()) : null,
                'answers' => $answers,
            ];
        })->values()->all();
    }
}
