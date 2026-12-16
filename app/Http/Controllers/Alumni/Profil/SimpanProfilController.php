<?php

namespace App\Http\Controllers\Alumni\Profil;

use App\Http\Controllers\Controller;
use App\Mail\UndanganEvaluasiAtasanMail;
use App\Models\Atasan;
use App\Models\Biodata;
use App\Models\EvaluasiAtasan;
use App\Models\LogActivity;
use App\Models\Perusahaan;
use App\Services\Kuesioner\KuesionerSyncService;
use App\Services\Perusahaan\PerusahaanVerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * SimpanProfilController
 *
 * Fungsi: Menangani penyimpanan profil tracer alumni tanpa mengubah data referensi akademik.
 * Tujuan: Memisahkan logika penyimpanan dari logika penampilan data (Single Responsibility).
 */
class SimpanProfilController extends Controller
{
    /**
     * Menyimpan Perubahan Profil
     */
    public function simpanPerubahanProfil(Request $request)
    {
        $request->validate([
            'profile_answers' => ['nullable', 'array'],
            'profile_answer_custom' => ['nullable', 'array'],
            'nomor_telepon' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+() .-]{8,20}$/'],
            'email_pribadi' => ['nullable', 'email', 'max:100'],
            'alamat_saat_ini' => ['nullable', 'string', 'max:1000'],
            'kelurahan' => ['nullable', 'string', 'max:50'],
            'kecamatan' => ['nullable', 'string', 'max:50'],
            'kode_pos' => ['nullable', 'digits:5'],
            'divisi' => ['nullable', 'string', 'max:150'],
        ]);

        if ($request->hasFile('foto')) {
            $request->validate([
                'foto' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ]);
        }

        $pengguna = $request->user();
        $biodata = $pengguna->biodata;

        // Fix: batasi field yang diterima agar mencegah mass assignment
        $dataTervalidasi = $request->only([
            'profile_answers', 'profile_answer_custom',
            'nomor_telepon', 'email_pribadi', 'alamat_saat_ini',
            'kelurahan', 'kecamatan', 'kode_kabupaten', 'kode_provinsi', 'kode_pos',
            'instagram_url', 'facebook_url', 'linkedin_url', 'linkedin_username',
            'skills', 'experience',
            'kategori_pekerjaan', 'posisi_jabatan', 'posisi_wiraswasta', 'posisi_wiraswasta_lainnya',
            'bidang_pekerjaan', 'bidang_pekerjaan_lainnya', 'divisi',
            'pendidikan_tingkat', 'perguruan_tinggi', 'pendidikan_prodi',
            'gaji', 'jenis_pekerjaan',
            'nama', 'nama_perusahaan',
            'perusahaan_jenis_lokasi', 'company_jenis_lokasi',
            'perusahaan_kode_negara', 'company_kode_negara',
            'perusahaan_kode_provinsi', 'company_kode_provinsi',
            'perusahaan_kode_kabupaten', 'company_kode_kabupaten',
            'perusahaan_alamat', 'company_alamat',
            'perusahaan_kode_pos', 'company_kode_pos', 'zipcode',
            'perusahaan_skala', 'company_skala',
            'perusahaan_jenis_perusahaan', 'company_jenis_perusahaan',
            'perusahaan_jenis_perusahaan_lainnya', 'company_jenis_perusahaan_lainnya',
            'perusahaan_bentuk', 'company_bentuk',
            'perusahaan_homepage', 'company_homepage',
            'perusahaan_no_telp_fax', 'company_no_telp_fax',
            'nama_atasan', 'email_atasan', 'telepon_atasan',
            'foto',
        ]);

        $kategoriPekerjaan = ! empty($dataTervalidasi['kategori_pekerjaan']) ? $dataTervalidasi['kategori_pekerjaan'] : null;
        // Jika alumni memilih non-bekerja sekaligus mengisi studi lanjut, selaraskan status utama ke 'Melanjutkan Pendidikan'
        if (in_array($kategoriPekerjaan, ['Tidak Bekerja', 'Belum Bekerja', 'Belum Memungkinkan Bekerja'], true)
            && (! empty($dataTervalidasi['pendidikan_tingkat']) || ! empty($dataTervalidasi['perguruan_tinggi']) || ! empty($dataTervalidasi['pendidikan_prodi']))) {
            $kategoriPekerjaan = 'Melanjutkan Pendidikan';
        }
        $isNonWorkingCategory = in_array($kategoriPekerjaan, ['Tidak Bekerja', 'Mencari Kerja', 'Belum Bekerja', 'Belum Memungkinkan Bekerja', 'Melanjutkan Pendidikan'], true);

        // =========================================================================================
        // 2. TANGANI PERUSAHAAN (DALAM NEGERI VS LUAR NEGERI)
        // =========================================================================================
        $oldPerusahaanId = $biodata->perusahaan_id;
        $idPerusahaan = null;

        // Cek apakah alumni mengisi nama perusahaan pada FormKarier (hanya diproses jika status bekerja/wiraswasta)
        if (! $isNonWorkingCategory && ! empty($dataTervalidasi['nama_perusahaan'])) {
            $jenisLokasi = ! empty($dataTervalidasi['perusahaan_jenis_lokasi']) ? $dataTervalidasi['perusahaan_jenis_lokasi'] : (! empty($dataTervalidasi['company_jenis_lokasi']) ? $dataTervalidasi['company_jenis_lokasi'] : 'Dalam Negeri');
            $rawKodeNegara = ! empty($dataTervalidasi['perusahaan_kode_negara']) ? $dataTervalidasi['perusahaan_kode_negara'] : (! empty($dataTervalidasi['company_kode_negara']) ? $dataTervalidasi['company_kode_negara'] : null);
            $kodeNegara = 'ID';
            if ($jenisLokasi === 'Luar Negeri') {
                if (empty($rawKodeNegara)) {
                    throw ValidationException::withMessages([
                        'perusahaan_kode_negara' => 'Kode negara ISO wajib dipilih untuk perusahaan luar negeri.',
                    ]);
                }

                $kodeNegara = strtoupper((string) $rawKodeNegara);
            }

            $kodeProvinsi = $jenisLokasi === 'Luar Negeri'
                ? null
                : (! empty($dataTervalidasi['company_kode_provinsi']) ? $dataTervalidasi['company_kode_provinsi'] : (! empty($dataTervalidasi['perusahaan_kode_provinsi']) ? $dataTervalidasi['perusahaan_kode_provinsi'] : null));

            $kodeKabupaten = $jenisLokasi === 'Luar Negeri'
                ? null
                : (! empty($dataTervalidasi['company_kode_kabupaten']) ? $dataTervalidasi['company_kode_kabupaten'] : (! empty($dataTervalidasi['perusahaan_kode_kabupaten']) ? $dataTervalidasi['perusahaan_kode_kabupaten'] : null));

            $jenisPerusahaan = ! empty($dataTervalidasi['company_jenis_perusahaan']) ? $dataTervalidasi['company_jenis_perusahaan'] : (! empty($dataTervalidasi['perusahaan_jenis_perusahaan']) ? $dataTervalidasi['perusahaan_jenis_perusahaan'] : null);
            $jenisPerusahaanLainnya = ! empty($dataTervalidasi['company_jenis_perusahaan_lainnya']) ? $dataTervalidasi['company_jenis_perusahaan_lainnya'] : (! empty($dataTervalidasi['perusahaan_jenis_perusahaan_lainnya']) ? $dataTervalidasi['perusahaan_jenis_perusahaan_lainnya'] : null);
            $skala = ! empty($dataTervalidasi['company_skala']) ? $dataTervalidasi['company_skala'] : (! empty($dataTervalidasi['perusahaan_skala']) ? $dataTervalidasi['perusahaan_skala'] : null);
            $bentukPerusahaan = ! empty($dataTervalidasi['company_bentuk']) ? $dataTervalidasi['company_bentuk'] : (! empty($dataTervalidasi['perusahaan_bentuk']) ? $dataTervalidasi['perusahaan_bentuk'] : null);
            $noTelpFax = ! empty($dataTervalidasi['company_no_telp_fax']) ? $dataTervalidasi['company_no_telp_fax'] : (! empty($dataTervalidasi['perusahaan_no_telp_fax']) ? $dataTervalidasi['perusahaan_no_telp_fax'] : null);
            $homepage = ! empty($dataTervalidasi['company_homepage']) ? $dataTervalidasi['company_homepage'] : (! empty($dataTervalidasi['perusahaan_homepage']) ? $dataTervalidasi['perusahaan_homepage'] : null);
            $alamat = ! empty($dataTervalidasi['company_alamat']) ? $dataTervalidasi['company_alamat'] : (! empty($dataTervalidasi['perusahaan_alamat']) ? $dataTervalidasi['perusahaan_alamat'] : null);
            $kodePos = ! empty($dataTervalidasi['company_kode_pos']) ? $dataTervalidasi['company_kode_pos'] : (! empty($dataTervalidasi['perusahaan_kode_pos']) ? $dataTervalidasi['perusahaan_kode_pos'] : (! empty($dataTervalidasi['zipcode']) ? $dataTervalidasi['zipcode'] : null));

            $prodiIdPengaju = $pengguna?->kode_prodi ?? $biodata?->kode_prodi;
            $perusahaan = Perusahaan::firstOrCreate(
                ['nama_perusahaan' => $dataTervalidasi['nama_perusahaan']],
                [
                    'kode_provinsi' => $kodeProvinsi,
                    'kode_kabupaten' => $kodeKabupaten,
                    'alamat' => $alamat,
                    'kode_pos' => $kodePos,
                    'skala' => $skala ?: 'Nasional',
                    'bentuk_perusahaan' => $bentukPerusahaan,
                    'no_telp_fax' => $noTelpFax,
                    'homepage' => $homepage,
                    'jenis_perusahaan' => $jenisPerusahaan,
                    'jenis_perusahaan_lainnya' => $jenisPerusahaanLainnya,
                    'jenis_lokasi' => $jenisLokasi,
                    'kode_negara' => $kodeNegara,
                    'status_verifikasi' => 'Menunggu Verifikasi',
                    'created_by_user_id' => $pengguna?->id,
                    'created_by_kode_prodi' => $prodiIdPengaju,
                ]
            );

            // Data master head office yang berstatus Terverifikasi dikunci permanen
            // dan tidak boleh ditimpa langsung oleh alumni saat menyimpan profil.
            if ($perusahaan->status_verifikasi !== 'Terverifikasi') {
                $perusahaan->update([
                    'kode_provinsi' => $jenisLokasi === 'Luar Negeri' ? null : ($kodeProvinsi ?: $perusahaan->kode_provinsi),
                    'kode_kabupaten' => $jenisLokasi === 'Luar Negeri' ? null : ($kodeKabupaten ?: $perusahaan->kode_kabupaten),
                    'alamat' => $alamat ?: $perusahaan->alamat,
                    'kode_pos' => $kodePos ?: $perusahaan->kode_pos,
                    'skala' => $skala ?: $perusahaan->skala,
                    'bentuk_perusahaan' => $bentukPerusahaan ?: $perusahaan->bentuk_perusahaan,
                    'no_telp_fax' => $noTelpFax ?: $perusahaan->no_telp_fax,
                    'homepage' => $homepage ?: $perusahaan->homepage,
                    'jenis_perusahaan' => $jenisPerusahaan ?: $perusahaan->jenis_perusahaan,
                    'jenis_perusahaan_lainnya' => $jenisPerusahaanLainnya ?: $perusahaan->jenis_perusahaan_lainnya,
                    'jenis_lokasi' => $jenisLokasi,
                    'kode_negara' => $kodeNegara,
                ]);
            }
            $idPerusahaan = $perusahaan->id;
        }

        // =========================================================================================
        // 3. TANGANI DATA ATASAN (SUPERVISOR / AUTO-FILL OWNER)
        // =========================================================================================
        // Jangan menghapus relasi atasan hanya karena form parsial tidak membawa field atasan.
        $idAtasan = $isNonWorkingCategory ? null : $biodata->atasan_id;
        $posisiJabatan = ! empty($dataTervalidasi['posisi_jabatan']) ? $dataTervalidasi['posisi_jabatan'] : null;
        $posisiWiraswasta = ! empty($dataTervalidasi['posisi_wiraswasta']) ? $dataTervalidasi['posisi_wiraswasta'] : null;
        if ($posisiWiraswasta && str_contains(strtolower($posisiWiraswasta), 'lainnya') && ! empty($dataTervalidasi['posisi_wiraswasta_lainnya'])) {
            $posisiWiraswasta = $dataTervalidasi['posisi_wiraswasta_lainnya'];
        }
        $bidangPekerjaan = ! empty($dataTervalidasi['bidang_pekerjaan']) ? trim((string) $dataTervalidasi['bidang_pekerjaan']) : null;
        if ($bidangPekerjaan && str_contains(strtolower($bidangPekerjaan), 'lainnya')) {
            $bidangPekerjaan = ! empty($dataTervalidasi['bidang_pekerjaan_lainnya'])
                ? trim((string) $dataTervalidasi['bidang_pekerjaan_lainnya'])
                : null;
        }

        // Pastikan posisi saling eksklusif sesuai pilihan peran
        if ($kategoriPekerjaan === 'Pekerja') {
            $posisiWiraswasta = null;
        } elseif ($kategoriPekerjaan === 'Wiraswasta') {
            $posisiJabatan = null;
        }

        if ($isNonWorkingCategory) {
            $posisiJabatan = null;
            $posisiWiraswasta = null;
            $bidangPekerjaan = null;
            $idPerusahaan = null;
            $idAtasan = null;
        }

        $isOwnerOrFounder = ($kategoriPekerjaan === 'Wiraswasta') || ($posisiJabatan && in_array(strtolower((string) $posisiJabatan), [
            'owner',
            'founder',
            'wiraswasta',
            'wirausaha',
            'wiraswasta / wirausaha',
            'owner / founder',
        ]));

        $namaAtasan = ! empty($dataTervalidasi['nama_atasan']) ? $dataTervalidasi['nama_atasan'] : null;
        $emailAtasan = ! empty($dataTervalidasi['email_atasan']) ? $dataTervalidasi['email_atasan'] : null;
        $teleponAtasan = ! empty($dataTervalidasi['telepon_atasan']) ? $dataTervalidasi['telepon_atasan'] : null;

        // Jika alumni adalah Owner/Founder/Wiraswasta, otomatis isi data atasan dengan data diri alumni
        if ($isOwnerOrFounder) {
            $namaAtasan = $namaAtasan ?: ($dataTervalidasi['nama'] ?? $biodata->nama);
            $emailAtasan = $emailAtasan ?: ($dataTervalidasi['email_pribadi'] ?? ($biodata->email_pribadi ?? $biodata->email));
            $teleponAtasan = $teleponAtasan ?: ($dataTervalidasi['nomor_telepon'] ?? $biodata->nomor_telepon);
        }

        if (! $isNonWorkingCategory && (! empty($namaAtasan) || ! empty($emailAtasan) || ! empty($teleponAtasan))) {
            if ($biodata->atasan_id && $biodata->atasan) {
                $biodata->atasan->update([
                    'perusahaan_id' => $idPerusahaan ?: $biodata->atasan->perusahaan_id,
                    'nama' => $namaAtasan ?: $biodata->atasan->nama,
                    'email' => $emailAtasan ?: $biodata->atasan->email,
                    'telepon' => $teleponAtasan ?: $biodata->atasan->telepon,
                ]);
                $idAtasan = $biodata->atasan->id;
            } else {
                $atasan = Atasan::create([
                    'perusahaan_id' => $idPerusahaan,
                    'nama' => $namaAtasan ?: ($dataTervalidasi['nama'] ?? 'Atasan'),
                    'email' => $emailAtasan,
                    'telepon' => $teleponAtasan,
                ]);
                $idAtasan = $atasan->id;
            }

        }

        // Gaji / Take Home Pay (bersihkan karakter non-digit dan simpan nominal murni)
        $gajiNominal = null;
        if (isset($dataTervalidasi['gaji']) && $dataTervalidasi['gaji'] !== '' && $dataTervalidasi['gaji'] !== null) {
            $rawGaji = (string) $dataTervalidasi['gaji'];
            if (preg_match('/^\d+(\.\d{1,2})?$/', $rawGaji)) {
                $gajiInt = (int) round((float) $rawGaji);
            } else {
                $rawGaji = preg_replace('/[.,]\d{2}$/', '', $rawGaji);
                $cleanGaji = preg_replace('/[^0-9]/', '', $rawGaji);
                $gajiInt = (int) $cleanGaji;
            }

            if ($gajiInt > 0 && $gajiInt < 1000) {
                return back()->withErrors([
                    'gaji' => 'Nominal rata-rata pendapatan minimal ribuan (minimal Rp 1.000) atau kosongkan kolom ini jika tidak berkenan membagikan nominal.',
                ]);
            }
            $gajiNominal = $gajiInt > 0 ? $gajiInt : null;
        }

        // Sinkronkan email pengguna pada tabel users jika email pribadi diisi
        if (! empty($dataTervalidasi['email_pribadi'])) {
            $pengguna->update([
                'email' => $dataTervalidasi['email_pribadi'],
            ]);
        }

        // =========================================================================================
        // 6. UPDATE PROFIL BIODATA ALUMNI UTAMA (BEBAS DUPLIKASI DATA AKADEMIK)
        // =========================================================================================
        $biodata->update([
            'nomor_telepon' => ! empty($dataTervalidasi['nomor_telepon']) ? $dataTervalidasi['nomor_telepon'] : null,
            'email_pribadi' => ! empty($dataTervalidasi['email_pribadi']) ? $dataTervalidasi['email_pribadi'] : null,
            'alamat_saat_ini' => ! empty($dataTervalidasi['alamat_saat_ini']) ? $dataTervalidasi['alamat_saat_ini'] : null,
            'kelurahan' => ! empty($dataTervalidasi['kelurahan']) ? $dataTervalidasi['kelurahan'] : null,
            'kecamatan' => ! empty($dataTervalidasi['kecamatan']) ? $dataTervalidasi['kecamatan'] : null,
            'kode_kabupaten' => ! empty($dataTervalidasi['kode_kabupaten']) ? $dataTervalidasi['kode_kabupaten'] : null,
            'kode_provinsi' => $dataTervalidasi['kode_provinsi'] ?? null,
            'kode_pos' => ! empty($dataTervalidasi['kode_pos']) ? $dataTervalidasi['kode_pos'] : null,
            'instagram_url' => ! empty($dataTervalidasi['instagram_url']) ? $dataTervalidasi['instagram_url'] : null,
            'facebook_url' => ! empty($dataTervalidasi['facebook_url']) ? $dataTervalidasi['facebook_url'] : null,
            'linkedin_url' => ! empty($dataTervalidasi['linkedin_url']) ? $dataTervalidasi['linkedin_url'] : null,
            'linkedin_username' => ! empty($dataTervalidasi['linkedin_username']) ? $dataTervalidasi['linkedin_username'] : null,
            'skills' => ! empty($dataTervalidasi['skills']) ? $dataTervalidasi['skills'] : null,
            'experience' => ! empty($dataTervalidasi['experience']) ? $dataTervalidasi['experience'] : null,
            'kategori_pekerjaan' => $kategoriPekerjaan,
            'posisi_jabatan' => $posisiJabatan,
            'bidang_pekerjaan' => $isNonWorkingCategory ? null : $bidangPekerjaan,
            'divisi' => $isNonWorkingCategory ? null : (! empty($dataTervalidasi['divisi']) ? trim((string) $dataTervalidasi['divisi']) : null),
            'posisi_wiraswasta' => $posisiWiraswasta,
            'pendidikan_tingkat' => ! empty($dataTervalidasi['pendidikan_tingkat']) ? $dataTervalidasi['pendidikan_tingkat'] : null,
            'perguruan_tinggi' => ! empty($dataTervalidasi['perguruan_tinggi']) ? $dataTervalidasi['perguruan_tinggi'] : null,
            'pendidikan_prodi' => ! empty($dataTervalidasi['pendidikan_prodi']) ? $dataTervalidasi['pendidikan_prodi'] : null,
            'gaji' => $isNonWorkingCategory ? null : ($gajiNominal !== null ? $gajiNominal : null),
            'jenis_pekerjaan' => ! empty($dataTervalidasi['jenis_pekerjaan']) ? $dataTervalidasi['jenis_pekerjaan'] : (! empty($dataTervalidasi['company_jenis_perusahaan']) ? $dataTervalidasi['company_jenis_perusahaan'] : (! empty($dataTervalidasi['perusahaan_jenis_perusahaan']) ? $dataTervalidasi['perusahaan_jenis_perusahaan'] : null)),
            'perusahaan_id' => $idPerusahaan,
            'atasan_id' => $idAtasan,
        ]);

        PerusahaanVerificationService::cleanupAbandonedPendingCompany($oldPerusahaanId, $idPerusahaan);

        // Tangani unggah foto profil mandiri (jika ada file diunggah)
        // TODO: Migrasi penyimpanan foto dari public_path ke storage disk agar bisa dikontrol aksesnya
        if ($request->hasFile('foto')) {
            $fotoFile = $request->file('foto');
            if ($fotoFile->isValid()) {
                $dir = public_path('uploads/profile');
                if (! file_exists($dir)) {
                    mkdir($dir, 0755, true);
                }
                $safeNim = preg_replace('/[^a-zA-Z0-9_-]/', '', $biodata->nim ?: 'alumni');
                $filename = "profile_{$safeNim}_".Str::uuid().'.'.$fotoFile->extension();
                $fotoFile->move($dir, $filename);
                $biodata->update(['foto' => "/uploads/profile/{$filename}"]);
            }
        }

        $biodata->refresh();

        // Rekam rekam jejak aktivitas (Audit Trail)
        LogActivity::record(
            'UPDATE_PROFIL_ALUMNI',
            "Alumni {$pengguna->name} ({$biodata->nim}) memperbarui data profil & kontak pribadi.",
            $biodata
        );

        // Sinkronisasi otomatis ke tabel tracer kuesioner
        KuesionerSyncService::syncProfileResponses($biodata);
        KuesionerSyncService::syncDynamicProfileResponses(
            $biodata,
            $dataTervalidasi['profile_answers'] ?? [],
            $dataTervalidasi['profile_answer_custom'] ?? []
        );

        return redirect()->back()->with('success', 'Profil biodata berhasil diperbarui.');
    }

    /**
     * Mengirimkan email undangan kuesioner evaluasi atasan secara manual oleh alumni atau administrator.
     */
    public function kirimEmailAtasan(Request $request)
    {
        $user = $request->user();
        $biodata = null;

        if (in_array($user->role, ['superadmin', 'admin_fakultas', 'admin_prodi', 'admin_biro3'])) {
            $biodataId = $request->input('biodata_id') ?? $request->input('alumni_id');
            if ($biodataId) {
                $biodata = Biodata::with(['perusahaan', 'atasan', 'prodi.fakultas', 'dataAkademik'])->find($biodataId);
            }

            if (! $biodata) {
                return redirect()->back()->with('error', 'Data biodata alumni tidak ditemukan.');
            }

            // Validasi otorisasi lingkup peran admin
            if ($user->role === 'admin_prodi' && $user->kode_prodi) {
                if ((string) $biodata->kode_prodi !== (string) $user->kode_prodi) {
                    abort(403, 'Anda tidak memiliki akses ke data alumni program studi ini.');
                }
            } elseif ($user->role === 'admin_fakultas' && $user->kode_fakultas) {
                if ((string) $biodata->prodi?->kode_fakultas !== (string) $user->kode_fakultas) {
                    abort(403, 'Anda tidak memiliki akses ke data alumni fakultas ini.');
                }
            }
        } else {
            $biodata = $user->biodata;
        }

        if (! $biodata) {
            return redirect()->back()->with('error', 'Data biodata alumni tidak ditemukan.');
        }

        $emailAtasan = $request->input('email_atasan') ?: ($biodata->atasan?->email ?: null);
        $namaAtasan = $request->input('nama_atasan') ?: ($biodata->atasan?->nama ?: 'Atasan');
        $teleponAtasan = $request->input('telepon_atasan') ?: ($biodata->atasan?->telepon ?: null);

        if (! $emailAtasan || ! filter_var($emailAtasan, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->with('error', 'Alamat email atasan belum diisi atau format tidak valid. Mohon lengkapi pada form atasan terlebih dahulu.');
        }

        [$biodata, $evaluasi] = DB::transaction(function () use ($biodata, $emailAtasan, $namaAtasan, $teleponAtasan): array {
            $lockedBiodata = Biodata::with(['perusahaan', 'atasan', 'dataAkademik'])
                ->whereKey($biodata->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBiodata->atasan) {
                $lockedBiodata->atasan->update([
                    'perusahaan_id' => $lockedBiodata->perusahaan_id ?: $lockedBiodata->atasan->perusahaan_id,
                    'nama' => $namaAtasan,
                    'email' => $emailAtasan,
                    'telepon' => $teleponAtasan,
                ]);
            } else {
                $atasan = Atasan::create([
                    'perusahaan_id' => $lockedBiodata->perusahaan_id,
                    'nama' => $namaAtasan,
                    'email' => $emailAtasan,
                    'telepon' => $teleponAtasan,
                ]);
                $lockedBiodata->update(['atasan_id' => $atasan->id]);
                $lockedBiodata->setRelation('atasan', $atasan);
            }

            $evaluasi = EvaluasiAtasan::where('biodata_id', $lockedBiodata->id)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($evaluasi?->is_submitted) {
                throw ValidationException::withMessages([
                    'email_atasan' => 'Evaluasi atasan sudah dikirim. Token sebelumnya sudah tidak berlaku.',
                ]);
            }

            if (! $evaluasi) {
                $evaluasi = EvaluasiAtasan::create([
                    'biodata_id' => $lockedBiodata->id,
                    'perusahaan_id' => $lockedBiodata->perusahaan_id,
                    'atasan_id' => $lockedBiodata->atasan_id,
                    'token' => Str::random(40),
                ]);
            } else {
                $evaluasi->update([
                    'perusahaan_id' => $lockedBiodata->perusahaan_id,
                    'atasan_id' => $lockedBiodata->atasan_id,
                    'token' => $evaluasi->token ?: Str::random(40),
                ]);
            }

            return [$lockedBiodata->fresh(['perusahaan', 'atasan', 'dataAkademik']), $evaluasi->fresh()];
        });

        try {
            Mail::to($emailAtasan)->queue(new UndanganEvaluasiAtasanMail($biodata, $evaluasi));
            Log::info("Email evaluasi atasan diantrekan ke antrean latar belakang: {$emailAtasan} | Alumni: {$biodata->nama} (NIM: {$biodata->nim}) | Evaluasi ID: {$evaluasi->id}");

            return redirect()->back()->with('success', "Email undangan evaluasi berhasil diproses dan dikirimkan ke atasan ({$emailAtasan}).");
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim email evaluasi ke atasan: '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal mengirim email: '.$e->getMessage());
        }
    }

    /**
     * Menyimpan Perusahaan Baru Langsung dari Modal Pop-up Tambah Perusahaan
     */
    public function tambahPerusahaanBaru(Request $request)
    {
        $jenisLokasi = $request->input('jenis_lokasi', 'Dalam Negeri');

        $rules = [
            'nama_perusahaan' => 'required|string|max:255',
            'jenis_lokasi' => 'nullable|string|in:Dalam Negeri,Luar Negeri',
            'kode_negara' => $jenisLokasi === 'Luar Negeri' ? 'required|string|size:2|not_in:ID|exists:ref_negara,kode_negara' : 'nullable|size:2|exists:ref_negara,kode_negara',
            'kode_provinsi' => 'nullable|exists:propinsi,kode_provinsi',
            'kode_kabupaten' => $jenisLokasi === 'Luar Negeri' ? 'nullable|exists:kabupaten,kode_kabupaten' : 'required|exists:kabupaten,kode_kabupaten',
            'kode_pos' => 'nullable|string|max:15',
            'alamat' => 'nullable|string',
            'skala' => 'nullable|string',
            'sektor' => 'nullable|string|max:100',
            'bentuk_perusahaan' => 'nullable|string|max:100',
            'jumlah_pegawai' => 'nullable|string|max:60',
            'no_telp_fax' => 'nullable|string|max:100',
            'homepage' => 'nullable|string|max:150',
            'jenis_perusahaan' => 'nullable|string|max:50',
            'jenis_perusahaan_lainnya' => 'nullable|string|max:150',
        ];

        $messages = [
            'nama_perusahaan.required' => 'Nama perusahaan wajib diisi.',
            'kode_kabupaten.required' => 'Kabupaten/Kota perusahaan wajib dipilih untuk lokasi Dalam Negeri.',
            'kode_negara.required' => 'Kode negara wajib dipilih untuk lokasi Luar Negeri.',
            'kode_negara.not_in' => 'Kode ID tidak dapat dipilih untuk lokasi Luar Negeri.',
            'kode_negara.exists' => 'Kode negara yang dipilih tidak terdaftar dalam master data negara resmi dunia.',
        ];

        $validated = $request->validate($rules, $messages);

        $kodeProvinsi = $jenisLokasi === 'Luar Negeri' ? null : ($validated['kode_provinsi'] ?? null);
        $kodeKabupaten = $jenisLokasi === 'Luar Negeri' ? null : ($validated['kode_kabupaten'] ?? null);
        $kodeNegara = $jenisLokasi === 'Luar Negeri' ? strtoupper($validated['kode_negara']) : 'ID';

        $user = Auth::user();
        $biodata = $user?->biodata;
        $prodiIdPengaju = $user?->kode_prodi ?? $biodata?->kode_prodi;

        $perusahaan = Perusahaan::create([
            'nama_perusahaan' => $validated['nama_perusahaan'],
            'jenis_lokasi' => $jenisLokasi,
            'kode_negara' => $kodeNegara,
            'kode_provinsi' => $kodeProvinsi,
            'kode_kabupaten' => $kodeKabupaten,
            'alamat' => $validated['alamat'] ?? null,
            'kode_pos' => $validated['kode_pos'] ?? null,
            'skala' => $validated['skala'] ?? ($jenisLokasi === 'Luar Negeri' ? 'Internasional' : 'Lokal'),
            'sektor' => $validated['sektor'] ?? null,
            'bentuk_perusahaan' => $validated['bentuk_perusahaan'] ?? $validated['jenis_perusahaan'] ?? null,
            'jumlah_pegawai' => $validated['jumlah_pegawai'] ?? null,
            'no_telp_fax' => $validated['no_telp_fax'] ?? null,
            'homepage' => $validated['homepage'] ?? null,
            'jenis_perusahaan' => $validated['jenis_perusahaan'] ?? null,
            'jenis_perusahaan_lainnya' => $validated['jenis_perusahaan_lainnya'] ?? null,
            'status_verifikasi' => 'Menunggu Verifikasi',
            'created_by_user_id' => $user?->id,
            'created_by_kode_prodi' => $prodiIdPengaju,
        ]);

        if ($user?->role === 'alumni' && $biodata) {
            $oldPerusahaanId = $biodata->perusahaan_id;
            $biodata->update(['perusahaan_id' => $perusahaan->id]);
            PerusahaanVerificationService::cleanupAbandonedPendingCompany($oldPerusahaanId, $perusahaan->id);
        }

        return response()->json([
            'success' => true,
            'message' => 'Perusahaan berhasil ditambahkan ke database! Status: Menunggu Verifikasi.',
            'perusahaan' => $perusahaan,
            'company' => $perusahaan,
        ]);
    }

    /**
     * Mengajukan Usulan Pembaruan Data Kantor Pusat Perusahaan (Request Update Head Office)
     *
     * Usulan mencakup seluruh atribut kanonik perusahaan dan dicatat ke tabel log_activities
     * agar administrator dapat meninjau tanpa langsung merusak data master yang sudah terverifikasi.
     */
    public function usulkanPembaruanPerusahaan(Request $request)
    {
        $validated = $request->validate([
            'perusahaan_id' => 'required|exists:perusahaan,id',
            'nama_perusahaan' => 'nullable|string|max:255',
            'jenis_lokasi' => 'nullable|in:Dalam Negeri,Luar Negeri',
            'kode_negara' => 'nullable|string|max:10',
            'kode_provinsi' => 'nullable|string|max:10',
            'kode_kabupaten' => 'nullable|string|max:10',
            'jenis_perusahaan' => 'nullable|string|max:100',
            'jenis_perusahaan_lainnya' => 'nullable|string|max:150',
            'bentuk_perusahaan' => 'nullable|string|max:100',
            'skala' => 'nullable|string|max:100',
            'alamat' => 'nullable|string|max:500',
            'kode_pos' => 'nullable|string|max:20',
            'no_telp_fax' => 'nullable|string|max:100',
            'homepage' => 'nullable|string|max:150',
        ]);

        $perusahaan = Perusahaan::findOrFail($validated['perusahaan_id']);
        $user = Auth::user();

        $detailUsulan = array_filter([
            'nama_perusahaan' => $validated['nama_perusahaan'] ?? null,
            'jenis_lokasi' => $validated['jenis_lokasi'] ?? null,
            'kode_negara' => $validated['kode_negara'] ?? null,
            'kode_provinsi' => $validated['kode_provinsi'] ?? null,
            'kode_kabupaten' => $validated['kode_kabupaten'] ?? null,
            'jenis_perusahaan' => $validated['jenis_perusahaan'] ?? null,
            'jenis_perusahaan_lainnya' => $validated['jenis_perusahaan_lainnya'] ?? null,
            'bentuk_perusahaan' => $validated['bentuk_perusahaan'] ?? $validated['jenis_perusahaan'] ?? null,
            'skala' => $validated['skala'] ?? null,
            'alamat' => $validated['alamat'] ?? null,
            'kode_pos' => $validated['kode_pos'] ?? null,
            'no_telp_fax' => $validated['no_telp_fax'] ?? null,
            'homepage' => $validated['homepage'] ?? null,
        ], fn ($val) => ! is_null($val) && $val !== '');

        $oldSnapshot = $perusahaan->only(array_keys($detailUsulan));

        LogActivity::record(
            'REQUEST_UPDATE_PERUSAHAAN',
            "Alumni '{$user->name}' ({$user->username}) mengusulkan pembaruan data kantor pusat '{$perusahaan->nama_perusahaan}'.",
            $perusahaan,
            $oldSnapshot,
            [
                'status' => 'pending',
                'changes' => $detailUsulan,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => "Usulan pembaruan data kantor pusat '{$perusahaan->nama_perusahaan}' berhasil diajukan dan akan ditinjau oleh administrator.",
            'detail_usulan' => $detailUsulan,
        ]);
    }
}
