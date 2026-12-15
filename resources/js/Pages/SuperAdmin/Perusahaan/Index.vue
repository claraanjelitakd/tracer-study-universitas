<!--
  Halaman: Pengelolaan & Verifikasi Master Perusahaan
  File: resources/js/Pages/SuperAdmin/Perusahaan/Index.vue

  Standar Antarmuka Resmi Universitas Kristen Duta Wacana:
  - Header solid hijau resmi UKDW #0D542B dengan kartu statistik interaktif (-mt-10) yang dapat diklik untuk memfilter data
  - Modal "Tambah Perusahaan Baru" identik 100% dengan rancangan visual form profil (Radio Lokasi, F11, Provinsi/Kabupaten/Negara, Kode Pos, Skala, Alamat)
  - Tabel institusi formal, bersih, tanpa kolom Alumni Bekerja terpisah
  - Bilah Aksi menonjolkan daftar alumni, memakai ikon untuk detail/edit/hapus, dan dropdown keputusan hanya untuk usulan yang belum menjadi master
  - Modal Konsolidasi Master Data terstruktur dan elegan
-->
<script setup>
// Halaman perusahaan superadmin: tabel dan filter memakai relasi wilayah serta negara berbasis kode.
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import Swal from 'sweetalert2';
import SuperAdminSidebar from '../Components/Sidebar.vue';
import AdminFakultasSidebar from '../../AdminFakultas/Components/Sidebar.vue';
import AdminProdiSidebar from '../../AdminProdi/Components/Sidebar.vue';
import PaginationControls from '@/components/PaginationControls.vue';

// Properti data perusahaan, wilayah, opsi referensi, filter aktif, dan statistik dari server.
// Dikirim oleh `VerifikasiPerusahaanSuperAdminController::index()`, `VerifikasiPerusahaanFakultasController::index()`,
// atau `VerifikasiPerusahaanProdiController::index()` via `PerusahaanDirectoryQueryService::getDirectoryData()`.
const props = defineProps({
    // Data pengguna admin yang sedang login (dari Auth session).
    user: Object,
    // Peran admin aktif (`superadmin`, `admin_fakultas`, atau `admin_prodi`).
    role: {
        type: String,
        default: 'superadmin',
    },
    // Base route URL sesuai peran (`/superadmin/perusahaan`, `/fakultas/perusahaan`, atau `/prodi/perusahaan`) untuk `router.get` & `fetch`.
    basePath: {
        type: String,
        default: '/superadmin/perusahaan',
    },
    // Route URL dashboard masing-masing peran untuk link breadcrumb.
    dashboardPath: {
        type: String,
        default: '/superadmin/dashboard',
    },
    // Data fakultas jika login sebagai `admin_fakultas`.
    fakultas: {
        type: Object,
        default: () => ({}),
    },
    // Data prodi jika login sebagai `admin_prodi`.
    prodi: {
        type: Object,
        default: () => ({}),
    },
    // Flag izin menampilkan tombol Tambah Perusahaan.
    canCreate: {
        type: Boolean,
        default: true,
    },
    // Daftar program studi dari tabel `ref_prodi` untuk dropdown filter.
    prodis: {
        type: Array,
        default: () => [],
    },
    // Objek paginasi Laravel berisi `data` (daftar perusahaan + relasi `biodata` & `linkedin_reference`), `links`, `from`, `to`, `total`.
    companies: Object,
    // Daftar master provinsi dari tabel `propinsi` (untuk modal Tambah/Edit dan fallback filter).
    propinsis: {
        type: Array,
        default: () => [],
    },
    // Daftar kabupaten/kota dari tabel `kabupaten` (tersaring sesuai provinsi terpilih).
    kabupatens: {
        type: Array,
        default: () => [],
    },
    // Daftar master negara dari tabel `ref_negara`.
    negaras: {
        type: Array,
        default: () => [],
    },
    // Daftar kode negara unik yang ada pada perusahaan dalam scope aktif.
    filterNegaras: {
        type: Array,
        default: () => [],
    },
    // Nilai filter aktif yang dikembalikan server agar state lokal sinkron dengan query string URL.
    filters: {
        type: Object,
        default: () => ({}),
    },
    // Opsi dropdown cascading dari `PerusahaanDirectoryQueryService::buildCascadingFilterOptions()`:
    // `{ negara: [], provinsi: [], kabupaten: [], skala: [], bidang: [], unit: [] }`.
    filterOptions: {
        type: Object,
        default: () => ({ negara: [], provinsi: [], kabupaten: [], skala: [], jenis_perusahaan: [], bidang: [], unit: [] }),
    },
    // Statistik 4 kartu ringkasan dari `PerusahaanDirectoryQueryService::buildStats()` sesuai filter aktif (kecuali filter `status`).
    stats: {
        type: Object,
        default: () => ({
            total_all: 0,
            total_pending_all: 0,
            total_verified: 0,
            total_rejected: 0,
            total_update_requests: 0,
        }),
    },
    // Opsi referensi standar (`jenis_perusahaan`, `skala`, `bentuk_perusahaan`, dll.) dari `AdminAlumniProfileService::getRefOptions()`.
    refOptions: {
        type: Object,
        default: () => ({}),
    },
});

// Mengecek apakah pengguna yang masuk memiliki peran Super Admin.
const isSuperAdmin = computed(() => props.role === 'superadmin');
// Mengecek apakah pengguna yang masuk memiliki peran Admin Fakultas.
const isFaculty = computed(() => props.role === 'admin_fakultas');
// Mengecek apakah pengguna yang masuk memiliki peran Admin Program Studi.
const isProdi = computed(() => props.role === 'admin_prodi');
// Menentukan apakah dropdown filter program studi perlu ditampilkan.
const canFilterProdi = computed(() => !isProdi.value && props.prodis.length > 1);
// Menghasilkan judul halaman dinamis sesuai peran admin yang sedang aktif.
const pageTitle = computed(() => isFaculty.value
    ? 'Pengelolaan Master Perusahaan - Admin Fakultas'
    : isProdi.value
        ? 'Pengelolaan Master Perusahaan - Admin Program Studi'
        : 'Pengelolaan Master Perusahaan - Super Admin Tracer Study UKDW');
// Menghasilkan deskripsi halaman dinamis sesuai peran admin yang sedang aktif.
const pageDescription = computed(() => isFaculty.value
    ? 'Validasi data mitra institusi dan verifikasi usulan instansi kerja untuk seluruh program studi di fakultas Anda.'
    : isProdi.value
        ? 'Validasi data mitra institusi dan verifikasi usulan instansi kerja dari alumni program studi Anda.'
        : 'Pusat validasi data mitra institusi, verifikasi usulan instansi kerja, dan konsolidasi profil karir alumni Universitas Kristen Duta Wacana.');

// ========================================================
// STATE FILTER & PENCARIAN
// ========================================================
// State untuk menyimpan kata kunci pencarian nama atau alamat perusahaan.
const search = ref(props.filters.search || '');
// State untuk menyimpan kode program studi yang dipilih pada filter.
const selectedProdiId = ref(props.filters.kode_prodi || '');
// State untuk menyimpan filter lingkup keterkaitan alumni dengan perusahaan.
const scope = ref(props.filters.scope === 'prodi' ? 'all' : (props.filters.scope || 'all'));
// State untuk menyimpan filter status verifikasi perusahaan yang aktif.
const statusFilter = ref(props.filters.status || 'all');
// State untuk menyimpan kode negara yang dipilih pada filter wilayah.
const selectedKodeNegara = ref(props.filters.kode_negara || '');
// State untuk menyimpan kode provinsi yang dipilih pada filter wilayah.
const selectedPropinsiId = ref(props.filters.kode_provinsi || '');
// State untuk menyimpan kode kabupaten atau kota yang dipilih pada filter wilayah.
const selectedKabupatenId = ref(props.filters.kode_kabupaten || '');
// State untuk menyimpan filter skala perusahaan.
const selectedSkala = ref(props.filters.skala || '');
// State untuk menyimpan filter jenis perusahaan (`perusahaan.jenis_perusahaan`).
const selectedJenisPerusahaan = ref(props.filters.jenis_perusahaan || '');
// State untuk menyimpan filter bidang pekerjaan alumni yang terhubung.
const selectedBidang = ref(props.filters.bidang || '');
// State untuk menyimpan filter unit/divisi pekerjaan alumni yang terhubung.
const selectedUnit = ref(props.filters.unit || '');
// State untuk menyimpan urutan tampilan perusahaan (terbaru, alumni terbanyak, paling sedikit, atau A-Z).
const selectedSort = ref(props.filters.sort || 'latest');
// State untuk menyimpan jumlah baris data yang ditampilkan per halaman.
const perPage = ref(props.filters.per_page || 10);
// State untuk menyimpan daftar opsi kabupaten atau kota pada dropdown filter.
const availableKabupatensForFilter = ref(props.filterOptions?.kabupaten || props.kabupatens || []);
// State penanda proses pemuatan daftar kabupaten pada filter sedang berlangsung.
const isLoadingKabupatenFilter = ref(false);

// Sinkronisasi opsi kabupaten secara cascading dari filterOptions atau props kabupatens.
watch([() => props.filterOptions?.kabupaten, () => props.kabupatens, selectedPropinsiId], () => {
    const source = props.filterOptions?.kabupaten ?? props.kabupatens ?? [];
    availableKabupatensForFilter.value = selectedPropinsiId.value
        ? source.filter((k) => k.kode_provinsi === selectedPropinsiId.value)
        : source;
    isLoadingKabupatenFilter.value = false;
}, { immediate: true });

// Sinkronisasi filter saat menerima props baru dari server
watch(() => props.filters, (newFilters) => {
    if (!newFilters) return;
    search.value = newFilters.search || '';
    selectedProdiId.value = newFilters.kode_prodi || '';
    scope.value = newFilters.scope === 'prodi' ? 'all' : (newFilters.scope || 'all');
    statusFilter.value = newFilters.status || 'all';
    selectedKodeNegara.value = newFilters.kode_negara || '';
    selectedPropinsiId.value = newFilters.kode_provinsi || '';
    selectedKabupatenId.value = newFilters.kode_kabupaten || '';
    selectedSkala.value = newFilters.skala || '';
    selectedJenisPerusahaan.value = newFilters.jenis_perusahaan || '';
    selectedBidang.value = newFilters.bidang || '';
    selectedUnit.value = newFilters.unit || '';
    selectedSort.value = newFilters.sort || 'latest';
    perPage.value = Number(newFilters.per_page || 10);
}, { deep: true });

// Menyiapkan daftar opsi negara secara cascading dari filterOptions.
const negaraOptions = computed(() => {
    const source = props.filterOptions?.negara;
    if (Array.isArray(source)) {
        return source;
    }
    return (props.negaras || []).map((negara) => ({
        kode_negara: negara.kode_negara,
        nama_negara: negara.nama_negara,
    }));
});

// Menyiapkan opsi lingkup pengajuan dinamis (Opsi A): menyesuaikan saat Prodi dipilih atau Semua Prodi.
const scopeOptions = computed(() => {
    if (selectedProdiId.value || isProdi.value) {
        return [
            { value: 'all', label: 'Semua Keterkaitan (Pengusul & Bekerja)' },
            { value: 'pengusul', label: 'Hanya Pengusul dari Prodi Terpilih' },
            { value: 'pekerja', label: 'Hanya Alumni Bekerja di Sini' },
            { value: 'belum_pekerja', label: 'Usulan Prodi Belum Ada Alumni Bekerja' },
        ];
    }

    return [
        { value: 'all', label: 'Semua Perusahaan' },
        { value: 'pekerja', label: 'Memiliki Alumni Bekerja' },
        { value: 'belum_pekerja', label: 'Belum Ada Alumni Bekerja' },
        { value: 'pengusul', label: 'Diusulkan Alumni / Prodi' },
    ];
});

// Mengecek apakah terdapat minimal satu filter pencarian atau jumlah per halaman yang aktif.
const hasActiveFilters = computed(() => {
    return !!(
        search.value ||
        selectedProdiId.value ||
        scope.value !== 'all' ||
        statusFilter.value !== 'all' ||
        selectedKodeNegara.value ||
        selectedPropinsiId.value ||
        selectedKabupatenId.value ||
        selectedSkala.value ||
        selectedJenisPerusahaan.value ||
        selectedBidang.value ||
        selectedUnit.value ||
        selectedSort.value !== 'latest' ||
        perPage.value != 10
    );
});

let searchTimeout = null;
// Menjalankan pencarian dengan jeda debounce agar permintaan ke server tidak berlebihan.
const handleSearch = () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        applyFilters();
    }, 400);
};

// Mengubah filter status verifikasi saat kartu statistik diklik lalu memuat ulang data.
const filterByStatus = (newStatus) => {
    statusFilter.value = newStatus;
    applyFilters();
};

// Mereset pilihan provinsi dan kabupaten ketika filter negara diubah ke luar negeri.
const handleNegaraChangeFilter = () => {
    if (selectedKodeNegara.value && selectedKodeNegara.value !== 'ID') {
        selectedPropinsiId.value = '';
        selectedKabupatenId.value = '';
        availableKabupatensForFilter.value = [];
    }
    applyFilters();
};

// Mengosongkan pilihan kabupaten lalu memuat ulang data saat filter provinsi berubah.
const handlePropinsiChangeFilter = () => {
    selectedKabupatenId.value = '';
    availableKabupatensForFilter.value = [];
    if (selectedPropinsiId.value) {
        isLoadingKabupatenFilter.value = true;
    }
    applyFilters();
};

// Mengirim seluruh parameter filter aktif ke rute GET `props.basePath` (`/superadmin/perusahaan`, `/fakultas/perusahaan`, atau `/prodi/perusahaan`).
// Controller memanggil `PerusahaanDirectoryQueryService::getDirectoryData()` lalu mengembalikan props baru (`companies`, `stats`, `filterOptions`, `filters`).
const applyFilters = () => {
    router.get(props.basePath, {
        search: search.value || undefined,
        kode_prodi: selectedProdiId.value || undefined,
        scope: scope.value !== 'all' ? scope.value : undefined,
        status: statusFilter.value !== 'all' ? statusFilter.value : undefined,
        kode_negara: selectedKodeNegara.value || undefined,
        kode_provinsi: selectedPropinsiId.value || undefined,
        kode_kabupaten: selectedKabupatenId.value || undefined,
        skala: selectedSkala.value || undefined,
        jenis_perusahaan: selectedJenisPerusahaan.value || undefined,
        bidang: selectedBidang.value || undefined,
        unit: selectedUnit.value || undefined,
        sort: selectedSort.value !== 'latest' ? selectedSort.value : undefined,
        per_page: perPage.value != 10 ? perPage.value : undefined,
    }, {
        preserveState: true,
        replace: true,
        onFinish: () => {
            isLoadingKabupatenFilter.value = false;
        },
    });
};

// Mengembalikan seluruh nilai filter ke kondisi awal dan memuat ulang daftar perusahaan.
const resetFilters = () => {
    search.value = '';
    selectedProdiId.value = '';
    scope.value = 'all';
    statusFilter.value = 'all';
    selectedKodeNegara.value = '';
    selectedPropinsiId.value = '';
    selectedKabupatenId.value = '';
    selectedSkala.value = '';
    selectedJenisPerusahaan.value = '';
    selectedBidang.value = '';
    selectedUnit.value = '';
    selectedSort.value = 'latest';
    availableKabupatensForFilter.value = [];
    perPage.value = 10;
    router.get(props.basePath, {}, { preserveState: true });
};

// ========================================================
// HELPER FORMAT & ALUMNI
// ========================================================
// Memformat string tanggal ISO menjadi tampilan tanggal dan waktu lokal Indonesia.
const formatDate = (dateString) => {
    if (!dateString) return '-';
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return '-';
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
};

// Mengubah kode peran pengguna menjadi label jabatan yang mudah dibaca.
const getRoleLabel = (role) => {
    switch (role) {
        case 'superadmin':
            return 'Super Administrator';
        case 'admin_biro_tiga':
            return 'Biro III Kemahasiswaan';
        case 'admin_fakultas':
            return 'Admin Fakultas';
        case 'admin_prodi':
            return 'Admin Program Studi';
        case 'alumni':
            return 'Alumni';
        default:
            return role ? role.replace('_', ' ').toUpperCase() : 'Verifikator';
    }
};

// Mengambil daftar biodata alumni yang terhubung dengan perusahaan atau pengusulnya.
const getCompanyAlumniList = (company) => {
    if (!company) return [];
    if (company.biodata && company.biodata.length > 0) {
        return company.biodata;
    }
    if (company.creator && company.creator.biodata) {
        return [company.creator.biodata];
    }
    return [];
};

// Menyajikan jumlah alumni yang terlihat pengguna, termasuk fallback relasi pengaju usulan alumni.
const getCompanyAlumniCount = (company) => {
    const list = getCompanyAlumniList(company);
    return Math.max(company?.biodata_count ?? 0, list.length);
};

// Mengambil nama tampilan alumni dari data akademik, user, atau biodata.
const getAlumniDisplayName = (alumni) => {
    return alumni.data_akademik?.nama || alumni.user?.name || alumni.nama || 'Nama Alumni';
};

// Mengambil nama program studi alumni atau tanda strip jika kosong.
const getAlumniProdi = (alumni) => {
    return alumni.prodi?.nama_prodi || '-';
};

// Mencari satu alumni pertama dari program studi yang sedang difilter pada perusahaan ini.
const getFilteredProdiAlumni = (company) => {
    if (!selectedProdiId.value || !company?.biodata) return null;
    return company.biodata.find((b) => String(b.kode_prodi) === String(selectedProdiId.value)) || null;
};

// Mengambil seluruh alumni dari program studi yang sedang difilter pada perusahaan ini.
const getAlumniFromFilteredProdi = (company) => {
    if (!selectedProdiId.value || !company?.biodata) return [];
    return company.biodata.filter((b) => String(b.kode_prodi) === String(selectedProdiId.value));
};

// Mengambil nama program studi berdasarkan kode prodi yang sedang dipilih di filter.
const getSelectedProdiName = () => {
    if (!selectedProdiId.value || !props.prodis) return '';
    const p = props.prodis.find((item) => String(item.id) === String(selectedProdiId.value));
    return p ? p.nama_prodi : '';
};

// Mengambil informasi tahun lulus atau angkatan masuk alumni.
const getAlumniAngkatan = (alumni) => {
    if (alumni.data_akademik?.tahun_lulus) {
        return String(alumni.data_akademik.tahun_lulus);
    }
    if (alumni.tahun_lulus) {
        return String(alumni.tahun_lulus);
    }
    if (alumni.data_akademik?.angkatan_masuk) {
        return `Msk ${alumni.data_akademik.angkatan_masuk}`;
    }
    return '-';
};

// Mengambil informasi posisi atau jabatan alumni di perusahaan.
const getAlumniJabatan = (alumni) => {
    return alumni.posisi_jabatan || 'Alumni / Pegawai Aktif';
};

// Menentukan URL halaman detail alumni sesuai peran admin yang sedang masuk.
const alumniDetailPath = (alumniId) => {
    if (!alumniId) return null;

    if (isFaculty.value) {
        return '/fakultas/alumni/' + alumniId;
    }

    if (isProdi.value) {
        return '/prodi/alumni/' + alumniId;
    }

    return '/superadmin/alumni/' + alumniId;
};

// ========================================================
// MODAL 1: DAFTAR ALUMNI BEKERJA (MENU LIST HAMBURGER)
// ========================================================
// State untuk mengontrol tampil atau tertutupnya modal daftar alumni yang bekerja.
const showAlumniModal = ref(false);
// State untuk menyimpan data perusahaan yang daftar alumninya sedang dibuka.
const activeCompanyForAlumni = ref(null);
// State untuk menyimpan kata kunci pencarian alumni di dalam modal.
const alumniSearchQuery = ref('');

// Membuka modal daftar alumni untuk perusahaan tertentu dan mereset pencarian.
const openAlumniModal = (company) => {
    activeCompanyForAlumni.value = company;
    alumniSearchQuery.value = '';
    showAlumniModal.value = true;
};

// Menutup modal daftar alumni dan membersihkan data perusahaan aktif.
const closeAlumniModal = () => {
    showAlumniModal.value = false;
    activeCompanyForAlumni.value = null;
    alumniSearchQuery.value = '';
};

// Menyaring daftar alumni pada modal berdasarkan nama, NIM, prodi, atau jabatan.
const filteredAlumniList = computed(() => {
    const list = getCompanyAlumniList(activeCompanyForAlumni.value);
    if (!alumniSearchQuery.value.trim()) return list;

    const q = alumniSearchQuery.value.toLowerCase().trim();
    return list.filter((alumni) => {
        const name = getAlumniDisplayName(alumni).toLowerCase();
        const nim = (alumni.nim || '').toLowerCase();
        const prodi = getAlumniProdi(alumni).toLowerCase();
        const jabatan = getAlumniJabatan(alumni).toLowerCase();
        return name.includes(q) || nim.includes(q) || prodi.includes(q) || jabatan.includes(q);
    });
});

// ========================================================
// MODAL 2: PENINJAUAN LENGKAP USULAN PERUSAHAAN
// ========================================================
// State untuk mengontrol tampil atau tertutupnya modal peninjauan detail perusahaan.
const showReviewModal = ref(false);
// State untuk menyimpan objek perusahaan yang sedang ditinjau.
const activeCompanyForReview = ref(null);

// State indikator pemuatan rekomendasi kemiripan otomatis per halaman.
const isLoadingRecommendations = ref(false);
// Cache promise mencegah satu perusahaan dipanggil lebih dari sekali saat halaman dan modal meminta data bersamaan.
const recommendationRequests = new Map();

// Mengambil rekomendasi kemiripan master resmi tanpa menunggu klik pengguna.
const fetchCompanyRecommendations = async (company) => {
    if (!company || !company.id) return [];
    if (Array.isArray(company.recommendations)) {
        return company.recommendations;
    }
    if (recommendationRequests.has(company.id)) {
        return recommendationRequests.get(company.id);
    }

    const request = (async () => {
        company.isLoadingRecommendations = true;
        try {
            const response = await fetch(`${props.basePath}/${company.id}/recommendations`, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (response.ok) {
                const data = await response.json();
                company.recommendations = Array.isArray(data) ? data : [];
            } else {
                company.recommendations = [];
            }
        } catch (e) {
            console.error('Gagal mengambil rekomendasi kemiripan:', e);
            company.recommendations = [];
        } finally {
            company.isLoadingRecommendations = false;
            recommendationRequests.delete(company.id);
        }

        return company.recommendations;
    })();

    recommendationRequests.set(company.id, request);

    return request;
};

// Memuat rekomendasi hanya untuk perusahaan yang masih berstatus Menunggu Verifikasi pada halaman aktif.
const loadPageRecommendations = async () => {
    // Untuk Superadmin, muat rekomendasi pada seluruh perusahaan (termasuk yang sudah terverifikasi).
    const targetCompanies = (props.companies?.data || []).filter((company) =>
        isSuperAdmin.value ? true : company.status_verifikasi === 'Menunggu Verifikasi'
    );
    if (targetCompanies.length === 0) return;
    await Promise.all(targetCompanies.map((company) => fetchCompanyRecommendations(company)));
};

// Mengulang pemuatan hanya saat isi halaman berubah, misalnya setelah filter atau pindah halaman.
watch(
    () => (props.companies?.data || []).map((company) => company.id).join(','),
    loadPageRecommendations,
    { immediate: true },
);

// Hanya Superadmin yang dapat mengganti/konsolidasi perusahaan berstatus Terverifikasi.
const canConsolidateActiveReview = computed(() => {
    if (!activeCompanyForReview.value) {
        return false;
    }

    return isSuperAdmin.value || activeCompanyForReview.value.status_verifikasi !== 'Terverifikasi';
});

// Membuka modal peninjauan detail perusahaan dan memuat rekomendasi kemiripan jika belum tersedia.
const openReviewModal = async (company) => {
    activeCompanyForReview.value = company;
    showReviewModal.value = true;

    const allowRecommendations = isSuperAdmin.value || company?.status_verifikasi !== 'Terverifikasi';

    // Jika rekomendasi belum dimuat dan diizinkan untuk peran ini, ambil secara asinkron saat modal dibuka
    if (allowRecommendations && company && company.recommendations === undefined) {
        isLoadingRecommendations.value = true;
        await fetchCompanyRecommendations(company);
        isLoadingRecommendations.value = false;
    }
};

// Menutup modal peninjauan dan membersihkan data perusahaan aktif.
const closeReviewModal = () => {
    showReviewModal.value = false;
    activeCompanyForReview.value = null;
};

// Mengembalikan nilai teks atau tanda strip jika data kosong.
const displayValue = (value) => {
    return value === null || value === undefined || value === '' ? '-' : String(value);
};

// Menyusun daftar pasangan label dan nilai rincian perusahaan untuk ditampilkan di modal.
const getCompanyDetailFields = (company) => {
    if (!company) return [];

    let createdBy = company.creator?.name || company.creator_name || company.created_by_user_id || 'Master Internal Sistem';
    let creatorRole = company.creator?.role || company.creator_role ? getRoleLabel(company.creator?.role || company.creator_role) : '-';

    if (company.creator?.biodata) {
        createdBy = `${getAlumniDisplayName(company.creator.biodata)} (${company.creator.biodata.nim || '-'})`;
        creatorRole = `Alumni - ${getAlumniProdi(company.creator.biodata)}`;
    }

    return [
        ['ID Master', company.id],
        ['Nama Perusahaan / Instansi', company.nama_perusahaan],
        ['Provinsi', company.propinsi?.nama_provinsi || company.nama_provinsi || company.kode_provinsi],
        ['Kabupaten / Kota', company.kabupaten?.nama_kabupaten || company.nama_kabupaten || company.kode_kabupaten],
        ['Alamat', company.alamat],
        ['Kode Pos', company.kode_pos],
        ['Homepage / Website', company.homepage],
        ['Nomor Telepon / Fax', company.no_telp_fax],
        ['Sektor', company.sektor],
        ['Skala', company.skala],
        ['Bentuk Perusahaan', company.bentuk_perusahaan],
        ['Jumlah Pegawai', company.jumlah_pegawai],
        ['Jenis Perusahaan', company.jenis_perusahaan],
        ['Jenis Perusahaan Lainnya', company.jenis_perusahaan_lainnya],
        ['Jenis Lokasi', company.jenis_lokasi],
        ['Kode negara', company.kode_negara],
        ['Status Verifikasi', company.status_verifikasi],
        ['Dibuat Oleh', createdBy],
        ['Role Pembuat', creatorRole],
        ['Prodi Pengusul', company.createdProdi?.nama_prodi || company.created_prodi_name || company.created_by_kode_prodi],
        ['Dibuat Pada', formatDate(company.created_at)],
        ['Diperbarui Pada', formatDate(company.updated_at)],
    ].map(([label, value]) => ({ label, value: displayValue(value) }));
};

// Mengamankan karakter HTML khusus agar teks aman dirender di dalam dialog.
const escapeHtml = (value) => String(value ?? '-')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

// State reaktif untuk visibilitas dan data rincian rekomendasi master perusahaan
// 1. ref(false) menandai modal dalam kondisi tertutup secara default
// 2. ref(null) menyimpan referensi objek data perusahaan rekomendasi yang sedang diklik
const showRecommendationModal = ref(false);
const activeRecommendation = ref(null);

/**
 * Membuka modal detail rekomendasi perusahaan master
 * @param {Object} recommendation Objek perusahaan rekomendasi yang dipilih
 */
const openRecommendationDetail = (recommendation) => {
    activeRecommendation.value = recommendation;
    showRecommendationModal.value = true;
};

/**
 * Menutup modal detail rekomendasi perusahaan master dan membersihkan objek data aktif
 */
const closeRecommendationModal = () => {
    showRecommendationModal.value = false;
    activeRecommendation.value = null;
};

// ========================================================
// MODAL 3: KONSOLIDASI MASTER TERVERIFIKASI
// ========================================================
// State untuk mengontrol tampil atau tertutupnya modal konfirmasi konsolidasi master.
const showConsolidateModal = ref(false);
// State untuk menyimpan perusahaan usulan yang akan digabungkan ke master.
const activePendingCompany = ref(null);
// State untuk menyimpan perusahaan master terverifikasi yang menjadi tujuan konsolidasi.
const activeTargetVerifiedCompany = ref(null);
// State penanda proses pengiriman konsolidasi perusahaan sedang berlangsung.
const isSubmittingConsolidate = ref(false);

// Membuka modal konfirmasi konsolidasi antara perusahaan usulan dan master tujuan.
const openConsolidateModal = (pendingCompany, targetVerifiedCompany) => {
    activePendingCompany.value = pendingCompany;
    activeTargetVerifiedCompany.value = targetVerifiedCompany;
    showConsolidateModal.value = true;
};

// Menutup modal konsolidasi dan mereset data perusahaan terkait.
const closeConsolidateModal = () => {
    showConsolidateModal.value = false;
    activePendingCompany.value = null;
    activeTargetVerifiedCompany.value = null;
};

// Mengirimkan permintaan konsolidasi usulan perusahaan ke master terverifikasi ke server.
const submitConsolidate = () => {
    if (!activePendingCompany.value || !activeTargetVerifiedCompany.value) return;
    isSubmittingConsolidate.value = true;
    router.post(`${props.basePath}/${activePendingCompany.value.id}/replace`, {
        target_company_id: activeTargetVerifiedCompany.value.id,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            isSubmittingConsolidate.value = false;
            closeConsolidateModal();
            if (showReviewModal.value) closeReviewModal();
            Swal.fire({
                icon: 'success',
                title: 'Konsolidasi Berhasil',
                text: `Data usulan berhasil dikonsolidasikan ke master "${activeTargetVerifiedCompany.value.nama_perusahaan}".`,
                confirmButtonColor: '#0D542B',
            });
        },
        onError: () => {
            isSubmittingConsolidate.value = false;
        },
    });
};

// ========================================================
// MODAL 4: PENOLAKAN USULAN (TOMBOL X DENGAN ALASAN)
// ========================================================
// State untuk mengontrol tampil atau tertutupnya modal penolakan usulan perusahaan.
const showRejectModal = ref(false);
// State untuk menyimpan data perusahaan yang akan ditolak.
const activeCompanyForReject = ref(null);
// State untuk menyimpan teks alasan penolakan usulan perusahaan.
const rejectReason = ref('');
// State penanda proses pengiriman penolakan usulan sedang berlangsung.
const isSubmittingReject = ref(false);

// Membuka modal penolakan usulan perusahaan dan mengosongkan alasan sebelumnya.
const openRejectModal = (company) => {
    activeCompanyForReject.value = company;
    rejectReason.value = '';
    showRejectModal.value = true;
};

// Menutup modal penolakan dan membersihkan data perusahaan serta alasan.
const closeRejectModal = () => {
    showRejectModal.value = false;
    activeCompanyForReject.value = null;
    rejectReason.value = '';
};

// Mengisi alasan penolakan dengan salah satu template alasan cepat.
const setQuickReason = (reason) => {
    rejectReason.value = reason;
};

// Mengirimkan keputusan penolakan usulan perusahaan beserta alasannya ke server.
const submitReject = () => {
    if (!activeCompanyForReject.value) return;
    const rejectedCompanyName = activeCompanyForReject.value.nama_perusahaan;
    isSubmittingReject.value = true;
    router.post(`${props.basePath}/${activeCompanyForReject.value.id}/reject`, {
        alasan: rejectReason.value.trim() || undefined,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            isSubmittingReject.value = false;
            closeRejectModal();
            if (showReviewModal.value) closeReviewModal();
            Swal.fire({
                icon: 'success',
                title: 'Usulan Ditolak',
                text: `Pengajuan "${rejectedCompanyName}" telah ditandai Ditolak.`,
                confirmButtonColor: '#0D542B',
            });
        },
        onError: () => {
            isSubmittingReject.value = false;
        },
    });
};

// ========================================================
// AKSI HAPUS PERUSAHAAN (DENGAN PENGECEKAN DEPENDENSI)
// ========================================================
// Menampilkan konfirmasi sebelum menghapus instansi perusahaan
const confirmDeleteCompany = (company) => {
    // Menghitung jumlah alumni yang terikat pada perusahaan ini
    const alumniCount = company.biodata ? company.biodata.length : 0;

    // Jika perusahaan masih memiliki relasi alumni, tolak penghapusan langsung
    if (alumniCount > 0) {
        Swal.fire({
            icon: 'warning',
            title: 'Perusahaan Tidak Dapat Dihapus',
            html: `Perusahaan <b>"${company.nama_perusahaan}"</b> masih terhubung dengan <b>${alumniCount} data alumni</b>.<br><br>Untuk menjaga integritas data riwayat karir alumni, silakan gunakan tombol <b>"Sinkronkan"</b> untuk mengalihkan alumni ke master terverifikasi sebelum menghapus usulan ini.`,
            confirmButtonColor: '#0D542B',
            confirmButtonText: 'Mengerti',
        });
        return;
    }

    // Konfirmasi dialog hapus data perusahaan yang tidak memiliki relasi alumni
    Swal.fire({
        title: 'Hapus Perusahaan?',
        html: `Apakah Anda yakin ingin menghapus data instansi <b>"${company.nama_perusahaan}"</b>?<br><span class="text-xs text-slate-500 mt-2 block">Data yang dihapus tidak dapat dipulihkan kembali.</span>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#DC2626',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(`${props.basePath}/${company.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Terhapus',
                        text: `Perusahaan "${company.nama_perusahaan}" berhasil dihapus dari sistem.`,
                        timer: 1600,
                        showConfirmButton: false,
                    });
                },
                onError: (err) => {
                    const msg = Object.values(err)[0] || 'Gagal menghapus data perusahaan.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Penghapusan Gagal',
                        text: msg,
                        confirmButtonColor: '#0D542B',
                    });
                },
            });
        }
    });
};

// ========================================================
// PILIHAN JENIS PERUSAHAAN & SKALA (SINKRON DENGAN ALUMNI & DIKTI F11)
// ========================================================
// Menyiapkan daftar opsi jenis perusahaan dari referensi DIKTI F11 atau nilai bawaan.
const jenisPerusahaanOptions = computed(() => {
    const configured = props.refOptions?.F11 || [];
    if (configured.length > 0) {
        return configured.map(opt => ({
            value: opt.option_text,
            label: `${opt.kode_opsi} - ${opt.option_text}`,
        }));
    }
    return [
        { value: 'Instansi pemerintah', label: '1 - Instansi pemerintah' },
        { value: 'Organisasi non-profit/LSM', label: '2 - Organisasi non-profit/LSM' },
        { value: 'Perusahaan swasta', label: '3 - Perusahaan swasta' },
        { value: 'Wiraswasta/perusahaan sendiri', label: '4 - Wiraswasta/perusahaan sendiri' },
        { value: 'Lainnya', label: '5 - Lainnya' },
        { value: 'BUMN/BUMD', label: '6 - BUMN/BUMD' },
        { value: 'Institusi/Organisasi Multilateral', label: '7 - Institusi/Organisasi Multilateral' },
    ];
});

// Daftar opsi jenis perusahaan yang tersedia untuk form tambah perusahaan.
const availableJenisPerusahaanOptionsForCreate = computed(() => jenisPerusahaanOptions.value);

// Daftar opsi jenis perusahaan untuk form edit dengan menjaga nilai lama tetap muncul.
const availableJenisPerusahaanOptionsForEdit = computed(() => {
    const list = [...jenisPerusahaanOptions.value];
    if (editForm.value.jenis_perusahaan && !list.some(o => o.value === editForm.value.jenis_perusahaan)) {
        list.unshift({
            value: editForm.value.jenis_perusahaan,
            label: editForm.value.jenis_perusahaan,
        });
    }
    return list;
});

// Pilihan Skala Perusahaan (100% Sinkron dengan Alumni)
const skalaOptions = computed(() => {
    const configured = props.refOptions?.F2H || [];
    if (configured.length > 0) {
        return configured.map(opt => ({
            value: opt.option_text,
            label: opt.option_text,
        }));
    }
    return [
        { value: 'Regional/Lokal', label: 'Regional / Lokal' },
        { value: 'Nasional', label: 'Nasional' },
        { value: 'Internasional', label: 'Internasional' },
    ];
});

// Daftar opsi skala perusahaan untuk form edit dengan menjaga nilai lama tetap muncul.
const availableSkalaOptionsForEdit = computed(() => {
    const list = [...skalaOptions.value];
    if (editForm.value.skala && !list.some(o => o.value === editForm.value.skala)) {
        list.unshift({
            value: editForm.value.skala,
            label: editForm.value.skala,
        });
    }
    return list;
});

// ========================================================
// MODAL 5: TAMBAH PERUSAHAAN BARU (IDENTIK GAMBAR 1 & 2)
// ========================================================
// State untuk mengontrol tampil atau tertutupnya modal tambah perusahaan baru.
const showCreateModal = ref(false);
// State penanda proses penyimpanan perusahaan baru sedang berlangsung.
const isSubmittingCreate = ref(false);
// State objek penampung nilai input pada form tambah perusahaan baru.
// Opsi standar bentuk badan hukum perusahaan (selaras dengan kuesioner evaluasi atasan).
const bentukPerusahaanStandardOptions = ['BUMN', 'Perusahaan Terbatas', 'Koperasi', 'CV', 'Firma'];

// Mengembalikan nilai kanonik bentuk_perusahaan dari pilihan dropdown maupun isian lainnya.
const resolveBentukPerusahaanValue = (formObj) => {
    if (formObj.bentuk_perusahaan === 'Lainnya') {
        return (formObj.bentuk_perusahaan_lainnya || '').trim() || formObj.jenis_perusahaan;
    }
    return formObj.bentuk_perusahaan || formObj.jenis_perusahaan;
};

const createForm = ref({
    jenis_lokasi: 'Dalam Negeri',
    nama_perusahaan: '',
    jenis_perusahaan: 'Perusahaan swasta',
    jenis_perusahaan_lainnya: '',
    homepage: '',
    no_telp_fax: '',
    sektor: '',
    bentuk_perusahaan: 'Perusahaan Terbatas',
    bentuk_perusahaan_lainnya: '',
    jumlah_pegawai: '',
    kode_provinsi: '',
    kode_kabupaten: '',
    kode_negara: 'ID',
    kode_pos: '',
    skala: 'Nasional',
    alamat: '',
});

// Membuka modal tambah perusahaan baru dengan nilai form awal yang bersih.
const openCreateModal = () => {
    createForm.value = {
        jenis_lokasi: 'Dalam Negeri',
        nama_perusahaan: '',
        jenis_perusahaan: 'Perusahaan swasta',
        jenis_perusahaan_lainnya: '',
        homepage: '',
        no_telp_fax: '',
        sektor: '',
        bentuk_perusahaan: 'Perusahaan Terbatas',
        bentuk_perusahaan_lainnya: '',
        jumlah_pegawai: '',
        kode_provinsi: '',
        kode_kabupaten: '',
        kode_negara: 'ID',
        kode_pos: '',
        skala: 'Nasional',
        alamat: '',
    };
    availableKabupatensForCreate.value = [];
    showCreateModal.value = true;
};

// Menutup modal tambah perusahaan baru.
const closeCreateModal = () => {
    showCreateModal.value = false;
};

// ========================================================
// OPTIMASI WILAYAH: CASCADING DROPDOWN KABUPATEN ASINKRON
// ========================================================
// Cache daftar kabupaten per provinsi di memori browser agar request tidak berulang
const kabupatensCache = ref({});
// State daftar opsi kabupaten atau kota yang dimuat untuk form tambah perusahaan.
const availableKabupatensForCreate = ref([]);
// State daftar opsi kabupaten atau kota yang dimuat untuk form sunting perusahaan.
const availableKabupatensForEdit = ref([]);
// State penanda proses pemuatan kabupaten pada form tambah perusahaan.
const isLoadingKabupatenCreate = ref(false);
// State penanda proses pemuatan kabupaten pada form sunting perusahaan.
const isLoadingKabupatenEdit = ref(false);

// Mengambil daftar kabupaten dari server berdasarkan ID provinsi terpilih
const fetchKabupatensByProvinsi = async (propinsiId) => {
    if (!propinsiId) return [];
    if (Array.isArray(kabupatensCache.value[propinsiId])) {
        return kabupatensCache.value[propinsiId];
    }

    try {
        const response = await fetch(`/api/wilayah/kabupaten/${propinsiId}`, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (response.ok) {
            const data = await response.json();
            if (Array.isArray(data)) {
                kabupatensCache.value[propinsiId] = data;
                return data;
            }
        }
    } catch (e) {
        console.error('Gagal mengambil daftar kabupaten:', e);
    }
    return [];
};

// Memuat ulang daftar kabupaten saat provinsi pada form tambah perusahaan berubah.
const handlePropinsiChangeCreate = async () => {
    createForm.value.kode_kabupaten = '';
    const propId = createForm.value.kode_provinsi;
    if (propId) {
        isLoadingKabupatenCreate.value = true;
        availableKabupatensForCreate.value = await fetchKabupatensByProvinsi(propId);
        isLoadingKabupatenCreate.value = false;
    } else {
        availableKabupatensForCreate.value = [];
    }
};

// Memuat ulang daftar kabupaten saat provinsi pada form sunting perusahaan berubah.
const handlePropinsiChangeEdit = async () => {
    editForm.value.kode_kabupaten = '';
    const propId = editForm.value.kode_provinsi;
    if (propId) {
        isLoadingKabupatenEdit.value = true;
        availableKabupatensForEdit.value = await fetchKabupatensByProvinsi(propId);
        isLoadingKabupatenEdit.value = false;
    } else {
        availableKabupatensForEdit.value = [];
    }
};

// Memvalidasi input lalu mengirimkan data perusahaan baru ke server.
const submitCreateForm = () => {
    if (!createForm.value.bentuk_perusahaan) {
        createForm.value.bentuk_perusahaan = createForm.value.jenis_perusahaan;
    }

    if (!createForm.value.nama_perusahaan.trim()) {
        Swal.fire({
            icon: 'error',
            title: 'Validasi Data',
            text: 'Nama Perusahaan / Instansi wajib diisi.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    if (createForm.value.jenis_lokasi === 'Dalam Negeri') {
        if (!createForm.value.kode_provinsi) {
            Swal.fire({
                icon: 'error',
                title: 'Validasi Data',
                text: 'Provinsi wajib dipilih untuk institusi dalam negeri.',
                confirmButtonColor: '#0D542B',
            });
            return;
        }
        if (!createForm.value.kode_kabupaten) {
            Swal.fire({
                icon: 'error',
                title: 'Validasi Data',
                text: 'Kabupaten / Kota wajib dipilih.',
                confirmButtonColor: '#0D542B',
            });
            return;
        }
    } else {
        if (!createForm.value.kode_negara) {
            Swal.fire({
                icon: 'error',
                title: 'Validasi Data',
                text: 'Negara Tempat Bekerja wajib dipilih untuk institusi luar negeri.',
                confirmButtonColor: '#0D542B',
            });
            return;
        }
    }

    isSubmittingCreate.value = true;
    const payload = {
        ...createForm.value,
        bentuk_perusahaan: resolveBentukPerusahaanValue(createForm.value),
    };
    router.post(props.basePath, payload, {
        preserveScroll: true,
        onSuccess: () => {
            isSubmittingCreate.value = false;
            closeCreateModal();
            Swal.fire({
                icon: 'success',
                title: 'Perusahaan Berhasil Disimpan',
                text: `"${createForm.value.nama_perusahaan}" telah resmi ditambahkan ke master terverifikasi.`,
                confirmButtonColor: '#0D542B',
            });
        },
        onError: (err) => {
            isSubmittingCreate.value = false;
            const msg = Object.values(err)[0] || 'Terjadi kesalahan saat menyimpan data.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: msg,
                confirmButtonColor: '#0D542B',
            });
        },
    });
};

// ========================================================
// MODAL 6: SUNTING DATA PERUSAHAAN (SESUAI FORM IDENTIK)
// ========================================================
// State untuk mengontrol tampil atau tertutupnya modal sunting data perusahaan.
const showEditModal = ref(false);
// Referensi hasil scraping LinkedIn pada perusahaan yang sedang disunting dan toggle cuplikan raw JSON.
const activeLinkedInRef = ref(null);
const showRawLinkedInJson = ref(false);
// State penanda proses penyimpanan pembaruan data perusahaan sedang berlangsung.
const isSubmittingEdit = ref(false);
// State objek penampung nilai input pada form sunting data perusahaan.
const editForm = ref({
    id: null,
    jenis_lokasi: 'Dalam Negeri',
    nama_perusahaan: '',
    jenis_perusahaan: 'Perusahaan swasta',
    jenis_perusahaan_lainnya: '',
    homepage: '',
    no_telp_fax: '',
    sektor: '',
    bentuk_perusahaan: 'Perusahaan Terbatas',
    bentuk_perusahaan_lainnya: '',
    jumlah_pegawai: '',
    kode_provinsi: '',
    kode_kabupaten: '',
    kode_negara: 'ID',
    kode_pos: '',
    skala: 'Nasional',
    alamat: '',
});

// Membuka modal sunting perusahaan, mengisi data form, dan memuat daftar kabupatennya.
const openEditModal = async (company) => {
    activeLinkedInRef.value = company.linkedin_reference || null;
    showRawLinkedInJson.value = false;
    const rawBentuk = (company.bentuk_perusahaan || '').trim();
    const isStandardBentuk = !rawBentuk || bentukPerusahaanStandardOptions.includes(rawBentuk);
    editForm.value = {
        id: company.id,
        jenis_lokasi: company.jenis_lokasi || 'Dalam Negeri',
        nama_perusahaan: company.nama_perusahaan || '',
        jenis_perusahaan: company.jenis_perusahaan || 'Perusahaan swasta',
        jenis_perusahaan_lainnya: company.jenis_perusahaan_lainnya || '',
        homepage: company.homepage || '',
        no_telp_fax: company.no_telp_fax || '',
        sektor: company.sektor || '',
        bentuk_perusahaan: isStandardBentuk ? (rawBentuk || 'Perusahaan Terbatas') : 'Lainnya',
        bentuk_perusahaan_lainnya: isStandardBentuk ? '' : rawBentuk,
        jumlah_pegawai: company.jumlah_pegawai || '',
        kode_provinsi: company.kode_provinsi ? String(company.kode_provinsi) : '',
        kode_kabupaten: company.kode_kabupaten ? String(company.kode_kabupaten) : '',
        kode_negara: company.kode_negara || 'ID',
        kode_pos: company.kode_pos || '',
        skala: company.skala || 'Nasional',
        alamat: company.alamat || '',
    };
    showEditModal.value = true;

    // Prefetch daftar kabupaten untuk provinsi yang sedang aktif diedit
    if (company.kode_provinsi) {
        isLoadingKabupatenEdit.value = true;
        availableKabupatensForEdit.value = await fetchKabupatensByProvinsi(company.kode_provinsi);
        isLoadingKabupatenEdit.value = false;
    } else {
        availableKabupatensForEdit.value = [];
    }
};

// Menutup modal sunting perusahaan dan membersihkan state sementara.
const closeEditModal = () => {
    showEditModal.value = false;
    editForm.value.id = null;
    activeLinkedInRef.value = null;
    showRawLinkedInJson.value = false;
    availableKabupatensForEdit.value = [];
};

// Menjaga kode_negara tetap konsisten saat jenis_lokasi pada form tambah/sunting berubah.
watch(() => createForm.value.jenis_lokasi, (newLokasi) => {
    if (newLokasi === 'Luar Negeri') {
        createForm.value.kode_provinsi = '';
        createForm.value.kode_kabupaten = '';
        if (!createForm.value.kode_negara || createForm.value.kode_negara === 'ID') {
            createForm.value.kode_negara = '';
        }
    } else {
        createForm.value.kode_negara = 'ID';
    }
});

watch(() => editForm.value.jenis_lokasi, (newLokasi) => {
    if (newLokasi === 'Luar Negeri') {
        editForm.value.kode_provinsi = '';
        editForm.value.kode_kabupaten = '';
        if (!editForm.value.kode_negara || editForm.value.kode_negara === 'ID') {
            editForm.value.kode_negara = '';
        }
    } else {
        editForm.value.kode_negara = 'ID';
    }
});

// Memvalidasi input lalu mengirimkan pembaruan data perusahaan ke server.
const submitEditForm = () => {
    if (!editForm.value.bentuk_perusahaan) {
        editForm.value.bentuk_perusahaan = editForm.value.jenis_perusahaan;
    }

    if (!editForm.value.nama_perusahaan.trim()) {
        Swal.fire({
            icon: 'error',
            title: 'Validasi Data',
            text: 'Nama Perusahaan / Instansi wajib diisi.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    isSubmittingEdit.value = true;
    const payload = {
        ...editForm.value,
        bentuk_perusahaan: resolveBentukPerusahaanValue(editForm.value),
    };
    router.put(`${props.basePath}/${editForm.value.id}`, payload, {
        preserveScroll: true,
        onSuccess: () => {
            isSubmittingEdit.value = false;
            closeEditModal();
            if (showReviewModal.value) closeReviewModal();
            Swal.fire({
                icon: 'success',
                title: 'Data Berhasil Diperbarui',
                text: 'Informasi institusi telah berhasil diperbarui dan diverifikasi.',
                confirmButtonColor: '#0D542B',
            });
        },
        onError: (err) => {
            isSubmittingEdit.value = false;
            const msg = Object.values(err)[0] || 'Terjadi kendala saat memperbarui data.';
            Swal.fire({
                icon: 'error',
                title: 'Pembaruan Gagal',
                text: msg,
                confirmButtonColor: '#0D542B',
            });
        },
    });
};

// ========================================================
// OPERASI AKSI CEPAT: VERIFIKASI LANGSUNG (TOMBOL V)
// ========================================================
// Menampilkan konfirmasi lalu memverifikasi perusahaan secara langsung sebagai master resmi.
const handleVerifyDirect = (company) => {
    Swal.fire({
        title: 'Verifikasi sebagai Master Resmi?',
        text: `Apakah Anda yakin ingin memverifikasi "${company.nama_perusahaan}" sebagai data master institusi resmi universitas?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Verifikasi Institusi',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#0D542B',
        cancelButtonColor: '#64748B',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(`${props.basePath}/${company.id}/verify`, {}, {
                preserveScroll: true,
                onSuccess: () => {
                    if (showReviewModal.value) closeReviewModal();
                    Swal.fire({
                        icon: 'success',
                        title: 'Institusi Terverifikasi',
                        text: `"${company.nama_perusahaan}" kini berstatus resmi sebagai Master Data Terverifikasi.`,
                        confirmButtonColor: '#0D542B',
                    });
                },
            });
        }
    });
};

// Menyatukan keputusan verifikasi dalam satu menu yang hanya berisi Terima atau Tolak.
const handleVerificationAction = (company, event) => {
    const action = event.target.value;
    event.target.value = '';

    if (action === 'approve') handleVerifyDirect(company);
    if (action === 'reject') openRejectModal(company);
};

// ========================================================
// PENINJAUAN USULAN PEMBARUAN DATA KANTOR PUSAT (ALUMNI)
// ========================================================
// State modal tinjau usulan pembaruan perusahaan dari alumni.
const showUpdateRequestModal = ref(false);
const activeUpdateCompany = ref(null);
const selectedUpdateRequestIndex = ref(0);
const isSubmittingUpdateDecision = ref(false);

// Pemetaan label atribut kanonik perusahaan untuk tabel perbandingan lama vs usulan.
const updateRequestFieldLabels = {
    nama_perusahaan: 'Nama Perusahaan / Instansi',
    jenis_lokasi: 'Jenis Lokasi Kantor Pusat',
    kode_negara: 'Negara',
    kode_provinsi: 'Provinsi',
    kode_kabupaten: 'Kabupaten / Kota',
    jenis_perusahaan: 'Jenis Perusahaan (F11)',
    jenis_perusahaan_lainnya: 'Keterangan Jenis Lainnya',
    bentuk_perusahaan: 'Bentuk Perusahaan',
    skala: 'Skala Perusahaan',
    alamat: 'Alamat Kantor Pusat',
    kode_pos: 'Kode Pos',
    no_telp_fax: 'No. Telp / Fax',
    homepage: 'Website / Homepage',
};

// Mengambil item log usulan pembaruan yang sedang dipilih pada modal.
const activeUpdateRequest = computed(() => {
    const list = activeUpdateCompany.value?.pending_update_requests || [];
    return list[selectedUpdateRequestIndex.value] || null;
});

// Memformat nilai atribut perusahaan agar kode wilayah tampil sebagai nama yang mudah dibaca.
const formatCompanyFieldDisplay = (field, value, companyContext = null) => {
    if (value === null || value === undefined || value === '') return '-';
    if (field === 'kode_provinsi') {
        if (companyContext?.propinsi?.kode_provinsi === value) return companyContext.propinsi.nama_provinsi;
        const found = props.propinsis.find((p) => String(p.kode_provinsi) === String(value));
        return found ? found.nama_provinsi : value;
    }
    if (field === 'kode_kabupaten') {
        if (companyContext?.kabupaten?.kode_kabupaten === value) return companyContext.kabupaten.nama_kabupaten;
        return value;
    }
    if (field === 'kode_negara') {
        const found = props.negaras.find((n) => String(n.kode_negara) === String(value));
        return found ? `${found.nama_negara} (${value})` : value;
    }
    return value;
};

// Menyusun daftar baris perbandingan antara data master saat ini dengan data usulan alumni.
const updateDiffRows = computed(() => {
    const company = activeUpdateCompany.value;
    const req = activeUpdateRequest.value;
    if (!company || !req) return [];

    const changes = req.new_values?.changes || {};
    return Object.entries(changes).map(([field, proposedVal]) => ({
        field,
        label: updateRequestFieldLabels[field] || field,
        currentValue: formatCompanyFieldDisplay(field, company[field], company),
        proposedValue: formatCompanyFieldDisplay(field, proposedVal),
        isChanged: String(company[field] ?? '') !== String(proposedVal ?? ''),
    }));
});

// Membuka modal perbandingan usulan pembaruan untuk perusahaan terpilih.
const openUpdateRequestModal = (company) => {
    activeUpdateCompany.value = company;
    selectedUpdateRequestIndex.value = 0;
    showUpdateRequestModal.value = true;
};

// Menutup modal perbandingan usulan pembaruan.
const closeUpdateRequestModal = () => {
    showUpdateRequestModal.value = false;
    activeUpdateCompany.value = null;
    selectedUpdateRequestIndex.value = 0;
};

// Menyetujui dan menerapkan usulan pembaruan ke data master perusahaan.
const approveActiveUpdateRequest = () => {
    if (!activeUpdateCompany.value || !activeUpdateRequest.value) return;
    isSubmittingUpdateDecision.value = true;
    router.post(
        `${props.basePath}/${activeUpdateCompany.value.id}/update-requests/${activeUpdateRequest.value.id}/approve`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                isSubmittingUpdateDecision.value = false;
                closeUpdateRequestModal();
                Swal.fire({
                    icon: 'success',
                    title: 'Pembaruan Diterapkan',
                    text: 'Data master perusahaan telah diperbarui sesuai usulan alumni.',
                    confirmButtonColor: '#0D542B',
                });
            },
            onError: (err) => {
                isSubmittingUpdateDecision.value = false;
                const msg = Object.values(err)[0] || 'Gagal menerapkan usulan pembaruan.';
                Swal.fire({
                    icon: 'error',
                    title: 'Proses Gagal',
                    text: msg,
                    confirmButtonColor: '#0D542B',
                });
            },
        }
    );
};

// Menolak usulan pembaruan tanpa mengubah data master perusahaan.
const rejectActiveUpdateRequest = () => {
    if (!activeUpdateCompany.value || !activeUpdateRequest.value) return;
    isSubmittingUpdateDecision.value = true;
    router.post(
        `${props.basePath}/${activeUpdateCompany.value.id}/update-requests/${activeUpdateRequest.value.id}/reject`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                isSubmittingUpdateDecision.value = false;
                closeUpdateRequestModal();
                Swal.fire({
                    icon: 'success',
                    title: 'Usulan Ditolak',
                    text: 'Data master perusahaan tetap dipertahankan.',
                    confirmButtonColor: '#0D542B',
                });
            },
            onError: (err) => {
                isSubmittingUpdateDecision.value = false;
                const msg = Object.values(err)[0] || 'Gagal menolak usulan pembaruan.';
                Swal.fire({
                    icon: 'error',
                    title: 'Proses Gagal',
                    text: msg,
                    confirmButtonColor: '#0D542B',
                });
            },
        }
    );
};
</script>

<template>
    <Head :title="pageTitle" />

    <div class="min-h-screen bg-[#F8FAFC] text-slate-800 font-sans flex min-w-[1280px]">
        <!-- Sidebar Resmi Super Admin -->
        <AdminFakultasSidebar v-if="isFaculty" :user="user" :fakultas="fakultas" />
        <AdminProdiSidebar v-else-if="isProdi" :user="user" :prodi="prodi" />
        <SuperAdminSidebar v-else :user="user" />

        <!-- Area Konten Utama -->
        <div class="flex-1 flex flex-col min-w-0 lg:pl-72">
            <!-- Header Solid Hijau Resmi UKDW #0D542B (Sesuai Gambar 3) -->
            <header class="admin-page-header bg-[#0D542B] text-white pt-8 pb-16 px-4 sm:px-6 lg:px-8 border-b border-emerald-900/40">
                <div class="w-full flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div>
                        <!-- Breadcrumbs -->
                        <nav class="flex items-center gap-2 text-xs text-emerald-100 font-medium mb-2.5">
                            <Link :href="dashboardPath" class="hover:text-white transition-colors flex items-center gap-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                                </svg>
                                <span>Dashboard</span>
                            </Link>
                            <span class="text-emerald-300/60">/</span>
                            <span class="text-white font-bold bg-white/10 px-2 py-0.5 rounded-md">Master Perusahaan</span>
                        </nav>

                        <h1 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-white tracking-tight">
                            Pengelolaan Master Perusahaan & Kemitraan
                        </h1>
                        <p class="text-emerald-100/90 text-xs sm:text-sm font-normal mt-1.5 max-w-2xl leading-relaxed">
                            {{ pageDescription }}
                        </p>

                        <!-- Tombol Aksi Cepat Header -->
                        <div class="flex items-center gap-3 mt-4 flex-wrap">
                            <button
                                type="button"
                                v-if="canCreate"
                                @click="openCreateModal"
                                class="px-4 py-2 bg-white text-[#0D542B] hover:bg-emerald-50 font-bold text-xs rounded-lg transition-colors flex items-center gap-2 cursor-pointer shadow-sm"
                                title="Tambah entri perusahaan baru ke master data resmi"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                </svg>
                                <span>Tambah Perusahaan Baru</span>
                            </button>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Main Content Container dengan Negative Top Margin (-mt-10) Menumpuk Header Hijau -->
            <main class="admin-page-main w-full -mt-10 px-4 sm:px-6 lg:px-8 space-y-6 pb-12">
                <!-- 5 Kartu Statistik Interaktif & Filter Cepat (Bisa Diklik!) -->
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5 sm:gap-4">
                    <!-- 1. Total Institusi (Filter: Semua Status) -->
                    <div
                        @click="filterByStatus('all')"
                        class="bg-white rounded-xl p-4.5 border cursor-pointer transition-all select-none"
                        :class="statusFilter === 'all' ? 'border-[#0D542B] ring-1 ring-[#0D542B] shadow-xs' : 'border-slate-200 hover:border-slate-300 shadow-2xs'"
                        title="Klik untuk menampilkan seluruh perusahaan"
                    >
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Perusahaan</p>
                            <span v-if="statusFilter === 'all'" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-[#0D542B] text-white">Aktif</span>
                        </div>
                        <p class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-1.5">{{ stats.total_all }}</p>
                        <p class="text-xs text-slate-500 mt-1">Semua data terdaftar</p>
                    </div>

                    <!-- 2. Menunggu Peninjauan (Filter: Menunggu Verifikasi) -->
                    <div
                        @click="filterByStatus('Menunggu Verifikasi')"
                        class="bg-white rounded-xl p-4.5 border cursor-pointer transition-all select-none flex flex-col justify-between"
                        :class="statusFilter === 'Menunggu Verifikasi' ? 'border-[#0D542B] ring-1 ring-[#0D542B] shadow-xs' : 'border-slate-200 hover:border-slate-300 shadow-2xs'"
                        title="Klik untuk memfilter perusahaan yang menunggu verifikasi"
                    >
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Menunggu Peninjauan</p>
                            <span v-if="statusFilter === 'Menunggu Verifikasi'" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-[#0D542B] text-white">Aktif</span>
                        </div>
                        <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 tracking-tight mt-1.5">{{ stats.total_pending_all }}</p>
                        <p class="text-xs text-slate-500 mt-1">Perlu tindakan verifikasi</p>
                    </div>

                    <!-- 3. Master Terverifikasi (Filter: Terverifikasi) -->
                    <div
                        @click="filterByStatus('Terverifikasi')"
                        class="bg-white rounded-xl p-4.5 border cursor-pointer transition-all select-none flex flex-col justify-between"
                        :class="statusFilter === 'Terverifikasi' ? 'border-[#0D542B] ring-1 ring-[#0D542B] shadow-xs' : 'border-slate-200 hover:border-slate-300 shadow-2xs'"
                        title="Klik untuk memfilter master perusahaan resmi terverifikasi"
                    >
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Master Terverifikasi</p>
                            <span v-if="statusFilter === 'Terverifikasi'" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-[#0D542B] text-white">Aktif</span>
                        </div>
                        <p class="text-2xl sm:text-3xl font-extrabold text-[#0D542B] tracking-tight mt-1.5">{{ stats.total_verified }}</p>
                        <p class="text-xs text-slate-500 mt-1">Mitra sah universitas</p>
                    </div>

                    <!-- 4. Usulan Ditolak (Filter: Ditolak) -->
                    <div
                        @click="filterByStatus('Ditolak')"
                        class="bg-white rounded-xl p-4.5 border cursor-pointer transition-all select-none flex flex-col justify-between"
                        :class="statusFilter === 'Ditolak' ? 'border-[#0D542B] ring-1 ring-[#0D542B] shadow-xs' : 'border-slate-200 hover:border-slate-300 shadow-2xs'"
                        title="Klik untuk memfilter pengajuan yang ditolak"
                    >
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Usulan Ditolak</p>
                            <span v-if="statusFilter === 'Ditolak'" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-[#0D542B] text-white">Aktif</span>
                        </div>
                        <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 tracking-tight mt-1.5">{{ stats.total_rejected }}</p>
                        <p class="text-xs text-slate-500 mt-1">Tidak memenuhi syarat</p>
                    </div>

                    <!-- 5. Usulan Pembaruan Data Alumni (Filter: update_request) -->
                    <div
                        @click="filterByStatus('update_request')"
                        class="bg-white rounded-xl p-4.5 border cursor-pointer transition-all select-none flex flex-col justify-between"
                        :class="statusFilter === 'update_request' ? 'border-[#0D542B] ring-1 ring-[#0D542B] shadow-xs' : 'border-slate-200 hover:border-slate-300 shadow-2xs'"
                        title="Klik untuk memfilter perusahaan dengan usulan pembaruan data dari alumni"
                    >
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">Usulan Pembaruan</p>
                            <span v-if="statusFilter === 'update_request'" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-[#0D542B] text-white">Aktif</span>
                        </div>
                        <p class="text-2xl sm:text-3xl font-extrabold text-slate-800 tracking-tight mt-1.5">{{ stats.total_update_requests || 0 }}</p>
                        <p class="text-xs text-slate-500 mt-1">Perbaikan data alumni</p>
                    </div>
                </div>

                <!-- Bilah Penyaringan & Pencarian (Format Identik Gambar 3) -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-2xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold text-slate-900 uppercase tracking-wider">
                                Filter & Pencarian Perusahaan
                            </span>
                            <span v-if="statusFilter !== 'all'" class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-300">
                                Status: {{ statusFilter === 'update_request' ? 'Ada Usulan Pembaruan' : statusFilter }}
                            </span>
                        </div>
                        <button
                            v-if="hasActiveFilters"
                            @click="resetFilters"
                            class="text-xs font-bold text-slate-500 hover:text-[#0D542B] transition-colors cursor-pointer"
                        >
                            Reset Filter
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 text-xs">
                        <!-- Kotak Pencarian -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Cari Nama / Alamat</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                    </svg>
                                </span>
                                <input
                                    type="text"
                                    v-model="search"
                                    @input="handleSearch"
                                    placeholder="Ketik nama perusahaan..."
                                    class="w-full pl-8 pr-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                                />
                            </div>
                        </div>

                        <!-- Filter Program Studi -->
                        <div v-if="canFilterProdi">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Program Studi</label>
                            <select
                                v-model="selectedProdiId"
                                @change="applyFilters"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                            >
                                <option value="">Semua Program Studi</option>
                                <option v-for="p in prodis" :key="p.kode_prodi" :value="p.kode_prodi">
                                    {{ p.kode_prodi ? `[${p.kode_prodi}] ` : '' }}{{ p.nama_prodi }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Status Verifikasi -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Status Verifikasi</label>
                            <select
                                v-model="statusFilter"
                                @change="applyFilters"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                            >
                                <option value="all">Semua Status</option>
                                <option value="Menunggu Verifikasi">Menunggu Verifikasi</option>
                                <option value="Terverifikasi">Master Terverifikasi</option>
                                <option value="Ditolak">Usulan Ditolak</option>
                                <option value="update_request">Ada Usulan Pembaruan</option>
                            </select>
                        </div>

                        <!-- Filter Lingkup Keterkaitan (Opsi A: menyesuaikan saat Prodi dipilih atau Semua Prodi) -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Lingkup Keterkaitan</label>
                            <select
                                v-model="scope"
                                @change="applyFilters"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                            >
                                <option v-for="opt in scopeOptions" :key="opt.value" :value="opt.value">
                                    {{ opt.label }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Baris Filter Wilayah & Atribut Lanjutan (Cascading) -->
                    <div class="pt-3 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 text-xs">
                        <!-- Filter Negara -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Negara</label>
                            <select
                                v-model="selectedKodeNegara"
                                @change="handleNegaraChangeFilter"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                            >
                                <option value="">Semua Negara</option>
                                <option v-if="negaraOptions.some(n => n.kode_negara === 'ID')" value="ID">Indonesia</option>
                                <option value="Luar Negeri">Luar Negeri (Semua)</option>
                                <option
                                    v-for="neg in negaraOptions.filter(n => n.kode_negara !== 'ID')"
                                    :key="neg.kode_negara"
                                    :value="neg.kode_negara"
                                >
                                    {{ neg.nama_negara }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Provinsi -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Provinsi</label>
                            <select
                                v-model="selectedPropinsiId"
                                @change="handlePropinsiChangeFilter"
                                :disabled="selectedKodeNegara !== '' && selectedKodeNegara !== 'ID'"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
                            >
                                <option value="">Semua Provinsi</option>
                                <option v-for="prov in (filterOptions?.provinsi || propinsis)" :key="prov.kode_provinsi" :value="prov.kode_provinsi">
                                    {{ prov.nama_provinsi }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Kabupaten / Kota -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">
                                Kabupaten / Kota
                                <span v-if="isLoadingKabupatenFilter" class="text-slate-400 font-normal ml-1">(Memuat...)</span>
                            </label>
                            <select
                                v-model="selectedKabupatenId"
                                @change="applyFilters"
                                :disabled="(selectedKodeNegara !== '' && selectedKodeNegara !== 'ID')"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
                            >
                                <option value="">Semua Kabupaten / Kota</option>
                                <option v-for="kab in availableKabupatensForFilter" :key="kab.kode_kabupaten" :value="kab.kode_kabupaten">
                                    {{ kab.nama_kabupaten }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Skala Perusahaan -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Skala Perusahaan</label>
                            <select
                                v-model="selectedSkala"
                                @change="applyFilters"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                            >
                                <option value="">Semua Skala</option>
                                <option v-for="skalaOpt in (filterOptions?.skala || [])" :key="skalaOpt" :value="skalaOpt">
                                    {{ skalaOpt }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Jenis Perusahaan -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Jenis Perusahaan</label>
                            <select
                                v-model="selectedJenisPerusahaan"
                                @change="applyFilters"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                            >
                                <option value="">Semua Jenis</option>
                                <option v-for="jenisOpt in (filterOptions?.jenis_perusahaan || [])" :key="jenisOpt" :value="jenisOpt">
                                    {{ jenisOpt }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Bidang Pekerjaan Alumni Terhubung -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Bidang</label>
                            <select
                                v-model="selectedBidang"
                                @change="applyFilters"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                            >
                                <option value="">Semua Bidang</option>
                                <option v-for="bidangOpt in (filterOptions?.bidang || [])" :key="bidangOpt" :value="bidangOpt">
                                    {{ bidangOpt }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Unit / Divisi Alumni Terhubung -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Unit / Divisi</label>
                            <select
                                v-model="selectedUnit"
                                @change="applyFilters"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                            >
                                <option value="">Semua Unit / Divisi</option>
                                <option v-for="unitOpt in (filterOptions?.unit || [])" :key="unitOpt" :value="unitOpt">
                                    {{ unitOpt }}
                                </option>
                            </select>
                        </div>

                        <!-- Pengurutan Daftar Perusahaan -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Urutkan</label>
                            <select
                                v-model="selectedSort"
                                @change="applyFilters"
                                class="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                            >
                                <option value="latest">Terbaru Diperbarui</option>
                                <option value="alumni_desc">Alumni Terbanyak - Paling Sedikit</option>
                                <option value="alumni_asc">Alumni Paling Sedikit - Terbanyak</option>
                                <option value="nama_asc">Nama Perusahaan (A - Z)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Bilah Info Jumlah Data & Per Page -->
                <div class="flex items-center justify-between text-xs text-slate-600 px-1">
                    <div class="flex items-center gap-2">
                        <span>Tampilkan:</span>
                        <select
                            v-model="perPage"
                            @change="applyFilters"
                            class="px-2 py-1 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-[#0D542B] font-medium cursor-pointer"
                        >
                            <option :value="10">10</option>
                            <option :value="25">25</option>
                            <option :value="50">50</option>
                        </select>
                        <span>data per halaman</span>
                    </div>
                    <span>
                        Menampilkan <strong>{{ companies.from || 0 }} - {{ companies.to || 0 }}</strong> dari total <strong>{{ companies.total || 0 }}</strong> institusi terdaftar
                    </span>
                </div>

                <!-- Tabel Data Master & Usulan Perusahaan (Rapi & Bersih) -->
                <div class="bg-white border border-slate-200 rounded-2xl overflow-x-auto shadow-2xs">
                    <table class="w-full min-w-full text-left border-collapse text-xs bg-white">
                        <thead>
                            <tr class="bg-slate-50 text-slate-800 font-bold border-b border-slate-200 text-[11px] whitespace-nowrap">
                                <th class="border-r border-slate-200 px-3 py-3 text-center w-12">No</th>
                                <th class="border-r border-slate-200 px-3.5 py-3 min-w-[200px]">Nama Institusi / Perusahaan</th>
                                <th class="border-r border-slate-200 px-3.5 py-3 min-w-[200px]">Wilayah & Alamat Kantor</th>
                                <th class="border-r border-slate-200 px-3.5 py-3 min-w-[170px]">Pengaju Usulan</th>
                                <th class="border-r border-slate-200 px-3.5 py-3 min-w-[210px]">Status & Info Verifikasi</th>
                                <th class="border-r border-slate-200 px-3.5 py-3 min-w-[190px]">Rekomendasi Master</th>
                                <th class="px-4 py-3 text-center min-w-[230px] whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-if="!companies.data || companies.data.length === 0">
                                <td colspan="7" class="p-8 text-center text-slate-400 italic">
                                    Tidak ada data institusi yang sesuai dengan kriteria penyaringan saat ini.
                                </td>
                            </tr>
                            <tr
                                v-for="(company, index) in companies.data"
                                :key="company.id"
                                class="hover:bg-slate-50/80 transition-colors"
                            >
                                <!-- No -->
                                <td class="border-r border-slate-100 px-3 py-3 text-center text-slate-600 font-medium">
                                    {{ ((companies.current_page - 1) * companies.per_page) + index + 1 }}
                                </td>

                                <!-- Nama Perusahaan & Karakteristik -->
                                <td class="border-r border-slate-100 px-3.5 py-3">
                                    <div class="font-bold text-slate-900 leading-snug">
                                        {{ company.nama_perusahaan }}
                                    </div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        <span>{{ company.skala || 'Nasional' }}</span>
                                        <span v-if="company.jenis_perusahaan"> - {{ company.jenis_perusahaan }}</span>
                                    </div>
                                    <div v-if="company.homepage" class="text-[10px] text-slate-600 font-mono mt-0.5 truncate max-w-[180px]">
                                        {{ company.homepage }}
                                    </div>
                                </td>

                                <!-- Wilayah & Alamat Kantor -->
                                <td class="border-r border-slate-100 px-3.5 py-3 text-slate-700">
                                    <div v-if="company.alamat" class="font-medium text-slate-900 leading-snug mb-0.5">
                                        {{ company.alamat }}
                                    </div>
                                    <div class="text-slate-600 text-[11px]">
                                        <span v-if="company.kabupaten">{{ company.kabupaten.nama_kabupaten }}, </span>
                                        <span v-if="company.propinsi">{{ company.propinsi.nama_provinsi }}</span>
                                        <span v-if="!company.kabupaten && !company.propinsi">{{ company.kode_negara || 'ID' }}</span>
                                        <span v-if="company.kode_pos" class="font-mono text-slate-400"> ({{ company.kode_pos }})</span>
                                    </div>
                                    <div class="text-[10px] text-slate-400 mt-0.5">
                                        {{ company.jenis_lokasi || 'Dalam Negeri' }} - {{ company.kode_negara || 'ID' }}
                                    </div>
                                </td>

                                <!-- Kolom Pengaju Usulan / Alumni Terkait -->
                                <td class="border-r border-slate-100 px-3.5 py-3">
                                    <!-- Jika sedang memfilter prodi dan ada alumni dari prodi tersebut yang bekerja di sini -->
                                    <div v-if="selectedProdiId && getFilteredProdiAlumni(company)">
                                        <div class="font-semibold text-slate-900 leading-tight">
                                            {{ getAlumniDisplayName(getFilteredProdiAlumni(company)) }}
                                        </div>
                                        <div class="text-slate-500 text-[11px] font-mono mt-0.5">
                                            {{ getFilteredProdiAlumni(company).nim || '-' }} - {{ getAlumniProdi(getFilteredProdiAlumni(company)) }}
                                        </div>
                                        <div class="mt-1.5 flex flex-col gap-1">
                                            <span class="inline-block text-[10px] font-semibold text-[#0D542B] bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded leading-tight">
                                                {{ getAlumniFromFilteredProdi(company).length }} alumni {{ getSelectedProdiName() }} bekerja di sini
                                            </span>
                                            <span v-if="company.creator?.biodata && String(company.creator.biodata.kode_prodi) !== String(selectedProdiId)" class="text-[10px] text-slate-400">
                                                Pengusul awal: {{ getAlumniDisplayName(company.creator.biodata) }} ({{ getAlumniProdi(company.creator.biodata) }})
                                            </span>
                                        </div>
                                    </div>
                                    <div v-else-if="company.creator?.biodata">
                                        <div class="font-semibold text-slate-900 leading-tight">
                                            {{ getAlumniDisplayName(company.creator.biodata) }}
                                        </div>
                                        <div class="text-slate-500 text-[11px] font-mono mt-0.5">
                                            {{ company.creator.biodata.nim || '-' }} - {{ getAlumniProdi(company.creator.biodata) }}
                                        </div>
                                        <div v-if="company.linkedin_reference" class="mt-1 flex flex-wrap items-center gap-1">
                                            <span class="inline-block text-[10px] font-semibold text-sky-800 bg-sky-50 border border-sky-200 px-2 py-0.5 rounded leading-tight">
                                                Sinkronisasi LinkedIn Alumni
                                            </span>
                                        </div>
                                        <div class="text-[10px] text-slate-400 mt-0.5">
                                            Diajukan: {{ formatDate(company.created_at) }}
                                        </div>
                                    </div>
                                    <div v-else-if="company.creator">
                                        <div class="font-semibold text-slate-900 leading-tight">
                                            {{ company.creator.name }}
                                        </div>
                                        <div class="text-slate-500 text-[11px] mt-0.5">
                                            Role: {{ getRoleLabel(company.creator.role) }}
                                        </div>
                                        <div class="text-[10px] text-slate-400 mt-0.5">
                                            Dibuat Manual: {{ formatDate(company.created_at) }}
                                        </div>
                                    </div>
                                    <span v-else class="text-slate-400 italic text-[11px]">Master Internal Sistem</span>
                                </td>

                                <!-- Kolom Status & Info Verifikasi -->
                                <td class="border-r border-slate-100 px-3.5 py-3">
                                    <div class="mb-1">
                                        <span
                                            v-if="company.status_verifikasi === 'Terverifikasi'"
                                            class="inline-block px-2.5 py-0.5 text-[10px] font-semibold rounded-full bg-emerald-50 text-[#0D542B] border border-emerald-200"
                                        >
                                            Terverifikasi
                                        </span>
                                        <span
                                            v-else-if="company.status_verifikasi === 'Menunggu Verifikasi'"
                                            class="inline-block px-2.5 py-0.5 text-[10px] font-semibold rounded-full bg-gray-100 text-gray-700 border border-gray-200"
                                        >
                                            Menunggu Peninjauan
                                        </span>
                                        <span
                                            v-else-if="company.status_verifikasi === 'Ditolak'"
                                            class="inline-block px-2.5 py-0.5 text-[10px] font-semibold rounded-full bg-gray-100 text-gray-600 border border-gray-200"
                                        >
                                            Ditolak
                                        </span>
                                        <span
                                            v-else
                                            class="inline-block px-2.5 py-0.5 text-[10px] font-semibold rounded-full bg-gray-100 text-gray-700 border border-gray-200"
                                        >
                                            {{ company.status_verifikasi }}
                                        </span>
                                    </div>

                                    <div v-if="company.status_verifikasi === 'Terverifikasi'" class="text-[10px] text-slate-600 leading-tight space-y-0.5">
                                        <div>
                                            <span class="text-slate-400">Oleh:</span>
                                            <strong class="text-slate-800 ml-1">
                                                {{ company.latest_verification_log?.user?.name || company.creator?.name || 'Super Administrator' }}
                                            </strong>
                                        </div>
                                        <div class="text-slate-500">
                                            Role: {{ getRoleLabel(company.latest_verification_log?.user?.role || company.creator?.role || 'superadmin') }}
                                        </div>
                                        <div class="text-slate-400 font-mono">
                                            {{ formatDate(company.latest_verification_log?.created_at || company.updated_at) }}
                                        </div>
                                    </div>
                                    <div v-else-if="company.status_verifikasi === 'Ditolak'" class="text-[10px] text-slate-600 leading-tight space-y-0.5">
                                        <div>
                                            <span class="text-slate-400">Ditolak oleh:</span>
                                            <strong class="text-slate-800 ml-1">
                                                {{ company.latest_verification_log?.user?.name || 'Super Administrator' }}
                                            </strong>
                                        </div>
                                        <div class="text-slate-400 font-mono">
                                            {{ formatDate(company.latest_verification_log?.created_at || company.updated_at) }}
                                        </div>
                                    </div>
                                    <div v-else class="text-[10px] text-slate-400 italic">
                                        Belum diverifikasi oleh admin
                                    </div>

                                    <!-- Penanda halus jika ada usulan pembaruan data kantor pusat dari alumni -->
                                    <div
                                        v-if="company.pending_update_requests && company.pending_update_requests.length > 0"
                                        class="mt-2 pt-1.5 border-t border-slate-100 space-y-0.5"
                                    >
                                        <span class="inline-block px-2 py-0.5 text-[10px] font-semibold rounded-full bg-slate-100 text-slate-700 border border-slate-300">
                                            Ada Usulan Pembaruan{{ company.pending_update_requests.length > 1 ? ` (${company.pending_update_requests.length})` : '' }}
                                        </span>
                                        <div class="text-[10px] text-slate-500 truncate max-w-[190px]">
                                            Pengusul: {{ company.pending_update_requests[0]?.user?.name || 'Alumni' }}
                                        </div>
                                    </div>
                                </td>

                                <!-- Rekomendasi Master -->
                                <td class="border-r border-slate-100 px-3.5 py-3">
                                    <div v-if="company.recommendations && company.recommendations.length > 0" class="space-y-1.5">
                                        <div
                                            v-for="rec in company.recommendations"
                                            :key="rec.id"
                                            class="p-1.5 bg-slate-50 border border-slate-200 rounded text-[11px]"
                                        >
                                            <div class="flex items-start justify-between gap-1">
                                                <div class="font-semibold text-slate-900 truncate">{{ rec.nama_perusahaan }}</div>
                                                <button
                                                    type="button"
                                                    @click="openRecommendationDetail(rec)"
                                                    class="inline-flex items-center justify-center w-5 h-5 shrink-0 rounded border border-slate-300 text-slate-600 hover:text-[#0D542B] hover:border-[#0D542B] transition-colors cursor-pointer"
                                                    title="Lihat detail rekomendasi master"
                                                    aria-label="Lihat detail rekomendasi master"
                                                >
                                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <circle cx="12" cy="12" r="9" stroke-width="2" />
                                                        <path stroke-linecap="round" stroke-width="2" d="M12 11v5m0-8h.01" />
                                                    </svg>
                                                </button>
                                            </div>
                                            <div class="text-slate-500 text-[10px] truncate">
                                                {{ rec.nama_kabupaten || '-' }}, {{ rec.nama_provinsi || '-' }}
                                            </div>
                                            <div class="mt-1">
                                                <button
                                                    type="button"
                                                    @click="openConsolidateModal(company, rec)"
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 bg-[#0D542B] hover:bg-[#08381c] text-white font-semibold rounded text-[10px] transition-colors cursor-pointer"
                                                    title="Buka dialog konsolidasi master resmi"
                                                >
                                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                    </svg>
                                                    <span>Sinkronkan</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div v-else-if="company.isLoadingRecommendations" class="text-[11px] text-slate-500 italic">
                                        Menyiapkan rekomendasi...
                                    </div>
                                    <span v-else class="text-slate-400 italic text-[11px]">Tidak ada master yang cukup mirip</span>
                                </td>

                                <!-- Kolom aksi memisahkan navigasi data dari satu dropdown keputusan verifikasi. -->
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <div class="flex min-w-[210px] flex-col items-stretch justify-center gap-2">
                                        <select
                                            v-if="company.status_verifikasi !== 'Terverifikasi'"
                                            aria-label="Pilih keputusan verifikasi"
                                            class="h-9 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-[11px] font-semibold text-slate-700 outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200 cursor-pointer"
                                            @change="handleVerificationAction(company, $event)"
                                        >
                                            <option value="">Pilih keputusan verifikasi</option>
                                            <option value="approve">Terima sebagai master resmi</option>
                                            <option v-if="company.status_verifikasi !== 'Ditolak'" value="reject">Tolak usulan</option>
                                        </select>

                                        <button
                                            v-if="company.pending_update_requests && company.pending_update_requests.length > 0"
                                            type="button"
                                            @click="openUpdateRequestModal(company)"
                                            class="inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 text-[11px] font-bold text-slate-700 transition-colors hover:border-[#0D542B] hover:text-[#0D542B] cursor-pointer"
                                            title="Tinjau perbandingan usulan pembaruan data dari alumni"
                                        >
                                            <span>Tinjau Usulan</span>
                                        </button>

                                        <button
                                            type="button"
                                            @click="openAlumniModal(company)"
                                            class="inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 text-[11px] font-bold text-slate-700 transition-colors hover:bg-slate-50 cursor-pointer"
                                            :title="`Lihat daftar alumni (${getCompanyAlumniCount(company)})`"
                                        >
                                            <span>Lihat daftar alumni</span>
                                            <span class="rounded-full border border-slate-200 bg-white px-1.5 py-0.5 text-[10px]">{{ getCompanyAlumniCount(company) }}</span>
                                        </button>

                                        <!-- Ikon detail, sunting, dan hapus memiliki tooltip serta label aksesibilitas yang jelas. -->
                                        <div class="flex h-9 items-center justify-center gap-1.5">
                                            <button
                                                type="button"
                                                @click="openReviewModal(company)"
                                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900 cursor-pointer"
                                                title="Lihat detail perusahaan"
                                                aria-label="Lihat detail perusahaan"
                                            >
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                            </button>
                                            <button
                                                type="button"
                                                @click="openEditModal(company)"
                                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900 cursor-pointer"
                                                title="Sunting data perusahaan"
                                                aria-label="Sunting data perusahaan"
                                            >
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </button>
                                            <button
                                                type="button"
                                                @click="confirmDeleteCompany(company)"
                                                class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-600 transition-colors hover:bg-slate-50 hover:text-rose-700 cursor-pointer"
                                                title="Hapus data perusahaan"
                                                aria-label="Hapus data perusahaan"
                                            >
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>

                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination master perusahaan memakai kontrol bersama agar label dan nomor halaman konsisten. -->
                <PaginationControls :pagination="companies" summary-label="perusahaan" />
            </main>

            <!-- Footer Institusional -->
            <footer class="text-slate-400 text-xs text-center mt-12 py-6 border-t border-slate-200">
                &copy; {{ new Date().getFullYear() }} Universitas Kristen Duta Wacana. Hak Cipta Dilindungi.
            </footer>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL 1: DAFTAR ALUMNI BEKERJA (MENU LIST HAMBURGER)     -->
    <!-- ======================================================== -->
    <div
        v-if="showAlumniModal && activeCompanyForAlumni"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4"
    >
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-3xl max-h-[90vh] flex flex-col">
            <!-- Header Modal -->
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50 rounded-t-2xl">
                <div>
                    <h3 class="text-base font-bold text-slate-900">
                        Daftar Alumni Bekerja
                    </h3>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Institusi: <strong class="text-[#0D542B]">{{ activeCompanyForAlumni.nama_perusahaan }}</strong>
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeAlumniModal"
                    class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-200 transition-colors cursor-pointer"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Bilah Pencarian Cepat di Dalam Modal -->
            <div class="p-4 border-b border-slate-200 bg-white flex items-center justify-between gap-4 text-xs">
                <div class="relative flex-1">
                    <span class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </span>
                    <input
                        type="text"
                        v-model="alumniSearchQuery"
                        placeholder="Cari berdasarkan nama alumni, NIM, prodi, atau jabatan..."
                        class="w-full pl-8 pr-3 py-1.5 border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                    />
                </div>
                <span class="text-slate-600 font-medium whitespace-nowrap">
                    Total: <strong>{{ filteredAlumniList.length }} Alumni</strong>
                </span>
            </div>

            <!-- Badan Tabel Alumni -->
            <div class="overflow-y-auto p-4 flex-1">
                <table class="w-full text-left border-collapse border border-slate-200 text-xs bg-white rounded-xl overflow-hidden">
                    <thead>
                        <tr class="bg-slate-50 text-slate-800 font-bold border-b border-slate-200 text-[11px]">
                            <th class="border border-slate-200 px-3 py-2 text-center w-10">No</th>
                            <th class="border border-slate-200 px-3 py-2 min-w-[180px]">Nama Mahasiswa / Alumni</th>
                            <th class="border border-slate-200 px-3 py-2 w-28">NIM</th>
                            <th class="border border-slate-200 px-3 py-2 min-w-[150px]">Program Studi</th>
                            <th class="border border-slate-200 px-3 py-2 w-28 text-center">Tahun Lulus</th>
                            <th class="border border-slate-200 px-3 py-2 min-w-[140px]">Jabatan / Posisi</th>
                            <th class="border border-slate-200 px-3 py-2 text-center w-20">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="filteredAlumniList.length === 0">
                            <td colspan="7" class="border border-slate-200 p-6 text-center text-slate-400 italic">
                                Belum ada data alumni yang tercatat aktif bekerja pada institusi ini.
                            </td>
                        </tr>
                        <tr
                            v-for="(alumni, idx) in filteredAlumniList"
                            :key="alumni.id || idx"
                            class="hover:bg-slate-50/80 transition-colors"
                        >
                            <td class="border border-slate-200 px-3 py-2 text-center text-slate-600 font-medium">
                                {{ idx + 1 }}
                            </td>
                            <td class="border border-slate-200 px-3 py-2 font-bold text-slate-900">
                                {{ getAlumniDisplayName(alumni) }}
                            </td>
                            <td class="border border-slate-200 px-3 py-2 font-mono text-slate-700">
                                {{ alumni.nim || '-' }}
                            </td>
                            <td class="border border-slate-200 px-3 py-2 text-slate-700">
                                {{ getAlumniProdi(alumni) }}
                            </td>
                            <td class="border border-slate-200 px-3 py-2 text-center text-slate-700">
                                {{ getAlumniAngkatan(alumni) }}
                            </td>
                            <td class="border border-slate-200 px-3 py-2 text-slate-800 font-medium">
                                {{ getAlumniJabatan(alumni) }}
                            </td>
                            <td class="border border-slate-200 px-3 py-2 text-center">
                                <Link
                                    v-if="alumni.id"
                                    :href="alumniDetailPath(alumni.id)"
                                    class="inline-flex items-center justify-center p-1.5 text-blue-700 hover:bg-blue-50 rounded transition-colors"
                                    title="Lihat Detail Profil Alumni"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </Link>
                                <span v-else class="text-slate-400 text-[11px]">-</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Footer Modal -->
            <div class="px-6 py-3 border-t border-slate-200 bg-slate-50 rounded-b-2xl flex justify-end">
                <button
                    type="button"
                    @click="closeAlumniModal"
                    class="px-5 py-2 bg-slate-700 hover:bg-slate-800 text-white font-bold rounded-xl text-xs transition-colors cursor-pointer"
                >
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL 2: PENINJAUAN LENGKAP USULAN PERUSAHAAN             -->
    <!-- ======================================================== -->
    <div
        v-if="showReviewModal && activeCompanyForReview"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4"
    >
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-3xl max-h-[92vh] flex flex-col">
            <!-- Header Modal -->
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50 rounded-t-2xl">
                <div>
                    <h3 class="text-base font-bold text-slate-900">
                        Peninjauan Usulan Perusahaan Alumni
                    </h3>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Verifikasi keabsahan data usulan institusi kerja dan konsolidasi terhadap master data terdaftar.
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeReviewModal"
                    class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-200 transition-colors cursor-pointer"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Badan Modal Scrollable -->
            <div class="overflow-y-auto p-6 space-y-5 text-xs flex-1">
                <!-- 1. Data Usulan Institusi -->
                <div class="border border-slate-200 rounded-xl p-4 bg-slate-50/70 space-y-2.5">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                        <span class="font-bold text-slate-700 tracking-wider text-[11px] uppercase">
                            1. DATA USULAN INSTITUSI KERJA
                        </span>
                        <span
                            class="px-2.5 py-0.5 rounded text-[11px] font-semibold border"
                            :class="activeCompanyForReview.status_verifikasi === 'Terverifikasi' ? 'bg-slate-100 text-[#0D542B] border-[#0D542B]/40' : 'bg-slate-100 text-slate-800 border-slate-300'"
                        >
                            {{ activeCompanyForReview.status_verifikasi || 'Menunggu Peninjauan' }}
                        </span>
                    </div>

                    <div>
                        <span class="text-slate-500 text-[11px] block">Nama Institusi / Perusahaan:</span>
                        <div class="text-base font-bold text-slate-900">{{ activeCompanyForReview.nama_perusahaan }}</div>
                    </div>

                    <div>
                        <span class="text-slate-500 text-[11px] block">Alamat Lengkap Kantor:</span>
                        <div class="font-medium text-slate-900">{{ activeCompanyForReview.alamat || 'Alamat tidak dicantumkan' }}</div>
                    </div>

                    <div class="pt-2 border-t border-slate-200">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-5 gap-y-2 text-[11px]">
                            <div
                                v-for="field in getCompanyDetailFields(activeCompanyForReview)"
                                :key="field.label"
                                class="grid grid-cols-[minmax(130px,0.7fr)_minmax(0,1fr)] gap-2 border-b border-slate-100 py-1.5"
                            >
                                <span class="text-slate-500">{{ field.label }}</span>
                                <strong class="text-slate-900 break-words">{{ field.value }}</strong>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Referensi LinkedIn di Modal Detail -->
                <div v-if="activeCompanyForReview.linkedin_reference" class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-[#0D542B]">
                            Referensi Hasil Scraping LinkedIn
                        </span>
                        <div class="flex items-center gap-2">
                            <a
                                v-if="activeCompanyForReview.linkedin_reference.company_linkedin_url"
                                :href="activeCompanyForReview.linkedin_reference.company_linkedin_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center rounded-lg bg-[#0D542B] px-2.5 py-1 text-[11px] font-bold text-white hover:bg-[#093d1f] transition-colors"
                            >
                                Halaman Perusahaan LinkedIn
                            </a>
                            <a
                                v-else-if="activeCompanyForReview.linkedin_reference.linkedin_url"
                                :href="activeCompanyForReview.linkedin_reference.linkedin_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center rounded-lg bg-[#0D542B] px-2.5 py-1 text-[11px] font-bold text-white hover:bg-[#093d1f] transition-colors"
                            >
                                Profil LinkedIn Alumni
                            </a>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-[11px] text-slate-700">
                        <p v-if="activeCompanyForReview.linkedin_reference.position">
                            <span class="font-semibold text-slate-500">Posisi:</span> {{ activeCompanyForReview.linkedin_reference.position }}
                        </p>
                        <p v-if="activeCompanyForReview.linkedin_reference.industry">
                            <span class="font-semibold text-slate-500">Industri:</span> {{ activeCompanyForReview.linkedin_reference.industry }}
                        </p>
                        <p>
                            <span class="font-semibold text-slate-500">Lokasi Kerja:</span> {{ activeCompanyForReview.linkedin_reference.company_location || 'Tidak dicantumkan' }}
                        </p>
                        <p v-if="activeCompanyForReview.linkedin_reference.profile_location">
                            <span class="font-semibold text-slate-500">Lokasi Profil Alumni:</span> {{ activeCompanyForReview.linkedin_reference.profile_location }}
                        </p>
                    </div>
                    <div v-if="activeCompanyForReview.linkedin_reference.raw_company_json">
                        <button
                            type="button"
                            @click="showRawLinkedInJson = !showRawLinkedInJson"
                            class="text-[11px] font-semibold text-[#0D542B] hover:underline cursor-pointer"
                        >
                            {{ showRawLinkedInJson ? 'Sembunyikan Cuplikan Raw JSON' : 'Lihat Cuplikan Raw JSON Perusahaan' }}
                        </button>
                        <pre
                            v-if="showRawLinkedInJson"
                            class="mt-2 max-h-44 overflow-auto rounded-lg border border-emerald-200 bg-white p-2.5 text-[10px] leading-relaxed text-slate-700 font-mono"
                        >{{ JSON.stringify(activeCompanyForReview.linkedin_reference.raw_company_json, null, 2) }}</pre>
                    </div>
                </div>

                <!-- 2. Data Alumni Terkait / Pengaju -->
                <div class="space-y-2">
                    <span class="font-bold text-slate-700 tracking-wider text-[11px] uppercase block">
                        2. DATA ALUMNI TERKAIT / PENGAJU
                    </span>
                    <div class="border border-slate-200 rounded-xl overflow-hidden bg-white">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 text-slate-800 font-bold border-b border-slate-200 text-[11px]">
                                    <th class="px-3 py-2 border-r border-slate-200">Nama Lengkap Alumni</th>
                                    <th class="px-3 py-2 border-r border-slate-200 w-28">NIM</th>
                                    <th class="px-3 py-2 border-r border-slate-200 min-w-[140px]">Program Studi</th>
                                    <th class="px-3 py-2 border-r border-slate-200 w-24 text-center">Tahun Lulus</th>
                                    <th class="px-3 py-2 border-r border-slate-200 min-w-[130px]">Posisi / Jabatan</th>
                                    <th class="px-3 py-2 text-center w-16">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-if="getCompanyAlumniList(activeCompanyForReview).length === 0">
                                    <td colspan="6" class="p-4 text-center text-slate-400 italic">
                                        Tidak ada data alumni yang tercatat mengajukan usulan ini.
                                    </td>
                                </tr>
                                <tr
                                    v-for="(alumni, aIdx) in getCompanyAlumniList(activeCompanyForReview)"
                                    :key="alumni.id || aIdx"
                                    class="hover:bg-slate-50"
                                >
                                    <td class="px-3 py-2 font-bold text-slate-900 border-r border-slate-100">
                                        {{ getAlumniDisplayName(alumni) }}
                                    </td>
                                    <td class="px-3 py-2 font-mono text-slate-700 border-r border-slate-100">
                                        {{ alumni.nim || '-' }}
                                    </td>
                                    <td class="px-3 py-2 text-slate-700 border-r border-slate-100">
                                        {{ getAlumniProdi(alumni) }}
                                    </td>
                                    <td class="px-3 py-2 text-center text-slate-700 border-r border-slate-100">
                                        {{ getAlumniAngkatan(alumni) }}
                                    </td>
                                    <td class="px-3 py-2 text-slate-800 font-medium border-r border-slate-100">
                                        {{ getAlumniJabatan(alumni) }}
                                    </td>
                                    <td class="px-3 py-2 text-center">
                                        <Link
                                            v-if="alumni.id"
                                            :href="alumniDetailPath(alumni.id)"
                                            class="inline-flex items-center justify-center p-1 text-blue-700 hover:bg-blue-50 rounded transition-colors"
                                            title="Buka Profil Lengkap Alumni"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </Link>
                                        <span v-else class="text-slate-400 text-[11px]">-</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 3. Rekomendasi Master Kemiripan (khusus usulan belum terverifikasi atau Superadmin) -->
                <div v-if="canConsolidateActiveReview" class="space-y-2">
                    <span class="font-bold text-slate-700 tracking-wider text-[11px] uppercase block">
                        3. REKOMENDASI MASTER TERVERIFIKASI (KONSOLIDASI DATA)
                    </span>

                    <!-- Indikator Loading Rekomendasi Asinkron -->
                    <div
                        v-if="isLoadingRecommendations || activeCompanyForReview.isLoadingRecommendations"
                        class="p-4 bg-slate-50 border border-slate-200 rounded-xl text-center text-xs text-slate-500 animate-pulse"
                    >
                        <div class="inline-flex items-center gap-2 text-slate-700 font-medium">
                            <svg class="animate-spin h-4 w-4 text-[#0D542B]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                             <span>Menyiapkan rekomendasi master terkait...</span>
                        </div>
                    </div>

                    <div
                        v-else-if="activeCompanyForReview.recommendations && activeCompanyForReview.recommendations.length > 0"
                        class="border border-slate-200 rounded-xl overflow-hidden bg-white"
                    >
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 text-slate-800 font-bold border-b border-slate-200 text-[11px]">
                                    <th class="px-3 py-2 border-r border-slate-200">Nama Master Resmi</th>
                                    <th class="px-3 py-2 border-r border-slate-200 min-w-[200px]">Wilayah Kantor</th>
                                    <th class="px-3 py-2 text-center w-36">Aksi Konsolidasi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="rec in activeCompanyForReview.recommendations"
                                    :key="rec.id"
                                    class="hover:bg-slate-50"
                                >
                                    <td class="px-3 py-2 font-bold text-slate-900 border-r border-slate-100">
                                        <div class="flex items-center justify-between gap-2">
                                            <span>{{ rec.nama_perusahaan }}</span>
                                            <button
                                                type="button"
                                                @click="openRecommendationDetail(rec)"
                                                class="inline-flex items-center justify-center w-5 h-5 shrink-0 rounded border border-slate-300 text-slate-600 hover:text-[#0D542B] hover:border-[#0D542B] transition-colors cursor-pointer"
                                                title="Lihat detail rekomendasi master"
                                                aria-label="Lihat detail rekomendasi master"
                                            >
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <circle cx="12" cy="12" r="9" stroke-width="2" />
                                                    <path stroke-linecap="round" stroke-width="2" d="M12 11v5m0-8h.01" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2 text-slate-600 border-r border-slate-100">
                                        {{ rec.nama_kabupaten || '-' }}, {{ rec.nama_provinsi || '-' }}
                                    </td>
                                    <td class="px-3 py-2 text-center">
                                        <button
                                            type="button"
                                            @click="openConsolidateModal(activeCompanyForReview, rec)"
                                            class="px-2.5 py-1 bg-[#0D542B] hover:bg-[#08381c] text-white font-bold rounded-lg text-[11px] transition-colors cursor-pointer"
                                        >
                                            Sinkronkan
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-500 italic text-[11px]">
                        Tidak ditemukan master terverifikasi dengan nama yang serupa dalam basis data. Usulan ini layak diverifikasi langsung sebagai master baru.
                    </div>
                </div>
            </div>

            <!-- Footer Modal Aksi -->
            <div class="px-6 py-3.5 border-t border-slate-200 bg-slate-50 rounded-b-2xl flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="openEditModal(activeCompanyForReview)"
                        class="px-4 py-2 bg-slate-700 hover:bg-slate-800 text-white font-bold rounded-xl text-xs transition-colors cursor-pointer"
                    >
                        Sunting Data
                    </button>
                    <select
                        aria-label="Pilih keputusan usulan perusahaan"
                        class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-slate-700 outline-none transition focus:border-[#0D542B] focus:ring-2 focus:ring-[#0D542B]/10 cursor-pointer"
                        @change="handleVerificationAction(activeCompanyForReview, $event)"
                    >
                        <option value="">Pilih keputusan</option>
                        <option v-if="activeCompanyForReview.status_verifikasi !== 'Terverifikasi'" value="approve">Terima sebagai master resmi</option>
                        <option v-if="activeCompanyForReview.status_verifikasi !== 'Ditolak'" value="reject">Tolak usulan</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="closeReviewModal"
                        class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold rounded-xl text-xs transition-colors cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL 3: KONSOLIDASI MASTER TERVERIFIKASI                 -->
    <!-- ======================================================== -->
    <div
        v-if="showConsolidateModal && activePendingCompany && activeTargetVerifiedCompany"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4"
    >
        <div class="bg-white rounded-2xl shadow-xl border border-slate-300 w-full max-w-2xl flex flex-col">
            <!-- Header Modal -->
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50 rounded-t-2xl">
                <div>
                    <h3 class="text-base font-bold text-slate-900">
                        Konsolidasi ke Master Terverifikasi
                    </h3>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Pencegahan duplikasi data institusi mitra dengan pengalihan ke master resmi universitas.
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeConsolidateModal"
                    class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-200 transition-colors cursor-pointer"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Badan Modal: Perbandingan Institusional -->
            <div class="p-6 space-y-4 text-xs">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Sisi Kiri: Usulan Alumni -->
                    <div class="p-4 bg-slate-50 border border-slate-300 rounded-xl space-y-1.5">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">
                            USULAN PENGAJUAN ALUMNI
                        </span>
                        <div class="text-sm font-bold text-rose-800">
                            {{ activePendingCompany.nama_perusahaan }}
                        </div>
                        <div class="text-slate-600 text-[11px]">
                            {{ activePendingCompany.alamat || 'Alamat tidak ada' }}
                        </div>
                        <div class="text-slate-500 text-[11px]">
                            {{ activePendingCompany.kabupaten?.nama_kabupaten || '-' }}, {{ activePendingCompany.propinsi?.nama_provinsi || '-' }}
                        </div>
                    </div>

                    <!-- Sisi Kanan: Master Resmi -->
                    <div class="p-4 bg-slate-50 border border-[#0D542B]/40 rounded-xl space-y-1.5">
                        <span class="text-[10px] font-bold text-[#0D542B] uppercase tracking-wider block">
                            DIALIHKAN KE MASTER RESMI
                        </span>
                        <div class="text-sm font-bold text-[#0D542B]">
                            {{ activeTargetVerifiedCompany.nama_perusahaan }}
                        </div>
                        <div class="text-slate-600 text-[11px]">
                            {{ activeTargetVerifiedCompany.alamat || 'Alamat resmi tercatat' }}
                        </div>
                        <div class="text-slate-500 text-[11px]">
                            {{ activeTargetVerifiedCompany.nama_kabupaten || activeTargetVerifiedCompany.kabupaten?.nama_kabupaten || '-' }}, {{ activeTargetVerifiedCompany.nama_provinsi || activeTargetVerifiedCompany.propinsi?.nama_provinsi || '-' }}
                        </div>
                    </div>
                </div>

                <!-- Keterangan Formal Sistem -->
                <div class="p-3 bg-slate-100 border border-slate-300 rounded-xl text-slate-700 leading-relaxed text-[11px]">
                    Seluruh relasi profil, riwayat karir, dan jawaban tracer study alumni yang terhubung dengan usulan ini akan otomatis dialihkan ke institusi master resmi pilihan. Usulan pengajuan akan ditutup untuk menjaga kebersihan pangkalan data.
                </div>
            </div>

            <!-- Footer Modal -->
            <div class="px-6 py-3 border-t border-slate-200 bg-slate-50 rounded-b-2xl flex justify-end gap-2.5">
                <button
                    type="button"
                    @click="closeConsolidateModal"
                    class="px-5 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold rounded-xl text-xs transition-colors cursor-pointer"
                >
                    Batal
                </button>
                <button
                    type="button"
                    :disabled="isSubmittingConsolidate"
                    @click="submitConsolidate"
                    class="px-6 py-2 bg-[#0D542B] hover:bg-[#08381c] text-white font-bold rounded-xl text-xs transition-colors shadow-xs cursor-pointer disabled:opacity-50"
                >
                    {{ isSubmittingConsolidate ? 'Memproses Konsolidasi...' : 'Konfirmasi Konsolidasi Data' }}
                </button>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL 4: PENOLAKAN USULAN (TOMBOL X DENGAN ALASAN)       -->
    <!-- ======================================================== -->
    <div
        v-if="showRejectModal && activeCompanyForReject"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4"
    >
        <div class="bg-white rounded-2xl shadow-xl border border-slate-300 w-full max-w-lg flex flex-col">
            <!-- Header Modal -->
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50 rounded-t-2xl">
                <div>
                    <h3 class="text-base font-bold text-slate-900">
                        Tolak Usulan Institusi (Tombol X)
                    </h3>
                    <p class="text-xs text-slate-600 mt-0.5">
                        Berikan alasan penolakan usulan untuk dicatat pada log audit sistem.
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeRejectModal"
                    class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-200 transition-colors cursor-pointer"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Form Penolakan -->
            <div class="p-6 space-y-3.5 text-xs">
                <div>
                    <span class="text-slate-500 block text-[11px]">Nama Institusi Usulan:</span>
                    <strong class="text-sm font-bold text-slate-900">{{ activeCompanyForReject.nama_perusahaan }}</strong>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Pilih Alasan Standar Penolakan:
                    </label>
                    <div class="flex flex-wrap gap-1.5 mb-2">
                        <button
                            type="button"
                            @click="setQuickReason('Duplikat dengan master resmi yang sudah terdaftar')"
                            class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg border border-slate-300 text-[10px] font-medium cursor-pointer"
                        >
                            Duplikat Master
                        </button>
                        <button
                            type="button"
                            @click="setQuickReason('Nama perusahaan fiktif atau tidak valid')"
                            class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg border border-slate-300 text-[10px] font-medium cursor-pointer"
                        >
                            Nama Tidak Valid
                        </button>
                        <button
                            type="button"
                            @click="setQuickReason('Data alamat dan wilayah tidak lengkap/jelas')"
                            class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg border border-slate-300 text-[10px] font-medium cursor-pointer"
                        >
                            Data Tidak Lengkap
                        </button>
                    </div>

                    <label class="block font-semibold text-slate-700 mb-1">
                        Catatan / Alasan Penolakan:
                    </label>
                    <textarea
                        v-model="rejectReason"
                        rows="3"
                        placeholder="Tuliskan catatan alasan penolakan pengajuan perusahaan..."
                        class="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                    ></textarea>
                </div>
            </div>

            <!-- Footer Modal -->
            <div class="px-6 py-3 border-t border-slate-200 bg-slate-50 rounded-b-2xl flex justify-end gap-2.5">
                <button
                    type="button"
                    @click="closeRejectModal"
                    class="px-5 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold rounded-xl text-xs transition-colors cursor-pointer"
                >
                    Batal
                </button>
                <button
                    type="button"
                    :disabled="isSubmittingReject"
                    @click="submitReject"
                    class="px-6 py-2 bg-rose-700 hover:bg-rose-800 text-white font-bold rounded-xl text-xs transition-colors shadow-xs cursor-pointer disabled:opacity-50"
                >
                    {{ isSubmittingReject ? 'Menolak Usulan...' : 'Konfirmasi Tolak Usulan' }}
                </button>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL 5: TAMBAH PERUSAHAAN BARU (SELARAS FORM ALUMNI)   -->
    <!-- ======================================================== -->
    <div
        v-if="showCreateModal"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modal-add-company-title"
    >
        <div class="relative bg-white rounded-2xl shadow-2xl max-w-xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-200 z-10 animate-in fade-in zoom-in-95 duration-150">
            <!-- Header Modal: Selaras Gambar 1 Alumni -->
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                <div>
                    <h3 id="modal-add-company-title" class="text-base font-bold text-slate-800">
                        Tambah Perusahaan Baru
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Daftarkan perusahaan atau instansi baru ke referensi profil karier
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeCreateModal"
                    :disabled="isSubmittingCreate"
                    class="text-slate-400 hover:text-slate-600 rounded-lg p-1.5 transition-colors cursor-pointer disabled:opacity-50"
                    title="Tutup dialog"
                >
                    <span class="sr-only">Tutup</span>
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Form Badan Modal Scrollable -->
            <form @submit.prevent="submitCreateForm" class="p-6 space-y-4 overflow-y-auto flex-1 text-xs">
                <!-- 1. Jenis Lokasi Perusahaan -->
                <div>
                    <label class="block font-semibold text-slate-700 mb-1.5">
                        Jenis Lokasi Perusahaan <span class="text-rose-600">*</span>
                    </label>
                    <div class="flex items-center gap-6">
                        <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-800 text-xs select-none">
                            <input
                                type="radio"
                                value="Dalam Negeri"
                                v-model="createForm.jenis_lokasi"
                                class="w-4 h-4 text-[#0D542B] border-slate-300 focus:ring-[#0D542B] cursor-pointer"
                            />
                            <span>Dalam Negeri (Indonesia)</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-800 text-xs select-none">
                            <input
                                type="radio"
                                value="Luar Negeri"
                                v-model="createForm.jenis_lokasi"
                                class="w-4 h-4 text-[#0D542B] border-slate-300 focus:ring-[#0D542B] cursor-pointer"
                            />
                            <span>Luar Negeri (Abroad)</span>
                        </label>
                    </div>
                </div>

                <!-- 2. Nama Perusahaan / Instansi * -->
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Nama Perusahaan / Instansi <span class="text-rose-600">*</span>
                    </label>
                    <input
                        type="text"
                        v-model="createForm.nama_perusahaan"
                        required
                        placeholder="Contoh: PT Teknologi Nusantara / Google Singapore"
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                    />
                </div>

                <!-- 3. Jenis Perusahaan / Instansi (F11) -->
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Jenis Perusahaan / Instansi (F11)
                    </label>
                    <select
                        v-model="createForm.jenis_perusahaan"
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer"
                    >
                        <option
                            v-for="opt in availableJenisPerusahaanOptionsForCreate"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                </div>

                <div v-if="createForm.jenis_perusahaan === 'Lainnya' || createForm.jenis_perusahaan === '5 - Lainnya'">
                    <label class="block font-semibold text-slate-700 mb-1">Jenis Perusahaan / Instansi Lainnya</label>
                    <input v-model="createForm.jenis_perusahaan_lainnya" type="text" maxlength="150" placeholder="Tuliskan jenis perusahaan / instansi" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]" />
                </div>

                <!-- 5. Provinsi & Kabupaten vs Negara -->
                <div v-if="createForm.jenis_lokasi === 'Dalam Negeri'" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">
                            Provinsi <span class="text-rose-600">*</span>
                        </label>
                        <select
                            v-model="createForm.kode_provinsi"
                            @change="handlePropinsiChangeCreate"
                            class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer"
                        >
                            <option value="">-- Pilih Provinsi --</option>
                            <option v-for="p in propinsis" :key="p.kode_provinsi" :value="p.kode_provinsi">
                                {{ p.nama_provinsi }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">
                            Kabupaten / Kota <span class="text-rose-600">*</span>
                        </label>
                        <select
                            v-model="createForm.kode_kabupaten"
                            :disabled="!createForm.kode_provinsi || isLoadingKabupatenCreate"
                            class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer disabled:bg-slate-100 disabled:cursor-not-allowed"
                        >
                            <option value="">
                                {{ isLoadingKabupatenCreate ? 'Memuat kabupaten/kota...' : (createForm.kode_provinsi ? '-- Pilih Kabupaten / Kota --' : '-- Pilih Provinsi Dahulu --') }}
                            </option>
                            <option v-for="k in availableKabupatensForCreate" :key="k.kode_kabupaten" :value="k.kode_kabupaten">
                                {{ k.nama_kabupaten }}
                            </option>
                        </select>
                    </div>
                </div>

                <div v-else>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Negara Tempat Bekerja <span class="text-rose-600">*</span>
                    </label>
                    <select
                        v-model="createForm.kode_negara"
                        required
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer"
                    >
                        <option value="">-- Pilih Negara di Luar Negeri --</option>
                        <option v-for="n in negaras.filter(item => item.kode_negara !== 'ID')" :key="n.kode_negara" :value="n.kode_negara">
                            {{ n.nama_negara }}
                        </option>
                    </select>
                </div>

                <!-- 6. Kode Pos & Skala -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">
                            Kode Pos Perusahaan
                        </label>
                        <input
                            type="text"
                            v-model="createForm.kode_pos"
                            placeholder="55222"
                            class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                        />
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">
                            Skala Perusahaan
                        </label>
                        <select
                            v-model="createForm.skala"
                            class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer"
                        >
                            <option v-for="s in skalaOptions" :key="s.value" :value="s.value">
                                {{ s.label }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- 7. Alamat Jalan / Gedung Perusahaan -->
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Alamat Jalan / Gedung Perusahaan
                    </label>
                    <textarea
                        v-model="createForm.alamat"
                        rows="2"
                        placeholder="Nama Jalan, Gedung, Nomor..."
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                    ></textarea>
                </div>

                <!-- 8. No. Telp / Fax Perusahaan & Website / Homepage Perusahaan -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">No. Telp / Fax Perusahaan</label>
                        <input v-model="createForm.no_telp_fax" type="text" placeholder="Contoh: 0274-563929" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]" />
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Website / Homepage Perusahaan</label>
                        <input v-model="createForm.homepage" type="url" placeholder="Contoh: https://perusahaan.com" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]" />
                    </div>
                </div>

                <!-- 9. Sektor, Bentuk Perusahaan & Jumlah Pegawai (Khusus Admin) -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Sektor Industri / Usaha</label>
                        <input v-model="createForm.sektor" type="text" placeholder="Contoh: Teknologi Informasi" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]" />
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Bentuk Perusahaan</label>
                        <select v-model="createForm.bentuk_perusahaan" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer">
                            <option v-for="opt in bentukPerusahaanStandardOptions" :key="opt" :value="opt">{{ opt }}</option>
                            <option value="Lainnya">Lainnya</option>
                        </select>
                        <input
                            v-if="createForm.bentuk_perusahaan === 'Lainnya'"
                            v-model="createForm.bentuk_perusahaan_lainnya"
                            type="text"
                            maxlength="60"
                            placeholder="Sebutkan bentuk perusahaan (mis. Perguruan Tinggi)"
                            class="mt-2 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Jumlah Pegawai</label>
                        <select v-model="createForm.jumlah_pegawai" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer">
                            <option value="">-- Pilih Rentang Pegawai --</option>
                            <option value="< 50 Orang">&lt; 50 Orang</option>
                            <option value="51 - 200 Orang">51 - 200 Orang</option>
                            <option value="201 - 500 Orang">201 - 500 Orang</option>
                            <option value="501 - 1000 Orang">501 - 1000 Orang</option>
                            <option value="> 1000 Orang">&gt; 1000 Orang</option>
                        </select>
                    </div>
                </div>

                <!-- Footer Tombol -->
                <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
                    <button
                        type="button"
                        @click="closeCreateModal"
                        :disabled="isSubmittingCreate"
                        class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="isSubmittingCreate"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#0D542B] hover:bg-[#093d1f] transition-all shadow-xs shrink-0 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <svg v-if="isSubmittingCreate" class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>{{ isSubmittingCreate ? 'Menyimpan...' : 'Simpan Perusahaan' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL 6: SUNTING DATA PERUSAHAAN (SELARAS FORM ALUMNI)   -->
    <!-- ======================================================== -->
    <div
        v-if="showEditModal && editForm.id"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modal-edit-company-title"
    >
        <div class="relative bg-white rounded-2xl shadow-2xl max-w-xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-slate-200 z-10 animate-in fade-in zoom-in-95 duration-150">
            <!-- Header Modal -->
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                <div>
                    <h3 id="modal-edit-company-title" class="text-base font-bold text-slate-800">
                        Sunting Data Perusahaan
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Perbarui informasi data master institusi / perusahaan
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeEditModal"
                    :disabled="isSubmittingEdit"
                    class="text-slate-400 hover:text-slate-600 rounded-lg p-1.5 transition-colors cursor-pointer disabled:opacity-50"
                    title="Tutup dialog"
                >
                    <span class="sr-only">Tutup</span>
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Form Badan Modal -->
            <form @submit.prevent="submitEditForm" class="p-6 space-y-4 overflow-y-auto flex-1 text-xs">
                <!-- Referensi LinkedIn (Muncul jika perusahaan berasal dari plotting LinkedIn) -->
                <div v-if="activeLinkedInRef" class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3.5 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-[#0D542B]">
                            Referensi Hasil Scraping LinkedIn
                        </span>
                        <a
                            v-if="activeLinkedInRef.company_linkedin_url"
                            :href="activeLinkedInRef.company_linkedin_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center rounded-lg bg-[#0D542B] px-2.5 py-1 text-[11px] font-bold text-white hover:bg-[#093d1f] transition-colors"
                        >
                            Buka Halaman Perusahaan LinkedIn
                        </a>
                        <a
                            v-else-if="activeLinkedInRef.linkedin_url"
                            :href="activeLinkedInRef.linkedin_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center rounded-lg bg-[#0D542B] px-2.5 py-1 text-[11px] font-bold text-white hover:bg-[#093d1f] transition-colors"
                        >
                            Buka Profil LinkedIn Alumni
                        </a>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-[11px] text-slate-700">
                        <p v-if="activeLinkedInRef.position">
                            <span class="font-semibold text-slate-500">Posisi:</span> {{ activeLinkedInRef.position }}
                        </p>
                        <p v-if="activeLinkedInRef.industry">
                            <span class="font-semibold text-slate-500">Industri:</span> {{ activeLinkedInRef.industry }}
                        </p>
                        <p>
                            <span class="font-semibold text-slate-500">Lokasi Kerja:</span> {{ activeLinkedInRef.company_location || 'Tidak dicantumkan' }}
                        </p>
                        <p v-if="activeLinkedInRef.profile_location">
                            <span class="font-semibold text-slate-500">Lokasi Profil Alumni:</span> {{ activeLinkedInRef.profile_location }}
                        </p>
                    </div>
                    <div v-if="activeLinkedInRef.raw_company_json" class="pt-1">
                        <button
                            type="button"
                            @click="showRawLinkedInJson = !showRawLinkedInJson"
                            class="text-[11px] font-semibold text-[#0D542B] hover:underline cursor-pointer"
                        >
                            {{ showRawLinkedInJson ? 'Sembunyikan Cuplikan Raw JSON' : 'Lihat Cuplikan Raw JSON Perusahaan' }}
                        </button>
                        <pre
                            v-if="showRawLinkedInJson"
                            class="mt-2 max-h-44 overflow-auto rounded-lg border border-emerald-200 bg-white p-2.5 text-[10px] leading-relaxed text-slate-700 font-mono"
                        >{{ JSON.stringify(activeLinkedInRef.raw_company_json, null, 2) }}</pre>
                    </div>
                </div>

                <!-- 1. Jenis Lokasi -->
                <div>
                    <label class="block font-semibold text-slate-700 mb-1.5">
                        Jenis Lokasi Perusahaan <span class="text-rose-600">*</span>
                    </label>
                    <div class="flex items-center gap-6">
                        <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-800 text-xs select-none">
                            <input
                                type="radio"
                                value="Dalam Negeri"
                                v-model="editForm.jenis_lokasi"
                                class="w-4 h-4 text-[#0D542B] border-slate-300 focus:ring-[#0D542B] cursor-pointer"
                            />
                            <span>Dalam Negeri (Indonesia)</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-800 text-xs select-none">
                            <input
                                type="radio"
                                value="Luar Negeri"
                                v-model="editForm.jenis_lokasi"
                                class="w-4 h-4 text-[#0D542B] border-slate-300 focus:ring-[#0D542B] cursor-pointer"
                            />
                            <span>Luar Negeri (Abroad)</span>
                        </label>
                    </div>
                </div>

                <!-- 2. Nama Perusahaan -->
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Nama Perusahaan / Instansi <span class="text-rose-600">*</span>
                    </label>
                    <input
                        type="text"
                        v-model="editForm.nama_perusahaan"
                        required
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs text-slate-900 focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                    />
                </div>

                <!-- 3. Jenis Perusahaan / Instansi (F11) -->
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Jenis Perusahaan / Instansi (F11)
                    </label>
                    <select
                        v-model="editForm.jenis_perusahaan"
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer"
                    >
                        <option
                            v-for="opt in availableJenisPerusahaanOptionsForEdit"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                </div>

                <div v-if="editForm.jenis_perusahaan === 'Lainnya' || editForm.jenis_perusahaan === '5 - Lainnya'">
                    <label class="block font-semibold text-slate-700 mb-1">Jenis Perusahaan / Instansi Lainnya</label>
                    <input v-model="editForm.jenis_perusahaan_lainnya" type="text" maxlength="150" placeholder="Tuliskan jenis perusahaan / instansi" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]" />
                </div>

                <!-- 5. Provinsi & Kabupaten vs Negara -->
                <div v-if="editForm.jenis_lokasi === 'Dalam Negeri'" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">
                            Provinsi <span class="text-rose-600">*</span>
                        </label>
                        <select
                            v-model="editForm.kode_provinsi"
                            @change="handlePropinsiChangeEdit"
                            class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer"
                        >
                            <option value="">-- Pilih Provinsi --</option>
                            <option v-for="p in propinsis" :key="p.kode_provinsi" :value="p.kode_provinsi">
                                {{ p.nama_provinsi }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">
                            Kabupaten / Kota <span class="text-rose-600">*</span>
                        </label>
                        <select
                            v-model="editForm.kode_kabupaten"
                            :disabled="!editForm.kode_provinsi || isLoadingKabupatenEdit"
                            class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer disabled:bg-slate-100 disabled:cursor-not-allowed"
                        >
                            <option value="">
                                {{ isLoadingKabupatenEdit ? 'Memuat kabupaten/kota...' : (editForm.kode_provinsi ? '-- Pilih Kabupaten / Kota --' : '-- Pilih Provinsi Dahulu --') }}
                            </option>
                            <option v-for="k in availableKabupatensForEdit" :key="k.kode_kabupaten" :value="k.kode_kabupaten">
                                {{ k.nama_kabupaten }}
                            </option>
                        </select>
                    </div>
                </div>

                <div v-else>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Negara Tempat Bekerja <span class="text-rose-600">*</span>
                    </label>
                    <select
                        v-model="editForm.kode_negara"
                        required
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer"
                    >
                        <option value="">-- Pilih Negara di Luar Negeri --</option>
                        <option v-for="n in negaras.filter(item => item.kode_negara !== 'ID')" :key="n.kode_negara" :value="n.kode_negara">
                            {{ n.nama_negara }}
                        </option>
                    </select>
                </div>

                <!-- 6. Kode Pos & Skala -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">
                            Kode Pos Perusahaan
                        </label>
                        <input
                            type="text"
                            v-model="editForm.kode_pos"
                            placeholder="55222"
                            class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs text-slate-900 focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                        />
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">
                            Skala Perusahaan
                        </label>
                        <select
                            v-model="editForm.skala"
                            class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer"
                        >
                            <option v-for="s in availableSkalaOptionsForEdit" :key="s.value" :value="s.value">
                                {{ s.label }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- 7. Alamat -->
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">
                        Alamat Jalan / Gedung Perusahaan
                    </label>
                    <textarea
                        v-model="editForm.alamat"
                        rows="2"
                        placeholder="Nama Jalan, Gedung, Nomor..."
                        class="w-full px-3.5 py-2.5 border border-slate-300 rounded-xl text-xs text-slate-900 focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                    ></textarea>
                </div>

                <!-- 8. No. Telp / Fax Perusahaan & Website / Homepage Perusahaan -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">No. Telp / Fax Perusahaan</label>
                        <input v-model="editForm.no_telp_fax" type="text" placeholder="Contoh: 0274-563929" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]" />
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Website / Homepage Perusahaan</label>
                        <input v-model="editForm.homepage" type="url" placeholder="Contoh: https://perusahaan.com" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]" />
                    </div>
                </div>

                <!-- 9. Sektor, Bentuk Perusahaan & Jumlah Pegawai (Khusus Admin) -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Sektor Industri / Usaha</label>
                        <input v-model="editForm.sektor" type="text" placeholder="Contoh: Teknologi Informasi" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]" />
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Bentuk Perusahaan</label>
                        <select v-model="editForm.bentuk_perusahaan" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer">
                            <option v-for="opt in bentukPerusahaanStandardOptions" :key="opt" :value="opt">{{ opt }}</option>
                            <option value="Lainnya">Lainnya</option>
                        </select>
                        <input
                            v-if="editForm.bentuk_perusahaan === 'Lainnya'"
                            v-model="editForm.bentuk_perusahaan_lainnya"
                            type="text"
                            maxlength="60"
                            placeholder="Sebutkan bentuk perusahaan (mis. Perguruan Tinggi)"
                            class="mt-2 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Jumlah Pegawai</label>
                        <select v-model="editForm.jumlah_pegawai" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs text-slate-800 focus:outline-none focus:ring-1 focus:ring-[#0D542B] cursor-pointer">
                            <option value="">-- Pilih Rentang Pegawai --</option>
                            <option value="< 50 Orang">&lt; 50 Orang</option>
                            <option value="51 - 200 Orang">51 - 200 Orang</option>
                            <option value="201 - 500 Orang">201 - 500 Orang</option>
                            <option value="501 - 1000 Orang">501 - 1000 Orang</option>
                            <option value="> 1000 Orang">&gt; 1000 Orang</option>
                        </select>
                    </div>
                </div>

                <!-- Footer Tombol -->
                <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
                    <button
                        type="button"
                        @click="closeEditModal"
                        :disabled="isSubmittingEdit"
                        class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="isSubmittingEdit"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-[#0D542B] hover:bg-[#093d1f] transition-all shadow-xs shrink-0 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <svg v-if="isSubmittingEdit" class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>{{ isSubmittingEdit ? 'Menyimpan...' : 'Simpan Perubahan' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL VUE: DETAIL REKOMENDASI MASTER PERUSAHAAN          -->
    <!-- ======================================================== -->
    <Teleport to="body">
        <div
            v-if="showRecommendationModal && activeRecommendation"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4"
        >
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg max-h-[85vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">Detail Rekomendasi Master</h3>
                        <p class="text-xs text-gray-500 mt-0.5">Informasi lengkap data profil perusahaan master terdaftar.</p>
                    </div>
                    <button
                        type="button"
                        @click="closeRecommendationModal"
                        class="p-1 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="overflow-y-auto px-6 py-4 divide-y divide-gray-100 text-xs">
                    <div
                        v-for="field in getCompanyDetailFields(activeRecommendation)"
                        :key="field.label"
                        class="grid grid-cols-[160px_1fr] gap-3 py-2.5"
                    >
                        <span class="text-gray-500 font-medium">{{ field.label }}</span>
                        <strong class="text-gray-900 font-semibold break-words">{{ field.value }}</strong>
                    </div>
                </div>

                <div class="px-6 py-3 border-t border-gray-100 bg-gray-50 flex justify-end">
                    <button
                        type="button"
                        @click="closeRecommendationModal"
                        class="px-4 py-2 bg-[#0D542B] hover:bg-[#08381c] text-white text-xs font-semibold rounded-lg transition-colors cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </Teleport>

    <!-- ======================================================== -->
    <!-- MODAL VUE: TINJAU USULAN PEMBARUAN DATA PERUSAHAAN       -->
    <!-- ======================================================== -->
    <Teleport to="body">
        <div
            v-if="showUpdateRequestModal && activeUpdateCompany && activeUpdateRequest"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs p-4"
        >
            <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-2xl max-h-[88vh] flex flex-col overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Tinjau Usulan Pembaruan Data</h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            {{ activeUpdateCompany.nama_perusahaan }} &mdash; diusulkan oleh
                            <strong class="text-slate-700">{{ activeUpdateRequest.user?.name || 'Alumni' }}</strong>
                            <span v-if="activeUpdateRequest.user?.username"> ({{ activeUpdateRequest.user.username }})</span>
                            pada {{ formatDate(activeUpdateRequest.created_at) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeUpdateRequestModal"
                        class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer"
                        aria-label="Tutup modal"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Pilihan tab kecil jika ada lebih dari 1 usulan pending pada perusahaan yang sama -->
                <div
                    v-if="(activeUpdateCompany.pending_update_requests || []).length > 1"
                    class="px-6 py-2.5 bg-slate-50 border-b border-slate-100 flex items-center gap-2 overflow-x-auto text-xs"
                >
                    <span class="text-slate-500 font-medium shrink-0">Antrean Usulan:</span>
                    <button
                        v-for="(reqItem, idx) in activeUpdateCompany.pending_update_requests"
                        :key="reqItem.id"
                        type="button"
                        @click="selectedUpdateRequestIndex = idx"
                        class="px-2.5 py-1 rounded-lg border text-[11px] font-semibold shrink-0 cursor-pointer transition-colors"
                        :class="selectedUpdateRequestIndex === idx ? 'border-[#0D542B] bg-emerald-50 text-[#0D542B]' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-100'"
                    >
                        #{{ idx + 1 }} {{ reqItem.user?.name || 'Alumni' }}
                    </button>
                </div>

                <div class="overflow-y-auto px-6 py-4">
                    <table class="w-full text-left border-collapse text-xs border border-slate-200 rounded-xl overflow-hidden">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-700 font-bold">
                                <th class="px-3.5 py-2.5 border-r border-slate-200 w-44">Atribut</th>
                                <th class="px-3.5 py-2.5 border-r border-slate-200">Data Master Saat Ini</th>
                                <th class="px-3.5 py-2.5">Usulan Alumni</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-if="updateDiffRows.length === 0">
                                <td colspan="3" class="px-4 py-6 text-center text-slate-400 italic">
                                    Tidak ada perubahan atribut terstruktur yang tercatat pada usulan ini.
                                </td>
                            </tr>
                            <tr v-for="row in updateDiffRows" :key="row.field" class="align-top">
                                <td class="px-3.5 py-2.5 border-r border-slate-100 font-semibold text-slate-700 bg-slate-50/50">
                                    {{ row.label }}
                                </td>
                                <td class="px-3.5 py-2.5 border-r border-slate-100 text-slate-500 break-words">
                                    {{ row.currentValue }}
                                </td>
                                <td
                                    class="px-3.5 py-2.5 break-words"
                                    :class="row.isChanged ? 'font-semibold text-slate-900 bg-slate-50/60' : 'text-slate-600'"
                                >
                                    {{ row.proposedValue }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="px-6 py-3.5 border-t border-slate-100 bg-slate-50 flex items-center justify-end gap-2.5">
                    <button
                        type="button"
                        @click="rejectActiveUpdateRequest"
                        :disabled="isSubmittingUpdateDecision"
                        class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Tolak Usulan
                    </button>
                    <button
                        type="button"
                        @click="approveActiveUpdateRequest"
                        :disabled="isSubmittingUpdateDecision"
                        class="px-4 py-2 rounded-xl bg-[#0D542B] hover:bg-[#08381c] text-white text-xs font-bold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        {{ isSubmittingUpdateDecision ? 'Memproses...' : 'Terapkan Pembaruan' }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
