<?php

namespace App\Services\Kuesioner;

use App\Models\KuesionerPertanyaan;

/**
 * Service untuk menyediakan opsi pilihan jawaban default saat butir pertanyaan baru dibuat
 * oleh Administrator (Super Admin maupun Admin Program Studi).
 */
class QuestionDefaultOptionsService
{
    /**
     * Dapatkan petunjuk pengisian default berdasarkan tipe pertanyaan.
     */
    public static function getDefaultInstruction(string $type): ?string
    {
        // Seragamkan alias tipe lama ('radio' / 'checkbox') ke tipe kanonik terbaru.
        $normalizedType = match ($type) {
            'radio' => 'single_choice',
            'checkbox' => 'multiple_choice',
            default => $type,
        };

        // Kembalikan teks petunjuk pengisian bawaan untuk tiap tipe input pertanyaan.
        return match ($normalizedType) {
            'single_choice' => 'Pilih salah satu jawaban.',
            'radio_text' => 'Pilih salah satu jawaban. Jika memilih lainnya, tuliskan jawaban.',
            'radio_input' => 'Pilih satu jawaban; isi angka bulan jika diminta.',
            'multiple_choice' => 'Jawaban dapat lebih dari satu.',
            'multiple_choice_text' => 'Jawaban dapat lebih dari satu. Opsi Lainnya menyediakan kolom isian.',
            'dropdown' => 'Pilih salah satu jawaban.',
            'searchable_select' => 'Cari dan pilih salah satu jawaban.',
            'rating_5' => 'Pilih satu nilai pada skala 1 sampai 5.',
            'multiple_number' => 'Isi nominal pada setiap komponen yang sesuai.',
            'matrix' => 'Pilih satu jawaban pada setiap baris.',
            'matrix_dual' => 'Berikan penilaian pada setiap pernyataan.',
            'multiple_textbox' => 'Isi jawaban pada kolom yang tersedia.',
            'text' => 'Isi jawaban singkat.',
            'textarea' => 'Isi jawaban pada kolom yang tersedia.',
            'number' => 'Isi jawaban dalam angka.',
            'date' => 'Pilih tanggal yang sesuai.',
            'time' => 'Pilih waktu yang sesuai.',
            'file' => 'Unggah berkas sesuai petunjuk.',
            default => null,
        };
    }

    /**
     * Dapatkan daftar teks opsi default berdasarkan tipe pertanyaan.
     *
     * @return array<int, string>
     */
    public static function getDefaultOptionTexts(string $type): array
    {
        // Seragamkan alias tipe lama ke tipe kanonik.
        $normalizedType = match ($type) {
            'radio' => 'single_choice',
            'checkbox' => 'multiple_choice',
            default => $type,
        };

        // Sediakan opsi awal (template) untuk tipe pertanyaan yang membutuhkan daftar pilihan.
        return match ($normalizedType) {
            'single_choice' => [
                'Pilihan 1',
                'Pilihan 2',
            ],
            'radio_text' => [
                'Pilihan 1',
                'Pilihan 2',
            ],
            'radio_input' => [
                'Sebelum lulus',
                'Sesudah lulus ... bulan',
                'Tidak mencari kerja',
            ],
            'rating_5' => [
                '1 - Sangat Rendah',
                '2 - Rendah',
                '3 - Cukup',
                '4 - Tinggi',
                '5 - Sangat Tinggi',
            ],
            'multiple_choice' => [
                'Pilihan 1',
                'Pilihan 2',
            ],
            'multiple_choice_text' => [
                'Pilihan 1',
                'Pilihan 2',
            ],
            'dropdown' => [
                'Pilihan 1',
                'Pilihan 2',
            ],
            'searchable_select' => [
                'Pilihan 1',
                'Pilihan 2',
            ],
            'multiple_number' => [
                'Komponen Utama',
                'Komponen Tambahan',
            ],
            default => [],
        };
    }

    /**
     * Generate opsi default untuk KuesionerPertanyaan (skema terpadu) jika belum memiliki opsi.
     */
    public static function generateForUnifiedQuestion(KuesionerPertanyaan $question): void
    {
        // Jangan timpa jika pertanyaan sudah memiliki opsi di database.
        if ($question->opsi()->exists()) {
            return;
        }

        // Ambil daftar opsi default berdasarkan tipe pertanyaan; keluar jika tipe non-opsi (misal text/number).
        $defaultTexts = self::getDefaultOptionTexts($question->tipe);
        if (empty($defaultTexts)) {
            return;
        }

        // Buat baris opsi satu per satu dengan kode urut (misal Q1-01, Q1-02) dan nilai_skor 1..5 untuk rating_5.
        $order = 1;
        foreach ($defaultTexts as $idx => $text) {
            $ratingScore = null;
            if ($question->tipe === 'rating_5') {
                $ratingScore = $idx + 1;
            }
            $question->opsi()->create([
                'kode_opsi' => $question->kode_pertanyaan.'-'.str_pad((string) $order, 2, '0', STR_PAD_LEFT),
                'label' => $text,
                'nilai_skor' => $ratingScore,
                'order' => $order++,
            ]);
        }
    }
}
