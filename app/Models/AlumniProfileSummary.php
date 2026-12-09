<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model AlumniProfileSummary
 *
 * Terhubung ke Database View `v_alumni_profile_summary` yang merangkum data biodata,
 * akademik, yudisium, prodi, fakultas, pekerjaan, dan atasan alumni.
 */
class AlumniProfileSummary extends Model
{
    use HasFactory;

    protected $table = 'v_alumni_profile_summary';

    protected $primaryKey = 'biodata_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * Menentukan konversi tipe data (casting) untuk kolom-kolom view ringkasan profil alumni.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'biodata_id' => 'integer',
            'user_id' => 'integer',
            'kode_prodi' => 'string',
            'kode_fakultas' => 'string',
            'perusahaan_id' => 'integer',
            'ipk' => 'float',
            'total_sks' => 'integer',
            'is_profile_complete' => 'boolean',
        ];
    }

    /**
     * Relasi ke model Biodata alumni terkait.
     */
    public function biodata(): BelongsTo
    {
        return $this->belongsTo(Biodata::class, 'biodata_id');
    }

    /**
     * Relasi ke akun pengguna (User) milik alumni.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Relasi ke Program Studi asal alumni.
     */
    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class, 'kode_prodi', 'kode_prodi');
    }

    /**
     * Relasi ke Fakultas asal alumni.
     */
    public function fakultas(): BelongsTo
    {
        return $this->belongsTo(RefFakultas::class, 'kode_fakultas', 'kode_fakultas');
    }

    /**
     * Relasi ke Perusahaan tempat alumni bekerja.
     */
    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    /**
     * Relasi ke Provinsi domisili alumni.
     */
    public function propinsi(): BelongsTo
    {
        return $this->belongsTo(Propinsi::class, 'kode_provinsi', 'kode_provinsi');
    }

    /**
     * Relasi ke Kabupaten/Kota domisili alumni.
     */
    public function kabupaten(): BelongsTo
    {
        return $this->belongsTo(Kabupaten::class, 'kode_kabupaten', 'kode_kabupaten');
    }
}
