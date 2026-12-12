<script setup>
/**
 * Panel visualisasi analitik universitas bertindak sebagai Hub Index.
 *
 * Mengarahkan pemilihan indikator ke 16 komponen kategori visualisasi terpisah,
 * menjaga konsistensi state seleksi cross-filter, serta mode heatmap jumlah/persentase.
 */
import { computed, defineAsyncComponent, onErrorCaptured, ref, watch } from 'vue';

// Kategori grafik dimuat saat dipilih agar ECharts tidak membebani navigasi awal.
const ResponseRate = defineAsyncComponent(() => import('./categories/01_ResponseRate.vue'));
// Komponen grafik metode pembelajaran yang dimuat secara dinamis.
const LearningMethods = defineAsyncComponent(() => import('./categories/02_LearningMethods.vue'));
// Komponen grafik waktu mulai mencari kerja yang dimuat secara dinamis.
const JobSearchStart = defineAsyncComponent(() => import('./categories/03_JobSearchStart.vue'));
// Komponen grafik metode pencarian kerja yang dimuat secara dinamis.
const JobSearchMethods = defineAsyncComponent(() => import('./categories/04_JobSearchMethods.vue'));
// Komponen grafik masa tunggu kerja yang dimuat secara dinamis.
const WaitTime = defineAsyncComponent(() => import('./categories/05_WaitTime.vue'));
// Komponen grafik pipeline lamaran kerja yang dimuat secara dinamis.
const ApplicationPipeline = defineAsyncComponent(() => import('./categories/06_ApplicationPipeline.vue'));
// Komponen grafik status pekerjaan alumni yang dimuat secara dinamis.
const EmploymentStatus = defineAsyncComponent(() => import('./categories/07_EmploymentStatus.vue'));
// Komponen grafik aktivitas pencarian kerja yang dimuat secara dinamis.
const JobSearchActivity = defineAsyncComponent(() => import('./categories/08_JobSearchActivity.vue'));
// Komponen grafik jenis tempat kerja yang dimuat secara dinamis.
const WorkplaceType = defineAsyncComponent(() => import('./categories/09_WorkplaceType.vue'));
// Komponen grafik studi lanjut alumni yang dimuat secara dinamis.
const FurtherStudy = defineAsyncComponent(() => import('./categories/10_FurtherStudy.vue'));
// Komponen grafik perbandingan gaji terhadap UMP yang dimuat secara dinamis.
const SalaryVsUmp = defineAsyncComponent(() => import('./categories/11_SalaryVsUmp.vue'));
// Komponen grafik kesesuaian bidang kerja yang dimuat secara dinamis.
const FieldAlignment = defineAsyncComponent(() => import('./categories/12_FieldAlignment.vue'));
// Komponen grafik kesesuaian tingkat pendidikan yang dimuat secara dinamis.
const EducationAlignment = defineAsyncComponent(() => import('./categories/13_EducationAlignment.vue'));
// Komponen grafik alasan ketidaksesuaian pekerjaan yang dimuat secara dinamis.
const MismatchReasons = defineAsyncComponent(() => import('./categories/15_MismatchReasons.vue'));
// Komponen grafik kesenjangan kompetensi yang dimuat secara dinamis.
const CompetencyGap = defineAsyncComponent(() => import('./categories/16_CompetencyGap.vue'));
// Komponen grafik kelengkapan profil alumni yang dimuat secara dinamis.
const ProfileCompletion = defineAsyncComponent(() => import('./categories/17_ProfileCompletion.vue'));
// Komponen grafik sebaran lokasi kerja yang dimuat secara dinamis.
const WorkLocation = defineAsyncComponent(() => import('./categories/18_WorkLocation.vue'));
// Komponen grafik indikator IKU S1 kelulusan tepat waktu (AEE).
const IkuS1Aee = defineAsyncComponent(() => import('./categories/19_IkuS1Aee.vue'));
// Komponen grafik indikator IKU S1 capaian luaran (outcomes).
const IkuS1Outcomes = defineAsyncComponent(() => import('./categories/20_IkuS1Outcomes.vue'));
// Komponen grafik indikator IKU S1 bobot UMP.
const IkuS1UmpWeighted = defineAsyncComponent(() => import('./categories/21_IkuS1UmpWeighted.vue'));

// Kontrak properti data indikator aktif yang diteruskan dari GrafikUniv.vue (berasal dari TracerAnalyticsController@index / TracerAnalyticsService).
const props = defineProps({
    user: { type: Object, default: null }, // Data user login dari Inertia shared props (berisi id, role, kode_prodi, nama).
    chart: { type: Object, default: () => ({}) }, // Payload data grafik aktif dari backend (berisi type, title, subtitle, summary, series, records, methodology).
    selectedChart: { type: String, default: 'response_rate' }, // Key indikator aktif (misal 'response_rate', 'wait_time', 'salary_vs_ump').
    selectedYear: { type: String, default: '' }, // Filter tahun kelulusan aktif (contoh: '2024' atau 'ALL').
    availableUmpYears: { type: Array, default: () => [] }, // Daftar tahun UMP yang tersedia dari backend untuk komparasi gaji.
    selectedUmpYear: { type: String, default: '' }, // Tahun UMP yang sedang dipilih pada filter.
    selectedLabel: { type: String, default: '' }, // Label kategori yang sedang diklik untuk sinkronisasi cross-filter.
    loading: { type: Boolean, default: false }, // Status loading saat mengganti filter atau indikator.
});

// Event yang dipancarkan ke halaman induk (GrafikUniv.vue) untuk koordinasi filter global & tabel data.
const emit = defineEmits([
    'select-category',  // Dipicu saat elemen grafik/baris diklik untuk menyaring data responden (cross-filter).
    'select-province',  // Dipicu saat wilayah provinsi diklik pada peta sebaran lokasi kerja.
    'change-ump-year',  // Dipicu saat pengguna mengganti tahun acuan UMP pada indikator gaji.
    'show-data',        // Dipicu saat pengguna meminta berpindah ke tab Data Alumni.
    'show-methodology', // Dipicu saat pengguna meminta membuka rincian metodologi perhitungan.
]);

// Selection lokal untuk cross-filter, disinkronkan dengan prop selectedLabel
const selectedLabel = ref(props.selectedLabel || '');
// Mode tampilan heatmap analitik, yaitu jumlah responden ('count') atau persentase.
const heatmapMode = ref('count');
// Menyimpan pesan error apabila komponen grafik kategori gagal dimuat atau dirender.
const componentError = ref('');

// Memuat ulang halaman penuh jika terjadi perubahan build aset Vite pada peramban.
const reloadPage = () => {
    window.location.reload(); // Segarkan halaman agar browser mengunduh manifest aset terbaru.
};

// Menangkap error runtime/render komponen anak agar kegagalan grafik tidak berubah menjadi ruang kosong.
onErrorCaptured((error, _instance, info) => {
    const msg = String(error?.message || ''); // Ambil pesan error dalam bentuk string aman.
    // Deteksi error kegagalan fetch chunk JS dinamis (biasanya terjadi setelah deploy/build Vite baru).
    if (msg.includes('Failed to fetch dynamically imported module') || msg.includes('dynamically imported module') || msg.includes('Importing a module script failed')) {
        const lastReload = sessionStorage.getItem('vite_chunk_panel_reload'); // Cek timestamp reload terakhir untuk mencegah loop reload.
        const now = Date.now(); // Waktu saat ini dalam milidetik.
        if (!lastReload || now - parseInt(lastReload, 10) > 8000) {
            sessionStorage.setItem('vite_chunk_panel_reload', String(now)); // Catat waktu reload terbaru.
            window.location.reload(); // Muat ulang halaman otomatis satu kali.
            return false; // Hentikan propagasi error ke Vue global handler.
        }
    }

    componentError.value = `${msg || 'Kesalahan tidak diketahui'} (${info})`; // Simpan detail error untuk ditampilkan di banner UI.
    console.error('[AnalyticsChartsPanel] Gagal merender kategori grafik.', error); // Log error untuk debugging pengembang.
    return false; // Cegah error merobohkan seluruh pohon komponen halaman.
});

// Sinkronisasi bila props.selectedLabel berubah dari luar (misal klik kartu KPI atau reset dari GrafikUniv.vue).
watch(() => props.selectedLabel, (val) => {
    selectedLabel.value = val || ''; // Perbarui state seleksi lokal mengikuti prop induk.
});

// Registry pemetaan key indikator (GU01-GU21) ke komponen Vue kategori masing-masing.
const categoryComponents = {
    response_rate: ResponseRate,               // GU01: Partisipasi per Prodi.
    learning_methods: LearningMethods,         // GU05: Metode Pembelajaran.
    job_search_start: JobSearchStart,          // GU06: Waktu Mulai Mencari Kerja.
    job_search_methods: JobSearchMethods,      // GU07: Saluran Pencarian Kerja.
    wait_time: WaitTime,                       // GU08: Masa Tunggu Kerja.
    application_pipeline: ApplicationPipeline, // GU09: Pipeline Rekrutmen.
    employment_status: EmploymentStatus,       // GU10: Status Pekerjaan.
    job_search_activity: JobSearchActivity,    // GU11: Aktivitas Mencari Kerja.
    workplace_type: WorkplaceType,             // GU12: Sektor Tempat Kerja.
    further_study: FurtherStudy,               // GU13: Studi Lanjut.
    salary_vs_ump: SalaryVsUmp,                // GU14: Pendapatan vs 1,2x UMP.
    field_alignment: FieldAlignment,           // GU15: Keselarasan Horizontal.
    education_alignment: EducationAlignment,   // GU16: Keselarasan Vertikal.
    mismatch_reasons: MismatchReasons,         // GU17: Alasan Ketidaksesuaian.
    competency_gap: CompetencyGap,             // GU18: Gap Kompetensi.
    profile_completion: ProfileCompletion,     // Kelengkapan Profil.
    work_location: WorkLocation,               // Sebaran Lokasi Kerja.
    iku_s1_aee: IkuS1Aee,                      // GU02: AEE Kelulusan Tepat Waktu.
    iku_s1_outcomes: IkuS1Outcomes,            // GU03: Bobot IKU S1 per Kategori.
    iku_s1_ump_weighted: IkuS1UmpWeighted,     // GU04: Audit Pendapatan 1,2x UMP.
};

// Komponen aktif berdasarkan indikator yang dipilih di filter
const activeComponent = computed(() => categoryComponents[props.selectedChart] || ResponseRate);

// Pembersih label hasil klik dari informasi jumlah sampel seperti "(n=15)" dan baris baru.
const cleanLabel = (raw) => String(raw || '')
    .replace(/\s*\(n=\d+\)/gi, '') // Hapus sufiks "(n=angka)" agar cocok dengan nilai kategori record.
    .replace(/\n+/g, ' ') // Ubah newline menjadi spasi tunggal.
    .trim();

// Normalisasi parameter hasil klik pada elemen chart ECharts atau baris tabel data menjadi objek seleksi seragam.
const selectionFromParams = (params) => {
    // Jika parameter berupa string langsung, kembalikan objek sederhana dengan label bersih.
    if (typeof params === 'string') {
        const cleaned = cleanLabel(params);
        return { label: cleaned, name: cleaned };
    }
    // Ambil objek `data` di dalam params ECharts jika berbentuk objek (bukan array).
    const data = params?.data && typeof params.data === 'object' && !Array.isArray(params.data)
        ? params.data
        : {};
    // Tentukan label mentah dari prioritas field: label, category, target, name, atau prodi.
    const rawLabel = params?.label || data.category || data.target || data.name || data.prodi || params?.category || params?.name || '';
    const label = cleanLabel(rawLabel); // Bersihkan label dari anotasi jumlah sampel.

    return {
        ...data,
        ...params,
        label,
        series_name: params?.seriesName || params?.series_name || '', // Nama seri grafik (misal kategori stack).
        data_type: params?.dataType || params?.data_type || '',       // Tipe data ECharts (node/edge/dll).
    };
};

// Menangani klik elemen chart atau baris tabel, lalu memperbarui selection lokal dan memancarkan ke GrafikUniv.vue.
const selectPoint = (params) => {
    const selection = selectionFromParams(params); // Normalisasi objek hasil klik.
    if (!selection.label) return; // Abaikan jika tidak memiliki label yang valid.

    selectedLabel.value = selection.label; // Simpan label aktif secara lokal.
    emit('select-category', selection); // Teruskan ke GrafikUniv.vue untuk menyaring tabel responden.
};

// Mengembalikan filter seleksi lokal dan global ke kondisi kosong (menampilkan semua data).
const resetSelection = () => {
    selectedLabel.value = ''; // Kosongkan label terpilih lokal.
    emit('select-category', { label: '' }); // Beri tahu GrafikUniv.vue untuk menghapus filter kategori.
};

// Memantau pergantian indikator aktif; selalu mereset filter lokal dan mode heatmap ke awal.
watch(() => props.selectedChart, () => {
    selectedLabel.value = ''; // Reset label yang dipilih sebelumnya.
    heatmapMode.value = 'count'; // Kembalikan mode heatmap ke jumlah responden ('count').
});
</script>

<template>
    <div class="relative space-y-6">
        <!-- Error runtime atau peringatan pembaruan aset ditampilkan secara jelas dengan tombol pemulihan. -->
        <div v-if="componentError" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm" role="alert">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="min-w-0">
                    <h3 class="text-sm font-bold text-slate-900">Pembaruan aset sistem terdeteksi</h3>
                    <p class="mt-1 text-xs leading-relaxed text-slate-600">
                        Modul grafik baru telah diperbarui. Peramban memerlukan pemuatan ulang (refresh) untuk menampilkan visualisasi terbaru.
                    </p>
                    <p class="mt-2 text-[11px] font-mono text-slate-500 bg-slate-50 p-2 rounded border border-slate-100 max-w-2xl overflow-x-auto">{{ componentError }}</p>
                </div>
                <!-- Tombol pemulihan dengan memuat ulang halaman jika terjadi gagal muat modul -->
                <button
                    type="button"
                    @click="reloadPage"
                    class="shrink-0 rounded-lg bg-[#0D542B] px-4 py-2 text-xs font-bold text-white hover:bg-[#08381c] transition-colors cursor-pointer"
                >
                    Muat Ulang Halaman
                </button>
            </div>
        </div>

        <div v-else :class="{ 'opacity-60 pointer-events-none transition-opacity duration-200': loading }">
            <!-- Fallback menjaga area grafik tetap informatif saat chunk kategori diambil. -->
            <Suspense>
                <!-- Merender komponen kategori dinamis (01..21) dan meneruskan event interaksi ke GrafikUniv.vue -->
                <component
                    :is="activeComponent"
                    :chart="chart"
                    :user="user"
                    :selected-label="selectedLabel"
                    :selected-year="selectedYear"
                    :heatmap-mode="heatmapMode"
                    :available-ump-years="availableUmpYears"
                    :selected-ump-year="selectedUmpYear"
                    :loading="loading"
                    @select="selectPoint"
                    @reset="resetSelection"
                    @select-province="emit('select-province', $event)"
                    @change-ump-year="emit('change-ump-year', $event)"
                    @show-data="emit('show-data', $event)"
                />
                <template #fallback>
                    <div class="min-h-[420px] rounded-xl border border-slate-200 bg-white p-6" aria-live="polite" aria-busy="true">
                        <div class="h-5 w-48 animate-pulse rounded bg-slate-200"></div>
                        <div class="mt-6 h-[340px] animate-pulse rounded-lg bg-slate-100"></div>
                    </div>
                </template>
            </Suspense>
        </div>
    </div>
</template>
