<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Model Perusahaan
 *
 * Mengelola data master institusi/perusahaan tempat alumni bekerja.
 */
class Perusahaan extends Model
{
    use HasFactory;

    protected $table = 'perusahaan';

    protected $fillable = [
        'nama_perusahaan',
        'kode_provinsi',
        'kode_kabupaten',
        'alamat',
        'homepage',
        'no_telp_fax',
        'kode_pos',
        'sektor',
        'skala',
        'bentuk_perusahaan',
        'jumlah_pegawai',
        'jenis_perusahaan',
        'jenis_perusahaan_lainnya',
        'jenis_lokasi',
        'kode_negara',
        'status_verifikasi',
        'created_by_user_id',
        'created_by_kode_prodi',
    ];

    /**
     * The "booted" method of the model.
     * Otomatis melakukan sinkronisasi bentuk_perusahaan = jenis_perusahaan
     * apabila bentuk_perusahaan kosong saat penyimpanan.
     */
    protected static function booted(): void
    {
        static::saving(function (Perusahaan $model): void {
            if (empty($model->bentuk_perusahaan) && ! empty($model->jenis_perusahaan)) {
                $model->bentuk_perusahaan = $model->jenis_perusahaan;
            }
        });
    }

    /**
     * Relasi ke data provinsi lokasi perusahaan berdasarkan kode_provinsi.
     *
     * @return BelongsTo
     */
    public function propinsi()
    {
        return $this->belongsTo(Propinsi::class, 'kode_provinsi', 'kode_provinsi');
    }

    /**
     * Resolve the country master row through the canonical natural key.
     */
    public function negaraMaster(): BelongsTo
    {
        return $this->belongsTo(RefNegara::class, 'kode_negara', 'kode_negara');
    }

    /**
     * Relasi ke data kabupaten/kota lokasi perusahaan berdasarkan kode_kabupaten.
     *
     * @return BelongsTo
     */
    public function kabupaten()
    {
        return $this->belongsTo(Kabupaten::class, 'kode_kabupaten', 'kode_kabupaten');
    }

    /**
     * Relasi ke daftar biodata alumni yang bekerja di perusahaan ini.
     *
     * @return HasMany
     */
    public function biodata()
    {
        return $this->hasMany(Biodata::class, 'perusahaan_id');
    }

    /**
     * Relasi ke daftar data evaluasi atasan yang terhubung dengan perusahaan ini.
     *
     * @return HasMany
     */
    public function evaluasiAtasan()
    {
        return $this->hasMany(EvaluasiAtasan::class, 'perusahaan_id');
    }

    /**
     * Relasi ke daftar akun/profil atasan yang terdaftar di perusahaan ini.
     *
     * @return HasMany
     */
    public function atasan()
    {
        return $this->hasMany(Atasan::class, 'perusahaan_id');
    }

    /**
     * Alias dari relasi atasan() untuk kompatibilitas penamaan jamak.
     *
     * @return HasMany
     */
    public function atasans()
    {
        return $this->atasan();
    }

    /**
     * Relasi ke user yang pertama kali menambahkan data perusahaan ini.
     *
     * @return BelongsTo
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Relasi ke Program Studi asal pembuat data perusahaan berdasarkan created_by_kode_prodi.
     *
     * @return BelongsTo
     */
    public function createdProdi()
    {
        return $this->belongsTo(Prodi::class, 'created_by_kode_prodi', 'kode_prodi');
    }

    /**
     * Alias dari relasi createdProdi() untuk mengakses Program Studi pembuat data.
     *
     * @return BelongsTo
     */
    public function creatorProdi()
    {
        return $this->createdProdi();
    }

    /**
     * Mengambil satu log aktivitas verifikasi terbaru untuk perusahaan ini beserta data user pelakunya.
     *
     * @return HasOne
     */
    public function latestVerificationLog()
    {
        return $this->hasOne(LogActivity::class, 'model_id')
            ->where('model_type', self::class)
            ->whereIn('action', ['ACC_VERIFIKASI_PERUSAHAAN', 'UPDATE_VERIFIKASI_PERUSAHAAN', 'REJECT_PERUSAHAAN', 'GANTI_PERUSAHAAN'])
            ->with('user:id,name,role,username')
            ->latestOfMany();
    }

    /**
     * Mengambil daftar usulan pembaruan data kantor pusat dari alumni yang masih menunggu peninjauan.
     */
    public function pendingUpdateRequests()
    {
        return $this->hasMany(LogActivity::class, 'model_id')
            ->where('model_type', self::class)
            ->where('action', 'REQUEST_UPDATE_PERUSAHAAN')
            ->where('new_values->status', 'pending')
            ->with('user:id,name,role,username')
            ->latest('id');
    }
}
