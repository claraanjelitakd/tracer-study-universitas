<?php

namespace App\Services\Kuesioner;

use App\Models\AlumniProfileSummary;
use App\Models\Biodata;
use App\Models\KuesionerJawaban;
use App\Services\Alumni\AdminAlumniProfileService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * KelengkapanTracerService
 *
 * Fungsi:
 * Mengaudit status kelengkapan data seorang alumni secara komprehensif, mencakup:
 * 1. Kelengkapan Profil (Data Pribadi, Data Akademik, Data Perusahaan, Data Atasan, dan Posisi Jabatan).
 * 2. Kelengkapan Kuesioner Wajib (Ditentukan secara dinamis berdasarkan kolom
 *    `wajib = 1` pada penempatan `kuesioner_section_pertanyaan`).
 *
 * Pertanyaan dengan `wajib = 0` bersifat OPSIONAL dan tidak membatalkan kelengkapan status alumni.
 */
class KelengkapanTracerService
{
    /**
     * Kode pertanyaan yang dikelola di modul Profil (/alumni/profile),
     * sehingga dievaluasi oleh evaluasiProfil() dan bukan evaluasiKuesionerWajib().
     */
    public const PROFILE_MANAGED_CODES = [
        'F1', 'F2A', 'F2B', 'F2C', 'F2D',
        'BIO_TANGGAL_LAHIR', 'BIO_JK', 'BIO_TGL_LULUS', 'BIO_JUDUL_TA',
        'F5A1', 'F5A2', 'F510', 'F5B', 'F5C', 'F5D',
        'F2E', 'F2E1', 'F2E2', 'F2E3', 'F2F', 'F2G', 'F2H',
        'F11', 'F505', 'BIO_PEND_TINGKAT', 'BIO_BIDANG_DIVISI',
        'BIO_WARGA_NEGARA', 'BIO_PROVINSI', 'BIO_KABUPATEN', 'BIO_KECAMATAN',
        'BIO_KELURAHAN', 'BIO_KODE_POS', 'BIO_LINKEDIN_URL', 'BIO_LINKEDIN_USER',
        'BIO_INSTAGRAM_URL', 'BIO_FACEBOOK_URL', 'BIO_SKILLS', 'BIO_EXPERIENCE',
        'BIO_INST_BENTUK', 'BIO_INST_LOKASI', 'BIO_INST_NEGARA',
        'BIO_INST_KODEPOS', 'BIO_PEND_KAMPUS', 'BIO_PEND_PRODI',
    ];

    /**
     * Mengambil seluruh butir pertanyaan kuesioner yang berstatus WAJIB (wajib = 1) dari database.
     *
     * @return array<int, string>
     */
    public static function getMandatoryQuestionCodes(): array
    {
        // Ubah seluruh kode yang dikelola di halaman Profil menjadi huruf besar untuk pengecualian query.
        $profileCodesUpper = array_map('strtoupper', self::PROFILE_MANAGED_CODES);

        // Ambil kode pertanyaan aktif, wajib, non-header, target 'univ', dan bukan field yang tampil di Profil.
        return DB::table('kuesioner_section_pertanyaan as sp')
            ->join('kuesioner_section as s', 's.id', '=', 'sp.section_id')
            ->join('kuesioner_pertanyaan as q', 'q.id', '=', 'sp.pertanyaan_id')
            ->where('s.target', 'univ')
            ->where('sp.is_active', true)
            ->where('sp.wajib', true)
            ->where('q.tipe', '!=', 'header')
            ->where('q.is_active', true)
            ->where(function ($query) {
                $query->whereNull('sp.tampil_di')
                    ->orWhereNotIn('sp.tampil_di', ['profil', 'profile', 'both']);
            })
            ->whereNotIn(DB::raw('UPPER(q.kode_pertanyaan)'), $profileCodesUpper)
            ->pluck('q.kode_pertanyaan')
            ->all();
    }

    /**
     * Memeriksa apakah suatu kode pertanyaan berstatus Wajib (wajib = 1).
     *
     * @param  string  $code  Kode pertanyaan (misal: 'F1', 'F8', 'F17a1', dll.)
     */
    public static function isMandatoryQuestion(string $code): bool
    {
        // Cek keberadaan pertanyaan aktif dengan status wajib = true pada section target 'univ'.
        return DB::table('kuesioner_section_pertanyaan as sp')
            ->join('kuesioner_section as s', 's.id', '=', 'sp.section_id')
            ->join('kuesioner_pertanyaan as q', 'q.id', '=', 'sp.pertanyaan_id')
            ->where('s.target', 'univ')
            ->where('sp.is_active', true)
            ->where('sp.wajib', true)
            ->where('q.tipe', '!=', 'header')
            ->where('q.is_active', true)
            ->where('q.kode_pertanyaan', $code)
            ->exists();
    }

    /**
     * Evaluasi kelengkapan profil biodata alumni (menghasilkan persentase `Detail Profil` di UI).
     *
     * Dipanggil oleh:
     * - `UnifiedDetailAlumniService` / controller detail alumni (`DetailAlumniSuperAdminController`, dll.)
     * - `ProfilController` (halaman self-service alumni `/alumni/profile`)
     *
     * Sumber data:
     * - Database View `v_alumni_profile_summary` (`AlumniProfileSummary`), dengan fallback ke tabel `biodata`,
     *   `data_akademik`, `perusahaan`, `atasan`, dan `ref_prodi`.
     * - Konfigurasi status wajib/opsional (`wajib = 1/0`) dari `AdminAlumniProfileService::getProfileQuestionConfigs()`
     *   yang bersumber dari tabel `kuesioner_pertanyaan` + `kuesioner_section_pertanyaan`.
     * - Pertanyaan profil dinamis dari `KuesionerSyncService::getDynamicProfileQuestions()` dan jawaban di `kuesioner_jawaban`.
     *
     * @param  Biodata  $biodata  Model biodata alumni yang akan diaudit.
     * @return array{is_complete: bool, percentage: int, filled_count: int, total_fields: int, missing_fields: array<int, string>}
     */
    public static function evaluasiProfil(Biodata $biodata): array
    {
        // Segarkan model dan muat relasi akademik, perusahaan, atasan, user, dan prodi untuk fallback.
        $biodata->refresh();
        $biodata->load(['dataAkademik', 'perusahaan.propinsi', 'perusahaan.kabupaten', 'atasan', 'user', 'prodi']);

        // Catatan lokasi persentase:
        // - Persentase `Detail Profil` di halaman Profil Alumni & Detail Mahasiswa dihitung oleh method ini (`filled_count / total_fields * 100`),
        //   dengan sumber field dari `v_alumni_profile_summary` (`biodata`, `data_akademik`, `perusahaan`, `atasan`) dan status wajib dari `kuesioner_section_pertanyaan.wajib`.
        // - Status ringkas `Profil: Lengkap/Belum` di Dashboard & Direktori Alumni berasal dari SQL view `v_alumni_audit_rekap.is_profile_complete`.
        // Utamakan pembacaan dari Database View `v_alumni_profile_summary` agar konsisten dengan direktori.
        $summary = $biodata->profileSummary ?? AlumniProfileSummary::where('biodata_id', $biodata->id)->first();
        // Relasi ke tabel `data_akademik` (induk akademik terkunci).
        $dataAkademik = $biodata->dataAkademik;
        // Relasi ke tabel `perusahaan` (master perusahaan tempat bekerja).
        $perusahaan = $biodata->perusahaan;
        // Relasi ke tabel `atasan` (kontak atasan / pengguna lulusan).
        $atasan = $biodata->atasan;
        // Ambil konfigurasi wajib/opsional tiap field profil dari tabel `kuesioner_pertanyaan` & `kuesioner_section_pertanyaan`.
        $profileQuestionConfigs = AdminAlumniProfileService::getProfileQuestionConfigs();
        // Penanda apakah konfigurasi database tersedia (bila kosong, gunakan nilai fallback default).
        $hasProfileQuestionConfigs = $profileQuestionConfigs !== [];
        // Closure pengecek apakah suatu kode pertanyaan profil (`F2B`, `F2F`, dll.) berstatus wajib di DB.
        $isProfileFieldRequired = static function (string $code, bool $fallback = true) use ($profileQuestionConfigs, $hasProfileQuestionConfigs): bool {
            if (! $hasProfileQuestionConfigs) {
                return $fallback;
            }

            return (bool) ($profileQuestionConfigs[strtoupper($code)]['wajib'] ?? false);
        };

        // Peta seluruh field profil yang dievaluasi kelengkapannya.
        $fields = [
            // Data Pribadi & Kontak
            'Nama Lengkap' => $summary?->nama ?? ($dataAkademik?->nama ?? $biodata->user?->name),
            'NIM' => $summary?->nim ?? $biodata->nim,
            'Tanggal Lahir' => $summary?->tanggal_lahir ?? $dataAkademik?->tanggal_lahir,
            'Jenis Kelamin' => $summary?->jenis_kelamin ?? $dataAkademik?->jenis_kelamin,
            'Nomor Telepon/HP' => $summary?->nomor_telepon ?? $biodata->nomor_telepon,
            'Email Pribadi' => $summary?->email_pribadi ?? ($biodata->email_pribadi ?? $biodata->user?->email),
            'Alamat Domisili Saat Ini' => $summary?->alamat ?? $biodata->alamat_saat_ini,
            'Provinsi Domisili' => $biodata->kode_provinsi,
            'Kabupaten Domisili' => $biodata->kode_kabupaten,
            'Kecamatan Domisili' => $biodata->kecamatan,
            'Kelurahan Domisili' => $biodata->kelurahan,
            'Kode Pos Domisili' => $biodata->kode_pos,
            'Status Karier (F8)' => $biodata->kategori_pekerjaan,

            // Data Akademik
            'IPK Kelulusan' => $summary?->ipk ?? $dataAkademik?->ip_kumulatif,
            'Tahun Kelulusan' => $summary?->tahun_lulus ? (string) $summary->tahun_lulus : ($dataAkademik?->tahun_lulus ? (string) $dataAkademik->tahun_lulus : $dataAkademik?->tahun_akademik_lulus),

            // Data Perusahaan & Atasan
            'Nama Perusahaan' => $summary?->nama_perusahaan ?? $perusahaan?->nama_perusahaan,
            'Alamat Perusahaan' => $summary?->alamat_perusahaan ?? $perusahaan?->alamat,
            'Skala Perusahaan' => $summary?->skala_perusahaan ?? $perusahaan?->skala,
            'Provinsi Perusahaan' => $summary?->kode_provinsi ?? $perusahaan?->kode_provinsi,
            'Kabupaten Perusahaan' => $summary?->kode_kabupaten ?? $perusahaan?->kode_kabupaten,
            'Nama Atasan' => $summary?->nama_atasan ?? $atasan?->nama,
            'Email Atasan' => $summary?->email_atasan ?? $atasan?->email,
            'Nomor Telepon Atasan' => $summary?->telepon_atasan ?? $atasan?->telepon,
            'Posisi Jabatan' => $biodata->kategori_pekerjaan === 'Wiraswasta'
                ? ($summary?->posisi_wiraswasta ?? ($biodata->posisi_wiraswasta ?? $biodata->posisi_jabatan))
                : ($summary?->posisi_jabatan ?? ($biodata->posisi_jabatan ?? $biodata->posisi_wiraswasta)),

            // Data Media Sosial & Profesional Alumni (Tabel biodata)
            'Keahlian (Skills)' => $summary?->skills ?? $biodata->skills,
            'Pengalaman Kerja (Experience)' => $summary?->experience ?? $biodata->experience,
            'LinkedIn Profil URL' => $summary?->linkedin_url ?? $biodata->linkedin_url,
            'LinkedIn Username' => $summary?->linkedin_username ?? $biodata->linkedin_username,
            'Instagram Profil URL' => $summary?->instagram_url ?? $biodata->instagram_url,
            'Facebook Profil URL' => $summary?->facebook_url ?? $biodata->facebook_url,
            'Kode Pos Perusahaan (Zipcode)' => $summary?->kode_pos ?? $biodata->zipcode,
            'Rata-rata Pendapatan (Gaji)' => $summary?->gaji ?? $biodata->gaji,
        ];

        $configurableFields = [
            'Nama Lengkap' => 'F2A',
            'NIM' => 'F1',
            'Tanggal Lahir' => 'BIO_TANGGAL_LAHIR',
            'Jenis Kelamin' => 'BIO_JK',
            'Nomor Telepon/HP' => 'F2B',
            'Email Pribadi' => 'F2C',
            'Alamat Domisili Saat Ini' => 'F2D',
            'Provinsi Domisili' => 'BIO_PROVINSI',
            'Kabupaten Domisili' => 'BIO_KABUPATEN',
            'Kecamatan Domisili' => 'BIO_KECAMATAN',
            'Kelurahan Domisili' => 'BIO_KELURAHAN',
            'Kode Pos Domisili' => 'BIO_KODE_POS',
            'Status Karier (F8)' => 'F8',
            'Nama Perusahaan' => 'F2E',
            'Alamat Perusahaan' => 'F2F',
            'Skala Perusahaan' => 'F2H',
            'Provinsi Perusahaan' => 'BIO_INST_LOKASI',
            'Kabupaten Perusahaan' => 'BIO_INST_LOKASI',
            'Nama Atasan' => 'F2E1',
            'Email Atasan' => 'F2E3',
            'Nomor Telepon Atasan' => 'F2E2',
            'Posisi Jabatan' => $biodata->kategori_pekerjaan === 'Wiraswasta' ? 'F5C' : 'F2G',
            'Keahlian (Skills)' => 'BIO_SKILLS',
            'Pengalaman Kerja (Experience)' => 'BIO_EXPERIENCE',
            'LinkedIn Profil URL' => 'BIO_LINKEDIN_URL',
            'LinkedIn Username' => 'BIO_LINKEDIN_USER',
            'Instagram Profil URL' => 'BIO_INSTAGRAM_URL',
            'Facebook Profil URL' => 'BIO_FACEBOOK_URL',
            'Kode Pos Perusahaan (Zipcode)' => 'BIO_INST_KODEPOS',
            'Rata-rata Pendapatan (Gaji)' => 'F505',
        ];

        // Hapus field dari evaluasi jika statusnya di konfigurasi profil diset opsional (tidak wajib).
        foreach ($configurableFields as $label => $code) {
            if (! $isProfileFieldRequired($code)) {
                unset($fields[$label]);
            }
        }

        // Jika alumni berstatus tidak bekerja / mencari kerja / studi lanjut, bebaskan dari kewajiban mengisi data perusahaan & atasan.
        $isNonWorking = in_array($biodata->kategori_pekerjaan, ['Mencari Kerja', 'Belum Memungkinkan Bekerja', 'Tidak Bekerja', 'Melanjutkan Pendidikan'], true);
        if ($isNonWorking) {
            unset(
                $fields['Nama Perusahaan'],
                $fields['Alamat Perusahaan'],
                $fields['Skala Perusahaan'],
                $fields['Provinsi Perusahaan'],
                $fields['Kabupaten Perusahaan'],
                $fields['Nama Atasan'],
                $fields['Email Atasan'],
                $fields['Nomor Telepon Atasan'],
                $fields['Posisi Jabatan'],
                $fields['Kode Pos Perusahaan (Zipcode)'],
                $fields['Rata-rata Pendapatan (Gaji)']
            );
        } else {
            // Jika alumni sudah memilih perusahaan dari master (`perusahaan_id` terisi),
            // detail master yang terkunci (read-only) di form tidak boleh menurunkan skor profil
            // hanya karena data master di tabel `perusahaan` belum diisi lengkap oleh admin.
            $hasMasterCompany = $perusahaan !== null && trim((string) ($perusahaan->nama_perusahaan ?? '')) !== '';
            if ($hasMasterCompany) {
                foreach (['Alamat Perusahaan', 'Skala Perusahaan', 'Provinsi Perusahaan', 'Kabupaten Perusahaan', 'Kode Pos Perusahaan (Zipcode)'] as $masterCompanyField) {
                    if (array_key_exists($masterCompanyField, $fields) && ($fields[$masterCompanyField] === null || trim((string) $fields[$masterCompanyField]) === '')) {
                        unset($fields[$masterCompanyField]);
                    }
                }
            }
        }

        // Tambahkan pertanyaan dinamis yang ditempatkan di modul Profil dan berstatus wajib.
        $dynamicProfileQuestions = KuesionerSyncService::getDynamicProfileQuestions()
            ->filter(fn ($question): bool => (bool) ($question->pivot_wajib ?? $question->wajib ?? false));

        if ($dynamicProfileQuestions->isNotEmpty()) {
            $dynamicProfileResponses = KuesionerJawaban::where('biodata_id', $biodata->id)
                ->whereIn('pertanyaan_id', $dynamicProfileQuestions->pluck('id')->all())
                ->get()
                ->keyBy('pertanyaan_id');

            foreach ($dynamicProfileQuestions as $question) {
                $response = $dynamicProfileResponses->get($question->id);
                $fields['Pertanyaan Profil: '.$question->teks_pertanyaan] = $response?->jawaban_teks ?? $response?->jawaban_json;
            }
        }

        // Khusus Prodi Teologi / Filsafat Keilahian (kode '31'), wajibkan field Jenis Pekerjaan Gerejawi.
        $isTeologi = ($biodata->prodi?->kode_prodi === '31' || substr((string) $biodata->nim, 0, 2) === '31');
        if ($isTeologi) {
            $fields['Jenis Pekerjaan (Gerejawi)'] = $biodata->jenis_pekerjaan;
        }

        // Kumpulkan field wajib yang masih kosong/null.
        $missing = [];
        foreach ($fields as $label => $val) {
            if ($val === null || trim((string) $val) === '') {
                $missing[] = $label;
            }
        }

        // Hitung total field wajib, jumlah terisi, dan persentase kelengkapan profil.
        $totalFields = count($fields);
        $filledFields = $totalFields - count($missing);
        $percentage = (int) round(($filledFields / $totalFields) * 100);

        return [
            'is_complete' => empty($missing),
            'percentage' => $percentage,
            'filled_count' => $filledFields,
            'total_fields' => $totalFields,
            'missing_fields' => $missing,
        ];
    }

    /**
     * Menghitung daftar kode atau ID pertanyaan yang dilewati/disembunyikan oleh logika percabangan (jump_to / IF).
     *
     * @param  Collection  $allQuestions
     * @param  Collection  $responses
     * @return array<string|int, bool>
     */
    public static function getSkippedQuestionCodes($allQuestions, $responses): array
    {
        $skipped = [];
        $questionsList = $allQuestions->values();
        $total = $questionsList->count();

        if ($total === 0) {
            return $skipped;
        }

        // Map kode pertanyaan (uppercase) ke indeks urutan
        $codeToIndex = [];
        $codeToQuestion = [];
        foreach ($questionsList as $idx => $q) {
            $code = strtoupper(trim((string) $q->kode_pertanyaan));
            if ($code !== '') {
                $codeToIndex[$code] = $idx;
                $codeToQuestion[$code] = $q;
            }
        }

        for ($i = 0; $i < $total; $i++) {
            $q = $questionsList[$i];
            $code = strtoupper(trim((string) $q->kode_pertanyaan));

            // Jika pertanyaan ini sudah dilewati oleh percabangan sebelumnya
            if (isset($skipped[$code]) || isset($skipped[$q->id])) {
                continue;
            }

            $resp = $responses->get($code) ?? $responses->get((string) $q->id);
            if (! $resp) {
                continue;
            }

            $rawAnswer = $resp->jawaban_teks ?? ($resp->answer_text ?? ($resp->answer ?? null));
            $jsonAnswer = $resp->jawaban_json ?? ($resp->answer_json ?? null);

            // Aturan Berbasis Status Pekerjaan F8 (Standar Tracer Study Kemendikbud Dikti)
            if ($code === 'F8') {
                $ansStr = strtolower(trim((string) $rawAnswer));

                // Status 4: Melanjutkan Pendidikan -> lewati pertanyaan pekerjaan/mencari kerja dan F10
                if (str_contains($ansStr, 'melanjutkan pendidikan') || $ansStr === '4') {
                    $workCodes = ['F10', 'F3', 'F4', 'F504', 'F502', 'F505', 'F506', 'F6', 'F7', 'F7A', 'F14', 'F15', 'F16'];
                    foreach ($workCodes as $wc) {
                        if (isset($codeToQuestion[$wc])) {
                            $skipped[$wc] = true;
                            $skipped[$codeToQuestion[$wc]->id] = true;
                        }
                    }
                }
                // Status 2: Belum Memungkinkan Bekerja -> lewati studi lanjut dan pertanyaan pekerjaan (F10 tetap dijawab)
                elseif (str_contains($ansStr, 'belum memungkinkan') || $ansStr === '2') {
                    $skipCodes = ['F18', 'F12', 'F18A', 'F18B', 'F18C', 'F18D', 'F3', 'F4', 'F504', 'F502', 'F505', 'F506', 'F6', 'F7', 'F7A', 'F14', 'F15', 'F16'];
                    foreach ($skipCodes as $sc) {
                        if (isset($codeToQuestion[$sc])) {
                            $skipped[$sc] = true;
                            $skipped[$codeToQuestion[$sc]->id] = true;
                        }
                    }
                }
                // Status 5: Tidak Kerja tetapi sedang mencari kerja -> lewati studi lanjut & pertanyaan sedang bekerja (F10 tetap dijawab)
                elseif (str_contains($ansStr, 'sedang mencari kerja') || $ansStr === '5' || str_contains($ansStr, 'mencari kerja')) {
                    $skipCodes = ['F18', 'F12', 'F18A', 'F18B', 'F18C', 'F18D', 'F504', 'F502', 'F505', 'F506', 'F14', 'F15', 'F16'];
                    foreach ($skipCodes as $sc) {
                        if (isset($codeToQuestion[$sc])) {
                            $skipped[$sc] = true;
                            $skipped[$codeToQuestion[$sc]->id] = true;
                        }
                    }
                }
                // Status 1 & 3: Bekerja / Wiraswasta -> lewati F10 dan studi lanjut (F18)
                else {
                    foreach (['F10', 'F18', 'F12', 'F18A', 'F18B', 'F18C', 'F18D'] as $sc) {
                        if (isset($codeToQuestion[$sc])) {
                            $skipped[$sc] = true;
                            $skipped[$codeToQuestion[$sc]->id] = true;
                        }
                    }
                }

                continue;
            }

            // Aturan Khusus F504:
            // Jika Ya -> sembunyikan F506 (pencarian > 6 bulan)
            // Jika Tidak -> sembunyikan F502 & F505 (pencarian <= 6 bulan & gaji)
            if ($code === 'F504') {
                $ansStr = strtolower(trim((string) $rawAnswer));
                if ($ansStr === 'ya' || $ansStr === '1' || str_starts_with($ansStr, 'ya')) {
                    if (isset($codeToQuestion['F506'])) {
                        $skipped['F506'] = true;
                        $skipped[$codeToQuestion['F506']->id] = true;
                    }
                } elseif ($ansStr === 'tidak' || $ansStr === '2' || str_starts_with($ansStr, 'tidak')) {
                    foreach (['F502', 'F505'] as $wc) {
                        if (isset($codeToQuestion[$wc])) {
                            $skipped[$wc] = true;
                            $skipped[$codeToQuestion[$wc]->id] = true;
                        }
                    }
                }

                continue;
            }

            // Aturan Khusus F3:
            // Jika "Saya tidak mencari kerja" -> lewati F4 (cara mencari pekerjaan)
            // Harus selaras dengan hiddenQuestionIds di Pages/Alumni/Kuesioner.vue.
            if (
                $code === 'F3'
                && isset($codeToQuestion['F4'])
                && (new F3AnswerParser)->parse((string) $rawAnswer)['phase_key'] === 'not_searching'
            ) {
                $skipped['F4'] = true;
                $skipped[$codeToQuestion['F4']->id] = true;
            }

            $options = $q->opsi ?? ($q->detils ?? collect());
            if ($options->isEmpty()) {
                continue;
            }

            $selectedOption = null;

            if (! empty($rawAnswer)) {
                $ansStr = strtolower(trim((string) $rawAnswer));
                $selectedOption = $options->first(function ($opt) use ($ansStr) {
                    $optText = strtolower(trim((string) ($opt->label ?? $opt->option_text)));
                    $optCode = strtolower(trim((string) ($opt->kode_opsi ?? '')));

                    return $optText === $ansStr || $optCode === $ansStr || ($ansStr !== '' && str_starts_with($ansStr, $optText));
                });
            } elseif (is_array($jsonAnswer)) {
                $sel = $jsonAnswer['selected'] ?? ($jsonAnswer['pilihan'] ?? null);
                if ($sel) {
                    $selStr = strtolower(trim((string) $sel));
                    $selectedOption = $options->first(function ($opt) use ($selStr) {
                        $optText = strtolower(trim((string) ($opt->label ?? $opt->option_text)));
                        $optCode = strtolower(trim((string) ($opt->kode_opsi ?? '')));

                        return $optText === $selStr || $optCode === $selStr;
                    });
                }
            }

            // Jika opsi yang dipilih memiliki instruksi jump_to
            if ($selectedOption && ! empty($selectedOption->jump_to)) {
                $targetCode = strtoupper(trim((string) $selectedOption->jump_to));
                $targetIdx = $codeToIndex[$targetCode] ?? null;

                if ($targetIdx !== null && $targetIdx > $i) {
                    for ($j = $i + 1; $j < $targetIdx; $j++) {
                        $skippedQ = $questionsList[$j];
                        $skipped[strtoupper(trim((string) $skippedQ->kode_pertanyaan))] = true;
                        $skipped[$skippedQ->id] = true;
                    }
                }
            }
        }

        return $skipped;
    }

    /**
     * Evaluasi kelengkapan kuesioner tracer study wajib bagi alumni.
     * Menggunakan tabel kuesioner_pertanyaan dan kuesioner_jawaban terpadu.
     *
     * @return array Shape: ['is_complete' => bool, 'percentage' => int, 'answered_count' => int, 'total_mandatory' => int, 'missing_questions' => array]
     */
    public static function evaluasiKuesionerWajib(Biodata $biodata): array
    {
        // Pastikan respon profil tersinkron ke tabel kuesioner_jawaban
        KuesionerSyncService::syncProfileResponses($biodata);

        // Ambil respon kuesioner alumni
        $responses = DB::table('kuesioner_jawaban')
            ->where('biodata_id', $biodata->id)
            ->get()
            ->keyBy(function ($item) {
                return strtoupper(trim((string) $item->kode_pertanyaan));
            });

        // Ambil seluruh butir pertanyaan universitas
        $allQuestions = DB::table('kuesioner_pertanyaan as q')
            ->join('kuesioner_section_pertanyaan as sp', 'sp.pertanyaan_id', '=', 'q.id')
            ->join('kuesioner_section as s', 's.id', '=', 'sp.section_id')
            ->where('s.target', 'univ')
            ->where('sp.is_active', true)
            ->where('q.is_active', true)
            ->select('q.*', 'sp.wajib as pivot_wajib', 'sp.tampil_di as pivot_tampil_di', 'sp.order as pivot_order')
            ->orderBy('sp.order')
            ->get();

        $skippedCodes = self::getSkippedQuestionCodes($allQuestions, $responses);

        $profileCodesUpper = array_map('strtoupper', self::PROFILE_MANAGED_CODES);

        // Ambil seluruh butir pertanyaan wajib (wajib = 1, non-header, dan bukan bagian profil)
        $mandatoryQuestions = $allQuestions->filter(function ($q) use ($profileCodesUpper) {
            $code = strtoupper(trim((string) $q->kode_pertanyaan));
            $displayLocation = strtolower(trim((string) ($q->pivot_tampil_di ?? '')));
            $isWajib = (bool) ($q->pivot_wajib ?? true);

            return $isWajib
                && $q->tipe !== 'header'
                && ! in_array($code, $profileCodesUpper)
                && ! in_array($displayLocation, ['profil', 'profile']);
        });

        $missing = [];
        $applicableMandatory = [];

        foreach ($mandatoryQuestions as $q) {
            $code = strtoupper(trim((string) $q->kode_pertanyaan));

            if (isset($skippedCodes[$code]) || isset($skippedCodes[$q->id])) {
                continue;
            }

            $applicableMandatory[] = $q;
            $resp = $responses->get($code) ?? $responses->get((string) $q->id);
            $hasAnswer = false;

            if ($resp) {
                $rawAnswer = $resp->jawaban_teks ?? ($resp->answer ?? $resp->answer_text ?? null);
                if (! empty($rawAnswer) && trim((string) $rawAnswer) !== '') {
                    $hasAnswer = true;
                } elseif (! empty($resp->jawaban_json)) {
                    $hasAnswer = true;
                }
            }

            if (! $hasAnswer) {
                $missing[] = "{$q->kode_pertanyaan} ({$q->teks_pertanyaan})";
            }
        }

        // Evaluasi Keterisian Seluruh Butir Instrumen Relevan (Wajib + Opsional)
        $allApplicableQuestions = $allQuestions->filter(function ($q) use ($profileCodesUpper) {
            $code = strtoupper(trim((string) $q->kode_pertanyaan));
            $displayLocation = strtolower(trim((string) ($q->pivot_tampil_di ?? '')));

            return $q->tipe !== 'header'
                && ! in_array($code, $profileCodesUpper)
                && ! in_array($displayLocation, ['profil', 'profile']);
        });

        $totalApplicableQuestions = 0;
        $totalAnsweredQuestions = 0;
        $missingOptional = [];

        foreach ($allApplicableQuestions as $q) {
            $code = strtoupper(trim((string) $q->kode_pertanyaan));

            if (isset($skippedCodes[$code]) || isset($skippedCodes[$q->id])) {
                continue;
            }

            $totalApplicableQuestions++;
            $resp = $responses->get($code) ?? $responses->get((string) $q->id);
            $hasAnswer = false;

            if ($resp) {
                $rawAnswer = $resp->jawaban_teks ?? ($resp->answer ?? $resp->answer_text ?? null);
                if (! empty($rawAnswer) && trim((string) $rawAnswer) !== '') {
                    $hasAnswer = true;
                } elseif (! empty($resp->jawaban_json)) {
                    $hasAnswer = true;
                }
            }

            if ($hasAnswer) {
                $totalAnsweredQuestions++;
            } elseif (! ($q->pivot_wajib ?? true)) {
                $missingOptional[] = "{$q->kode_pertanyaan} ({$q->teks_pertanyaan})";
            }
        }

        $totalMandatory = count($applicableMandatory);
        $missingCount = count($missing);
        $answeredCount = max(0, $totalMandatory - $missingCount);
        $percentage = $totalMandatory > 0 ? (int) round(($answeredCount / $totalMandatory) * 100) : 100;
        $overallPercentage = $totalApplicableQuestions > 0 ? (int) round(($totalAnsweredQuestions / $totalApplicableQuestions) * 100) : 100;

        $isMandatoryComplete = ($missingCount === 0);
        $isFullyComplete = ($missingCount === 0 && count($missingOptional) === 0);

        return [
            'is_complete' => $isMandatoryComplete,
            'is_mandatory_complete' => $isMandatoryComplete,
            'is_fully_complete' => $isFullyComplete,
            'percentage' => $percentage,
            'mandatory_percentage' => $percentage,
            'overall_percentage' => $overallPercentage,
            'answered_count' => $answeredCount,
            'total_mandatory' => $totalMandatory,
            'total_applicable' => $totalApplicableQuestions,
            'total_answered' => $totalAnsweredQuestions,
            'unanswered_optional_count' => count($missingOptional),
            'missing_questions' => $missing,
            'missing_optional_questions' => $missingOptional,
        ];
    }

    /**
     * Evaluasi total akhir status alumni (Profil + Kuesioner Wajib).
     *
     * @return array Shape: ['status' => string, 'is_complete' => bool, 'profile' => array, 'questionnaire' => array]
     */
    public static function evaluasiKelengkapanTotal(Biodata $biodata): array
    {
        // Gabungkan hasil evaluasi Profil dan Kuesioner Wajib untuk menentukan status akhir alumni.
        $evalProfil = self::evaluasiProfil($biodata);
        $evalKuesioner = self::evaluasiKuesionerWajib($biodata);

        $isComplete = $evalProfil['is_complete'] && $evalKuesioner['is_complete'];

        // Bedakan status 'Selesai Sempurna' (semua wajib + opsional terisi) vs 'Selesai (Wajib Dikti)'.
        $statusText = 'Belum Selesai';
        if ($isComplete) {
            $statusText = $evalKuesioner['is_fully_complete'] ? 'Selesai Sempurna' : 'Selesai (Wajib Dikti)';
        }

        return [
            'status' => $statusText,
            'is_complete' => $isComplete,
            'is_fully_complete' => ($isComplete && $evalKuesioner['is_fully_complete']),
            'profile' => $evalProfil,
            'questionnaire' => $evalKuesioner,
        ];
    }
}
