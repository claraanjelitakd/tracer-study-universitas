<?php

namespace Tests\Feature;

use App\Models\Biodata;
use App\Models\DataAkademik;
use App\Models\LogActivity;
use App\Models\Perusahaan;
use App\Models\Prodi;
use App\Models\RefFakultas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AlumniPerusahaanHeadOfficeProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function createAlumniUser(string $nim = '72220001'): array
    {
        $fakultas = RefFakultas::firstOrCreate(
            ['kode_fakultas' => 'FTI'],
            ['nama_fakultas' => 'Teknologi Informasi']
        );

        $prodi = Prodi::firstOrCreate(
            ['kode_prodi' => '72'],
            [
                'nama_prodi' => 'Sistem Informasi',
                'kode_fakultas' => $fakultas->kode_fakultas,
                'jenjang' => 'S1',
            ]
        );

        $user = User::create([
            'name' => 'Alumni '.$nim,
            'email' => "alumni_{$nim}@example.com",
            'username' => $nim,
            'password' => Hash::make('password123'),
            'role' => 'alumni',
            'kode_prodi' => $prodi->kode_prodi,
            'must_change_password' => false,
        ]);

        $akademik = DataAkademik::create([
            'nim' => $nim,
            'nama' => 'Alumni '.$nim,
            'email_pribadi' => "alumni_{$nim}@example.com",
            'tanggal_lahir' => '2001-01-01',
            'jenis_kelamin' => 'Laki-laki',
            'kode_prodi' => $prodi->kode_prodi,
            'status_mahasiswa' => 'Lulus',
            'tahun_masuk' => 2022,
            'tahun_lulus' => 2026,
            'ip_kumulatif' => 3.85,
        ]);

        $biodata = Biodata::create([
            'user_id' => $user->id,
            'nim' => $nim,
            'nama' => 'Alumni '.$nim,
            'email_pribadi' => "alumni_{$nim}@example.com",
            'kode_prodi' => $prodi->kode_prodi,
            'data_akademik_id' => $akademik->id,
        ]);

        return [$user, $biodata];
    }

    /**
     * Uji data master head office yang terverifikasi tidak ditimpa langsung saat alumni menyimpan profil.
     */
    public function test_verified_head_office_company_cannot_be_overwritten_by_alumni_profile_save(): void
    {
        [$user, $biodata] = $this->createAlumniUser('72220001');

        $masterCompany = Perusahaan::create([
            'nama_perusahaan' => 'Dinas Komunikasi dan Informatika DIY',
            'status_verifikasi' => 'Terverifikasi',
            'alamat' => 'Jl. Brigjen Katamso No. 1, Yogyakarta',
            'homepage' => 'https://diskominfo.jogjaprov.go.id',
            'skala' => 'Regional/Lokal',
            'bentuk_perusahaan' => 'Instansi Pemerintah',
            'no_telp_fax' => '0274-563929',
            'kode_pos' => '55121',
        ]);

        $payload = [
            'nama_perusahaan' => 'Dinas Komunikasi dan Informatika DIY',
            'kategori_pekerjaan' => 'Pekerja',
            'company_alamat' => 'Alamat Palsu Mencoba Mengubah Master',
            'company_homepage' => 'https://hacker.com',
            'company_skala' => 'Internasional',
            'company_no_telp_fax' => '0899999999',
        ];

        $response = $this->actingAs($user)->post('/alumni/profile', $payload);

        $response->assertStatus(302);

        // Pastikan master company di database tetap utuh dan tidak ditimpa
        $masterCompany->refresh();
        $this->assertEquals('Jl. Brigjen Katamso No. 1, Yogyakarta', $masterCompany->alamat);
        $this->assertEquals('https://diskominfo.jogjaprov.go.id', $masterCompany->homepage);
        $this->assertEquals('Regional/Lokal', $masterCompany->skala);
        $this->assertEquals('0274-563929', $masterCompany->no_telp_fax);

        // Pastikan relasi biodata alumni tertaut ke perusahaan tersebut
        $biodata->refresh();
        $this->assertEquals($masterCompany->id, $biodata->perusahaan_id);
    }

    /**
     * Profil tetap dapat disimpan saat field master kantor pusat masih kosong.
     */
    public function test_profile_save_accepts_missing_locked_master_company_fields(): void
    {
        [$user, $biodata] = $this->createAlumniUser('72220003');

        $masterCompany = Perusahaan::create([
            'nama_perusahaan' => 'PT Master Belum Lengkap',
            'status_verifikasi' => 'Terverifikasi',
        ]);

        $response = $this->actingAs($user)->post('/alumni/profile', [
            'nama_perusahaan' => $masterCompany->nama_perusahaan,
            'kategori_pekerjaan' => 'Pekerja',
        ]);

        $response->assertRedirect();
        $this->assertSame($masterCompany->id, $biodata->fresh()->perusahaan_id);
        $this->assertNull($masterCompany->fresh()->bentuk_perusahaan);
    }

    /**
     * Memastikan bentuk_perusahaan otomatis disinkronkan dengan jenis_perusahaan (Opsi 1).
     */
    public function test_bentuk_perusahaan_automatically_synced_with_jenis_perusahaan(): void
    {
        $company = Perusahaan::create([
            'nama_perusahaan' => 'PT Sinkron Otomatis',
            'status_verifikasi' => 'Terverifikasi',
            'jenis_perusahaan' => 'Perusahaan swasta',
        ]);

        $this->assertSame('Perusahaan swasta', $company->fresh()->bentuk_perusahaan);
    }

    /**
     * Uji alumni dapat mengajukan usulan pembaruan data kantor pusat via request-update.
     */
    public function test_alumni_can_request_update_for_head_office_company(): void
    {
        [$user, $biodata] = $this->createAlumniUser('72220002');

        $masterCompany = Perusahaan::create([
            'nama_perusahaan' => 'PT Teknologi Jogja Istimewa',
            'status_verifikasi' => 'Terverifikasi',
            'alamat' => 'Jl. Gejayan No. 10',
            'homepage' => null,
            'no_telp_fax' => null,
        ]);

        $response = $this->actingAs($user)->postJson('/alumni/company/request-update', [
            'perusahaan_id' => $masterCompany->id,
            'nama_perusahaan' => 'PT Teknologi Jogja Istimewa',
            'jenis_lokasi' => 'Dalam Negeri',
            'kode_provinsi' => '34',
            'kode_kabupaten' => '3471',
            'jenis_perusahaan' => 'Perusahaan swasta',
            'bentuk_perusahaan' => 'Perusahaan Terbatas',
            'skala' => 'Nasional',
            'homepage' => 'https://teknojogja.co.id',
            'no_telp_fax' => '0274-888999',
            'alamat' => 'Jl. Gejayan No. 12 (Pindah Gedung Baru)',
            'kode_pos' => '55281',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
            ]);

        // Pastikan master company terverifikasi tidak langsung berubah
        $masterCompany->refresh();
        $this->assertNull($masterCompany->homepage);

        // Pastikan usulan tercatat di audit log activities dengan status pending terstruktur
        $this->assertDatabaseHas('log_activities', [
            'action' => 'REQUEST_UPDATE_PERUSAHAAN',
            'model_id' => $masterCompany->id,
            'user_id' => $user->id,
        ]);

        $log = LogActivity::where('action', 'REQUEST_UPDATE_PERUSAHAAN')
            ->where('model_id', (string) $masterCompany->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('pending', $log->new_values['status'] ?? null);
        $this->assertSame('https://teknojogja.co.id', $log->new_values['changes']['homepage'] ?? null);
    }

    /**
     * Memastikan Super Admin dapat memfilter dan menyetujui usulan pembaruan data perusahaan dari alumni.
     */
    public function test_superadmin_can_filter_and_approve_company_update_request(): void
    {
        [$alumni] = $this->createAlumniUser('72220010');

        $superadmin = User::create([
            'name' => 'Super Admin',
            'username' => 'superadmin_test',
            'email' => 'superadmin_test@ukdw.ac.id',
            'password' => Hash::make('password'),
            'role' => 'superadmin',
            'must_change_password' => false,
        ]);

        $masterCompany = Perusahaan::create([
            'nama_perusahaan' => 'PT Mitra Mandiri',
            'status_verifikasi' => 'Terverifikasi',
            'alamat' => 'Jl. Lama No. 1',
            'homepage' => null,
            'no_telp_fax' => null,
        ]);

        $this->actingAs($alumni)->postJson('/alumni/company/request-update', [
            'perusahaan_id' => $masterCompany->id,
            'alamat' => 'Jl. Baru No. 99',
            'homepage' => 'https://mitramandiri.co.id',
            'no_telp_fax' => '0274-555123',
        ])->assertOk();

        $log = LogActivity::where('action', 'REQUEST_UPDATE_PERUSAHAAN')
            ->where('model_id', (string) $masterCompany->id)
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($superadmin)
            ->get('/superadmin/perusahaan?status=update_request')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('stats.total_update_requests', 1)
                ->has('companies.data', 1)
                ->where('companies.data.0.id', $masterCompany->id)
                ->has('companies.data.0.pending_update_requests', 1)
            );

        $this->actingAs($superadmin)
            ->post("/superadmin/perusahaan/{$masterCompany->id}/update-requests/{$log->id}/approve")
            ->assertRedirect();

        $masterCompany->refresh();
        $this->assertSame('Jl. Baru No. 99', $masterCompany->alamat);
        $this->assertSame('https://mitramandiri.co.id', $masterCompany->homepage);
        $this->assertSame('0274-555123', $masterCompany->no_telp_fax);

        $log->refresh();
        $this->assertSame('approved', $log->new_values['status'] ?? null);
        $this->assertSame(0, $masterCompany->pendingUpdateRequests()->count());
    }

    /**
     * Memastikan Super Admin dapat menolak usulan pembaruan data perusahaan tanpa mengubah data master.
     */
    public function test_superadmin_can_reject_company_update_request(): void
    {
        [$alumni] = $this->createAlumniUser('72220011');

        $superadmin = User::create([
            'name' => 'Super Admin',
            'username' => 'superadmin_reject_test',
            'email' => 'superadmin_reject_test@ukdw.ac.id',
            'password' => Hash::make('password'),
            'role' => 'superadmin',
            'must_change_password' => false,
        ]);

        $masterCompany = Perusahaan::create([
            'nama_perusahaan' => 'PT Tetap Asli',
            'status_verifikasi' => 'Terverifikasi',
            'alamat' => 'Jl. Asli No. 5',
            'homepage' => 'https://asli.co.id',
        ]);

        $this->actingAs($alumni)->postJson('/alumni/company/request-update', [
            'perusahaan_id' => $masterCompany->id,
            'alamat' => 'Jl. Palsu No. 999',
            'homepage' => 'https://tidak-valid.example',
        ])->assertOk();

        $log = LogActivity::where('action', 'REQUEST_UPDATE_PERUSAHAAN')
            ->where('model_id', (string) $masterCompany->id)
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($superadmin)
            ->post("/superadmin/perusahaan/{$masterCompany->id}/update-requests/{$log->id}/reject", [
                'reason' => 'Website tidak valid.',
            ])
            ->assertRedirect();

        $masterCompany->refresh();
        $this->assertSame('Jl. Asli No. 5', $masterCompany->alamat);
        $this->assertSame('https://asli.co.id', $masterCompany->homepage);

        $log->refresh();
        $this->assertSame('rejected', $log->new_values['status'] ?? null);
        $this->assertSame(0, $masterCompany->pendingUpdateRequests()->count());
    }
}
