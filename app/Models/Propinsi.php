<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Model Propinsi
 *
 * Mengelola data master wilayah tingkat provinsi di Indonesia.
 */
class Propinsi extends Model
{
    use HasFactory;

    protected $table = 'propinsi';

    protected $primaryKey = 'kode_provinsi';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['kode_provinsi', 'nama_provinsi'];

    /**
     * Relasi ke daftar kabupaten/kota yang berada di provinsi ini.
     *
     * @return HasMany
     */
    public function kabupaten()
    {
        return $this->hasMany(Kabupaten::class, 'kode_provinsi', 'kode_provinsi');
    }

    /**
     * Relasi ke daftar perusahaan yang berlokasi di provinsi ini.
     *
     * @return HasMany
     */
    public function perusahaan()
    {
        return $this->hasMany(Perusahaan::class, 'kode_provinsi', 'kode_provinsi');
    }

    /**
     * Mengambil satu data UMP tahun terbaru untuk provinsi ini.
     *
     * @return HasOne
     */
    public function ump()
    {
        return $this->hasOne(Ump::class, 'kode_provinsi', 'kode_provinsi')->latestOfMany('tahun');
    }

    /**
     * Relasi ke seluruh riwayat data UMP per tahun untuk provinsi ini.
     *
     * @return HasMany
     */
    public function umps()
    {
        return $this->hasMany(Ump::class, 'kode_provinsi', 'kode_provinsi');
    }
}
