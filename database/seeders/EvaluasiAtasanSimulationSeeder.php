<?php

namespace Database\Seeders;

use App\Models\Biodata;
use App\Models\EvaluasiAtasan;
use App\Models\KuesionerJawaban;
use App\Models\KuesionerPertanyaan;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Seeder respons evaluasi atasan untuk seluruh alumni yang memiliki atasan.
 *
 * Jawaban selalu mengambil label dan opsi dari master instrumen aktif agar data
 * simulasi mengikuti kontrak form publik dan dapat dihitung oleh analitik.
 */
class EvaluasiAtasanSimulationSeeder extends Seeder
{
    /**
     * Mengisi evaluasi atasan tersubmit untuk seluruh relasi alumni yang valid.
     */
    public function run(): void
    {
        $questions = KuesionerPertanyaan::query()
            ->with(['opsi', 'sections'])
            ->where('is_active', true)
            ->whereHas('sections', function ($query): void {
                $query->where('kuesioner_section.target', 'atasan')
                    ->where('kuesioner_section_pertanyaan.is_active', true);
            })
            ->get();

        Biodata::query()
            ->whereNotNull('perusahaan_id')
            ->whereNotNull('atasan_id')
            ->where(function ($query): void {
                $query->whereNull('kategori_pekerjaan')
                    ->orWhereNotIn('kategori_pekerjaan', [
                        'Melanjutkan Pendidikan',
                        'Mencari Kerja',
                        'Belum Memungkinkan Bekerja',
                        'Tidak Bekerja',
                    ]);
            })
            ->with(['perusahaan', 'atasan'])
            ->chunkById(100, function (Collection $biodatas) use ($questions): void {
                foreach ($biodatas as $biodata) {
                    $this->seedEvaluation($biodata, $questions);
                }
            });
    }

    /**
     * Membuat atau memperbarui satu evaluasi dan seluruh responsnya.
     *
     * @param  Collection<int, KuesionerPertanyaan>  $questions
     */
    private function seedEvaluation(Biodata $biodata, Collection $questions): void
    {
        $evaluation = EvaluasiAtasan::updateOrCreate(
            ['biodata_id' => $biodata->id],
            [
                'perusahaan_id' => $biodata->perusahaan_id,
                'atasan_id' => $biodata->atasan_id,
                'token' => hash('sha256', 'seed-evaluasi-atasan-'.$biodata->nim),
                'is_submitted' => true,
                'submitted_at' => Carbon::create(2026, 10, 15, 9, 0, 0),
            ]
        );

        $evaluation->respons()->delete();

        $categoryIndex = $this->careerCategoryIndex($biodata);
        $company = $biodata->perusahaan;
        $companyNameLower = strtolower((string) ($company?->nama_perusahaan ?? ''));
        $companyType = (string) ($company?->jenis_perusahaan ?? '');
        $companyScale = (string) ($company?->skala ?? 'Nasional');

        $bentukPerusahaan = match (true) {
            $companyType === 'BUMN/BUMD' || str_contains($companyNameLower, 'persero') => 'BUMN',
            str_starts_with($companyNameLower, 'cv ') => 'CV',
            str_contains($companyNameLower, 'studio') || str_contains($companyNameLower, 'mandiri alumni') => 'Firma',
            in_array($companyType, ['Organisasi non-profit/LSM', 'Instansi pemerintah'], true) => 'Koperasi',
            default => 'Perusahaan Terbatas',
        };

        $skalaPerusahaan = match ($companyScale) {
            'Internasional' => 'Internasional',
            'Nasional' => 'Nasional',
            default => 'Lokal',
        };

        $jumlahPegawai = match ($bentukPerusahaan) {
            'BUMN' => '> 500 Orang',
            'Perusahaan Terbatas' => $skalaPerusahaan === 'Internasional' ? '> 500 Orang' : '151 - 300 Orang',
            'Koperasi' => '51 - 100 Orang',
            default => '< 50 Orang',
        };

        $jumlahAlumniUkdw = match ($bentukPerusahaan) {
            'BUMN' => '11 - 20 Orang',
            'Perusahaan Terbatas' => '6 - 10 Orang',
            default => '< 5 Orang',
        };

        $companyAnswers = [
            'EVA_bentuk_perusahaan' => $bentukPerusahaan,
            'EVA_skala_perusahaan' => $skalaPerusahaan,
            'EVA_jumlah_pegawai' => $jumlahPegawai,
            'EVA_jumlah_alumni_ukdw' => $jumlahAlumniUkdw,
            'EVA_standar_gaji_pertama' => $this->salaryOptionLabel((int) ($biodata->gaji ?? 0)),
        ];

        foreach ($questions as $question) {
            $options = $question->opsi->sortBy('order')->values();
            if ($options->isEmpty()) {
                continue;
            }

            $label = $companyAnswers[$question->kode_pertanyaan]
                ?? $this->evaluationOptionLabel($question->kode_pertanyaan, $options, $categoryIndex, $biodata->id);
            $option = $options->first(fn ($item): bool => $item->label === $label) ?? $options->first();
            $section = $question->sections
                ->filter(fn ($item): bool => $item->target === 'atasan' && (bool) $item->pivot->is_active)
                ->sortBy(fn ($item): array => [(int) $item->order, (int) $item->pivot->order])
                ->first();

            KuesionerJawaban::create([
                'responden_type' => 'atasan',
                'biodata_id' => $biodata->id,
                'evaluasi_atasan_id' => $evaluation->id,
                'section_id' => $section?->id ?? 1,
                'pertanyaan_id' => $question->id,
                'kode_pertanyaan' => $question->kode_pertanyaan,
                'opsi_id' => $option->id,
                'kode_opsi' => $option->kode_opsi,
                'jawaban_teks' => $option->label,
                'jawaban_json' => null,
            ]);
        }
    }

    /**
     * Menentukan variasi skenario karier untuk pilihan kesiapan kerja.
     */
    private function careerCategoryIndex(Biodata $biodata): int
    {
        if ($biodata->kategori_pekerjaan === 'Melanjutkan Pendidikan') {
            return 2;
        }

        if ($biodata->kategori_pekerjaan === 'Wiraswasta') {
            return str_contains(strtolower((string) $biodata->posisi_wiraswasta), 'freelancer') ? 4 : 1;
        }

        return 0;
    }

    /**
     * Memilih opsi evaluasi secara deterministik dari opsi aktif master form.
     *
     * @param  Collection<int, mixed>  $options
     */
    private function evaluationOptionLabel(
        string $questionCode,
        Collection $options,
        int $categoryIndex,
        int $biodataId
    ): string {
        if ($questionCode === 'EVA_tingkat_kesiapan_kerja') {
            $readinessIdx = $categoryIndex === 4 ? 1 : (($biodataId % 5 === 0) ? 1 : 0);

            return (string) ($options->get(min($readinessIdx, $options->count() - 1))?->label ?? $options->first()->label);
        }

        // Opsi likert_5 atasan terurut: 0=Sangat Tinggi, 1=Tinggi, 2=Cukup, 3=Kurang, 4=Sangat Kurang.
        // Buat skor koheren dengan kesiapan kerja (dominan Sangat Tinggi, Tinggi, dan Cukup).
        $scorePool = $categoryIndex === 4
            ? [1, 1, 2, 2, 0]
            : [0, 0, 1, 1, 2];
        $preferredIndex = $scorePool[($biodataId + strlen($questionCode)) % count($scorePool)];

        return (string) ($options->get(min($preferredIndex, $options->count() - 1))?->label ?? $options->first()->label);
    }

    /**
     * Memetakan gaji alumni ke rentang pilihan gaji pertama pada form atasan.
     */
    private function salaryOptionLabel(int $salary): string
    {
        return match (true) {
            $salary < 1000000 => '< 1.000.000',
            $salary <= 1500000 => '1.000.000 - 1.500.000',
            $salary <= 2000000 => '1.500.000 - 2.000.000',
            $salary <= 3000000 => '2.000.000 - 3.000.000',
            $salary <= 4000000 => '3.000.000 - 4.000.000',
            default => '> 5.000.000',
        };
    }
}
