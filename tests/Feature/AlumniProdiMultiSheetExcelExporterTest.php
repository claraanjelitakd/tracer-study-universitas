<?php

namespace Tests\Feature;

use App\Models\Biodata;
use App\Models\DataAkademik;
use App\Models\Kabupaten;
use App\Models\KuesionerJawaban;
use App\Models\KuesionerPertanyaan;
use App\Models\KuesionerSection;
use App\Models\KuesionerSectionPertanyaan;
use App\Models\Perusahaan;
use App\Models\Prodi;
use App\Models\Propinsi;
use App\Models\User;
use App\Services\Export\AlumniProdiMultiSheetExcelExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * AlumniProdiMultiSheetExcelExporterTest
 *
 * Menguji fungsionalitas dan integritas struktur berkas ekspor Excel multi-sheet per program studi.
 */
class AlumniProdiMultiSheetExcelExporterTest extends TestCase
{
    use RefreshDatabase;

    protected Prodi $prodi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prodi = Prodi::create([
            'kode_prodi' => '72',
            'nama_prodi' => 'Sistem Informasi',
        ]);

        $user = User::create([
            'username' => '72200001',
            'name' => 'Alumni Test',
            'email' => 'alumni.test@example.com',
            'password' => Hash::make('password123'),
            'role' => 'alumni',
            'must_change_password' => false,
        ]);

        DataAkademik::create([
            'nim' => '72200001',
            'nama' => 'Alumni Test',
            'kode_prodi' => $this->prodi->kode_prodi,
            'angkatan_masuk' => '2020',
            'tahun_lulus' => '2024',
            'tahun_akademik_lulus' => 'Genap 2023/2024',
            'ip_kumulatif' => '3.75',
        ]);

        Biodata::create([
            'user_id' => $user->id,
            'nim' => '72200001',
            'kode_prodi' => $this->prodi->kode_prodi,
            'warga_negara' => 'Indonesia (WNI)',
            'email_pribadi' => 'alumni.test@example.com',
            'nomor_telepon' => '081234567890',
        ]);
    }

    /**
     * Memastikan dokumen XML SpreadsheetML 5-sheet terbuat dengan benar untuk prodi tertentu.
     */
    public function test_it_generates_five_worksheets_for_prodi(): void
    {
        $xml = AlumniProdiMultiSheetExcelExporter::generateSpreadsheetXml($this->prodi);

        $this->assertNotEmpty($xml);
        $this->assertStringContainsString('ss:Name="Profil Alumni"', $xml);
        $this->assertStringContainsString('ss:Name="Kuesioner Univ"', $xml);
        $this->assertStringContainsString('ss:Name="Kuesioner Prodi"', $xml);
        $this->assertStringContainsString('ss:Name="Evaluasi Atasan"', $xml);
        $this->assertStringContainsString('ss:Name="Data LinkedIn"', $xml);
        $this->assertStringContainsString('Sistem Informasi', $xml);
        $this->assertStringContainsString('72200001', $xml);

        // Memastikan kolom yang telah dihapus tidak muncul di header Profil Alumni
        $this->assertStringNotContainsString('<Data ss:Type="String">Total SKS</Data>', $xml);
        $this->assertStringNotContainsString('<Data ss:Type="String">Total Angka Kualitas</Data>', $xml);
        $this->assertStringNotContainsString('<Data ss:Type="String">Email Kampus</Data>', $xml);
    }

    /**
     * Memastikan metode download mengembalikan StreamedResponse dengan header yang tepat.
     */
    public function test_it_returns_streamed_response(): void
    {
        $response = AlumniProdiMultiSheetExcelExporter::download($this->prodi->kode_prodi);

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertEquals('application/vnd.ms-excel; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=', (string) $response->headers->get('Content-Disposition'));
    }

    /**
     * Memastikan ekspor semua data periode menghasilkan 6 sheet (termasuk Rekapitulasi) lintas seluruh prodi.
     */
    public function test_it_generates_six_worksheets_with_rekapitulasi_for_all_prodis(): void
    {
        $prodiInformatika = Prodi::create([
            'kode_prodi' => '71',
            'nama_prodi' => 'Informatika',
        ]);

        $user2 = User::create([
            'username' => '71200002',
            'name' => 'Alumni Informatika',
            'email' => 'alumni.if@example.com',
            'password' => Hash::make('password123'),
            'role' => 'alumni',
            'must_change_password' => false,
        ]);

        DataAkademik::create([
            'nim' => '71200002',
            'nama' => 'Alumni Informatika',
            'kode_prodi' => $prodiInformatika->kode_prodi,
            'angkatan_masuk' => '2020',
            'tahun_lulus' => '2024',
            'tahun_akademik_lulus' => 'Genap 2023/2024',
            'ip_kumulatif' => '3.60',
        ]);

        Biodata::create([
            'user_id' => $user2->id,
            'nim' => '71200002',
            'kode_prodi' => $prodiInformatika->kode_prodi,
            'warga_negara' => 'Indonesia (WNI)',
            'email_pribadi' => 'alumni.if@example.com',
            'nomor_telepon' => '081234567891',
        ]);

        $xml = AlumniProdiMultiSheetExcelExporter::generateAllSpreadsheetXml('2024');

        $this->assertStringContainsString('ss:Name="Rekapitulasi"', $xml);
        $this->assertStringContainsString('ss:Name="Profil Alumni"', $xml);
        $this->assertStringContainsString('ss:Name="Kuesioner Univ"', $xml);
        $this->assertStringContainsString('ss:Name="Kuesioner Prodi"', $xml);
        $this->assertStringContainsString('ss:Name="Evaluasi Atasan"', $xml);
        $this->assertStringContainsString('ss:Name="Data LinkedIn"', $xml);
        $this->assertStringContainsString('TOTAL KESELURUHAN', $xml);
        $this->assertStringContainsString('72200001', $xml);
        $this->assertStringContainsString('71200002', $xml);
        $this->assertStringContainsString('Sistem Informasi', $xml);
        $this->assertStringContainsString('Informatika', $xml);
    }

    /**
     * Memastikan seluruh peran manajerial (SuperAdmin, Biro 3, Fakultas, dan Prodi) dapat mengunduh semua data periode.
     */
    public function test_all_managerial_roles_can_download_all_data_export(): void
    {
        $roleEndpoints = [
            ['superadmin', '/superadmin/analitik/export-all-data'],
            ['admin_biro3', '/biro3/analitik/export-all-data'],
            ['admin_fakultas', '/fakultas/analitik/export-all-data'],
            ['admin_prodi', '/prodi/analitik/export-all-data'],
        ];

        foreach ($roleEndpoints as [$role, $endpoint]) {
            $actor = User::create([
                'username' => "user_{$role}",
                'name' => "User {$role}",
                'email' => "{$role}@example.com",
                'password' => Hash::make('password123'),
                'role' => $role,
                'must_change_password' => false,
            ]);

            $response = $this->actingAs($actor)->get("{$endpoint}?tahun=2024");
            $response->assertOk();
            $this->assertEquals('application/vnd.ms-excel; charset=UTF-8', $response->headers->get('Content-Type'));
        }
    }

    /**
     * Memastikan fallback kolom Kuesioner Univ memetakan F5a1/F5a2 ke wilayah perusahaan (bukan nama perusahaan),
     * F2A-F2D ke identitas/kontak (bukan kategori pekerjaan), F11 ke jenis perusahaan, dan membiarkan '-' bagi alumni 0%.
     */
    public function test_kuesioner_univ_fallbacks_map_to_accurate_fields_and_respect_unanswered_status(): void
    {
        $prov = Propinsi::create(['kode_provinsi' => '34', 'nama_provinsi' => 'DI Yogyakarta']);
        $kab = Kabupaten::create(['kode_kabupaten' => '34.71', 'kode_provinsi' => '34', 'nama_kabupaten' => 'Kota Yogyakarta']);
        $company = Perusahaan::create([
            'nama_perusahaan' => 'WZone Women Fitness Studio',
            'kode_provinsi' => $prov->kode_provinsi,
            'kode_kabupaten' => $kab->kode_kabupaten,
            'skala' => 'Regional/Lokal',
            'jenis_perusahaan' => 'Perusahaan swasta',
            'jenis_lokasi' => 'Dalam Negeri',
        ]);

        $section = KuesionerSection::create([
            'kode_section' => 'SEC-UNIV-EXPORT',
            'target' => 'univ',
            'judul' => 'Kuesioner Universitas',
            'order' => 1,
            'is_active' => true,
        ]);

        $codes = [
            'F8' => 'Jelaskan status Anda saat ini',
            'F2A' => 'Nama Lengkap Mahasiswa',
            'F5a1' => 'Provinsi tempat Anda bekerja',
            'F5a2' => 'Kabupaten/Kota tempat Anda bekerja',
            'F11' => 'Jenis perusahaan',
        ];
        $questionIds = [];
        $order = 1;
        foreach ($codes as $code => $label) {
            $q = KuesionerPertanyaan::create([
                'kode_pertanyaan' => $code,
                'teks_pertanyaan' => $label,
                'tipe' => 'text',
                'is_active' => true,
            ]);
            KuesionerSectionPertanyaan::create([
                'section_id' => $section->id,
                'pertanyaan_id' => $q->id,
                'wajib' => $code === 'F8',
                'is_active' => true,
                'order' => $order++,
            ]);
            $questionIds[$code] = $q->id;
        }

        // Alumni 72200001 belum menjawab kuesioner (0%) -> tidak boleh diisi fallback di Kuesioner Univ
        $biodataUnanswered = Biodata::where('nim', '72200001')->firstOrFail();
        $biodataUnanswered->update([
            'kategori_pekerjaan' => 'Pekerja',
            'perusahaan_id' => $company->id,
            'posisi_jabatan' => 'Information Technology Specialist',
        ]);

        // Alumni kedua sudah menjawab F8 -> fallback F2A, F5a1, F5a2, F11 harus akurat sesuai field aslinya
        $userAnswered = User::create([
            'username' => '72200438',
            'name' => 'Kenaz Manuel',
            'email' => 'kenaz@example.com',
            'password' => Hash::make('password123'),
            'role' => 'alumni',
            'must_change_password' => false,
        ]);
        DataAkademik::create([
            'nim' => '72200438',
            'nama' => 'Kenaz Manuel',
            'kode_prodi' => $this->prodi->kode_prodi,
            'angkatan_masuk' => '2020',
            'tahun_lulus' => '2024',
            'tahun_akademik_lulus' => 'Gasal 2023/2024',
            'ip_kumulatif' => '3.60',
        ]);
        $biodataAnswered = Biodata::create([
            'user_id' => $userAnswered->id,
            'nim' => '72200438',
            'kode_prodi' => $this->prodi->kode_prodi,
            'kategori_pekerjaan' => 'Pekerja',
            'perusahaan_id' => $company->id,
            'posisi_jabatan' => 'Information Technology Specialist',
        ]);
        KuesionerJawaban::create([
            'responden_type' => 'alumni',
            'biodata_id' => $biodataAnswered->id,
            'section_id' => $section->id,
            'pertanyaan_id' => $questionIds['F8'],
            'kode_pertanyaan' => 'F8',
            'jawaban_teks' => 'Bekerja (full time/part time)',
        ]);

        $xml = AlumniProdiMultiSheetExcelExporter::generateAllSpreadsheetXml('2024');
        $parsed = simplexml_load_string($xml);
        $this->assertNotFalse($parsed);
        $parsed->registerXPathNamespace('ss', 'urn:schemas-microsoft-com:office:spreadsheet');

        $univRows = $parsed->xpath('//ss:Worksheet[@ss:Name="Kuesioner Univ"]//ss:Row');
        $this->assertNotEmpty($univRows);

        $rowsByNim = [];
        foreach ($univRows as $r) {
            $cells = [];
            foreach ($r->children('urn:schemas-microsoft-com:office:spreadsheet')->Cell as $cell) {
                $data = $cell->children('urn:schemas-microsoft-com:office:spreadsheet')->Data;
                $cells[] = (string) $data;
            }
            if (isset($cells[1]) && in_array($cells[1], ['72200001', '72200438'], true)) {
                $rowsByNim[$cells[1]] = $cells;
            }
        }

        // 72200001 (0% belum mengisi): kolom pertanyaan F8, F2A, F5a1, F5a2, F11 seluruhnya '-'
        $this->assertSame(['-', '-', '-', '-', '-'], array_slice($rowsByNim['72200001'], 6, 5));

        // 72200438 (sudah mengisi): F2A=Nama, F5a1=DI Yogyakarta, F5a2=Kota Yogyakarta, F11=Perusahaan swasta
        $this->assertSame(
            ['Bekerja (full time/part time)', 'Kenaz Manuel', 'DI Yogyakarta', 'Kota Yogyakarta', 'Perusahaan swasta'],
            array_slice($rowsByNim['72200438'], 6, 5)
        );
    }
}
