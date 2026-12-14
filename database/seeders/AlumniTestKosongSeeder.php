<?php

namespace Database\Seeders;

use App\Models\Biodata;
use App\Models\DataAkademik;
use App\Models\Kabupaten;
use App\Models\Prodi;
use App\Models\Propinsi;
use App\Models\User;
use App\Models\Yudisium;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder 5 Akun Alumni Kosong untuk Pengujian Mandiri.
 *
 * Seluruh akun memakai tanggal lahir 22112005 (2005-11-22) sebagai kata sandi awal:
 * 3 akun berstatus wajib ganti kata sandi (must_change_password = true) dan
 * 2 akun langsung masuk ke dashboard (must_change_password = false).
 */
class AlumniTestKosongSeeder extends Seeder
{
    /**
     * Jalankan seeder 5 akun alumni kosong.
     */
    public function run(): void
    {
        $prodi = Prodi::where('kode_prodi', '72')->orWhere('nama_prodi', 'LIKE', '%Sistem Informasi%')->first();
        $diy = Propinsi::where('kode_provinsi', '34')->orWhere('nama_provinsi', 'LIKE', '%Yogyakarta%')->first();
        $sleman = Kabupaten::where('kode_kabupaten', '34.04')->orWhere('nama_kabupaten', 'LIKE', '%Sleman%')->first();

        $tanggalLahir = '2005-11-22';
        $passwordPlain = '22112005';

        $accounts = [
            ['nim' => '72230901', 'nama' => 'Test Alumni Kosong 1', 'must_change' => true, 'gender' => 'Perempuan'],
            ['nim' => '72230902', 'nama' => 'Test Alumni Kosong 2', 'must_change' => true, 'gender' => 'Laki-laki'],
            ['nim' => '72230903', 'nama' => 'Test Alumni Kosong 3', 'must_change' => true, 'gender' => 'Perempuan'],
            ['nim' => '72230904', 'nama' => 'Test Alumni Kosong 4', 'must_change' => false, 'gender' => 'Laki-laki'],
            ['nim' => '72230905', 'nama' => 'Test Alumni Kosong 5', 'must_change' => false, 'gender' => 'Perempuan'],
        ];

        foreach ($accounts as $index => $account) {
            $nim = $account['nim'];
            $nama = $account['nama'];
            $emailKampus = "{$nim}@students.ukdw.ac.id";
            $personalEmail = "test.kosong{$nim}@example.test";

            $user = User::updateOrCreate(
                ['username' => $nim],
                [
                    'name' => $nama,
                    'email' => $emailKampus,
                    'password' => Hash::make($passwordPlain),
                    'role' => 'alumni',
                    'kode_prodi' => $prodi?->kode_prodi,
                    'kode_fakultas' => $prodi?->kode_fakultas,
                    'must_change_password' => $account['must_change'],
                ]
            );

            DataAkademik::updateOrCreate(
                ['nim' => $nim],
                [
                    'nama' => $nama,
                    'email_pribadi' => $personalEmail,
                    'kode_prodi' => $prodi?->kode_prodi,
                    'angkatan_masuk' => 2023,
                    'tahun_akademik_masuk' => '2023/2024 (Semester Ganjil)',
                    'status_mahasiswa' => 'Lulus',
                    'tahun_akademik_lulus' => 'Genap 2025/2026',
                    'tahun_lulus' => 2026,
                    'tanggal_lulus' => '2026-08-20',
                    'ip_kumulatif' => 3.65,
                    'total_sks' => 144,
                    'total_angka_kualitas' => round(3.65 * 144, 2),
                    'tanggal_lahir' => $tanggalLahir,
                    'jenis_kelamin' => $account['gender'],
                    'warga_negara' => 'WNI',
                ]
            );

            Yudisium::updateOrCreate(
                ['nim' => $nim],
                [
                    'judul_ta' => "Pengujian Sistem Tracer Study UKDW ({$nim})",
                    'judul_ta_inggris' => "UKDW Tracer Study System Testing ({$nim})",
                    'url_publikasi' => 'https://repository.ukdw.ac.id/handle/123456789/'.$nim,
                    'jenis_publikasi' => 'Skripsi',
                    'status_publikasi' => 'Terbit',
                    'keterangan_hasil_yudisium' => 'Lulus',
                    'status_lulus' => 'Lulus',
                ]
            );

            Biodata::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'nim' => $nim,
                    'kode_prodi' => $prodi?->kode_prodi,
                    'email_pribadi' => $personalEmail,
                    'nomor_telepon' => '08123456090'.($index + 1),
                    'alamat_saat_ini' => 'Jl. Dr. Wahidin Sudirohusodo No. 5-25',
                    'kode_kabupaten' => $sleman?->kode_kabupaten,
                    'kode_provinsi' => $diy?->kode_provinsi,
                    'kode_pos' => '55222',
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
                ]
            );
        }
    }
}
