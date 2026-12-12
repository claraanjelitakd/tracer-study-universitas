<?php

namespace App\Services\Kuesioner;

/**
 * Registri terpusat untuk kode pertanyaan kanonik (baku) pada aplikasi Tracer Study UKDW.
 *
 * Kode kanonik adalah kode pertanyaan standar Dikti, kode profil alumni (`BIO_*`), dan
 * kode evaluasi pengguna lulusan (`EVA_*`) yang terhubung langsung ke perhitungan kelengkapan,
 * database view, grafik analitik, serta integrasi profil. Karena itu, kode pertanyaan kanonik
 * dilindungi agar tidak dapat diubah kodenya atau dihapus oleh administrator.
 */
class CanonicalQuestionRegistry
{
    /**
     * Daftar kode pertanyaan profil alumni yang dikelola pada modul Profil (`/alumni/profil`)
     * beserta penjelasan arti masing-masing kode.
     *
     * @var array<string, string>
     */
    public const PROFILE_CODE_DESCRIPTIONS = [
        'F1' => 'Nomor Induk Mahasiswa (NIM)',
        'F2A' => 'Nama lengkap alumni',
        'F2B' => 'Nomor telepon / WhatsApp aktif alumni',
        'F2C' => 'Alamat email aktif alumni',
        'F2D' => 'Alamat tempat tinggal (domisili) alumni saat ini',
        'BIO_TANGGAL_LAHIR' => 'Tanggal lahir alumni (dari data akademik)',
        'BIO_JK' => 'Jenis kelamin alumni (dari data akademik)',
        'BIO_TGL_LULUS' => 'Tanggal kelulusan / yudisium alumni',
        'BIO_JUDUL_TA' => 'Judul tugas akhir / skripsi alumni',
        'BIO_WARGA_NEGARA' => 'Kewarganegaraan alumni (WNI / WNA)',
        'BIO_PROVINSI' => 'Provinsi domisili alumni',
        'BIO_KABUPATEN' => 'Kabupaten / kota domisili alumni',
        'BIO_KECAMATAN' => 'Kecamatan domisili alumni',
        'BIO_KELURAHAN' => 'Kelurahan / desa domisili alumni',
        'BIO_KODE_POS' => 'Kode pos domisili alumni',
        'BIO_LINKEDIN_URL' => 'Tautan (URL) profil LinkedIn alumni',
        'BIO_LINKEDIN_USER' => 'Username / handle akun LinkedIn alumni',
        'BIO_INSTAGRAM_URL' => 'Tautan profil Instagram alumni',
        'BIO_FACEBOOK_URL' => 'Tautan profil Facebook alumni',
        'BIO_SKILLS' => 'Daftar keahlian / kompetensi utama (skills) alumni',
        'BIO_EXPERIENCE' => 'Ringkasan riwayat pengalaman kerja (experience) alumni',
        'F2E' => 'Nama perusahaan / instansi tempat bekerja',
        'F2E1' => 'Nama atasan langsung di tempat bekerja',
        'F2E2' => 'Nomor telepon atasan di tempat bekerja',
        'F2E3' => 'Alamat email atasan di tempat bekerja',
        'F2F' => 'Alamat lengkap perusahaan / instansi tempat bekerja',
        'F2G' => 'Posisi / jabatan alumni di tempat bekerja',
        'F2H' => 'Skala perusahaan / instansi (Lokal, Nasional, Multinasional)',
        'F5A1' => 'Provinsi tempat alumni bekerja',
        'F5A2' => 'Kabupaten / kota tempat alumni bekerja',
        'F510' => 'Lokasi tempat alumni bekerja (dalam / luar negeri)',
        'F5B' => 'Nama perusahaan / kantor tempat alumni bekerja (versi survei Dikti)',
        'F5C' => 'Posisi / jabatan bila alumni berwiraswasta',
        'F5D' => 'Tingkat tempat kerja alumni (Lokal / Nasional / Multinasional)',
        'F11' => 'Jenis perusahaan / instansi / institusi tempat bekerja',
        'F505' => 'Rata-rata pendapatan / gaji per bulan (take home pay)',
        'BIO_BIDANG_DIVISI' => 'Bidang pekerjaan / divisi / sektor industri',
        'BIO_INST_BENTUK' => 'Bentuk lembaga / perusahaan tempat bekerja',
        'BIO_INST_LOKASI' => 'Wilayah penempatan kerja',
        'BIO_INST_NEGARA' => 'Negara tempat alumni bekerja',
        'BIO_INST_KODEPOS' => 'Kode pos kantor / lokasi usaha',
        'BIO_PEND_TINGKAT' => 'Jenjang pendidikan studi lanjut (S2, S3, Profesi)',
        'BIO_PEND_KAMPUS' => 'Nama perguruan tinggi studi lanjut',
        'BIO_PEND_PRODI' => 'Program studi pada jenjang studi lanjut',
    ];

    /**
     * Daftar kode pertanyaan kuesioner standar Dikti yang menjadi sumber data grafik analitik
     * dan indikator IKU pada `TracerAnalyticsService`, beserta penjelasan artinya.
     *
     * @var array<string, string>
     */
    public const ANALYTICS_CODE_DESCRIPTIONS = [
        'F3' => 'Waktu mulai mencari pekerjaan (sebelum/sesudah lulus dan jumlah bulan)',
        'F4' => 'Cara / saluran yang digunakan alumni untuk mencari pekerjaan',
        'F6' => 'Jumlah perusahaan / instansi yang dilamar alumni',
        'F7' => 'Jumlah perusahaan / instansi yang merespons lamaran alumni',
        'F7A' => 'Jumlah perusahaan / instansi yang mengundang wawancara kerja',
        'F8' => 'Status / kategori pekerjaan alumni saat ini (Bekerja, Wiraswasta, Studi Lanjut, Mencari Kerja, dll.)',
        'F10' => 'Keaktifan mencari pekerjaan dalam 4 minggu terakhir (bagi yang belum bekerja)',
        'F12' => 'Sumber biaya utama selama kuliah',
        'F14' => 'Tingkat keeratan hubungan antara bidang studi dengan pekerjaan saat ini',
        'F15' => 'Tingkat pendidikan yang paling tepat / sesuai untuk pekerjaan saat ini',
        'F16' => 'Alasan mengambil pekerjaan yang tidak sesuai dengan bidang studi (jika tidak selaras)',
        'F502' => 'Masa tunggu mendapatkan pekerjaan pertama (dalam bulan)',
        'F504' => 'Waktu memperoleh pekerjaan pertama dibandingkan tanggal kelulusan',
        'F506' => 'Lama masa tunggu pekerjaan sebelum/sesudah lulus (varian Dikti)',
        'F18B' => 'Program studi pada pendidikan lanjut (kode Dikti)',
        'F18C' => 'Sumber biaya studi lanjut (kode Dikti)',
        'F18D' => 'Tanggal mulai studi lanjut (kode Dikti)',
        'F21' => 'Penekanan metode pembelajaran: Perkuliahan',
        'F22' => 'Penekanan metode pembelajaran: Demonstrasi',
        'F23' => 'Penekanan metode pembelajaran: Partisipasi dalam proyek riset',
        'F24' => 'Penekanan metode pembelajaran: Magang',
        'F25' => 'Penekanan metode pembelajaran: Praktikum',
        'F26' => 'Penekanan metode pembelajaran: Kerja lapangan',
        'F27' => 'Penekanan metode pembelajaran: Diskusi',
        'F17A1' => 'Kompetensi lulusan saat lulus: Etika',
        'F17B1' => 'Kontribusi perguruan tinggi pada kompetensi: Etika',
        'F17A2' => 'Kompetensi lulusan saat lulus: Keahlian berdasarkan bidang ilmu',
        'F17B2' => 'Kontribusi perguruan tinggi pada kompetensi: Keahlian berdasarkan bidang ilmu',
        'F17A3' => 'Kompetensi lulusan saat lulus: Bahasa Inggris',
        'F17B3' => 'Kontribusi perguruan tinggi pada kompetensi: Bahasa Inggris',
        'F17A4' => 'Kompetensi lulusan saat lulus: Penggunaan teknologi informasi',
        'F17B4' => 'Kontribusi perguruan tinggi pada kompetensi: Penggunaan teknologi informasi',
        'F17A5' => 'Kompetensi lulusan saat lulus: Komunikasi',
        'F17B5' => 'Kontribusi perguruan tinggi pada kompetensi: Komunikasi',
        'F17A6' => 'Kompetensi lulusan saat lulus: Kerja sama tim',
        'F17B6' => 'Kontribusi perguruan tinggi pada kompetensi: Kerja sama tim',
        'F17A7' => 'Kompetensi lulusan saat lulus: Pengembangan diri',
        'F17B7' => 'Kontribusi perguruan tinggi pada kompetensi: Pengembangan diri',
    ];

    /**
     * Daftar kode pertanyaan kanonik untuk kuesioner Evaluasi Pengguna Lulusan (Atasan)
     * yang terhubung ke master perusahaan dan analitik penilaian atasan.
     *
     * @var array<string, string>
     */
    public const EVALUATION_CODE_DESCRIPTIONS = [
        'EVA_TINGKAT_KESIAPAN_KERJA' => 'Penilaian atasan terhadap tingkat kesiapan alumni dalam bekerja',
        'EVA_INTEGRITAS' => 'Penilaian atasan terhadap integritas (etika dan moral) alumni',
        'EVA_KEAHLIAN_ILMU' => 'Penilaian atasan terhadap keahlian berdasarkan bidang ilmu',
        'EVA_KOMUNIKASI' => 'Penilaian atasan terhadap kemampuan komunikasi alumni',
        'EVA_KERJASAMA_TIM' => 'Penilaian atasan terhadap kemampuan kerja sama tim alumni',
        'EVA_PENGEMBANGAN_DIRI' => 'Penilaian atasan terhadap pengembangan diri alumni',
        'EVA_KREATIVITAS' => 'Penilaian atasan terhadap kreativitas alumni',
        'EVA_BAHASA_ASING' => 'Penilaian atasan terhadap kemampuan bahasa asing alumni',
        'EVA_PENGGUNAAN_TEKNOLOGI' => 'Penilaian atasan terhadap penggunaan teknologi modern',
        'EVA_KEMAMPUAN_MANAJERIAL' => 'Penilaian atasan terhadap kemampuan manajerial alumni',
        'EVA_KEMAMPUAN_ANALISIS' => 'Penilaian atasan terhadap kemampuan analisis alumni',
        'EVA_MENULIS_LAPORAN' => 'Penilaian atasan terhadap kemampuan menulis laporan',
        'EVA_INOVASI_KREATIVITAS' => 'Penilaian atasan terhadap inovasi dan kreativitas alumni',
        'EVA_KEPEMIMPINAN' => 'Penilaian atasan terhadap kepemimpinan dan pengambilan keputusan',
        'EVA_BENTUK_PERUSAHAAN' => 'Karakteristik organisasi: bentuk perusahaan / institusi',
        'EVA_SKALA_PERUSAHAAN' => 'Karakteristik organisasi: skala perusahaan / organisasi',
        'EVA_JUMLAH_PEGAWAI' => 'Karakteristik organisasi: jumlah pegawai keseluruhan',
        'EVA_JUMLAH_ALUMNI_UKDW' => 'Karakteristik organisasi: jumlah alumni UKDW yang bekerja di perusahaan',
        'EVA_STANDAR_GAJI_PERTAMA' => 'Karakteristik organisasi: standar gaji pertama lulusan baru',
    ];

    /**
     * Memeriksa apakah suatu kode pertanyaan termasuk kode kanonik yang dilindungi.
     *
     * @param  string|null  $code  Kode pertanyaan yang akan diperiksa.
     * @return bool True jika kode termasuk kode kanonik (profil, analitik, atau evaluasi atasan).
     */
    public static function isCanonicalCode(?string $code): bool
    {
        // Normalisasi kode ke huruf besar tanpa spasi; kembalikan false jika kosong.
        $normalized = strtoupper(trim((string) $code));
        if ($normalized === '') {
            return false;
        }

        // Periksa apakah kode terdaftar di salah satu registri kanonik (Profil, Analitik, atau Evaluasi Atasan).
        return isset(self::PROFILE_CODE_DESCRIPTIONS[$normalized])
            || isset(self::ANALYTICS_CODE_DESCRIPTIONS[$normalized])
            || isset(self::EVALUATION_CODE_DESCRIPTIONS[$normalized]);
    }

    /**
     * Mengambil deskripsi arti dari suatu kode pertanyaan kanonik.
     *
     * @param  string|null  $code  Kode pertanyaan.
     * @return string|null Deskripsi singkat arti kode, atau null jika bukan kode kanonik.
     */
    public static function describe(?string $code): ?string
    {
        $normalized = strtoupper(trim((string) $code));

        // Cari arti kode dari registri Profil -> Analitik -> Evaluasi Atasan secara berurutan.
        return self::PROFILE_CODE_DESCRIPTIONS[$normalized]
            ?? self::ANALYTICS_CODE_DESCRIPTIONS[$normalized]
            ?? self::EVALUATION_CODE_DESCRIPTIONS[$normalized]
            ?? null;
    }
}
