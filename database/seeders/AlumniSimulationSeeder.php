<?php

namespace Database\Seeders;

use App\Models\Atasan;
use App\Models\Biodata;
use App\Models\DataAkademik;
use App\Models\Kabupaten;
use App\Models\Kuesioner;
use App\Models\KuesionerJawaban;
use App\Models\KuesionerPertanyaan;
use App\Models\KuesionerSection;
use App\Models\Perusahaan;
use App\Models\Prodi;
use App\Models\Propinsi;
use App\Models\User;
use App\Models\Yudisium;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder Simulasi Alumni Tracer Study Kanonik Tahun 2026.
 *
 * Tujuan:
 * Menyiapkan fixture satu kohort lintas seluruh program studi S1 dengan maksimal
 * 99 alumni lengkap dan distribusi data:
 * - 99 Orang: Lengkap 100% dengan lima kategori karier berbeda yang tersebar
 *   di seluruh program studi aktif:
 *     1. Bekerja di Perusahaan Swasta / BUMN (Dapat kerja sebelum lulus / F504 = Ya)
 *     2. Founder / Co-Founder (Dapat kerja sebelum lulus / F504 = Ya)
 *     3. Melanjutkan Pendidikan S2 (Studi Lanjut Pascasarjana & Beasiswa LPDP)
 *     4. Bekerja di Startup / Industri Kreatif / Multinasional (Dapat kerja setelah lulus / F504 = Tidak)
 *     5. Freelancer / Konsultan Mandiri (Dapat kerja setelah lulus / F504 = Tidak)
 * Joshua Andrean tetap disediakan terpisah sebagai akun uji pengisian mandiri
 * dengan profil dan jawaban kosong.
 *
 * Seluruh fixture alumni memiliki catatan kelulusan Yudisium dengan status_lulus = 'Lulus'
 * serta tahun_akademik_lulus yang sinkron persis dengan tahun_lulus.
 */
class AlumniSimulationSeeder extends Seeder
{
    /**
     * Daftar NIM alumni yang sengaja tidak mengisi kuesioner agar sebaran response rate analitik
     * merepresentasikan seluruh rentang capaian target:
     * - Hijau: >= 50% (Baik)
     * - Kuning: 30% - < 50% (Perlu Ditingkatkan)
     * - Merah: < 30% (Perlu Perhatian)
     * - Abu-abu: Belum Mengisi (ditampilkan pada segmen kiri grafik stacked bar)
     *
     * @var array<int, string>
     */
    public const UNANSWERED_NIMS = [
        // Desain Produk (22) -> 3 terisi dari 12 (25.0% - Merah)
        '22220004', '22220005', '22220006', '22220007', '22220008',
        '22220010', '22220011', '22220012', '22220013',

        // Studi Humanitas (82) -> 2 terisi dari 12 (16.7% - Merah)
        '82220003', '82220004', '82220005', '82220006', '82220007', '82220008',
        '82220010', '82220011', '82220012', '82220013',

        // Informatika (71) -> 6 terisi dari 14 (42.9% - Kuning)
        '71220007', '71220008', '71220009',
        '71220010', '71220011', '71220012', '71220013',
        '71220101',

        // Sistem Informasi (72) -> 8 terisi dari 22 (36.4% - Kuning)
        '72220003', '72220007', '72220008', '72220009',
        '72220010', '72220011', '72220012', '72220013',
        '72220099', '72220521', '72220552', '72220582',
        '72220601', '72230656',

        // Arsitektur (21) -> 11 terisi dari 12 (91.7% - Hijau)
        '21220013',

        // Manajemen (11) -> 11 terisi dari 14 (78.6% - Hijau)
        '11220009', '11220013', '11220101',

        // Kedokteran (61) -> 10 terisi dari 13 (76.9% - Hijau)
        '61220008', '61220013', '61220014',

        // Biologi (41) -> 9 terisi dari 12 (75.0% - Hijau)
        '41220008', '41220012', '41220013',

        // Pendidikan Bahasa Inggris (81) -> 9 terisi dari 13 (69.2% - Hijau)
        '81220008', '81220012', '81220013', '81220014',

        // Filsafat Keilahian (31) -> 8 terisi dari 12 (66.7% - Hijau)
        '31220008', '31220011', '31220012', '31220013',

        // Teknologi Pangan (42) -> 7 terisi dari 12 (58.3% - Hijau)
        '42220007', '42220008', '42220011', '42220012', '42220013',
    ];

    /**
     * Jalankan database seeds simulasi alumni.
     */
    public function run(): void
    {
        // 1. Ambil seluruh Program Studi S1 agar fixture mewakili data lintas prodi.
        $prodis = Prodi::query()
            ->where('jenjang', 'S1')
            ->orderBy('kode_prodi')
            ->get()
            ->keyBy('kode_prodi');
        if ($prodis->isEmpty()) {
            $this->command->error('Master Prodi belum di-seed!');

            return;
        }

        // 2. Siapkan data referensi wilayah & instansi
        $propinsiDiy = Propinsi::where('kode_provinsi', '34')->orWhere('nama_provinsi', 'LIKE', '%Yogyakarta%')->first();
        $kabSleman = Kabupaten::where('kode_kabupaten', '34.04')->orWhere('nama_kabupaten', 'LIKE', '%Sleman%')->first();
        $kabKotaYogya = Kabupaten::where('kode_kabupaten', '34.71')->orWhere('nama_kabupaten', 'LIKE', '%Yogyakarta%')->first();

        $propinsiJkt = Propinsi::where('kode_provinsi', '31')->orWhere('nama_provinsi', 'LIKE', '%Jakarta%')->first();
        $kabJaksel = Kabupaten::where('kode_kabupaten', '31.74')->orWhere('nama_kabupaten', 'LIKE', '%Jakarta Selatan%')->first();
        $kabJakpus = Kabupaten::where('kode_kabupaten', '31.71')->orWhere('nama_kabupaten', 'LIKE', '%Jakarta Pusat%')->first();

        $perusahaans = Perusahaan::all();

        // 3. Matriks target kelulusan sinkron untuk satu kohort S1 tahun 2026.
        // Format: [angkatan_masuk, tahun_akademik_lulus, tahun_lulus]
        $targetKelulusanList = [
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 0: Selesai (Kategori 1: Swasta/BUMN)
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 1: Selesai (Kategori 2: Wiraswasta)
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 2: Selesai (Kategori 3: Studi Lanjut S2)
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 3: Selesai (Kategori 4: Startup/Industri Kreatif)
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 4: Selesai (Kategori 5: Freelancer)
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 5: Siklus kedua kategori karyawan
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 6: Siklus kedua kategori founder
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 7: Siklus kedua studi lanjut
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 8: Siklus kedua kategori karyawan
            ['angkatan' => '2022', 'semester' => 'Genap 2025/2026', 'tahun' => 2026], // Index 9: Siklus kedua freelancer
        ];

        // 4. Bank 120 Nama Mahasiswa Riil Unik Tanpa Duplikasi Lintas Seluruh 12 Prodi UKDW
        $bankNamaPerProdi = [
            // FTI - Informatika (71)
            '71' => [
                0 => ['nama' => 'Benedictus Daniel Setiawan', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                1 => ['nama' => 'Clara Anjelita Kusumadewi', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                2 => ['nama' => 'Christian Aditya Pratama', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                3 => ['nama' => 'Theresia Cindy Paramitha', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                4 => ['nama' => 'Jonathan Edward Wibowo', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                5 => ['nama' => 'Gabriella Maria Santoso', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                6 => ['nama' => 'Timothy Kevin Kurniawan', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                7 => ['nama' => 'Angelina Fiona Putri', 'jk' => 'Perempuan', 'agama' => 'Islam'],
                8 => ['nama' => 'Samuel Evan Prasetya', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                9 => ['nama' => 'Jessica Laurencia Tan', 'jk' => 'Perempuan', 'agama' => 'Buddha'],
            ],
            // FTI - Sistem Informasi (72)
            '72' => [
                0 => ['nama' => 'David Alexander Haryanto', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                1 => ['nama' => 'Jovan Yulianto', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                2 => ['nama' => 'Michael Steven Nugroho', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                3 => ['nama' => 'Nathania Grace Gunawan', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                4 => ['nama' => 'Andreas Timothy Wijaya', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                5 => ['nama' => 'Felicia Michelle Chandra', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                6 => ['nama' => 'Reynaldi Bagus Prakoso', 'jk' => 'Laki-laki', 'agama' => 'Islam'],
                7 => ['nama' => 'Patricia Clarissa Dewanti', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                8 => ['nama' => 'Vincentius Bagas Baskoro', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                9 => ['nama' => 'Vanessa Stephanie Hartono', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
            ],
            // FB - Manajemen (11)
            '11' => [
                0 => ['nama' => 'Adrian Pratama Yudha', 'jk' => 'Laki-laki', 'agama' => 'Islam'],
                1 => ['nama' => 'Beatrice Natasha Widjaja', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                2 => ['nama' => 'Calvin Christopher Susanto', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                3 => ['nama' => 'Danielle Felicia Surya', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                4 => ['nama' => 'Edward Jonathan Halim', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                5 => ['nama' => 'Fiona Clarissa Salim', 'jk' => 'Perempuan', 'agama' => 'Buddha'],
                6 => ['nama' => 'Gilbert Natanael Tedja', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                7 => ['nama' => 'Helena Patricia Winata', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                8 => ['nama' => 'Ivan Sebastian Wardhana', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                9 => ['nama' => 'Jennifer Olivia Gunawan', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
            ],
            // FB - Akuntansi (12)
            '12' => [
                0 => ['nama' => 'Kenneth Alexander Hartanto', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                1 => ['nama' => 'Laurencia Cindy Kusuma', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                2 => ['nama' => 'Matthew Nicholas Tanudjaya', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                3 => ['nama' => 'Nicole Valerie Pangestu', 'jk' => 'Perempuan', 'agama' => 'Buddha'],
                4 => ['nama' => 'Oliver Gabriel Sugiarto', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                5 => ['nama' => 'Pamela Aurelia Santoso', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                6 => ['nama' => 'Quincy Brian Wijaya', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                7 => ['nama' => 'Rebecca Devina Chandra', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                8 => ['nama' => 'Stefanus Reynard Salim', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                9 => ['nama' => 'Tiffany Amanda Kristianto', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
            ],
            // FAD - Arsitektur (21)
            '21' => [
                0 => ['nama' => 'Albertus Rio Pramono', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                1 => ['nama' => 'Bianca Michelle Nugraha', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                2 => ['nama' => 'Christopher Evan Saputra', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                3 => ['nama' => 'Deborah Astrid Soetanto', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                4 => ['nama' => 'Emmanuel Kevin Surya', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                5 => ['nama' => 'Florentina Citra Lestari', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                6 => ['nama' => 'Geraldus Dimas Wicaksono', 'jk' => 'Laki-laki', 'agama' => 'Islam'],
                7 => ['nama' => 'Hannah Kimberly Anggoro', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                8 => ['nama' => 'Ignatius Bayu Rahardjo', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                9 => ['nama' => 'Janice Michelle Wibisono', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
            ],
            // FAD - Desain Produk (22)
            '22' => [
                0 => ['nama' => 'Julian Bagus Adiputra', 'jk' => 'Laki-laki', 'agama' => 'Islam'],
                1 => ['nama' => 'Karen Stephanie Tandiono', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                2 => ['nama' => 'Leonardus Rio Setiadi', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                3 => ['nama' => 'Michelle Andrea Prabowo', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                4 => ['nama' => 'Nathanael Dennis Suwandi', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                5 => ['nama' => 'Olivia Nathania Gunardi', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                6 => ['nama' => 'Philipus Kevin Hermawan', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                7 => ['nama' => 'Queeny Felita Sasongko', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                8 => ['nama' => 'Raymond Christian Kusumo', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                9 => ['nama' => 'Sherly Vania Anggraeni', 'jk' => 'Perempuan', 'agama' => 'Islam'],
            ],
            // Biotek - Biologi (41)
            '41' => [
                0 => ['nama' => 'Antonius Bagas Prakoso', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                1 => ['nama' => 'Brigitta Ayu Maharani', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                2 => ['nama' => 'Cornelius Arya Danendra', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                3 => ['nama' => 'Dominique Vania Pradita', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                4 => ['nama' => 'Fabianus Ryan Hendrawan', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                5 => ['nama' => 'Gabriella Sekar Kinanthi', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                6 => ['nama' => 'Hendricus Galih Permana', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                7 => ['nama' => 'Irene Larasati Wulandari', 'jk' => 'Perempuan', 'agama' => 'Islam'],
                8 => ['nama' => 'Justinus Ilham Cahyono', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                9 => ['nama' => 'Karolina Dwi Rahmawati', 'jk' => 'Perempuan', 'agama' => 'Islam'],
            ],
            // Biotek - Teknologi Pangan (42)
            '42' => [
                0 => ['nama' => 'Lambertus Agung Wicaksono', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                1 => ['nama' => 'Marcella Prameswari Dewi', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                2 => ['nama' => 'Nicolaus Yudha Pratama', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                3 => ['nama' => 'Odilia Citra Puspitasari', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                4 => ['nama' => 'Paulus Rian Kurniasandi', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                5 => ['nama' => 'Regina Shafa Azzahra', 'jk' => 'Perempuan', 'agama' => 'Islam'],
                6 => ['nama' => 'Stefanus Dimas Anggoro', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                7 => ['nama' => 'Theodora Nindya Kirana', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                8 => ['nama' => 'Urbanus Rio Pambudi', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                9 => ['nama' => 'Veronica Salsabila Putri', 'jk' => 'Perempuan', 'agama' => 'Islam'],
            ],
            // Kedokteran (61)
            '61' => [
                0 => ['nama' => 'Alexander William Hartono', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                1 => ['nama' => 'Belinda Christine Wijaya', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                2 => ['nama' => 'Christian Jeremy Tedjokusumo', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                3 => ['nama' => 'Dian Natalia Soedirgo', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                4 => ['nama' => 'Eric Fernando Santoso', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                5 => ['nama' => 'Felisitas Maya Sukamto', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                6 => ['nama' => 'Gregory Hans Tanuwidjaja', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                7 => ['nama' => 'Hilda Carissa Suhanda', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                8 => ['nama' => 'Ivan Darryl Kusumah', 'jk' => 'Laki-laki', 'agama' => 'Buddha'],
                9 => ['nama' => 'Jovita Evelyn Susilo', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
            ],
            // Theologi - Filsafat Keilahian (31)
            '31' => [
                0 => ['nama' => 'Abraham Yehezkiel Nababan', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                1 => ['nama' => 'Abigail Damaris Situmorang', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                2 => ['nama' => 'Benyamin Kornelius Simanjuntak', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                3 => ['nama' => 'Deborah Ruth Hutabarat', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                4 => ['nama' => 'Ezra Nathanael Pasaribu', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                5 => ['nama' => 'Filadelfia Ester Manurung', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                6 => ['nama' => 'Gideon Samuel Marpaung', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                7 => ['nama' => 'Hanna Maria Silalahi', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                8 => ['nama' => 'Immanuel Yohanes Nainggolan', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                9 => ['nama' => 'Junita Kristina Siregar', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
            ],
            // FKH - Pendidikan Bahasa Inggris (81)
            '81' => [
                0 => ['nama' => 'Anthony Kevin Widiantoro', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                1 => ['nama' => 'Brenda Callista Wardhani', 'jk' => 'Perempuan', 'agama' => 'Islam'],
                2 => ['nama' => 'Clifford Bryan Soeharto', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                3 => ['nama' => 'Daphne Maureen Susanto', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
                4 => ['nama' => 'Edwin Richard Natasasmita', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                5 => ['nama' => 'Fiona Clarice Handayani', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                6 => ['nama' => 'Glenn Patrick Wiryawan', 'jk' => 'Laki-laki', 'agama' => 'Kristen Protestan'],
                7 => ['nama' => 'Hazel Audrey Permatasari', 'jk' => 'Perempuan', 'agama' => 'Islam'],
                8 => ['nama' => 'Ian Gregory Sudarmono', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                9 => ['nama' => 'Jessica Audrey Wibowo', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
            ],
            // FKH - Studi Humanitas (82)
            '82' => [
                0 => ['nama' => 'Aloysius Raditya Dananjaya', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                1 => ['nama' => 'Bernadette Sekar Ayu', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                2 => ['nama' => 'Claudius Bima Senopati', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                3 => ['nama' => 'Dorothea Sekar Langit', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                4 => ['nama' => 'Eusebius Bagas Priyambodo', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                5 => ['nama' => 'Francisca Ratna Juwita', 'jk' => 'Perempuan', 'agama' => 'Katolik'],
                6 => ['nama' => 'Gregorius Bayu Samudra', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                7 => ['nama' => 'Helena Putri Kinasih', 'jk' => 'Perempuan', 'agama' => 'Islam'],
                8 => ['nama' => 'Irenaeus Wisnu Wardana', 'jk' => 'Laki-laki', 'agama' => 'Katolik'],
                9 => ['nama' => 'Jacinda Tiara Kusuma', 'jk' => 'Perempuan', 'agama' => 'Kristen Protestan'],
            ],
        ];

        // 5. Bank Judul Tugas Akhir / Skripsi Representatif per Program Studi
        $bankJudulTA = [
            '71' => 'Rancang Bangun Sistem Klasifikasi Citra Medis Berbasis Convolutional Neural Network',
            '72' => 'Analisis dan Perancangan Sistem Informasi Enterprise Resource Planning Terintegrasi',
            '11' => 'Pengaruh Digital Marketing dan Brand Trust terhadap Keputusan Pembelian Konsumen Generasi Z',
            '12' => 'Analisis Pengaruh Fraud Triangle dan Whistleblowing System terhadap Pencegahan Kecurangan Finansial',
            '21' => 'Perancangan Kawasan Pusat Kebudayaan Tropis Berkelanjutan dengan Konsep Biophilic Design',
            '22' => 'Desain Alat Bantu Fisioterapi Portabel Ramah Disabilitas Berbasis Ergonomi Produk',
            '41' => 'Uji Aktivitas Antibakteri Ekstrak Daun Kelor terhadap Pertumbuhan Bakteri Patogen Pangan',
            '42' => 'Karakterisasi Fisikokimia dan Sensoris Produk Fermentasi Tepung Mocaf Fortifikasi Serat Alami',
            '61' => 'Hubungan Pola Tidur dan Tingkat Stres terhadap Indeks Prestasi Akademik Mahasiswa Kedokteran',
            '31' => 'Konstruksi Teologi Persahabatan Kontekstual dalam Pelayanan Komunitas Lintas Agama di Era Post-Truth',
            '81' => 'The Effectiveness of Task-Based Language Teaching in Improving ESL Students Speaking Fluency',
            '82' => 'Representasi Identitas Sosio-Kultural Masyarakat Urban dalam Film Indonesia Kontemporer',
        ];

        // 6. Ambil master butir kuesioner universitas dan prodi dari Unified Survey Engine
        $univSection = KuesionerSection::where('target', 'univ')->first();
        $univQuestions = KuesionerPertanyaan::query()
            ->with('opsi')
            ->get()
            ->keyBy(fn ($q) => strtoupper((string) $q->kode_pertanyaan));
        $defaultHashedPassword = Hash::make('15082004');

        // Tiga prodi utama mendapat 9 alumni, sembilan prodi lainnya 8 alumni.
        // Totalnya 99; ditambah Joshua Andrean menjadi maksimal 100 lulusan.
        $alumniCountByProdi = $prodis
            ->keys()
            ->mapWithKeys(fn (string $kodeProdi): array => [
                $kodeProdi => in_array($kodeProdi, ['11', '71', '72'], true) ? 9 : 8,
            ])
            ->all();

        // Iterasi seluruh Program Studi dan satu kohort tahun 2026.
        foreach ($prodis as $kodeProdi => $prodi) {
            $kodeProdiStr = (string) $kodeProdi;
            // Butir pertanyaan spesifik prodi dari seluruh section aktif milik prodi ini
            $prodiSectionIds = KuesionerSection::where('target', 'prodi')
                ->where('kode_prodi', $prodi->kode_prodi)
                ->where('is_active', true)
                ->pluck('id');
            $prodiQuestions = $prodiSectionIds->isNotEmpty()
                ? KuesionerPertanyaan::where('is_active', true)
                    ->whereNotIn('tipe', ['header', 'section_header'])
                    ->whereHas('sections', fn ($sq) => $sq->whereIn('kuesioner_section.id', $prodiSectionIds))
                    ->with(['opsi', 'sections'])
                    ->get()
                : collect();

            // Ambil daftar nama khusus program studi ini
            $prodiNamaList = $bankNamaPerProdi[$kodeProdiStr] ?? $bankNamaPerProdi['71'];

            // Sebarkan alumni secara merata dengan batas total 99 lulusan.
            $alumniCount = $alumniCountByProdi[$kodeProdiStr] ?? 0;
            for ($i = 0; $i < $alumniCount; $i++) {
                $cfg = $targetKelulusanList[$i];
                $angkatan = $cfg['angkatan'];
                $duaDigitAngkatan = substr($angkatan, 2, 2);

                // NIM format standar 8 digit UKDW: [kode_prodi (2 digit)][angkatan (2 digit)][nomor_urut (4 digit)]
                $nomorUrut = str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);
                $nim = $kodeProdiStr.$duaDigitAngkatan.$nomorUrut;

                // Khusus Sistem Informasi (72): Jangan bentrok dengan akun pengujian Joshua Andrean (72220001)
                if ($kodeProdiStr === '72' && $nim === '72220001') {
                    $nim = '72220099';
                }

                $alumniBio = $prodiNamaList[$i] ?? ['nama' => 'Alumni '.$kodeProdiStr.' '.$i, 'jk' => 'Laki-laki'];
                $nama = $alumniBio['nama'];
                $isLaki = ($alumniBio['jk'] === 'Laki-laki');
                $birthYear = (int) $angkatan - 18 - ($i % 2);
                $birthMonth = str_pad((string) ((((int) $kodeProdiStr + $i) % 12) + 1), 2, '0', STR_PAD_LEFT);
                $birthDay = str_pad((string) (((((int) $kodeProdiStr * 3) + ($i * 5)) % 27) + 1), 2, '0', STR_PAD_LEFT);
                $birthDate = "{$birthYear}-{$birthMonth}-{$birthDay}";

                $personalEmail = strtolower(str_replace(' ', '', explode(' ', $nama)[0])).$kodeProdiStr.($i + 1).'@gmail.com';

                // A. Buat / Perbarui Akun User Alumni
                $user = User::updateOrCreate(
                    ['username' => $nim],
                    [
                        'name' => $nama,
                        'email' => $personalEmail,
                        'password' => $defaultHashedPassword,
                        'role' => 'alumni',
                        'kode_prodi' => $prodi->kode_prodi,
                        'must_change_password' => true,
                    ]
                );

                // B. Buat Data Induk Akademik Mahasiswa (Single Source of Truth)
                $ipk = round(3.40 + (($i * 6) % 55) / 100, 2);
                $totalSks = ($kodeProdiStr === '61') ? 160 : 144;
                $dataAkademik = DataAkademik::updateOrCreate(
                    ['nim' => $nim],
                    [
                        'nama' => $nama,
                        'email_pribadi' => $personalEmail,
                        'kode_prodi' => $prodi->kode_prodi,
                        'angkatan_masuk' => (int) $angkatan,
                        'status_mahasiswa' => 'Lulus',
                        'tahun_akademik_lulus' => $cfg['semester'],
                        'tahun_lulus' => $cfg['tahun'],
                        'tanggal_lulus' => $cfg['tahun'].'-'.($i % 2 === 0 ? '02-15' : '08-20'),
                        'ip_kumulatif' => $ipk,
                        'total_sks' => $totalSks,
                        'total_angka_kualitas' => round($ipk * $totalSks, 2),
                        'tanggal_lahir' => $birthDate,
                        'jenis_kelamin' => $alumniBio['jk'],
                        'warga_negara' => 'WNI',
                    ]
                );

                // C. Buat Catatan Yudisium Kelulusan (Target Tracer Study Resmi)
                $judulTA = $bankJudulTA[$kodeProdi] ?? 'Analisis dan Implementasi Sistem Terintegrasi di Lingkungan Profesional';
                $yudisium = Yudisium::updateOrCreate(
                    ['nim' => $nim],
                    [
                        'judul_ta' => $judulTA,
                        'judul_ta_inggris' => 'Design and Analysis of Integrated System in Professional Environment',
                        'url_publikasi' => 'https://repository.ukdw.ac.id/handle/123456789/'.$nim,
                        'jenis_publikasi' => ($i % 2 === 0) ? 'Jurnal Nasional Terakreditasi' : 'Prosiding Seminar Internasional',
                        'status_publikasi' => 'Terbit',
                        'keterangan_hasil_yudisium' => ($ipk >= 3.75 ? 'Lulus dengan Pujian (Cumlaude)' : 'Sangat Memuaskan'),
                        'status_lulus' => 'Lulus', // WAJIB Lulus agar terdeteksi sebagai target tracer
                    ]
                );

                // E. Jika terdaftar dalam UNANSWERED_NIMS, buat profil dasar bersih tanpa karier/jawaban
                if (in_array($nim, self::UNANSWERED_NIMS, true)) {
                    $this->seedAlumniBelumMengisi(
                        $user,
                        $nim,
                        $nama,
                        $prodi,
                        $dataAkademik,
                        $yudisium,
                        $cfg
                    );

                    continue;
                }

                // F. Bangun profil biodata dan jawaban lengkap dengan variasi kategori karier
                //    (termasuk kategori Mencari Kerja pada indeks ke-6 agar indikator F10 terisi wajar).
                $cleanUsername = strtolower(str_replace(' ', '', explode(' ', $nama)[0])).$nim;
                $resolvedKategoriIdx = ($i === 6) ? 5 : ($i % 5);
                $this->seedAlumniLengkap(
                    $resolvedKategoriIdx,
                    $i,
                    $user,
                    $nim,
                    $nama,
                    $prodi,
                    $dataAkademik,
                    $yudisium,
                    $cfg,
                    $perusahaans,
                    $propinsiDiy,
                    $kabSleman,
                    $propinsiJkt,
                    $kabJaksel,
                    $cleanUsername,
                    $univQuestions,
                    $prodiQuestions
                );
            }
        }

        $this->normalizeLegacyProdiAnswers();
        $this->call(EvaluasiAtasanSimulationSeeder::class);
    }

    /**
     * Menormalkan jawaban prodi lama yang masih tersimpan sebagai angka.
     *
     * Data lama dipetakan ke opsi aktif berdasarkan posisi skala agar respons
     * tetap dipertahankan, tetapi penyimpanan runtime selalu memakai label dan
     * relasi opsi master yang dibaca oleh form serta analitik.
     */
    protected function normalizeLegacyProdiAnswers(): void
    {
        $answers = KuesionerJawaban::query()
            ->where('responden_type', 'alumni')
            ->whereHas('section', fn ($query) => $query->where('target', 'prodi'))
            ->with('pertanyaan.opsi')
            ->get();

        foreach ($answers as $answer) {
            $options = $answer->pertanyaan?->opsi?->sortBy('order')->values() ?? collect();
            if ($options->isEmpty()) {
                continue;
            }

            $option = $options->first(fn ($item): bool => mb_strtolower(trim((string) $item->label)) === mb_strtolower(trim((string) $answer->jawaban_teks)));
            if (! $option && is_numeric($answer->jawaban_teks)) {
                $index = max(0, min($options->count() - 1, (int) $answer->jawaban_teks - 1));
                $option = $options->get($index);
            }

            if (! $option) {
                continue;
            }

            $answer->update([
                'opsi_id' => $option->id,
                'kode_opsi' => $option->kode_opsi,
                'jawaban_teks' => $option->label,
                'jawaban_json' => in_array($answer->pertanyaan?->tipe, ['multiple_choice', 'checkbox'], true)
                    ? [$option->label]
                    : $answer->jawaban_json,
            ]);
        }
    }

    /**
     * Seeder untuk Alumni Lengkap 100% (Status Selesai)
     * Mengimplementasikan 5 Kategori Berbeda:
     * - Kategori 1 (Index 0): Bekerja Swasta / BUMN (Bekerja sebelum lulus / F504 Ya)
     * - Kategori 2 (Index 1): Founder / Co-Founder
     * - Kategori 3 (Index 2): Melanjutkan Pendidikan S2 (Studi Lanjut)
     * - Kategori 4 (Index 3): Bekerja Startup / Multinasional (Mencari setelah lulus / F504 Tidak)
     * - Kategori 5 (Index 4): Freelancer / Konsultan Mandiri (Mencari setelah lulus / F504 Tidak)
     */
    protected function seedAlumniLengkap(
        int $kategoriIdx,
        int $seedIndex,
        User $user,
        string $nim,
        string $nama,
        Prodi $prodi,
        DataAkademik $dataAkademik,
        Yudisium $yudisium,
        array $cfg,
        $perusahaans,
        $propinsiDiy,
        $kabSleman,
        $propinsiJkt,
        $kabJaksel,
        string $cleanUsername,
        $univQuestions,
        $prodiQuestions
    ): void {
        // Data Perusahaan & Atasan Berdasarkan Kategori
        $nimDigits = substr(preg_replace('/\D/', '', $nim).'00000000', 0, 8);
        $personalEmail = strtolower(str_replace(' ', '', explode(' ', $nama)[0])).$prodi->kode_prodi.($seedIndex + 1).'@gmail.com';
        $nomorTelepon = '0812'.$nimDigits;
        $alamatSaatIni = 'Jl. Solo Km. '.(($seedIndex % 6) + 4).' No. '.($seedIndex * 7 + 10).', Caturtunggal';
        $perusahaanId = null;
        $atasanId = null;
        $kategoriPekerjaan = 'Pekerja';
        $posisiJabatan = null;
        $posisiWiraswasta = null;
        $pendidikanTingkat = null;
        $perguruanTinggi = null;
        $pendidikanProdi = null;
        $gaji = null;
        if ($kategoriIdx === 0) {
            // Kategori 1: Bekerja Swasta / BUMN
            $kategoriPekerjaan = 'Pekerja';
            $posisiJabatan = ($prodi->kode_prodi === '71' || $prodi->kode_prodi === '72') ? 'Software Engineer' :
                (($prodi->kode_prodi === '11' || $prodi->kode_prodi === '12') ? 'Senior Financial Analyst' :
                (($prodi->kode_prodi === '21') ? 'Junior Architect' : 'Professional Specialist'));
            $gaji = 9500000;

            $perusahaan = Perusahaan::firstOrCreate(
                ['nama_perusahaan' => 'PT Bank Mandiri (Persero) Tbk'],
                [
                    'kode_provinsi' => $propinsiJkt?->kode_provinsi,
                    'kode_kabupaten' => $kabJaksel?->kode_kabupaten,
                    'alamat' => 'Jl. Gatot Subroto Kav. 36-38, Senayan',
                    'sektor' => 'Perbankan & Keuangan',
                    'skala' => 'Nasional',
                    'jenis_perusahaan' => 'BUMN/BUMD',
                    'jenis_lokasi' => 'Dalam Negeri',
                    'kode_negara' => 'ID',
                    'status_verifikasi' => 'Terverifikasi',
                ]
            );
            $perusahaanId = $perusahaan->id;

            $atasan = Atasan::updateOrCreate(
                ['email' => 'atasan.mandiri.'.$nim.'@mandiri.co.id'],
                [
                    'perusahaan_id' => $perusahaanId,
                    'nama' => 'Hartono Kusumo, S.E., MBA.',
                    'telepon' => '0811'.$nimDigits,
                ]
            );
            $atasanId = $atasan->id;
        } elseif ($kategoriIdx === 1) {
            // Kategori 2: Wiraswasta / Founder
            $kategoriPekerjaan = 'Wiraswasta';
            $posisiWiraswasta = 'Founder / Owner';
            $posisiJabatan = null;
            $gaji = 15000000;

            $perusahaan = Perusahaan::firstOrCreate(
                ['nama_perusahaan' => 'CV Alumni Inovasi Mandiri'],
                [
                    'kode_provinsi' => $propinsiDiy?->kode_provinsi,
                    'kode_kabupaten' => $kabSleman?->kode_kabupaten,
                    'alamat' => 'Jl. Kaliurang Km. 5, Pogung Kidul',
                    'sektor' => 'Industri Kreatif & Digital Agency',
                    'skala' => 'Nasional',
                    'jenis_perusahaan' => 'Wiraswasta/perusahaan sendiri',
                    'jenis_lokasi' => 'Dalam Negeri',
                    'kode_negara' => 'ID',
                    'status_verifikasi' => 'Terverifikasi',
                ]
            );
            $perusahaanId = $perusahaan->id;

            $atasan = Atasan::updateOrCreate(
                ['email' => 'partner.inovasi.'.$nim.'@inovasimandiri.id'],
                [
                    'perusahaan_id' => $perusahaanId,
                    'nama' => 'Rendra Pratama, S.Kom. (Co-Founder)',
                    'telepon' => '0811'.$nimDigits,
                ]
            );
            $atasanId = $atasan->id;
        } elseif ($kategoriIdx === 2) {
            // Kategori 3: Melanjutkan Pendidikan S2 (murni studi lanjut tanpa perusahaan/atasan/gaji kerja)
            $kategoriPekerjaan = 'Melanjutkan Pendidikan';
            $pendidikanTingkat = 'S2';
            $perguruanTinggi = 'Universitas Gadjah Mada';
            $pendidikanProdi = 'Magister '.$prodi->nama_prodi;
            $posisiJabatan = null;
            $posisiWiraswasta = null;
            $gaji = null;
        } elseif ($kategoriIdx === 3) {
            // Kategori 4: Bekerja di Startup / Tech Multinasional (F504 = Tidak)
            $kategoriPekerjaan = 'Pekerja';
            $posisiJabatan = ($prodi->kode_prodi === '71' || $prodi->kode_prodi === '72') ? 'Product Data Analyst' : 'Business Development Specialist';
            $gaji = 11000000;

            $perusahaan = Perusahaan::firstOrCreate(
                ['nama_perusahaan' => 'PT GoTo Gojek Tokopedia Tbk'],
                [
                    'kode_provinsi' => $propinsiJkt?->kode_provinsi,
                    'kode_kabupaten' => $kabJaksel?->kode_kabupaten,
                    'alamat' => 'Pasaraya Blok M Gedung B Lt. 6, Kebayoran Baru',
                    'sektor' => 'Teknologi Informasi & E-Commerce',
                    'skala' => 'Internasional',
                    'jenis_perusahaan' => 'Perusahaan swasta',
                    'jenis_lokasi' => 'Dalam Negeri',
                    'kode_negara' => 'ID',
                    'status_verifikasi' => 'Terverifikasi',
                ]
            );
            $perusahaanId = $perusahaan->id;

            $atasan = Atasan::updateOrCreate(
                ['email' => 'lead.goto.'.$nim.'@gotocompany.com'],
                [
                    'perusahaan_id' => $perusahaanId,
                    'nama' => 'Maya Indrawati, S.T., M.Kom. (Engineering Manager)',
                    'telepon' => '0811'.$nimDigits,
                ]
            );
            $atasanId = $atasan->id;
        } elseif ($kategoriIdx === 5) {
            // Kategori 6: Sedang Mencari Pekerjaan (belum memiliki perusahaan/atasan/gaji)
            $kategoriPekerjaan = 'Mencari Kerja';
            $posisiJabatan = null;
            $posisiWiraswasta = null;
            $gaji = null;
        } else {
            // Kategori 5: Freelancer / Konsultan Mandiri (F504 = Tidak)
            $kategoriPekerjaan = 'Wiraswasta';
            $posisiWiraswasta = 'Freelancer / Konsultan Mandiri';
            $posisiJabatan = null;
            $gaji = 7000000;

            $perusahaan = Perusahaan::firstOrCreate(
                ['nama_perusahaan' => 'Studio Mandiri Alumni'],
                [
                    'kode_provinsi' => $propinsiDiy?->kode_provinsi,
                    'kode_kabupaten' => $kabSleman?->kode_kabupaten,
                    'alamat' => 'Jl. Gejayan No. '.($kategoriIdx + 10).', Caturtunggal',
                    'sektor' => 'Jasa Profesional dan Kreatif',
                    'skala' => 'Regional/Lokal',
                    'jenis_perusahaan' => 'Wiraswasta/perusahaan sendiri',
                    'jenis_lokasi' => 'Dalam Negeri',
                    'kode_negara' => 'ID',
                    'status_verifikasi' => 'Terverifikasi',
                ]
            );
            $perusahaanId = $perusahaan->id;

            $atasan = Atasan::updateOrCreate(
                ['email' => 'mentor.freelance.'.$nim.'@studio-mandiri.id'],
                [
                    'perusahaan_id' => $perusahaanId,
                    'nama' => 'Dimas Prasetya, S.Kom. (Mitra Profesional)',
                    'telepon' => '0811'.$nimDigits,
                ]
            );
            $atasanId = $atasan->id;
        }

        // Simpan Record Biodata Lengkap (100% Profil)
        $biodata = Biodata::updateOrCreate(
            ['user_id' => $user->id],
            [
                'nim' => $nim,
                'kode_prodi' => $prodi->kode_prodi,
                'email_pribadi' => $personalEmail,
                'nomor_telepon' => $nomorTelepon,
                'alamat_saat_ini' => $alamatSaatIni,
                'kelurahan' => 'Caturtunggal',
                'kecamatan' => 'Depok',
                'kode_kabupaten' => $kabSleman?->kode_kabupaten,
                'kode_provinsi' => $propinsiDiy?->kode_provinsi,
                'kode_pos' => '55281',
                'instagram_url' => 'https://instagram.com/'.$cleanUsername,
                'facebook_url' => 'https://facebook.com/'.$cleanUsername,
                'linkedin_url' => 'https://linkedin.com/in/'.$cleanUsername,
                'linkedin_username' => $cleanUsername,
                'skills' => 'Professional Expertise in '.$prodi->nama_prodi,
                'experience' => 'Innovation, Research, and Community Development',
                'perusahaan_id' => $perusahaanId,
                'atasan_id' => $atasanId,
                'kategori_pekerjaan' => $kategoriPekerjaan,
                'posisi_jabatan' => $posisiJabatan,
                'posisi_wiraswasta' => $posisiWiraswasta,
                'bidang_pekerjaan' => $perusahaanId ? $this->resolveBidangDanDivisi($prodi->kode_prodi)['bidang'] : null,
                'divisi' => $perusahaanId ? $this->resolveBidangDanDivisi($prodi->kode_prodi)['divisi'] : null,
                'pendidikan_tingkat' => $pendidikanTingkat,
                'perguruan_tinggi' => $perguruanTinggi,
                'pendidikan_prodi' => $pendidikanProdi,
                'gaji' => $gaji,
                'jenis_pekerjaan' => ($prodi->kode_prodi === '31' ? 'Gerejawi' : null),
            ]
        );

        // Jangan reset kuesioner Joshua Andrean jika sudah memiliki jawaban
        if ($nim === '72220001' && KuesionerJawaban::where('biodata_id', $biodata->id)->count() > 0) {
            return;
        }

        // Jangan isi kuesioner jika NIM terdaftar dalam daftar belum mengisi untuk kalibrasi sebaran response rate analitik
        if (in_array($nim, self::UNANSWERED_NIMS, true)) {
            return;
        }

        // Isi Jawaban Kuesioner Universitas Lengkap (100% Wajib Terpenuhi)
        $this->seedTracerAnswersLengkap($biodata, $kategoriIdx, $seedIndex, $univQuestions);

        // Isi Jawaban Kuesioner Khusus Prodi (Jika Prodi Memiliki Instrumen Soal)
        $this->seedProdiAnswersLengkap($biodata, $prodiQuestions);

    }

    /**
     * Mengisi Butir Kuesioner Universitas 100% Sesuai Kategori
     */
    protected function seedTracerAnswersLengkap(
        Biodata $biodata,
        int $kategoriIdx,
        int $seedIndex,
        $univQuestions
    ): void {
        $univSection = KuesionerSection::where('target', 'univ')->first();
        $univSectionId = $univSection?->id ?: 1;
        $variation = $seedIndex + $biodata->id;

        // Bersihkan jawaban kuesioner sebelumnya untuk alumni ini
        KuesionerJawaban::where('biodata_id', $biodata->id)->delete();

        $answers = [];

        // 1. Status Pekerjaan F8 (Standar Dikti) sesuai percabangan UI
        if ($kategoriIdx === 0 || $kategoriIdx === 3) {
            $answers['F8'] = 'Bekerja (full time/part time)';
        } elseif ($kategoriIdx === 1 || $kategoriIdx === 4) {
            $answers['F8'] = 'Wiraswasta';
        } elseif ($kategoriIdx === 2) {
            $answers['F8'] = 'Melanjutkan Pendidikan';
        } else {
            $answers['F8'] = 'Tidak Kerja tetapi sedang mencari kerja';
        }

        // 3. Butir Kompetensi Wajib (F17a1 s/d F17b7) - Label kanonik skala 1 s/d 5 sesuai input UI.
        $competencyLabels = [
            1 => 'Sangat Rendah',
            2 => 'Rendah',
            3 => 'Cukup',
            4 => 'Tinggi',
            5 => 'Sangat Tinggi',
        ];
        $gapProfiles = [
            [3, 5],
            [4, 5],
            [4, 4],
            [4, 3],
            [5, 4],
            [3, 3],
            [2, 4],
        ];
        foreach ($gapProfiles as $dimensionIndex => [$graduationScore, $needScore]) {
            $adjustment = (($variation + $dimensionIndex) % 3) - 1;
            $graduation = max(1, min(5, $graduationScore + $adjustment));
            $need = max(1, min(5, $needScore + $adjustment));
            $answers['F17a'.($dimensionIndex + 1)] = $competencyLabels[$graduation];
            $answers['F17b'.($dimensionIndex + 1)] = $competencyLabels[$need];
        }

        // 3b. Penilaian metode pembelajaran F21 s.d. F27 dibuat dari opsi
        // master agar indikator universitas memiliki jawaban valid yang nyata.
        foreach (['F21', 'F22', 'F23', 'F24', 'F25', 'F26', 'F27'] as $methodIndex => $methodCode) {
            $methodQuestion = $univQuestions->get($methodCode);
            $methodOptions = $methodQuestion?->opsi?->sortBy('order')->values();

            if ($methodOptions?->isNotEmpty()) {
                $answers[$methodCode] = (string) $methodOptions->get(
                    ($variation + $methodIndex) % $methodOptions->count()
                )->label;
            }
        }

        $jsonPayloads = [];

        // 4. Percabangan berdasarkan status F8 sesuai kontrak form kuesioner alumni
        if ($kategoriIdx === 2) {
            // Jalur Melanjutkan Pendidikan (hanya pertanyaan studi lanjut, tanpa pekerjaan/pencarian kerja)
            $fundingQuestion = $univQuestions->get('F12');
            $fundingOptions = $fundingQuestion?->opsi?->sortBy('order')->values();
            $answers['F12'] = $fundingOptions?->get($variation % max(1, $fundingOptions->count()))?->label
                ?? 'Beasiswa Pemerintah';
            $answers['F18b'] = $biodata->perguruan_tinggi ?: 'Universitas Gadjah Mada';
            $answers['F18c'] = $biodata->pendidikan_prodi ?: ('Magister '.$biodata->prodi?->nama_prodi);
            $answers['F18d'] = $seedIndex % 2 === 0 ? '2026-08-01' : '2026-09-01';
        } elseif ($kategoriIdx === 5) {
            // Jalur Sedang Mencari Kerja (F10, F3, F4, F6, F7, F7A aktif sesuai percabangan)
            $f10Options = [
                'Ya, saya akan mulai bekerja dalam 2 minggu ke depan',
                'Ya, tapi saya belum pasti akan bekerja dalam 2 minggu ke depan',
                'Tidak, tetapi saya sedang menunggu hasil lamaran kerja',
                'Tidak',
            ];
            $answers['F10'] = $f10Options[$variation % count($f10Options)];

            $searchMonths = [1, 2, 3][$variation % 3];
            $answers['F3'] = 'Sesudah lulus ... bulan: '.$searchMonths;
            $jsonPayloads['F3'] = [
                'selected' => 'Sesudah lulus ... bulan',
                'input' => (string) $searchMonths,
            ];

            $f4Question = $univQuestions->get('F4');
            $f4Options = $f4Question?->opsi?->sortBy('order')->values();
            $f4Label = $f4Options?->get($variation % max(1, $f4Options->count()))?->label
                ?? 'Mencari lewat internet/iklan online/milis';
            $answers['F4'] = $f4Label;
            $jsonPayloads['F4'] = [$f4Label];

            $applications = 8 + ($variation % 8);
            $responses = max(2, min($applications - 2, (int) round($applications * 0.45)));
            $interviews = max(1, min($responses - 1, (int) round($responses * 0.5)));
            $answers['F6'] = (string) $applications;
            $answers['F7'] = (string) $responses;
            $answers['F7A'] = (string) $interviews;
        } else {
            // Jalur Bekerja / Wiraswasta (Kategori 0, 1, 3, 4)
            $answers['F14'] = ['Sangat erat', 'Erat', 'Cukup erat'][$variation % 3];
            $answers['F15'] = ['Tingkat yang sama', 'Setingkat lebih tinggi', 'Setingkat lebih rendah'][$variation % 3];

            if ($kategoriIdx === 0 || $kategoriIdx === 1) {
                // Mendapatkan kerja sebelum lulus
                $answers['F504'] = 'Ya';
                $beforeMonths = [1, 3, 5][$variation % 3];
                $answers['F502'] = (string) $beforeMonths;
                $answers['F3'] = 'Sebelum lulus ... bulan: '.$beforeMonths;
                $jsonPayloads['F3'] = [
                    'selected' => 'Sebelum lulus ... bulan',
                    'input' => (string) $beforeMonths,
                ];
            } else {
                // Mendapatkan kerja sesudah lulus (Startup atau Freelancer)
                $answers['F504'] = 'Tidak';
                $afterMonths = [2, 7, 14][$variation % 3];
                $answers['F506'] = (string) $afterMonths;
                $answers['F3'] = 'Sesudah lulus ... bulan: '.$afterMonths;
                $jsonPayloads['F3'] = [
                    'selected' => 'Sesudah lulus ... bulan',
                    'input' => (string) $afterMonths,
                ];
            }

            $f4Question = $univQuestions->get('F4');
            $f4Options = $f4Question?->opsi?->sortBy('order')->values();
            $f4Label = $f4Options?->get($variation % max(1, $f4Options->count()))?->label
                ?? 'Mencari lewat internet/iklan online/milis';
            $answers['F4'] = $f4Label;
            $jsonPayloads['F4'] = [$f4Label];

            $applications = 6 + ($variation % 10);
            $responses = max(2, min($applications - 2, (int) round($applications * (0.35 + (($variation % 3) * 0.1)))));
            $interviews = max(1, min($responses - 1, (int) round($responses * 0.5)));
            $answers['F6'] = (string) $applications;
            $answers['F7'] = (string) $responses;
            $answers['F7A'] = (string) $interviews;
            $answers['F505'] = (string) (int) round((float) ($biodata->gaji ?? 0));

            $workplaceLabel = $this->optionLabel(
                $univQuestions->get('F11'),
                $variation,
                match ($kategoriIdx) {
                    1, 4 => 'Wiraswasta/perusahaan sendiri',
                    3 => 'Perusahaan swasta',
                    default => 'BUMN/BUMD',
                },
            );
            if ($workplaceLabel !== null) {
                $answers['F11'] = $workplaceLabel;
            }

            $mismatchLabel = $this->optionLabel($univQuestions->get('F16'), $variation);
            if ($mismatchLabel !== null) {
                $answers['F16'] = $mismatchLabel;
                $jsonPayloads['F16'] = [$mismatchLabel];
            }
        }

        // Simpan seluruh record ke tabel kuesioner_jawaban terpadu sesuai kontrak SimpanJawabanController
        foreach ($answers as $kode => $ans) {
            $upperCode = strtoupper($kode);
            $q = $univQuestions->get($upperCode);
            if ($q) {
                $opsi = null;
                if ($upperCode === 'F3' && isset($jsonPayloads['F3']['selected'])) {
                    $selectedF3 = $jsonPayloads['F3']['selected'];
                    $opsi = $q->opsi?->first(fn ($o) => mb_strtolower(trim($o->label)) === mb_strtolower(trim($selectedF3)));
                } else {
                    $opsi = $q->opsi?->first(fn ($o) => mb_strtolower(trim($o->label)) === mb_strtolower(trim((string) $ans)));
                }

                KuesionerJawaban::withoutEvents(function () use ($biodata, $univSectionId, $q, $opsi, $ans, $kode, $jsonPayloads): void {
                    $activeKuesionerId = Kuesioner::where('is_active', true)->value('id') ?? Kuesioner::value('id');
                    KuesionerJawaban::create([
                        'kuesioner_id' => $activeKuesionerId,
                        'responden_type' => 'alumni',
                        'biodata_id' => $biodata->id,
                        'evaluasi_atasan_id' => null,
                        'section_id' => $univSectionId,
                        'pertanyaan_id' => $q->id,
                        'kode_pertanyaan' => $q->kode_pertanyaan,
                        'opsi_id' => $opsi?->id,
                        'kode_opsi' => $opsi?->kode_opsi,
                        'jawaban_teks' => (string) $ans,
                        'jawaban_json' => $jsonPayloads[$kode] ?? null,
                    ]);
                });
            }
        }
    }

    /**
     * Mengambil label opsi aktif berdasarkan preferensi atau indeks deterministik.
     *
     * @param  int  $index  Indeks variasi yang berasal dari alumni fixture.
     * @param  string|null  $preferredLabel  Label kanonik yang diprioritaskan.
     */
    protected function optionLabel(
        ?KuesionerPertanyaan $question,
        int $index,
        ?string $preferredLabel = null,
    ): ?string {
        $options = $question?->opsi?->sortBy('order')->values() ?? collect();
        if ($options->isEmpty()) {
            return null;
        }

        if ($preferredLabel !== null) {
            $preferredOption = $options->first(
                fn ($option): bool => mb_strtolower(trim((string) $option->label)) === mb_strtolower(trim($preferredLabel))
            );
            if ($preferredOption !== null) {
                return (string) $preferredOption->label;
            }
        }

        return (string) $options->get($index % $options->count())->label;
    }

    /**
     * Mengisi Kuesioner Khusus Prodi Lengkap 100%
     */
    protected function seedProdiAnswersLengkap(Biodata $biodata, $prodiQuestions): void
    {
        if ($prodiQuestions->isEmpty()) {
            return;
        }

        $prodiSectionIds = KuesionerSection::where('target', 'prodi')
            ->where('kode_prodi', $biodata->kode_prodi)
            ->where('is_active', true)
            ->pluck('id')
            ->all();
        $defaultSectionId = $prodiSectionIds[0] ?? 1;

        foreach ($prodiQuestions as $pq) {
            $matchedSec = $pq->relationLoaded('sections')
                ? $pq->sections->first(fn ($s) => in_array($s->id, $prodiSectionIds, true))
                : null;
            $sectionId = $matchedSec?->id ?: $defaultSectionId;
            $ans = '';
            $answerJson = null;
            $opsi = null;

            if ($pq->tipe === 'text' || $pq->tipe === 'textarea') {
                $textAnswers = [
                    'Program studi memberikan bekal keahlian yang relevan dan aplikatif di dunia profesional.',
                    'Kegiatan praktikum dan proyek membantu alumni memahami kebutuhan dunia kerja.',
                    'Kurikulum perlu terus diperbarui agar selaras dengan perkembangan industri dan masyarakat.',
                    'Kolaborasi dengan alumni dan mitra kerja dapat memperkuat pengalaman belajar mahasiswa.',
                ];
                $ans = $textAnswers[($biodata->id + $pq->id) % count($textAnswers)];
            } elseif ($pq->opsi?->isNotEmpty()) {
                $selectedOptions = $pq->opsi->sortBy('order')->values();
                $opsi = $selectedOptions->get($biodata->id % $selectedOptions->count());
                $ans = $opsi?->label ?? '';
                $answerJson = in_array($pq->tipe, ['multiple_choice', 'checkbox'], true)
                    ? [$ans]
                    : null;
            }

            if ($ans === '') {
                continue;
            }

            if (! $opsi && $pq->opsi?->isNotEmpty()) {
                $opsi = $pq->opsi->first(fn ($o) => mb_strtolower(trim($o->label)) === mb_strtolower(trim((string) $ans)));
            }

            KuesionerJawaban::updateOrCreate(
                [
                    'responden_type' => 'alumni',
                    'biodata_id' => $biodata->id,
                    'pertanyaan_id' => $pq->id,
                ],
                [
                    'section_id' => $sectionId,
                    'kode_pertanyaan' => $pq->kode_pertanyaan,
                    'opsi_id' => $opsi?->id,
                    'kode_opsi' => $opsi?->kode_opsi,
                    'jawaban_teks' => $ans,
                    'jawaban_json' => $answerJson,
                ]
            );
        }
    }

    /**
     * Seeder untuk Alumni Status: Sedang Mengisi (Progress 40% - 75%, Status Belum Selesai)
     */
    protected function seedAlumniSedangMengisi(
        int $idx,
        User $user,
        string $nim,
        string $nama,
        Prodi $prodi,
        DataAkademik $dataAkademik,
        Yudisium $yudisium,
        array $cfg,
        $perusahaans,
        $propinsiDiy,
        $kabSleman,
        string $cleanUsername,
        $univQuestions
    ): void {
        // Ambil salah satu perusahaan terdaftar
        $personalEmail = strtolower(str_replace(' ', '', explode(' ', $nama)[0])).$prodi->kode_prodi.($idx + 1).'@gmail.com';
        $nomorTelepon = '0812'.str_pad((string) (11000000 + $idx), 8, '0', STR_PAD_LEFT);
        $alamatSaatIni = 'Jl. Solo Km. '.($idx + 4).' No. '.($idx * 7 + 10).', Caturtunggal';
        $perusahaan = $perusahaans->first() ?? Perusahaan::query()->first();

        $biodata = Biodata::updateOrCreate(
            ['user_id' => $user->id],
            [
                'nim' => $nim,
                'kode_prodi' => $prodi->kode_prodi,
                'email_pribadi' => $personalEmail,
                'nomor_telepon' => $nomorTelepon,
                'alamat_saat_ini' => $alamatSaatIni,
                'kelurahan' => 'Caturtunggal',
                'kecamatan' => 'Depok',
                'kode_kabupaten' => $kabSleman?->kode_kabupaten,
                'kode_provinsi' => $propinsiDiy?->kode_provinsi,
                'kode_pos' => '55281',
                'instagram_url' => 'https://instagram.com/'.$cleanUsername,
                'facebook_url' => null,
                'linkedin_url' => 'https://linkedin.com/in/'.$cleanUsername,
                'linkedin_username' => $cleanUsername,
                'skills' => 'Bidang Peminatan '.$prodi->nama_prodi,
                'experience' => 'Karier Profesional',
                'perusahaan_id' => $perusahaan?->id,
                'atasan_id' => null,
                'kategori_pekerjaan' => 'Bekerja (Full Time)',
                'posisi_jabatan' => 'Junior Associate',
                'bidang_pekerjaan' => $this->resolveBidangDanDivisi($prodi->kode_prodi)['bidang'],
                'divisi' => $this->resolveBidangDanDivisi($prodi->kode_prodi)['divisi'],
                'gaji' => 6500000,
            ]
        );

        $univSection = KuesionerSection::where('target', 'univ')->first();
        $univSectionId = $univSection?->id ?: 1;

        KuesionerJawaban::where('biodata_id', $biodata->id)->delete();

        // Hanya jawab sebagian kuesioner wajib (misal 8 dari 20 butir = 40% - 50%)
        $partialAnswers = [
            'F8' => 'Bekerja (full time/part time)',
            'F504' => 'Ya',
            'F502' => '2',
            'F12' => 'Biaya Sendiri / Keluarga',
            'F14' => 'Erat',
            'F17a1' => '4',
            'F17b1' => '4',
            'F17a2' => '4',
        ];

        foreach ($partialAnswers as $kode => $ans) {
            $q = $univQuestions->get(strtoupper($kode));
            if ($q) {
                $opsi = $q->opsi?->first(fn ($o) => mb_strtolower(trim($o->label)) === mb_strtolower(trim((string) $ans)));
                KuesionerJawaban::create([
                    'responden_type' => 'alumni',
                    'biodata_id' => $biodata->id,
                    'evaluasi_atasan_id' => null,
                    'section_id' => $univSectionId,
                    'pertanyaan_id' => $q->id,
                    'kode_pertanyaan' => $q->kode_pertanyaan,
                    'opsi_id' => $opsi?->id,
                    'kode_opsi' => $opsi?->kode_opsi,
                    'jawaban_teks' => (string) $ans,
                    'jawaban_json' => null,
                ]);
            }
        }
    }

    /**
     * Seeder untuk Alumni Status: Belum Mengisi (Hanya memiliki data induk akademik & yudisium)
     */
    protected function seedAlumniBelumMengisi(
        User $user,
        string $nim,
        string $nama,
        Prodi $prodi,
        DataAkademik $dataAkademik,
        Yudisium $yudisium,
        array $cfg
    ): void {
        // Record Biodata dasar (tanpa data mandiri / karier)
        $biodata = Biodata::updateOrCreate(
            ['user_id' => $user->id],
            [
                'nim' => $nim,
                'kode_prodi' => $prodi->kode_prodi,
                'nomor_telepon' => null,
                'email_pribadi' => null,
                'alamat_saat_ini' => null,
                'kelurahan' => null,
                'kecamatan' => null,
                'kode_kabupaten' => null,
                'kode_provinsi' => null,
                'kode_pos' => null,
                'instagram_url' => null,
                'facebook_url' => null,
                'linkedin_url' => null,
                'linkedin_username' => null,
                'skills' => null,
                'experience' => null,
                'perusahaan_id' => null,
                'atasan_id' => null,
                'kategori_pekerjaan' => null,
                'posisi_jabatan' => null,
                'posisi_wiraswasta' => null,
                'pendidikan_tingkat' => null,
                'perguruan_tinggi' => null,
                'pendidikan_prodi' => null,
                'gaji' => null,
                'jenis_pekerjaan' => null,
            ]
        );

        // Pastikan tidak ada jawaban kuesioner tersimpan (0% Progress)
        KuesionerJawaban::where('biodata_id', $biodata->id)->delete();
    }

    /**
     * Memetakan bidang pekerjaan (sesuai opsi BIO_BIDANG_DIVISI frontend) dan unit/divisi berdasarkan prodi.
     *
     * @return array{bidang: string, divisi: string}
     */
    private function resolveBidangDanDivisi(string $kodeProdi): array
    {
        return match ($kodeProdi) {
            '71', '72' => ['bidang' => 'Teknologi Informasi', 'divisi' => 'Product & Engineering'],
            '11' => ['bidang' => 'Penjualan / Pengembangan Bisnis', 'divisi' => 'Business & Operations'],
            '12' => ['bidang' => 'Keuangan / Akuntansi', 'divisi' => 'Finance & Accounting'],
            '21', '22' => ['bidang' => 'Teknik', 'divisi' => 'Design & Architecture'],
            '41', '42' => ['bidang' => 'Penelitian dan Pengembangan', 'divisi' => 'Research & Laboratory'],
            '51' => ['bidang' => 'Akademik / Pendidikan', 'divisi' => 'Education & Curriculum'],
            '61' => ['bidang' => 'Kesehatan', 'divisi' => 'Medical & Clinical Services'],
            '31', '32' => ['bidang' => 'Pelayanan / Customer Service', 'divisi' => 'Community & Ministry'],
            default => ['bidang' => 'Operasional', 'divisi' => 'General Operations'],
        };
    }
}
