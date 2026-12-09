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

// Kontrak properti data indikator aktif dari controller
const props = defineProps({
    user: { type: Object, default: null },
    chart: { type: Object, default: () => ({}) },
    selectedChart: { type: String, default: 'response_rate' },
    selectedYear: { type: String, default: '' },
    availableUmpYears: { type: Array, default: () => [] },
    selectedUmpYear: { type: String, default: '' },
    selectedLabel: { type: String, default: '' },
    loading: { type: Boolean, default: false },
});

// Event diteruskan ke halaman induk untuk koordinasi filter global
const emit = defineEmits(['select-category', 'select-province', 'change-ump-year', 'show-data', 'show-methodology']);

// Selection lokal untuk cross-filter, disinkronkan dengan prop selectedLabel
const selectedLabel = ref(props.selectedLabel || '');
// Mode tampilan heatmap analitik, yaitu jumlah responden ('count') atau persentase.
const heatmapMode = ref('count');
// Menyimpan pesan error apabila komponen grafik kategori gagal dimuat atau dirender.
const componentError = ref('');

// Memuat ulang halaman jika terjadi perubahan build aset pada peramban
const reloadPage = () => {
    window.location.reload();
};

// Menampilkan error setup komponen agar kegagalan grafik tidak berubah menjadi ruang kosong.
onErrorCaptured((error, _instance, info) => {
    const msg = String(error?.message || '');
    if (msg.includes('Failed to fetch dynamically imported module') || msg.includes('dynamically imported module') || msg.includes('Importing a module script failed')) {
        const lastReload = sessionStorage.getItem('vite_chunk_panel_reload');
        const now = Date.now();
        if (!lastReload || now - parseInt(lastReload, 10) > 8000) {
            sessionStorage.setItem('vite_chunk_panel_reload', String(now));
            window.location.reload();
            return false;
        }
    }

    componentError.value = `${msg || 'Kesalahan tidak diketahui'} (${info})`;
    console.error('[AnalyticsChartsPanel] Gagal merender kategori grafik.', error);
    return false;
});

// Sinkronisasi bila props.selectedLabel berubah dari luar (misal klik KPI card di atas)
watch(() => props.selectedLabel, (val) => {
    selectedLabel.value = val || '';
});

// Registry pemetaan key indikator ke komponen kategori terkait
const categoryComponents = {
    response_rate: ResponseRate,
    learning_methods: LearningMethods,
    job_search_start: JobSearchStart,
    job_search_methods: JobSearchMethods,
    wait_time: WaitTime,
    application_pipeline: ApplicationPipeline,
    employment_status: EmploymentStatus,
    job_search_activity: JobSearchActivity,
    workplace_type: WorkplaceType,
    further_study: FurtherStudy,
    salary_vs_ump: SalaryVsUmp,
    field_alignment: FieldAlignment,
    education_alignment: EducationAlignment,
    mismatch_reasons: MismatchReasons,
    competency_gap: CompetencyGap,
    profile_completion: ProfileCompletion,
    work_location: WorkLocation,
    iku_s1_aee: IkuS1Aee,
    iku_s1_outcomes: IkuS1Outcomes,
    iku_s1_ump_weighted: IkuS1UmpWeighted,
};

// Komponen aktif berdasarkan indikator yang dipilih di filter
const activeComponent = computed(() => categoryComponents[props.selectedChart] || ResponseRate);

// Pembersih label hasil klik dari informasi jumlah sampel seperti "(n=15)"
const cleanLabel = (raw) => String(raw || '')
    .replace(/\s*\(n=\d+\)/gi, '')
    .replace(/\n+/g, ' ')
    .trim();

// Normalisasi label hasil klik pada elemen chart atau tabel data
const selectionFromParams = (params) => {
    if (typeof params === 'string') {
        const cleaned = cleanLabel(params);
        return { label: cleaned, name: cleaned };
    }
    const data = params?.data && typeof params.data === 'object' && !Array.isArray(params.data)
        ? params.data
        : {};
    const rawLabel = params?.label || data.category || data.target || data.name || data.prodi || params?.category || params?.name || '';
    const label = cleanLabel(rawLabel);

    return {
        ...data,
        ...params,
        label,
        series_name: params?.seriesName || params?.series_name || '',
        data_type: params?.dataType || params?.data_type || '',
    };
};

// Klik chart atau baris tabel memperbarui selection
const selectPoint = (params) => {
    const selection = selectionFromParams(params);
    if (!selection.label) return;

    selectedLabel.value = selection.label;
    emit('select-category', selection);
};

// Reset selection mengembalikan filter lokal dan global
const resetSelection = () => {
    selectedLabel.value = '';
    emit('select-category', { label: '' });
};

// Pergantian indikator selalu mereset filter lokal
watch(() => props.selectedChart, () => {
    selectedLabel.value = '';
    heatmapMode.value = 'count';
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
