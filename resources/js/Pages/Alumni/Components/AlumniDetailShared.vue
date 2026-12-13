<!--
  Project: SERU (Sistem Ekosistem Rekam Jejak Alumni) - Tracer Study Universitas Kristen Duta Wacana (UKDW)
  Folder: resources/js/Pages/Alumni/Components/
  File: AlumniDetailShared.vue
  Deskripsi: Komponen bersama audit kelengkapan profil, kuesioner universitas, kuesioner prodi, evaluasi atasan, dan sinkronisasi LinkedIn untuk seluruh peran (Super Admin, Fakultas, Prodi, Biro 3).
-->
<script setup>
// Logika komponen detail alumni lintas peran untuk navigasi tab audit profil, kuesioner, evaluasi atasan, dan LinkedIn.
import { Head, Link } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AdminSidebar from '@/components/AdminSidebar.vue';

// Sub-komponen modular untuk setiap tab audit alumni
import AlumniStepper from '@/components/AlumniAudit/AlumniStepper.vue';
import TabProfil from '@/components/AlumniAudit/TabProfil.vue';
import TabKuesionerUniv from '@/components/AlumniAudit/TabKuesionerUniv.vue';
import TabKuesionerProdi from '@/components/AlumniAudit/TabKuesionerProdi.vue';
import TabEvaluasiAtasan from '@/components/AlumniAudit/TabEvaluasiAtasan.vue';
import TabLinkedin from '@/components/AlumniAudit/TabLinkedin.vue';

// Properti data alumni, hasil evaluasi, referensi wilayah, serta data LinkedIn dari server.
// Dikirim oleh controller detail alumni (`DetailAlumniSuperAdminController`, `DetailAlumniFakultasController`,
// `DaftarAlumniProdiController`, atau `DetailAlumniController`) via `UnifiedDetailAlumniService` & `AdminAlumniProfileService`.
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
    // Judul peran yang tampil di header/title halaman.
    roleTitle: {
        type: String,
        default: 'Super Administrator',
    },
    // Prefix URL rute sesuai peran (`superadmin`, `fakultas`, `prodi`, `biro3`) untuk kembali ke direktori atau aksi edit.
    prefix: {
        type: String,
        default: 'superadmin',
    },
    // Menandai detail yang dibuka dari analitik lintas fakultas tanpa hak perubahan (mode baca-saja).
    readonly: {
        type: Boolean,
        default: false,
    },
    // Data program studi aktif (bila role `admin_prodi`).
    prodi: {
        type: Object,
        default: null,
    },
    // Data fakultas aktif (bila role `admin_fakultas`).
    fakultas: {
        type: Object,
        default: null,
    },
    // Model `Biodata` alumni beserta relasi `dataAkademik`, `prodi`, `perusahaan`, `atasan`.
    alumni: {
        type: Object,
        required: true,
    },
    // Ringkasan audit kelengkapan tracer study dari `KelengkapanTracerService`:
    // `{ profile: { is_complete, percentage, filled_count, total_fields, missing_fields }, questionnaire: { ... } }`.
    evaluasi: {
        type: Object,
        required: true,
    },
    // Struktur section & pertanyaan Kuesioner Universitas (target `'univ'`) beserta jawaban alumni.
    sections: {
        type: Array,
        default: () => [],
    },
    // Struktur section & pertanyaan Kuesioner Khusus Program Studi (target `'prodi'`).
    prodiSections: {
        type: Array,
        default: () => [],
    },
    // Ringkasan kelengkapan Kuesioner Program Studi (`is_complete`, `percentage`, `answered_count`, `total_questions`).
    prodiEvaluasi: {
        type: Object,
        default: () => ({
            is_complete: false,
            percentage: 0,
            answered_count: 0,
            total_questions: 0,
        }),
    },
    // Payload flat seluruh field profil dari `AdminAlumniProfileService::buildFormData()` (sumber `v_alumni_profile_summary`).
    formData: {
        type: Object,
        default: () => ({}),
    },
    // Daftar seluruh provinsi dari tabel `propinsi` untuk dropdown alamat & perusahaan.
    provinces: {
        type: Array,
        default: () => [],
    },
    // Daftar kabupaten/kota dari tabel `kabupaten`.
    kabupatens: {
        type: Array,
        default: () => [],
    },
    // Daftar master perusahaan terverifikasi dari tabel `perusahaan`.
    companies: {
        type: Array,
        default: () => [],
    },
    // Daftar master negara dari tabel `ref_negara`.
    negaras: {
        type: Array,
        default: () => [],
    },
    // Opsi dropdown referensi (`jenis_perusahaan`, `skala`, `posisi_jabatan`, dll.) dari `AdminAlumniProfileService::getRefOptions()`.
    refOptions: {
        type: Object,
        default: () => ({}),
    },
    // Daftar pertanyaan dinamis profil dari `KuesionerSyncService::getDynamicProfileQuestions()`.
    profileQuestions: {
        type: Array,
        default: () => [],
    },
    // Peta konfigurasi status wajib/opsional tiap field profil dari `AdminAlumniProfileService::getProfileQuestionConfigs()`.
    profileQuestionConfigs: {
        type: Object,
        default: () => ({}),
    },
    // Hasil scraping LinkedIn terbaru dari tabel `linkedin_sync_results`.
    linkedinSyncResult: {
        type: Object,
        default: null,
    },
    // Pemetaan perbandingan field LinkedIn vs profil database dari `LinkedinTraceHelper`.
    linkedinTraceMapping: {
        type: Array,
        default: () => [],
    },
    // Riwayat seluruh penarikan & review LinkedIn alumni dari tabel `linkedin_sync_results`.
    linkedinHistory: {
        type: Array,
        default: () => [],
    },
    // Data evaluasi atasan terakhir dari tabel `evaluasi_atasan` beserta relasi `respons`.
    evaluasiAtasan: {
        type: Object,
        default: null,
    },
    // Daftar butir pertanyaan evaluasi pengguna lulusan dari `UnifiedDetailAlumniService::getPertanyaanEvaluasiAtasan()` (tabel `kuesioner_pertanyaan`).
    pertanyaanEvaluasiAtasan: {
        type: Array,
        default: () => [],
    },
});

// Urutan Tab Utama: 'profil', 'kuesioner', 'kuesioner_prodi', 'evaluasi_atasan', 'linkedin'
const initialTab = (typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('tab')) || 'profil';
// State untuk menyimpan nama tab audit alumni yang sedang aktif dibuka.
const activeMainTab = ref(['profil', 'kuesioner', 'kuesioner_prodi', 'evaluasi_atasan', 'linkedin'].includes(initialTab) ? initialTab : 'profil');

// Sinkronisasi query param URL saat tab berganti tanpa reload halaman
watch(activeMainTab, (newTab) => {
    if (typeof window !== 'undefined') {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', newTab);
        window.history.replaceState({}, '', url.toString());
    }
});

// Konfigurasi Navigasi Stepper
const stepperTabs = computed(() => {
    const list = [
        {
            id: 'profil',
            title: 'Detail Profil',
            subtitle: 'Data Pribadi & Akademik',
            isComplete: !!props.evaluasi?.profile?.is_complete,
            statusText: props.evaluasi?.profile?.is_complete 
                ? 'Lengkap (100%)' 
                : `${props.evaluasi?.profile?.percentage || 0}% Terisi`,
        },
        {
            id: 'kuesioner',
            title: 'Kuesioner Universitas',
            subtitle: 'Wajib Dikti',
            isComplete: !!props.evaluasi?.questionnaire?.is_complete,
            statusText: props.evaluasi?.questionnaire?.is_complete 
                ? 'Lengkap (100%)' 
                : `${props.evaluasi?.questionnaire?.mandatory_percentage || 0}% Wajib`,
        },
    ];

    if (props.alumni?.kode_prodi) {
        list.push({
            id: 'kuesioner_prodi',
            title: 'Kuesioner Prodi',
            subtitle: props.alumni.prodi?.nama_prodi || 'Program Studi',
            isComplete: !!props.prodiEvaluasi?.is_complete,
            statusText: props.prodiEvaluasi?.is_complete 
                ? 'Lengkap (100%)' 
                : `${props.prodiEvaluasi?.percentage || 0}% Terisi`,
        });
    }

    list.push({
        id: 'evaluasi_atasan',
        title: 'Evaluasi Atasan',
        subtitle: 'Pengguna Lulusan',
        isComplete: !!props.evaluasiAtasan?.is_submitted,
        statusText: props.evaluasiAtasan?.is_submitted 
            ? 'Sudah Diisi' 
            : (props.evaluasiAtasan ? 'Pending' : 'Belum Ada'),
    });

    list.push({
        id: 'linkedin',
        title: 'Hasil LinkedIn',
        subtitle: 'Audit Rekam Karier',
        isComplete: !!props.linkedinSyncResult,
        statusText: props.linkedinSyncResult 
            ? `${props.linkedinTraceMapping?.length || 0} Data Terlacak` 
            : 'Belum Ada Data',
    });

    return list;
});

// Helper Semester & Yudisium
const semesterKelulusan = computed(() => {
    return props.alumni?.data_akademik?.tahun_akademik_lulus || props.alumni?.tahun_lulus || '-';
});

// Mengambil status proses yudisium alumni dari data akademik.
const statusYudisium = computed(() => {
    return props.alumni?.data_akademik?.yudisium?.proses_yudisium || 'Lulus';
});

// Menentukan apakah halaman diakses oleh peran Super Admin.
const isSuperAdminRole = computed(() => {
    return props.role === 'superadmin' || props.prefix === 'superadmin';
});
</script>

<template>
    <Head :title="`Detail Mahasiswa - ${alumni.data_akademik?.nama || alumni.nim} - ${roleTitle}`" />

    <div class="min-h-screen bg-[#f8fafc] text-gray-800 font-sans flex overscroll-none min-w-[1280px]">
        <!-- Sidebar Terpadu dengan Kontrak Peran -->
        <AdminSidebar :user="user" :role="role" :prodi="prodi" :fakultas="fakultas" />

        <!-- Area Konten Utama -->
        <div class="flex-1 flex flex-col min-w-0 lg:pl-72 overscroll-none">
            
            <!-- Header Solid Hijau Resmi UKDW #0D542B -->
            <header class="admin-page-header bg-[#0D542B] text-white py-6 px-4 sm:px-6 lg:px-8 border-b border-[#0A4322]">
                <div class="w-full">
                    <div class="flex items-center gap-2 text-xs text-white/80 font-medium mb-3">
                        <Link :href="`/${prefix}/dashboard`" class="hover:underline">Dashboard</Link>
                        <span>/</span>
                        <Link :href="`/${prefix}/alumni`" class="hover:underline">Data Alumni</Link>
                        <span>/</span>
                        <span class="text-white font-bold">Detail Mahasiswa</span>
                    </div>

                    <!-- Penanda konteks baca-saja untuk detail lintas fakultas. -->
                    <div v-if="readonly" class="mb-4 rounded-lg border border-white/30 bg-white/10 px-3 py-2 text-xs font-semibold text-white">
                        Mode baca saja — alumni berada di luar lingkup fakultas Anda.
                    </div>

                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-5">
                        <div class="flex items-center gap-4">
                            <!-- Avatar Foto Profil Alumni -->
                            <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl overflow-hidden border-2 border-white/30 shadow-md bg-white/10 shrink-0 flex items-center justify-center">
                                <img 
                                    v-if="formData.foto || alumni.foto" 
                                    :src="formData.foto || alumni.foto" 
                                    :alt="alumni.data_akademik?.nama || alumni.user?.name" 
                                    class="w-full h-full object-cover object-top"
                                />
                                <span v-else class="text-white font-black text-2xl">
                                    {{ (alumni.data_akademik?.nama || alumni.user?.name || 'A').charAt(0) }}
                                </span>
                            </div>

                            <div>
                                <!-- Badges Header Solid UKDW -->
                                <div class="flex flex-wrap items-center gap-2.5 mb-2">
                                    <span class="px-3.5 py-1 bg-[#FDC700] text-black font-bold text-xs rounded-full">
                                        Yudisium: {{ statusYudisium }}
                                    </span>
                                    <span class="px-3.5 py-1 bg-black/20 text-white font-medium text-xs rounded-full">
                                        Periode: {{ semesterKelulusan }}
                                    </span>
                                    <span 
                                        class="px-3.5 py-1 text-xs font-bold rounded-full"
                                        :class="evaluasi.is_complete ? 'bg-white text-[#0D542B]' : 'bg-[#FDC700] text-black'"
                                    >
                                        Status Tracer: {{ evaluasi.status }}
                                    </span>
                                </div>

                                <h1 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight">
                                    {{ alumni.data_akademik?.nama || alumni.user?.name || 'Mahasiswa UKDW' }}
                                </h1>
                                
                                <p class="text-white/90 text-xs sm:text-sm mt-1 font-medium">
                                    NIM: <span class="font-mono font-bold text-white">{{ alumni.nim }}</span> &bull; 
                                    Program Studi: <span class="font-semibold text-white">{{ alumni.prodi?.nama_prodi || '-' }}</span>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 shrink-0 flex-wrap">
                            <a
                                v-if="!readonly"
                                :href="`/${prefix}/alumni/${alumni.id}/export-excel`"
                                class="inline-flex items-center gap-2 px-5 py-2.5 bg-[#FDC700] hover:bg-[#e5b400] text-black text-xs font-extrabold rounded-xl transition-all shadow-sm cursor-pointer"
                                title="Download seluruh butir pertanyaan & jawaban mahasiswa ini ke file Excel (CSV)"
                            >
                                <svg class="w-4 h-4 text-black" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                <span>Download Excel (CSV)</span>
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Main Content Area -->
            <main class="admin-page-main w-full px-4 sm:px-6 lg:px-8 py-6 space-y-6 pb-16">

                <!-- Navigasi Stepper Tahapan Audit Alumni Terpadu -->
                <AlumniStepper :tabs="stepperTabs" v-model="activeMainTab" />

                <!-- ============================================================= -->
                <!-- 1. TAB DETAIL PROFIL ALUMNI                                   -->
                <!-- ============================================================= -->
                <TabProfil 
                    v-show="activeMainTab === 'profil'"
                    :alumni="alumni"
                    :form-data="formData"
                    :provinces="provinces"
                    :kabupatens="kabupatens"
                    :negaras="negaras"
                    :companies="companies"
                    :ref-options="refOptions"
                    :profile-questions="profileQuestions"
                    :profile-question-configs="profileQuestionConfigs"
                    :evaluasi-atasan="evaluasiAtasan"
                    :update-route="`/${prefix}/alumni/${alumni.id}/profile`"
                    :readonly="readonly"
                />

                <!-- ============================================================= -->
                <!-- 2. TAB KUESIONER UNIVERSITAS                                  -->
                <!-- ============================================================= -->
                <TabKuesionerUniv 
                    v-show="activeMainTab === 'kuesioner'"
                    :sections="sections"
                    :evaluasi="evaluasi"
                />

                <!-- ============================================================= -->
                <!-- 3. TAB KUESIONER PROGRAM STUDI                                -->
                <!-- ============================================================= -->
                <TabKuesionerProdi 
                    v-show="activeMainTab === 'kuesioner_prodi'"
                    :alumni="alumni"
                    :prodi-sections="prodiSections"
                    :prodi-evaluasi="prodiEvaluasi"
                />

                <!-- ============================================================= -->
                <!-- 4. TAB EVALUASI ATASAN (PENGGUNA LULUSAN)                     -->
                <!-- ============================================================= -->
                <TabEvaluasiAtasan 
                    v-show="activeMainTab === 'evaluasi_atasan'"
                    :alumni="alumni"
                    :evaluasi-atasan="evaluasiAtasan"
                    :pertanyaan-evaluasi-atasan="pertanyaanEvaluasiAtasan"
                />

                <!-- ============================================================= -->
                <!-- 5. TAB HASIL SINKRONISASI & AUDIT LINKEDIN                    -->
                <!-- ============================================================= -->
                <TabLinkedin 
                    v-show="activeMainTab === 'linkedin'"
                    :alumni="alumni"
                    :linkedin-sync-result="linkedinSyncResult"
                    :linkedin-trace-mapping="linkedinTraceMapping"
                    :linkedin-history="linkedinHistory"
                    :is-super-admin="isSuperAdminRole"
                    :readonly="readonly"
                />

            </main>
        </div>
    </div>
</template>

