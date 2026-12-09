<!--
  Halaman Manajemen Akun Pengguna Terpadu (Super Admin)
  File: resources/js/Pages/SuperAdmin/ManajemenAkun/Index.vue

  Fitur:
  1. Sunting/Edit Data Pengguna (Email, Nama, Username, Role, Prodi/Fakultas).
  2. Mengirim tautan reset kata sandi ke email akun admin atau alumni.
  3. Desain Bersih Enterprise tanpa highlight background aneh pada sidebar.
-->
<script setup>
// Logika manajemen akun pengguna, filter peran, sinkronisasi lulusan, dan reset kata sandi.
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import Swal from 'sweetalert2';
import Sidebar from '../Components/Sidebar.vue';
import PaginationControls from '@/components/PaginationControls.vue';

// Mendefinisikan props daftar akun pengguna, prodi, fakultas, dan kandidat sinkronisasi.
const props = defineProps({
    user: Object,
    users: Object,
    prodis: Array,
    fakultas: Array,
    filters: Object,
    stats: Object,
    unsynced_candidates: {
        type: Array,
        default: () => [],
    },
});

// State untuk menyimpan kata kunci pencarian nama, email, atau username.
const search = ref(props.filters.search || '');
// State untuk menyimpan tab peran pengguna yang sedang dipilih.
const selectedRole = ref(props.filters.role || 'all');
// State untuk menyimpan filter program studi yang dipilih.
const selectedProdi = ref(props.filters.kode_prodi || '');
// State untuk menyimpan filter fakultas yang dipilih.
const selectedFakultas = ref(props.filters.kode_fakultas || '');
// Menandai status proses sinkronisasi akun alumni ke server.
const isSyncing = ref(false);

// State Modal Sinkronisasi Akun Lulusan dengan Checklist
const isSyncModalOpen = ref(false);
// Menyimpan daftar NIM kandidat lulusan yang dicentang untuk disinkronkan.
const selectedCandidateNims = ref([]);
// State kata kunci pencarian kandidat alumni di dalam modal sinkronisasi.
const candidateSearch = ref('');
// State filter tahun lulus kandidat pada modal sinkronisasi.
const candidateFilterYear = ref('all');

// Mengambil daftar unik tahun lulus dari kandidat alumni yang belum tersinkron.
const candidateYears = computed(() => {
    const years = (props.unsynced_candidates || []).map(c => c.tahun_lulus).filter(y => y && y !== '-');
    return [...new Set(years)].sort().reverse();
});

// Menyaring daftar kandidat alumni berdasarkan pencarian teks dan tahun lulus.
const filteredCandidates = computed(() => {
    return (props.unsynced_candidates || []).filter(c => {
        const q = candidateSearch.value.trim().toLowerCase();
        const matchesSearch = !q ||
            c.nim.toLowerCase().includes(q) ||
            c.nama.toLowerCase().includes(q) ||
            c.prodi_nama.toLowerCase().includes(q);

        const matchesYear = candidateFilterYear.value === 'all' || c.tahun_lulus === candidateFilterYear.value;

        return matchesSearch && matchesYear;
    });
});

// Memeriksa apakah seluruh kandidat hasil saringan sudah dicentang.
const isAllCandidatesSelected = computed(() => {
    if (filteredCandidates.value.length === 0) return false;
    return filteredCandidates.value.every(c => selectedCandidateNims.value.includes(c.nim));
});

// Membuka modal sinkronisasi dengan seluruh kandidat lulusan terpilih secara bawaan.
const openSyncModal = () => {
    if (!props.unsynced_candidates || props.unsynced_candidates.length === 0) {
        Swal.fire({
            icon: 'info',
            title: 'Semua Akun Sudah Sinkron',
            text: 'Seluruh data mahasiswa berstatus Lulus di data akademik sudah memiliki akun pengguna dan profil biodata.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    candidateSearch.value = '';
    candidateFilterYear.value = 'all';
    selectedCandidateNims.value = props.unsynced_candidates.map(c => c.nim);
    isSyncModalOpen.value = true;
};

// Menutup modal checklist sinkronisasi akun alumni.
const closeSyncModal = () => {
    isSyncModalOpen.value = false;
};

// Memilih atau membatalkan pilihan semua kandidat yang tampil pada daftar tersaring.
const toggleSelectAllCandidates = () => {
    if (isAllCandidatesSelected.value) {
        const nimsToRemove = new Set(filteredCandidates.value.map(c => c.nim));
        selectedCandidateNims.value = selectedCandidateNims.value.filter(nim => !nimsToRemove.has(nim));
    } else {
        const newSelected = new Set(selectedCandidateNims.value);
        filteredCandidates.value.forEach(c => newSelected.add(c.nim));
        selectedCandidateNims.value = Array.from(newSelected);
    }
};

// Menambah atau menghapus satu NIM kandidat dari daftar pilihan sinkronisasi.
const toggleCandidate = (nim) => {
    const idx = selectedCandidateNims.value.indexOf(nim);
    if (idx > -1) {
        selectedCandidateNims.value.splice(idx, 1);
    } else {
        selectedCandidateNims.value.push(nim);
    }
};

// Menampilkan konfirmasi lalu mengirim NIM kandidat terpilih untuk dibuatkan akun.
const submitSyncCandidates = () => {
    if (selectedCandidateNims.value.length === 0) {
        Swal.fire({
            icon: 'warning',
            title: 'Pilih Mahasiswa',
            text: 'Silakan centang setidaknya satu mahasiswa yang ingin disinkronkan akunnya.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    const count = selectedCandidateNims.value.length;

    Swal.fire({
        title: 'Konfirmasi Sinkronisasi',
        text: `Apakah Anda yakin ingin menyinkronkan ${count} akun mahasiswa lulusan terpilih?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Sinkronkan',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#0D542B',
        cancelButtonColor: '#6B7280',
    }).then((res) => {
        if (res.isConfirmed) {
            isSyncing.value = true;
            router.post('/superadmin/manajemen-akun/sync-alumni', {
                selected_nims: selectedCandidateNims.value,
            }, {
                preserveScroll: true,
                onSuccess: (page) => {
                    isSyncing.value = false;
                    closeSyncModal();
                    Swal.fire({
                        icon: 'success',
                        title: 'Sinkronisasi Selesai',
                        text: page.props.flash?.success || `Berhasil menyinkronkan ${count} akun alumni baru.`,
                        confirmButtonColor: '#0D542B',
                    });
                },
                onError: () => {
                    isSyncing.value = false;
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: 'Terjadi kendala saat menyinkronkan akun alumni.',
                        confirmButtonColor: '#0D542B',
                    });
                },
                onFinish: () => {
                    isSyncing.value = false;
                }
            });
        }
    });
};

// Menyusun daftar tab peran pengguna beserta jumlah akun masing-masing.
const roleTabs = computed(() => [
    { role: 'all', label: 'Semua Akun', count: props.stats?.total_users || 0 },
    { role: 'alumni', label: 'Alumni', count: props.stats?.total_alumni || 0 },
    { role: 'admin_prodi', label: 'Admin Prodi', count: props.stats?.total_admin_prodi || 0 },
    { role: 'admin_fakultas', label: 'Admin Fakultas', count: props.stats?.total_admin_fakultas || 0 },
    { role: 'admin_biro3', label: 'Admin Biro 3', count: props.stats?.total_admin_biro3 || 0 },
    { role: 'superadmin', label: 'Super Admin', count: props.stats?.total_superadmin || 0 },
]);

// Mengubah tab peran aktif lalu memuat ulang daftar akun dari server.
const selectTab = (role) => {
    selectedRole.value = role;
    applyFilters();
};

// Mengirim seluruh parameter filter akun pengguna ke server melalui Inertia.
const applyFilters = () => {
    router.get('/superadmin/manajemen-akun', {
        search: search.value || undefined,
        role: selectedRole.value !== 'all' ? selectedRole.value : undefined,
        kode_prodi: selectedProdi.value || undefined,
        kode_fakultas: selectedFakultas.value || undefined,
    }, { preserveState: true, replace: true });
};

// ========================================================
// STATE REAKTIF UNTUK MODAL EDIT PENGGUNA (VUE 3)
// ========================================================
// Catatan Belajar: 'ref' membuat variabel reaktif yang dapat dipantau oleh Vue.
// Ketika nilai 'isEditModalOpen.value' berubah menjadi true, Vue langsung merender popup modal.

// Menentukan apakah modal edit akun pengguna sedang terbuka
const isEditModalOpen = ref(false);
// Menyimpan ID pengguna yang datanya sedang disunting
const editingUserId = ref(null);
// Objek penampung nilai form edit akun
const editForm = ref({
    name: '',
    email: '',
    username: '',
    role: 'alumni',
    kode_prodi: '',
    kode_fakultas: '',
});
// Menampung pesan error validasi input
const editErrors = ref({});
// Status loading saat request pengiriman sedang berlangsung
const isSubmitting = ref(false);

// Menentukan apakah akun memiliki alamat email yang dapat menerima tautan reset.
const hasValidEmail = (userData) => {
    return typeof userData?.email === 'string' && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(userData.email);
};

/**
 * Membuka modal edit pengguna dan mengisi form dengan data yang dipilih
 * Catatan Belajar: Mengisi objek form sebelum membuka modal memastikan pengguna
 * langsung melihat data lama yang siap disunting.
 */
const openEditUserModal = (u) => {
    editErrors.value = {};
    editingUserId.value = u.id;

    const currentFakultasId = u.kode_fakultas || u.prodi?.kode_fakultas || u.prodi?.fakultas?.kode_fakultas || '';

    editForm.value = {
        name: u.name || '',
        email: u.email || '',
        username: u.username || '',
        role: u.role || 'alumni',
        kode_prodi: u.kode_prodi || '',
        kode_fakultas: currentFakultasId,
    };

    isEditModalOpen.value = true;
};

/**
 * Menutup modal edit pengguna dan mereset state error
 */
const closeEditUserModal = () => {
    isEditModalOpen.value = false;
    editingUserId.value = null;
    editErrors.value = {};
    isSubmitting.value = false;
};

/**
 * Menangani perubahan pilihan Program Studi.
 * Saat Program Studi dipilih, Fakultas yang menaunginya akan otomatis terpilih secara cerdas.
 */
const handleProdiChange = () => {
    if (!editForm.value.kode_prodi) return;
    const foundProdi = props.prodis.find((p) => p.kode_prodi == editForm.value.kode_prodi);
    if (foundProdi && foundProdi.kode_fakultas) {
        editForm.value.kode_fakultas = foundProdi.kode_fakultas;
    }
};

/**
 * Mengirimkan data pembaruan akun pengguna ke server (Laravel Controller)
 */
const submitEditUser = () => {
    editErrors.value = {};

    // Validasi frontend
    if (!editForm.value.name.trim()) {
        editErrors.value.name = 'Nama lengkap wajib diisi.';
    }
    if (!editForm.value.email.trim()) {
        editErrors.value.email = 'Email wajib diisi.';
    }
    if (!editForm.value.username.trim()) {
        editErrors.value.username = 'Username / NIM wajib diisi.';
    }
    if (editForm.value.role === 'admin_fakultas' && !editForm.value.kode_fakultas) {
        editErrors.value.kode_fakultas = 'Fakultas wajib dipilih untuk Admin Fakultas.';
    }
    if (editForm.value.role === 'admin_prodi' && !editForm.value.kode_prodi) {
        editErrors.value.kode_prodi = 'Program studi wajib dipilih untuk Admin Prodi.';
    }

    if (Object.keys(editErrors.value).length > 0) {
        return;
    }

    isSubmitting.value = true;

    router.put(`/superadmin/manajemen-akun/${editingUserId.value}`, editForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            closeEditUserModal();
            Swal.fire({
                icon: 'success',
                title: 'Berhasil!',
                text: 'Data akun pengguna telah diperbarui.',
                timer: 2000,
                showConfirmButton: false,
            });
        },
        onError: (errs) => {
            editErrors.value = errs;
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
};

// Mengirim tautan reset tanpa menampilkan atau mengirim password dalam teks biasa
const handleSendPasswordResetLink = (userData) => {
    Swal.fire({
        title: 'Kirim Tautan Reset Kata Sandi?',
        text: `Tautan reset untuk ${userData.name} akan dikirim ke ${userData.email}.`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Kirim Tautan',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#0D542B',
        cancelButtonColor: '#6B7280',
    }).then((res) => {
        if (res.isConfirmed) {
            router.post(`/superadmin/manajemen-akun/${userData.id}/password-reset`, {}, {
                preserveScroll: true,
                onSuccess: (page) => {
                    Swal.fire('Email Berhasil Dikirim', page.props.flash?.success || `Tautan reset telah dikirim ke ${userData.email}.`, 'success');
                },
                onError: (errors) => {
                    Swal.fire('Gagal Mengirim', errors.reset || 'Tautan reset tidak dapat dikirim.', 'error');
                },
            });
        }
    });
};
</script>

<template>
    <Head title="Manajemen Akun - Super Admin UKDW" />

    <div class="min-h-screen bg-slate-50 flex font-sans min-w-[1280px]">
        <Sidebar :user="user" />

        <div class="flex-1 flex flex-col min-w-0 lg:pl-72">
            <!-- Header Solid UKDW Green Konsisten -->
            <div class="admin-page-header bg-[#0D542B] text-white pt-8 pb-16 px-4 sm:px-6 lg:px-8 border-b border-emerald-900/40">
                <div class="w-full flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-xs text-white/70 font-medium mb-1.5">
                            <Link href="/superadmin/dashboard" class="hover:text-white transition-colors">Dashboard</Link>
                            <span>/</span>
                            <span class="text-white font-semibold">Manajemen Akun</span>
                        </div>
                        <h1 class="text-2xl font-bold tracking-tight text-white">
                            Manajemen Akun Pengguna
                        </h1>
                        <p class="text-xs text-emerald-100/90 mt-1 max-w-2xl leading-relaxed">
                            Pengelolaan akun terpadu, pembaruan identitas, dan pengiriman tautan reset kata sandi.
                        </p>
                    </div>

                    <!-- Widget Statistik 2-Tone Bersih -->
                    <div class="bg-white/10 border border-white/20 rounded-xl px-6 py-3 flex items-center gap-6 text-center shadow-xs">
                        <div>
                            <div class="text-2xl font-black text-white leading-none mb-1">{{ stats?.total_admin_fakultas + stats?.total_admin_prodi || 0 }}</div>
                            <div class="text-[10px] font-bold text-emerald-100/80 tracking-wide uppercase">ADMIN FAKULTAS &amp; PRODI</div>
                        </div>
                        <div class="w-px h-8 bg-white/20"></div>
                        <div>
                            <div class="text-2xl font-black text-[#FDC700] leading-none mb-1">{{ stats?.total_alumni || 0 }}</div>
                            <div class="text-[10px] font-bold text-emerald-100/80 tracking-wide uppercase">MAHASISWA &amp; ALUMNI</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Kontainer Konten Utama -->
            <main class="admin-page-main w-full -mt-10 px-4 sm:px-6 lg:px-8 space-y-5 pb-12">
                <!-- Tab Navigasi Role & Tombol Aksi Sinkronisasi -->
                <div class="bg-white p-3 rounded-xl border border-gray-300 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <!-- Tab Kategori Peran (Role) -->
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-1 lg:pb-0 text-xs">
                        <button
                            v-for="tab in roleTabs"
                            :key="tab.role"
                            type="button"
                            @click="selectTab(tab.role)"
                            :class="[
                                'flex items-center gap-2 px-3.5 py-2 rounded-lg font-medium transition-colors whitespace-nowrap text-xs cursor-pointer',
                                selectedRole === tab.role
                                    ? 'bg-[#0D542B] text-white shadow-xs font-semibold'
                                    : 'bg-gray-50 text-gray-700 hover:bg-gray-100 hover:text-gray-900 border border-gray-200'
                            ]"
                        >
                            <span>{{ tab.label }}</span>
                            <span
                                :class="[
                                    'px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums',
                                    selectedRole === tab.role ? 'bg-white/20 text-white' : 'bg-white text-gray-600 border border-gray-200'
                                ]"
                            >
                                {{ tab.count }}
                            </span>
                        </button>
                    </div>

                    <!-- Tombol Aksi Sinkronisasi Data Alumni -->
                    <div class="flex items-center gap-2 shrink-0 pt-2 lg:pt-0 border-t lg:border-t-0 border-gray-100">
                        <button
                            type="button"
                            @click="openSyncModal"
                            :disabled="isSyncing"
                            class="flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-semibold bg-[#0D542B] text-white hover:bg-[#0a4222] transition-colors shadow-xs disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                        >
                            <span v-if="isSyncing">Menyinkronkan...</span>
                            <span v-else>Sinkronkan Akun Alumni</span>
                            <span
                                v-if="stats?.unsynced_alumni_count > 0 && !isSyncing"
                                class="px-1.5 py-0.5 rounded-full text-[10px] bg-[#FDC700] text-gray-900 font-bold tabular-nums"
                            >
                                {{ stats.unsynced_alumni_count }} Baru
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Baris Filter Pencarian & Program Studi -->
                <div class="bg-white p-3.5 rounded-xl border border-gray-300 flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs shadow-2xs">
                    <div class="flex items-center gap-3 flex-wrap flex-1">
                        <input
                            v-model="search"
                            @keyup.enter="applyFilters"
                            type="text"
                            placeholder="Cari nama, email, atau username..."
                            class="px-3 py-1.5 border border-gray-300 rounded-lg text-xs w-72 focus:outline-none focus:ring-1 focus:ring-[#0D542B] bg-white text-gray-900 placeholder-gray-400"
                        />

                        <!-- Filter Prodi -->
                        <select v-model="selectedProdi" @change="applyFilters" class="px-3 py-1.5 border border-gray-300 rounded-lg text-xs bg-white text-gray-700 font-medium">
                            <option value="">Semua Program Studi</option>
                            <option v-for="p in prodis" :key="p.id" :value="p.id">{{ p.nama_prodi }}</option>
                        </select>
                    </div>

                    <div class="text-[11px] text-gray-500 font-medium self-end md:self-center">
                        Menampilkan <span class="font-bold text-gray-900">{{ users.total || 0 }}</span> akun pengguna
                    </div>
                </div>

                <!-- Table Pengguna -->
                <div class="bg-white rounded-xl border border-gray-300 shadow-2xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-full text-left border-collapse border border-gray-300 text-xs bg-white">
                        <thead>
                            <tr class="bg-gray-100 text-gray-800 font-semibold border-b border-gray-300 text-[11px] whitespace-nowrap">
                                <th class="border border-gray-300 px-2.5 py-2 text-center w-12 whitespace-nowrap">No</th>
                                <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Nama Pengguna</th>
                                <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Email Terdaftar (Pribadi)</th>
                                <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Role / Peran</th>
                                <th class="border border-gray-300 px-3 py-2 whitespace-nowrap">Program Studi / Fakultas</th>
                                <th class="border border-gray-300 px-2.5 py-2 text-center w-24 whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="!users.data || users.data.length === 0">
                                <td colspan="6" class="border border-gray-300 p-8 text-center text-gray-400 italic">
                                    Tidak ada data pengguna yang sesuai dengan kriteria filter.
                                </td>
                            </tr>
                            <tr v-for="(u, idx) in users.data" :key="u.id" class="hover:bg-gray-50/80 transition-colors">
                                <td class="border border-gray-300 px-2.5 py-2 text-center text-gray-600 font-medium">
                                    {{ ((users.current_page - 1) * users.per_page) + idx + 1 }}
                                </td>
                                <td class="border border-gray-300 px-3 py-2">
                                    <div class="font-bold text-gray-900">{{ u.name }}</div>
                                    <div class="text-[11px] text-gray-500 font-mono">@{{ u.username }}</div>
                                </td>
                                <td class="border border-gray-300 px-3 py-2 font-medium text-gray-800">
                                    <div>{{ u.email || '-' }}</div>
                                    <div
                                        :class="hasValidEmail(u) ? 'text-emerald-700' : 'text-rose-600'"
                                        class="text-[10px] font-semibold mt-0.5"
                                    >
                                        {{ hasValidEmail(u) ? 'Siap untuk reset kata sandi' : 'Email belum valid untuk reset' }}
                                    </div>
                                </td>
                                <td class="border border-gray-300 px-3 py-2">
                                    <span v-if="u.role === 'superadmin' || u.role?.startsWith('admin')" class="inline-block px-2.5 py-0.5 rounded-full font-semibold text-[10px] text-[#0D542B] bg-emerald-50 border border-emerald-200">
                                        {{ u.role === 'superadmin' ? 'Super Admin' : (u.role === 'admin_fakultas' ? 'Admin Fakultas' : (u.role === 'admin_prodi' ? 'Admin Prodi' : (u.role === 'admin_biro3' ? 'Admin Biro 3' : u.role))) }}
                                    </span>
                                    <span v-else class="inline-block px-2.5 py-0.5 rounded-full font-semibold text-[10px] text-gray-700 bg-gray-100 border border-gray-200">
                                        {{ u.role === 'alumni' ? 'Alumni' : u.role }}
                                    </span>
                                </td>
                                <td class="border border-gray-300 px-3 py-2 text-gray-700">
                                    <template v-if="u.role === 'admin_fakultas'">
                                        <div class="font-medium text-gray-900">{{ u.fakultas?.nama_fakultas || '-' }}</div>
                                        <div class="text-[11px] text-gray-500 mt-0.5">Scope Admin Fakultas</div>
                                    </template>
                                    <template v-else-if="u.role === 'alumni' || u.role === 'admin_prodi'">
                                        <div class="font-medium text-gray-900">{{ u.prodi?.nama_prodi || '-' }}</div>
                                        <div v-if="u.prodi?.fakultas" class="text-[11px] text-gray-500 mt-0.5">{{ u.prodi.fakultas.nama_fakultas }}</div>
                                    </template>
                                    <template v-else>
                                        {{ u.fakultas?.nama_fakultas || u.prodi?.nama_prodi || '-' }}
                                    </template>
                                </td>
                                <td class="border border-gray-300 px-2.5 py-2 text-center">
                                    <div class="flex items-center justify-center gap-1">
                                        <!-- Tombol Edit User (Pencil) -->
                                        <button
                                            type="button"
                                            @click="openEditUserModal(u)"
                                            class="p-1.5 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-lg transition-colors cursor-pointer"
                                            title="Sunting Pengguna"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                        </button>
                                        <!-- Tombol pengiriman tautan reset untuk semua akun selain Super Admin -->
                                        <button
                                            v-if="u.role !== 'superadmin'"
                                            type="button"
                                            @click="handleSendPasswordResetLink(u)"
                                            :disabled="!hasValidEmail(u)"
                                            :class="hasValidEmail(u)
                                                ? 'text-gray-600 hover:text-[#0D542B] hover:bg-emerald-50 cursor-pointer'
                                                : 'text-gray-300 cursor-not-allowed'"
                                            class="p-1.5 rounded-lg transition-colors"
                                            :title="hasValidEmail(u) ? 'Kirim tautan reset kata sandi' : 'Isi email valid terlebih dahulu'"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                    <!-- Pagination akun memakai kontrol bersama agar tidak menampilkan semua nomor halaman mentah. -->
                    <PaginationControls :pagination="users" summary-label="akun pengguna" />
                </div>
            </main>
        </div>

        <!-- ======================================================== -->
        <!-- MODAL TELEPORT VUE 3: SUNTING DATA PENGGUNA -->
        <!-- ======================================================== -->
        <Teleport to="body">
            <div
                v-if="isEditModalOpen"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs"
                @click.self="closeEditUserModal"
                @keydown.esc="closeEditUserModal"
            >
                <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden border border-gray-200 animate-in fade-in zoom-in-95 duration-150">
                    <!-- Header Modal -->
                    <div class="px-6 py-4 bg-white border-b border-gray-200 flex items-center justify-between">
                        <h3 class="text-sm font-bold text-gray-900">
                            Sunting Data Pengguna
                        </h3>
                        <button
                            type="button"
                            @click="closeEditUserModal"
                            class="text-gray-400 hover:text-gray-600 p-1 rounded-md hover:bg-gray-100 transition-colors cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- Form Isi Modal -->
                    <form @submit.prevent="submitEditUser" class="p-6 space-y-4 text-xs">
                        <!-- Nama Lengkap -->
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">
                                Nama Lengkap <span class="text-rose-600">*</span>
                            </label>
                            <input
                                type="text"
                                v-model="editForm.name"
                                placeholder="Masukkan nama lengkap pengguna..."
                                class="w-full px-3 py-2 border rounded-lg text-xs focus:outline-none focus:ring-1 focus:ring-emerald-700"
                                :class="editErrors.name ? 'border-rose-400 bg-rose-50/30' : 'border-slate-300'"
                            />
                            <p v-if="editErrors.name" class="text-rose-600 text-[11px] mt-1 font-medium">
                                {{ editErrors.name }}
                            </p>
                        </div>

                        <!-- Email & Username -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">
                                    Email Terdaftar (Pribadi) <span class="text-rose-600">*</span>
                                </label>
                                <input
                                    type="email"
                                    v-model="editForm.email"
                                    placeholder="nama@email.com"
                                    class="w-full px-3 py-2 border rounded-lg text-xs focus:outline-none focus:ring-1 focus:ring-emerald-700"
                                    :class="editErrors.email ? 'border-rose-400 bg-rose-50/30' : 'border-slate-300'"
                                />
                                <p v-if="editErrors.email" class="text-rose-600 text-[11px] mt-1 font-medium">
                                    {{ editErrors.email }}
                                </p>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">
                                    Username / NIM <span class="text-rose-600">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="editForm.username"
                                    placeholder="Contoh: 71200001"
                                    class="w-full px-3 py-2 border rounded-lg text-xs focus:outline-none focus:ring-1 focus:ring-emerald-700"
                                    :class="editErrors.username ? 'border-rose-400 bg-rose-50/30' : 'border-slate-300'"
                                />
                                <p v-if="editErrors.username" class="text-rose-600 text-[11px] mt-1 font-medium">
                                    {{ editErrors.username }}
                                </p>
                            </div>
                        </div>

                        <!-- Peran (Role), Prodi, Fakultas -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block font-bold text-slate-700 mb-1">Peran (Role)</label>
                                <select
                                    v-model="editForm.role"
                                    class="w-full px-2.5 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700"
                                >
                                    <option value="superadmin">Super Admin</option>
                                    <option value="admin_biro3">Admin Biro 3</option>
                                    <option value="admin_fakultas">Admin Fakultas</option>
                                    <option value="admin_prodi">Admin Prodi</option>
                                    <option value="alumni">Alumni</option>
                                </select>
                            </div>

                            <div>
                                <label class="block font-bold text-slate-700 mb-1">
                                    Program Studi
                                    <span v-if="editForm.role === 'admin_prodi'" class="text-rose-600">*</span>
                                </label>
                                <select
                                    v-model="editForm.kode_prodi"
                                    @change="handleProdiChange"
                                    class="w-full px-2.5 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700"
                                >
                                    <option value="">-- Pilih Prodi --</option>
                                    <option v-for="p in prodis" :key="p.id" :value="p.id">
                                        {{ p.nama_prodi }}
                                    </option>
                                </select>
                                <p v-if="editErrors.kode_prodi" class="text-rose-600 text-[11px] mt-1 font-medium">
                                    {{ editErrors.kode_prodi }}
                                </p>
                            </div>

                            <div>
                                <label class="block font-bold text-slate-700 mb-1">
                                    Fakultas
                                    <span v-if="editForm.role === 'admin_fakultas'" class="text-rose-600">*</span>
                                </label>
                                <select
                                    v-model="editForm.kode_fakultas"
                                    class="w-full px-2.5 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-emerald-700"
                                >
                                    <option value="">-- Pilih Fakultas --</option>
                                    <option v-for="f in fakultas" :key="f.id" :value="f.id">
                                        {{ f.nama_fakultas }}
                                    </option>
                                </select>
                                <p v-if="editErrors.kode_fakultas" class="text-rose-600 text-[11px] mt-1 font-medium">
                                    {{ editErrors.kode_fakultas }}
                                </p>
                            </div>
                        </div>

                        <!-- Tombol Aksi Bawah -->
                        <div class="pt-3 border-t border-gray-100 flex items-center justify-end gap-2">
                            <button
                                type="button"
                                @click="closeEditUserModal"
                                :disabled="isSubmitting"
                                class="px-3.5 py-2 text-xs font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors cursor-pointer disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="isSubmitting"
                                class="px-4 py-2 text-xs font-semibold text-white bg-[#0D542B] hover:bg-[#08381c] rounded-lg transition-colors cursor-pointer flex items-center gap-1.5 disabled:opacity-50 shadow-xs"
                            >
                                <svg v-if="isSubmitting" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                </svg>
                                <span>{{ isSubmitting ? 'Menyimpan...' : 'Simpan Perubahan' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Modal Checklist Sinkronisasi Akun Mahasiswa Lulusan -->
        <Teleport to="body">
            <div
                v-if="isSyncModalOpen"
                class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
                @click.self="closeSyncModal"
            >
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-4xl border border-gray-200 overflow-hidden flex flex-col max-h-[90vh]">
                    <!-- Header Modal -->
                    <div class="px-6 py-4 bg-[#0D542B] text-white flex items-center justify-between border-b border-emerald-900/40">
                        <div>
                            <h3 class="text-base font-bold text-white tracking-tight">
                                Sinkronisasi Akun Mahasiswa Lulusan
                            </h3>
                            <p class="text-xs text-emerald-100/90 mt-0.5">
                                Pilih mahasiswa dari Data Akademik untuk dibuatkan akun pengguna dan profil biodata alumni.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="closeSyncModal"
                            class="text-white/70 hover:text-white p-1 rounded-lg hover:bg-white/10 transition-colors text-lg leading-none cursor-pointer"
                            aria-label="Tutup"
                        >
                            &times;
                        </button>
                    </div>

                    <!-- Toolbar Pencarian & Filter di dalam Modal -->
                    <div class="px-6 py-3 bg-gray-50 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                        <div class="flex items-center gap-3 flex-wrap flex-1">
                            <input
                                v-model="candidateSearch"
                                type="text"
                                placeholder="Cari NIM, nama, atau prodi..."
                                class="px-3 py-1.5 border border-gray-300 rounded-lg text-xs w-60 bg-white text-gray-900 focus:outline-none focus:ring-1 focus:ring-[#0D542B]"
                            />

                            <select
                                v-model="candidateFilterYear"
                                class="px-3 py-1.5 border border-gray-300 rounded-lg text-xs bg-white text-gray-700 font-medium"
                            >
                                <option value="all">Semua Tahun Lulus</option>
                                <option v-for="yr in candidateYears" :key="yr" :value="yr">
                                    Tahun {{ yr }}
                                </option>
                            </select>
                        </div>

                        <div class="text-xs text-gray-600 font-medium">
                            Terpilih <span class="font-bold text-[#0D542B]">{{ selectedCandidateNims.length }}</span> dari {{ unsynced_candidates?.length || 0 }} mahasiswa
                        </div>
                    </div>

                    <!-- Tabel Daftar Calon Mahasiswa Lulusan -->
                    <div class="overflow-y-auto flex-1 p-6">
                        <div class="border border-gray-200 rounded-xl overflow-hidden shadow-2xs">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-gray-100 text-gray-800 font-semibold border-b border-gray-300 text-[11px] sticky top-0 z-10">
                                    <tr>
                                        <th class="p-3 w-10 text-center border-r border-gray-200">
                                            <input
                                                type="checkbox"
                                                :checked="isAllCandidatesSelected"
                                                @change="toggleSelectAllCandidates"
                                                class="rounded border-gray-300 text-[#0D542B] focus:ring-[#0D542B] cursor-pointer"
                                            />
                                        </th>
                                        <th class="px-3 py-2.5 border-r border-gray-200">NIM</th>
                                        <th class="px-3 py-2.5 border-r border-gray-200">Nama Lengkap</th>
                                        <th class="px-3 py-2.5 border-r border-gray-200">Program Studi</th>
                                        <th class="px-3 py-2.5 text-center border-r border-gray-200">Tahun Lulus</th>
                                        <th class="px-3 py-2.5 text-center">Tanggal Lahir</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 bg-white">
                                    <tr v-if="filteredCandidates.length === 0">
                                        <td colspan="6" class="p-8 text-center text-gray-400 italic">
                                            Tidak ada data mahasiswa yang sesuai dengan pencarian atau filter tahun.
                                        </td>
                                    </tr>
                                    <tr
                                        v-for="c in filteredCandidates"
                                        :key="c.nim"
                                        @click="toggleCandidate(c.nim)"
                                        :class="[
                                            'transition-colors cursor-pointer',
                                            selectedCandidateNims.includes(c.nim) ? 'bg-emerald-50/60 hover:bg-emerald-50' : 'hover:bg-gray-50'
                                        ]"
                                    >
                                        <td class="p-3 text-center border-r border-gray-200" @click.stop>
                                            <input
                                                type="checkbox"
                                                :value="c.nim"
                                                v-model="selectedCandidateNims"
                                                class="rounded border-gray-300 text-[#0D542B] focus:ring-[#0D542B] cursor-pointer"
                                            />
                                        </td>
                                        <td class="px-3 py-2.5 font-mono font-bold text-gray-900 border-r border-gray-200">
                                            {{ c.nim }}
                                        </td>
                                        <td class="px-3 py-2.5 font-medium text-gray-900 border-r border-gray-200">
                                            {{ c.nama }}
                                        </td>
                                        <td class="px-3 py-2.5 text-gray-700 border-r border-gray-200">
                                            {{ c.prodi_nama }}
                                        </td>
                                        <td class="px-3 py-2.5 text-center font-bold text-gray-800 border-r border-gray-200">
                                            {{ c.tahun_lulus }}
                                        </td>
                                        <td class="px-3 py-2.5 text-center text-gray-600 font-mono text-[11px]">
                                            {{ c.tanggal_lahir || '-' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Footer Modal Aksi -->
                    <div class="px-6 py-3.5 bg-gray-50 border-t border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                        <div class="text-[11px] text-gray-500">
                            Akun baru akan dibuatkan username sesuai NIM dengan password awal berupa tanggal lahir (ddmmyyyy).
                        </div>
                        <div class="flex items-center gap-2 self-end sm:self-center">
                            <button
                                type="button"
                                @click="closeSyncModal"
                                class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-100 transition-colors font-medium cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="submitSyncCandidates"
                                :disabled="isSyncing || selectedCandidateNims.length === 0"
                                class="px-4 py-2 bg-[#0D542B] text-white rounded-lg hover:bg-[#0a4222] transition-colors font-semibold shadow-xs disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <span v-if="isSyncing">Memproses...</span>
                                <span v-else>Sinkronkan ({{ selectedCandidateNims.length }} Terpilih)</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
