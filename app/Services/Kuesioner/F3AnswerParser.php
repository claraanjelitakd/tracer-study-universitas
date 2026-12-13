<?php

namespace App\Services\Kuesioner;

/**
 * Menormalisasi jawaban teks instrumen F3 menjadi fase dan masa tunggu kanonik.
 *
 * Parser ini menjadi satu-satunya tempat yang membaca format legacy seperti
 * "Sebelum lulus ... bulan: 3". Lapisan analitik menerima angka dan kategori
 * hasil normalisasi sehingga komponen frontend tidak perlu menebak isi teks.
 */
class F3AnswerParser
{
    /**
     * Mengubah jawaban mentah F3 menjadi struktur yang siap dipakai analitik.
     *
     * @param  string|null  $answer  Jawaban teks dari alumni.
     * @return array{
     *     raw_answer: string,
     *     phase_key: string,
     *     phase: string,
     *     months: float|null,
     *     range_key: string|null,
     *     range: string|null,
     *     segment_key: string,
     *     label: string
     * }
     */
    public function parse(?string $answer): array
    {
        // Rapikan spasi awal/akhir dan buat versi huruf kecil untuk pencocokan kata kunci.
        $rawAnswer = trim((string) $answer);
        $normalizedAnswer = mb_strtolower($rawAnswer);
        // Ekstrak angka bulan tunggu dari teks (misal '3' dari 'Sebelum lulus, bulan: 3').
        $months = $this->extractMonths($rawAnswer);

        // Jika alumni memilih tidak mencari kerja, kembalikan fase 'not_searching'.
        if (str_contains($normalizedAnswer, 'tidak mencari')) {
            return $this->result(
                $rawAnswer,
                'not_searching',
                'Tidak mencari kerja',
                $months,
                null,
                null,
                'Tidak mencari kerja',
            );
        }

        // Jika alumni mulai mencari kerja sebelum lulus, kembalikan fase 'before_graduation'.
        if (str_contains($normalizedAnswer, 'sebelum lulus')) {
            return $this->result(
                $rawAnswer,
                'before_graduation',
                'Sebelum lulus',
                $months,
                null,
                null,
                'Sebelum lulus',
            );
        }

        // Jika mulai mencari kerja setelah/sesudah lulus, kelompokkan ke rentang bulan (<6, 6-12, >12, atau tidak tersedia).
        if (str_contains($normalizedAnswer, 'setelah lulus') || str_contains($normalizedAnswer, 'sesudah lulus')) {
            $range = $this->resolveAfterGraduationRange($months);

            return $this->result(
                $rawAnswer,
                'after_graduation',
                'Setelah lulus',
                $months,
                $range['key'],
                $range['label'],
                'Setelah lulus · '.$range['label'],
            );
        }

        // Fallback jika teks jawaban F3 tidak dikenali oleh pola mana pun.
        return $this->result(
            $rawAnswer,
            'unknown',
            'Tidak teridentifikasi',
            $months,
            null,
            null,
            $rawAnswer ?: 'Tidak teridentifikasi',
        );
    }

    /**
     * Mengambil angka bulan dari jawaban terstruktur atau format angka polos.
     *
     * @param  string  $answer  Jawaban teks mentah.
     * @return float|null Angka bulan, atau null bila tidak tersedia.
     */
    private function extractMonths(string $answer): ?float
    {
        // Pola regex: angka setelah titik dua (': 3') atau angka sebelum kata 'bulan' ('3 bulan').
        $patterns = [
            '/:\s*(\d+(?:[.,]\d+)?)/u',
            '/(\d+(?:[.,]\d+)?)\s*bulan/iu',
        ];

        // Cocokkan pola satu per satu, ganti koma desimal ke titik lalu ubah ke float.
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $answer, $matches) !== 1) {
                continue;
            }

            return (float) str_replace(',', '.', $matches[1]);
        }

        // Jika seluruh string adalah angka murni, langsung konversi ke float; selain itu null.
        return is_numeric($answer) ? (float) $answer : null;
    }

    /**
     * Menentukan rentang masa tunggu setelah lulus.
     *
     * @param  float|null  $months  Angka bulan hasil ekstraksi.
     * @return array{key: string, label: string}
     */
    private function resolveAfterGraduationRange(?float $months): array
    {
        // Jika angka bulan tidak tersedia -> bucket 'after_unavailable'.
        if ($months === null) {
            return ['key' => 'after_unavailable', 'label' => 'Masa tunggu tidak tersedia'];
        }

        // Kurang dari 6 bulan -> bucket 'after_under_6'.
        if ($months < 6) {
            return ['key' => 'after_under_6', 'label' => '< 6 bulan'];
        }

        // Antara 6 sampai 12 bulan -> bucket 'after_6_to_12'.
        if ($months <= 12) {
            return ['key' => 'after_6_to_12', 'label' => '6–12 bulan'];
        }

        // Lebih dari 12 bulan -> bucket 'after_over_12'.
        return ['key' => 'after_over_12', 'label' => '> 12 bulan'];
    }

    /**
     * Membentuk payload hasil normalisasi dengan struktur yang konsisten.
     *
     * @param  string  $rawAnswer  Jawaban asli.
     * @param  string  $phaseKey  Kunci fase kanonik.
     * @param  string  $phase  Label fase kanonik.
     * @param  float|null  $months  Angka masa tunggu.
     * @param  string|null  $rangeKey  Kunci rentang kanonik.
     * @param  string|null  $range  Label rentang kanonik.
     * @param  string  $label  Label siap tampil.
     * @return array{
     *     raw_answer: string,
     *     phase_key: string,
     *     phase: string,
     *     months: float|null,
     *     range_key: string|null,
     *     range: string|null,
     *     segment_key: string,
     *     label: string
     * }
     */
    private function result(
        string $rawAnswer,
        string $phaseKey,
        string $phase,
        ?float $months,
        ?string $rangeKey,
        ?string $range,
        string $label,
    ): array {
        return [
            'raw_answer' => $rawAnswer,
            'phase_key' => $phaseKey,
            'phase' => $phase,
            'months' => $months,
            'range_key' => $rangeKey,
            'range' => $range,
            'segment_key' => $rangeKey ?: $phaseKey,
            'label' => $label,
        ];
    }
}
