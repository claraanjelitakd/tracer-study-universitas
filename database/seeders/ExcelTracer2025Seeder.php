<?php

namespace Database\Seeders;

use App\Models\Atasan;
use App\Models\Biodata;
use App\Models\DataAkademik;
use App\Models\Kabupaten;
use App\Models\Kuesioner;
use App\Models\KuesionerJawaban;
use App\Models\KuesionerPertanyaan;
use App\Models\Perusahaan;
use App\Models\Prodi;
use App\Models\Propinsi;
use App\Models\User;
use App\Models\Yudisium;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Seeder Data Alumni Lulusan 2025 Program Studi Sistem Informasi (72) dan Informatika (71)
 * bersumber dari berkas rekap Excel tracer study, sekaligus melengkapi jawaban
 * kuesioner prodi/universitas alumni SI yang sudah ada di kohort pengujian.
 *
 * Seluruh akun baru menggunakan password awal dari tanggal lahir (DDMMYYYY)
 * dengan status wajib ganti kata sandi (`must_change_password = true`).
 */
class ExcelTracer2025Seeder extends Seeder
{
    /**
     * Daftar NIM alumni uji pengisian mandiri yang profil/jawabannya sengaja dibiarkan kosong.
     *
     * @var array<int, string>
     */
    private const PROTECTED_EMPTY_NIMS = ['72220001'];

    /**
     * Variasi isian teks bebas untuk opsi "Lainnya" pada pertanyaan kontribusi alumni prodi.
     *
     * @var array<int, string>
     */
    private const OTHER_CONTRIBUTION_SAMPLES = [
        'Mentoring penyusunan portofolio UI/UX dan bedah CV untuk mahasiswa tingkat akhir.',
        'Berbagi studi kasus proyek transformasi digital dan analisis proses bisnis perusahaan.',
        'Menjadi narasumber workshop cloud computing, data analytics, dan business intelligence.',
        'Membuka kesempatan magang mahasiswa serta berbagi informasi rekrutmen lulusan baru.',
        'Kolaborasi proyek riset terapan dan pengujian usability aplikasi bersama laboratorium.',
        'Pendampingan persiapan lomba hackathon, karya inovasi, dan pengembangan startup.',
        'Memberikan masukan penyesuaian silabus praktikum terhadap standar industri teknologi.',
        'Donasi buku referensi dan dukungan pelatihan sertifikasi kompetensi profesi IT.',
    ];

    /**
     * Menjalankan pengisian data alumni Excel 2025 dan melengkapi jawaban SI eksisting.
     */
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/tracer_2025_si_if.json');
        if (! is_file($jsonPath)) {
            $this->command?->warn("File snapshot Excel tidak ditemukan: {$jsonPath}");

            return;
        }

        $records = json_decode((string) file_get_contents($jsonPath), true);
        if (! is_array($records) || empty($records)) {
            return;
        }

        $prodis = Prodi::whereIn('kode_prodi', ['71', '72'])->get()->keyBy('kode_prodi');
        $activeKuesionerId = Kuesioner::where('is_active', true)->value('id') ?? Kuesioner::value('id');

        $univQuestions = KuesionerPertanyaan::query()
            ->with(['opsi', 'sections' => fn ($q) => $q->where('target', 'univ')])
            ->where('is_active', true)
            ->whereHas('sections', fn ($q) => $q->where('target', 'univ')->where('kuesioner_section.is_active', true))
            ->get()
            ->keyBy(fn (KuesionerPertanyaan $q): string => strtoupper($q->kode_pertanyaan));

        $univSectionMap = [];
        foreach ($univQuestions as $code => $q) {
            $univSectionMap[$code] = $q->sections->first()?->id ?? 1;
        }

        $prodiQuestionsByCode = [];
        foreach (['71', '72'] as $kodeProdi) {
            $prodiQuestionsByCode[$kodeProdi] = KuesionerPertanyaan::query()
                ->with(['opsi', 'sections' => fn ($q) => $q->where('target', 'prodi')->where('kode_prodi', $kodeProdi)])
                ->where('is_active', true)
                ->whereHas('sections', fn ($q) => $q->where('target', 'prodi')->where('kode_prodi', $kodeProdi)->where('kuesioner_section.is_active', true))
                ->get();
        }

        $regions = $this->resolveRegions();
        $companies = $this->ensureCompaniesWithSupervisors($regions);

        foreach ($records as $index => $row) {
            $kodeProdi = (string) ($row['kode_prodi'] ?? '');
            $prodi = $prodis->get($kodeProdi);
            if (! $prodi) {
                continue;
            }

            $this->seedExcelAlumni(
                $index,
                $row,
                $prodi,
                $regions,
                $companies,
                $activeKuesionerId,
                $univQuestions,
                $univSectionMap,
                $prodiQuestionsByCode[$kodeProdi] ?? collect()
            );
        }

        // Lengkapi jawaban kuesioner prodi (dan univ jika belum lengkap) untuk alumni SI eksisting.
        $this->backfillExistingSiAlumni($activeKuesionerId, $univQuestions, $univSectionMap, $prodiQuestionsByCode['72'] ?? collect(), $regions, $companies);
    }

    /**
     * Membuat atau memperbarui satu alumni dari dataset Excel 2025 lengkap dengan profil dan jawaban.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $regions
     * @param  array<int, array{perusahaan: Perusahaan, atasan: Atasan}>  $companies
     * @param  Collection<string, KuesionerPertanyaan>  $univQuestions
     * @param  array<string, int>  $univSectionMap
     * @param  Collection<int, KuesionerPertanyaan>  $prodiQuestions
     */
    private function seedExcelAlumni(
        int $index,
        array $row,
        Prodi $prodi,
        array $regions,
        array $companies,
        ?int $activeKuesionerId,
        Collection $univQuestions,
        array $univSectionMap,
        Collection $prodiQuestions
    ): void {
        $nim = trim((string) $row['nim']);
        $rawName = trim((string) ($row['nama'] ?? 'Alumni UKDW'));
        $nama = Str::title(mb_strtolower($rawName));
        $kodeProdi = $prodi->kode_prodi;

        $emailCandidate = trim((string) ($row['email'] ?? ''));
        $email = $this->resolveUniqueEmail($emailCandidate, $nim);

        $tanggalLahir = $row['tanggal_lahir'] ?? '2001-01-01';
        $passwordPlain = $row['password_plain'] ?? '01012001';
        $tanggalLulus = $row['tanggal_lulus'] ?? '2025-07-07';
        $lulusMonth = (int) substr($tanggalLulus, 5, 2);
        $tahunAkademikLulus = $lulusMonth >= 9 ? 'Gasal 2025/2026' : 'Genap 2024/2025';
        $angkatan = $this->resolveAngkatanFromNim($nim);
        $jenisKelamin = $row['jenis_kelamin'] ?? 'Laki-laki';

        $user = User::updateOrCreate(
            ['username' => $nim],
            [
                'name' => $nama,
                'email' => $email,
                'password' => Hash::make($passwordPlain),
                'must_change_password' => true,
                'role' => 'alumni',
                'kode_prodi' => $kodeProdi,
            ]
        );

        $ipk = round(3.18 + (($index * 7) % 72) / 100, 2);
        $sks = 144 + ($index % 6);

        DataAkademik::updateOrCreate(
            ['nim' => $nim],
            [
                'nama' => $nama,
                'kode_prodi' => $kodeProdi,
                'angkatan_masuk' => $angkatan,
                'tahun_akademik_masuk' => "Gasal {$angkatan}/".($angkatan + 1),
                'status_mahasiswa' => 'Lulus',
                'tahun_akademik_lulus' => $tahunAkademikLulus,
                'tahun_lulus' => 2025,
                'tanggal_lulus' => $tanggalLulus,
                'tanggal_lahir' => $tanggalLahir,
                'jenis_kelamin' => $jenisKelamin,
                'warga_negara' => 'WNI',
                'ip_kumulatif' => $ipk,
                'total_sks' => $sks,
                'total_angka_kualitas' => round($ipk * $sks, 2),
            ]
        );

        $topics = $kodeProdi === '72'
            ? [
                ['Analisis dan Perancangan Sistem Informasi Manajemen Berbasis Web', 'Analysis and Design of Web-Based Management Information System'],
                ['Evaluasi Pengalaman Pengguna Aplikasi Layanan Akademik Menggunakan Metode SUS dan PSSUQ', 'User Experience Evaluation of Academic Service Application Using SUS and PSSUQ'],
                ['Implementasi Business Intelligence Dashboard untuk Pemantauan Kinerja Operasional', 'Implementation of Business Intelligence Dashboard for Operational Performance Monitoring'],
                ['Audit Tata Kelola Teknologi Informasi Menggunakan Framework COBIT 2019', 'Information Technology Governance Audit Using COBIT 2019 Framework'],
            ]
            : [
                ['Pengembangan Sistem Deteksi Anomali Jaringan Berbasis Machine Learning', 'Development of Machine Learning-Based Network Anomaly Detection System'],
                ['Optimasi Klasifikasi Citra Medis Menggunakan Convolutional Neural Network', 'Medical Image Classification Optimization Using Convolutional Neural Network'],
                ['Rancang Bangun Arsitektur Microservices untuk Sistem Manajemen Inventori', 'Design and Development of Microservices Architecture for Inventory Management System'],
                ['Implementasi Natural Language Processing untuk Analisis Sentimen Layanan Publik', 'Implementation of Natural Language Processing for Public Service Sentiment Analysis'],
            ];
        $topic = $topics[$index % count($topics)];

        Yudisium::updateOrCreate(
            ['nim' => $nim],
            [
                'judul_ta' => $topic[0],
                'judul_ta_inggris' => $topic[1],
                'url_publikasi' => "https://repository.ukdw.ac.id/handle/123456789/{$nim}",
                'jenis_publikasi' => $index % 2 === 0 ? 'Jurnal Nasional' : 'Prosiding Seminar',
                'status_publikasi' => 'Terbit',
                'keterangan_hasil_yudisium' => $ipk >= 3.51 ? 'Lulus dengan Pujian' : 'Lulus Memuaskan',
                'status_lulus' => 'Lulus',
            ]
        );

        $careerProfile = $this->buildCareerProfile($index, $nim, $kodeProdi, $regions, $companies);
        $regionDom = $regions['domisili'][$index % count($regions['domisili'])];
        $slugName = Str::slug($nama);

        $biodata = Biodata::updateOrCreate(
            ['nim' => $nim],
            [
                'user_id' => $user->id,
                'nim' => $nim,
                'email_pribadi' => $email,
                'nomor_telepon' => $row['nomor_telepon'] ?: '0812'.str_pad((string) (10000000 + $index), 8, '0', STR_PAD_LEFT),
                'alamat_saat_ini' => $regionDom['alamat'],
                'kode_provinsi' => $regionDom['provinsi'],
                'kode_kabupaten' => $regionDom['kabupaten'],
                'kecamatan' => $regionDom['kecamatan'],
                'kelurahan' => $regionDom['kelurahan'],
                'kode_pos' => $regionDom['kode_pos'],
                'linkedin_url' => "https://www.linkedin.com/in/{$slugName}-{$nim}",
                'linkedin_username' => "{$slugName}-{$nim}",
                'instagram_url' => "https://www.instagram.com/{$slugName}",
                'skills' => $careerProfile['skills'],
                'experience' => $careerProfile['experience'],
                'kategori_pekerjaan' => $careerProfile['kategori_pekerjaan'],
                'perusahaan_id' => $careerProfile['perusahaan_id'],
                'atasan_id' => $careerProfile['atasan_id'],
                'posisi_jabatan' => $careerProfile['posisi_jabatan'],
                'posisi_wiraswasta' => $careerProfile['posisi_wiraswasta'],
                'bidang_pekerjaan' => $careerProfile['bidang_pekerjaan'],
                'divisi' => $careerProfile['divisi'],
                'gaji' => $careerProfile['gaji'],
                'pendidikan_tingkat' => $careerProfile['pendidikan_tingkat'],
                'perguruan_tinggi' => $careerProfile['perguruan_tinggi'],
                'pendidikan_prodi' => $careerProfile['pendidikan_prodi'],
            ]
        );

        $this->seedUnivAnswers($biodata, $index, $careerProfile, $activeKuesionerId, $univQuestions, $univSectionMap);
        $this->seedProdiAnswers($biodata, $index, $activeKuesionerId, $prodiQuestions);
    }

    /**
     * Melengkapi jawaban kuesioner prodi (dan univ jika kosong) bagi alumni SI yang sudah ada.
     *
     * @param  Collection<string, KuesionerPertanyaan>  $univQuestions
     * @param  array<string, int>  $univSectionMap
     * @param  Collection<int, KuesionerPertanyaan>  $prodiQuestions
     * @param  array<string, mixed>  $regions
     * @param  array<int, array{perusahaan: Perusahaan, atasan: Atasan}>  $companies
     */
    private function backfillExistingSiAlumni(
        ?int $activeKuesionerId,
        Collection $univQuestions,
        array $univSectionMap,
        Collection $prodiQuestions,
        array $regions,
        array $companies
    ): void {
        $existingSi = Biodata::query()
            ->where('kode_prodi', '72')
            ->whereNotIn('nim', self::PROTECTED_EMPTY_NIMS)
            ->orderBy('id')
            ->get();

        foreach ($existingSi as $idx => $biodata) {
            $hasUniv = KuesionerJawaban::query()
                ->where('biodata_id', $biodata->id)
                ->whereHas('section', fn ($q) => $q->where('target', 'univ'))
                ->exists();

            if (! $hasUniv) {
                $profile = $this->buildCareerProfile($idx + 3, $biodata->nim, '72', $regions, $companies);
                if (! $biodata->kategori_pekerjaan || ! $biodata->alamat_saat_ini) {
                    $regionDom = $regions['domisili'][$idx % count($regions['domisili'])];
                    $biodata->update([
                        'email_pribadi' => $biodata->email_pribadi ?: "{$biodata->nim}@students.ukdw.ac.id",
                        'nomor_telepon' => $biodata->nomor_telepon ?: '0812'.str_pad((string) (20000000 + $idx), 8, '0', STR_PAD_LEFT),
                        'alamat_saat_ini' => $biodata->alamat_saat_ini ?: $regionDom['alamat'],
                        'kode_provinsi' => $biodata->kode_provinsi ?: $regionDom['provinsi'],
                        'kode_kabupaten' => $biodata->kode_kabupaten ?: $regionDom['kabupaten'],
                        'kecamatan' => $biodata->kecamatan ?: $regionDom['kecamatan'],
                        'kelurahan' => $biodata->kelurahan ?: $regionDom['kelurahan'],
                        'kode_pos' => $biodata->kode_pos ?: $regionDom['kode_pos'],
                        'skills' => $biodata->skills ?: $profile['skills'],
                        'experience' => $biodata->experience ?: $profile['experience'],
                        'kategori_pekerjaan' => $biodata->kategori_pekerjaan ?: $profile['kategori_pekerjaan'],
                        'perusahaan_id' => $biodata->perusahaan_id ?: $profile['perusahaan_id'],
                        'atasan_id' => $biodata->atasan_id ?: $profile['atasan_id'],
                        'posisi_jabatan' => $biodata->posisi_jabatan ?: $profile['posisi_jabatan'],
                        'bidang_pekerjaan' => $biodata->bidang_pekerjaan ?: $profile['bidang_pekerjaan'],
                        'divisi' => $biodata->divisi ?: $profile['divisi'],
                        'gaji' => $biodata->gaji ?: $profile['gaji'],
                        'pendidikan_tingkat' => $biodata->pendidikan_tingkat ?: $profile['pendidikan_tingkat'],
                        'perguruan_tinggi' => $biodata->perguruan_tinggi ?: $profile['perguruan_tinggi'],
                        'pendidikan_prodi' => $biodata->pendidikan_prodi ?: $profile['pendidikan_prodi'],
                    ]);
                }

                $this->seedUnivAnswers($biodata, $idx + 3, $profile, $activeKuesionerId, $univQuestions, $univSectionMap);
            }

            $answeredProdiCount = KuesionerJawaban::query()
                ->where('biodata_id', $biodata->id)
                ->whereHas('section', fn ($q) => $q->where('target', 'prodi'))
                ->count();

            if ($answeredProdiCount < $prodiQuestions->count()) {
                $this->seedProdiAnswers($biodata, $idx + 5, $activeKuesionerId, $prodiQuestions, true);
            }

            // Pastikan sebagian alumni SI tahun 2026 juga mengisi teks bebas opsi "Lainnya" pada PSI-1-04.
            if ((int) ($biodata->dataAkademik?->tahun_lulus ?? 0) !== 2025 && ($idx % 3) === 0) {
                $psi104 = $prodiQuestions->firstWhere('kode_pertanyaan', 'PSI-1-04');
                if ($psi104 && $psi104->opsi?->isNotEmpty()) {
                    $options = $psi104->opsi->sortBy('order')->values();
                    $otherOption = $options->first(fn ($o) => str_contains(mb_strtolower(trim((string) $o->label)), 'lainnya'));
                    $regularOption = $options->first(fn ($o) => $otherOption === null || $o->id !== $otherOption->id);
                    if ($otherOption) {
                        $existingAnswer = KuesionerJawaban::where('biodata_id', $biodata->id)
                            ->where('pertanyaan_id', $psi104->id)
                            ->first();
                        $hasCustom = is_array($existingAnswer?->jawaban_json) && ! empty($existingAnswer->jawaban_json['custom']);
                        if (! $hasCustom) {
                            $labels = $regularOption ? [$regularOption->label, $otherOption->label] : [$otherOption->label];
                            KuesionerJawaban::withoutEvents(function () use ($biodata, $activeKuesionerId, $psi104, $otherOption, $labels, $idx): void {
                                KuesionerJawaban::updateOrCreate(
                                    [
                                        'responden_type' => 'alumni',
                                        'biodata_id' => $biodata->id,
                                        'pertanyaan_id' => $psi104->id,
                                    ],
                                    [
                                        'kuesioner_id' => $activeKuesionerId,
                                        'evaluasi_atasan_id' => null,
                                        'section_id' => $psi104->sections->first()?->id ?? 1,
                                        'kode_pertanyaan' => $psi104->kode_pertanyaan,
                                        'opsi_id' => $otherOption->id,
                                        'kode_opsi' => $otherOption->kode_opsi,
                                        'jawaban_teks' => (string) $otherOption->label,
                                        'jawaban_json' => [
                                            'pilihan' => $labels,
                                            'custom' => self::OTHER_CONTRIBUTION_SAMPLES[$idx % count(self::OTHER_CONTRIBUTION_SAMPLES)],
                                        ],
                                    ]
                                );
                            });
                        }
                    }
                }
            }
        }
    }

    /**
     * Mengisi jawaban kuesioner universitas sesuai kontrak form publik dan jalur karier.
     *
     * @param  array<string, mixed>  $careerProfile
     * @param  Collection<string, KuesionerPertanyaan>  $univQuestions
     * @param  array<string, int>  $univSectionMap
     */
    private function seedUnivAnswers(
        Biodata $biodata,
        int $variation,
        array $careerProfile,
        ?int $activeKuesionerId,
        Collection $univQuestions,
        array $univSectionMap
    ): void {
        $f8Status = $careerProfile['f8_status'];
        $answers = ['F8' => $f8Status];
        $jsonPayloads = [];

        if ($f8Status === 'Melanjutkan Pendidikan') {
            $answers['F18B'] = $careerProfile['perguruan_tinggi'] ?? 'Universitas Gadjah Mada';
            $answers['F18C'] = $careerProfile['pendidikan_prodi'] ?? 'Magister Teknologi Informasi';
            $answers['F18D'] = '2025-09-01';
            $answers['F12'] = $this->pickOptionLabel($univQuestions->get('F12'), $variation, 'Beasiswa Pemerintah/Swasta');
        } elseif ($f8Status === 'Mencari Kerja') {
            $answers['F10'] = $this->pickOptionLabel($univQuestions->get('F10'), $variation, 'Ya, saya sedang mencari pekerjaan');
            $answers['F3'] = 'Sesudah lulus ... bulan: 2';
            $jsonPayloads['F3'] = ['selected' => 'Sesudah lulus ... bulan', 'input' => '2'];
            $f4Label = $this->pickOptionLabel($univQuestions->get('F4'), $variation);
            if ($f4Label !== null) {
                $answers['F4'] = $f4Label;
                $jsonPayloads['F4'] = [$f4Label];
            }
            $answers['F6'] = (string) (5 + ($variation % 8));
            $answers['F7'] = (string) (2 + ($variation % 4));
            $answers['F7A'] = (string) (1 + ($variation % 2));
        } else {
            // Bekerja atau Wiraswasta
            $beforeGrad = ($variation % 3) === 0;
            if ($beforeGrad) {
                $months = 1 + ($variation % 4);
                $answers['F504'] = 'Ya';
                $answers['F502'] = (string) $months;
                $answers['F3'] = 'Sebelum lulus ... bulan: '.$months;
                $jsonPayloads['F3'] = ['selected' => 'Sebelum lulus ... bulan', 'input' => (string) $months];
            } else {
                $months = [1, 3, 5, 8][$variation % 4];
                $answers['F504'] = 'Tidak';
                $answers['F506'] = (string) $months;
                $answers['F3'] = 'Sesudah lulus ... bulan: '.$months;
                $jsonPayloads['F3'] = ['selected' => 'Sesudah lulus ... bulan', 'input' => (string) $months];
            }

            $f4Label = $this->pickOptionLabel($univQuestions->get('F4'), $variation);
            if ($f4Label !== null) {
                $answers['F4'] = $f4Label;
                $jsonPayloads['F4'] = [$f4Label];
            }

            $apps = 5 + ($variation % 12);
            $resps = max(2, min($apps - 1, (int) round($apps * 0.45)));
            $interviews = max(1, min($resps, (int) round($resps * 0.6)));
            $answers['F6'] = (string) $apps;
            $answers['F7'] = (string) $resps;
            $answers['F7A'] = (string) $interviews;
            $answers['F505'] = (string) (int) round((float) ($careerProfile['gaji'] ?? 4500000));

            $f11Label = $this->pickOptionLabel($univQuestions->get('F11'), $variation, $f8Status === 'Wiraswasta' ? 'Wiraswasta/perusahaan sendiri' : 'Perusahaan swasta');
            if ($f11Label !== null) {
                $answers['F11'] = $f11Label;
            }

            $answers['F14'] = $this->pickOptionLabel($univQuestions->get('F14'), $variation, 'Sangat erat');
            $answers['F15'] = $this->pickOptionLabel($univQuestions->get('F15'), $variation, 'Tingkat yang sama');

            $f16Label = $this->pickOptionLabel($univQuestions->get('F16'), $variation);
            if ($f16Label !== null) {
                $answers['F16'] = $f16Label;
                $jsonPayloads['F16'] = [$f16Label];
            }
        }

        // Kompetensi F17a1..F17b7 dan Metode Pembelajaran F21..F27
        foreach (range(1, 7) as $idx) {
            foreach (["F17A{$idx}", "F17B{$idx}"] as $compCode) {
                $compQ = $univQuestions->get($compCode);
                if ($compQ) {
                    $label = $this->pickOptionLabel($compQ, $variation + $idx);
                    if ($label !== null) {
                        $answers[$compCode] = $label;
                    }
                }
            }
        }

        foreach (['F21', 'F22', 'F23', 'F24', 'F25', 'F26', 'F27'] as $i => $methodCode) {
            $mQ = $univQuestions->get($methodCode);
            if ($mQ) {
                $label = $this->pickOptionLabel($mQ, $variation + $i);
                if ($label !== null) {
                    $answers[$methodCode] = $label;
                }
            }
        }

        foreach ($answers as $code => $ans) {
            $upperCode = strtoupper($code);
            $q = $univQuestions->get($upperCode);
            if (! $q || $ans === null || $ans === '') {
                continue;
            }

            $opsi = null;
            if ($upperCode === 'F3' && isset($jsonPayloads['F3']['selected'])) {
                $targetLabel = mb_strtolower(trim($jsonPayloads['F3']['selected']));
                $opsi = $q->opsi?->first(fn ($o) => mb_strtolower(trim($o->label)) === $targetLabel);
            } else {
                $targetLabel = mb_strtolower(trim((string) $ans));
                $opsi = $q->opsi?->first(fn ($o) => mb_strtolower(trim($o->label)) === $targetLabel);
            }

            KuesionerJawaban::withoutEvents(function () use ($biodata, $activeKuesionerId, $univSectionMap, $upperCode, $q, $opsi, $ans, $jsonPayloads, $code): void {
                KuesionerJawaban::updateOrCreate(
                    [
                        'responden_type' => 'alumni',
                        'biodata_id' => $biodata->id,
                        'pertanyaan_id' => $q->id,
                    ],
                    [
                        'kuesioner_id' => $activeKuesionerId,
                        'evaluasi_atasan_id' => null,
                        'section_id' => $univSectionMap[$upperCode] ?? 1,
                        'kode_pertanyaan' => $q->kode_pertanyaan,
                        'opsi_id' => $opsi?->id,
                        'kode_opsi' => $opsi?->kode_opsi,
                        'jawaban_teks' => (string) $ans,
                        'jawaban_json' => $jsonPayloads[$code] ?? null,
                    ]
                );
            });
        }
    }

    /**
     * Mengisi seluruh jawaban kuesioner prodi secara bervariasi termasuk opsi ganda dan word cloud.
     *
     * @param  Collection<int, KuesionerPertanyaan>  $prodiQuestions
     */
    private function seedProdiAnswers(
        Biodata $biodata,
        int $variation,
        ?int $activeKuesionerId,
        Collection $prodiQuestions,
        bool $onlyMissing = false
    ): void {
        if ($prodiQuestions->isEmpty()) {
            return;
        }

        $wordCloudSamples = $biodata->kode_prodi === '72'
            ? [
                'Kurikulum Sistem Informasi sangat membantu dalam analisis proses bisnis, manajemen proyek, dan perancangan UI/UX di dunia kerja.',
                'Perbanyak studi kasus industri nyata, cloud computing, data analytics, serta kolaborasi proyek bersama mitra perusahaan teknologi.',
                'Praktikum basis data, ERP, dan rekayasa kebutuhan perangkat lunak menjadi bekal utama saat beradaptasi di tim produk digital.',
                'Harapannya program studi terus memperkuat jejaring magang, sertifikasi profesi, serta mentoring karier antara alumni dan mahasiswa aktif.',
                'Dosen sangat terbuka dalam diskusi dan bimbingan, semoga mata kuliah keamanan informasi dan business intelligence semakin diperdalam.',
                'Pengalaman organisasi dan proyek tim di FTI UKDW melatih komunikasi, kepemimpinan, serta pemecahan masalah secara terstruktur.',
            ]
            : [
                'Pembelajaran algoritma, struktur data, dan rekayasa perangkat lunak menjadi pondasi kuat saat bekerja sebagai software engineer.',
                'Perbanyak praktikum cloud architecture, devops, machine learning, serta proyek kolaboratif dengan standar industri teknologi.',
                'Semoga program studi semakin aktif menjalin kerja sama magang industri, sertifikasi keamanan siber, dan kuliah tamu alumni.',
                'Fasilitas laboratorium komputer dan bimbingan dosen sangat mendukung pengembangan riset serta proyek aplikasi skala produksi.',
                'Penguasaan backend microservices, testing otomatis, dan clean architecture sangat dibutuhkan oleh lulusan baru di perusahaan teknologi.',
                'Harapan ke depan agar kurikulum terus adaptif terhadap perkembangan AI terapan, data engineering, dan pengembangan aplikasi mobile.',
            ];

        $existingPertanyaanIds = $onlyMissing
            ? KuesionerJawaban::where('biodata_id', $biodata->id)->pluck('pertanyaan_id')->all()
            : [];

        foreach ($prodiQuestions as $qIdx => $pq) {
            if ($pq->tipe === 'header') {
                continue;
            }
            if ($onlyMissing && in_array($pq->id, $existingPertanyaanIds, true)) {
                continue;
            }

            $sectionId = $pq->sections->first()?->id ?? 1;
            $ans = '';
            $answerJson = null;
            $opsi = null;

            if (in_array($pq->tipe, ['text', 'textarea'], true)) {
                $ans = $wordCloudSamples[($variation + $qIdx) % count($wordCloudSamples)];
            } elseif ($pq->opsi?->isNotEmpty()) {
                $options = $pq->opsi->sortBy('order')->values();
                $otherOption = $options->first(fn ($o) => str_contains(mb_strtolower(trim((string) $o->label)), 'lainnya'));
                $regularOptions = $options->filter(fn ($o) => $otherOption === null || $o->id !== $otherOption->id)->values();
                $pickPool = $regularOptions->isNotEmpty() ? $regularOptions : $options;

                if (in_array($pq->tipe, ['multiple_choice', 'checkbox'], true)) {
                    $first = $pickPool->get(($variation + $qIdx) % $pickPool->count());
                    $second = $pickPool->count() > 1 ? $pickPool->get(($variation + $qIdx + 1) % $pickPool->count()) : null;

                    if ($otherOption !== null && ($variation % 4) === 0) {
                        $picked = collect([$first, $otherOption])
                            ->filter()
                            ->unique('id')
                            ->values();
                        $labels = $picked->pluck('label')->all();
                        $opsi = $otherOption;
                        $ans = (string) $otherOption->label;
                        $answerJson = [
                            'pilihan' => $labels,
                            'custom' => self::OTHER_CONTRIBUTION_SAMPLES[($variation + $qIdx) % count(self::OTHER_CONTRIBUTION_SAMPLES)],
                        ];
                    } else {
                        $picked = collect([$first, $second])
                            ->filter()
                            ->unique('id')
                            ->values();
                        $labels = $picked->pluck('label')->all();
                        $opsi = $picked->first();
                        $ans = (string) ($opsi?->label ?? '');
                        $answerJson = ['pilihan' => $labels];
                    }
                } elseif ($pq->tipe === 'rating_5') {
                    // Distribusikan skor Skala Likert secara realistis (dominan 3-5, sesekali 2).
                    $scorePattern = [5, 4, 4, 5, 3, 4, 5, 4, 2, 5];
                    $targetScore = $scorePattern[($variation + $qIdx) % count($scorePattern)];
                    $opsi = $options->first(fn ($o) => (int) ($o->nilai ?? 0) === $targetScore)
                        ?? $options->get(($variation + $qIdx) % $options->count());
                    $ans = (string) ($opsi?->label ?? '');
                } else {
                    if ($otherOption !== null && ($variation % 4) === 0) {
                        $opsi = $otherOption;
                        $ans = (string) $otherOption->label;
                        $answerJson = [
                            'selected' => $otherOption->label,
                            'custom' => self::OTHER_CONTRIBUTION_SAMPLES[($variation + $qIdx) % count(self::OTHER_CONTRIBUTION_SAMPLES)],
                        ];
                    } else {
                        $opsi = $pickPool->get(($variation + $qIdx) % $pickPool->count());
                        $ans = (string) ($opsi?->label ?? '');
                    }
                }
            }

            if ($ans === '') {
                continue;
            }

            KuesionerJawaban::withoutEvents(function () use ($biodata, $activeKuesionerId, $sectionId, $pq, $opsi, $ans, $answerJson): void {
                KuesionerJawaban::updateOrCreate(
                    [
                        'responden_type' => 'alumni',
                        'biodata_id' => $biodata->id,
                        'pertanyaan_id' => $pq->id,
                    ],
                    [
                        'kuesioner_id' => $activeKuesionerId,
                        'evaluasi_atasan_id' => null,
                        'section_id' => $sectionId,
                        'kode_pertanyaan' => $pq->kode_pertanyaan,
                        'opsi_id' => $opsi?->id,
                        'kode_opsi' => $opsi?->kode_opsi,
                        'jawaban_teks' => $ans,
                        'jawaban_json' => $answerJson,
                    ]
                );
            });
        }
    }

    /**
     * Memastikan email unik di tabel users.
     */
    private function resolveUniqueEmail(string $candidate, string $nim): string
    {
        if ($candidate === '' || ! filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
            return "{$nim}@students.ukdw.ac.id";
        }

        $ownerUsername = User::where('email', $candidate)->value('username');
        if ($ownerUsername !== null && $ownerUsername !== $nim) {
            return "{$nim}@students.ukdw.ac.id";
        }

        return strtolower($candidate);
    }

    /**
     * Menentukan angkatan masuk dari dua digit tahun pada NIM (misal 7218xxxx -> 2018).
     */
    private function resolveAngkatanFromNim(string $nim): int
    {
        if (preg_match('/^\d{2}(\d{2})/', $nim, $m)) {
            return 2000 + (int) $m[1];
        }

        return 2021;
    }

    /**
     * Membentuk profil karier bervariasi yang selaras antara prodi SI dan Informatika.
     *
     * @param  array<string, mixed>  $regions
     * @param  array<int, array{perusahaan: Perusahaan, atasan: Atasan}>  $companies
     * @return array<string, mixed>
     */
    private function buildCareerProfile(int $index, string $nim, string $kodeProdi, array $regions, array $companies): array
    {
        $bucket = $index % 10;
        $skills = $kodeProdi === '72'
            ? ['SQL, Business Analysis, UI/UX, Power BI', 'System Analysis, ERP, Project Management, Figma', 'Data Analytics, Python, Tableau, Scrum']
            : ['Laravel, TypeScript, Docker, PostgreSQL', 'Go, Microservices, Kubernetes, Cloud Computing', 'Python, Machine Learning, FastAPI, React'];

        if ($bucket === 8) {
            return [
                'f8_status' => 'Melanjutkan Pendidikan',
                'kategori_pekerjaan' => 'Melanjutkan Pendidikan',
                'perusahaan_id' => null,
                'atasan_id' => null,
                'posisi_jabatan' => null,
                'posisi_wiraswasta' => null,
                'bidang_pekerjaan' => null,
                'divisi' => null,
                'gaji' => null,
                'kode_provinsi_perusahaan' => null,
                'kode_kabupaten_perusahaan' => null,
                'is_ump_eligible' => false,
                'pendidikan_tingkat' => 'S2',
                'perguruan_tinggi' => $index % 2 === 0 ? 'Universitas Gadjah Mada' : 'Institut Teknologi Bandung',
                'pendidikan_prodi' => $kodeProdi === '72' ? 'Magister Teknologi Informasi' : 'Magister Informatika',
                'skills' => $skills[$index % count($skills)],
                'experience' => 'Asisten laboratorium dan peneliti tugas akhir bidang rekayasa sistem.',
            ];
        }

        if ($bucket === 9) {
            return [
                'f8_status' => 'Mencari Kerja',
                'kategori_pekerjaan' => 'Mencari Kerja',
                'perusahaan_id' => null,
                'atasan_id' => null,
                'posisi_jabatan' => null,
                'posisi_wiraswasta' => null,
                'bidang_pekerjaan' => null,
                'divisi' => null,
                'gaji' => null,
                'kode_provinsi_perusahaan' => null,
                'kode_kabupaten_perusahaan' => null,
                'is_ump_eligible' => false,
                'pendidikan_tingkat' => null,
                'perguruan_tinggi' => null,
                'pendidikan_prodi' => null,
                'skills' => $skills[$index % count($skills)],
                'experience' => 'Magang pengembangan aplikasi dan sertifikasi kompetensi industri.',
            ];
        }

        $company = $companies[$index % count($companies)];
        $supervisorNames = ['Hendra Wijaya', 'Rina Kusuma', 'Budi Santoso', 'Dimas Pratama', 'Arif Nugroho', 'Sinta Permata'];
        $supervisorName = $supervisorNames[$index % count($supervisorNames)];
        $companyDomain = Str::slug($company->nama_perusahaan) ?: 'perusahaan';
        $atasan = Atasan::firstOrCreate(
            ['perusahaan_id' => $company->id, 'email' => "atasan.{$nim}@{$companyDomain}.id"],
            [
                'nama' => $supervisorName,
                'telepon' => '0811'.str_pad((string) (10000000 + $index), 8, '0', STR_PAD_LEFT),
            ]
        );
        $isFounder = $bucket === 7;
        $gajiList = [4200000, 5800000, 7500000, 9200000, 11500000];
        $gaji = $gajiList[$index % count($gajiList)];

        $positions = $kodeProdi === '72'
            ? ['Business Analyst', 'System Analyst', 'Product Manager', 'UI/UX Designer', 'IT Auditor']
            : ['Software Engineer', 'Backend Developer', 'Fullstack Developer', 'Data Engineer', 'DevOps Engineer'];

        return [
            'f8_status' => $isFounder ? 'Wiraswasta' : 'Bekerja (full time/part time)',
            'kategori_pekerjaan' => $isFounder ? 'Wiraswasta' : 'Bekerja (full time/part time)',
            'perusahaan_id' => $company->id,
            'atasan_id' => $atasan->id,
            'posisi_jabatan' => $isFounder ? 'Founder' : $positions[$index % count($positions)],
            'posisi_wiraswasta' => $isFounder ? 'Founder / Co-Founder' : null,
            'bidang_pekerjaan' => 'Teknologi Informasi',
            'divisi' => $kodeProdi === '72' ? 'Product & Business Systems' : 'Engineering & Platform',
            'gaji' => $gaji,
            'kode_provinsi_perusahaan' => $company->kode_provinsi ?: $regions['diy_prov'],
            'kode_kabupaten_perusahaan' => $company->kode_kabupaten ?: $regions['diy_kab'],
            'is_ump_eligible' => $gaji >= 5000000,
            'pendidikan_tingkat' => null,
            'perguruan_tinggi' => null,
            'pendidikan_prodi' => null,
            'skills' => $skills[$index % count($skills)],
            'experience' => 'Mengembangkan dan mengelola sistem informasi serta layanan digital perusahaan.',
        ];
    }

    /**
     * Mengambil label opsi dari pertanyaan master secara deterministik.
     */
    private function pickOptionLabel(?KuesionerPertanyaan $question, int $index, ?string $preferred = null): ?string
    {
        $options = $question?->opsi?->sortBy('order')->values() ?? collect();
        if ($options->isEmpty()) {
            return $preferred;
        }

        if ($preferred !== null) {
            $match = $options->first(fn ($o) => mb_strtolower(trim($o->label)) === mb_strtolower(trim($preferred)));
            if ($match) {
                return $match->label;
            }
        }

        return $options->get($index % $options->count())?->label;
    }

    /**
     * Menyiapkan referensi provinsi dan kabupaten untuk domisili dan perusahaan.
     *
     * @return array<string, mixed>
     */
    private function resolveRegions(): array
    {
        $diyProv = Propinsi::where('kode_provinsi', '34')->first()?->kode_provinsi ?? Propinsi::value('kode_provinsi') ?? '34';
        $slemanKab = Kabupaten::where('kode_kabupaten', '34.04')->first()?->kode_kabupaten ?? Kabupaten::where('kode_provinsi', $diyProv)->value('kode_kabupaten') ?? '34.04';
        $yogyaKab = Kabupaten::where('kode_kabupaten', '34.71')->first()?->kode_kabupaten ?? $slemanKab;

        $jktProv = Propinsi::where('kode_provinsi', '31')->first()?->kode_provinsi ?? $diyProv;
        $jakselKab = Kabupaten::where('kode_kabupaten', '31.74')->first()?->kode_kabupaten ?? Kabupaten::where('kode_provinsi', $jktProv)->value('kode_kabupaten') ?? $slemanKab;

        $jatengProv = Propinsi::where('kode_provinsi', '33')->first()?->kode_provinsi ?? $diyProv;
        $smgKab = Kabupaten::where('kode_kabupaten', '33.74')->first()?->kode_kabupaten ?? Kabupaten::where('kode_provinsi', $jatengProv)->value('kode_kabupaten') ?? $slemanKab;

        return [
            'diy_prov' => $diyProv,
            'diy_kab' => $slemanKab,
            'domisili' => [
                ['provinsi' => $diyProv, 'kabupaten' => $yogyaKab, 'kecamatan' => 'Gondokusuman', 'kelurahan' => 'Kotabaru', 'kode_pos' => '55224', 'alamat' => 'Jl. Dr. Wahidin Sudirohusodo No. 12, Yogyakarta'],
                ['provinsi' => $diyProv, 'kabupaten' => $slemanKab, 'kecamatan' => 'Depok', 'kelurahan' => 'Condongcatur', 'kode_pos' => '55283', 'alamat' => 'Jl. Ring Road Utara No. 45, Sleman'],
                ['provinsi' => $jktProv, 'kabupaten' => $jakselKab, 'kecamatan' => 'Kebayoran Baru', 'kelurahan' => 'Senayan', 'kode_pos' => '12190', 'alamat' => 'Jl. Jend. Sudirman Kav. 52, Jakarta Selatan'],
                ['provinsi' => $jatengProv, 'kabupaten' => $smgKab, 'kecamatan' => 'Tembalang', 'kelurahan' => 'Bulusan', 'kode_pos' => '50277', 'alamat' => 'Jl. Prof. Soedarto No. 18, Semarang'],
            ],
        ];
    }

    /**
     * Menyiapkan daftar perusahaan terverifikasi untuk penempatan alumni.
     *
     * @param  array<string, mixed>  $regions
     * @return array<int, Perusahaan>
     */
    private function ensureCompaniesWithSupervisors(array $regions): array
    {
        $defs = [
            ['nama' => 'PT Bank Central Asia Tbk', 'jenis' => 'Perusahaan swasta', 'skala' => 'Nasional'],
            ['nama' => 'PT Astra International Tbk', 'jenis' => 'Perusahaan swasta', 'skala' => 'Nasional'],
            ['nama' => 'PT Telkom Indonesia (Persero) Tbk', 'jenis' => 'BUMN/BUMD', 'skala' => 'Nasional'],
            ['nama' => 'PT Tokopedia', 'jenis' => 'Perusahaan swasta', 'skala' => 'Nasional'],
            ['nama' => 'CV Alumni Inovasi Mandiri', 'jenis' => 'Wiraswasta/perusahaan sendiri', 'skala' => 'Lokal/Wilayah'],
        ];

        $result = [];
        foreach ($defs as $i => $def) {
            $dom = $regions['domisili'][$i % count($regions['domisili'])];
            $result[] = Perusahaan::firstOrCreate(
                ['nama_perusahaan' => $def['nama']],
                [
                    'jenis_perusahaan' => $def['jenis'],
                    'skala' => $def['skala'],
                    'alamat' => $dom['alamat'],
                    'kode_provinsi' => $dom['provinsi'],
                    'kode_kabupaten' => $dom['kabupaten'],
                    'status_verifikasi' => 'Terverifikasi',
                ]
            );
        }

        return $result;
    }
}
