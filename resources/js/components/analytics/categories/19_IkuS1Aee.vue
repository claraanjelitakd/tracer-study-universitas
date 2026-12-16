<!-- Komponen Indikator IKU S1 AEE (Rasio Kelulusan Tepat Waktu Maks. 4 Tahun). -->
<script setup>
/**
 * Komponen Grafik Universitas GU02 - Indikator IKU S1 AEE (Rasio Kelulusan Tepat Waktu Maks. 4 Tahun).
 *
 * Jenis visualisasi & tab yang tersedia:
 * - Stacked Horizontal Bar Chart: Tab tunggal "AEE: Kelulusan Tepat Waktu (Maks. 4 Thn)"
 *   beserta tabel ringkasan per program studi dan tabel drill-down mahasiswa S1.
 *
 * Inti perhitungan:
 * - Data merupakan read-model lulusan S1 dari backend (`series`, `records`, `summary`).
 * - Rumus AEE Realisasi per prodi = (lulusan tepat waktu <= 4 tahun / total lulusan eligible atau denominator) * 100%.
 * - Status capaian dibandingkan terhadap ambang target universitas (`status_target`, default 60%):
 *   Hijau (>= target), Kuning (75% - <100% target), Merah (<75% target).
 * - Panjang batang horizontal merepresentasikan total denominator lulusan, dengan segmen merah
 *   (> 4 tahun) di kiri dan segmen hijau (<= 4 tahun) di kanan beserta persentase di dalam batang.
 */
// Mengimpor computed (nilai reaktif otomatis) dan ref (state lokal untuk tombol urutan) dari Vue.
import { computed, ref } from 'vue';
// Mengimpor kontainer tab terpadu yang menangani render grafik ECharts, tabel, dan klik drill-down.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor baseOption (template dasar ECharts) dan formatter angka/persentase dari analyticsChartOptions.js.
import { baseOption, formatNumber, formatPercentage } from '../analyticsChartOptions';

// Mendefinisikan props yang dikirim komponen induk analitik.
const props = defineProps({
    // Objek data indikator AEE dari backend berisi series (per prodi), records (mahasiswa S1), dan summary.
    chart: { type: Object, default: () => ({}) },
    // Nama program studi yang sedang dipilih user untuk efek sorot batang.
    selectedLabel: { type: String, default: '' },
    // Status loading saat data sedang diambil dari server.
    loading: { type: Boolean, default: false },
});

// Mendefinisikan event klik 'select' (pilih prodi/batang) dan 'reset' (hapus pilihan) ke komponen induk.
const emit = defineEmits(['select', 'reset']);

// Mengambil array series rasio kelulusan per program studi dari payload backend.
const series = computed(() => props.chart?.series || []);
// Mengambil array records mahasiswa S1 individu untuk tabel drill-down saat batang diklik.
const records = computed(() => props.chart?.records || []);
// Mengambil objek summary capaian AEE tingkat universitas dari backend.
const summary = computed(() => props.chart?.summary || {});

// State lokal untuk urutan batang: false = persentase tertinggi di atas, true = terendah di atas (diubah via tombol klik).
const sortAsc = ref(false);

// Mengambil target capaian AEE dari summary backend (default 60% jika tidak dikirim) agar tidak hardcode.
const statusTarget = computed(() => Number(summary.value.status_target || 60));

// Fungsi helper penentu warna dan label status capaian berdasarkan persentase kelulusan tepat waktu.
const getStatus = (percentage) => {
    // Jika persentase >= target universitas, status Hijau (#0D542B).
    if (percentage >= statusTarget.value) {
        return { key: 'green', label: 'Hijau: >= Target', color: '#0D542B' };
    }

    // Jika persentase minimal 75% dari target, status Kuning/Amber (#D97706).
    if (percentage >= statusTarget.value * 0.75) {
        return { key: 'yellow', label: 'Kuning: 75%-<100% Target', color: '#D97706' };
    }

    // Jika di bawah 75% target, status Merah (#DC2626).
    return { key: 'red', label: 'Merah: <75% Target', color: '#DC2626' };
};

// Memetakan series dari backend menjadi baris siap pakai untuk grafik dan tabel, lalu mengurutkannya sesuai sortAsc.
const chartRows = computed(() => [...series.value]
    .map((item) => {
        return {
            ...item,
            // Jumlah lulusan S1 yang masuk perhitungan denominator dari field eligible backend.
            denominator: Number(item.eligible || 0),
            // Jumlah mahasiswa yang lulus tepat waktu (<= 4 tahun) dari field on_time backend.
            onTime: Number(item.on_time || 0),
            // Jumlah mahasiswa yang lulus melewati 4 tahun dari field late backend.
            late: Number(item.late || 0),
            // Persentase realisasi AEE dari field aee_realization backend.
            percentage: Number(item.aee_realization || 0),
            // Objek status warna dan label dari backend (status_key, status_label, status_color).
            status: {
                key: item.status_key,
                label: item.status_label,
                color: item.status_color,
            },
        };
    })
    // Mengurutkan berdasarkan persentase AEE; jika seri sama, urutkan berdasarkan jumlah denominator.
    .sort((left, right) => {
        // Selisih persentase AEE antara dua prodi sesuai arah urutan (sortAsc).
        const percentageDifference = sortAsc.value
            ? left.percentage - right.percentage
            : right.percentage - left.percentage;

        return percentageDifference || (sortAsc.value
            ? left.denominator - right.denominator
            : right.denominator - left.denominator);
    }));

// Computed utama yang menyusun seluruh konfigurasi ECharts untuk grafik stacked bar horizontal AEE.
const chartOption = computed(() => {
    // Mengambil baris prodi yang sudah diurutkan.
    const rows = chartRows.value;
    // Mencari nilai denominator terbesar untuk menentukan batas kanan sumbu X.
    const maxDenominator = Math.max(...rows.map((item) => item.denominator), 0);
    // Membulatkan batas sumbu X ke kelipatan 10 terdekat (minimal 10) agar angka sumbu rapi.
    const axisMax = Math.max(10, Math.ceil(maxDenominator / 10) * 10);
    // Definisi 2 segmen batang bertumpuk: kiri = belum tepat waktu (merah), kanan = tepat waktu (hijau).
    // Kalau mau ganti warna batang merah/hijau atau teks legendanya, edit properti color/label di dua baris ini.
    const segmentDefinitions = [
        { key: 'late', valueKey: 'late', label: 'Merah: Belum Tepat Waktu (> 4 Thn)', color: '#DC2626', stackOrder: 0 },
        { key: 'on_time', valueKey: 'onTime', label: 'Hijau: Tepat Waktu (<= 4 Thn)', color: '#0D542B', stackOrder: 1 },
    ];

    return {
        // Mewarisi konfigurasi dasar ECharts (font, background putih, animasi, dan N valid).
        ...baseOption(rows.reduce((total, item) => total + item.denominator, 0)),
        // Mengunci palet warna tema agar normalizer global di analyticsChartOptions.js tidak menimpa warna merah/hijau.
        themePalette: segmentDefinitions.map((item) => item.color),
        // Mengosongkan graphic bawaan agar tidak tumpang tindih dengan toolbar HTML di atas grafik.
        graphic: [],
        // Menyembunyikan legend bawaan ECharts karena legenda sudah dibuat khusus dengan HTML di slot #before-chart.
        legend: { show: false },
        // Mengatur jarak area plot terhadap tepi kanvas; containLabel: true mencegah nama prodi terpotong.
        grid: { left: 24, right: 72, top: 24, bottom: 46, containLabel: true },
        // Konfigurasi sumbu X (horizontal) untuk menampilkan jumlah mahasiswa dalam satuan orang.
        xAxis: {
            // Tipe nilai numerik kontinu.
            type: 'value',
            // Mulai dari 0 mahasiswa.
            min: 0,
            // Batas atas otomatis hasil pembulatan kelipatan 10.
            max: axisMax,
            // Judul sumbu X di bagian bawah tengah.
            name: 'Jumlah mahasiswa (orang)',
            // Posisi judul sumbu di tengah.
            nameLocation: 'middle',
            // Jarak judul sumbu dari garis sumbu X (dalam piksel).
            nameGap: 28,
            // Warna dan ukuran font angka pada sumbu X.
            axisLabel: { color: '#64748B', fontSize: 11 },
            // Garis bantu vertikal putus-putus abu-abu lembut.
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Konfigurasi sumbu Y (vertikal) untuk menampilkan daftar nama Program Studi.
        yAxis: {
            // Tipe kategori (teks nama prodi).
            type: 'category',
            // Dibalik agar baris indeks 0 (peringkat teratas) tampil di posisi paling atas.
            inverse: true,
            // Daftar label prodi sesuai urutan chartRows.
            data: rows.map((item) => item.nama_prodi),
            // Batas lebar label prodi 180px; jika lebih panjang akan dipotong dengan elipsis (...).
            axisLabel: { color: '#334155', width: 180, overflow: 'truncate' },
            // Menyembunyikan garis kecil (tick) di sebelah nama prodi agar tampilan bersih.
            axisTick: { show: false },
        },
        // Konfigurasi kotak tooltip saat mouse diarahkan ke batang prodi.
        tooltip: {
            // Memicu tooltip berdasarkan sumbu (menampilkan ringkasan seluruh segmen prodi tersebut).
            trigger: 'axis',
            // Efek bayangan halus di belakang baris prodi yang disorot.
            axisPointer: { type: 'shadow' },
            // Fungsi pembentuk isi HTML tooltip: menampilkan nama prodi, realisasi AEE, jumlah terlambat, dan status target.
            formatter: (params) => {
                // Mengambil baris data prodi sesuai indeks batang yang disorot kursor.
                const item = rows[params?.[0]?.dataIndex];
                if (!item) return '';

                return `${item.nama_prodi}<br/>Realisasi AEE (&le; 4 Thn): ${formatPercentage(item.percentage)} (${item.onTime}/${item.denominator} mhs)<br/>Belum Tepat Waktu (&gt; 4 Thn): ${formatNumber(item.late, 0)} mhs<br/>Status target: ${item.status.label}`;
            },
        },
        // Daftar seri batang bertumpuk yang dibangun dari segmentDefinitions (late lalu on_time).
        series: [
            ...segmentDefinitions.map((definition) => ({
                // Nama seri sesuai label segmen.
                name: definition.label,
                // Tipe grafik batang.
                type: 'bar',
                // Nama grup tumpukan yang sama ('total') agar kedua segmen menumpuk dalam satu batang horizontal.
                stack: 'total',
                // Urutan tumpukan agar merah selalu di kiri (0) dan hijau di kanan (1).
                stackOrder: definition.stackOrder,
                // Ketebalan maksimal batang 26px; ubah angka ini jika ingin batang lebih tebal atau tipis.
                barMaxWidth: 26,
                // Gaya batang: warna sesuai definition.color dan opacity meredup jadi 0.22 jika prodi lain sedang dipilih.
                    itemStyle: {
                    color: definition.color,
                    opacity: (params) => {
                        // Mengambil data baris prodi untuk mengecek apakah prodi tersebut sedang dipilih.
                        const row = rows[params.dataIndex];
                        return !props.selectedLabel || props.selectedLabel === row?.nama_prodi ? 1 : 0.22;
                    },
                },
                // Label teks persentase dan rasio langsung di dalam segmen batang.
                label: {
                    // Menampilkan label di dalam batang.
                    show: true,
                    // Posisi teks di tengah dalam segmen batang.
                    position: 'inside',
                    // Sembunyikan label jika persentase < 8% agar tidak bertumpuk; tampilkan rasio lengkap hanya jika >= 28% agar teks tidak meluber keluar segmen sempit.
                    formatter: ({ data }) => {
                        if (!data?.value || data.percentage < 8) return '';

                        // Tampilkan rasio jumlah jika segmen cukup lebar (>= 28%), atau persentase saja jika segmen sempit.
                        return data.percentage >= 28
                            ? `${formatPercentage(data.percentage)} (${data.count}/${data.total})`
                            : `${formatPercentage(data.percentage)}`;
                    },
                    // Warna teks label putih (#FFFFFF) agar kontras di atas batang merah dan hijau.
                    color: '#FFFFFF',
                    // Tebal font bold (700) ukuran 10px.
                    fontWeight: 700,
                    fontSize: 10,
                },
                // Data tiap batang per prodi: menyimpan value, percentage, count, total, dan prodi untuk tooltip & klik.
                data: rows.map((item) => ({
                    name: item.nama_prodi,
                    category: definition.label,
                    value: item[definition.valueKey],
                    percentage: item.denominator > 0
                        ? Number(((item[definition.valueKey] / item.denominator) * 100).toFixed(1))
                        : 0,
                    count: item[definition.valueKey],
                    total: item.denominator,
                    prodi: item.nama_prodi,
                })),
            })),
        ],
    };
});

// Menyusun kolom dan baris tabel ringkasan numerik AEE per program studi.
const tableData = computed(() => ({
    columns: [
        { key: 'name', label: 'Program Studi' },
        { key: 'population', label: 'Populasi S1', align: 'right' },
        { key: 'eligible', label: 'Denominator (Lulus)', align: 'right' },
        { key: 'on_time', label: 'Tepat Waktu (<= 4 Thn)', align: 'right' },
        { key: 'not_on_time', label: 'Belum Tepat Waktu (> 4 Thn)', align: 'right' },
        { key: 'aee_realization', label: 'AEE Realisasi (%)', align: 'right' },
        { key: 'status', label: 'Status Capaian' },
    ],
    rows: chartRows.value.map((item) => ({
        name: item.nama_prodi,
        population: formatNumber(item.population, 0),
        eligible: formatNumber(item.denominator, 0),
        on_time: formatNumber(item.onTime, 0),
        not_on_time: formatNumber(item.late, 0),
        unidentified: formatNumber(item.unidentified, 0),
        aee_realization: formatPercentage(item.percentage),
        status: item.status.label,
    })),
}));

// Menyusun narasi ringkas "Kilas AEE S1" dari data summary universitas dan perbandingannya dengan target.
const analysis = computed(() => {
    // Persentase realisasi AEE tingkat universitas (lulusan <= 4 tahun / lulusan eligible).
    const realization = Number(summary.value.aee_realization || 0);
    // Jumlah total lulusan S1 yang lulus tepat waktu (<= 4 tahun).
    const onTime = Number(summary.value.on_time_count || 0);
    // Jumlah total lulusan S1 yang masuk denominator perhitungan AEE.
    const eligible = Number(summary.value.eligible_count || 0);
    // Capaian AEE PT (perbandingan realisasi terhadap target ideal).
    const aeePt = Number(summary.value.aee_pt || 0);
    // Nilai target ideal AEE (default 100%).
    const aeeIdeal = Number(summary.value.aee_ideal || 100);

    // Nilai ambang target universitas untuk penentuan status capaian (default 60%).
    const target = Number(statusTarget.value || 60);
    // Penanda boolean apakah realisasi universitas sudah memenuhi/melampaui target.
    const meetsTarget = realization >= target;
    // Selisih persentase kekurangan terhadap target jika belum tercapai (minimal 0).
    const gap = Math.max(target - realization, 0);
    // Kalimat ringkasan pemenuhan target untuk ditampilkan pada teks lead Kilas Indikator.
    const targetPhrase = meetsTarget
        ? `memenuhi target universitas ${formatPercentage(target)}`
        : `belum mencapai target universitas ${formatPercentage(target)} (selisih ${formatPercentage(gap)})`;

    return {
        title: 'Kilas AEE S1: Rasio Kelulusan Tepat Waktu (Maks. 4 Tahun)',
        statusBadge: `AEE Realisasi: ${formatPercentage(realization)} (${formatNumber(onTime, 0)}/${formatNumber(eligible, 0)})`,
        badgeClass: meetsTarget
            ? 'bg-emerald-50 text-[#0D542B] border border-emerald-200'
            : 'bg-slate-100 text-slate-700 border border-slate-300',
        lead: `AEE realisasi tercatat sebesar ${formatPercentage(realization)} (${formatNumber(onTime, 0)} dari ${formatNumber(eligible, 0)} lulusan S1 lulus tepat waktu <= 4 tahun), ${targetPhrase}.`,
        detail: `Capaian AEE PT tercatat ${formatPercentage(aeePt, 1)}, yang dihitung dari perbandingan realisasi terhadap target lulusan tepat waktu sebesar ${formatPercentage(aeeIdeal, 0)}. Mahasiswa dengan status aktif, cuti, pindah, atau drop out tidak masuk populasi kelulusan.`,
    };
});

// Konfigurasi tab tunggal AEE untuk AnalyticsTabbedContainer beserta kolom tabel drill-down mahasiswa.
const views = computed(() => [{
    key: 'aee',
    chartType: 'stacked_horizontal',
    tabLabel: 'AEE: Kelulusan Tepat Waktu (Maks. 4 Thn)',
    title: 'AEE S1: Rasio Kelulusan Tepat Waktu (Maks. 4 Tahun) per Program Studi',
    description: 'AEE (Apparent Educational Efficiency) S1: Batang horizontal menunjukkan jumlah lulusan S1: hijau untuk tepat waktu (<= 4 tahun) lengkap dengan persentase di dalam batang, dan merah untuk belum tepat waktu (> 4 tahun).',
    option: chartOption.value,
    tableData: tableData.value,
    // Tinggi grafik dinamis: minimal 380px, maksimal 700px, bertambah 42px per prodi; ubah angka di sini untuk atur tinggi.
    height: Math.max(380, Math.min(series.value.length * 42 + 145, 700)),
    analysis: analysis.value,
    // Daftar kolom yang muncul pada tabel detail mahasiswa saat user mengklik salah satu batang prodi.
    drillDownColumns: [
        { key: 'nama', label: 'Nama Mahasiswa' },
        { key: 'nim', label: 'NIM' },
        { key: 'nama_prodi', label: 'Program Studi' },
        { key: 'angkatan_masuk', label: 'Angkatan Masuk' },
        { key: 'status_mahasiswa', label: 'Status Akademik' },
        { key: 'is_lulus_tepat_waktu', label: 'Kelulusan' },
    ],
}]);
</script>

<template>
    <!-- Kontainer tab terpadu yang merender:
         - Header indikator & switcher tab ("AEE: Kelulusan Tepat Waktu (Maks. 4 Thn)")
         - Kartu ringkasan / Kilas Indikator (analysis)
         - Area grafik ECharts (stacked horizontal bar) serta event klik (@select) dan reset (@reset)
         - Panel/tabel Data ringkasan per prodi dan tabel drill-down inline mahasiswa S1 -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="IKU S1 · AEE"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    >
        <!-- Slot di atas area grafik ECharts: berisi filter urutan capaian dan legenda status warna. -->
        <template #before-chart>
            <div class="mb-3 space-y-2.5">
                <!-- Filter / Pemilihan Sub-bagian: Toggle Urutan Capaian Prodi (Tertinggi <-> Terendah) -->
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <!-- Tombol klik untuk membalik urutan batang prodi (Tertinggi -> Terendah atau sebaliknya). -->
                    <button
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 font-semibold text-slate-700 transition-colors hover:bg-slate-100"
                        @click="sortAsc = !sortAsc"
                    >
                        <span>Urutan:</span>
                        <span class="font-bold text-[#0D542B]">{{ sortAsc ? 'Terendah -> Tertinggi' : 'Tertinggi -> Terendah' }}</span>
                    </button>
                    <span class="text-[11px] text-slate-500">AEE menghitung lulusan S1 tepat waktu (&le; 4 tahun) dengan status akademik Lulus.</span>
                </div>

                <!-- Legenda Status Capaian yang Konsisten dengan Palet & Ambang Target -->
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200/80 bg-slate-50/70 px-3 py-2 text-[11px] text-slate-600">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5">
                        <span class="font-bold text-slate-800">Status Capaian:</span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-xs bg-[#DC2626]"></span>
                            <strong>Merah (Kiri):</strong> Belum Tepat Waktu (&gt; 4 Tahun)
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-xs bg-[#0D542B]"></span>
                            <strong>Hijau (Kanan):</strong> Tepat Waktu (&le; 4 Tahun)
                        </span>
                    </div>
                </div>
            </div>
        </template>
    </AnalyticsTabbedContainer>
</template>
