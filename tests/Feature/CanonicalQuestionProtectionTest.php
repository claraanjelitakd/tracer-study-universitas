<?php

namespace Tests\Feature;

use App\Models\Kuesioner;
use App\Models\KuesionerPertanyaan;
use App\Models\KuesionerSection;
use App\Models\KuesionerSectionPertanyaan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Menguji perlindungan kode pertanyaan kanonik dan pembatasan rute tulis Biro 3.
 */
class CanonicalQuestionProtectionTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private KuesionerSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superadmin = User::create([
            'username' => 'superadmin_canonical_test',
            'name' => 'Super Administrator',
            'password' => Hash::make('password123'),
            'role' => 'superadmin',
            'must_change_password' => false,
        ]);

        Kuesioner::create([
            'title' => 'Tracer Study 2026',
            'year' => 2026,
            'is_active' => true,
        ]);

        $this->section = KuesionerSection::create([
            'kode_section' => 'SEC_CANONICAL_1',
            'target' => 'univ',
            'judul' => 'Bagian Status Pekerjaan',
            'order' => 1,
            'is_active' => true,
        ]);
    }

    /**
     * Memastikan kode pertanyaan kanonik tidak dapat diubah kodenya, tetapi teksnya tetap bisa diperbarui.
     */
    public function test_canonical_question_code_cannot_be_renamed_but_text_can_be_updated(): void
    {
        $pertanyaan = KuesionerPertanyaan::create([
            'kode_pertanyaan' => 'F8',
            'teks_pertanyaan' => 'Jelaskan status Anda saat ini?',
            'tipe' => 'radio',
            'is_active' => true,
        ]);

        KuesionerSectionPertanyaan::create([
            'section_id' => $this->section->id,
            'pertanyaan_id' => $pertanyaan->id,
            'order' => 1,
            'wajib' => true,
            'tampil_di' => 'kuesioner',
        ]);

        // Upaya mengganti kode kanonik F8 harus ditolak
        $renameResponse = $this->actingAs($this->superadmin)->put(route('superadmin.pertanyaan.update', $pertanyaan->id), [
            'section_id' => $this->section->id,
            'kode_pertanyaan' => 'F8_UBAH',
            'subpertanyaan' => 'Jelaskan status Anda saat ini?',
            'type' => 'radio',
            'wajib' => true,
        ]);

        $renameResponse->assertSessionHasErrors('kode_pertanyaan');
        $this->assertDatabaseHas('kuesioner_pertanyaan', [
            'id' => $pertanyaan->id,
            'kode_pertanyaan' => 'F8',
        ]);

        // Pembaruan teks pertanyaan dengan kode tetap F8 harus berhasil
        $updateTextResponse = $this->actingAs($this->superadmin)->put(route('superadmin.pertanyaan.update', $pertanyaan->id), [
            'section_id' => $this->section->id,
            'kode_pertanyaan' => 'F8',
            'subpertanyaan' => 'Status pekerjaan Anda saat ini?',
            'type' => 'radio',
            'wajib' => true,
        ]);

        $updateTextResponse->assertSessionHasNoErrors();
        $this->assertDatabaseHas('kuesioner_pertanyaan', [
            'id' => $pertanyaan->id,
            'kode_pertanyaan' => 'F8',
            'teks_pertanyaan' => 'Status pekerjaan Anda saat ini?',
        ]);
    }

    /**
     * Memastikan pertanyaan kanonik tidak dapat dihapus sedangkan pertanyaan kustom tetap dapat dihapus.
     */
    public function test_canonical_question_cannot_be_deleted_while_custom_question_can(): void
    {
        $canonical = KuesionerPertanyaan::create([
            'kode_pertanyaan' => 'F6',
            'teks_pertanyaan' => 'Berapa perusahaan yang dilamar?',
            'tipe' => 'number',
            'is_active' => true,
        ]);

        $custom = KuesionerPertanyaan::create([
            'kode_pertanyaan' => 'CUSTOM_01',
            'teks_pertanyaan' => 'Pertanyaan tambahan opsional',
            'tipe' => 'text',
            'is_active' => true,
        ]);

        $deleteCanonical = $this->actingAs($this->superadmin)->delete(route('superadmin.pertanyaan.destroy', $canonical->id));
        $deleteCanonical->assertSessionHasErrors('message');
        $this->assertDatabaseHas('kuesioner_pertanyaan', ['id' => $canonical->id]);

        $deleteCustom = $this->actingAs($this->superadmin)->delete(route('superadmin.pertanyaan.destroy', $custom->id));
        $deleteCustom->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('kuesioner_pertanyaan', ['id' => $custom->id]);
    }

    /**
     * Memastikan rute tulis yang sudah dihapus dari Admin Biro 3 tidak lagi tersedia.
     */
    public function test_biro3_write_routes_are_removed(): void
    {
        $biro3 = User::create([
            'username' => 'biro3_readonly_test',
            'name' => 'Admin Biro 3',
            'password' => Hash::make('password123'),
            'role' => 'admin_biro3',
            'must_change_password' => false,
        ]);

        $this->actingAs($biro3)->post('/biro3/alumni/blast-email', [])->assertMethodNotAllowed();
        $this->actingAs($biro3)->get('/biro3/atasan')->assertNotFound();
    }
}
