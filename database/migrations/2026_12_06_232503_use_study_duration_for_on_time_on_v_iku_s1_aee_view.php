<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menentukan lulus tepat waktu pada v_iku_s1_aee dari lama studi.
 *
 * View lama mencocokkan teks semester "Genap/Ganjil" pada tahun_akademik_lulus,
 * padahal data akademik menulis semester ganjil sebagai "Gasal". View baru tidak
 * bergantung pada penulisan semester: lulusan S1 tepat waktu jika
 * tahun_lulus - angkatan_masuk <= 4.
 */
return new class extends Migration
{
    /**
     * Membuat ulang view AEE dengan aturan lama studi maksimal empat tahun.
     */
    public function up(): void
    {
        $isMySQL = DB::connection()->getDriverName() !== 'sqlite';
        $angkatan = $this->angkatanExpression($isMySQL);

        $this->createView($isMySQL, "(academic.tahun_lulus - {$angkatan}) <= 4");
    }

    /**
     * Mengembalikan view AEE ke pencocokan teks semester sebelumnya.
     */
    public function down(): void
    {
        $isMySQL = DB::connection()->getDriverName() !== 'sqlite';
        $semesterMatch = collect(['Genap', 'Ganjil'])
            ->map(fn (string $semester): string => $isMySQL
                ? "academic.tahun_akademik_lulus = CONCAT('{$semester} ', academic.angkatan_masuk + 3, '/', academic.angkatan_masuk + 4)"
                : "academic.tahun_akademik_lulus = '{$semester} ' || (academic.angkatan_masuk + 3) || '/' || (academic.angkatan_masuk + 4)")
            ->push('(academic.tahun_lulus - academic.angkatan_masuk) < 4')
            ->implode(' OR ');

        $this->createView($isMySQL, "({$semesterMatch})");
    }

    /**
     * Angkatan masuk dari data akademik, atau dari digit ke-3 dan ke-4 NIM bila kosong.
     */
    private function angkatanExpression(bool $isMySQL): string
    {
        $fallbackAngkatan = $isMySQL
            ? "CAST(CONCAT('20', SUBSTRING(academic.nim, 3, 2)) AS UNSIGNED)"
            : "CAST('20' || SUBSTR(academic.nim, 3, 2) AS INTEGER)";

        return "COALESCE(academic.angkatan_masuk, {$fallbackAngkatan})";
    }

    /**
     * Membuat view AEE dengan kondisi tepat waktu yang diberikan.
     *
     * @param  string  $onTimeCondition  Ekspresi SQL yang bernilai benar untuk lulusan tepat waktu.
     */
    private function createView(bool $isMySQL, string $onTimeCondition): void
    {
        $angkatan = $this->angkatanExpression($isMySQL);
        $tahunAkademikMasuk = $isMySQL
            ? "CONCAT({$angkatan}, '/', {$angkatan} + 1, ' (Semester Ganjil)')"
            : "{$angkatan} || '/' || ({$angkatan} + 1) || ' (Semester Ganjil)'";

        DB::statement('DROP VIEW IF EXISTS v_iku_s1_aee');
        DB::statement(<<<SQL
CREATE VIEW v_iku_s1_aee AS
SELECT
    academic.nim AS academic_id,
    academic.nim,
    academic.nama,
    academic.kode_prodi,
    study_program.nama_prodi,
    study_program.jenjang,
    {$angkatan} AS angkatan_masuk,
    COALESCE(academic.tahun_akademik_masuk, {$tahunAkademikMasuk}) AS tahun_akademik_masuk,
    academic.status_mahasiswa,
    academic.tahun_akademik_lulus,
    academic.tahun_lulus,
    CASE WHEN academic.status_mahasiswa IN ('Drop Out', 'Pindah', 'Cuti') THEN 1 ELSE 0 END AS is_excluded,
    CASE
        WHEN academic.status_mahasiswa = 'Lulus' AND {$onTimeCondition}
        THEN 1 ELSE 0
    END AS is_lulus_tepat_waktu
FROM data_akademik AS academic
INNER JOIN ref_prodi AS study_program ON study_program.kode_prodi = academic.kode_prodi
WHERE study_program.jenjang = 'S1'
  AND academic.status_mahasiswa = 'Lulus'
SQL);
    }
};
