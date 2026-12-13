<!--
  Project: SERU (Sistem Ekosistem Rekam Jejak Alumni) - Tracer Study Universitas Kristen Duta Wacana (UKDW)
  Folder: resources/js/Pages/Alumni/Components/
  File: AlumniDirectoryShared.vue
  Deskripsi: Komponen bersama direktori mahasiswa dan alumni beserta audit kelengkapan tracer study, filter kohort, pencarian, dan aksi unduh rekap terpadu lintas peran (Super Admin, Fakultas, Prodi, Biro 3).
-->
<script setup>
// Logika komponen direktori alumni lintas peran untuk filter, paginasi, ekspor Excel, kirim pengingat, dan tinjauan LinkedIn.
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import Swal from 'sweetalert2';
import AdminSidebar from '@/components/AdminSidebar.vue';

// Properti data alumni, opsi filter, statistik ringkasan, dan konfigurasi peran dari server.
// Dikirim oleh controller direktori masing-masing peran (`DaftarAlumniSuperAdminController`,
// `DaftarAlumniFakultasController`, `DaftarAlumniProdiController`, `DaftarAlumniController`)
// melalui `AlumniDirectoryQueryService::getDirectoryData()`.
const props = defineProps({
    // Data pengguna admin yang sedang login (dari Auth session).
    user: {
        type: Object,
        default: null,
    },
    // Kode peran admin (`superadmin`, `admin_fakultas`, `admin_prodi`, `admin_biro3`).
    role: {
        type: String,
        default: 'superadmin',
    },
    // Judul peran yang tampil pada `<Head>` dan header halaman.
    roleTitle: {
        type: String,
        default: 'Super Administrator',
    },
    // Prefix URL rute sesuai peran (`superadmin`, `fakultas`, `prodi`, `biro3`) untuk `router.get` & `<Link>`.
    prefix: {
        type: String,
        default: 'superadmin',
    },
    // Informasi prodi aktif jika login sebagai `admin_prodi`.
    prodi: {
        type: Object,
        default: null,
    },
    // Informasi fakultas aktif jika login sebagai `admin_fakultas`.
    fakultas: {
        type: Object,
        default: null,
    },
    // Daftar baris alumni terformat pada halaman aktif (dari `v_alumni_audit_rekap` + `evaluasi_atasan` + `linkedin_sync_results`).
    alumnis: {
        type: Array,
        default: () => [],
    },
    // Daftar tahun kelulusan yang tersedia dari tabel `data_akademik`.
    daftarTahun: {
        type: Array,
        default: () => [],
    },
    // Daftar target tahun tracer study.
    daftarTarget: {
        type: Array,
        default: () => [],
    },
    // Daftar program studi dari `ref_prodi` untuk dropdown filter Prodi.
    prodis: {
        type: Array,
        default: () => [],
    },
    // Nilai filter aktif yang dikembalikan server agar state UI sinkron dengan query string URL.
    filters: {
        type: Object,
        default: () => ({}),
    },
    // Angka 5 kartu statistik ringkasan di bagian atas halaman dari `AlumniDirectoryQueryService::getDirectoryData()`.
    stats: {
        type: Object,
        default: () => ({
            total_alumni: 0,
            total_selesai: 0,
            total_belum_selesai: 0,
            persentase_selesai: 0,
            total_linkedin_synced: 0,
            persentase_linkedin: 0,
        }),
    },
    // Metadata paginasi server (`current_page`, `from`, `to`, `last_page`, `per_page`, `total`).
    pagination: {
        type: Object,
        default: null,
    },
    // Flag izin tombol ekspor ZIP / Excel data alumni.
    canExportZip: {
        type: Boolean,
        default: false,
    },
    // Flag izin tombol Kirim Pengingat (Blast Email) ke alumni yang belum selesai kuesioner.
    canBlastEmail: {
        type: Boolean,
        default: false,
    },
    // Flag apakah dropdown Program Studi ditampilkan (false untuk `admin_prodi`).
    showProdiFilter: {
        type: Boolean,
        default: true,
    },
    // Opsi dropdown cascading (`wilayah`, `head_office`, `skills`, `bidang`, `unit`) dari `v_alumni_audit_rekap`.
    filterOptions: {
        type: Object,
        default: () => ({
            wilayah: {
                negara: [],
                provinsi: [],
                kabupaten: [],
            },
            head_office: [],
            jenis_perusahaan: [],
            skills: [],
            bidang: [],
            unit: [],
        }),
    },
});

// State Filter
const defaultTahun = props.filters.tahun || props.daftarTahun[0] || '';
// State untuk menyimpan kata kunci pencarian nama atau NIM alumni.
const search = ref(props.filters.search || '');
// State untuk menyimpan filter tahun kelulusan yang dipilih.
const tahun = ref(defaultTahun);
// State untuk menyimpan filter semester kelulusan yang dipilih.
const semester = ref(props.filters.semester || 'all');
// State untuk menyimpan filter target tahun tracer study.
const target = ref(props.filters.target || 'all');
// State untuk menyimpan filter status kelengkapan kuesioner alumni.
const status = ref(props.filters.status || 'all');
// State untuk menyimpan filter status karier utama F8 alumni.
const statusKarier = ref(props.filters.status_karier || 'all');
// State untuk menyimpan filter program studi yang dipilih.
const prodiId = ref(props.filters.kode_prodi || 'all');
// State untuk menyimpan filter status sinkronisasi LinkedIn alumni.
const linkedinStatus = ref(props.filters.linkedin_status || 'all');
// State untuk menyimpan filter negara kantor pusat perusahaan (`perusahaan.kode_negara`).
const negara = ref(props.filters.kode_negara || 'all');
// State untuk menyimpan filter provinsi lokasi saat ini alumni (`biodata.kode_provinsi`).
const provinsi = ref(props.filters.kode_provinsi || 'all');
// State untuk menyimpan filter kabupaten/kota lokasi saat ini alumni (`biodata.kode_kabupaten`).
const kabupaten = ref(props.filters.kode_kabupaten || 'all');
// State untuk menyimpan filter provinsi kantor pusat perusahaan (`perusahaan.kode_provinsi`).
const provinsiPerusahaan = ref(props.filters.kode_provinsi_perusahaan || 'all');
// State untuk menyimpan filter kabupaten/kota kantor pusat perusahaan (`perusahaan.kode_kabupaten`).
const kabupatenPerusahaan = ref(props.filters.kode_kabupaten_perusahaan || 'all');
// State untuk menyimpan teks pencarian pada dropdown provinsi.
const provinsiSearch = ref('');
// State untuk menyimpan teks pencarian pada dropdown kabupaten atau kota.
const kabupatenSearch = ref('');
// State untuk mengatur visibilitas dropdown pilihan provinsi.
const showProvinsiDropdown = ref(false);
// State untuk mengatur visibilitas dropdown pilihan kabupaten atau kota.
const showKabupatenDropdown = ref(false);
// State untuk menyimpan filter lokasi kantor pusat perusahaan alumni.
const headOffice = ref(props.filters.head_office || 'all');
// State untuk menyimpan filter jenis perusahaan tempat alumni bekerja (`perusahaan.jenis_perusahaan`).
const jenisPerusahaan = ref(props.filters.jenis_perusahaan || 'all');
// State untuk menyimpan filter keahlian (skills) alumni.
const skills = ref(props.filters.skills || 'all');
// State untuk menyimpan filter bidang pekerjaan alumni.
const bidang = ref(props.filters.bidang || 'all');
// State untuk menyimpan filter divisi atau unit kerja alumni.
const unit = ref(props.filters.unit || 'all');

// Sinkronkan state filter jika server mengembalikan props filters baru
watch(() => props.filters, (newFilters) => {
    if (newFilters) {
        if (newFilters.tahun !== undefined) {
            tahun.value = newFilters.tahun;
        }
        if (newFilters.semester !== undefined) {
            semester.value = newFilters.semester || 'all';
        }
        if (newFilters.status_karier !== undefined) {
            statusKarier.value = newFilters.status_karier || 'all';
        }
        if (newFilters.target !== undefined) {
            target.value = newFilters.target || 'all';
        }
        if (newFilters.status !== undefined) {
            status.value = newFilters.status || 'all';
        }
        if (newFilters.kode_prodi !== undefined) {
            prodiId.value = newFilters.kode_prodi || 'all';
        }
        if (newFilters.linkedin_status !== undefined) {
            linkedinStatus.value = newFilters.linkedin_status || 'all';
        }
        if (newFilters.kode_negara !== undefined) {
            negara.value = newFilters.kode_negara || 'all';
        }
        if (newFilters.kode_provinsi !== undefined) {
            provinsi.value = newFilters.kode_provinsi || 'all';
        }
        if (newFilters.kode_kabupaten !== undefined) {
            kabupaten.value = newFilters.kode_kabupaten || 'all';
        }
        if (newFilters.kode_provinsi_perusahaan !== undefined) {
            provinsiPerusahaan.value = newFilters.kode_provinsi_perusahaan || 'all';
        }
        if (newFilters.kode_kabupaten_perusahaan !== undefined) {
            kabupatenPerusahaan.value = newFilters.kode_kabupaten_perusahaan || 'all';
        }
        if (newFilters.head_office !== undefined) {
            headOffice.value = newFilters.head_office || 'all';
        }
        if (newFilters.jenis_perusahaan !== undefined) {
            jenisPerusahaan.value = newFilters.jenis_perusahaan || 'all';
        }
        if (newFilters.skills !== undefined) {
            skills.value = newFilters.skills || 'all';
        }
        if (newFilters.bidang !== undefined) {
            bidang.value = newFilters.bidang || 'all';
        }
        if (newFilters.unit !== undefined) {
            unit.value = newFilters.unit || 'all';
        }
    }
}, { deep: true });

// Validasi opsi filter terpilih agar tidak tersangkut pada nilai yang tidak ada di opsi baru
watch(() => props.filterOptions, (newOptions) => {
    if (newOptions) {
        if (skills.value !== 'all' && Array.isArray(newOptions.skills) && !newOptions.skills.includes(skills.value)) {
            skills.value = 'all';
        }
        if (headOffice.value !== 'all' && Array.isArray(newOptions.head_office) && !newOptions.head_office.includes(headOffice.value)) {
            headOffice.value = 'all';
        }
        if (jenisPerusahaan.value !== 'all' && Array.isArray(newOptions.jenis_perusahaan) && !newOptions.jenis_perusahaan.includes(jenisPerusahaan.value)) {
            jenisPerusahaan.value = 'all';
        }
        if (bidang.value !== 'all' && Array.isArray(newOptions.bidang) && !newOptions.bidang.includes(bidang.value)) {
            bidang.value = 'all';
        }
        if (unit.value !== 'all' && Array.isArray(newOptions.unit) && !newOptions.unit.includes(unit.value)) {
            unit.value = 'all';
        }
    }
}, { deep: true });

// Pagination server-side
const perPage = ref(props.pagination?.per_page || 10);
// State untuk menyimpan nomor halaman paginasi yang sedang aktif.
const currentPage = ref(props.pagination?.current_page || 1);

// Mengambil jumlah total halaman paginasi dari server.
const totalPages = computed(() => {
    return props.pagination?.last_page || 1;
});

// Daftar opsi negara untuk filter wilayah
const negaraOptions = computed(() => {
    return props.filterOptions?.wilayah?.negara || [];
});

// Mengatur ulang filter provinsi dan kabupaten Head Office saat negara non-Indonesia dipilih.
const handleNegaraChange = () => {
    if (negara.value && negara.value !== 'ID' && negara.value !== 'all') {
        provinsiPerusahaan.value = 'all';
        kabupatenPerusahaan.value = 'all';
    }
    applyFilters(1);
};

// Mereset kabupaten Head Office saat provinsi Head Office berubah.
const handleProvinsiPerusahaanChange = () => {
    kabupatenPerusahaan.value = 'all';
    applyFilters(1);
};

// Daftar provinsi Head Office dari `filterOptions.wilayah.head_office_provinsi`.
const headOfficeProvinsiOptions = computed(() => {
    return props.filterOptions?.wilayah?.head_office_provinsi || [];
});

// Daftar kabupaten/kota Head Office tersaring sesuai `provinsiPerusahaan`.
const headOfficeKabupatenOptions = computed(() => {
    const options = props.filterOptions?.wilayah?.head_office_kabupaten || [];
    if (!provinsiPerusahaan.value || provinsiPerusahaan.value === 'all') {
        return options;
    }
    return options.filter((opt) => opt.provinsi === provinsiPerusahaan.value);
});

// Batasi pilihan provinsi berdasarkan kata pencarian.
const filteredProvinsiOptions = computed(() => {
    const options = props.filterOptions?.wilayah?.provinsi || [];
    const keyword = provinsiSearch.value.trim().toLowerCase();

    if (!keyword) {
        return options;
    }

    return options.filter((option) => String(option.label || '').toLowerCase().includes(keyword));
});

// Batasi pilihan kabupaten/kota berdasarkan provinsi dan kata pencarian.
const filteredKabupatenOptions = computed(() => {
    const options = props.filterOptions?.wilayah?.kabupaten || [];
    const keyword = kabupatenSearch.value.trim().toLowerCase();
    const scopedOptions = (provinsi.value === 'all' || provinsi.value === 'LUAR_NEGERI')
        ? (provinsi.value === 'LUAR_NEGERI' ? [] : options)
        : options.filter((option) => option.provinsi === provinsi.value);

    if (!keyword) {
        return scopedOptions;
    }

    return scopedOptions.filter((option) => String(option.label || '').toLowerCase().includes(keyword));
});

// Menampilkan label provinsi yang sedang aktif pada input pencarian.
const selectedProvinsiLabel = computed(() => {
    if (provinsi.value === 'all') {
        return '';
    }

    return props.filterOptions?.wilayah?.provinsi?.find((option) => option.value === provinsi.value)?.label || '';
});

// Menampilkan label kabupaten/kota yang sedang aktif pada input pencarian.
const selectedKabupatenLabel = computed(() => {
    if (kabupaten.value === 'all') {
        return '';
    }

    return props.filterOptions?.wilayah?.kabupaten?.find((option) => option.value === kabupaten.value)?.label || '';
});

// Memilih provinsi, mereset kabupaten/kota, dan menerapkan filter berbasis ID.
const selectProvinsi = (option) => {
    provinsi.value = option.value;
    provinsiSearch.value = '';
    showProvinsiDropdown.value = false;
    kabupaten.value = 'all';
    kabupatenSearch.value = '';
    showKabupatenDropdown.value = false;
    applyFilters(1);
};

// Memilih kabupaten/kota dari provinsi yang sudah dipilih.
const selectKabupaten = (option) => {
    kabupaten.value = option.value;
    kabupatenSearch.value = '';
    showKabupatenDropdown.value = false;
    applyFilters(1);
};

// Menyusun daftar nomor halaman dan elipsis untuk navigasi paginasi.
const paginationItems = computed(() => {
    const total = totalPages.value;
    const current = currentPage.value;

    if (total <= 7) {
        return Array.from({ length: total }, (_, index) => ({ type: 'page', value: index + 1 }));
    }

    const items = [{ type: 'page', value: 1 }];

    if (current > 4) {
        items.push({ type: 'ellipsis', value: 'start' });
    }

    const start = Math.max(2, current - 1);
    const end = Math.min(total - 1, current + 1);

    for (let page = start; page <= end; page += 1) {
        items.push({ type: 'page', value: page });
    }

    if (current < total - 3) {
        items.push({ type: 'ellipsis', value: 'end' });
    }

    items.push({ type: 'page', value: total });

    return items;
});

// Mengembalikan daftar data alumni pada halaman yang aktif.
const paginatedAlumnis = computed(() => {
    return props.alumnis;
});

// Nomor urut data pertama pada halaman yang sedang ditampilkan.
const paginationFrom = computed(() => props.pagination?.from || 0);
// Nomor urut data terakhir pada halaman yang sedang ditampilkan.
const paginationTo = computed(() => props.pagination?.to || 0);
// Total keseluruhan data alumni yang cocok dengan filter aktif.
const paginationTotal = computed(() => props.pagination?.total || 0);

// Menyinkronkan halaman aktif dan jumlah per halaman saat data paginasi dari server berubah.
watch(() => props.pagination, (newPagination) => {
    if (newPagination) {
        currentPage.value = newPagination.current_page || 1;
        perPage.value = newPagination.per_page || perPage.value;
    }
}, { deep: true });

// Memuat ulang daftar alumni ke halaman pertama saat jumlah data per halaman diubah.
watch(perPage, () => {
    applyFilters(1);
});

// Berpindah ke halaman paginasi tertentu jika masih dalam rentang valid.
const goToPage = (page) => {
    if (page >= 1 && page <= totalPages.value) {
        applyFilters(page);
    }
};

// Menghasilkan inisial maksimal dua huruf dari nama alumni sebagai fallback avatar.
const getInitials = (name) => {
    if (!name) return 'M';
    const clean = name.trim().replace(/[^a-zA-Z\s]/g, '');
    const parts = clean.split(/\s+/).filter(Boolean);
    if (parts.length === 0) return 'M';
    if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
};

let searchTimeout = null;
// Mengirim parameter filter dan paginasi ke server menggunakan Inertia router.
// Mengirim seluruh parameter filter aktif ke rute GET `/${props.prefix}/alumni`.
// Controller memanggil `AlumniDirectoryQueryService::getDirectoryData()` lalu mengembalikan props baru (`alumnis`, `stats`, `filterOptions`, `pagination`).
const applyFilters = (page = 1) => {
    currentPage.value = page;
    router.get(`/${props.prefix}/alumni`, {
        search: search.value || undefined,
        tahun: tahun.value || undefined,
        semester: semester.value !== 'all' ? semester.value : undefined,
        target: target.value !== 'all' ? target.value : undefined,
        status: status.value !== 'all' ? status.value : undefined,
        status_karier: statusKarier.value !== 'all' ? statusKarier.value : undefined,
        kode_prodi: prodiId.value !== 'all' ? prodiId.value : undefined,
        linkedin_status: linkedinStatus.value !== 'all' ? linkedinStatus.value : undefined,
        kode_negara: negara.value !== 'all' ? negara.value : undefined,
        kode_provinsi: provinsi.value !== 'all' ? provinsi.value : undefined,
        kode_kabupaten: kabupaten.value !== 'all' ? kabupaten.value : undefined,
        kode_provinsi_perusahaan: provinsiPerusahaan.value !== 'all' ? provinsiPerusahaan.value : undefined,
        kode_kabupaten_perusahaan: kabupatenPerusahaan.value !== 'all' ? kabupatenPerusahaan.value : undefined,
        head_office: headOffice.value !== 'all' ? headOffice.value : undefined,
        jenis_perusahaan: jenisPerusahaan.value !== 'all' ? jenisPerusahaan.value : undefined,
        skills: skills.value !== 'all' ? skills.value : undefined,
        bidang: bidang.value !== 'all' ? bidang.value : undefined,
        unit: unit.value !== 'all' ? unit.value : undefined,
        page,
        per_page: perPage.value,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

// Mengaktifkan atau menonaktifkan filter cepat status pengisian kuesioner.
const filterByStatus = (statusValue) => {
    linkedinStatus.value = 'all';
    if (statusValue === 'all') {
        status.value = 'all';
    } else if (status.value === statusValue) {
        status.value = 'all';
    } else {
        status.value = statusValue;
    }
    applyFilters();
};

// Mengaktifkan atau menonaktifkan filter cepat status sinkronisasi LinkedIn.
const filterByLinkedin = (linkedinVal = 'sudah_sinkron') => {
    status.value = 'all';
    if (linkedinStatus.value === linkedinVal) {
        linkedinStatus.value = 'all';
    } else {
        linkedinStatus.value = linkedinVal;
    }
    applyFilters();
};

// Menjalankan pencarian alumni dengan jeda debounce agar tidak membebani server.
const handleSearchInput = () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        applyFilters();
    }, 350);
};

// Mengembalikan seluruh filter direktori alumni ke nilai bawaan.
const resetFilters = () => {
    search.value = '';
    tahun.value = props.daftarTahun[0] || '';
    semester.value = 'all';
    target.value = 'all';
    status.value = 'all';
    statusKarier.value = 'all';
    prodiId.value = 'all';
    linkedinStatus.value = 'all';
    negara.value = 'all';
    provinsi.value = 'all';
    kabupaten.value = 'all';
    provinsiPerusahaan.value = 'all';
    kabupatenPerusahaan.value = 'all';
    provinsiSearch.value = '';
    kabupatenSearch.value = '';
    showProvinsiDropdown.value = false;
    showKabupatenDropdown.value = false;
    headOffice.value = 'all';
    jenisPerusahaan.value = 'all';
    skills.value = 'all';
    bidang.value = 'all';
    unit.value = 'all';
    currentPage.value = 1;
    applyFilters(1);
};

// Handler saat Tahun Kelulusan diubah: reset filter turunan agar tidak terjadi bentrok dengan data kohort sebelumnya
const handleTahunChange = () => {
    target.value = 'all';
    semester.value = 'all';
    skills.value = 'all';
    headOffice.value = 'all';
    bidang.value = 'all';
    unit.value = 'all';
    applyFilters(1);
};

// Handler saat Program Studi diubah: reset filter turunan pekerjaan spesifik prodi
const handleProdiChange = () => {
    skills.value = 'all';
    headOffice.value = 'all';
    bidang.value = 'all';
    unit.value = 'all';
    applyFilters(1);
};

// Deteksi apakah ada filter pencarian sekunder aktif di luar tahun kelulusan
const hasActiveSecondaryFilters = computed(() => {
    return (
        search.value !== '' ||
        semester.value !== 'all' ||
        target.value !== 'all' ||
        status.value !== 'all' ||
        linkedinStatus.value !== 'all' ||
        negara.value !== 'all' ||
        provinsi.value !== 'all' ||
        kabupaten.value !== 'all' ||
        headOffice.value !== 'all' ||
        skills.value !== 'all' ||
        bidang.value !== 'all' ||
        unit.value !== 'all' ||
        (props.showProdiFilter && prodiId.value !== 'all')
    );
});

// Mereset seluruh filter sekunder kembali ke kondisi bersih pada tahun yang sedang aktif
const resetSecondaryFilters = () => {
    search.value = '';
    semester.value = 'all';
    target.value = 'all';
    status.value = 'all';
    statusKarier.value = 'all';
    prodiId.value = 'all';
    linkedinStatus.value = 'all';
    negara.value = 'all';
    provinsi.value = 'all';
    kabupaten.value = 'all';
    provinsiPerusahaan.value = 'all';
    kabupatenPerusahaan.value = 'all';
    provinsiSearch.value = '';
    kabupatenSearch.value = '';
    showProvinsiDropdown.value = false;
    showKabupatenDropdown.value = false;
    headOffice.value = 'all';
    jenisPerusahaan.value = 'all';
    skills.value = 'all';
    bidang.value = 'all';
    unit.value = 'all';
    currentPage.value = 1;
    applyFilters(1);
};

// Fitur Unduh Berkas Excel Multi-Sheet Komprehensif per Program Studi
const handleDownloadExcelProdi = () => {
    const selectedYear = tahun.value || props.daftarTahun[0] || '';
    const selectedSemester = semester.value !== 'all' ? semester.value : '';

    // Jika peran adalah Admin Prodi, langsung unduh menggunakan prodi terkait
    if (props.role === 'admin_prodi' || (props.prodi && props.prodi.id)) {
        const pId = props.prodi?.id || prodiId.value;
        const url = `/${props.prefix}/alumni/export-excel-prodi?kode_prodi=${pId}&tahun=${encodeURIComponent(selectedYear)}&semester=${encodeURIComponent(selectedSemester)}`;
        window.location.href = url;
        return;
    }

    if (prodiId.value && prodiId.value !== 'all') {
        const url = `/${props.prefix}/alumni/export-excel-prodi?kode_prodi=${prodiId.value}&tahun=${encodeURIComponent(selectedYear)}&semester=${encodeURIComponent(selectedSemester)}`;
        window.location.href = url;
    } else {
        const prodiOptions = {};
        props.prodis.forEach((p) => {
            prodiOptions[p.id] = `${p.kode_prodi} - ${p.nama_prodi}`;
        });

        Swal.fire({
            title: 'Unduh Excel Alumni Prodi',
            text: `Pilih Program Studi untuk mengunduh 5 sheet komprehensif (Profil, Kuesioner Univ, Kuesioner Prodi, Evaluasi Atasan, Data LinkedIn) pada Tahun Kelulusan ${selectedYear || 'Semua'}:`,
            input: 'select',
            inputOptions: prodiOptions,
            inputPlaceholder: '-- Pilih Program Studi --',
            showCancelButton: true,
            confirmButtonText: 'Unduh Berkas Excel',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#0D542B',
            cancelButtonColor: '#64748b',
            inputValidator: (value) => {
                if (!value) {
                    return 'Silakan pilih Program Studi terlebih dahulu!';
                }
            },
        }).then((result) => {
            if (result.isConfirmed && result.value) {
                const url = `/${props.prefix}/alumni/export-excel-prodi?kode_prodi=${result.value}&tahun=${encodeURIComponent(selectedYear)}&semester=${encodeURIComponent(selectedSemester)}`;
                window.location.href = url;
            }
        });
    }
};

// Fitur Blast Email Pengingat Kuesioner Massal Berbasis Filter Aktif
const handleBlastEmail = () => {
    const selectedYear = tahun.value && tahun.value !== 'all' ? tahun.value : 'Semua Angkatan';
    const selectedProdiName = (prodiId.value && prodiId.value !== 'all')
        ? (props.prodis.find(p => String(p.id) === String(prodiId.value))?.nama_prodi || 'Prodi Terpilih')
        : (props.prodi?.nama_prodi || 'Seluruh Program Studi Terkait');

    const totalTarget = props.stats.total_belum_selesai || 0;

    Swal.fire({
        title: 'Kirim Pengingat Kuesioner',
        html: `
            <div class="text-left text-xs text-slate-700 space-y-2">
                <p>Email pengingat tracer study resmi akan diantrekan untuk alumni yang <b>belum menyelesaikan kuesioner</b> berdasarkan kriteria filter aktif saat ini:</p>
                <div class="bg-slate-50 p-3 rounded-lg border border-slate-200 space-y-1 font-mono text-[11px]">
                    <div><b>Tahun Lulus:</b> ${selectedYear}</div>
                    <div><b>Program Studi:</b> ${selectedProdiName}</div>
                    ${semester.value && semester.value !== 'all' ? `<div><b>Semester:</b> ${semester.value}</div>` : ''}
                    ${search.value ? `<div><b>Pencarian:</b> ${search.value}</div>` : ''}
                    <div><b>Estimasi Sasaran:</b> ${totalTarget} alumni belum selesai</div>
                </div>
                <p class="text-[11px] text-slate-500">Pengiriman diproses di antrean latar belakang sistem tanpa membebani browser Anda.</p>
            </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Jadwalkan Pengiriman',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#0D542B',
        cancelButtonColor: '#64748b',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(`/${props.prefix}/alumni/blast-email`, {
                tahun: tahun.value,
                semester: semester.value,
                kode_prodi: prodiId.value,
                search: search.value,
            }, {
                preserveScroll: true,
            });
        }
    });
};

// Fitur Unduh ZIP per Program Studi (Fallback)
const handleDownloadZip = () => {
    handleDownloadExcelProdi();
};

// WhatsApp Modal
const showWaModal = ref(false);
// State untuk menyimpan data alumni yang akan dikirimi pesan WhatsApp.
const activeWaAlumni = ref(null);
// State untuk menyimpan nomor WhatsApp tujuan pada modal.
const waRecipientPhone = ref('');
// State untuk menyimpan isi pesan undangan WhatsApp yang dapat disunting.
const waMessageText = ref('');

// Memformat nomor telepon agar diawali kode negara 62 untuk tautan WhatsApp.
const formatPhoneForWA = (rawPhone) => {
    if (!rawPhone) return '';
    let cleaned = String(rawPhone).replace(/\D/g, '');
    if (cleaned.startsWith('0')) {
        cleaned = '62' + cleaned.slice(1);
    } else if (cleaned.startsWith('8')) {
        cleaned = '62' + cleaned;
    }
    return cleaned;
};

// Menentukan apakah admin boleh menghubungi alumni berdasarkan lingkup prodi.
const canContactAlumni = (alumni) => {
    if (props.role === 'superadmin' || props.role === 'admin_fakultas' || props.role === 'admin_biro3') {
        return true;
    }

    const alumniProdi = String(alumni?.kode_prodi || alumni?.prodi_kode || alumni?.prodi_id || '');
    return props.role === 'admin_prodi'
        && String(props.user?.kode_prodi || '') === alumniProdi;
};

// Membuka modal WhatsApp dan mengisi draf pesan pengingat tracer study untuk alumni.
const openWhatsAppModal = (alumni) => {
    if (!canContactAlumni(alumni) || !alumni?.nomor_telepon) return;

    activeWaAlumni.value = alumni;
    waRecipientPhone.value = alumni.nomor_telepon || '';
    
    const baseUrl = window.location.origin;
    const loginUrl = `${baseUrl}/login`;

    waMessageText.value = `Halo Sdr/i ${alumni.nama},\n\nSalam hangat dari Universitas Kristen Duta Wacana (UKDW).\n\nKami mengundang Anda untuk melengkapi instrumen kuesioner Tracer Study UKDW melalui portal resmi kami:\n${loginUrl}\n\n*Panduan Masuk ke Portal:*\n• Username: *${alumni.nim}* (NIM Anda)\n• Password: Kata sandi akun Tracer Study Anda\n\nPartisipasi Anda sangat berarti bagi pengembangan kurikulum dan peningkatan mutu almamater. Jika memerlukan bantuan, silakan balas pesan ini.\n\nTerima kasih banyak atas kerjasamanya!\nSalam,\nTim Tracer Study UKDW`;

    showWaModal.value = true;
};

// Memvalidasi nomor tujuan dan membuka jendela WhatsApp Web dengan pesan yang disiapkan.
const executeSendWa = () => {
    const formatted = formatPhoneForWA(waRecipientPhone.value);
    if (!formatted) {
        Swal.fire({
            icon: 'warning',
            title: 'Nomor WhatsApp Tidak Ditemukan',
            text: 'Nomor telepon/WhatsApp alumni ini belum terdaftar di sistem. Silakan masukkan nomor terlebih dahulu.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }
    const url = `https://wa.me/${formatted}?text=${encodeURIComponent(waMessageText.value)}`;
    window.open(url, '_blank');
    showWaModal.value = false;
};

// Mengirim pengingat kuesioner ke satu alumni melalui endpoint sesuai role aktif.
const handleSendEmail = (alumni) => {
    if (!canContactAlumni(alumni) || !alumni?.email) return;

    Swal.fire({
        title: 'Kirim email pengingat?',
        text: 'Email pengingat akan dikirim ke ' + alumni.nama + '.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Kirim Email',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#0D542B',
        cancelButtonColor: '#64748b',
    }).then((result) => {
        if (!result.isConfirmed) {
            return;
        }

        const endpoint = '/' + props.prefix + '/alumni/' + alumni.id + '/send-email';
        router.post(endpoint, {}, {
            preserveScroll: true,
            onSuccess: (response) => {
                const flash = response.props.flash || {};

                if (flash.error) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Email Tidak Terkirim',
                        text: flash.error,
                        confirmButtonColor: '#0D542B',
                    });

                    return;
                }

                Swal.fire({
                    icon: 'success',
                    title: 'Email Berhasil Dikirim',
                    text: flash.success || ('Email pengingat berhasil dikirim ke ' + alumni.nama + '.'),
                    confirmButtonColor: '#0D542B',
                });
            },
            onError: () => {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal Mengirim Email',
                    text: 'Email pengingat tidak dapat dikirim saat ini.',
                    confirmButtonColor: '#0D542B',
                });
            },
        });
    });
};

// Preview foto alumni yang dipilih dari tabel direktori.
const showPhotoPreview = ref(false);
// State untuk menyimpan data alumni yang fotonya sedang dipratinjau.
const activePhotoAlumni = ref(null);

// Melacak URL foto yang gagal dimuat agar langsung fallback ke inisial nama tanpa membebani browser
const brokenImages = ref({});
// Menandai foto alumni yang gagal dimuat agar diganti dengan inisial nama.
const handleImageError = (id) => {
    if (id) {
        brokenImages.value = { ...brokenImages.value, [id]: true };
    }
};

// Membuka modal pratinjau foto profil alumni berukuran penuh.
const openPhotoPreview = (alumni) => {
    if (!alumni?.foto) {
        return;
    }

    activePhotoAlumni.value = alumni;
    showPhotoPreview.value = true;
};

// Menyusun ringkasan karier sesuai aktivitas alumni saat ini.
const careerSummary = (alumni) => {
    const category = String(alumni?.kategori_pekerjaan || '').toLowerCase();
    const studyDetails = [alumni?.pendidikan_tingkat, alumni?.perguruan_tinggi, alumni?.pendidikan_prodi]
        .filter(Boolean)
        .join(' - ');

    if (category.includes('melanjutkan')) {
        return [
            'Studi lanjut',
            studyDetails || 'Detail studi belum diisi',
        ];
    }

    if (category.includes('wiraswasta') || category.includes('wirausaha')) {
        return ['Wiraswasta', alumni.posisi_wiraswasta || alumni.experience || 'Detail usaha belum diisi'];
    }

    if (category.includes('tidak') || category.includes('mencari') || category.includes('belum memungkinkan') || category.includes('belum bekerja')) {
        return ['Aktivitas', alumni.kategori_pekerjaan || 'Belum bekerja'];
    }

    return ['Experience', alumni.experience || 'Belum ada pengalaman yang diisi'];
};

// Menormalisasi skills staging menjadi daftar frasa utuh untuk chip dan input review.
const normalizeLinkedInSkills = (skills) => {
    if (Array.isArray(skills)) {
        return skills
            .map((skill) => {
                if (typeof skill === 'string') {
                    return skill;
                }

                return skill?.name || skill?.title || skill?.skill || '';
            })
            .filter(Boolean);
    }

    return String(skills || '')
        .split(/[,;|\n\r•]+/u)
        .map((skill) => skill.trim())
        .filter(Boolean);
};

// Menampilkan skills staging sebagai teks yang aman ketika provider mengirim string atau object.
const formatLinkedInSkills = (skills) => {
    return normalizeLinkedInSkills(skills).join(', ') || 'Tidak terdeteksi';
};

// Validasi URL profil LinkedIn sebelum menyimpan URL untuk proses sinkronisasi.
const isValidLinkedInProfileUrl = (value) => {
    try {
        const url = new URL(value);
        return ['http:', 'https:'].includes(url.protocol)
            && /(^|\.)linkedin\.com$/i.test(url.hostname)
            && url.pathname.toLowerCase().startsWith('/in/');
    } catch {
        return false;
    }
};

// Menyimpan URL LinkedIn lalu memulai sinkronisasi dari direktori alumni.
const handleSyncLinkedIn = async (alumni) => {
    const result = await Swal.fire({
        title: alumni.linkedin_url ? 'Perbarui URL LinkedIn' : 'Masukkan URL LinkedIn',
        html: `<p class="text-xs text-slate-600">URL ini akan digunakan untuk sinkronisasi profil <b>${alumni.nama}</b> (${alumni.nim}).</p>`,
        icon: 'info',
        input: 'url',
        inputValue: alumni.linkedin_url || '',
        inputPlaceholder: 'https://www.linkedin.com/in/username',
        showCancelButton: true,
        confirmButtonText: 'Simpan & Sinkronkan',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#0D542B',
        cancelButtonColor: '#94a3b8',
        inputValidator: (value) => {
            if (!isValidLinkedInProfileUrl(value?.trim())) {
                return 'Masukkan URL profil LinkedIn yang valid dengan format https://www.linkedin.com/in/...';
            }
        },
    });

    if (!result.isConfirmed || !result.value) {
        return;
    }

    try {
        const url = result.value.trim();
        const headers = {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        };
        const saveResponse = await fetch(`/${props.prefix}/linkedin-sync/${alumni.id}/url`, {
            method: 'PATCH',
            headers,
            body: JSON.stringify({ linkedin_url: url }),
        });
        const saveData = await saveResponse.json();

        if (!saveResponse.ok || !saveData.success) {
            throw new Error(saveData.message || 'URL LinkedIn gagal diperbarui.');
        }

        // Tampilkan modal status proses penarikan data profil LinkedIn
        Swal.fire({
            title: 'Menyinkronkan Data LinkedIn...',
            html: `
                <div class="py-2 text-center text-xs text-slate-600 space-y-2">
                    <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-emerald-50 text-[#0D542B] mb-2">
                        <svg class="w-6 h-6 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </div>
                    <div class="font-semibold text-slate-800">Menghubungkan ke profil ${alumni.nama}...</div>
                    <div class="text-[11px] text-slate-500">Mengekstrak riwayat karier dan keterampilan ke area peninjauan staging.</div>
                </div>
            `,
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
        });

        const [syncResponse] = await Promise.all([
            fetch(`/${props.prefix}/linkedin-sync/${alumni.id}`, {
                method: 'POST',
                headers,
            }),
            new Promise((resolve) => setTimeout(resolve, 1400)), // Efek loading realistis
        ]);

        const syncData = await syncResponse.json();

        if (!syncResponse.ok || !syncData.success) {
            throw new Error(syncData.message || 'Sinkronisasi LinkedIn gagal dijalankan.');
        }

        await Swal.fire({
            icon: 'success',
            title: 'Sinkronisasi Berhasil!',
            text: 'Data profil LinkedIn berhasil ditarik dan siap ditinjau pada area staging.',
            confirmButtonColor: '#0D542B',
        });
        router.reload({ preserveScroll: true });
    } catch (error) {
        Swal.fire({
            icon: 'error',
            title: 'Sinkronisasi Gagal',
            text: error.message || 'Terjadi kesalahan saat menyinkronkan profil LinkedIn.',
            confirmButtonColor: '#0D542B',
        });
    }
};

// State modal preview hasil staging LinkedIn dari tabel Data Alumni.
const showLinkedInReviewModal = ref(false);
// State untuk menyimpan data hasil staging LinkedIn yang sedang ditinjau.
const activeLinkedInReview = ref(null);
// State penanda proses pemuatan data pratinjau staging LinkedIn.
const isLoadingLinkedInReview = ref(false);
// State penanda proses pengiriman keputusan approval atau penolakan LinkedIn.
const isSubmittingLinkedInReview = ref(false);
// State formulir penyuntingan data hasil sinkronisasi LinkedIn sebelum disetujui.
const linkedInReviewForm = ref({
    posisi_jabatan: '',
    nama_perusahaan: '',
    bidang_pekerjaan: '',
    divisi: '',
    skills: '',
    experience: '',
    pendidikan_tingkat: '',
    perguruan_tinggi: '',
    pendidikan_prodi: '',
    sync_foto: true,
    sync_studi_lanjut: true,
});

// Menyiapkan field approval dari hasil scraping dan fallback data profil aktif.
const initializeLinkedInReviewForm = (result) => {
    const preview = result?.preview || {};
    const current = result?.current_data || {};
    const study = preview.further_study || {};
    const skills = normalizeLinkedInSkills(
        preview.top_skills?.length
            ? preview.top_skills
            : (preview.skills?.length ? preview.skills : (current.skills || preview.suggested_skills || [])),
    );

    linkedInReviewForm.value = {
        posisi_jabatan: preview.current_job || current.posisi_jabatan || '',
        nama_perusahaan: preview.current_company || current.nama_perusahaan || '',
        bidang_pekerjaan: preview.bidang_pekerjaan || current.bidang_pekerjaan || '',
        divisi: preview.current_divisi || current.divisi || '',
        skills: skills.join(', '),
        experience: current.experience || '',
        pendidikan_tingkat: study.pendidikan_tingkat || current.pendidikan_tingkat || '',
        perguruan_tinggi: study.perguruan_tinggi || current.perguruan_tinggi || '',
        pendidikan_prodi: study.pendidikan_prodi || current.pendidikan_prodi || '',
        sync_foto: Boolean(preview.profile_picture),
        sync_studi_lanjut: Boolean(study.pendidikan_tingkat || study.perguruan_tinggi || study.pendidikan_prodi),
    };
};

// Mengubah form review menjadi payload opsional untuk approval langsung.
const getLinkedInReviewApprovalPayload = () => ({
    posisi_jabatan: linkedInReviewForm.value.posisi_jabatan,
    nama_perusahaan: linkedInReviewForm.value.nama_perusahaan,
    bidang_pekerjaan: linkedInReviewForm.value.bidang_pekerjaan,
    divisi: linkedInReviewForm.value.divisi,
    skills: linkedInReviewForm.value.skills,
    experience: linkedInReviewForm.value.experience,
    sync_foto: linkedInReviewForm.value.sync_foto,
    sync_studi_lanjut: linkedInReviewForm.value.sync_studi_lanjut,
    pendidikan_tingkat: linkedInReviewForm.value.pendidikan_tingkat,
    perguruan_tinggi: linkedInReviewForm.value.perguruan_tinggi,
    pendidikan_prodi: linkedInReviewForm.value.pendidikan_prodi,
});

// Menambahkan skill hasil scraping ke input review tanpa membuat duplikasi frasa.
const appendReviewSkill = (skill) => {
    const currentSkills = normalizeLinkedInSkills(linkedInReviewForm.value.skills);

    if (skill && !currentSkills.includes(skill)) {
        linkedInReviewForm.value.skills = [...currentSkills, skill].join(', ');
    }
};

// Mengambil preview hasil sinkronisasi tanpa membuka halaman detail alumni.
const openLinkedInReviewModal = async (alumni) => {
    const syncId = alumni?.linkedin_sync?.sync_id;

    if (!syncId) {
        return;
    }

    activeLinkedInReview.value = {
        id: syncId,
        alumni_nama: alumni.nama,
        alumni_nim: alumni.nim,
        status: alumni.linkedin_sync?.status || 'pending',
        preview: null,
    };
    showLinkedInReviewModal.value = true;
    isLoadingLinkedInReview.value = true;

    try {
        const response = await fetch(`/${props.prefix}/linkedin-sync/results/${syncId}`, {
            headers: { Accept: 'application/json' },
        });
        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(data.message || 'Preview hasil sinkronisasi tidak dapat dimuat.');
        }

        activeLinkedInReview.value = {
            ...data.result,
            alumni_id: alumni.id,
            alumni_nama: alumni.nama,
            alumni_nim: alumni.nim,
        };
        initializeLinkedInReviewForm(data.result);
    } catch (error) {
        showLinkedInReviewModal.value = false;
        Swal.fire({
            icon: 'error',
            title: 'Preview Tidak Tersedia',
            text: error.message || 'Preview hasil sinkronisasi tidak dapat dimuat.',
            confirmButtonColor: '#0D542B',
        });
    } finally {
        isLoadingLinkedInReview.value = false;
    }
};

// Memproses approval atau penolakan langsung dari tabel Data Alumni.
const submitLinkedInReviewAction = async (alumni, action) => {
    const syncId = alumni?.linkedin_sync?.sync_id || activeLinkedInReview.value?.id;

    if (!syncId || isSubmittingLinkedInReview.value) {
        return;
    }

    const isApprove = action === 'approve';
    const confirmation = await Swal.fire({
        icon: 'question',
        title: isApprove ? 'Approve hasil LinkedIn?' : 'Tolak hasil LinkedIn?',
        text: isApprove
            ? 'Data hasil sinkronisasi akan diterapkan ke profil alumni.'
            : 'Hasil sinkronisasi ditolak dan data profil alumni tidak diubah.',
        showCancelButton: true,
        confirmButtonText: isApprove ? 'Approve' : 'Tolak',
        cancelButtonText: 'Batal',
        confirmButtonColor: isApprove ? '#0D542B' : '#be123c',
        cancelButtonColor: '#64748b',
    });

    if (!confirmation.isConfirmed) {
        return;
    }

    isSubmittingLinkedInReview.value = true;

    try {
        const response = await fetch(`/${props.prefix}/linkedin-sync/results/${syncId}/${action}`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            },
            body: JSON.stringify(
                isApprove && activeLinkedInReview.value?.id === syncId
                    ? getLinkedInReviewApprovalPayload()
                    : {},
            ),
        });
        const data = await response.json();

        if (!response.ok || !data.success) {
            throw new Error(data.message || `Hasil sinkronisasi gagal diproses sebagai ${action}.`);
        }

        showLinkedInReviewModal.value = false;
        await Swal.fire({
            icon: 'success',
            title: isApprove ? 'Berhasil Di-approve' : 'Hasil Ditolak',
            text: data.message || (isApprove ? 'Data LinkedIn diterapkan.' : 'Data utama tidak diubah.'),
            confirmButtonColor: '#0D542B',
        });
        router.reload({ preserveScroll: true });
    } catch (error) {
        Swal.fire({
            icon: 'error',
            title: 'Aksi Gagal',
            text: error.message || 'Hasil sinkronisasi tidak dapat diproses.',
            confirmButtonColor: '#0D542B',
        });
    } finally {
        isSubmittingLinkedInReview.value = false;
    }
};

// LinkedIn History Modal
const showLinkedInHistoryModal = ref(false);
// State untuk menyimpan data alumni yang riwayat sinkronisasi LinkedIn-nya dibuka.
const activeLinkedInAlumni = ref(null);
// State untuk menyimpan daftar riwayat sinkronisasi LinkedIn alumni.
const linkedInHistoryList = ref([]);
// State penanda proses pemuatan daftar riwayat sinkronisasi LinkedIn.
const isLoadingHistory = ref(false);

// Membuka modal riwayat sinkronisasi LinkedIn dan mengambil datanya dari server.
const openLinkedInHistoryModal = async (alumni) => {
    activeLinkedInAlumni.value = alumni;
    showLinkedInHistoryModal.value = true;
    isLoadingHistory.value = true;
    linkedInHistoryList.value = [];

    try {
        const response = await fetch(`/${props.prefix}/linkedin-sync/alumni/${alumni.id}/history`);
        if (response.ok) {
            const data = await response.json();
            linkedInHistoryList.value = data.history || [];
        }
    } catch {
        linkedInHistoryList.value = [];
    } finally {
        isLoadingHistory.value = false;
    }
};

// Memformat string tanggal menjadi format tanggal dan waktu Indonesia yang mudah dibaca.
const formatTanggal = (dateStr) => {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return dateStr;
    }
};
</script>

<template>
    <Head :title="`Direktori Mahasiswa & Tracer Study - ${roleTitle}`" />

    <div class="min-h-screen bg-[#F8FAFC] text-slate-800 font-sans flex min-w-[1280px]">
        <!-- Sidebar Terpadu dengan Kontrak Peran -->
        <AdminSidebar :user="user" :role="role" :prodi="prodi" :fakultas="fakultas" />

        <!-- Area Konten Utama -->
        <div class="flex-1 flex flex-col min-w-0 lg:pl-72">
            
            <!-- Header Solid Hijau Resmi UKDW #0D542B -->
            <header class="admin-page-header bg-[#0D542B] text-white pt-8 pb-16 px-4 sm:px-6 lg:px-8 border-b border-emerald-900/40">
                <div class="w-full flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div>
                        <!-- Breadcrumbs -->
                        <nav class="flex items-center gap-2 text-xs text-emerald-100 font-medium mb-2.5">
                            <Link :href="`/${prefix}/dashboard`" class="hover:text-white transition-colors flex items-center gap-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                <span>Dashboard</span>
                            </Link>
                            <span class="text-emerald-400">/</span>
                            <span class="text-white font-semibold">Data Alumni</span>
                        </nav>

                        <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight">
                            Direktori Mahasiswa &amp; Tracer Study
                        </h1>
                        <p class="text-emerald-100/85 text-xs sm:text-sm mt-1 max-w-2xl font-normal leading-relaxed">
                            Pemantauan audit kelengkapan kuesioner tracer study dan profil responden alumni Universitas Kristen Duta Wacana.
                        </p>
                    </div>

                    <!-- Tombol Aksi Header -->
                    <div class="flex items-center gap-3 shrink-0 flex-wrap">
                        <!-- Tombol Unduh Berkas Excel Multi-Sheet per Prodi -->
                        <button
                            v-if="canExportZip"
                            @click="handleDownloadExcelProdi"
                            type="button"
                            class="px-4 py-2.5 bg-white hover:bg-gray-50 text-[#0D542B] border border-gray-200 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-2 cursor-pointer active:scale-95"
                            title="Unduh berkas Excel komprehensif 5 sheet (Profil, Kuesioner Univ, Kuesioner Prodi, Evaluasi Atasan, Data LinkedIn) per Program Studi"
                        >
                            <svg class="w-4 h-4 text-[#0D542B]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            <span>Download Data Alumni</span>
                        </button>

                        <!-- Tombol Kirim Email Pengingat Massal (Blast Email) -->
                        <button
                            v-if="canBlastEmail"
                            @click="handleBlastEmail"
                            type="button"
                            class="px-4 py-2.5 bg-[#FDC700] hover:bg-[#e6b400] text-slate-900 rounded-xl text-xs font-bold transition-all shadow-sm flex items-center gap-2 cursor-pointer active:scale-95"
                            title="Kirim email pengingat pengisian kuesioner tracer study secara massal berbasis filter aktif"
                        >
                            <svg class="w-4 h-4 text-slate-900" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                            <span>Kirim Pengingat (Blast)</span>
                        </button>
                    </div>
                </div>
            </header>

            <!-- Main Content Area -->
            <main class="admin-page-main flex-1 w-full px-4 sm:px-6 lg:px-8 -mt-10 pb-16 space-y-6">

                <!-- KARTU STATISTIK RINGKASAN AUDIT ALUMNI -->
                <div class="grid grid-cols-2 md:grid-cols-5 gap-3 sm:gap-4">
                    <!-- 1. Total Mahasiswa -->
                    <div 
                        @click="filterByStatus('all')"
                        class="bg-white rounded-2xl p-4 sm:p-5 border shadow-xs transition-all cursor-pointer relative overflow-hidden group"
                        :class="status === 'all' && linkedinStatus === 'all' ? 'border-[#0D542B] ring-2 ring-[#0D542B]/10' : 'border-slate-200/80 hover:border-slate-300'"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-600">Total Mahasiswa</span>
                            <span v-if="status === 'all' && linkedinStatus === 'all'" class="text-[9px] font-bold bg-[#0D542B] text-white px-2 py-0.5 rounded-full">Aktif</span>
                        </div>
                        <div class="text-2xl sm:text-3xl font-black text-slate-900 mt-2">
                            {{ stats.total_alumni || 0 }}
                        </div>
                        <div class="text-[11px] text-slate-600 mt-1 font-medium truncate">
                            Tahun Kelulusan {{ tahun }}
                        </div>
                    </div>

                    <!-- 2. Kuesioner Selesai -->
                    <div 
                        @click="filterByStatus('selesai')"
                        class="bg-white rounded-2xl p-4 sm:p-5 border shadow-xs transition-all cursor-pointer relative overflow-hidden group"
                        :class="status === 'selesai' ? 'border-[#0D542B] ring-2 ring-[#0D542B]/10' : 'border-slate-200/80 hover:border-slate-300'"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-600">Kuesioner Selesai</span>
                            <span v-if="status === 'selesai'" class="text-[9px] font-bold bg-[#0D542B] text-white px-2 py-0.5 rounded-full">Aktif</span>
                        </div>
                        <div class="text-2xl sm:text-3xl font-black text-slate-900 mt-2">
                            {{ stats.total_selesai || 0 }}
                        </div>
                        <div class="text-[11px] text-slate-600 mt-1 font-medium truncate">
                            Kuesioner universitas
                        </div>
                    </div>

                    <!-- 3. Belum Selesai -->
                    <div 
                        @click="filterByStatus('belum_selesai')"
                        class="bg-white rounded-2xl p-4 sm:p-5 border shadow-xs transition-all cursor-pointer relative overflow-hidden group"
                        :class="status === 'belum_selesai' ? 'border-[#0D542B] ring-2 ring-[#0D542B]/10' : 'border-slate-200/80 hover:border-slate-300'"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-600">Belum Selesai</span>
                            <span v-if="status === 'belum_selesai'" class="text-[9px] font-bold bg-[#0D542B] text-white px-2 py-0.5 rounded-full">Aktif</span>
                        </div>
                        <div class="text-2xl sm:text-3xl font-black text-slate-900 mt-2">
                            {{ stats.total_belum_selesai || 0 }}
                        </div>
                        <div class="text-[11px] text-slate-600 mt-1 font-medium truncate">
                            Perlu tindak lanjut
                        </div>
                    </div>

                    <!-- 4. Rasio Selesai -->
                    <div class="bg-white rounded-2xl p-4 sm:p-5 border border-slate-200/80 shadow-xs relative overflow-hidden">
                        <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-600">Rasio Selesai</span>
                        <div class="text-2xl sm:text-3xl font-black text-slate-900 mt-2">
                            {{ stats.persentase_selesai || 0 }}%
                        </div>
                        <div class="text-[11px] text-slate-600 mt-1 font-medium truncate">
                            Kepatuhan responden
                        </div>
                    </div>

                    <!-- 5. Tersinkron LinkedIn -->
                    <div 
                        @click="filterByLinkedin('sudah_sinkron')"
                        class="bg-white rounded-2xl p-4 sm:p-5 border shadow-xs transition-all cursor-pointer relative overflow-hidden group col-span-2 md:col-span-1"
                        :class="linkedinStatus === 'sudah_sinkron' ? 'border-[#0D542B] ring-2 ring-[#0D542B]/10' : 'border-slate-200/80 hover:border-slate-300'"
                    >
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-600">Tersinkron LinkedIn</span>
                            <span v-if="linkedinStatus === 'sudah_sinkron'" class="text-[9px] font-bold bg-[#0D542B] text-white px-2 py-0.5 rounded-full">Aktif</span>
                        </div>
                        <div class="text-2xl sm:text-3xl font-black text-slate-900 mt-2">
                            {{ stats.total_linkedin_synced || 0 }}
                        </div>
                        <div class="text-[11px] text-slate-600 mt-1 font-medium truncate">
                            {{ stats.persentase_linkedin || 0 }}% dari total alumni
                        </div>
                    </div>
                </div>

                <!-- FILTER BAR PENCARIAN & PARAMETER KELULUSAN -->
                <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs space-y-4">
                    <div class="flex items-center justify-between gap-4">
                        <div class="flex items-center gap-2">
                            <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-700">Filter &amp; Pencarian Mahasiswa</h2>
                            <span v-if="tahun" class="px-2 py-0.5 bg-slate-100 text-slate-600 text-[11px] font-semibold rounded-md">
                                Tahun: {{ tahun }}
                            </span>
                        </div>
                        <button 
                            @click="resetFilters" 
                            type="button" 
                            class="text-xs font-bold text-slate-600 hover:text-[#0D542B] transition-colors cursor-pointer"
                        >
                            Reset Filter
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-6 gap-3 pt-1">
                        <!-- 1. Cari Nama / NIM -->
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Cari Nama / NIM</label>
                            <div class="relative">
                                <input 
                                    v-model="search" 
                                    @input="handleSearchInput" 
                                    type="text" 
                                    placeholder="Ketik nama atau NIM..." 
                                    class="w-full text-xs font-medium bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 pl-9 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all"
                                />
                                <svg class="w-4 h-4 text-slate-600 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            </div>
                        </div>

                        <!-- 2. Tahun Kelulusan -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">
                                Tahun Kelulusan <span class="text-emerald-700 font-bold">*</span>
                            </label>
                            <select 
                                v-model="tahun" 
                                @change="handleTahunChange"
                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                            >
                                <option v-for="t in daftarTahun" :key="t" :value="t">
                                    Tahun {{ t }}
                                </option>
                            </select>
                        </div>

                        <!-- 3. Target Kelulusan (Semester + Tahun) -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Target Kelulusan</label>
                            <select 
                                v-model="target" 
                                @change="applyFilters(1)"
                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                            >
                                <option value="all">Semua Target</option>
                                <option v-for="tgt in daftarTarget" :key="tgt" :value="tgt">
                                    {{ tgt }}
                                </option>
                            </select>
                        </div>

                        <!-- 4. Semester -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Semester</label>
                            <select 
                                v-model="semester" 
                                @change="applyFilters(1)"
                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                            >
                                <option value="all">Semua Semester</option>
                                <option value="Gasal">Gasal</option>
                                <option value="Genap">Genap</option>
                            </select>
                        </div>

                        <!-- 5. Status Kuesioner -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Status Kuesioner</label>
                            <select 
                                v-model="status" 
                                @change="applyFilters(1)"
                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                            >
                                <option value="all">Semua Status</option>
                                <option value="selesai">Selesai (100%)</option>
                                <option value="belum_selesai">Belum Selesai</option>
                            </select>
                        </div>

                        <!-- 6. Status LinkedIn -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Status LinkedIn</label>
                            <select 
                                v-model="linkedinStatus" 
                                @change="applyFilters(1)"
                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                            >
                                <option value="all">Semua LinkedIn</option>
                                <option value="sudah_sinkron">Sudah Disinkron</option>
                                <option value="menunggu_approval">Menunggu Review</option>
                                <option value="belum_sinkron">Belum Disinkron</option>
                            </select>
                        </div>

                        <!-- 7. Filter Program Studi (Opsional) -->
                        <div v-if="showProdiFilter" class="sm:col-span-2 md:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Program Studi</label>
                            <select 
                                v-model="prodiId" 
                                @change="handleProdiChange"
                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                            >
                                <option value="all">Semua Program Studi</option>
                                <option v-for="p in prodis" :key="p.id" :value="p.id">
                                    {{ p.kode_prodi ? `${p.kode_prodi} - ` : '' }}{{ p.nama_prodi }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter status karier utama berdasarkan pertanyaan F8. -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Status Karier (F8)</label>
                            <select
                                v-model="statusKarier"
                                @change="applyFilters(1)"
                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                            >
                                <option value="all">Semua Status Karier</option>
                                <option value="bekerja">Bekerja</option>
                                <option value="wiraswasta">Wiraswasta</option>
                                <option value="melanjutkan">Melanjutkan Pendidikan</option>
                                <option value="mencari_kerja">Sedang Mencari Kerja</option>
                                <option value="belum_memungkinkan">Belum Memungkinkan Bekerja</option>
                            </select>
                        </div>

                        <!-- Filter frasa skills yang berasal dari profil alumni atau LinkedIn. -->
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Skills</label>
                            <select
                                v-model="skills"
                                @change="applyFilters(1)"
                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                            >
                                <option value="all">Semua Skills</option>
                                <option v-for="option in filterOptions.skills" :key="option" :value="option">
                                    {{ option }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Kelompok 1: Lokasi Saat Ini Alumni (Domisili / Penugasan dari tabel biodata) -->
                    <div class="mt-4 pt-3.5 border-t border-slate-100">
                        <div class="mb-2 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                            Lokasi Saat Ini Alumni (Domisili / Penugasan)
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            <!-- Filter provinsi lokasi saat ini alumni (`biodata.kode_provinsi`). -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Provinsi Saat Ini</label>
                                <div class="relative">
                                    <input
                                        v-model="provinsiSearch"
                                        type="search"
                                        :placeholder="selectedProvinsiLabel || 'Cari provinsi...'"
                                        @focus="showProvinsiDropdown = true"
                                        @blur="setTimeout(() => { showProvinsiDropdown = false; }, 150)"
                                        class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 pr-8 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B]"
                                    />
                                    <button
                                        type="button"
                                        class="absolute inset-y-0 right-0 px-2 text-slate-500"
                                        aria-label="Buka pilihan provinsi"
                                        @click="showProvinsiDropdown = !showProvinsiDropdown"
                                    >
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 9-7 7-7-7"/></svg>
                                    </button>
                                    <div v-if="showProvinsiDropdown" class="absolute z-30 mt-1 max-h-56 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-lg">
                                        <button
                                            type="button"
                                            class="block w-full rounded-lg px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                            @mousedown.prevent="selectProvinsi({ value: 'all', label: 'Semua Provinsi' })"
                                        >
                                            Semua Provinsi
                                        </button>
                                        <button
                                            v-for="option in filteredProvinsiOptions"
                                            :key="option.value"
                                            type="button"
                                            class="block w-full rounded-lg px-3 py-2 text-left text-xs text-slate-700 hover:bg-emerald-50"
                                            @mousedown.prevent="selectProvinsi(option)"
                                        >
                                            {{ option.label }}
                                        </button>
                                        <p v-if="filteredProvinsiOptions.length === 0" class="px-3 py-2 text-xs text-slate-500">Provinsi tidak ditemukan.</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Filter kabupaten/kota lokasi saat ini alumni (`biodata.kode_kabupaten`). -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Kabupaten / Kota Saat Ini</label>
                                <div class="relative">
                                    <input
                                        v-model="kabupatenSearch"
                                        type="search"
                                        :placeholder="provinsi === 'LUAR_NEGERI' ? 'Tidak ada kabupaten untuk Luar Negeri' : (provinsi === 'all' ? 'Pilih provinsi dahulu' : (selectedKabupatenLabel || 'Cari kabupaten/kota...'))"
                                        :disabled="provinsi === 'all' || provinsi === 'LUAR_NEGERI'"
                                        @focus="showKabupatenDropdown = true"
                                        @blur="setTimeout(() => { showKabupatenDropdown = false; }, 150)"
                                        class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 pr-8 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] disabled:cursor-not-allowed disabled:bg-slate-100"
                                    />
                                    <button
                                        type="button"
                                        :disabled="provinsi === 'all' || provinsi === 'LUAR_NEGERI'"
                                        class="absolute inset-y-0 right-0 px-2 text-slate-500 disabled:cursor-not-allowed"
                                        aria-label="Buka pilihan kabupaten atau kota"
                                        @click="showKabupatenDropdown = !showKabupatenDropdown"
                                    >
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 9-7 7-7-7"/></svg>
                                    </button>
                                    <div v-if="showKabupatenDropdown && provinsi !== 'all' && provinsi !== 'LUAR_NEGERI'" class="absolute z-30 mt-1 max-h-56 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-lg">
                                        <button
                                            type="button"
                                            class="block w-full rounded-lg px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                            @mousedown.prevent="selectKabupaten({ value: 'all', label: 'Semua Kabupaten / Kota' })"
                                        >
                                            Semua Kabupaten / Kota
                                        </button>
                                        <button
                                            v-for="option in filteredKabupatenOptions"
                                            :key="option.provinsi + '-' + option.value"
                                            type="button"
                                            class="block w-full rounded-lg px-3 py-2 text-left text-xs text-slate-700 hover:bg-emerald-50"
                                            @mousedown.prevent="selectKabupaten(option)"
                                        >
                                            {{ option.label }}
                                        </button>
                                        <p v-if="filteredKabupatenOptions.length === 0" class="px-3 py-2 text-xs text-slate-500">Kabupaten/kota tidak ditemukan.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Kelompok 2: Perusahaan (Head Office) & Karier (dari tabel perusahaan & biodata pekerjaan) -->
                    <div class="mt-4 pt-3.5 border-t border-slate-100">
                        <div class="mb-2 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                            Perusahaan (Head Office) &amp; Bidang Kerja
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-7 gap-3.5">
                            <!-- Filter Negara kantor pusat perusahaan (`perusahaan.kode_negara`). -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Negara Head Office</label>
                                <select
                                    v-model="negara"
                                    @change="handleNegaraChange"
                                    class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                                >
                                    <option value="all">Semua Negara</option>
                                    <option value="ID">Indonesia</option>
                                    <option value="Luar Negeri">Luar Negeri (Semua)</option>
                                    <option
                                        v-for="neg in negaraOptions.filter(n => n.value !== 'ID')"
                                        :key="neg.value"
                                        :value="neg.value"
                                    >
                                        {{ neg.label }}
                                    </option>
                                </select>
                            </div>

                            <!-- Filter Provinsi kantor pusat perusahaan (`perusahaan.kode_provinsi`). -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Provinsi Head Office</label>
                                <select
                                    v-model="provinsiPerusahaan"
                                    :disabled="negara !== 'all' && negara !== 'ID'"
                                    @change="handleProvinsiPerusahaanChange"
                                    class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer disabled:cursor-not-allowed disabled:bg-slate-100"
                                >
                                    <option value="all">Semua Provinsi</option>
                                    <option v-for="option in headOfficeProvinsiOptions" :key="option.value" :value="option.value">
                                        {{ option.label }}
                                    </option>
                                </select>
                            </div>

                            <!-- Filter Kabupaten/Kota kantor pusat perusahaan (`perusahaan.kode_kabupaten`). -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Kabupaten Head Office</label>
                                <select
                                    v-model="kabupatenPerusahaan"
                                    :disabled="negara !== 'all' && negara !== 'ID'"
                                    @change="applyFilters(1)"
                                    class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer disabled:cursor-not-allowed disabled:bg-slate-100"
                                >
                                    <option value="all">Semua Kabupaten / Kota</option>
                                    <option v-for="option in headOfficeKabupatenOptions" :key="option.value" :value="option.value">
                                        {{ option.label }}
                                    </option>
                                </select>
                            </div>

                            <!-- Filter perusahaan berdasarkan nama head office master. -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Head Office</label>
                                <select
                                    v-model="headOffice"
                                    @change="applyFilters(1)"
                                    class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                                >
                                    <option value="all">Semua Head Office</option>
                                    <option v-for="option in filterOptions.head_office" :key="option" :value="option">
                                        {{ option }}
                                    </option>
                                </select>
                            </div>

                            <!-- Filter jenis perusahaan (`perusahaan.jenis_perusahaan`). -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Jenis Perusahaan</label>
                                <select
                                    v-model="jenisPerusahaan"
                                    @change="applyFilters(1)"
                                    class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                                >
                                    <option value="all">Semua Jenis</option>
                                    <option v-for="option in filterOptions.jenis_perusahaan" :key="option" :value="option">
                                        {{ option }}
                                    </option>
                                </select>
                            </div>

                            <!-- Filter rumpun bidang pekerjaan. -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Bidang</label>
                                <select
                                    v-model="bidang"
                                    @change="applyFilters(1)"
                                    class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                                >
                                    <option value="all">Semua Bidang</option>
                                    <option v-for="option in filterOptions.bidang" :key="option" :value="option">
                                        {{ option }}
                                    </option>
                                </select>
                            </div>

                            <!-- Filter unit atau divisi tempat alumni bekerja. -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Unit / Divisi</label>
                                <select
                                    v-model="unit"
                                    @change="applyFilters(1)"
                                    class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0D542B]/20 focus:border-[#0D542B] transition-all cursor-pointer"
                                >
                                    <option value="all">Semua Unit / Divisi</option>
                                    <option v-for="option in filterOptions.unit" :key="option" :value="option">
                                        {{ option }}
                                    </option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TABEL MAHASISWA & ALUMNI -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <!-- Table Header Action Area -->
                    <div class="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50/50">
                        <div class="flex items-center gap-2 text-xs text-slate-600 font-semibold">
                            <span>Tampilkan</span>
                            <select 
                                v-model="perPage" 
                                class="text-xs font-bold bg-white border border-slate-200 rounded-lg px-2.5 py-1 focus:outline-none focus:border-[#0D542B] cursor-pointer"
                            >
                                <option :value="10">10</option>
                                <option :value="25">25</option>
                                <option :value="50">50</option>
                            </select>
                            <span>data per halaman</span>
                        </div>

                        <div class="text-xs font-semibold text-slate-600">
                            Menampilkan <span class="font-bold text-slate-900">{{ paginationFrom }} – {{ paginationTo }}</span> dari <span class="font-bold text-slate-900">{{ paginationTotal }}</span> total mahasiswa (Tahun {{ tahun }})
                        </div>
                    </div>

                    <!-- Tabel Data -->
                    <div class="overflow-x-auto border-t border-slate-200">
                        <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-2 text-[11px] font-semibold text-slate-500">
                            <span>Geser ke samping untuk melihat kolom lengkap.</span>
                            <span class="hidden shrink-0 text-slate-400 sm:inline">Aksi tetap terlihat di sisi kanan.</span>
                        </div>
                        <table class="directory-table min-w-[1800px] w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200/80 text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                    <th class="py-3 px-4 min-w-[200px]">Mahasiswa / Alumni</th>
                                    <th class="py-3 px-4 min-w-[150px]">Program Studi</th>
                                    <th class="py-3 px-4 min-w-[230px]">Perusahaan &amp; Lokasi</th>
                                    <th class="py-3 px-4 min-w-[220px]">Pekerjaan &amp; Posisi</th>
                                    <th class="py-3 px-4 min-w-[220px]">Skills</th>
                                    <th class="py-3 px-4 min-w-[210px]">Experience / Aktivitas</th>
                                    <th class="py-3 px-4 min-w-[130px]">Target Kelulusan</th>
                                    <th class="py-3 px-4 min-w-[150px]">Sinkronisasi LinkedIn</th>
                                    <th class="py-3 px-4 min-w-[200px]">Status Kelengkapan</th>
                                    <th class="sticky right-0 z-20 w-40 min-w-[160px] border-l border-slate-200 bg-slate-100 py-3 px-4 text-center shadow-[-8px_0_12px_-12px_rgba(15,23,42,0.45)]">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr 
                                    v-for="(item, idx) in paginatedAlumnis" 
                                    :key="item.id || item.nim"
                                    class="hover:bg-slate-50/80 transition-colors group"
                                >
                                    <!-- Mahasiswa / Alumni -->
                                    <td class="py-3.5 px-4">
                                        <div class="flex items-center gap-3">
                                            <button
                                                type="button"
                                                class="w-10 h-10 overflow-hidden rounded-full bg-emerald-50 text-[#0D542B] font-bold text-xs flex items-center justify-center shrink-0 border border-emerald-200/60 shadow-2xs"
                                                :class="item.foto ? 'cursor-zoom-in' : 'cursor-default'"
                                                :title="item.foto ? 'Lihat foto profil' : 'Belum ada foto profil'"
                                                @click="openPhotoPreview(item)"
                                            >
                                                <img
                                                    v-if="item.foto && !brokenImages[item.id]"
                                                    :src="item.foto"
                                                    :alt="`Foto ${item.nama || 'alumni'}`"
                                                    class="h-full w-full object-contain"
                                                    loading="lazy"
                                                    decoding="async"
                                                    @error="handleImageError(item.id)"
                                                />
                                                <span v-else>{{ getInitials(item.nama) }}</span>
                                            </button>
                                            <div class="min-w-0">
                                                <Link 
                                                    :href="`/${prefix}/alumni/${item.id}`"
                                                    class="font-bold text-slate-900 hover:text-[#0D542B] transition-colors truncate block text-xs"
                                                >
                                                    {{ item.nama || 'Mahasiswa' }}
                                                </Link>
                                                <div class="text-[11px] text-slate-600 font-mono tracking-tight mt-0.5">
                                                    <span>{{ item.nim }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Program Studi -->
                                    <td class="py-3.5 px-4">
                                        <div class="font-semibold text-slate-800 text-xs max-w-[180px] whitespace-normal break-words">
                                            {{ item.nama_prodi || item.prodi || '-' }}
                                        </div>
                                        <div class="text-[11px] text-slate-600 max-w-[180px] whitespace-normal break-words">
                                            {{ item.nama_fakultas || item.fakultas || '-' }}
                                        </div>
                                    </td>

                                    <!-- Perusahaan menampilkan head office master dan domisili alumni secara terpisah. -->
                                    <td class="py-3.5 px-4">
                                        <div class="space-y-1 text-xs">
                                            <div class="max-w-[260px] whitespace-normal break-words" :title="item.nama_perusahaan || item.perusahaan || ''">
                                                <span class="font-semibold text-slate-500">Head office:</span>
                                                <span class="font-semibold text-slate-800"> {{ item.nama_perusahaan || item.perusahaan || '-' }}</span>
                                            </div>
                                            <div class="max-w-[260px] whitespace-normal break-words" :title="item.domisili || ''">
                                                <span class="font-semibold text-slate-500">Lokasi saat ini:</span>
                                                <span class="text-slate-700"> {{ item.domisili || '-' }}</span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Bidang, unit, dan posisi jabatan diringkas dalam satu konteks visual tanpa terpotong. -->
                                    <td class="py-3.5 px-4">
                                        <div class="space-y-1 text-xs">
                                            <div class="max-w-[260px] whitespace-normal break-words" :title="item.bidang_pekerjaan || ''">
                                                <span class="mr-1 font-semibold text-slate-500">Bidang:</span>
                                                <span class="text-slate-700">{{ item.bidang_pekerjaan || '-' }}</span>
                                            </div>
                                            <div class="max-w-[260px] whitespace-normal break-words" :title="item.divisi || ''">
                                                <span class="mr-1 font-semibold text-slate-500">Unit:</span>
                                                <span class="text-slate-700">{{ item.divisi || '-' }}</span>
                                            </div>
                                            <div class="max-w-[260px] whitespace-normal break-words" :title="item.posisi_jabatan || item.posisi_wiraswasta || ''">
                                                <span class="mr-1 font-semibold text-slate-500">Posisi:</span>
                                                <span class="text-slate-700">{{ item.posisi_jabatan || item.posisi_wiraswasta || '-' }}</span>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Skills ditampilkan sebagai chip yang membungkus tanpa memotong frasa. -->
                                    <td class="py-3.5 px-4">
                                        <div v-if="item.skills_list?.length" class="flex max-w-[290px] flex-wrap gap-1.5">
                                            <span
                                                v-for="skill in item.skills_list"
                                                :key="skill"
                                                class="max-w-full rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-[10px] font-medium leading-4 text-slate-700 break-words"
                                            >
                                                {{ skill }}
                                            </span>
                                        </div>
                                        <span v-else class="text-xs text-slate-500">-</span>
                                    </td>

                                    <!-- Experience menyesuaikan status bekerja, studi lanjut, atau wiraswasta. -->
                                    <td class="py-3.5 px-4 align-top">
                                        <div class="min-w-[240px] max-w-[320px] text-xs" :title="careerSummary(item)[1]">
                                            <div class="font-semibold text-slate-500">{{ careerSummary(item)[0] }}:</div>
                                            <div class="mt-0.5 whitespace-pre-line leading-relaxed text-slate-700 break-words">{{ careerSummary(item)[1] }}</div>
                                        </div>
                                    </td>

                                    <!-- Target Kelulusan -->
                                    <td class="py-3.5 px-4">
                                        <div class="font-semibold text-slate-800 text-xs">
                                            {{ item.tahun_akademik_lulus || '-' }}
                                        </div>
                                        <div class="text-[11px] text-slate-600 mt-0.5">
                                            Tahun {{ item.tahun_lulus || '-' }} &bull; {{ item.status_yudisium || 'Lulus' }}
                                        </div>
                                    </td>

                                    <!-- Sinkronisasi LinkedIn -->
                                    <td class="py-3.5 px-4">
                                        <div class="space-y-1.5">
                                            <span 
                                                v-if="(item.linkedin_sync_status || item.linkedin_sync?.status) === 'approved'"
                                                class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[10px] font-bold text-emerald-800"
                                            >
                                                <svg class="w-3 h-3 text-emerald-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                                <span>Tersinkron</span>
                                            </span>
                                            <span 
                                                v-else-if="(item.linkedin_sync_status || item.linkedin_sync?.status) === 'scraped' || (item.linkedin_sync_status || item.linkedin_sync?.status) === 'pending'"
                                                class="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-[10px] font-bold text-amber-800"
                                            >
                                                Menunggu Review
                                            </span>
                                            <span 
                                                v-else
                                                class="inline-flex items-center rounded-full border border-slate-200 bg-slate-100 px-2.5 py-1 text-[10px] font-medium text-slate-600"
                                            >
                                                Belum Disinkron
                                            </span>
                                            <div class="mt-1 max-w-[170px] break-all text-[10px] leading-4 text-slate-600">
                                                <span v-if="item.linkedin_username || item.linkedin_url" class="font-mono">{{ item.linkedin_username || item.linkedin_url }}</span>
                                                <span v-else>Belum ada riwayat</span>
                                            </div>
                                            <!-- Aksi peninjauan hasil LinkedIn: Preview cepat modal atau Detail ke Tab Sinkronisasi Alumni -->
                                            <div
                                                v-if="prefix !== 'biro3' && item.linkedin_sync_status === 'pending' && item.linkedin_sync?.sync_id"
                                                class="mt-1 flex items-center gap-1.5"
                                            >
                                                <button
                                                    type="button"
                                                    class="flex-1 rounded-md border border-slate-200 bg-white px-2 py-1.5 text-center text-[10px] font-bold text-slate-700 shadow-2xs transition hover:border-[#0D542B] hover:text-[#0D542B]"
                                                    title="Lihat preview ringkas dan setujui usulan data"
                                                    @click="openLinkedInReviewModal(item)"
                                                >
                                                    Preview
                                                </button>
                                                <Link
                                                    :href="`/${prefix}/alumni/${item.id}?tab=linkedin`"
                                                    class="flex-1 rounded-md border border-slate-200 bg-slate-50 px-2 py-1.5 text-center text-[10px] font-bold text-slate-600 shadow-2xs transition hover:border-[#0D542B] hover:bg-emerald-50 hover:text-[#0D542B]"
                                                    title="Buka tab audit sinkronisasi alumni lengkap"
                                                >
                                                    Detail
                                                </Link>
                                            </div>
                                            <div
                                                v-else-if="prefix !== 'biro3' && (item.linkedin_sync_status || item.linkedin_sync?.status) === 'approved'"
                                                class="mt-1"
                                            >
                                                <Link
                                                    :href="`/${prefix}/alumni/${item.id}?tab=linkedin`"
                                                    class="block w-full rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-center text-[10px] font-bold text-slate-600 transition hover:border-[#0D542B] hover:bg-emerald-50 hover:text-[#0D542B]"
                                                    title="Buka tab riwayat sinkronisasi alumni"
                                                >
                                                    Detail
                                                </Link>
                                            </div>

                                            <!-- Approval cepat memakai ikon ringkas agar kolom tetap bersih. -->
                                            <div
                                                v-if="prefix !== 'biro3' && item.linkedin_sync_status === 'pending' && item.linkedin_sync?.sync_id"
                                                class="mt-1.5 grid w-full grid-cols-2 gap-1.5"
                                            >
                                                <button
                                                    type="button"
                                                    class="inline-flex h-8 w-full items-center justify-center rounded-md border border-emerald-200 bg-emerald-50 text-emerald-800 transition hover:bg-emerald-100 disabled:cursor-not-allowed disabled:opacity-50"
                                                    title="Setujui langsung dengan data hasil sinkronisasi"
                                                    aria-label="Setujui hasil sinkronisasi LinkedIn"
                                                    :disabled="isSubmittingLinkedInReview"
                                                    @click="submitLinkedInReviewAction(item, 'approve')"
                                                >
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m5 12 4 4L19 6" />
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    class="inline-flex h-8 w-full items-center justify-center rounded-md border border-rose-200 bg-rose-50 text-rose-800 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-50"
                                                    title="Tolak hasil sinkronisasi"
                                                    aria-label="Tolak hasil sinkronisasi LinkedIn"
                                                    :disabled="isSubmittingLinkedInReview"
                                                    @click="submitLinkedInReviewAction(item, 'reject')"
                                                >
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Status Kelengkapan -->
                                    <td class="min-w-[200px] py-3.5 px-4">
                                        <div class="flex items-center gap-1.5 whitespace-nowrap">
                                            <span
                                                class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                :class="(item.univ_percentage ?? item.progress?.questionnaire?.percentage ?? 0) >= 100 ? 'border border-emerald-200 bg-emerald-50 text-emerald-800' : 'bg-slate-200 text-slate-700'"
                                            >
                                                Univ: {{ item.univ_percentage ?? item.progress?.questionnaire?.percentage ?? 0 }}%
                                            </span>
                                            <span
                                                class="rounded-md px-2 py-0.5 text-[10px] font-bold"
                                                :class="(item.total_prodi_questions ?? item.progress?.prodi?.total_questions ?? 0) > 0 && (item.prodi_percentage ?? item.progress?.prodi?.percentage ?? 0) >= 100 ? 'border border-emerald-200 bg-emerald-50 text-emerald-800' : 'bg-slate-200 text-slate-700'"
                                                :title="(item.total_prodi_questions ?? item.progress?.prodi?.total_questions ?? 0) > 0 ? 'Status pengisian kuesioner Prodi' : 'Belum ada kuesioner Prodi yang ditetapkan'"
                                            >
                                                Prodi: {{ (item.total_prodi_questions ?? item.progress?.prodi?.total_questions ?? 0) > 0 ? `${item.prodi_percentage ?? item.progress?.prodi?.percentage ?? 0}%` : '-' }}
                                            </span>
                                        </div>
                                        <div class="mt-1 flex items-center gap-2 whitespace-nowrap text-[10px] text-slate-600">
                                            <span>Profil: <b :class="(item.is_profile_complete ?? item.progress?.profile?.is_complete) ? 'text-emerald-700' : 'text-slate-600'">{{ (item.is_profile_complete ?? item.progress?.profile?.is_complete) ? 'Lengkap' : 'Belum' }}</b></span>
                                            <span>&bull;</span>
                                            <span>Atasan: <b :class="(item.evaluasi_atasan_status || item.evaluasi_atasan?.status) === 'submitted' ? 'text-emerald-700' : 'text-slate-600'">{{ (item.evaluasi_atasan_status || item.evaluasi_atasan?.status) === 'submitted' ? 'Diisi' : 'Belum Ada' }}</b></span>
                                        </div>
                                    </td>

                                    <!-- Aksi tetap terlihat di sisi kanan tanpa menutupi kolom lain terlalu lebar. -->
                                    <td class="sticky right-0 z-10 w-40 min-w-[160px] border-l border-slate-200 bg-slate-100 py-3.5 px-4 text-center shadow-[-8px_0_12px_-12px_rgba(15,23,42,0.45)] group-hover:bg-slate-200">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <!-- Detail Button -->
                                            <Link 
                                                :href="`/${prefix}/alumni/${item.id}`"
                                                class="p-1.5 text-slate-600 hover:text-[#0D542B] hover:bg-emerald-50 rounded-lg transition-colors cursor-pointer"
                                                title="Lihat Detail Alumni & Audit Kuesioner"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            </Link>

                                            <!-- WhatsApp Button -->
                                            <button 
                                                @click="openWhatsAppModal(item)"
                                                type="button"
                                                :disabled="!canContactAlumni(item) || !item.nomor_telepon"
                                                class="p-1.5 text-slate-600 hover:text-emerald-700 hover:bg-emerald-50 rounded-lg transition-colors cursor-pointer disabled:cursor-not-allowed disabled:text-slate-300 disabled:hover:bg-transparent"
                                                :title="canContactAlumni(item) && item.nomor_telepon ? 'Hubungi via WhatsApp' : 'WhatsApp dinonaktifkan di luar lingkup prodi atau nomor belum tersedia'"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                            </button>


                                            <!-- Email Button -->
                                            <button
                                                type="button"
                                                @click="handleSendEmail(item)"
                                                :disabled="!canContactAlumni(item) || !item.email"
                                                class="p-1.5 text-slate-600 hover:text-[#0D542B] hover:bg-emerald-50 rounded-lg transition-colors cursor-pointer disabled:cursor-not-allowed disabled:text-slate-300 disabled:hover:bg-transparent"
                                                :title="canContactAlumni(item) && item.email ? 'Kirim email pengingat kuesioner' : 'Email dinonaktifkan di luar lingkup prodi atau alamat belum tersedia'"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6.75A2.25 2.25 0 015.25 4.5h13.5A2.25 2.25 0 0121 6.75v10.5a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 17.25V6.75zm1.5.25 6.557 5.245a1.5 1.5 0 001.886 0L19.5 7"/></svg>
                                            </button>

                                            <!-- LinkedIn tetap menjadi aksi sinkronisasi pada direktori alumni. -->
                                            <button
                                                v-if="prefix !== 'biro3'"
                                                type="button"
                                                @click.prevent="handleSyncLinkedIn(item)"
                                                class="p-1.5 text-slate-600 hover:text-[#0077B5] hover:bg-blue-50 rounded-lg transition-colors cursor-pointer"
                                                title="Sinkronkan profil LinkedIn"
                                            >
                                                <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/>
                                                </svg>
                                            </button>

                                        </div>
                                    </td>
                                </tr>

                                <!-- Empty State -->
                                <tr v-if="paginatedAlumnis.length === 0">
                                    <td :colspan="prefix === 'prodi' ? 10 : 11" class="py-12 text-center text-slate-600">
                                        <p class="font-bold text-sm text-slate-700">Tidak ada data mahasiswa atau alumni</p>
                                        <p class="text-xs text-slate-600 mt-1">Coba sesuaikan kata kunci pencarian atau parameter filter tahun kelulusan.</p>
                                        <div v-if="hasActiveSecondaryFilters" class="mt-3">
                                            <button
                                                type="button"
                                                @click="resetSecondaryFilters"
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 rounded-lg transition-colors border border-emerald-200 cursor-pointer shadow-2xs"
                                            >
                                                Reset Parameter Filter
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination Controls -->
                    <div v-if="totalPages > 1" class="px-5 py-4 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50/50">
                        <div class="text-xs text-slate-600 font-semibold">
                            Halaman <span class="font-bold text-slate-900">{{ currentPage }}</span> dari <span class="font-bold text-slate-900">{{ totalPages }}</span>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <button 
                                @click="goToPage(currentPage - 1)" 
                                :disabled="currentPage === 1"
                                class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed transition-all inline-flex items-center gap-1 shadow-2xs"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
                                <span>Sebelumnya</span>
                            </button>

                            <template v-for="item in paginationItems" :key="`${item.type}-${item.value}`">
                                <span
                                    v-if="item.type === 'ellipsis'"
                                    class="flex h-8 w-8 items-center justify-center text-xs font-bold text-slate-600"
                                    aria-hidden="true"
                                >
                                    …
                                </span>
                                <button
                                    v-else
                                    @click="goToPage(item.value)"
                                    class="h-8 w-8 rounded-xl text-xs font-bold transition-all shadow-2xs cursor-pointer"
                                    :class="currentPage === item.value ? 'bg-[#0D542B] text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100'"
                                >
                                    {{ item.value }}
                                </button>
                            </template>

                            <button 
                                @click="goToPage(currentPage + 1)" 
                                :disabled="currentPage === totalPages"
                                class="px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed transition-all inline-flex items-center gap-1 shadow-2xs"
                            >
                                <span>Selanjutnya</span>
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                            </button>
                        </div>
                    </div>
                </div>

            </main>
        </div>

        <!-- MODAL WHATSAPP -->
        <div v-if="showWaModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-slate-200/80 space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <h3 class="text-sm font-extrabold text-slate-900">Hubungi via WhatsApp</h3>
                    <button @click="showWaModal = false" class="text-slate-600 hover:text-slate-600 text-lg">&times;</button>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Nomor WhatsApp Alumni</label>
                    <input 
                        v-model="waRecipientPhone" 
                        type="text" 
                        class="w-full text-xs font-mono bg-slate-50 border border-slate-200 rounded-xl px-3 py-2"
                        placeholder="Contoh: 08123456789"
                    />
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Pesan Ajakan</label>
                    <textarea 
                        v-model="waMessageText" 
                        rows="6" 
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 leading-relaxed"
                    ></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button @click="showWaModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold">Batal</button>
                    <button @click="executeSendWa" class="px-4 py-2 bg-[#0D542B] hover:bg-[#093c1f] text-white rounded-xl text-xs font-bold">Buka WhatsApp</button>
                </div>
            </div>
        </div>

        <!-- MODAL PREVIEW FOTO ALUMNI -->
        <div v-if="showPhotoPreview" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4" @click.self="showPhotoPreview = false">
            <div class="relative w-full max-w-md rounded-2xl bg-white p-4 shadow-2xl">
                <button
                    type="button"
                    class="absolute right-3 top-3 z-10 rounded-full bg-white/90 px-2.5 py-1 text-lg leading-none text-slate-600 shadow-sm hover:text-slate-900"
                    title="Tutup preview foto"
                    @click="showPhotoPreview = false"
                >
                    &times;
                </button>
                <img
                    :src="activePhotoAlumni?.foto"
                    :alt="`Foto ${activePhotoAlumni?.nama || 'alumni'}`"
                    class="max-h-[70vh] w-full rounded-xl object-contain"
                />
                <p class="mt-3 text-center text-sm font-bold text-slate-900">{{ activePhotoAlumni?.nama }}</p>
            </div>
        </div>

        <!-- MODAL PREVIEW DAN APPROVAL LINKEDIN DARI DIREKTORI ALUMNI -->
        <div
            v-if="showLinkedInReviewModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
            @click.self="showLinkedInReviewModal = false"
        >
            <div class="flex max-h-[92vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 bg-slate-50/80 px-5 py-4 sm:px-6">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="h-14 w-14 shrink-0 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                            <img
                                v-if="activeLinkedInReview?.preview?.profile_picture || activeLinkedInReview?.current_data?.foto"
                                :src="activeLinkedInReview.preview?.profile_picture || activeLinkedInReview.current_data?.foto"
                                :alt="'Foto ' + (activeLinkedInReview?.alumni_nama || 'alumni')"
                                class="h-full w-full object-cover"
                            />
                            <div v-else class="flex h-full w-full items-center justify-center bg-emerald-50 text-sm font-extrabold text-[#0D542B]">
                                {{ getInitials(activeLinkedInReview?.alumni_nama) }}
                            </div>
                        </div>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-base font-extrabold text-slate-900">Preview Hasil LinkedIn</h3>
                                <span class="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-800">
                                    {{ activeLinkedInReview?.status || 'pending' }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-600">
                                {{ activeLinkedInReview?.alumni_nama }} <span class="text-slate-400">•</span> {{ activeLinkedInReview?.alumni_nim }}
                            </p>
                            <a
                                v-if="activeLinkedInReview?.linkedin_url || activeLinkedInReview?.preview?.profile_url"
                                :href="activeLinkedInReview.linkedin_url || activeLinkedInReview.preview.profile_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="mt-1 inline-flex max-w-full items-center gap-1 break-all text-[11px] font-semibold text-[#0077B5] hover:underline"
                            >
                                Profil LinkedIn
                                <span aria-hidden='true'>↗</span>
                            </a>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <Link
                            v-if="activeLinkedInReview?.alumni_id"
                            :href="`/${prefix}/alumni/${activeLinkedInReview.alumni_id}?tab=linkedin`"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-[#0D542B]/30 bg-white px-3 py-1.5 text-xs font-bold text-[#0D542B] shadow-2xs transition hover:bg-emerald-50"
                            title="Buka tab sinkronisasi alumni lengkap untuk analisis dan kelola detail"
                        >
                            <span>Buka Tab Sinkronisasi Alumni</span>
                        </Link>
                        <button
                            type="button"
                            class="shrink-0 rounded-lg p-1 text-lg leading-none text-slate-400 hover:bg-white hover:text-slate-700"
                            title="Tutup preview"
                            @click="showLinkedInReviewModal = false"
                        >
                            &times;
                        </button>
                    </div>
                </div>

                <!-- Preview dan field approval memakai staging sebagai usulan, lalu profil aktif sebagai pembanding. -->
                <div v-if="isLoadingLinkedInReview" class="flex-1 py-12 text-center text-xs text-slate-500">
                    <div class="mx-auto mb-2 h-6 w-6 animate-spin rounded-full border-2 border-slate-300 border-t-[#0D542B]"></div>
                    Memuat preview hasil sinkronisasi...
                </div>

                <div v-else-if="activeLinkedInReview?.preview" class="flex-1 overflow-y-auto px-5 py-5 sm:px-6">
                    <div class="mb-4 grid gap-3 sm:grid-cols-2">
                        <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                            <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500" for="linkedin-review-company">Perusahaan / head office</label>
                            <input id="linkedin-review-company" v-model="linkedInReviewForm.nama_perusahaan" type="text" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-800 outline-none transition focus:border-[#0D542B] focus:bg-white focus:ring-2 focus:ring-[#0D542B]/10" />
                            <p class="mt-1 text-[10px] text-slate-500">Nama ini dipakai untuk pencocokan master perusahaan saat approval.</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                            <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500" for="linkedin-review-position">Posisi / jabatan</label>
                            <input id="linkedin-review-position" v-model="linkedInReviewForm.posisi_jabatan" type="text" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-800 outline-none transition focus:border-[#0D542B] focus:bg-white focus:ring-2 focus:ring-[#0D542B]/10" />
                            <p class="mt-1 text-[10px] text-slate-500">Usulan LinkedIn: {{ activeLinkedInReview.preview.current_job || 'Tidak terdeteksi' }}</p>
                        </div>
                    </div>

                    <div class="mb-4 grid gap-3 md:grid-cols-2">
                        <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <h4 class="text-xs font-extrabold text-slate-800">Kantor pusat</h4>
                                <span class="rounded-full border border-slate-200 bg-white px-2 py-0.5 text-[10px] font-semibold text-slate-600">
                                    {{ activeLinkedInReview.current_data?.head_office?.status_verifikasi || 'Menunggu verifikasi' }}
                                </span>
                            </div>
                            <dl class="space-y-1 text-xs text-slate-600">
                                <div><dt class="inline font-semibold text-slate-500">Nama: </dt><dd class="inline">{{ activeLinkedInReview.current_data?.head_office?.nama || linkedInReviewForm.nama_perusahaan || '-' }}</dd></div>
                                <div><dt class="inline font-semibold text-slate-500">Lokasi: </dt><dd class="inline">{{ activeLinkedInReview.current_data?.head_office?.lokasi || 'Belum tersedia' }}</dd></div>
                                <div><dt class="inline font-semibold text-slate-500">Alamat: </dt><dd class="inline">{{ activeLinkedInReview.current_data?.head_office?.alamat || 'Belum tersedia' }}</dd></div>
                                <div><dt class="inline font-semibold text-slate-500">Kode pos: </dt><dd class="inline">{{ activeLinkedInReview.current_data?.head_office?.kode_pos || '-' }}</dd></div>
                                <div v-if="activeLinkedInReview.current_data?.head_office?.homepage"><dt class="inline font-semibold text-slate-500">Homepage: </dt><dd class="inline break-all">{{ activeLinkedInReview.current_data.head_office.homepage }}</dd></div>
                            </dl>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4">
                            <h4 class="mb-2 text-xs font-extrabold text-slate-800">Lokasi penempatan / domisili alumni</h4>
                            <dl class="space-y-1 text-xs text-slate-600">
                                <div><dt class="inline font-semibold text-slate-500">Wilayah: </dt><dd class="inline">{{ activeLinkedInReview.current_data?.domisili?.label || 'Belum diisi' }}</dd></div>
                                <div><dt class="inline font-semibold text-slate-500">Alamat: </dt><dd class="inline">{{ activeLinkedInReview.current_data?.domisili?.alamat || 'Belum diisi' }}</dd></div>
                                <div><dt class="inline font-semibold text-slate-500">Kode pos: </dt><dd class="inline">{{ activeLinkedInReview.current_data?.domisili?.kode_pos || '-' }}</dd></div>
                            </dl>
                            <p class="mt-3 border-t border-slate-200 pt-2 text-[10px] leading-4 text-slate-500">Lokasi LinkedIn hanya menjadi referensi; tidak menggantikan domisili pribadi alumni.</p>
                        </div>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500" for="linkedin-review-field">Bidang pekerjaan</label>
                            <input id="linkedin-review-field" v-model="linkedInReviewForm.bidang_pekerjaan" type="text" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-800 outline-none transition focus:border-[#0D542B] focus:bg-white focus:ring-2 focus:ring-[#0D542B]/10" />
                        </div>
                        <div>
                            <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500" for="linkedin-review-unit">Unit / divisi</label>
                            <input id="linkedin-review-unit" v-model="linkedInReviewForm.divisi" type="text" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-800 outline-none transition focus:border-[#0D542B] focus:bg-white focus:ring-2 focus:ring-[#0D542B]/10" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500" for="linkedin-review-skills">Skills</label>
                            <textarea id="linkedin-review-skills" v-model="linkedInReviewForm.skills" rows="3" class="w-full resize-y rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm leading-5 text-slate-800 outline-none transition focus:border-[#0D542B] focus:bg-white focus:ring-2 focus:ring-[#0D542B]/10" placeholder="Pisahkan skills dengan koma"></textarea>
                            <div v-if="normalizeLinkedInSkills(activeLinkedInReview.preview.top_skills || activeLinkedInReview.preview.skills).length" class="mt-2 flex flex-wrap gap-1.5">
                                <button
                                    v-for="skill in normalizeLinkedInSkills(activeLinkedInReview.preview.top_skills || activeLinkedInReview.preview.skills)"
                                    :key="skill"
                                    type="button"
                                    class="max-w-full rounded-md border border-slate-200 bg-white px-2 py-1 text-[10px] font-medium leading-4 text-slate-600 hover:border-[#0D542B] hover:text-[#0D542B]"
                                    @click="appendReviewSkill(skill)"
                                >
                                    + {{ skill }}
                                </button>
                            </div>
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-[10px] font-bold uppercase tracking-wide text-slate-500" for="linkedin-review-experience">Experience / aktivitas</label>
                            <textarea id="linkedin-review-experience" v-model="linkedInReviewForm.experience" rows="3" class="w-full resize-y rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm leading-5 text-slate-800 outline-none transition focus:border-[#0D542B] focus:bg-white focus:ring-2 focus:ring-[#0D542B]/10" placeholder="Ringkasan pengalaman kerja atau aktivitas alumni"></textarea>
                        </div>
                    </div>

                    <div class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <div>
                                <h4 class="text-xs font-extrabold text-slate-800">Informasi studi lanjut</h4>
                                <p class="mt-0.5 text-[10px] text-slate-500">Isi jika profil LinkedIn menunjukkan pendidikan setelah lulus.</p>
                            </div>
                            <label class="inline-flex items-center gap-2 text-[11px] font-semibold text-slate-600">
                                <input v-model="linkedInReviewForm.sync_studi_lanjut" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-[#0D542B] focus:ring-[#0D542B]" />
                                Terapkan
                            </label>
                        </div>
                        <div class="grid gap-3 md:grid-cols-3">
                            <input v-model="linkedInReviewForm.pendidikan_tingkat" type="text" placeholder="Jenjang, mis. S2" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-800 outline-none focus:border-[#0D542B] focus:bg-white focus:ring-2 focus:ring-[#0D542B]/10" />
                            <input v-model="linkedInReviewForm.perguruan_tinggi" type="text" placeholder="Perguruan tinggi" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-800 outline-none focus:border-[#0D542B] focus:bg-white focus:ring-2 focus:ring-[#0D542B]/10" />
                            <input v-model="linkedInReviewForm.pendidikan_prodi" type="text" placeholder="Program studi" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-800 outline-none focus:border-[#0D542B] focus:bg-white focus:ring-2 focus:ring-[#0D542B]/10" />
                        </div>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
                        <label class="inline-flex items-center gap-2 font-semibold">
                            <input v-model="linkedInReviewForm.sync_foto" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-[#0D542B] focus:ring-[#0D542B]" />
                            Terapkan foto profil LinkedIn
                        </label>
                        <span class="text-slate-400">•</span>
                        <span>Data dapat dikoreksi langsung sebelum disetujui.</span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-white px-5 py-4 sm:px-6">
                    <span class="text-[11px] text-slate-500">Sumber: hasil sinkronisasi LinkedIn • {{ activeLinkedInReview?.scraped_at || '-' }}</span>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                            @click="showLinkedInReviewModal = false"
                        >
                            Tutup
                        </button>
                        <template v-if="activeLinkedInReview?.status === 'pending'">
                            <button
                                type="button"
                                class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-2 text-xs font-bold text-rose-800 hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="isSubmittingLinkedInReview"
                                @click="submitLinkedInReviewAction(null, 'reject')"
                            >
                                Tolak
                            </button>
                            <button
                                type="button"
                                class="rounded-lg bg-[#0D542B] px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-[#0A4322] disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="isSubmittingLinkedInReview"
                                @click="submitLinkedInReviewAction(null, 'approve')"
                            >
                                Setujui &amp; terapkan
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL RIWAYAT LINKEDIN -->
        <div v-if="showLinkedInHistoryModal" class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 flex items-center justify-center p-4 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl border border-slate-200 relative animate-in fade-in zoom-in-95 duration-150 max-h-[85vh] flex flex-col">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
                    <div class="flex items-center gap-2">
                        <span class="w-8 h-8 rounded-xl bg-blue-100 text-[#0077B5] flex items-center justify-center font-bold">
                            in
                        </span>
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">Riwayat Sinkronisasi LinkedIn</h3>
                            <p class="text-[11px] text-slate-500">{{ activeLinkedInAlumni?.nama }} ({{ activeLinkedInAlumni?.nim }})</p>
                        </div>
                    </div>
                    <button @click="showLinkedInHistoryModal = false" class="text-slate-400 hover:text-slate-600 p-1 text-lg leading-none cursor-pointer">
                        &times;
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto pr-1">
                    <div v-if="isLoadingHistory" class="py-12 text-center text-slate-500 text-xs">
                        <div class="inline-block w-6 h-6 border-2 border-slate-300 border-t-[#0077B5] rounded-full animate-spin mb-2"></div>
                        <p>Memuat riwayat sinkronisasi...</p>
                    </div>

                    <div v-else-if="linkedInHistoryList.length === 0" class="py-12 text-center text-slate-400 text-xs">
                        <p class="font-bold text-slate-600">Belum Ada Riwayat Sinkronisasi</p>
                        <p class="mt-1">Alumni ini belum pernah disinkronkan melalui provider LinkedIn.</p>
                    </div>

                    <div v-else class="space-y-3">
                        <div
                            v-for="item in linkedInHistoryList"
                            :key="item.id"
                            class="p-4 rounded-xl border bg-slate-50/70 border-slate-200 flex flex-col gap-2"
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-mono text-slate-500 font-semibold">{{ item.scraped_at || '-' }}</span>
                                <span
                                    class="text-[10px] uppercase font-extrabold px-2 py-0.5 rounded-full"
                                    :class="{
                                        'bg-emerald-100 text-emerald-800': item.status === 'approved',
                                        'bg-amber-100 text-amber-800': item.status === 'pending',
                                        'bg-rose-100 text-rose-800': item.status === 'rejected',
                                    }"
                                >
                                    {{ item.status }}
                                </span>
                            </div>

                            <div v-if="item.preview" class="text-xs bg-white p-3 rounded-lg border border-slate-200/80 space-y-1">
                                <div class="font-bold text-slate-800">{{ item.preview.posisi || 'Posisi / Jabatan tidak terdeteksi' }}</div>
                                <div class="text-slate-600 font-medium">{{ item.preview.perusahaan || 'Perusahaan tidak terdeteksi' }}</div>
                                <div v-if="item.preview.lokasi" class="text-[11px] text-slate-400">Lokasi: {{ item.preview.lokasi }}</div>
                            </div>

                            <div v-if="item.reviewed_at" class="text-[10px] text-slate-500 flex items-center justify-between pt-1 border-t border-slate-200/60">
                                <span>Ditinjau oleh: <b>{{ item.reviewer_name }}</b></span>
                                <span>Waktu tinjau: {{ item.reviewed_at }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-slate-100 flex justify-end">
                    <button
                        @click="showLinkedInHistoryModal = false"
                        class="px-4 py-2 text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>

    </div>
</template>

<style scoped>
.directory-table th,
.directory-table td {
    border-right: 1px solid rgb(226 232 240);
}

.directory-table th:last-child,
.directory-table td:last-child {
    border-right: 0;
}

</style>

