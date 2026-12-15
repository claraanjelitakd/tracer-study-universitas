<!--
  Halaman: Master Data Wilayah & Upah Minimum Provinsi (UMP)
  File: resources/js/Pages/SuperAdmin/MasterWilayah/Index.vue
  Hak Akses: Super Administrator
-->
<script setup>
// Halaman master wilayah: pilihan provinsi, kabupaten, negara, dan UMP mengikuti data referensi database.
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import Swal from 'sweetalert2';
import Sidebar from '../Components/Sidebar.vue';
import PaginationControls from '@/components/PaginationControls.vue';

// Tahun default mengikuti kalender browser ketika backend belum mengirim daftar UMP.
const currentYear = new Date().getFullYear();

// Mendefinisikan props data wilayah, UMP, statistik, dan filter aktif dari server.
const props = defineProps({
    user: Object,
    active_tab: {
        type: String,
        default: 'provinsi',
    },
    stats: {
        type: Object,
        default: () => ({
            total_provinsi: 0,
            total_kabupaten: 0,
            total_negara: 0,
            total_ump_configured: 0,
            avg_ump: 0,
            min_ump: { besaran: 0, provinsi: '-' },
            max_ump: { besaran: 0, provinsi: '-' },
            selected_year: new Date().getFullYear(),
        }),
    },
    available_years: {
        type: Array,
        default: () => [new Date().getFullYear()],
    },
    all_provinces: {
        type: Array,
        default: () => [],
    },
    all_continents: {
        type: Array,
        default: () => [],
    },
    provinces: {
        type: Array,
        default: () => [],
    },
    kabupatens: {
        type: Object,
        default: () => ({ data: [], links: [] }),
    },
    negaras: {
        type: Object,
        default: () => ({ data: [], links: [] }),
    },
    umps: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

// Mengakses konteks halaman Inertia aktif.
const page = usePage();

// State Navigasi Tab & Filter
const currentTab = ref(props.active_tab || 'provinsi');
// State untuk menyimpan kata kunci pencarian pada tab yang aktif.
const search = ref(props.filters.search || '');
// State untuk menyimpan tahun penetapan UMP yang dipilih.
const selectedYear = ref(props.filters.tahun || currentYear);
// State untuk menyimpan filter kode provinsi pada tab kabupaten.
const selectedProvinsiId = ref(props.filters.kode_provinsi || '');
// State untuk menyimpan filter benua pada tab master negara.
const selectedBenua = ref(props.filters.benua || '');
// State untuk menyimpan jumlah data per halaman pada tabel paginasi.
const perPage = ref(props.filters.per_page || 15);
// State untuk memfilter status penetapan UMP ('all', 'configured', atau 'unconfigured').
const filterStatusUmp = ref('all'); // 'all', 'configured', 'unconfigured'

// Format Rupiah Helper
const formatRupiah = (val) => {
    if (val === null || val === undefined || isNaN(val)) return 'Rp 0';
    return 'Rp ' + Number(val).toLocaleString('id-ID');
};

// ==========================================
// STATE MODAL PROVINSI (MURNI CRUD)
// ==========================================
// Mengontrol tampil atau tersembunyinya modal form provinsi.
const showProvinsiModal = ref(false);
// Menandai mode edit (true) atau tambah baru (false) pada modal provinsi.
const isEditingProvinsi = ref(false);
// State reaktif untuk menampung input data provinsi.
const formProvinsi = ref({
    id: null,
    kode_provinsi: '',
    nama_provinsi: '',
});

// ==========================================
// STATE MODAL KABUPATEN (MURNI CRUD)
// ==========================================
// Mengontrol tampil atau tersembunyinya modal form kabupaten/kota.
const showKabupatenModal = ref(false);
// Menandai mode edit (true) atau tambah baru (false) pada modal kabupaten/kota.
const isEditingKabupaten = ref(false);
// State reaktif untuk menampung input data kabupaten/kota.
const formKabupaten = ref({
    id: null,
    kode_provinsi: '',
    kode_kabupaten: '',
    nama_kabupaten: '',
});

// ==========================================
// STATE MODAL UMP (PER PROVINSI)
// ==========================================
// Mengontrol tampil atau tersembunyinya modal form penetapan UMP.
const showUmpModal = ref(false);
// Menandai mode edit (true) atau tambah baru (false) pada modal UMP.
const isEditingUmp = ref(false);
// State reaktif untuk menampung input ketetapan UMP per provinsi.
const formUmp = ref({
    id: null,
    kode_provinsi: '',
    tahun: currentYear,
    besaran: '',
    catatan: '',
});

// ==========================================
// STATE MODAL SALIN UMP ANTAR TAHUN
// ==========================================
// Mengontrol tampil atau tersembunyinya modal salin UMP antar tahun.
const showCopyYearModal = ref(false);
// State reaktif untuk parameter penyalinan UMP dari tahun sumber ke tahun target.
const formCopyYear = ref({
    source_year: currentYear,
    target_year: currentYear + 1,
    percentage_increase: 0,
});

// Loading state
const isSubmitting = ref(false);

// Filter Handler
let searchDebounce = null;
// Menjalankan pencarian dengan jeda debounce pada tab kabupaten dan negara.
const handleSearch = () => {
    // Pada tab provinsi dan UMP, penyaringan berjalan 100% instan di browser
    if (currentTab.value === 'provinsi' || currentTab.value === 'ump') {
        return;
    }
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        applyFilters();
    }, 350);
};

// Berpindah tab wilayah, menyinkronkan query URL, dan memuat data negara bila belum ada.
const switchTab = (tab) => {
    currentTab.value = tab;
    search.value = '';

    // Perbarui URL secara mulus di browser tanpa memblokir atau me-reload halaman
    try {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab);
        url.searchParams.delete('search');
        window.history.replaceState({}, '', url);
    } catch (e) {}

    // Jika beralih ke tab negara dan datanya belum ada, ambil parsial
    if (tab === 'negara' && (!props.negaras?.data || props.negaras.data.length === 0)) {
        router.get('/superadmin/master-wilayah', { tab: 'negara' }, {
            only: ['negaras', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }
};

// Mengirim filter aktif ke server dengan partial reload agar hanya data relevan yang dimuat.
const applyFilters = () => {
    // Tentukan partial reload prop yang relevan agar server tidak mengirim ulang data yang tidak berubah
    const onlyProps = ['filters'];
    if (currentTab.value === 'kabupaten') onlyProps.push('kabupatens');
    if (currentTab.value === 'negara') onlyProps.push('negaras');
    if (currentTab.value === 'ump') onlyProps.push('umps', 'stats');
    if (currentTab.value === 'provinsi') onlyProps.push('provinces');

    router.get('/superadmin/master-wilayah', {
        tab: currentTab.value,
        search: (currentTab.value === 'kabupaten' || currentTab.value === 'negara') ? (search.value || undefined) : undefined,
        tahun: selectedYear.value != currentYear ? selectedYear.value : undefined,
        kode_provinsi: currentTab.value === 'kabupaten' && selectedProvinsiId.value ? selectedProvinsiId.value : undefined,
        benua: currentTab.value === 'negara' && selectedBenua.value ? selectedBenua.value : undefined,
        per_page: (currentTab.value === 'kabupaten' || currentTab.value === 'negara') && perPage.value != 15 ? perPage.value : undefined,
    }, {
        only: onlyProps,
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

// Mengembalikan seluruh filter pencarian ke kondisi awal pada tab aktif.
const resetFilters = () => {
    search.value = '';
    selectedProvinsiId.value = '';
    selectedBenua.value = '';
    selectedYear.value = currentYear;
    perPage.value = 15;
    filterStatusUmp.value = 'all';
    router.get('/superadmin/master-wilayah', { tab: currentTab.value }, { preserveState: true });
};

// Filtered Provinsi pada sisi klien (instan tanpa delay network)
const filteredProvinces = computed(() => {
    if (!props.provinces || !Array.isArray(props.provinces)) return [];
    const q = search.value.trim().toLowerCase();
    if (!q) return props.provinces;
    return props.provinces.filter(p =>
        (p.nama_provinsi || '').toLowerCase().includes(q) ||
        String(p.kode_provinsi || '').toLowerCase().includes(q)
    );
});

// Filtered UMP pada sisi klien berdasarkan status_ump dan pencarian (instan tanpa delay network)
const filteredUmps = computed(() => {
    if (!props.umps || !Array.isArray(props.umps)) return [];
    let list = props.umps;
    if (filterStatusUmp.value === 'configured') {
        list = list.filter(item => item.has_ump);
    } else if (filterStatusUmp.value === 'unconfigured') {
        list = list.filter(item => !item.has_ump);
    }
    const q = search.value.trim().toLowerCase();
    if (q) {
        list = list.filter(u =>
            (u.nama_provinsi || '').toLowerCase().includes(q) ||
            String(u.kode_provinsi || '').toLowerCase().includes(q) ||
            (u.catatan || '').toLowerCase().includes(q)
        );
    }
    return list;
});

// Menghitung jumlah provinsi yang sudah memiliki ketetapan UMP pada tahun terpilih.
const totalUmpConfiguredCount = computed(() => {
    if (!props.umps || !Array.isArray(props.umps)) return 0;
    return props.umps.filter(item => item.has_ump).length;
});

// Menghitung jumlah provinsi yang belum memiliki ketetapan UMP pada tahun terpilih.
const totalUmpUnconfiguredCount = computed(() => {
    if (!props.umps || !Array.isArray(props.umps)) return 0;
    return props.umps.filter(item => !item.has_ump).length;
});

// ==========================================
// ACTIONS PROVINSI (CRUD ONLY)
// ==========================================
// Mereset form dan membuka modal untuk menambah provinsi baru.
const openCreateProvinsi = () => {
    isEditingProvinsi.value = false;
    formProvinsi.value = {
        kode_provinsi: '',
        nama_provinsi: '',
    };
    showProvinsiModal.value = true;
};

// Mengisi form dengan data provinsi terpilih lalu membuka modal sunting.
const openEditProvinsi = (prov) => {
    isEditingProvinsi.value = true;
    formProvinsi.value = {
        kode_provinsi_lama: prov.kode_provinsi,
        kode_provinsi: prov.kode_provinsi,
        nama_provinsi: prov.nama_provinsi,
    };
    showProvinsiModal.value = true;
};

// Memvalidasi dan menyimpan data provinsi baru atau pembaruan ke server.
const submitProvinsi = () => {
    if (!formProvinsi.value.kode_provinsi || !formProvinsi.value.nama_provinsi) {
        Swal.fire({
            icon: 'warning',
            title: 'Form Belum Lengkap',
            text: 'Kode Provinsi dan Nama Provinsi wajib diisi.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    isSubmitting.value = true;
    if (isEditingProvinsi.value) {
        router.put(`/superadmin/master-wilayah/provinsi/${formProvinsi.value.kode_provinsi_lama}`, {
            kode_provinsi: formProvinsi.value.kode_provinsi,
            nama_provinsi: formProvinsi.value.nama_provinsi,
        }, {
            onSuccess: () => {
                showProvinsiModal.value = false;
                isSubmitting.value = false;
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: 'Data provinsi berhasil diperbarui.',
                    timer: 1800,
                    showConfirmButton: false,
                });
            },
            onError: (err) => {
                isSubmitting.value = false;
                const msg = Object.values(err)[0] || 'Gagal memperbarui data provinsi.';
                Swal.fire({ icon: 'error', title: 'Terjadi Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
            },
        });
    } else {
        router.post('/superadmin/master-wilayah/provinsi', {
            kode_provinsi: formProvinsi.value.kode_provinsi,
            nama_provinsi: formProvinsi.value.nama_provinsi,
        }, {
            onSuccess: () => {
                showProvinsiModal.value = false;
                isSubmitting.value = false;
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: 'Provinsi baru berhasil ditambahkan.',
                    timer: 1800,
                    showConfirmButton: false,
                });
            },
            onError: (err) => {
                isSubmitting.value = false;
                const msg = Object.values(err)[0] || 'Gagal menambahkan provinsi baru.';
                Swal.fire({ icon: 'error', title: 'Terjadi Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
            },
        });
    }
};

// Menampilkan konfirmasi lalu menghapus data provinsi yang dipilih.
const confirmDeleteProvinsi = (prov) => {
    Swal.fire({
        title: 'Hapus Provinsi?',
        html: `Apakah Anda yakin ingin menghapus data provinsi <b>${prov.nama_provinsi}</b> (Kode: <code>${prov.kode_provinsi}</code>)?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#DC2626',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(`/superadmin/master-wilayah/provinsi/${prov.kode_provinsi}`, {
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Terhapus',
                        text: 'Provinsi berhasil dihapus dari sistem.',
                        timer: 1800,
                        showConfirmButton: false,
                    });
                },
                onError: (err) => {
                    const msg = err.error || Object.values(err)[0] || 'Gagal menghapus provinsi.';
                    Swal.fire({ icon: 'error', title: 'Tidak Dapat Dihapus', text: msg, confirmButtonColor: '#0D542B' });
                },
            });
        }
    });
};

// ==========================================
// ACTIONS KABUPATEN (CRUD ONLY)
// ==========================================
// Mereset form dan membuka modal untuk menambah kabupaten/kota baru.
const openCreateKabupaten = () => {
    isEditingKabupaten.value = false;
    formKabupaten.value = {
        kode_provinsi_lama: null,
        kode_provinsi: selectedProvinsiId.value || (props.all_provinces[0]?.kode_provinsi || ''),
        kode_kabupaten: '',
        nama_kabupaten: '',
    };
    showKabupatenModal.value = true;
};

// Mengisi form dengan data kabupaten/kota terpilih lalu membuka modal sunting.
const openEditKabupaten = (kab) => {
    isEditingKabupaten.value = true;
    formKabupaten.value = {
        kode_kabupaten_lama: kab.kode_kabupaten,
        kode_provinsi: kab.kode_provinsi,
        kode_kabupaten: kab.kode_kabupaten,
        nama_kabupaten: kab.nama_kabupaten,
    };
    showKabupatenModal.value = true;
};

// Memvalidasi dan menyimpan data kabupaten/kota baru atau perubahan ke server.
const submitKabupaten = () => {
    if (!formKabupaten.value.kode_provinsi || !formKabupaten.value.kode_kabupaten || !formKabupaten.value.nama_kabupaten) {
        Swal.fire({
            icon: 'warning',
            title: 'Form Belum Lengkap',
            text: 'Provinsi Induk, Kode Kabupaten, dan Nama Kabupaten wajib diisi.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    isSubmitting.value = true;
    if (isEditingKabupaten.value) {
        router.put(`/superadmin/master-wilayah/kabupaten/${formKabupaten.value.kode_kabupaten_lama}`, formKabupaten.value, {
            onSuccess: () => {
                showKabupatenModal.value = false;
                isSubmitting.value = false;
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: 'Data kabupaten/kota berhasil diperbarui.',
                    timer: 1800,
                    showConfirmButton: false,
                });
            },
            onError: (err) => {
                isSubmitting.value = false;
                const msg = Object.values(err)[0] || 'Gagal memperbarui kabupaten/kota.';
                Swal.fire({ icon: 'error', title: 'Terjadi Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
            },
        });
    } else {
        router.post('/superadmin/master-wilayah/kabupaten', formKabupaten.value, {
            onSuccess: () => {
                showKabupatenModal.value = false;
                isSubmitting.value = false;
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: 'Kabupaten/Kota baru berhasil ditambahkan.',
                    timer: 1800,
                    showConfirmButton: false,
                });
            },
            onError: (err) => {
                isSubmitting.value = false;
                const msg = Object.values(err)[0] || 'Gagal menambahkan kabupaten/kota.';
                Swal.fire({ icon: 'error', title: 'Terjadi Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
            },
        });
    }
};

// Menampilkan dialog konfirmasi sebelum menghapus data kabupaten/kota.
const confirmDeleteKabupaten = (kab) => {
    Swal.fire({
        title: 'Hapus Kabupaten/Kota?',
        html: `Apakah Anda yakin ingin menghapus data <b>${kab.nama_kabupaten}</b> (Kode: <code>${kab.kode_kabupaten}</code>)?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#DC2626',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(`/superadmin/master-wilayah/kabupaten/${kab.kode_kabupaten}`, {
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Terhapus',
                        text: 'Kabupaten/Kota berhasil dihapus.',
                        timer: 1800,
                        showConfirmButton: false,
                    });
                },
                onError: (err) => {
                    const msg = err.error || Object.values(err)[0] || 'Gagal menghapus kabupaten/kota.';
                    Swal.fire({ icon: 'error', title: 'Tidak Dapat Dihapus', text: msg, confirmButtonColor: '#0D542B' });
                },
            });
        }
    });
};

// ==========================================
// ACTIONS UMP (DITETAPKAN PER PROVINSI)
// ==========================================
// Mereset form dan membuka modal untuk menetapkan UMP baru.
const openCreateUmp = () => {
    isEditingUmp.value = false;
    formUmp.value = {
        id: null,
        kode_provinsi: props.all_provinces[0]?.kode_provinsi || '',
        tahun: selectedYear.value,
        besaran: '',
        catatan: '',
    };
    showUmpModal.value = true;
};

// Mengisi form dengan data UMP provinsi terpilih lalu membuka modal pengaturan.
const openConfigureUmp = (item) => {
    isEditingUmp.value = true;
    formUmp.value = {
        id: item.id || null,
        kode_provinsi: item.kode_provinsi,
        tahun: item.tahun || selectedYear.value,
        besaran: item.besaran || '',
        catatan: item.catatan || '',
    };
    showUmpModal.value = true;
};

// Memvalidasi lalu menyimpan ketetapan UMP provinsi ke server.
const submitUmp = () => {
    if (!formUmp.value.kode_provinsi || !formUmp.value.besaran || !formUmp.value.tahun) {
        Swal.fire({
            icon: 'warning',
            title: 'Form Belum Lengkap',
            text: 'Provinsi, Tahun, dan Besaran UMP wajib diisi.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    isSubmitting.value = true;
    router.post('/superadmin/master-wilayah/ump', {
        kode_provinsi: formUmp.value.kode_provinsi,
        tahun: formUmp.value.tahun,
        besaran: formUmp.value.besaran,
        catatan: formUmp.value.catatan,
    }, {
        onSuccess: () => {
            showUmpModal.value = false;
            isSubmitting.value = false;
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Disimpan',
                text: 'Ketetapan UMP berhasil disimpan ke sistem.',
                timer: 1800,
                showConfirmButton: false,
            });
        },
        onError: (err) => {
            isSubmitting.value = false;
            const msg = Object.values(err)[0] || 'Gagal menyimpan ketetapan UMP.';
            Swal.fire({ icon: 'error', title: 'Terjadi Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
        },
    });
};

// Menampilkan konfirmasi sebelum menghapus ketetapan UMP provinsi.
const confirmDeleteUmp = (umpItem) => {
    if (!umpItem.id) return;
    Swal.fire({
        title: 'Hapus Ketetapan UMP?',
        html: `Apakah Anda yakin ingin menghapus ketetapan UMP <b>${umpItem.nama_provinsi}</b> tahun <b>${umpItem.tahun}</b>?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#DC2626',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(`/superadmin/master-wilayah/ump/${umpItem.id}`, {
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Terhapus',
                        text: 'Ketetapan UMP berhasil dihapus.',
                        timer: 1800,
                        showConfirmButton: false,
                    });
                },
                onError: (err) => {
                    const msg = Object.values(err)[0] || 'Gagal menghapus ketetapan UMP.';
                    Swal.fire({ icon: 'error', title: 'Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
                },
            });
        }
    });
};

// Reset / Hapus Seluruh Ketetapan UMP pada Tahun Terpilih (Membatalkan Salin UMP)
const confirmResetYearUmp = () => {
    const configuredCount = props.stats.total_ump_configured || 0;
    Swal.fire({
        title: `Hapus Seluruh UMP Tahun ${selectedYear.value}?`,
        html: `Apakah Anda yakin ingin menghapus <b>semua ketetapan UMP (${configuredCount} provinsi)</b> untuk tahun <b>${selectedYear.value}</b>?<br><br><span class="text-xs text-slate-500">Tindakan ini akan mengosongkan seluruh penetapan UMP pada tahun ${selectedYear.value}. Anda dapat menyalin atau mengaturnya kembali kapan saja.</span>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#DC2626',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Hapus Semua',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(`/superadmin/master-wilayah/ump/reset-year/${selectedYear.value}`, {
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil Dihapus',
                        text: `Seluruh ketetapan UMP tahun ${selectedYear.value} berhasil dihapus.`,
                        timer: 2000,
                        showConfirmButton: false,
                    });
                },
                onError: (err) => {
                    const msg = Object.values(err)[0] || 'Gagal mereset UMP tahun ini.';
                    Swal.fire({ icon: 'error', title: 'Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
                },
            });
        }
    });
};

// Salin Antar Tahun
const openCopyYearModal = () => {
    formCopyYear.value = {
        source_year: selectedYear.value,
        target_year: Number(selectedYear.value) + 1,
        percentage_increase: 0,
    };
    showCopyYearModal.value = true;
};

// Memvalidasi tahun sumber-target lalu menyalin ketetapan UMP antar tahun di server.
const submitCopyYear = () => {
    if (formCopyYear.value.source_year === formCopyYear.value.target_year) {
        Swal.fire({
            icon: 'warning',
            title: 'Tahun Sama',
            text: 'Tahun target harus berbeda dengan tahun sumber.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    isSubmitting.value = true;
    router.post('/superadmin/master-wilayah/ump/copy-year', formCopyYear.value, {
        onSuccess: () => {
            showCopyYearModal.value = false;
            isSubmitting.value = false;
            selectedYear.value = formCopyYear.value.target_year;
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Disalin',
                text: `Ketetapan UMP tahun ${formCopyYear.value.target_year} berhasil digenerate.`,
                timer: 2000,
                showConfirmButton: false,
            });
        },
        onError: (err) => {
            isSubmitting.value = false;
            const msg = Object.values(err)[0] || 'Gagal menyalin data UMP.';
            Swal.fire({ icon: 'error', title: 'Terjadi Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
        },
    });
};

// ==========================================
// STATE MODAL MASTER NEGARA (MURNI CRUD)
// ==========================================
// Menyimpan status visibilitas modal form negara
const showNegaraModal = ref(false);

// Menandai apakah sedang mode sunting (true) atau tambah baru (false)
const isEditingNegara = ref(false);

// Objek form reaktif untuk data master negara
const formNegara = ref({
    kode_negara: '',
    kode_iso3: '',
    nama_negara: '',
    nama_resmi: '',
    benua: '',
    ibu_kota: '',
});

// Membuka modal untuk menambah negara baru
const openCreateNegara = () => {
    isEditingNegara.value = false;
    formNegara.value = {
        kode_negara: '',
        kode_iso3: '',
        nama_negara: '',
        nama_resmi: '',
        benua: '',
        ibu_kota: '',
    };
    showNegaraModal.value = true;
};

// Membuka modal untuk mengedit negara yang dipilih
const openEditNegara = (item) => {
    isEditingNegara.value = true;
    formNegara.value = {
        kode_negara: item.kode_negara,
        kode_iso3: item.kode_iso3 || '',
        nama_negara: item.nama_negara,
        nama_resmi: item.nama_resmi || '',
        benua: item.benua || '',
        ibu_kota: item.ibu_kota || '',
    };
    showNegaraModal.value = true;
};

// Menyimpan data negara baru atau pembaruan negara
const submitNegara = () => {
    if (!formNegara.value.kode_negara || !formNegara.value.nama_negara) {
        Swal.fire({
            icon: 'warning',
            title: 'Form Belum Lengkap',
            text: 'Kode ISO-2 dan Nama Negara wajib diisi.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    isSubmitting.value = true;
    const payload = {
        kode_negara: formNegara.value.kode_negara.toUpperCase(),
        kode_iso3: formNegara.value.kode_iso3 ? formNegara.value.kode_iso3.toUpperCase() : null,
        nama_negara: formNegara.value.nama_negara,
        nama_resmi: formNegara.value.nama_resmi || null,
        benua: formNegara.value.benua || null,
        ibu_kota: formNegara.value.ibu_kota || null,
    };

    if (isEditingNegara.value) {
        router.put(`/superadmin/master-wilayah/negara/${formNegara.value.kode_negara}`, payload, {
            onSuccess: () => {
                showNegaraModal.value = false;
                isSubmitting.value = false;
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil Diperbarui',
                    text: 'Data negara berhasil diperbarui.',
                    timer: 1600,
                    showConfirmButton: false,
                });
            },
            onError: (err) => {
                isSubmitting.value = false;
                const msg = Object.values(err)[0] || 'Gagal memperbarui data negara.';
                Swal.fire({ icon: 'error', title: 'Terjadi Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
            },
        });
    } else {
        router.post('/superadmin/master-wilayah/negara', payload, {
            onSuccess: () => {
                showNegaraModal.value = false;
                isSubmitting.value = false;
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil Ditambahkan',
                    text: 'Negara baru berhasil ditambahkan ke master referensi.',
                    timer: 1600,
                    showConfirmButton: false,
                });
            },
            onError: (err) => {
                isSubmitting.value = false;
                const msg = Object.values(err)[0] || 'Gagal menambahkan negara baru.';
                Swal.fire({ icon: 'error', title: 'Terjadi Kesalahan', text: msg, confirmButtonColor: '#0D542B' });
            },
        });
    }
};

// Menampilkan dialog konfirmasi penghapusan data negara
const confirmDeleteNegara = (item) => {
    Swal.fire({
        title: 'Hapus Master Negara?',
        html: `Apakah Anda yakin ingin menghapus data negara <b>${item.nama_negara}</b> (${item.kode_negara})?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#DC2626',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(`/superadmin/master-wilayah/negara/${item.kode_negara}`, {
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Terhapus',
                        text: 'Negara berhasil dihapus dari master data.',
                        timer: 1600,
                        showConfirmButton: false,
                    });
                },
                onError: (err) => {
                    const msg = Object.values(err)[0] || 'Gagal menghapus negara.';
                    Swal.fire({ icon: 'error', title: 'Penghapusan Gagal', text: msg, confirmButtonColor: '#0D542B' });
                },
            });
        }
    });
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 flex flex-col font-sans text-slate-800 min-w-[1280px]">
        <Head title="Master Wilayah & UMP - Super Admin" />

        <!-- SIDEBAR TERPADU SUPERADMIN -->
        <Sidebar :user="user" />

        <!-- KONTEN UTAMA HALAMAN -->
        <div class="flex-1 lg:pl-72 flex flex-col min-w-0 min-h-screen">
            <!-- Header Solid UKDW Green Konsisten -->
            <div class="admin-page-header bg-[#0D542B] text-white pt-8 pb-16 px-4 sm:px-6 lg:px-8 border-b border-emerald-900/40">
                <div class="w-full flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-xs text-white/70 font-medium mb-1.5">
                            <Link href="/superadmin/dashboard" class="hover:text-white transition-colors">Dashboard</Link>
                            <span>/</span>
                            <span class="text-white font-semibold">Master Wilayah &amp; UMP</span>
                        </div>
                        <h1 class="text-2xl font-bold tracking-tight text-white">
                            Master Wilayah &amp; Standar UMP
                        </h1>
                        <p class="text-xs text-emerald-100/90 mt-1 max-w-2xl leading-relaxed">
                            Pengelolaan hierarki wilayah nasional dan regulasi Upah Minimum Provinsi (UMP) per tahun kelulusan tracer study.
                        </p>
                    </div>

                    <!-- TOMBOL AKSI CEPAT DI HEADER -->
                    <div class="flex items-center gap-2 flex-wrap">
                        <button
                            v-if="currentTab === 'provinsi'"
                            type="button"
                            @click="openCreateProvinsi"
                            class="px-4 py-2 bg-white text-[#0D542B] hover:bg-emerald-50 font-bold text-xs rounded-lg transition-colors flex items-center gap-2 cursor-pointer shadow-sm"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Tambah Provinsi</span>
                        </button>

                        <button
                            v-if="currentTab === 'kabupaten'"
                            type="button"
                            @click="openCreateKabupaten"
                            class="px-4 py-2 bg-white text-[#0D542B] hover:bg-emerald-50 font-bold text-xs rounded-lg transition-colors flex items-center gap-2 cursor-pointer shadow-sm"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Tambah Kabupaten/Kota</span>
                        </button>

                        <button
                            v-if="currentTab === 'negara'"
                            type="button"
                            @click="openCreateNegara"
                            class="px-4 py-2 bg-white text-[#0D542B] hover:bg-emerald-50 font-bold text-xs rounded-lg transition-colors flex items-center gap-2 cursor-pointer shadow-sm"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Tambah Negara</span>
                        </button>

                        <template v-if="currentTab === 'ump'">
                            <button
                                type="button"
                                @click="openCreateUmp"
                                class="px-4 py-2 bg-white text-[#0D542B] hover:bg-emerald-50 font-bold text-xs rounded-lg transition-colors flex items-center gap-2 cursor-pointer shadow-sm"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                </svg>
                                <span>Atur UMP Provinsi</span>
                            </button>

                            <button
                                type="button"
                                @click="openCopyYearModal"
                                class="px-3.5 py-2 bg-white/10 hover:bg-white/20 text-white border border-white/20 rounded-lg text-xs font-semibold shadow-xs transition-colors cursor-pointer flex items-center gap-1.5"
                                title="Salin ketetapan UMP dari satu tahun ke tahun lainnya"
                            >
                                <svg class="w-4 h-4 text-emerald-100" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2" />
                                </svg>
                                <span>Salin UMP Tahun</span>
                            </button>

                            <button
                                v-if="stats.total_ump_configured > 0"
                                type="button"
                                @click="confirmResetYearUmp"
                                class="px-3.5 py-2 bg-red-600/80 hover:bg-red-600 text-white border border-red-500/40 rounded-lg text-xs font-semibold shadow-xs transition-colors cursor-pointer flex items-center gap-1.5"
                                :title="`Kosongkan seluruh penetapan UMP tahun ${selectedYear}`"
                            >
                                <svg class="w-4 h-4 text-red-100" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                                <span>Reset UMP {{ selectedYear }}</span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <!-- ISI KONTEN UTAMA -->
            <main class="admin-page-main w-full -mt-10 px-4 sm:px-6 lg:px-8 space-y-6 pb-12">
                <!-- KARTU STATISTIK RINGKASAN: Formal, Flat, 2-Tone -->
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5 sm:gap-4">
                    <!-- Kartu 1: Total Provinsi -->
                    <div class="flex flex-col justify-between bg-white rounded-xl p-4.5 border border-slate-200 shadow-2xs">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Master Provinsi</p>
                        <p class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-1.5">{{ stats.total_provinsi }}</p>
                        <p class="text-xs text-slate-500 mt-1">Wilayah Tingkat I</p>
                    </div>

                    <!-- Kartu 2: Total Kabupaten/Kota -->
                    <div class="flex flex-col justify-between bg-white rounded-xl p-4.5 border border-slate-200 shadow-2xs">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Master Kabupaten / Kota</p>
                        <p class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-1.5">{{ stats.total_kabupaten }}</p>
                        <p class="text-xs text-slate-500 mt-1">Wilayah Tingkat II</p>
                    </div>

                    <!-- Kartu 3: Total Master Negara -->
                    <div class="flex flex-col justify-between bg-white rounded-xl p-4.5 border border-slate-200 shadow-2xs">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Master Negara</p>
                        <p class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-1.5">{{ stats.total_negara || 0 }}</p>
                        <p class="text-xs text-slate-500 mt-1">Referensi Global ISO</p>
                    </div>

                    <!-- Kartu 4: Regulasi UMP Tahun Ini -->
                    <div class="flex flex-col justify-between bg-white rounded-xl p-4.5 border border-slate-200 shadow-2xs">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Ketetapan UMP {{ selectedYear }}</p>
                        <p class="text-2xl sm:text-3xl font-extrabold text-[#0D542B] tracking-tight mt-1.5">{{ stats.total_ump_configured }} / {{ stats.total_provinsi }}</p>
                        <p class="text-xs text-slate-500 mt-1">{{ stats.total_ump_configured === stats.total_provinsi ? 'Seluruh provinsi terdata' : `${stats.total_provinsi - stats.total_ump_configured} provinsi belum diatur` }}</p>
                    </div>

                    <!-- Kartu 5: Rentang UMP Nasional -->
                    <div class="flex flex-col justify-between bg-white rounded-xl p-4.5 border border-slate-200 shadow-2xs">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Rata-rata UMP Nasional</p>
                        <p class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight mt-1.5 whitespace-nowrap">{{ formatRupiah(Math.round(Number(stats.avg_ump || 0))) }}</p>
                        <p class="text-[11px] text-slate-500 mt-1 leading-relaxed"><span class="whitespace-nowrap">Min: {{ formatRupiah(stats.min_ump.besaran) }}</span> &bull; <span class="whitespace-nowrap">Max: {{ formatRupiah(stats.max_ump.besaran) }}</span></p>
                    </div>
                </div>

                <!-- TABS NAVIGASI RESMI: 2-tone clean styling -->
                <div class="bg-white p-2 rounded-xl border border-gray-300 shadow-2xs flex items-center gap-2 overflow-x-auto">
                    <button
                        type="button"
                        @click="switchTab('provinsi')"
                        class="px-4 py-2 text-xs font-bold rounded-lg transition-colors flex items-center gap-2 cursor-pointer whitespace-nowrap"
                        :class="currentTab === 'provinsi' ? 'bg-[#0D542B] text-white shadow-xs' : 'text-gray-600 hover:bg-gray-100'"
                    >
                        <span>Master Provinsi</span>
                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold" :class="currentTab === 'provinsi' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'">{{ stats.total_provinsi }}</span>
                    </button>

                    <button
                        type="button"
                        @click="switchTab('kabupaten')"
                        class="px-4 py-2 text-xs font-bold rounded-lg transition-colors flex items-center gap-2 cursor-pointer whitespace-nowrap"
                        :class="currentTab === 'kabupaten' ? 'bg-[#0D542B] text-white shadow-xs' : 'text-gray-600 hover:bg-gray-100'"
                    >
                        <span>Master Kabupaten / Kota</span>
                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold" :class="currentTab === 'kabupaten' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'">{{ stats.total_kabupaten }}</span>
                    </button>

                    <button
                        type="button"
                        @click="switchTab('negara')"
                        class="px-4 py-2 text-xs font-bold rounded-lg transition-colors flex items-center gap-2 cursor-pointer whitespace-nowrap"
                        :class="currentTab === 'negara' ? 'bg-[#0D542B] text-white shadow-xs' : 'text-gray-600 hover:bg-gray-100'"
                    >
                        <span>Master Negara</span>
                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold" :class="currentTab === 'negara' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'">{{ stats.total_negara || 0 }}</span>
                    </button>

                    <button
                        type="button"
                        @click="switchTab('ump')"
                        class="px-4 py-2 text-xs font-bold rounded-lg transition-colors flex items-center gap-2 cursor-pointer whitespace-nowrap"
                        :class="currentTab === 'ump' ? 'bg-[#0D542B] text-white shadow-xs' : 'text-gray-600 hover:bg-gray-100'"
                    >
                        <span>Upah Minimum Provinsi (UMP)</span>
                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold" :class="currentTab === 'ump' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'">Tahun {{ selectedYear }}</span>
                    </button>
                </div>

                <!-- BILAH FILTER & PENCARIAN -->
                <div class="bg-white p-3.5 rounded-xl border border-gray-300 flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs shadow-2xs">
                    <div class="flex items-center gap-3 flex-wrap">
                        <!-- Filter Provinsi Induk (Khusus Tab Kabupaten) -->
                        <div v-if="currentTab === 'kabupaten'" class="flex items-center gap-1.5">
                            <span class="font-bold text-gray-700">Provinsi Induk:</span>
                            <select
                                v-model="selectedProvinsiId"
                                @change="applyFilters"
                                class="px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-medium cursor-pointer"
                            >
                                <option value="">Semua Provinsi</option>
                                <option v-for="p in all_provinces" :key="p.kode_provinsi" :value="p.kode_provinsi">
                                    [{{ p.kode_provinsi }}] {{ p.nama_provinsi }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Benua (Khusus Tab Negara) -->
                        <div v-if="currentTab === 'negara'" class="flex items-center gap-1.5">
                            <span class="font-bold text-gray-700">Wilayah Benua:</span>
                            <select
                                v-model="selectedBenua"
                                @change="applyFilters"
                                class="px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-medium cursor-pointer"
                            >
                                <option value="">Semua Benua</option>
                                <option v-for="b in all_continents" :key="b" :value="b">
                                    {{ b }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Tahun UMP (Khusus Tab UMP) -->
                        <div v-if="currentTab === 'ump'" class="flex items-center gap-1.5">
                            <span class="font-bold text-gray-700">Tahun Ketetapan:</span>
                            <select
                                v-model="selectedYear"
                                @change="applyFilters"
                                class="px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-semibold cursor-pointer"
                            >
                                <option v-for="yr in available_years" :key="yr" :value="yr">
                                    Tahun {{ yr }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Status UMP (Khusus Tab UMP) -->
                        <div v-if="currentTab === 'ump'" class="flex items-center gap-1.5">
                            <span class="font-bold text-gray-700">Filter Data:</span>
                            <select
                                v-model="filterStatusUmp"
                                class="px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-medium cursor-pointer"
                            >
                                <option value="all">Semua Provinsi ({{ props.umps.length }})</option>
                                <option value="configured">Sudah Diatur ({{ totalUmpConfiguredCount }})</option>
                                <option value="unconfigured">Belum Diatur ({{ totalUmpUnconfiguredCount }})</option>
                            </select>
                        </div>

                        <!-- Per Page Dropdown (Khusus Tab Kabupaten & Negara) -->
                        <div v-if="currentTab === 'kabupaten' || currentTab === 'negara'" class="flex items-center gap-1.5">
                            <span class="text-gray-500 font-medium">Tampilkan:</span>
                            <select
                                v-model="perPage"
                                @change="applyFilters"
                                class="px-2 py-1.5 border border-gray-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-medium cursor-pointer"
                            >
                                <option :value="15">15 data</option>
                                <option :value="25">25 data</option>
                                <option :value="50">50 data</option>
                                <option :value="100">100 data</option>
                            </select>
                        </div>
                    </div>

                    <!-- Kotak Pencarian -->
                    <div class="relative w-full md:w-80">
                        <span class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-gray-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </span>
                        <input
                            type="text"
                            v-model="search"
                            @input="handleSearch"
                            :placeholder="currentTab === 'provinsi' ? 'Cari nama / kode provinsi...' : (currentTab === 'kabupaten' ? 'Cari nama / kode kabupaten...' : (currentTab === 'negara' ? 'Cari nama negara / kode ISO / ibu kota...' : 'Cari nama / kode provinsi UMP...'))"
                            class="w-full pl-8 pr-3 py-1.5 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-1 focus:ring-emerald-700 bg-white text-gray-900 placeholder-gray-400"
                        />
                    </div>
                </div>

                <!-- Info Jumlah Data & Tombol Reset -->
                <div class="flex items-center justify-between text-xs text-gray-500 px-1">
                    <span v-if="currentTab === 'provinsi'">
                        Menampilkan <strong class="text-gray-900">{{ provinces.length }}</strong> provinsi terdaftar
                    </span>
                    <span v-else-if="currentTab === 'kabupaten'">
                        Menampilkan <strong class="text-gray-900">{{ kabupatens.data?.length || 0 }}</strong> dari total <strong class="text-gray-900">{{ kabupatens.total || 0 }}</strong> kabupaten/kota
                    </span>
                    <span v-else-if="currentTab === 'negara'">
                        Menampilkan <strong class="text-gray-900">{{ negaras.data?.length || 0 }}</strong> dari total <strong class="text-gray-900">{{ negaras.total || 0 }}</strong> negara terdaftar
                    </span>
                    <span v-else>
                        Menampilkan <strong class="text-gray-900">{{ filteredUmps.length }}</strong> provinsi ketetapan UMP Tahun {{ selectedYear }}
                    </span>

                    <button
                        v-if="search || selectedProvinsiId || selectedBenua || (currentTab === 'ump' && filterStatusUmp !== 'all')"
                        @click="resetFilters"
                        class="text-[#0D542B] font-semibold hover:underline cursor-pointer"
                    >
                        Reset Filter
                    </button>
                </div>

                <!-- ======================================================== -->
                <!-- TABEL 1: MASTER PROVINSI                                -->
                <!-- ======================================================== -->
                <div v-if="currentTab === 'provinsi'" class="bg-white rounded-xl border border-gray-300 overflow-x-auto shadow-2xs">
                    <table class="w-full min-w-full text-left border-collapse border border-gray-300 text-xs bg-white">
                        <thead>
                            <tr class="bg-gray-100 text-gray-800 font-semibold border-b border-gray-300 text-[11px] whitespace-nowrap">
                                <th class="border border-gray-300 px-2.5 py-2 text-center w-12 whitespace-nowrap">No</th>
                                <th class="border border-gray-300 px-3 py-2 w-36 whitespace-nowrap">Kode Provinsi</th>
                                <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Nama Provinsi</th>
                                <th class="border border-gray-300 px-3 py-2 text-center w-44 whitespace-nowrap">Jumlah Kab/Kota</th>
                                <th class="border border-gray-300 px-2.5 py-2 text-center w-24 whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="filteredProvinces.length === 0">
                                <td colspan="5" class="border border-gray-300 p-8 text-center text-gray-400 italic">
                                    Tidak ada data provinsi yang cocok dengan pencarian.
                                </td>
                            </tr>
                            <tr
                                v-for="(prov, idx) in filteredProvinces"
                                :key="prov.kode_provinsi"
                                class="hover:bg-gray-50/80 transition-colors"
                            >
                                <td class="border border-gray-300 px-2.5 py-2 text-center text-gray-600 font-medium">
                                    {{ idx + 1 }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2 font-mono font-bold text-gray-900">
                                    {{ prov.kode_provinsi }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2 font-bold text-gray-900">
                                    {{ prov.nama_provinsi }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2 text-center">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-gray-100 text-gray-700 border border-gray-200">
                                        {{ prov.total_kabupaten }} Daerah
                                    </span>
                                </td>
                                <td class="border border-gray-300 px-2.5 py-2 text-center">
                                    <div class="flex items-center justify-center gap-1">
                                        <!-- Sunting (Pencil) -->
                                        <button
                                            type="button"
                                            @click="openEditProvinsi(prov)"
                                            class="p-1.5 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                                            title="Edit Provinsi"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                        </button>

                                        <!-- Hapus (Trash) -->
                                        <button
                                            type="button"
                                            @click="confirmDeleteProvinsi(prov)"
                                            class="p-1.5 text-gray-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                                            title="Hapus Provinsi"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- ======================================================== -->
                <!-- TABEL 2: MASTER KABUPATEN                               -->
                <!-- ======================================================== -->
                <div v-if="currentTab === 'kabupaten'" class="space-y-4">
                    <div class="bg-white rounded-xl border border-gray-300 overflow-x-auto shadow-2xs">
                        <table class="w-full min-w-full text-left border-collapse border border-gray-300 text-xs bg-white">
                            <thead>
                                <tr class="bg-gray-100 text-gray-800 font-semibold border-b border-gray-300 text-[11px] whitespace-nowrap">
                                    <th class="border border-gray-300 px-2.5 py-2 text-center w-12 whitespace-nowrap">No</th>
                                    <th class="border border-gray-300 px-3 py-2 w-36 whitespace-nowrap">Kode Daerah</th>
                                    <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Nama Kabupaten / Kota</th>
                                    <th class="border border-gray-300 px-3 py-2 w-72 whitespace-nowrap">Provinsi Induk</th>
                                    <th class="border border-gray-300 px-2.5 py-2 text-center w-24 whitespace-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="!kabupatens.data || kabupatens.data.length === 0">
                                    <td colspan="5" class="border border-gray-300 p-8 text-center text-gray-400 italic">
                                        Tidak ada data kabupaten/kota yang sesuai kriteria pencarian.
                                    </td>
                                </tr>
                                <tr
                                    v-for="(kab, idx) in kabupatens.data"
                                    :key="kab.kode_kabupaten"
                                    class="hover:bg-gray-50/80 transition-colors"
                                >
                                    <td class="border border-gray-300 px-2.5 py-2 text-center text-gray-600 font-medium">
                                        {{ ((kabupatens.current_page - 1) * kabupatens.per_page) + idx + 1 }}
                                    </td>
                                    <td class="border border-gray-300 px-3 py-2 font-mono font-bold text-gray-900">
                                        {{ kab.kode_kabupaten || '-' }}
                                    </td>
                                    <td class="border border-gray-300 px-3 py-2 font-bold text-gray-900">
                                        {{ kab.nama_kabupaten }}
                                    </td>
                                    <td class="border border-gray-300 px-3 py-2 text-gray-700">
                                        <span class="inline-flex items-center font-mono text-[11px] font-bold text-gray-700 bg-gray-100 px-1.5 py-0.5 rounded border border-gray-200 mr-1.5">
                                            {{ kab.kode_provinsi }}
                                        </span>
                                        <span>{{ kab.nama_provinsi }}</span>
                                    </td>
                                    <td class="border border-gray-300 px-2.5 py-2 text-center">
                                        <div class="flex items-center justify-center gap-1">
                                            <!-- Sunting (Pencil) -->
                                            <button
                                                type="button"
                                                @click="openEditKabupaten(kab)"
                                                class="p-1.5 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                                                title="Edit Kabupaten/Kota"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </button>

                                            <!-- Hapus (Trash) -->
                                            <button
                                                type="button"
                                                @click="confirmDeleteKabupaten(kab)"
                                                class="p-1.5 text-gray-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                                                title="Hapus Kabupaten/Kota"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination kabupaten/kota memakai kontrol bersama. -->
                    <PaginationControls :pagination="kabupatens" summary-label="kabupaten/kota" />
                </div>

                <!-- ======================================================== -->
                <!-- TABEL 3: STANDAR UMP PER PROVINSI                       -->
                <!-- ======================================================== -->
                <div v-if="currentTab === 'ump'" class="bg-white rounded-xl border border-gray-300 overflow-x-auto shadow-2xs">
                    <table class="w-full min-w-full text-left border-collapse border border-gray-300 text-xs bg-white">
                        <thead>
                            <tr class="bg-gray-100 text-gray-800 font-semibold border-b border-gray-300 text-[11px] whitespace-nowrap">
                                <th class="border border-gray-300 px-2.5 py-2 text-center w-12 whitespace-nowrap">No</th>
                                <th class="border border-gray-300 px-3 py-2 w-32 whitespace-nowrap">Kode Provinsi</th>
                                <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Nama Provinsi</th>
                                <th class="border border-gray-300 px-3 py-2 text-center w-24 whitespace-nowrap">Tahun</th>
                                <th class="border border-gray-300 px-3 py-2 text-right w-44 whitespace-nowrap">Standar UMP</th>
                                <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Dasar Ketetapan / Catatan SK</th>
                                <th class="border border-gray-300 px-2.5 py-2 text-center w-24 whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="filteredUmps.length === 0">
                                <td colspan="7" class="border border-gray-300 p-8 text-center text-gray-400 italic">
                                    Tidak ada data ketetapan UMP yang cocok dengan filter.
                                </td>
                            </tr>
                            <tr
                                v-for="(u, idx) in filteredUmps"
                                :key="u.kode_provinsi"
                                class="hover:bg-gray-50/80 transition-colors"
                            >
                                <td class="border border-gray-300 px-2.5 py-2 text-center text-gray-600 font-medium">
                                    {{ idx + 1 }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2 font-mono font-bold text-gray-900">
                                    {{ u.kode_provinsi }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2 font-bold text-gray-900">
                                    {{ u.nama_provinsi }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2 text-center font-semibold text-gray-700">
                                    {{ u.tahun }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2 text-right">
                                    <span v-if="u.has_ump" class="font-bold text-gray-900 font-mono">
                                        {{ formatRupiah(u.besaran) }}
                                    </span>
                                    <span v-else class="text-rose-600 text-[11px] font-medium italic">
                                        Belum diatur
                                    </span>
                                </td>
                                <td class="border border-gray-300 px-3 py-2 text-gray-700">
                                    {{ u.catatan || '-' }}
                                </td>
                                <td class="border border-gray-300 px-2.5 py-2 text-center">
                                    <div class="flex items-center justify-center gap-1">
                                        <!-- Jika sudah ada ketetapan UMP -->
                                        <template v-if="u.has_ump">
                                            <!-- Sunting (Pencil) -->
                                            <button
                                                type="button"
                                                @click="openConfigureUmp(u)"
                                                class="p-1.5 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                                                title="Ubah Ketetapan UMP"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </button>

                                            <!-- Hapus (Trash) -->
                                            <button
                                                type="button"
                                                @click="confirmDeleteUmp(u)"
                                                class="p-1.5 text-gray-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                                                title="Hapus Ketetapan UMP"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </template>

                                        <!-- Jika belum ada ketetapan UMP: Tombol Tambah/Atur (Plus icon) -->
                                        <button
                                            v-else
                                            type="button"
                                            @click="openConfigureUmp(u)"
                                            class="p-1.5 text-gray-600 hover:text-[#0D542B] hover:bg-emerald-50 rounded-lg transition-colors cursor-pointer"
                                            title="Tetapkan UMP"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- ======================================================== -->
                <!-- TABEL 3: MASTER NEGARA                                  -->
                <!-- ======================================================== -->
                <div v-if="currentTab === 'negara'" class="bg-white rounded-xl border border-gray-300 overflow-x-auto shadow-2xs">
                    <table class="w-full min-w-full text-left border-collapse border border-gray-300 text-xs bg-white">
                        <thead>
                            <tr class="bg-gray-100 text-gray-800 font-semibold border-b border-gray-300 text-[11px] whitespace-nowrap">
                                <th class="border border-gray-300 px-2.5 py-2 text-center w-12 whitespace-nowrap">No</th>
                                <th class="border border-gray-300 px-3 py-2 w-28 whitespace-nowrap">Kode ISO</th>
                                <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Nama Negara</th>
                                <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Nama Resmi</th>
                                <th class="border border-gray-300 px-3 py-2 w-36 whitespace-nowrap">Benua</th>
                                <th class="border border-gray-300 px-3 py-2 w-40 whitespace-nowrap">Ibu Kota</th>
                                <th class="border border-gray-300 px-2.5 py-2 text-center w-24 whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="!negaras.data || negaras.data.length === 0">
                                <td colspan="7" class="border border-gray-300 p-8 text-center text-gray-400 italic">
                                    Tidak ada data negara yang sesuai kriteria pencarian atau filter.
                                </td>
                            </tr>
                            <tr
                                v-for="(n, idx) in negaras.data"
                                :key="n.kode_negara"
                                class="hover:bg-gray-50/80 transition-colors"
                            >
                                <td class="border border-gray-300 px-2.5 py-2 text-center text-gray-600 font-medium">
                                    {{ ((negaras.current_page - 1) * negaras.per_page) + idx + 1 }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2 font-mono text-gray-900">
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-800 border border-slate-300">
                                        {{ n.kode_negara }}
                                    </span>
                                    <span v-if="n.kode_iso3" class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-gray-50 text-gray-600 border border-gray-200">
                                        {{ n.kode_iso3 }}
                                    </span>
                                </td>
                                <td class="border border-gray-300 px-3 py-2 font-bold text-gray-900">
                                    {{ n.nama_negara }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2 text-gray-700">
                                    {{ n.nama_resmi || '-' }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2">
                                    <span v-if="n.benua" class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        {{ n.benua }}
                                    </span>
                                    <span v-else class="text-gray-400">-</span>
                                </td>
                                <td class="border border-gray-300 px-3 py-2 text-gray-700">
                                    {{ n.ibu_kota || '-' }}
                                </td>
                                <td class="border border-gray-300 px-2.5 py-2 text-center">
                                    <div class="flex items-center justify-center gap-1">
                                        <!-- Sunting (Pencil) -->
                                        <button
                                            type="button"
                                            @click="openEditNegara(n)"
                                            class="p-1.5 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                                            title="Edit Data Negara"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                        </button>

                                        <!-- Hapus (Trash) -->
                                        <button
                                            type="button"
                                            @click="confirmDeleteNegara(n)"
                                            class="p-1.5 text-gray-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                                            title="Hapus Negara"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Pagination master negara memakai kontrol bersama. -->
                    <PaginationControls :pagination="negaras" summary-label="negara" />
                </div>
            </main>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL 1: TAMBAH / EDIT PROVINSI (MURNI CRUD)             -->
        <!-- ======================================================== -->
        <div
            v-if="showProvinsiModal"
            class="fixed inset-0 z-50 overflow-y-auto bg-black/40 flex items-center justify-center p-4 backdrop-blur-xs"
        >
            <div class="bg-white rounded-xl border border-gray-300 shadow-2xl max-w-md w-full overflow-hidden transition-all">
                <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">
                            {{ isEditingProvinsi ? 'Edit Data Provinsi' : 'Tambah Provinsi Baru' }}
                        </h3>
                        <p class="text-[11px] text-gray-500 mt-0.5">Master Data Wilayah Tingkat I Nasional</p>
                    </div>
                    <button
                        type="button"
                        @click="showProvinsiModal = false"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer p-1 rounded-md hover:bg-gray-200/50"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="submitProvinsi" class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Kode Provinsi <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            v-model="formProvinsi.kode_provinsi"
                            placeholder="Contoh: 34"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-mono font-bold"
                            required
                        />
                        <span class="text-[11px] text-gray-400 mt-0.5 block">Kode standar resmi BPS / Kemendagri</span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Nama Provinsi <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            v-model="formProvinsi.nama_provinsi"
                            placeholder="Contoh: DAERAH ISTIMEWA YOGYAKARTA"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 uppercase font-semibold"
                            required
                        />
                    </div>

                    <div class="pt-3 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="showProvinsiModal = false"
                            class="px-3.5 py-2 text-xs text-gray-600 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="px-4 py-2 text-xs font-bold bg-[#0D542B] text-white rounded-lg hover:bg-[#0a4222] transition-colors cursor-pointer disabled:opacity-50 shadow-2xs"
                        >
                            {{ isSubmitting ? 'Menyimpan...' : (isEditingProvinsi ? 'Perbarui Provinsi' : 'Simpan Provinsi') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL 2: TAMBAH / EDIT KABUPATEN (MURNI CRUD)            -->
        <!-- ======================================================== -->
        <div
            v-if="showKabupatenModal"
            class="fixed inset-0 z-50 overflow-y-auto bg-black/40 flex items-center justify-center p-4 backdrop-blur-xs"
        >
            <div class="bg-white rounded-xl border border-gray-300 shadow-2xl max-w-md w-full overflow-hidden transition-all">
                <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">
                            {{ isEditingKabupaten ? 'Edit Kabupaten/Kota' : 'Tambah Kabupaten/Kota Baru' }}
                        </h3>
                        <p class="text-[11px] text-gray-500 mt-0.5">Master Data Wilayah Tingkat II Nasional</p>
                    </div>
                    <button
                        type="button"
                        @click="showKabupatenModal = false"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer p-1 rounded-md hover:bg-gray-200/50"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="submitKabupaten" class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Provinsi Induk <span class="text-rose-500">*</span>
                        </label>
                        <select
                            v-model="formKabupaten.kode_provinsi"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700"
                            required
                        >
                            <option value="" disabled>-- Pilih Provinsi Induk --</option>
                            <option v-for="p in all_provinces" :key="p.kode_provinsi" :value="p.kode_provinsi">
                                [{{ p.kode_provinsi }}] {{ p.nama_provinsi }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Kode Kabupaten/Kota <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            v-model="formKabupaten.kode_kabupaten"
                            placeholder="Contoh: 34.71 atau 3404"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-mono font-bold"
                            required
                        />
                        <span class="text-[11px] text-gray-400 mt-0.5 block">Kode wilayah tingkat II</span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Nama Kabupaten / Kota <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            v-model="formKabupaten.nama_kabupaten"
                            placeholder="Contoh: KOTA YOGYAKARTA atau KAB. SLEMAN"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 uppercase font-semibold"
                            required
                        />
                    </div>

                    <div class="pt-3 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="showKabupatenModal = false"
                            class="px-3.5 py-2 text-xs text-gray-600 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="px-4 py-2 text-xs font-bold bg-[#0D542B] text-white rounded-lg hover:bg-[#0a4222] transition-colors cursor-pointer disabled:opacity-50 shadow-2xs"
                        >
                            {{ isSubmitting ? 'Menyimpan...' : (isEditingKabupaten ? 'Perbarui Kabupaten' : 'Simpan Kabupaten') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL 3: ATUR BESARAN UMP KHUSUS PER PROVINSI            -->
        <!-- ======================================================== -->
        <div
            v-if="showUmpModal"
            class="fixed inset-0 z-50 overflow-y-auto bg-black/40 flex items-center justify-center p-4 backdrop-blur-xs"
        >
            <div class="bg-white rounded-xl border border-gray-300 shadow-2xl max-w-md w-full overflow-hidden transition-all">
                <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">
                            Atur Standar UMP Provinsi
                        </h3>
                        <p class="text-[11px] text-gray-500 mt-0.5">Ketetapan Upah Minimum Provinsi (Tahun {{ formUmp.tahun }})</p>
                    </div>
                    <button
                        type="button"
                        @click="showUmpModal = false"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer p-1 rounded-md hover:bg-gray-200/50"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="submitUmp" class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Provinsi <span class="text-rose-500">*</span>
                        </label>
                        <select
                            v-model="formUmp.kode_provinsi"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-semibold"
                            required
                        >
                            <option value="" disabled>-- Pilih Provinsi --</option>
                            <option v-for="p in all_provinces" :key="p.kode_provinsi" :value="p.kode_provinsi">
                                [{{ p.kode_provinsi }}] {{ p.nama_provinsi }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Tahun Ketetapan <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="number"
                            v-model="formUmp.tahun"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-bold font-mono"
                            required
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Besaran UMP (Nominal Rupiah) <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute left-3 top-2 text-xs font-bold text-gray-400">Rp</span>
                            <input
                                type="number"
                                v-model="formUmp.besaran"
                                placeholder="Contoh: 2417495"
                                class="w-full text-xs pl-9 pr-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-mono font-bold text-gray-900"
                                required
                            />
                        </div>
                        <div v-if="formUmp.besaran" class="mt-1 text-xs text-emerald-800 font-bold bg-emerald-50 px-2 py-1 rounded border border-emerald-200">
                            Pratinjau: {{ formatRupiah(formUmp.besaran) }}
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Dasar Ketetapan / Catatan SK Gubernur
                        </label>
                        <input
                            type="text"
                            v-model="formUmp.catatan"
                            placeholder="Contoh: SK Gubernur DIY No. 402/2025"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700"
                        />
                    </div>

                    <div class="pt-3 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="showUmpModal = false"
                            class="px-3.5 py-2 text-xs text-gray-600 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="px-4 py-2 text-xs font-bold bg-[#0D542B] text-white rounded-lg hover:bg-[#0a4222] transition-colors cursor-pointer disabled:opacity-50 shadow-2xs"
                        >
                            {{ isSubmitting ? 'Menyimpan...' : 'Simpan Ketetapan UMP' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL 4: SALIN UMP ANTAR TAHUN                           -->
        <!-- ======================================================== -->
        <div
            v-if="showCopyYearModal"
            class="fixed inset-0 z-50 overflow-y-auto bg-black/40 flex items-center justify-center p-4 backdrop-blur-xs"
        >
            <div class="bg-white rounded-xl border border-gray-300 shadow-2xl max-w-md w-full overflow-hidden transition-all">
                <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">
                            Salin Data UMP Antar Tahun
                        </h3>
                        <p class="text-[11px] text-gray-500 mt-0.5">Duplikasi ketetapan seluruh provinsi ke tahun berikutnya</p>
                    </div>
                    <button
                        type="button"
                        @click="showCopyYearModal = false"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer p-1 rounded-md hover:bg-gray-200/50"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="submitCopyYear" class="p-5 space-y-4">
                    <p class="text-xs text-slate-600 leading-relaxed bg-blue-50 p-3 rounded-lg border border-blue-100 text-blue-900">
                        Fitur ini akan menyalin seluruh standar UMP dari tahun sumber ke tahun target sekaligus secara otomatis.
                    </p>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Tahun Sumber <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="number"
                                v-model="formCopyYear.source_year"
                                class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white font-mono font-bold"
                                required
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Tahun Target <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="number"
                                v-model="formCopyYear.target_year"
                                class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white font-bold font-mono text-[#0D542B]"
                                required
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Penyesuaian Kenaikan Rata-rata (%)
                        </label>
                        <div class="relative">
                            <input
                                type="number"
                                step="0.1"
                                v-model="formCopyYear.percentage_increase"
                                placeholder="0"
                                class="w-full text-xs pl-3 pr-8 py-2 border border-gray-300 rounded-lg bg-white font-mono"
                            />
                            <span class="absolute right-3 top-2 text-xs font-bold text-gray-400">%</span>
                        </div>
                        <span class="text-[11px] text-gray-400 mt-0.5 block">
                            Isi 0 jika nominal sama persis, atau isi persentase kenaikan (contoh: 5.5).
                        </span>
                    </div>

                    <div class="pt-3 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="showCopyYearModal = false"
                            class="px-3.5 py-2 text-xs text-gray-600 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="px-4 py-2 text-xs font-bold bg-[#0D542B] text-white rounded-lg hover:bg-[#0a4222] transition-colors cursor-pointer disabled:opacity-50 shadow-2xs"
                        >
                            {{ isSubmitting ? 'Memproses...' : 'Mulai Salin Data' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL 4: TAMBAH / EDIT MASTER NEGARA (MURNI CRUD)        -->
        <!-- ======================================================== -->
        <div
            v-if="showNegaraModal"
            class="fixed inset-0 z-50 overflow-y-auto bg-black/40 flex items-center justify-center p-4 backdrop-blur-xs"
            @click.self="showNegaraModal = false"
        >
            <div class="bg-white rounded-xl border border-gray-300 shadow-2xl max-w-lg w-full overflow-hidden transition-all">
                <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">
                            {{ isEditingNegara ? 'Edit Data Negara' : 'Tambah Master Negara Baru' }}
                        </h3>
                        <p class="text-[11px] text-gray-500 mt-0.5">Master Data Referensi Negara Seluruh Dunia (ref_negara)</p>
                    </div>
                    <button
                        type="button"
                        @click="showNegaraModal = false"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer p-1 rounded-md hover:bg-gray-200/50"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="submitNegara" class="p-5 space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Kode ISO-2 (2 Huruf) <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                v-model="formNegara.kode_negara"
                                placeholder="Misal: ID, SG, JP"
                                maxlength="2"
                                class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-mono font-bold uppercase"
                                required
                            />
                            <span class="text-[10px] text-gray-400 mt-0.5 block">Standar ISO 3166-1 alpha-2</span>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Kode ISO-3 (3 Huruf)
                            </label>
                            <input
                                type="text"
                                v-model="formNegara.kode_iso3"
                                placeholder="Misal: IDN, SGP, JPN"
                                maxlength="3"
                                class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-mono uppercase"
                            />
                            <span class="text-[10px] text-gray-400 mt-0.5 block">Standar ISO 3166-1 alpha-3</span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Nama Negara (Bahasa Indonesia) <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            v-model="formNegara.nama_negara"
                            placeholder="Contoh: Indonesia, Singapura, Jepang"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-semibold"
                            required
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">
                            Nama Resmi Kenegaraan
                        </label>
                        <input
                            type="text"
                            v-model="formNegara.nama_resmi"
                            placeholder="Contoh: Republik Indonesia, Republic of Singapore"
                            class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Wilayah Benua
                            </label>
                            <select
                                v-model="formNegara.benua"
                                class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700 font-medium"
                            >
                                <option value="">Pilih Benua...</option>
                                <option value="Asia">Asia</option>
                                <option value="Eropa">Eropa</option>
                                <option value="Afrika">Afrika</option>
                                <option value="Amerika Utara">Amerika Utara</option>
                                <option value="Amerika Selatan">Amerika Selatan</option>
                                <option value="Oseania">Oseania</option>
                                <option value="Antartika">Antartika</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">
                                Ibu Kota
                            </label>
                            <input
                                type="text"
                                v-model="formNegara.ibu_kota"
                                placeholder="Contoh: Jakarta, Tokyo"
                                class="w-full text-xs px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700"
                            />
                        </div>
                    </div>

                    <div class="pt-3 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="showNegaraModal = false"
                            class="px-3.5 py-2 text-xs text-gray-600 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isSubmitting"
                            class="px-4 py-2 text-xs font-bold bg-[#0D542B] text-white rounded-lg hover:bg-[#0a4222] transition-colors cursor-pointer disabled:opacity-50 shadow-2xs"
                        >
                            {{ isSubmitting ? 'Menyimpan...' : (isEditingNegara ? 'Simpan Perubahan' : 'Tambahkan Negara') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
