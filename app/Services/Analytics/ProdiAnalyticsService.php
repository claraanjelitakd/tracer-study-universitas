<?php

namespace App\Services\Analytics;

use App\Models\KuesionerSection;
use App\Models\Prodi;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menyediakan data analitik kuesioner yang dimiliki setiap program studi.
 *
 * Service ini membaca metadata pertanyaan dan pilihan langsung dari tabel
 * instrumen. Penambahan pertanyaan baru otomatis tersedia pada grafik yang
 * sesuai, pivot table, dan tab data responden tanpa daftar kode tambahan.
 *
 * Pemanggil utama:
 * - `ProdiAnalyticsController::index()` (rute `/prodi/analitik-prodi`, `/fakultas/analitik-prodi`, `/superadmin/analitik-prodi`)
 * - `ProdiAnalyticsController::data()` (rute `/prodi/analitik-prodi/data`, `/fakultas/analitik-prodi/data`, `/superadmin/analitik-prodi/data`)
 *
 * Sumber tabel database (tanpa view database):
 * - `prodi`, `kuesioner_section`, `kuesioner_section_pertanyaan`, `kuesioner_pertanyaan`,
 *   `kuesioner_opsi`, `kuesioner_jawaban`, `biodata`, `data_akademik`, `users`, `perusahaan`.
 *
 * Bentuk payload utama yang dikembalikan ke `GrafikProdi.vue`:
 * - `has_data` (bool), `prodi` ({kode_prodi, nama_prodi}), `filters` (available_prodis,
 *   selected_kode_prodi, available_years, selected_year, sections, selected_section_id),
 *   dan `chart` (type, title, subtitle, caption, section_id, methodology, metadata,
 *   summary, insights, series, visualizations, pivot, questions, records).
 */
class ProdiAnalyticsService
{
    /** Nilai sentinel untuk filter semua tahun kelulusan. */
    public const ALL_YEARS = 'ALL';

    /**
     * Mengambil program studi yang tersedia untuk filter analitik sesuai lingkup akun pengguna.
     *
     * @return Collection<int, array{kode_prodi: string, nama_prodi: string, has_questions: bool}>
     */
    public function getAvailableProdis(?User $user = null): Collection
    {
        // Sumber tabel: `kuesioner_section`.
        // Cari kode prodi mana saja yang memiliki section kuesioner khusus prodi (`target = 'prodi'`).
        $prodisWithQuestions = KuesionerSection::query()
            // Saring hanya section milik level program studi (bukan universitas/atasan).
            ->where('target', 'prodi')
            // Pastikan kolom kode_prodi tidak kosong/null.
            ->whereNotNull('kode_prodi')
            // Ambil nilai kode_prodi yang unik saja.
            ->distinct()
            // Ambil hanya kolom `kode_prodi` dalam bentuk Collection.
            ->pluck('kode_prodi')
            // Konversi Collection menjadi array PHP biasa.
            ->all();

        // Sumber tabel: `prodi`.
        // Siapkan query daftar program studi berurutan berdasarkan nama prodi.
        $query = Prodi::query()
            // Ambil hanya kolom kode_prodi dan nama_prodi agar query ringan.
            ->select('kode_prodi', 'nama_prodi')
            // Urutkan alfabetis A-Z berdasarkan nama program studi.
            ->orderBy('nama_prodi');

        // Batasi daftar prodi sesuai role akun yang sedang login (admin_prodi 1 prodi, admin_fakultas 1 fakultas).
        if ($user && $user->role === 'admin_prodi' && $user->kode_prodi) {
            // Admin prodi hanya boleh melihat prodinya sendiri.
            $query->where('kode_prodi', $user->kode_prodi);
        } elseif ($user && $user->role === 'admin_fakultas' && $user->kode_fakultas) {
            // Admin fakultas hanya boleh melihat prodi-prodi di bawah fakultasnya.
            $query->where('kode_fakultas', $user->kode_fakultas);
        }

        // Eksekusi query dan petakan hasil prodi beserta penanda `has_questions` untuk prioritas pilihan default di UI.
        return $query->get()
            ->map(static function (Prodi $prodi) use ($prodisWithQuestions): array {
                // Bentuk struktur item prodi untuk dropdown filter di GrafikProdi.vue.
                return [
                    // Kode unik program studi (misal '72' untuk Sistem Informasi).
                    'kode_prodi' => $prodi->kode_prodi,
                    // Nama lengkap program studi.
                    'nama_prodi' => $prodi->nama_prodi,
                    // Penanda apakah prodi ini sudah memiliki section kuesioner aktif.
                    'has_questions' => in_array($prodi->kode_prodi, $prodisWithQuestions, true),
                ];
            });
    }

    /**
     * Mengambil tahun lulusan dari populasi alumni, bukan hanya dari jawaban.
     *
     * @return array<int, string>
     */
    public function getAvailableYears(string $prodiId): array
    {
        // Sumber tabel: `biodata` LEFT JOIN `data_akademik` (via `nim`).
        // Ambil daftar tahun lulus unik dari populasi alumni prodi terpilih (bukan hanya yang sudah mengisi kuesioner).
        $years = DB::table('biodata')
            // Gabungkan dengan tabel data_akademik berdasarkan NIM untuk mendapatkan tahun_lulus resmi.
            ->leftJoin('data_akademik', 'data_akademik.nim', '=', 'biodata.nim')
            // Saring hanya alumni yang terdaftar pada kode_prodi terpilih.
            ->where('biodata.kode_prodi', $prodiId)
            // Abaikan baris yang kolom tahun_lulus-nya bernilai NULL.
            ->whereNotNull('data_akademik.tahun_lulus')
            // Abaikan baris yang kolom tahun_lulus-nya berupa string kosong.
            ->where('data_akademik.tahun_lulus', '!=', '')
            // Ambil tahun lulus yang unik agar tidak terjadi duplikasi di dropdown.
            ->distinct()
            // Urutkan dari tahun lulus terbaru ke terlama.
            ->orderByDesc('data_akademik.tahun_lulus')
            // Ambil hanya kolom tahun_lulus.
            ->pluck('data_akademik.tahun_lulus')
            // Pastikan setiap nilai tahun dikonversi menjadi string agar konsisten dengan konstanta ALL_YEARS.
            ->map(static fn ($year): string => (string) $year)
            // Hapus nilai kosong jika masih tersisa.
            ->filter()
            // Reset indeks array agar berurutan mulai dari 0.
            ->values()
            // Konversi Collection menjadi array PHP biasa.
            ->all();

        // Sisipkan opsi 'ALL' (Semua Tahun) di urutan paling atas dan pastikan tidak ada nilai ganda.
        return array_values(array_unique(array_merge([self::ALL_YEARS], $years)));
    }

    /**
     * Mengambil daftar angkatan masuk unik dari populasi alumni prodi terpilih.
     *
     * @return array<int, string>
     */
    public function getAvailableAngkatan(string $prodiId, ?string $selectedYear = null): array
    {
        $query = DB::table('biodata')
            ->join('data_akademik', 'data_akademik.nim', '=', 'biodata.nim')
            ->where('biodata.kode_prodi', $prodiId)
            ->whereNotNull('data_akademik.angkatan_masuk');

        if ($selectedYear !== null && $selectedYear !== self::ALL_YEARS) {
            $query->where('data_akademik.tahun_lulus', (int) $selectedYear);
        }

        $angkatan = $query
            ->distinct()
            ->orderByDesc('data_akademik.angkatan_masuk')
            ->pluck('data_akademik.angkatan_masuk')
            ->map(static fn ($val): string => (string) $val)
            ->filter()
            ->values()
            ->all();

        return array_values(array_unique(array_merge([self::ALL_YEARS], $angkatan)));
    }

    /**
     * Menyusun payload lengkap untuk halaman analitik program studi.
     *
     * @param  string|null  $prodiId  ID program studi yang dipilih.
     * @param  int|string|null  $sectionKey  ID bagian pertanyaan yang dipilih.
     * @param  string|null  $year  Filter tahun kelulusan atau ALL.
     * @param  User|null  $user  Pengguna yang sedang terautentikasi untuk scoping akses.
     * @param  string|null  $requestedAngkatan  Filter angkatan masuk atau ALL.
     * @return array<string, mixed>
     */
    public function buildProdiChart(?string $prodiId = null, $sectionKey = null, ?string $year = null, ?User $user = null, ?string $requestedAngkatan = null): array
    {
        // Kunci kode_prodi ke prodi milik user jika akun yang login adalah `admin_prodi`.
        if ($user && $user->role === 'admin_prodi' && $user->kode_prodi) {
            // Timpa parameter $prodiId agar selalu memakai kode_prodi milik akun tersebut.
            $prodiId = $user->kode_prodi;
        }

        // Mengambil daftar program studi yang boleh diakses user (admin bisa semua, kaprodi hanya prodinya).
        $availableProdis = $this->getAvailableProdis($user);
        // Menentukan prodi yang dipilih dari filter atau fallback ke prodi default (kode '72' atau yang punya pertanyaan).
        $selectedProdi = $this->resolveProdi($prodiId, $availableProdis);

        // Jika tidak ada prodi yang valid/tersedia, langsung kembalikan payload kosong agar UI tidak error.
        if (! $selectedProdi) {
            return $this->emptyPayload($availableProdis);
        }

        // Mengambil daftar tahun kelulusan yang tersedia pada prodi terpilih.
        $availableYears = $this->getAvailableYears($selectedProdi->kode_prodi);
        // Gunakan tahun dari filter jika valid ada di $availableYears; jika tidak, pakai tahun berjalan atau 'ALL'.
        $selectedYear = $year && in_array($year, $availableYears, true)
            ? $year
            : $this->defaultYear($availableYears);
        // Mengambil daftar angkatan masuk yang aktif pada prodi dan tahun lulus terpilih.
        $availableAngkatan = $this->getAvailableAngkatan($selectedProdi->kode_prodi, $selectedYear);
        // Gunakan angkatan dari filter jika valid ada di $availableAngkatan; jika tidak, fallback ke 'ALL'.
        $selectedAngkatan = $requestedAngkatan && in_array($requestedAngkatan, $availableAngkatan, true)
            ? $requestedAngkatan
            : self::ALL_YEARS;
        // Sumber tabel: `kuesioner_section` dengan hitung relasi `kuesioner_section_pertanyaan` + `kuesioner_pertanyaan`.
        // Mengambil semua section kuesioner aktif milik prodi ini beserta jumlah pertanyaan aktif di dalamnya.
        $sections = KuesionerSection::query()
            ->where('target', 'prodi') // Hanya section khusus prodi (bukan universitas/atasan).
            ->where('kode_prodi', $selectedProdi->kode_prodi) // Cocokkan dengan kode prodi aktif.
            ->where('is_active', true) // Hanya section yang sedang aktif.
            // Hitung jumlah butir pertanyaan aktif pada tiap section sebagai `questions_count`.
            ->withCount(['pertanyaan as questions_count' => function ($q) {
                $q->where('kuesioner_pertanyaan.is_active', true) // Pertanyaan aktif di master.
                    ->where('kuesioner_section_pertanyaan.is_active', true); // Pertanyaan aktif di pivot section.
            }])
            ->orderBy('order') // Urutkan section berdasarkan kolom order.
            ->get()
            ->map(function ($sec) {
                // Memetakan nama kolom Indonesia (judul/deskripsi) ke properti standar Inggris untuk payload frontend.
                $sec->title = $sec->judul;
                // Salin deskripsi section ke properti `description`.
                $sec->description = $sec->deskripsi;

                // Kembalikan model section yang sudah dilengkapi properti standar.
                return $sec;
            });

        // Jika prodi ini belum memiliki section kuesioner aktif, kembalikan payload kosong beserta filternya.
        if ($sections->isEmpty()) {
            return $this->emptyPayload($availableProdis, $selectedProdi, $selectedYear, $availableYears, $selectedAngkatan, $availableAngkatan);
        }

        // ALUR 1: filter section memilih satu bagian kuesioner berdasarkan ID.
        // `order` bagian ini nanti dipakai frontend untuk memilih file
        // categories/01_... sampai categories/09_....
        $selectedSection = $this->resolveSection($sections, $sectionKey);

        // ALUR 2: pertanyaan dan opsi pada section aktif diambil dari metadata
        // database (`kuesioner_pertanyaan`, `kuesioner_section_pertanyaan`, `kuesioner_opsi`),
        // dengan menyaring hanya pertanyaan yang aktif (baik di master maupun pivot section).
        $questions = $selectedSection->pertanyaan()
            ->where('kuesioner_pertanyaan.is_active', true) // Pertanyaan harus aktif di master.
            ->wherePivot('is_active', true) // Relasi section-pertanyaan harus aktif.
            ->with('opsi') // Eager-load opsi pilihan jawaban agar tidak N+1 query.
            ->orderBy('kuesioner_section_pertanyaan.order') // Urutkan sesuai urutan pertanyaan di section.
            ->get()
            ->map(function ($q) {
                // Menyelaraskan atribut model ke nama properti standar yang dipakai formatter analitik.
                $q->question_text = $q->teks_pertanyaan;
                $q->question_label = $q->label_pertanyaan ?: $q->teks_pertanyaan; // Fallback ke teks penuh jika label singkat kosong.
                $q->code = $q->kode_pertanyaan;
                $q->type = $q->tipe;
                $q->is_required = (bool) ($q->pivot->wajib ?? true); // Status wajib isi dari tabel pivot.
                // Memetakan setiap opsi pilihan ke format standar (`option_text` & `code`).
                $q->options = $q->opsi->map(function ($o) {
                    // Salin label opsi ke `option_text`.
                    $o->option_text = $o->label;
                    // Salin kode opsi ke `code`.
                    $o->code = $o->kode_opsi;

                    // Kembalikan objek opsi yang sudah distandarkan.
                    return $o;
                });

                // Kembalikan objek pertanyaan yang sudah distandarkan.
                return $q;
            });

        // Pertanyaan Teologi (kode berawalan PFK-) hanya diperuntukkan bagi Program Studi Filsafat Keilahian (kode prodi 31).
        if ($selectedProdi->kode_prodi !== '31') {
            // Saring keluar pertanyaan dengan kode PFK- jika prodi aktif bukan kode '31'.
            $questions = $questions->filter(fn ($q) => ! str_starts_with((string) ($q->code ?? ''), 'PFK-'))->values();
        }

        // Mengambil seluruh baris jawaban alumni untuk pertanyaan-pertanyaan pada section aktif.
        $responses = $this->getResponses($selectedProdi->kode_prodi, $questions, $selectedYear, $selectedAngkatan);
        // Menghitung jumlah responden unik (berdasarkan biodata_id) yang menjawab section ini.
        $totalRespondents = $responses->pluck('biodata_id')->unique()->count();
        // Menghitung total populasi alumni prodi pada tahun dan angkatan filter aktif (untuk menghitung response rate).
        $totalPopulation = $this->getPopulationCount($selectedProdi->kode_prodi, $selectedYear, $selectedAngkatan);

        // Mengembalikan payload lengkap analitik prodi ke Inertia/API untuk dirender di `GrafikProdi.vue`.
        return [
            'has_data' => true, // Penanda data tersedia untuk dirender grafik.
            'prodi' => $this->prodiPayload($selectedProdi), // Info kode & nama prodi aktif.
            'filters' => [
                'available_prodis' => $availableProdis->values(), // Opsi dropdown program studi.
                'selected_kode_prodi' => $selectedProdi->kode_prodi, // Kode prodi yang sedang aktif.
                'available_years' => $availableYears, // Opsi dropdown tahun lulus.
                'selected_year' => $selectedYear, // Tahun lulus yang sedang aktif.
                'available_angkatan' => $availableAngkatan, // Opsi dropdown angkatan masuk.
                'selected_angkatan' => $selectedAngkatan, // Angkatan masuk yang sedang aktif.
                'sections' => $sections->map(static fn ($section): array => [ // Daftar tab/dropdown section kuesioner.
                    'id' => (int) $section->id, // ID unik section.
                    'title' => $section->title, // Judul section untuk label tab.
                    'description' => $section->description, // Deskripsi singkat section.
                    'order' => (int) $section->order, // Nomor urut section.
                    'question_count' => (int) $section->questions_count, // Jumlah butir pertanyaan aktif di section.
                ])->values(),
                'selected_section_id' => (int) $selectedSection->id, // ID section yang sedang aktif ditampilkan.
            ],
            // Memformat data section menjadi seri grafik, statistik pivot, insight, dan tabel record.
            'chart' => $this->formatSectionChart(
                $selectedSection,
                $questions,
                $responses,
                $totalRespondents,
                $totalPopulation,
                $selectedProdi,
            ),
        ];
    }

    /**
     * Menentukan program studi default atau program studi dari filter.
     *
     * @param  Collection<int, array{id: int, kode_prodi: string|null, nama_prodi: string, has_questions: bool}>  $availableProdis
     */
    private function resolveProdi(?string $prodiId, Collection $availableProdis): ?Prodi
    {
        // Jika $prodiId diberikan cari yang cocok; jika kosong prioritaskan prodi '72' (Sistem Informasi) atau yang punya pertanyaan, lalu item pertama.
        $selected = $prodiId
            ? $availableProdis->firstWhere('kode_prodi', $prodiId)
            : ($availableProdis->firstWhere('kode_prodi', '72')
                ?? $availableProdis->firstWhere('has_questions', true)
                ?? $availableProdis->first());

        // Ambil model Eloquent Prodi berdasarkan kode_prodi terpilih (atau null jika tidak ada).
        return $selected ? Prodi::find($selected['kode_prodi']) : null;
    }

    /**
     * Menentukan bagian pertanyaan dari filter atau bagian default.
     *
     * @param  Collection<int, object>  $sections
     */
    private function resolveSection(Collection $sections, int|string|null $sectionKey): object
    {
        // Cari section berdasarkan ID yang dipilih dari filter (jika ada).
        $section = $sectionKey ? $sections->firstWhere('id', (int) $sectionKey) : null;

        // Jika tidak ditemukan/kosong, fallback ke section urutan 1 atau section paling pertama.
        return $section ?? $sections->firstWhere('order', 1) ?? $sections->first();
    }

    /**
     * Mengambil jawaban hanya untuk pertanyaan pada bagian aktif.
     *
     * @param  Collection<int, object>  $questions
     * @return Collection<int, object>
     */
    private function getResponses(string $prodiId, Collection $questions, string $year, string $angkatan = self::ALL_YEARS): Collection
    {
        // Jika daftar pertanyaan section kosong, langsung kembalikan koleksi kosong tanpa query database.
        if ($questions->isEmpty()) {
            return collect();
        }

        // Query jawaban kuesioner alumni yang di-join dengan biodata, akademik, user, dan perusahaan.
        $query = DB::table('kuesioner_jawaban')
            ->join('biodata', 'biodata.id', '=', 'kuesioner_jawaban.biodata_id') // Relasi ke profil alumni.
            ->leftJoin('data_akademik', 'data_akademik.nim', '=', 'biodata.nim') // Ambil nama & tahun lulus resmi.
            ->leftJoin('users', 'users.id', '=', 'biodata.user_id') // Ambil fallback nama & email akun.
            ->leftJoin('perusahaan', 'perusahaan.id', '=', 'biodata.perusahaan_id') // Ambil nama perusahaan tempat kerja.
            ->where('kuesioner_jawaban.responden_type', 'alumni') // Pastikan hanya jawaban dari alumni (bukan atasan).
            ->where('biodata.kode_prodi', $prodiId) // Saring hanya alumni dari prodi terpilih.
            ->whereIn('kuesioner_jawaban.pertanyaan_id', $questions->pluck('id')) // Hanya untuk pertanyaan di section aktif.
            ->select([
                'kuesioner_jawaban.id as response_id', // ID baris jawaban.
                'kuesioner_jawaban.biodata_id', // ID biodata responden.
                'kuesioner_jawaban.pertanyaan_id as question_id', // ID pertanyaan yang dijawab.
                'kuesioner_jawaban.jawaban_teks as answer_text', // Jawaban dalam bentuk teks biasa.
                'kuesioner_jawaban.jawaban_json as answer_json', // Jawaban dalam format JSON (pilihan ganda/opsi lainnya).
                'kuesioner_jawaban.created_at as answered_at', // Waktu pengisian jawaban.
                'biodata.nim', // NIM alumni.
                'biodata.nomor_telepon', // Nomor telepon untuk kontak/tabel.
                'biodata.linkedin_url', // Tautan LinkedIn alumni.
                'biodata.email_pribadi', // Email pribadi alumni.
                'biodata.kategori_pekerjaan', // Kategori pekerjaan saat ini.
                'biodata.posisi_jabatan', // Posisi/jabatan kerja.
                'biodata.divisi', // Divisi kerja.
                'biodata.bidang_pekerjaan', // Bidang pekerjaan.
                'biodata.skills', // Daftar keahlian alumni.
                'perusahaan.nama_perusahaan', // Nama tempat kerja.
                'users.name as nama_user', // Nama akun user.
                'users.email as email_user', // Email akun user.
                'data_akademik.nama as nama_akademik', // Nama resmi dari data akademik.
                'data_akademik.tahun_lulus', // Tahun kelulusan alumni.
            ]);

        // Terapkan filter tahun lulus jika pengguna tidak memilih 'ALL'.
        if ($year !== self::ALL_YEARS) {
            $query->where('data_akademik.tahun_lulus', $year);
        }

        // Terapkan filter angkatan masuk jika pengguna tidak memilih 'ALL'.
        if ($angkatan !== self::ALL_YEARS) {
            $query->where('data_akademik.angkatan_masuk', (int) $angkatan);
        }

        // Eksekusi query dan kembalikan hasilnya sebagai Collection.
        return $query->get();
    }

    /**
     * Menghitung populasi alumni pada program studi, tahun lulus, dan angkatan masuk yang dipilih.
     */
    private function getPopulationCount(string $prodiId, string $year, string $angkatan = self::ALL_YEARS): int
    {
        // Sumber tabel: `biodata` LEFT JOIN `data_akademik` (via `nim`).
        // Hitung seluruh baris biodata yang terdaftar pada prodi terpilih sebagai penyebut response rate.
        $query = DB::table('biodata')
            // Gabungkan ke data_akademik untuk menyaring tahun kelulusan jika filter tahun aktif.
            ->leftJoin('data_akademik', 'data_akademik.nim', '=', 'biodata.nim')
            // Saring hanya mahasiswa/alumni pada prodi terpilih.
            ->where('biodata.kode_prodi', $prodiId);

        // Jika filter tahun spesifik dipilih, batasi populasi hanya pada tahun lulus tersebut.
        if ($year !== self::ALL_YEARS) {
            // Cocokkan tahun lulus di tabel data_akademik.
            $query->where('data_akademik.tahun_lulus', $year);
        }

        // Jika filter angkatan masuk spesifik dipilih, batasi populasi hanya pada angkatan tersebut.
        if ($angkatan !== self::ALL_YEARS) {
            $query->where('data_akademik.angkatan_masuk', (int) $angkatan);
        }

        // Eksekusi agregasi COUNT dan kembalikan jumlah populasi dalam bentuk integer.
        return (int) $query->count();
    }

    /**
     * Memilih tahun berjalan bila tersedia dan tetap menyediakan ALL sebagai fallback.
     *
     * @param  array<int, string>  $availableYears
     */
    private function defaultYear(array $availableYears): string
    {
        // Ambil tahun kalender saat ini dalam bentuk string (misal '2026').
        $currentYear = (string) now()->year;

        // Jika tahun berjalan ada di daftar tahun tersedia pilih itu; jika tidak, fallback ke 'ALL'.
        return in_array($currentYear, $availableYears, true) ? $currentYear : self::ALL_YEARS;
    }

    /**
     * Memformat satu bagian menjadi visualisasi, pivot table, ringkasan, dan data detail.
     *
     * @param  Collection<int, object>  $questions
     * @param  Collection<int, object>  $responses
     */
    private function formatSectionChart(
        object $section,
        Collection $questions,
        Collection $responses,
        int $totalRespondents,
        int $totalPopulation,
        Prodi $prodi,
    ): array {
        // Menampung daftar item visualisasi per pertanyaan di section ini.
        $items = [];
        // Menampung gabungan seluruh record responden dari semua pertanyaan di section ini.
        $records = [];

        // Memproses setiap pertanyaan satu per satu sesuai tipe pertanyaannya.
        foreach ($questions as $question) {
            // Mengambil hanya jawaban yang ditujukan untuk pertanyaan ini.
            $questionResponses = $responses->where('question_id', $question->id)->values();

            /**
             * Dispatch visualisasi memakai tipe master pertanyaan.
             *
             * `rating_5` dihitung sebagai skor Likert dan `text`/`textarea`
             * dipertahankan sebagai jawaban terbuka. Tipe lain saat ini masuk
             * formatter pilihan; pertanyaan `number` dinamis belum memiliki
             * formatter numerik umum dan tidak boleh dianggap otomatis sebagai
             * rata-rata sebelum aturan agregasinya ditentukan.
             */
            $item = match ($question->type) {
                'rating_5' => $this->formatLikertQuestion($question, $questionResponses), // Skala Likert 1-5.
                'text', 'textarea' => $this->formatTextQuestion($question, $questionResponses), // Jawaban isian bebas.
                default => $this->formatChoiceQuestion($question, $questionResponses), // Pilihan tunggal atau ganda.
            };
            // Menyimpan hasil format pertanyaan ke array items.
            $items[] = $item;
            // Menggabungkan record responden pertanyaan ini ke daftar record section.
            $records = array_merge($records, $item['records']);
        }

        // Mengambil daftar tipe pertanyaan unik dalam section untuk menentukan jenis grafik section.
        $types = $questions->pluck('type')->unique()->values();
        // Jika semua pertanyaan bertipe rating_5 -> 'likert'; jika semua teks -> 'text'; selainnya -> 'choice'.
        $chartType = $types->every(static fn (string $type): bool => $type === 'rating_5')
            ? 'likert'
            : ($types->every(static fn (string $type): bool => in_array($type, ['text', 'textarea'], true)) ? 'text' : 'choice');

        // ALUR 4: service mengirim `type`, `visualizations`, dan metadata
        // pertanyaan. Frontend tidak menerima gambar jadi; frontend membangun
        // ECharts dari arrays ini agar grafik tetap interaktif.
        // Menghitung persentase tingkat partisipasi responden terhadap populasi prodi.
        $responseRate = $totalPopulation > 0 ? round(($totalRespondents / $totalPopulation) * 100, 1) : 0;
        // Mengumpulkan seluruh skor numerik valid (khusus Likert) dari semua pertanyaan.
        $validScores = collect($items)->flatMap(static fn (array $item): array => $item['scores'] ?? [])->values()->all();
        // Mengumpulkan ringkasan statistik (`stat`) dari tiap pertanyaan.
        $questionStats = collect($items)->map(static fn (array $item): array => $item['stat'])->values();
        // Mencari pertanyaan dengan rata-rata skor tertinggi (dari pertanyaan yang punya jawaban valid > 0).
        $highest = $questionStats->filter(static fn (array $stat): bool => ($stat['valid_count'] ?? 0) > 0)->sortByDesc('average')->first();
        // Mencari pertanyaan dengan rata-rata skor terendah (dari pertanyaan yang punya jawaban valid > 0).
        $lowest = $questionStats->filter(static fn (array $stat): bool => ($stat['valid_count'] ?? 0) > 0)->sortBy('average')->first();

        // Menghitung rata-rata keseluruhan skor Likert (dibulatkan ke integer).
        $averageScore = $validScores !== [] ? (int) round(array_sum($validScores) / count($validScores)) : 0;
        // Menghitung jumlah skor Likert yang bernilai >= 4 (Setuju / Sangat Setuju).
        $satCount = collect($validScores)->filter(static fn (int $s): bool => $s >= 4)->count();
        // Menghitung persentase tingkat kepuasan (proporsi skor >= 4 dari total skor valid).
        $satRate = $validScores !== [] ? round(($satCount / count($validScores)) * 100, 1) : 0;

        // Menyusun objek ringkasan KPI untuk kartu ringkasan di bagian atas grafik prodi.
        $summary = [
            'total_respondents' => $totalRespondents, // Jumlah responden unik yang mengisi section.
            'population_count' => $totalPopulation, // Total populasi alumni pada filter aktif.
            'response_rate' => $responseRate, // Persentase tingkat partisipasi (%).
            'total_questions' => $questions->count(), // Jumlah pertanyaan di section ini.
            'total_aspects' => $questions->count(), // Alias jumlah aspek untuk kompatibilitas UI Likert.
            'valid_answers' => $questionStats->sum('valid_count'), // Total akumulasi jawaban valid di semua pertanyaan.
            'average_score' => $averageScore, // Rata-rata skor Likert keseluruhan (integer).
            'mean_score' => $averageScore, // Alias mean score.
            'median_score' => $averageScore, // Nilai tengah ringkasan (mengikuti skor rata-rata bulat).
            'satisfaction_rate' => $satRate, // Persentase kepuasan (skor >= 4).
            'highest_aspect' => $highest['question_text'] ?? '-', // Teks pertanyaan dengan skor tertinggi.
            'highest_score' => $highest['average'] ?? 0, // Nilai rata-rata tertinggi.
            'lowest_aspect' => $lowest['question_text'] ?? '-', // Teks pertanyaan dengan skor terendah.
            'lowest_score' => $lowest['average'] ?? 0, // Nilai rata-rata terendah.
            'total_feedbacks' => $questionStats->sum('valid_count'), // Total masukan tertulis (untuk tipe text).
            'total_options' => $questionStats->sum(static fn (array $stat): int => count($stat['categories'] ?? [])), // Total kategori/opsi terpakai.
        ];

        // Menyusun dokumentasi metodologi perhitungan untuk ditampilkan di tab Metodologi frontend.
        $methodology = [
            'valid_answers' => 'Jawaban kosong dan nilai di luar skala atau opsi tidak masuk perhitungan.', // Aturan pembersihan jawaban.
            'formula' => $chartType === 'likert'
                ? 'Skor tampilan = ROUND(Σ skor jawaban valid / n jawaban valid) [Rata-rata / Mean Dibulatkan ke INT]'
                : 'Frekuensi pilihan p = n_p | Proporsi pilihan p (%) = (n_p / N jawaban valid per pertanyaan) × 100%', // Rumus utama sesuai tipe grafik.
            'denominator' => $chartType === 'likert'
                ? 'n jawaban valid = jumlah alumni yang memberi skor 1–5 pada setiap butir. Nilai rata-rata dibulatkan ke bilangan bulat (INT).'
                : 'N jawaban valid = jumlah alumni yang memberi jawaban valid pada pertanyaan aktif. Pada pilihan ganda, satu alumni dapat menambah frekuensi lebih dari satu pilihan.', // Penjelasan penyebut.
            'source' => 'Tabel: kuesioner_jawaban, kuesioner_pertanyaan, kuesioner_opsi, kuesioner_section, biodata, data_akademik, users, prodi.', // Daftar tabel sumber.
            'tables' => [
                ['table' => 'kuesioner_jawaban', 'columns' => 'biodata_id, pertanyaan_id, jawaban_teks, jawaban_json, created_at', 'role' => 'Jawaban kuesioner prodi per alumni'],
                ['table' => 'kuesioner_pertanyaan', 'columns' => 'id, pemilik_prodi_id, kode_pertanyaan, label_pertanyaan, teks_pertanyaan, tipe', 'role' => 'Definisi butir, label grafik, dan tipe perhitungan'],
                ['table' => 'kuesioner_opsi', 'columns' => 'pertanyaan_id, label_opsi, urutan', 'role' => 'Opsi pembentuk distribusi pilihan'],
                ['table' => 'biodata', 'columns' => 'id, nim, prodi_id, nomor_telepon, email_pribadi', 'role' => 'Relasi responden, prodi, dan kontak alumni'],
                ['table' => 'data_akademik', 'columns' => 'nim, nama, tahun_lulus', 'role' => 'Identitas akademik dan filter kohort'],
            ],
            'views' => [], // Analitik prodi membaca tabel langsung, tidak memakai view database.
            'charts' => collect($items)->map(static function (array $item) use ($chartType): array { // Ringkasan rumus per pertanyaan.
                return [
                    'key' => $item['key'],
                    'title' => $item['title'],
                    'formula' => $chartType === 'likert'
                        ? 'Skor butir = ROUND(Σ skor valid / n jawaban valid, 2) [Rata-rata/Mean].'
                        : 'Frekuensi opsi = jumlah alumni yang memilih opsi pada butir.',
                    'source' => 'kuesioner_jawaban bergabung dengan kuesioner_pertanyaan dan kuesioner_opsi',
                ];
            })->values()->all(),
            'likert' => 'Nilai yang ditampilkan adalah rata-rata (mean/average) dari skor valid pada skala 1 sampai 5.',
            'choice' => 'Jumlah dan persentase dihitung per pilihan; jawaban ganda dapat menyumbang lebih dari satu pilihan.',
            'text' => 'Jawaban terbuka ditampilkan apa adanya pada tab Data dan tidak dipaksakan menjadi angka.',
        ];

        // Mengembalikan objek chart lengkap untuk dikonsumsi komponen ProdiAnalyticsChartsPanel.vue.
        return [
            'type' => $chartType, // Tipe grafik section ('likert', 'choice', atau 'text').
            'title' => $section->title, // Judul section.
            'subtitle' => $section->description ?: $this->defaultSubtitle($chartType, $prodi), // Deskripsi section atau fallback.
            'caption' => $this->buildCaption($chartType, $section, $questions->count()), // Keterangan cara baca grafik.
            'section_id' => (int) $section->id, // ID section aktif.
            'methodology' => $methodology, // Metadata rumus & tabel sumber.
            'metadata' => [
                'percentage_basis' => $chartType === 'likert' ? 'Skala Likert 1–5 per butir.' : 'Jumlah jawaban valid pada pertanyaan aktif.', // Basis persentase.
                'data_type' => $chartType === 'likert' ? 'Skor Likert dibulatkan (integer)' : ($chartType === 'text' ? 'Jawaban teks' : 'Frekuensi dan proporsi pilihan'), // Jenis data.
                'missing_count' => max($totalPopulation - $totalRespondents, 0), // Jumlah alumni yang belum mengisi section ini.
                'generated_at' => now()->toIso8601String(), // Timestamp waktu pembuatan payload.
            ],
            'summary' => $summary, // Ringkasan KPI section.
            'insights' => $this->buildInsights($section, $prodi, $chartType, $summary, $highest, $lowest, $items), // Narasi insight otomatis.
            'series' => $this->legacySeries($items, $chartType), // Seri kompatibilitas format lama.
            'visualizations' => $items, // Daftar lengkap visualisasi per pertanyaan.
            'pivot' => $questionStats->all(), // Data tabel pivot statistik per pertanyaan.
            'questions' => $questions->map(static fn ($question): array => [ // Daftar metadata pertanyaan dan opsi pilihannya.
                'id' => (int) $question->id,
                'code' => $question->code,
                'question_text' => $question->question_text,
                'question_label' => $question->question_label,
                'type' => $question->type,
                'is_required' => (bool) $question->is_required,
                'options' => $question->options->map(static fn ($option): array => [
                    'id' => (int) $option->id,
                    'code' => $option->code,
                    'label' => $option->option_text,
                ])->values(),
            ])->values(),
            'records' => $records, // Seluruh rincian jawaban individu alumni untuk tab Data & drill-down.
        ];
    }

    /**
     * Membuat statistik dan grafik standar untuk pertanyaan Likert.
     *
     * @param  Collection<int, object>  $responses
     * @return array<string, mixed>
     */
    private function formatLikertQuestion(object $question, Collection $responses): array
    {
        // Menyimpan daftar skor numerik valid (1-5) untuk menghitung rata-rata.
        $scores = [];
        // Menghitung frekuensi kemunculan tiap skor skala 1 sampai 5.
        $distribution = array_fill_keys([1, 2, 3, 4, 5], 0);
        // Menyimpan daftar rincian responden untuk pertanyaan ini.
        $records = [];

        // Iterasi setiap jawaban responden pada pertanyaan Likert ini.
        foreach ($responses as $response) {
            // Ambil teks jawaban mentah dari JSON atau teks biasa.
            $raw = $this->rawAnswer($response);
            // Ekstrak angka skala 1-5 dari teks jawaban (0 jika tidak valid).
            $score = $this->extractLikertScore($raw);
            // Tambahkan baris record responden (pakai label skala lengkap jika skor valid).
            $records[] = $this->recordPayload($response, $question, $score > 0 ? $this->likertLabel($score) : $raw, $score > 0 ? $score : null);
            // Lewati jawaban yang di luar rentang skala 1-5 agar tidak merusak perhitungan rata-rata.
            if ($score < 1 || $score > 5) {
                continue;
            }
            // Simpan skor valid dan tambah frekuensi distribusi skor tersebut.
            $scores[] = $score;
            $distribution[$score]++;
        }

        // Hitung jumlah jawaban valid.
        $validCount = count($scores);
        // Hitung rata-rata skor dibulatkan ke bilangan bulat (integer).
        $average = $validCount > 0 ? (int) round(array_sum($scores) / $validCount) : 0;
        // Susun array kategori distribusi skala 1-5 lengkap dengan jumlah dan persentase.
        $categories = collect($distribution)->map(static function (int $count, int $score) use ($validCount): array {
            return [
                'label' => $score.' - '.match ($score) {
                    1 => 'Sangat Tidak Setuju',
                    2 => 'Tidak Setuju',
                    3 => 'Netral',
                    4 => 'Setuju',
                    5 => 'Sangat Setuju',
                },
                'value' => $score, // Nilai angka skala (1-5).
                'count' => $count, // Jumlah pemilih skala ini.
                'percentage' => $validCount > 0 ? round(($count / $validCount) * 100, 1) : 0, // Persentase terhadap total jawaban valid.
            ];
        })->values()->all();
        // Bentuk statistik standar pertanyaan untuk pivot.
        $stat = $this->questionStat($question, $validCount, $average, $categories);
        // Simpan peta distribusi mentah [1=>n1, ..., 5=>n5] di stat.
        $stat['distribution'] = $distribution;
        // Hitung tingkat kepuasan: persentase skor 4 (Setuju) + skor 5 (Sangat Setuju).
        $stat['satisfaction_rate'] = $validCount > 0 ? round((($distribution[4] + $distribution[5]) / $validCount) * 100, 1) : 0;

        // Kembalikan payload visualisasi pertanyaan Likert ke `formatSectionChart()`.
        return [
            'key' => $question->code ?: 'question-'.$question->id, // Kunci unik pertanyaan untuk tab/grafik.
            'question_id' => (int) $question->id, // ID numerik pertanyaan dari `kuesioner_pertanyaan`.
            'type' => 'likert', // Penanda tipe visualisasi Likert di frontend.
            'title' => $question->question_label, // Label singkat pertanyaan untuk sumbu grafik.
            'question_text' => $question->question_text, // Teks lengkap pertanyaan.
            'question_label' => $question->question_label, // Label singkat pertanyaan.
            'subtitle' => 'Rata-rata (mean) skor bulat dari jawaban valid pada skala 1 sampai 5.', // Subjudul grafik butir.
            'caption' => 'Diagram stacked bar horizontal memperlihatkan distribusi jawaban alumni pada skala 1-5.', // Keterangan baca grafik.
            'categories' => [$question->question_label], // Kategori sumbu grafik.
            'values' => [$average], // Nilai rata-rata bulat untuk seri batang.
            'scores' => $scores, // Kumpulan seluruh skor valid (1-5) untuk agregasi tingkat section.
            'stat' => $stat, // Statistik lengkap butir untuk tabel pivot.
            'records' => $records, // Rincian baris responden untuk tabel drill-down.
        ];
    }

    /**
     * Membuat statistik dan grafik standar untuk pilihan tunggal atau ganda.
     *
     * @param  Collection<int, object>  $responses
     * @return array<string, mixed>
     */
    private function formatChoiceQuestion(object $question, Collection $responses): array
    {
        // Memetakan ID opsi ke label kanonik (opsi 'other'/'tuliskan' diseragamkan menjadi 'Lainnya').
        $optionLabels = $question->options
            ->mapWithKeys(fn ($option): array => [$option->id => $this->canonicalChoiceLabel((string) $option->option_text)])
            ->all();
        // Menyimpan urutan label opsi sesuai urutan di instrumen kuesioner.
        $orderedLabels = array_values($optionLabels);
        // Menandai apakah pertanyaan ini menyediakan opsi isian bebas 'Lainnya'.
        $hasOtherOption = in_array('Lainnya', $orderedLabels, true);
        // Menyiapkan array penghitung frekuensi awal bernilai 0 untuk setiap opsi.
        $counts = array_fill_keys($orderedLabels, 0);
        // Menampung seluruh baris record responden yang menjawab pertanyaan ini.
        $records = [];
        // Menampung khusus record responden yang memilih opsi 'Lainnya' (untuk word cloud/audit).
        $otherRecords = [];
        // Menampung daftar teks isian bebas dari opsi 'Lainnya' untuk diolah menjadi Word Cloud.
        $otherTexts = [];
        // Menghitung berapa kali opsi 'Lainnya' dipilih.
        $otherCount = 0;
        // Menghitung jumlah responden unik yang memberi minimal satu jawaban valid.
        $validCount = 0;

        // Iterasi setiap jawaban alumni untuk pertanyaan pilihan ini.
        foreach ($responses as $response) {
            // Mengubah jawaban mentah (JSON/teks/indeks angka) menjadi daftar label pilihan.
            $labels = $this->answerLabels($response, $optionLabels);
            // Lewati jika jawaban kosong atau tidak memiliki label valid.
            if ($labels === []) {
                continue;
            }
            // Tambah jumlah responden valid pada pertanyaan ini.
            $validCount++;
            // Hitung frekuensi setiap label yang dipilih responden (bisa > 1 jika pilihan ganda).
            foreach ($labels as $label) {
                // Opsi 'Lainnya' dihitung terpisah agar tidak mendominasi grafik batang pilihan utama.
                if ($label === 'Lainnya') {
                    $otherCount++;

                    continue;
                }

                // Tambah 1 ke penghitung label pilihan yang sesuai.
                $counts[$label] = ($counts[$label] ?? 0) + 1;
            }
            // Bentuk baris payload responden dengan gabungan label jawaban (dipisah koma).
            $record = $this->recordPayload($response, $question, implode(', ', $labels));
            // Ekstrak teks isian bebas yang menyertai opsi 'Lainnya' (jika ada).
            $record['jawaban_lainnya'] = $this->otherAnswerDetail($response);
            // Simpan ke daftar record pertanyaan.
            $records[] = $record;
            // Jika responden memilih 'Lainnya', simpan juga ke daftar khusus word cloud.
            if (in_array('Lainnya', $labels, true)) {
                $otherRecords[] = $record;
                if (! empty($record['jawaban_lainnya'])) {
                    $otherTexts[] = $record['jawaban_lainnya'];
                }
            }
        }

        // Mengonversi penghitung frekuensi menjadi array kategori lengkap dengan persentase, lalu buang yang 0 pemilih.
        $categories = collect($counts)
            ->map(static fn (int $count, string $label): array => [
                'label' => $label,
                'value' => $count,
                'count' => $count,
                'percentage' => $validCount > 0 ? round(($count / $validCount) * 100, 1) : 0,
            ])
            ->filter(static fn (array $category): bool => $category['count'] > 0)
            ->values()
            ->all();
        // Mencari opsi pilihan dengan jumlah pemilih paling banyak.
        $top = collect($categories)->sortByDesc('count')->first();
        // Menyusun statistik pertanyaan untuk tabel pivot.
        $stat = $this->questionStat($question, $validCount, null, $categories);
        $stat['top_choice'] = $top['label'] ?? '-'; // Label pilihan terbanyak.
        $stat['top_count'] = (int) ($top['count'] ?? 0); // Jumlah pemilih terbanyak.
        $stat['other_count'] = $otherCount; // Jumlah pemilih opsi 'Lainnya'.
        $stat['other_percentage'] = $validCount > 0 ? round(($otherCount / $validCount) * 100, 1) : 0; // Persentase pemilih 'Lainnya'.

        // Mengembalikan payload visualisasi pilihan beserta data Word Cloud untuk opsi 'Lainnya'.
        return [
            'key' => $question->code ?: 'question-'.$question->id, // Kunci unik pertanyaan.
            'question_id' => (int) $question->id, // ID numerik pertanyaan.
            'type' => 'choice', // Penanda tipe visualisasi pilihan di frontend.
            'title' => $question->question_label, // Label singkat pertanyaan.
            'question_text' => $question->question_text, // Teks lengkap pertanyaan.
            'question_label' => $question->question_label, // Label singkat pertanyaan.
            'subtitle' => $question->type === 'multiple_choice' ? 'Satu alumni dapat tercatat pada lebih dari satu pilihan.' : 'Distribusi pilihan alumni yang mengisi pertanyaan ini.', // Keterangan tunggal/ganda.
            'caption' => 'Diagram batang horizontal dipakai untuk membandingkan jumlah jawaban tanpa memotong label pilihan.', // Keterangan cara baca grafik.
            'categories' => array_column($categories, 'label'), // Daftar label pilihan yang memiliki > 0 pemilih.
            'values' => array_column($categories, 'count'), // Daftar frekuensi jumlah pemilih tiap label.
            'scores' => [], // Kosong karena bukan pertanyaan skala numerik.
            'stat' => $stat, // Statistik pertanyaan untuk tabel pivot.
            'records' => $records, // Rincian baris responden untuk drill-down.
            'has_other_option' => $hasOtherOption, // Penanda apakah instrumen punya opsi 'Lainnya'.
            'other_word_cloud' => [
                'count' => $otherCount, // Total responden yang memilih 'Lainnya'.
                'texts' => array_values($otherTexts), // Daftar teks isian bebas 'Lainnya' untuk Word Cloud.
                'records' => array_values($otherRecords), // Daftar responden yang memilih 'Lainnya'.
            ],
        ];
    }

    /**
     * Membuat daftar jawaban terbuka untuk satu pertanyaan.
     *
     * @param  Collection<int, object>  $responses
     * @return array<string, mixed>
     */
    private function formatTextQuestion(object $question, Collection $responses): array
    {
        // Menampung daftar jawaban terbuka yang tidak kosong.
        $records = [];
        // Iterasi setiap baris jawaban pada pertanyaan teks terbuka ini.
        foreach ($responses as $response) {
            // Ambil teks jawaban dan rapikan spasi di awal/akhir.
            $raw = trim($this->rawAnswer($response));
            // Abaikan jawaban kosong; hanya simpan jika ada isi teksnya.
            if ($raw !== '') {
                // Bentuk payload record responden untuk ditampilkan di tab Data.
                $records[] = $this->recordPayload($response, $question, $raw);
            }
        }

        // Mengembalikan payload tipe 'text' (ditampilkan sebagai daftar & word cloud, bukan angka).
        return [
            'key' => $question->code ?: 'question-'.$question->id, // Kunci unik pertanyaan.
            'question_id' => (int) $question->id, // ID pertanyaan.
            'type' => 'text', // Penanda tipe pertanyaan terbuka.
            'title' => $question->question_label, // Label singkat pertanyaan.
            'question_text' => $question->question_text, // Teks lengkap pertanyaan.
            'question_label' => $question->question_label, // Label singkat pertanyaan.
            'subtitle' => 'Jawaban terbuka ditampilkan di tab Data agar konteks masukan alumni tetap utuh.', // Subjudul.
            'caption' => 'Jawaban terbuka tidak dipaksakan menjadi angka; daftar respons menjadi bentuk visualisasi yang paling tepat.', // Keterangan.
            'categories' => [], // Tidak ada kategori grafik batang.
            'values' => [], // Tidak ada nilai numerik grafik batang.
            'scores' => [], // Tidak ada skor Likert.
            'stat' => $this->questionStat($question, count($records), null, []), // Statistik jumlah respons terisi.
            'records' => $records, // Daftar jawaban terbuka lengkap dengan identitas alumni.
        ];
    }

    /**
     * Menghasilkan statistik pertanyaan dalam format pivot yang konsisten.
     *
     * @param  array<int, array<string, mixed>>  $categories
     * @return array<string, mixed>
     */
    private function questionStat(object $question, int $validCount, ?int $average, array $categories): array
    {
        // Struktur standar satu baris statistik pertanyaan untuk tabel pivot & ringkasan.
        return [
            'question_id' => (int) $question->id, // ID pertanyaan.
            'code' => $question->code ?: 'Q'.$question->id, // Kode pertanyaan atau fallback 'Q{id}'.
            'question_text' => $question->question_text, // Teks lengkap pertanyaan.
            'question_label' => $question->question_label, // Label singkat pertanyaan.
            'type' => $question->type, // Tipe pertanyaan dari master (`rating_5`, `single_choice`, dll).
            'valid_count' => $validCount, // Jumlah responden yang memberi jawaban valid.
            'average' => $average, // Nilai rata-rata (khusus Likert; null untuk pilihan/teks).
            'median' => null, // Disiapkan sebagai null pada ringkasan pivot tingkat butir.
            'categories' => $categories, // Rincian distribusi kategori/skala beserta count & percentage.
        ];
    }

    /**
     * Mengubah jawaban database menjadi label pilihan yang dapat dihitung.
     *
     * @param  array<int|string, string>  $optionLabels
     * @return array<int, string>
     */
    private function answerLabels(object $response, array $optionLabels): array
    {
        // Daftar label terurut (berbasis indeks 0) untuk mencocokkan jawaban berupa nomor urut (1, 2, ...).
        $orderedLabels = array_values($optionLabels);
        $labels = [];
        // Iterasi setiap nilai jawaban mentah yang diekstrak dari JSON/teks.
        foreach ($this->answerValues($response) as $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            // Jika nilai berupa angka urutan opsi (misal '1', '2'), petakan ke label pada posisi tersebut.
            $order = filter_var($value, FILTER_VALIDATE_INT);
            if ($order !== false && $order >= 1 && isset($orderedLabels[$order - 1])) {
                $labels[] = $orderedLabels[$order - 1];

                continue;
            }
            // Jika teks jawaban mengindikasikan isian 'Lainnya', seragamkan ke label 'Lainnya'.
            if ($this->isOtherChoiceLabel($value)) {
                $labels[] = 'Lainnya';

                continue;
            }
            // Cari kecocokan persis (case-insensitive) dengan daftar label opsi di instrumen.
            $matched = collect($optionLabels)->first(static fn (string $label): bool => mb_strtolower(trim($label)) === mb_strtolower($value));
            $labels[] = $matched ?: $this->canonicalChoiceLabel($value);
        }

        // Hapus duplikat label jika ada dalam satu jawaban responden yang sama.
        return array_values(array_unique($labels));
    }

    /**
     * Membaca answer_json atau answer_text tanpa mengubah format sumber data.
     *
     * @return array<int, mixed>
     */
    private function answerValues(object $response): array
    {
        // Prioritaskan membaca kolom `answer_json` jika terisi.
        $json = $response->answer_json;
        $decoded = is_string($json) && $json !== '' ? json_decode($json, true) : $json;
        if (is_array($decoded)) {
            // Ambil kunci 'selected' atau 'pilihan' jika berbentuk objek terstruktur, atau array langsung.
            $selected = $decoded['selected'] ?? $decoded['pilihan'] ?? $decoded;

            return is_array($selected) ? array_values($selected) : [$selected];
        }

        // Fallback ke kolom `answer_text` jika `answer_json` tidak menghasilkan array.
        $raw = trim((string) $response->answer_text);
        if ($raw === '') {
            return [];
        }
        // Cek apakah `answer_text` berisi string JSON array.
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return array_values($decoded);
        }

        // Jika bukan JSON, pecah berdasarkan pemisah koma, titik koma, atau pipa (`|`).
        return preg_split('/\s*(?:,|;|\|)\s*/', $raw) ?: [$raw];
    }

    /**
     * Mengambil teks jawaban untuk record dan jawaban terbuka.
     */
    private function rawAnswer(object $response): string
    {
        // Jika `answer_text` tidak kosong, gunakan langsung teks tersebut.
        if (trim((string) $response->answer_text) !== '') {
            return trim((string) $response->answer_text);
        }

        // Jika kosong, gabungkan elemen dari `answer_json` dengan koma.
        return implode(', ', array_map(static fn ($value): string => (string) $value, $this->answerValues($response)));
    }

    /**
     * Membuat baris data responden yang dipakai grafik dan tabel.
     *
     * @return array<string, mixed>
     */
    private function recordPayload(object $response, object $question, string $answer, ?int $score = null): array
    {
        // Menyusun objek profil & jawaban satu responden untuk tabel drill-down di `GrafikProdi.vue`.
        return [
            'response_id' => (int) $response->response_id, // ID unik baris di `kuesioner_jawaban`.
            'biodata_id' => (int) $response->biodata_id, // ID profil di `biodata`.
            'nim' => $response->nim ?: '-', // Nomor Induk Mahasiswa alumni.
            'nama' => $response->nama_akademik ?: ($response->nama_user ?: 'Alumni'), // Prioritaskan nama akademik resmi.
            'tahun_lulus' => $response->tahun_lulus ?: '-', // Tahun kelulusan dari `data_akademik`.
            'nomor_telepon' => $response->nomor_telepon ?: null, // Nomor kontak alumni.
            'linkedin_url' => $response->linkedin_url ?: null, // URL profil LinkedIn alumni.
            'email' => $response->email_pribadi ?: ($response->email_user ?: null), // Prioritaskan email pribadi alumni.
            'nama_perusahaan' => $response->nama_perusahaan ?: '-', // Nama tempat kerja dari tabel `perusahaan`.
            'posisi_jabatan' => $response->posisi_jabatan ?: '-', // Jabatan pekerjaan alumni.
            'divisi' => $response->divisi ?: '-', // Divisi kerja alumni.
            'bidang_pekerjaan' => $response->bidang_pekerjaan ?: '-', // Bidang pekerjaan alumni.
            'kategori_pekerjaan' => $response->kategori_pekerjaan ?: '-', // Kategori pekerjaan alumni.
            'skills' => $response->skills ?: '-', // Daftar keahlian alumni.
            'aspek' => $question->question_text, // Teks pertanyaan yang dijawab.
            'kode' => $question->code ?: 'Q'.$question->id, // Kode pertanyaan.
            'type' => $question->type, // Tipe pertanyaan.
            'skor' => $score, // Skor numerik 1-5 jika pertanyaan Likert (null jika bukan Likert).
            'jawaban_label' => $answer, // Label jawaban yang sudah diformat rapi untuk tampilan tabel.
            'tanggal_isi' => $response->answered_at ? substr((string) $response->answered_at, 0, 10) : '-', // Ambil bagian YYYY-MM-DD saja.
        ];
    }

    /**
     * Menyatukan nama opsi lain agar label analitik tidak mengikuti variasi bahasa instrumen lama.
     */
    private function canonicalChoiceLabel(string $label): string
    {
        // Ubah semua variasi 'Other'/'Lainnya'/'Tuliskan' menjadi 'Lainnya', selain itu trim spasi.
        return $this->isOtherChoiceLabel($label) ? 'Lainnya' : trim($label);
    }

    /**
     * Menentukan apakah teks opsi menunjukkan pilihan isian bebas lainnya.
     */
    private function isOtherChoiceLabel(string $label): bool
    {
        $normalized = mb_strtolower(trim($label));

        // Cocokkan kata kunci penanda opsi isian bebas.
        return $normalized === 'other'
            || str_contains($normalized, 'lainnya')
            || str_contains($normalized, 'tuliskan');
    }

    /**
     * Mengambil isi bebas yang menyertai opsi Lainnya tanpa menjadikannya kategori grafik baru.
     */
    private function otherAnswerDetail(object $response): ?string
    {
        // Cek apakah detail isian bebas tersimpan di kunci `custom` atau `input` dalam `answer_json`.
        $json = $response->answer_json;
        $decoded = is_string($json) && $json !== '' ? json_decode($json, true) : $json;
        if (is_array($decoded)) {
            $detail = $decoded['custom'] ?? $decoded['input'] ?? null;
            if (is_scalar($detail) && trim((string) $detail) !== '') {
                return trim((string) $detail);
            }
        }

        // Fallback regex untuk format teks seperti "Lainnya: ..." atau "Lainnya (...)".
        $answer = trim((string) $response->answer_text);
        if (preg_match('/^(?:other|lainnya(?:\s*\([^)]*\))?)\s*(?::|\()\s*(.+?)\)?$/iu', $answer, $matches) === 1) {
            return trim($matches[1]);
        }

        return null;
    }

    /**
     * Membuat narasi analisis tanpa menyimpulkan kategori di luar data.
     *
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>|null  $highest
     * @param  array<string, mixed>|null  $lowest
     * @param  array<int, array<string, mixed>>  $items
     * @return array{headline: string, points: array<int, string>}
     */
    private function buildInsights(
        object $section,
        Prodi $prodi,
        string $chartType,
        array $summary,
        ?array $highest,
        ?array $lowest,
        array $items,
    ): array {
        // Kalimat utama (headline) disesuaikan dengan jenis grafik section aktif.
        $headline = match ($chartType) {
            'likert' => "Evaluasi {$section->title} pada Program Studi {$prodi->nama_prodi} memiliki skor {$summary['average_score']} pada skala 1-5.",
            'text' => "Terdapat {$summary['valid_answers']} jawaban terbuka yang dapat ditinjau pada bagian {$section->title}.",
            default => "Distribusi {$summary['total_questions']} pertanyaan pilihan pada {$section->title} diringkas berdasarkan frekuensi jawaban valid.",
        };
        // Poin pertama selalu menyebutkan jumlah responden vs populasi pada filter aktif.
        $points = ["{$summary['total_respondents']} alumni memberikan jawaban dari populasi {$summary['population_count']} alumni pada filter aktif."];
        // Untuk tipe Likert: tambahkan poin aspek tertinggi, aspek terendah, rata-rata, dan tingkat kepuasan.
        if ($chartType === 'likert' && $highest && $lowest) {
            $points[] = "Rata-rata tertinggi terdapat pada \"{$highest['question_text']}\" sebesar {$highest['average']} dengan {$highest['valid_count']} jawaban valid.";
            // Hanya tampilkan aspek terendah jika ID pertanyaannya berbeda dari yang tertinggi.
            if ($highest['question_id'] !== $lowest['question_id']) {
                $points[] = "Rata-rata terendah terdapat pada \"{$lowest['question_text']}\" sebesar {$lowest['average']} dengan {$lowest['valid_count']} jawaban valid.";
            }
            $points[] = "Rata-rata (mean) keseluruhan bagian adalah {$summary['average_score']} dari skala 5, dengan tingkat kepuasan alumni mencapai {$summary['satisfaction_rate']}%.";
        } elseif ($chartType === 'choice') {
            // Untuk tipe Pilihan: cari pilihan dengan frekuensi terbanyak di antara semua pertanyaan.
            $choiceSummaries = collect($items)
                ->map(function (array $item): ?array {
                    $top = collect($item['stat']['categories'] ?? [])
                        ->filter(static fn (array $category): bool => (int) ($category['count'] ?? 0) > 0)
                        ->sortByDesc('count')
                        ->first();

                    return $top ? [
                        'question' => $item['title'],
                        'label' => $top['label'],
                        'count' => (int) $top['count'],
                        'percentage' => $top['percentage'],
                    ] : null;
                })
                ->filter()
                ->sortByDesc('count')
                ->values();

            // Jika ada pilihan terbanyak, tambahkan ringkasannya ke daftar poin insight.
            if ($choiceSummaries->isNotEmpty()) {
                $top = $choiceSummaries->first();
                $points[] = "Pilihan terbanyak adalah \"{$top['label']}\" pada pertanyaan \"{$top['question']}\" dengan {$top['count']} jawaban ({$top['percentage']}%).";
                $points[] = "Sebanyak {$summary['valid_answers']} jawaban valid membentuk distribusi pilihan; pada pertanyaan ganda, satu alumni dapat menyumbang lebih dari satu pilihan.";
                $points[] = 'Pertanyaan aktif dapat dibandingkan melalui tab masing-masing, sedangkan rincian alumni tersedia pada tabel data pembentuk.';
            }
        } elseif ($chartType === 'text') {
            // Untuk tipe Teks terbuka: arahkan pembaca ke tab Data dan jelaskan kenapa teks tidak dikategorikan paksa.
            $points[] = "Sebanyak {$summary['valid_answers']} respons terisi dapat ditelusuri per alumni pada tab Data.";
            $points[] = 'Jawaban terbuka dipertahankan apa adanya agar konteks masukan alumni tidak hilang karena kategorisasi otomatis.';
        }

        return ['headline' => $headline, 'points' => $points];
    }

    /**
     * Menyediakan seri lama agar konsumen frontend lama tetap kompatibel.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function legacySeries(array $items, string $chartType): array
    {
        $first = $items[0] ?? [];
        // Format seri kompatibilitas untuk grafik Likert.
        if ($chartType === 'likert') {
            return [
                'categories' => array_map(static fn (array $item): string => $item['title'], $items),
                'full_categories' => array_map(static fn (array $item): string => $item['title'], $items),
                'averages' => array_map(static fn (array $item): int => (int) ($item['stat']['average'] ?? 0), $items),
                'aspect_details' => array_map(static fn (array $item): array => $item['stat'], $items),
            ];
        }

        // Format seri kompatibilitas untuk grafik Pilihan/Teks (mengambil pertanyaan pertama).
        return [
            'categories' => $first['categories'] ?? [],
            'counts' => $first['values'] ?? [],
            'percentages' => array_map(static fn (array $category): float => (float) ($category['percentage'] ?? 0), $first['stat']['categories'] ?? []),
            'items' => $items,
        ];
    }

    /**
     * Menentukan caption standar per tipe visualisasi.
     */
    private function buildCaption(string $chartType, object $section, int $questionCount): string
    {
        // Kalimat keterangan grafik di bawah judul sesuai tipe visualisasi.
        return match ($chartType) {
            'likert' => "Diagram batang horizontal memperlihatkan skor bilangan bulat dari {$questionCount} pernyataan pada bagian {$section->title}; buka tab Data untuk distribusi skala dan median.",
            'choice' => "Diagram batang horizontal memperlihatkan jumlah pilihan pada setiap pertanyaan di bagian {$section->title}; urutan pilihan mengikuti instrumen.",
            default => "Daftar jawaban terbuka pada bagian {$section->title} ditampilkan tanpa mengubah isi masukan alumni.",
        };
    }

    /**
     * Menentukan subtitle fallback saat bagian tidak memiliki deskripsi.
     */
    private function defaultSubtitle(string $chartType, Prodi $prodi): string
    {
        // Subjudul default jika kolom `deskripsi` di tabel `kuesioner_section` kosong.
        return match ($chartType) {
            'likert' => "Evaluasi {$prodi->nama_prodi} menggunakan skala Likert 1 sampai 5.",
            'choice' => "Distribusi pilihan alumni {$prodi->nama_prodi}.",
            default => "Masukan tertulis alumni {$prodi->nama_prodi}.",
        };
    }

    /**
     * Mengubah skor menjadi label yang konsisten dengan instrumen.
     */
    private function likertLabel(int $score): string
    {
        // Memformat angka skor 1-5 menjadi label lengkap (misal '5 - Sangat Setuju').
        return $score.' - '.match ($score) {
            1 => 'Sangat Tidak Setuju',
            2 => 'Tidak Setuju',
            3 => 'Netral',
            4 => 'Setuju',
            5 => 'Sangat Setuju',
        };
    }

    /**
     * Mengekstrak angka skala 1-5 dari jawaban teks.
     */
    private function extractLikertScore(string $text): int
    {
        // Tangkap angka 1-5 di awal string (misal '4 - Setuju' atau '4 = Setuju').
        if (preg_match('/^([1-5])(?:\s|=|$)/', trim($text), $matches)) {
            return (int) $matches[1];
        }

        // Jika teks murni angka antara 1-5 kembalikan nilainya, selain itu 0 (tidak valid).
        return is_numeric($text) && (int) $text >= 1 && (int) $text <= 5 ? (int) $text : 0;
    }

    /**
     * Menghitung median dari kumpulan skor numerik.
     *
     * @param  array<int, int|float>  $values
     */
    private function median(array $values): float
    {
        // Kembalikan 0 jika array kosong.
        if ($values === []) {
            return 0;
        }
        // Urutkan nilai secara numerik dari kecil ke besar.
        sort($values, SORT_NUMERIC);
        // Cari indeks tengah.
        $middle = intdiv(count($values), 2);

        // Jika jumlah genap ambil rata-rata dua nilai tengah; jika ganjil ambil nilai tengah.
        return count($values) % 2 === 0
            ? round(($values[$middle - 1] + $values[$middle]) / 2, 2)
            : (float) $values[$middle];
    }

    /**
     * Membuat payload prodi yang aman dikirim ke Inertia.
     *
     * @return array{kode_prodi: string, nama_prodi: string}
     */
    private function prodiPayload(Prodi $prodi): array
    {
        // Mengembalikan hanya kode dan nama prodi untuk header halaman.
        return [
            'kode_prodi' => $prodi->kode_prodi,
            'nama_prodi' => $prodi->nama_prodi,
        ];
    }

    /**
     * Membuat payload kosong saat belum ada program studi atau instrumen.
     *
     * @param  Collection<int, array<string, mixed>>  $availableProdis
     * @param  array<int, string>  $availableYears
     * @return array<string, mixed>
     */
    private function emptyPayload(
        Collection $availableProdis,
        ?Prodi $prodi = null,
        string $selectedYear = self::ALL_YEARS,
        array $availableYears = [self::ALL_YEARS],
        string $selectedAngkatan = self::ALL_YEARS,
        array $availableAngkatan = [self::ALL_YEARS],
    ): array {
        // Payload aman saat prodi belum memiliki instrumen aktif agar frontend (`GrafikProdi.vue`) tidak error.
        return [
            'has_data' => false, // Penanda bahwa belum ada data grafik untuk ditampilkan.
            'message' => 'Instrumen pertanyaan program studi belum tersedia.', // Pesan status kosong untuk UI.
            'prodi' => $prodi ? $this->prodiPayload($prodi) : [], // Info prodi aktif jika ada.
            'filters' => [
                'available_prodis' => $availableProdis->values(), // Opsi dropdown prodi yang tetap bisa dipilih user.
                'selected_kode_prodi' => $prodi?->kode_prodi, // Kode prodi terpilih saat ini.
                'available_years' => $availableYears, // Opsi dropdown tahun lulus.
                'selected_year' => $selectedYear, // Tahun lulus terpilih saat ini.
                'available_angkatan' => $availableAngkatan, // Opsi dropdown angkatan masuk.
                'selected_angkatan' => $selectedAngkatan, // Angkatan masuk terpilih saat ini.
                'sections' => [], // Daftar section kosong.
                'selected_section_id' => null, // Tidak ada section yang aktif.
            ],
            'chart' => [
                'type' => 'empty', // Tipe grafik kosong untuk memicu empty state di UI.
                'title' => 'Analitik Program Studi', // Judul fallback.
                'subtitle' => 'Belum ada instrumen yang dapat divisualisasikan.', // Subjudul fallback.
                'summary' => [], // Ringkasan KPI kosong.
                'insights' => ['headline' => '', 'points' => []], // Insight kosong.
                'series' => [], // Seri grafik kosong.
                'visualizations' => [], // Daftar visualisasi per pertanyaan kosong.
                'pivot' => [], // Tabel pivot kosong.
                'questions' => [], // Daftar metadata pertanyaan kosong.
                'records' => [], // Daftar record responden kosong.
            ],
        ];
    }
}
