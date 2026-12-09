<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model QuestionMapping
 *
 * Terhubung ke database VIEW `v_question_mappings` yang memetakan kolom profil alumni
 * ke pertanyaan instrumen kuesioner.
 */
class QuestionMapping extends Model
{
    use HasFactory;

    protected $table = 'v_question_mappings';

    public $timestamps = false;

    protected $fillable = ['table_name', 'column_name', 'question_id', 'kode_pertanyaan'];

    protected $appends = ['code'];

    /**
     * Accessor atribut virtual `code` yang mengambil nilai `kode_pertanyaan` (atau null jika kosong).
     *
     * @return mixed
     */
    public function getCodeAttribute()
    {
        return $this->attributes['kode_pertanyaan'] ?? null;
    }

    /**
     * Relasi ke pertanyaan kuesioner tujuan pemetaan berdasarkan `question_id`.
     *
     * @return BelongsTo
     */
    public function subpertanyaan()
    {
        return $this->belongsTo(KuesionerPertanyaan::class, 'question_id');
    }

    /**
     * Alias dari relasi subpertanyaan() untuk mengakses pertanyaan kuesioner terkait.
     *
     * @return BelongsTo
     */
    public function question()
    {
        return $this->subpertanyaan();
    }
}
