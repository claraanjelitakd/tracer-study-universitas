<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Model Biodata (tabel: biodata)
 *
 * Mengelola data profil aktif alumni untuk sistem Tracer Study UKDW.
 *
 * Kebijakan Integritas & Anti-Duplikasi Data:
 * - Data akademik master (nama, tanggal lahir, jenis kelamin, status kelulusan)
 *   tersimpan terpusat di tabel `data_akademik`.
 * - Model Biodata menyediakan accessor dinamis ke `dataAkademik` untuk nilai akademik yang
 *   memang menjadi referensi master.
 * - Untuk korespondensi alumni, tabel ini hanya menyimpan `email_pribadi`.
 */
class Biodata extends Model
{
    use HasFactory;

    protected $table = 'biodata';

    /**
     * Bootstrap model events.
     * Otomatisasi: Menghubungkan relasi yudisium, prodi, dan akun user
     * saat biodata baru dibuat hanya berbekal NIM.
     */
    protected static function booted()
    {
        static::creating(function (Biodata $biodata) {
            if ($biodata->nim) {
                $dataAkad = DataAkademik::where('nim', $biodata->nim)->first();

                // 1. Hubungkan ke prodi dari data akademik atau parsing NIM jika belum terisi
                if (empty($biodata->kode_prodi)) {
                    $biodata->kode_prodi = $dataAkad?->kode_prodi;
                    if (empty($biodata->kode_prodi)) {
                        $parsed = self::parseNim($biodata->nim);
                        if ($parsed) {
                            $biodata->kode_prodi = Prodi::where('kode_prodi', $parsed['kode_prodi'])->value('kode_prodi');
                        }
                    }
                }

                // 3. Salin email awal dari sumber akademik tanpa membuat sinkronisasi dua arah
                if (empty($biodata->email_pribadi) && ! empty($dataAkad?->email_pribadi)) {
                    $biodata->email_pribadi = $dataAkad->email_pribadi;
                }

                // 4. Pastikan Akun Pengguna (User) tersedia jika belum terisi
                if (empty($biodata->user_id)) {
                    $user = User::firstOrCreate(
                        ['username' => $biodata->nim],
                        [
                            'name' => $dataAkad?->nama ?? 'Alumni UKDW',
                            'email' => $biodata->email_pribadi ?? ($biodata->nim.'@alumni.ukdw.ac.id'),
                            'password' => Hash::make(
                                $dataAkad?->tanggal_lahir ? Carbon::parse($dataAkad->tanggal_lahir)->format('dmY') : Str::password(32)
                            ),
                            'role' => 'alumni',
                            'must_change_password' => true,
                        ]
                    );
                    $biodata->user_id = $user->id;
                }
            }
        });

        static::saving(function (Biodata $biodata) {
            // 1. Jika linkedin_username diisi berupa URL utuh, bersihkan menjadi handle murni
            if (! empty($biodata->linkedin_username) && str_contains($biodata->linkedin_username, 'linkedin.com')) {
                $extracted = self::extractLinkedinHandle($biodata->linkedin_username);
                if (! empty($extracted)) {
                    $biodata->linkedin_username = $extracted;
                }
            }

            // 2. Jika linkedin_url tersedia, otomatis sinkronkan linkedin_username jika belum sesuai
            if (! empty($biodata->linkedin_url)) {
                $extracted = self::extractLinkedinHandle($biodata->linkedin_url);
                if (! empty($extracted)) {
                    $biodata->linkedin_username = $extracted;
                }
            }
        });
    }

    /**
     * Helper statis untuk mengekstrak username/handle publik dari URL LinkedIn atau string input.
     */
    public static function extractLinkedinHandle(?string $input): ?string
    {
        if (empty($input)) {
            return null;
        }

        $clean = trim($input);

        // Jika input berupa URL LinkedIn (misal https://www.linkedin.com/in/username/?isSelfProfile=false)
        if (preg_match('#linkedin\.com/in/([a-zA-Z0-9\-_%]+)#i', $clean, $matches)) {
            return urldecode(trim($matches[1], '/'));
        }

        // Jika bukan format URL lengkap, bersihkan karakter awalan @ atau trailing slash/query
        if (! str_contains($clean, '/') && ! str_contains($clean, '?') && ! str_contains($clean, '&')) {
            return ltrim($clean, '@');
        }

        return null;
    }

    /**
     * Kolom yang dapat diisi secara massal (Mass Assignable).
     * Telah diaudit bersih dari kolom-kolom yang menduplikasi tabel data_akademik.
     */
    protected $fillable = [
        'user_id',
        'nim',
        'kode_prodi',
        'foto',
        'nomor_telepon',
        'email_pribadi',
        'alamat_saat_ini',
        'kelurahan',
        'kecamatan',
        'kode_kabupaten',
        'kode_provinsi',
        'kode_pos',
        'instagram_url',
        'facebook_url',
        'linkedin_url',
        'linkedin_username',
        'skills',
        'experience',
        'perusahaan_id',
        'atasan_id',
        'posisi_jabatan',
        'bidang_pekerjaan',
        'divisi',
        'kategori_pekerjaan',
        'posisi_wiraswasta',
        'pendidikan_tingkat',
        'perguruan_tinggi',
        'pendidikan_prodi',
        'jenis_pekerjaan',
        'gaji',
    ];

    // =========================================================================
    // RELASI ELOQUENT
    // =========================================================================

    /**
     * Relasi ke Akun Pengguna (User).
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relasi ke Data Akademik Master Mahasiswa (Kunci Penghubung: NIM).
     */
    public function dataAkademik()
    {
        return $this->belongsTo(DataAkademik::class, 'nim', 'nim');
    }

    /**
     * Relasi ke Yudisium (Kelulusan Akademik & Tugas Akhir) via NIM.
     */
    public function yudisium()
    {
        return $this->belongsTo(Yudisium::class, 'nim', 'nim');
    }

    /**
     * Relasi ke Program Studi.
     */
    public function prodi()
    {
        return $this->belongsTo(Prodi::class, 'kode_prodi', 'kode_prodi');
    }

    /**
     * Relasi ke Perusahaan tempat bekerja.
     */
    public function perusahaan()
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    /**
     * Relasi ke Atasan Langsung.
     */
    public function atasan()
    {
        return $this->belongsTo(Atasan::class);
    }

    /**
     * Relasi ke Provinsi Domisili.
     */
    public function propinsi()
    {
        return $this->belongsTo(Propinsi::class, 'kode_provinsi', 'kode_provinsi');
    }

    /**
     * Relasi ke Kabupaten/Kota Domisili.
     */
    public function kabupaten()
    {
        return $this->belongsTo(Kabupaten::class, 'kode_kabupaten', 'kode_kabupaten');
    }

    /**
     * Relasi ke seluruh respon kuesioner terpadu alumni (KuesionerJawaban).
     */
    public function jawabanKuesioner()
    {
        return $this->hasMany(KuesionerJawaban::class, 'biodata_id');
    }

    /**
     * Relasi ke Evaluasi Atasan / Pengguna Lulusan Terakhir.
     */
    public function evaluasiAtasan()
    {
        return $this->hasOne(EvaluasiAtasan::class, 'biodata_id')->latestOfMany();
    }

    /**
     * Relasi ke Seluruh Riwayat Evaluasi Atasan.
     */
    public function allEvaluasiAtasan()
    {
        return $this->hasMany(EvaluasiAtasan::class, 'biodata_id');
    }

    /**
     * Relasi ke Log Aktivitas Sinkronisasi LinkedIn Terakhir (Audit Trail).
     */
    public function latestLinkedinSyncLog()
    {
        return $this->hasOne(LogActivity::class, 'model_id')
            ->where('model_type', self::class)
            ->where('action', 'linkedin_sync')
            ->latestOfMany();
    }

    /**
     * Relasi ke Seluruh Hasil Staging Sinkronisasi LinkedIn (Apify).
     */
    public function linkedinSyncResults()
    {
        return $this->hasMany(LinkedinSyncResult::class, 'biodata_id')->orderByDesc('id');
    }

    /**
     * Relasi ke Hasil Staging Sinkronisasi LinkedIn Terakhir.
     */
    public function latestLinkedinSyncResult()
    {
        return $this->hasOne(LinkedinSyncResult::class, 'biodata_id')->latestOfMany();
    }

    /**
     * Relasi ke View LinkedIn Plotting & Validasi Nama
     */
    public function linkedinPlot()
    {
        return $this->hasOne(AlumniLinkedinPlot::class, 'biodata_id');
    }

    /**
     * Relasi ke View Ringkasan Profil Konsolidasi
     */
    public function profileSummary()
    {
        return $this->hasOne(AlumniProfileSummary::class, 'biodata_id');
    }

    /**
     * Relasi ke View Master Rekapitulasi Audit Tracer Study
     */
    public function auditRekap()
    {
        return $this->hasOne(AlumniAuditRekap::class, 'biodata_id');
    }

    // =========================================================================
    // ACCESSOR (DELEGASI DATA MASTER AKADEMIK TANPA DUPLIKASI TABEL)
    // =========================================================================

    /**
     * Akses nama alumni (mengambil langsung dari tabel data_akademik master).
     */
    public function getNamaAttribute(): ?string
    {
        return $this->dataAkademik?->nama ?? $this->user?->name;
    }

    /**
     * Akses email umum (mengutamakan email_pribadi aktif alumni).
     */
    public function getEmailAttribute(): ?string
    {
        return $this->email_pribadi ?? $this->user?->email;
    }

    /**
     * Akses tanggal lahir (dari data_akademik).
     */
    public function getTanggalLahirAttribute(): ?string
    {
        return $this->dataAkademik?->tanggal_lahir;
    }

    /**
     * Akses jenis kelamin (dari data_akademik).
     */
    public function getJenisKelaminAttribute(): ?string
    {
        return $this->dataAkademik?->jenis_kelamin;
    }

    /**
     * Akses tahun kelulusan resmi (otomatis mengambil dari data_akademik).
     */
    public function getTahunLulusAttribute(): ?string
    {
        return $this->dataAkademik?->tahun_lulus ? (string) $this->dataAkademik->tahun_lulus : null;
    }

    /**
     * Akses tahun akademik kelulusan (dari data_akademik).
     */
    public function getTahunAkademikLulusAttribute(): ?string
    {
        return $this->dataAkademik?->tahun_akademik_lulus;
    }

    /**
     * Akses status kewarganegaraan (dari data_akademik).
     */
    public function getWargaNegaraAttribute(): string
    {
        return $this->dataAkademik?->warga_negara ?? 'WNI';
    }

    /**
     * Akses alamat domisili saat ini dari profil aktif alumni.
     */
    public function getAlamatSaatIniAttribute(): ?string
    {
        return $this->attributes['alamat_saat_ini'] ?? null;
    }

    /**
     * Akses kode pos domisili saat ini dari profil aktif alumni.
     */
    public function getKodePosAttribute(): ?string
    {
        return $this->attributes['kode_pos'] ?? null;
    }

    /**
     * Kode pos kantor / perusahaan diperoleh langsung dari relasi master perusahaan (Zero Duplication).
     */
    public function getZipcodeAttribute(): ?string
    {
        return $this->perusahaan?->kode_pos;
    }

    /**
     * Akses nama kelurahan domisili saat ini dari profil aktif alumni.
     */
    public function getKelurahanAttribute(): ?string
    {
        return $this->attributes['kelurahan'] ?? null;
    }

    /**
     * Akses nama kecamatan domisili saat ini dari profil aktif alumni.
     */
    public function getKecamatanAttribute(): ?string
    {
        return $this->attributes['kecamatan'] ?? null;
    }

    // =========================================================================
    // HELPER METHODS
    // =========================================================================

    /**
     * Helper: Ekstrak Angkatan dan Kode Prodi dari NIM.
     */
    public static function parseNim($nim): ?array
    {
        if (strlen((string) $nim) >= 4) {
            $kodeProdi = substr((string) $nim, 0, 2);
            $tahunKode = substr((string) $nim, 2, 2);

            $angkatan = (int) $tahunKode > 50 ? 1900 + (int) $tahunKode : 2000 + (int) $tahunKode;

            return [
                'kode_prodi' => $kodeProdi,
                'angkatan' => $angkatan,
            ];
        }

        return null;
    }
}
