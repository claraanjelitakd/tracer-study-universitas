<?php

/**
 * Konfigurasi indikator IKU S1.
 *
 * Nilai bobot dipisahkan dari service agar Biro 3 dapat mengonfirmasi atau
 * memperbarui matriks aturan tanpa memindahkan logika klasifikasi data.
 */
return [
    's1' => [
        // Target ideal persentase lulusan S1 tepat waktu (100%); tingkat pencapaian = realisasi / ideal × 100.
        'aee_ideal' => 100.0,
        // Pengali ambang gaji layak terhadap UMP provinsi tempat kerja (1,2 × UMP).
        'ump_multiplier' => 1.2,
        // Tingkat galat (margin of error) rumus Slovin untuk target responden minimum (2,3%).
        'slovin_error' => 0.023,
        // Ambang batas target status realisasi AEE S1 per program studi (60%).
        'aee_status_target' => 60.0,
        // Status konfirmasi resmi matriks bobot IKU S1 oleh Biro 3.
        'weight_confirmation_status' => 'needs_biro3_confirmation',
        // Matriks bobot penilaian IKU 1 lulusan S1 sesuai Keputusan Menteri Pendidikan Tinggi, Sains, dan Teknologi.
        'weights' => [
            'study_continuation' => 0.6,                    // Melanjutkan studi (< 12 bulan setelah lulus)
            'before_graduation_above_ump' => 1.0,           // Bekerja sebelum lulus dengan gaji >= 1,2x UMP
            'before_graduation_below_ump' => 0.6,           // Bekerja sebelum lulus dengan gaji < 1,2x UMP
            'employee_after_under_6_above_ump' => 1.0,      // Karyawan masa tunggu < 6 bulan & gaji >= 1,2x UMP
            'employee_after_6_under_12_above_ump' => 0.8,   // Karyawan masa tunggu 6-<12 bulan & gaji >= 1,2x UMP
            'employee_after_under_12_below_ump' => 0.6,     // Karyawan masa tunggu < 12 bulan & gaji < 1,2x UMP
            'founder_after_under_6_above_ump' => 1.2,       // Wirausaha (Founder/Co-Founder) < 6 bulan & >= 1,2x UMP
            'founder_after_6_plus_above_ump' => 1.0,        // Wirausaha (Founder/Co-Founder) >= 6 bulan & >= 1,2x UMP
            'founder_after_under_6_below_ump' => 0.8,       // Wirausaha (Founder/Co-Founder) < 6 bulan & < 1,2x UMP
            'founder_after_6_plus_below_ump' => 0.6,        // Wirausaha (Founder/Co-Founder) >= 6 bulan & < 1,2x UMP
            'freelancer_after_under_6_above_ump' => 0.5,    // Wirausaha (Freelancer) < 6 bulan & >= 1,2x UMP
            'freelancer_after_6_plus_above_ump' => 0.4,     // Wirausaha (Freelancer) >= 6 bulan & >= 1,2x UMP
            'freelancer_after_under_6_below_ump' => 0.3,    // Wirausaha (Freelancer) < 6 bulan & < 1,2x UMP
            'freelancer_after_6_plus_below_ump' => 0.2,     // Wirausaha (Freelancer) >= 6 bulan & < 1,2x UMP
        ],
    ],
];
