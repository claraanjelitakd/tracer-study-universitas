<?php

namespace App\Http\Controllers\SuperAdmin\Perusahaan;

use App\Http\Controllers\Controller;
use App\Models\Kabupaten;
use App\Models\LogActivity;
use App\Models\Perusahaan;
use App\Models\Prodi;
use App\Models\Propinsi;
use App\Models\RefNegara;
use App\Services\Alumni\AdminAlumniProfileService;
use App\Services\Perusahaan\PerusahaanVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Controller Verifikasi & Approval Perusahaan untuk Super Administrator (Otoritas Tertinggi Segenap Prodi).
 */
class VerifikasiPerusahaanSuperAdminController extends Controller
{
    /**
     * Inisialisasi controller dengan menyuntikkan layanan verifikasi perusahaan.
     *
     * @param  PerusahaanVerificationService  $verificationService  Layanan logika verifikasi dan penggantian perusahaan.
     */
    public function __construct(
        protected PerusahaanVerificationService $verificationService
    ) {}

    /**
     * Menampilkan daftar pengajuan perusahaan alumni untuk disetujui/diverifikasi oleh Superadmin.
     */
    public function index(Request $request): Response
    {
        $user = Auth::user();

        $filters = [
            'search' => $request->query('search', ''),
            'scope' => $request->query('scope', 'all'), // 'all' atau 'prodi'
            'kode_prodi' => $request->query('kode_prodi', ''),
            'status' => $request->query('status', 'all'),
            'kode_negara' => $request->query('kode_negara', ''),
            'kode_provinsi' => $request->query('kode_provinsi', ''),
            'kode_kabupaten' => $request->query('kode_kabupaten', ''),
            'per_page' => (int) $request->query('per_page', 10),
        ];

        $prodis = Prodi::select('kode_prodi', 'nama_prodi')
            ->orderBy('nama_prodi')
            ->get();

        $query = Perusahaan::query()
            ->with([
                'propinsi',
                'kabupaten',
                'creator:id,name,role,username',
                'creator.biodata.prodi:kode_prodi,nama_prodi',
                'creator.biodata.dataAkademik:nim,nama,tahun_lulus,angkatan_masuk',
                'createdProdi:kode_prodi,nama_prodi',
                'latestVerificationLog.user:id,name,role,username',
                'biodata' => function ($q) {
                    $q->select('id', 'user_id', 'nim', 'kode_prodi', 'posisi_jabatan', 'kategori_pekerjaan', 'perusahaan_id')
                        ->with(['dataAkademik:nim,nama,tahun_lulus,angkatan_masuk', 'prodi:kode_prodi,nama_prodi']);
                },
            ])
            ->withCount('biodata');

        if (! empty($filters['kode_prodi'])) {
            $prodiId = $filters['kode_prodi'];
            $scope = $filters['scope'] ?? 'all';

            if ($scope === 'pengusul') {
                $query->where(function ($q) use ($prodiId) {
                    $q->where('created_by_kode_prodi', $prodiId)
                        ->orWhereHas('creator', fn ($u) => $u->where('kode_prodi', $prodiId));
                });
            } elseif ($scope === 'pekerja') {
                $query->whereHas('biodata', fn ($b) => $b->where('kode_prodi', $prodiId));
            } else {
                // 'all' atau 'prodi': cocok jika menjadi pengusul atau ada alumni yang bekerja di sini
                $query->where(function ($q) use ($prodiId) {
                    $q->where('created_by_kode_prodi', $prodiId)
                        ->orWhereHas('biodata', fn ($b) => $b->where('kode_prodi', $prodiId))
                        ->orWhereHas('creator', fn ($u) => $u->where('kode_prodi', $prodiId));
                });
            }
        }

        if ($filters['status'] !== 'all') {
            $query->where('status_verifikasi', $filters['status']);
        }

        if (! empty($filters['kode_negara']) && $filters['kode_negara'] !== 'all') {
            if ($filters['kode_negara'] === 'Luar Negeri') {
                $query->where(function ($nq) {
                    $nq->where('jenis_lokasi', 'Luar Negeri')
                        ->orWhere(function ($sub) {
                            $sub->whereNotNull('kode_negara')
                                ->where('kode_negara', '!=', 'ID');
                        });
                });
            } elseif ($filters['kode_negara'] === 'ID') {
                $query->where(function ($nq) {
                    $nq->where('jenis_lokasi', 'Dalam Negeri')
                        ->orWhere('kode_negara', 'ID')
                        ->orWhereNull('kode_negara');
                });
            } else {
                $query->where('kode_negara', $filters['kode_negara']);
            }
        }

        if (! empty($filters['kode_provinsi'])) {
            $query->where('kode_provinsi', $filters['kode_provinsi']);
        }

        if (! empty($filters['kode_kabupaten'])) {
            $query->where('kode_kabupaten', $filters['kode_kabupaten']);
        }

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('nama_perusahaan', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%")
                    ->orWhereHas('propinsi', fn ($p) => $p->where('nama_provinsi', 'like', "%{$search}%"))
                    ->orWhereHas('kabupaten', fn ($k) => $k->where('nama_kabupaten', 'like', "%{$search}%"))
                    ->orWhereHas('biodata', fn ($b) => $b->where('nim', 'like', "%{$search}%")->orWhereHas('dataAkademik', fn ($da) => $da->where('nama', 'like', "%{$search}%")))
                    ->orWhereHas('creator', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('username', 'like', "%{$search}%"));
            });
        }

        $companies = $query->latest('updated_at')->paginate($filters['per_page'])->withQueryString();

        // Normalisasi data relasi pengusul biodata tanpa kalkulasi kemiripan berat di setiap muat halaman (AJAX on-demand).
        $companies->getCollection()->transform(function ($company) {
            if ($company->biodata->isEmpty() && $company->creator && $company->creator->biodata) {
                $company->setRelation('biodata', collect([$company->creator->biodata]));
                if (($company->biodata_count ?? 0) === 0) {
                    $company->biodata_count = 1;
                }
            }

            return $company;
        });

        $this->verificationService->attachLinkedInReference($companies->getCollection());

        $propinsis = Propinsi::select('kode_provinsi', 'nama_provinsi')->orderBy('nama_provinsi')->get();
        $kabupatens = ! empty($filters['kode_provinsi'])
            ? Kabupaten::where('kode_provinsi', $filters['kode_provinsi'])->select('kode_kabupaten', 'kode_provinsi', 'nama_kabupaten')->orderBy('nama_kabupaten')->get()
            : [];
        $negaras = RefNegara::select('kode_negara', 'nama_negara')->orderBy('nama_negara')->get();
        $distinctNegaras = Perusahaan::whereNotNull('kode_negara')
            ->where('kode_negara', '!=', '')
            ->distinct()
            ->pluck('kode_negara')
            ->filter()
            ->sort()
            ->values();

        return Inertia::render('SuperAdmin/Perusahaan/Index', [
            'user' => $user,
            'role' => 'superadmin',
            'basePath' => '/superadmin/perusahaan',
            'dashboardPath' => '/superadmin/dashboard',
            'canCreate' => true,
            'prodis' => $prodis,
            'companies' => $companies,
            'propinsis' => $propinsis,
            'kabupatens' => $kabupatens,
            'negaras' => $negaras,
            'filterNegaras' => $distinctNegaras,
            'filters' => $filters,
            'stats' => $this->buildStats(),
            'refOptions' => AdminAlumniProfileService::getRefOptions(),
        ]);
    }

    /**
     * Menambahkan institusi / perusahaan baru langsung ke master data terverifikasi universitas.
     */
    public function store(Request $request): RedirectResponse
    {
        $jenisLokasi = $request->input('jenis_lokasi', 'Dalam Negeri');

        $rules = [
            'nama_perusahaan' => 'required|string|max:255',
            'jenis_lokasi' => 'required|string|in:Dalam Negeri,Luar Negeri',
            'kode_negara' => $jenisLokasi === 'Luar Negeri' ? 'required|string|size:2|not_in:ID|exists:ref_negara,kode_negara' : 'nullable|size:2|exists:ref_negara,kode_negara',
            'kode_provinsi' => $jenisLokasi === 'Dalam Negeri' ? 'nullable|exists:propinsi,kode_provinsi' : 'nullable',
            'kode_kabupaten' => $jenisLokasi === 'Dalam Negeri' ? 'nullable|exists:kabupaten,kode_kabupaten' : 'nullable',
            'alamat' => 'nullable|string|max:500',
            'kode_pos' => 'nullable|string|max:15',
            'skala' => 'nullable|string|in:Lokal,Regional/Lokal,Nasional,Internasional',
            'jenis_perusahaan' => 'nullable|string|max:100',
            'jenis_perusahaan_lainnya' => 'nullable|string|max:150',
            'sektor' => 'nullable|string|max:100',
            'bentuk_perusahaan' => 'nullable|string|max:60',
            'jumlah_pegawai' => 'nullable|string|max:60',
            'homepage' => 'nullable|string|max:255',
            'no_telp_fax' => 'nullable|string|max:100',
        ];

        $messages = [
            'nama_perusahaan.required' => 'Nama perusahaan / institusi wajib diisi.',
            'kode_negara.required' => 'Kode negara wajib dipilih untuk instansi luar negeri.',
        ];

        $validated = $request->validate($rules, $messages);

        $perusahaan = Perusahaan::create([
            'nama_perusahaan' => $validated['nama_perusahaan'],
            'jenis_lokasi' => $jenisLokasi,
            'kode_negara' => $jenisLokasi === 'Luar Negeri' ? strtoupper($validated['kode_negara']) : 'ID',
            'kode_provinsi' => $jenisLokasi === 'Dalam Negeri' ? ($validated['kode_provinsi'] ?? null) : null,
            'kode_kabupaten' => $jenisLokasi === 'Dalam Negeri' ? ($validated['kode_kabupaten'] ?? null) : null,
            'alamat' => $validated['alamat'] ?? null,
            'kode_pos' => $validated['kode_pos'] ?? null,
            'skala' => $validated['skala'] ?? ($jenisLokasi === 'Luar Negeri' ? 'Internasional' : 'Nasional'),
            'jenis_perusahaan' => $validated['jenis_perusahaan'] ?? null,
            'jenis_perusahaan_lainnya' => $validated['jenis_perusahaan_lainnya'] ?? null,
            'sektor' => $validated['sektor'] ?? null,
            'bentuk_perusahaan' => $validated['bentuk_perusahaan'] ?? $validated['jenis_perusahaan'] ?? null,
            'jumlah_pegawai' => $validated['jumlah_pegawai'] ?? null,
            'homepage' => $validated['homepage'] ?? null,
            'no_telp_fax' => $validated['no_telp_fax'] ?? null,
            'status_verifikasi' => 'Terverifikasi',
            'created_by_user_id' => Auth::id(),
        ]);

        // Fix: tambahkan LogActivity yang sebelumnya tidak ada (konsistensi dengan Admin Prodi & Fakultas)
        LogActivity::record(
            'CREATE_PERUSAHAAN_SUPERADMIN',
            "Super Admin menambahkan perusahaan terverifikasi: {$perusahaan->nama_perusahaan} (ID: {$perusahaan->id})",
            null,
            null,
            $perusahaan->toArray()
        );

        return redirect()->back()->with('success', "Institusi \"{$perusahaan->nama_perusahaan}\" berhasil ditambahkan ke master data resmi universitas.");
    }

    /**
     * Setujui perusahaan baru yang diinputkan oleh alumni (Verifikasi Langsung).
     */
    public function verify(int $id): RedirectResponse
    {
        $company = Perusahaan::findOrFail($id);

        $this->verificationService->verifyDirectly($company);

        return redirect()->back()->with('success', "Perusahaan \"{$company->nama_perusahaan}\" berhasil diverifikasi menjadi master data.");
    }

    /**
     * Mengganti perusahaan pengajuan alumni dengan master perusahaan terverifikasi (Auto Replace).
     */
    public function replace(Request $request, int $id): RedirectResponse
    {
        $pendingCompany = Perusahaan::findOrFail($id);

        $validated = $request->validate([
            'target_company_id' => 'required|exists:perusahaan,id',
        ]);

        $verifiedCompany = Perusahaan::where('id', $validated['target_company_id'])
            ->where('status_verifikasi', 'Terverifikasi')
            ->firstOrFail();

        $result = $this->verificationService->replaceCompany($pendingCompany, $verifiedCompany);

        return redirect()->back()->with('success', "Perusahaan berhasil disetujui & digantikan dengan \"{$result['replaced_name']}\". Data {$result['affected_count']} alumni otomatis disesuaikan.");
    }

    /**
     * Mengedit detail atribut perusahaan oleh Superadmin lalu langsung diverifikasi.
     */
    public function updateAndVerify(Request $request, int $id): RedirectResponse
    {
        $company = Perusahaan::findOrFail($id);

        $validated = $request->validate([
            'nama_perusahaan' => 'required|string|max:255',
            'alamat' => 'nullable|string',
            'kode_provinsi' => 'nullable|exists:propinsi,kode_provinsi',
            'kode_kabupaten' => 'nullable|exists:kabupaten,kode_kabupaten',
            'kode_pos' => 'nullable|string|max:15',
            'sektor' => 'nullable|string|max:100',
            'skala' => 'nullable|string|in:Lokal,Regional/Lokal,Nasional,Internasional',
            'jenis_perusahaan' => 'nullable|string|max:100',
            'jenis_perusahaan_lainnya' => 'nullable|string|max:150',
            'bentuk_perusahaan' => 'nullable|string|max:60',
            'jumlah_pegawai' => 'nullable|string|max:60',
            'homepage' => 'nullable|string|max:255',
            'no_telp_fax' => 'nullable|string|max:100',
            'jenis_lokasi' => 'required|string|in:Dalam Negeri,Luar Negeri',
            'kode_negara' => 'nullable|string|size:2|exists:ref_negara,kode_negara',
        ]);

        $this->verificationService->updateAndVerify($company, $validated, true);

        return redirect()->back()->with('success', "Data perusahaan \"{$company->nama_perusahaan}\" berhasil diperbarui dan diverifikasi.");
    }

    /**
     * Menolak pengajuan perusahaan.
     */
    public function reject(Request $request, int $id): RedirectResponse
    {
        $company = Perusahaan::findOrFail($id);
        $alasan = $request->input('alasan');

        $this->verificationService->rejectCompany($company, $alasan);

        return redirect()->back()->with('success', "Pengajuan perusahaan \"{$company->nama_perusahaan}\" telah ditolak.");
    }

    /**
     * Endpoint API pencarian master perusahaan terverifikasi untuk modal penggantian.
     */
    public function searchVerified(Request $request): JsonResponse
    {
        $query = $request->query('q', '');
        $results = $this->verificationService->searchVerified($query, 12);

        return response()->json($results);
    }

    /**
     * Endpoint API asinkron untuk mengambil rekomendasi kemiripan master perusahaan terverifikasi on-demand.
     */
    public function recommendations(int $id): JsonResponse
    {
        $company = Perusahaan::with(['propinsi', 'kabupaten'])->findOrFail($id);
        $results = $this->verificationService->getSimilarRecommendations($company, 5);

        return response()->json($results);
    }

    /**
     * Menghapus entitas data perusahaan dari sistem.
     * Dilengkapi validasi dependensi untuk memastikan tidak ada relasi alumni atau evaluasi atasan yang terputus.
     */
    public function destroy(int $id): RedirectResponse
    {
        $company = Perusahaan::withCount(['biodata', 'evaluasiAtasan'])->findOrFail($id);

        if ($company->biodata_count > 0) {
            return redirect()->back()->withErrors([
                'error' => "Perusahaan \"{$company->nama_perusahaan}\" tidak dapat dihapus karena masih terhubung dengan {$company->biodata_count} data alumni. Silakan gunakan aksi 'Sinkronkan / Ganti dengan Master' terlebih dahulu sebelum menghapus.",
            ]);
        }

        if ($company->evaluasi_atasan_count > 0) {
            return redirect()->back()->withErrors([
                'error' => "Perusahaan \"{$company->nama_perusahaan}\" tidak dapat dihapus karena tercatat pada {$company->evaluasi_atasan_count} data evaluasi atasan pengguna lulusan.",
            ]);
        }

        $oldData = $company->toArray();
        $namaPerusahaan = $company->nama_perusahaan;

        $company->delete();

        LogActivity::record(
            'DELETE_PERUSAHAAN',
            "Super Admin menghapus data perusahaan: {$namaPerusahaan} (ID: {$id})",
            null,
            $oldData,
            null
        );

        return redirect()->back()->with('success', "Perusahaan \"{$namaPerusahaan}\" berhasil dihapus dari sistem.");
    }

    /**
     * Optimisasi: menggabungkan 4 query COUNT terpisah menjadi 1 query aggregate dengan CASE WHEN.
     *
     * @return array{total_all: int, total_pending_all: int, total_verified: int, total_rejected: int}
     */
    private function buildStats(): array
    {
        $counts = Perusahaan::query()
            ->selectRaw('COUNT(*) as total_all')
            ->selectRaw("SUM(CASE WHEN status_verifikasi = 'Menunggu Verifikasi' THEN 1 ELSE 0 END) as total_pending_all")
            ->selectRaw("SUM(CASE WHEN status_verifikasi = 'Terverifikasi' THEN 1 ELSE 0 END) as total_verified")
            ->selectRaw("SUM(CASE WHEN status_verifikasi = 'Ditolak' THEN 1 ELSE 0 END) as total_rejected")
            ->first();

        return [
            'total_all' => (int) $counts->total_all,
            'total_pending_all' => (int) $counts->total_pending_all,
            'total_verified' => (int) $counts->total_verified,
            'total_rejected' => (int) $counts->total_rejected,
        ];
    }
}
