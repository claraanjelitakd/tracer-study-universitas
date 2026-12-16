<!-- Komponen Indikator IKU S1 Outcomes: Distribusi Bobot Karier Lulusan S1. -->
<script setup>
/**
 * Komponen Grafik Universitas GU03 - Indikator IKU S1 Outcomes (Distribusi Bobot Karier Lulusan S1).
 *
 * Jenis visualisasi & tab yang tersedia:
 * - Stacked Horizontal Bar Chart: Tab tunggal "Distribusi Bobot Karier"
 *   beserta tabel ringkasan perolehan bobot per kategori karier dan tabel drill-down alumni.
 *
 * Inti perhitungan:
 * - Mengacu pada standar Kepmendikbudristek No. 210/M/2023.
 * - Setiap alumni diklasifikasikan ke dalam tier bobot (1.2, 1.0, 0.8, 0.6, 0.2–0.5, atau 0.0)
 *   berdasarkan kategori karier, masa tunggu kerja/studi, serta perbandingan gaji/omzet terhadap 1,2x UMP.
 * - Rumus Skor Akhir IKU = (Sigma Poin Bobot Seluruh Responden / Total Responden Valid IKU) x 100%.
 * - Untuk status kombinasi (bekerja/wirausaha sekaligus studi lanjut), diterapkan prinsip
 *   single counting dan highest valid weight = max(bobot_kerja, bobot_studi).
 */
// Mengimpor computed dan ref (untuk state buka/tutup panel panduan bobot) dari Vue.
import { computed, ref } from 'vue';
// Mengimpor kontainer tab terpadu yang menangani render grafik ECharts, tabel, dan event klik.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor template dasar ECharts dan formatter angka/persentase dari analyticsChartOptions.js.
import { baseOption, formatNumber, formatPercentage } from '../analyticsChartOptions';

// Mendefinisikan props yang diterima dari komponen induk analitik.
const props = defineProps({
    // Payload data IKU Outcomes dari backend berisi series (per kategori karier), records (alumni), dan summary.
    chart: { type: Object, default: () => ({}) },
    // Label kategori/segmen yang sedang dipilih user untuk cross-filter tabel drill-down.
    selectedLabel: { type: String, default: '' },
    // Status loading untuk menampilkan skeleton saat data diambil.
    loading: { type: Boolean, default: false },
});

// Mendefinisikan event klik 'select' (pilih segmen/kategori) dan 'reset' (hapus filter) ke komponen induk.
const emit = defineEmits(['select', 'reset']);

// State toggle untuk menampilkan atau menyembunyikan panel panduan rumus bobot IKU di atas grafik (tertutup secara default).
const showWeightGuide = ref(false);

// Mengambil array series ringkasan per kategori karier dari props.chart.
const series = computed(() => props.chart?.series || []);
// Mengambil array records detail klasifikasi karier dan bobot setiap alumni.
const records = computed(() => props.chart?.records || []);
// Mengambil objek summary total responden valid, total poin bobot, dan skor akhir IKU.
const summary = computed(() => props.chart?.summary || {});

// Definisi 6 tier bobot detail sesuai standar Kepmendikbudristek No. 210/M/2023 (dipakai di tooltip dan tabel).
// Kalau mau ubah warna ikon tier di tooltip atau label/syarat bobot, edit properti color/label/desc di bawah ini.
const WEIGHT_TIERS = [
    {
        key: 'w12',
        label: 'Bobot 1.2',
        color: '#0D542B',
        textColor: '#FFFFFF',
        match: (w) => Number(w) === 1.2,
        desc: 'Wirausaha omzet ≥ 1,2× UMP & tunggu ≤ 6 bln',
    },
    {
        key: 'w10',
        label: 'Bobot 1.0',
        color: '#0D542B',
        textColor: '#FFFFFF',
        match: (w) => Number(w) === 1.0,
        desc: 'Gaji ≥ 1,2× UMP & tunggu ≤ 6 bln / Wirausaha omzet ≥ 1,2× UMP',
    },
    {
        key: 'w08',
        label: 'Bobot 0.8',
        color: '#D97706',
        textColor: '#FFFFFF',
        match: (w) => Number(w) === 0.8,
        desc: 'Gaji ≥ 1,2× UMP & tunggu 6–12 bln / Wirausaha omzet < 1,2× UMP',
    },
    {
        key: 'w06',
        label: 'Bobot 0.6',
        color: '#D97706',
        textColor: '#FFFFFF',
        match: (w) => Number(w) === 0.6,
        desc: 'Gaji < 1,2× UMP / Studi lanjut ≤ 12 bln',
    },
    {
        key: 'w_prop',
        label: 'Bobot 0.2–0.5',
        color: '#DC2626',
        textColor: '#FFFFFF',
        match: (w) => Number(w) >= 0.2 && Number(w) <= 0.5,
        desc: 'Pekerja lepas / freelancer proporsional',
    },
    {
        key: 'w00',
        label: 'Bobot 0.0 (Tidak Berbobot)',
        color: '#CBD5E1',
        textColor: '#0F172A',
        match: (w) => Number(w) === 0,
        desc: 'Tunggu ≥ 12 bln / Studi > 12 bln / Tanpa posisi terstruktur',
    },
];

// Pengelompokan 4 warna segmen pada grafik batang bertumpuk (Abu-abu di kiri -> Merah -> Kuning -> Hijau di kanan).
// Kalau mau ganti warna segmen batang atau warna teks label di dalam segmen, edit properti color/textColor di sini.
const CHART_COLOR_TIERS = [
    {
        key: 'tier_00',
        label: 'Abu-abu: Bobot 0.0 (Tidak Berbobot)',
        shortLabel: 'Bobot 0.0',
        color: '#CBD5E1',       // Warna segmen 0 (kiri): Abu-abu slate muda (bobot 0.0).
        textColor: '#0F172A',   // Warna teks di dalam batang abu-abu: Slate gelap.
        stackOrder: 0,
        match: (w) => Number(w) === 0,
    },
    {
        key: 'tier_prop',
        label: 'Merah: Bobot 0.2–0.5 (Proporsional)',
        shortLabel: 'Bobot 0.2–0.5',
        color: '#DC2626',       // Warna segmen 1: Merah (freelancer / bobot proporsional 0.2-0.5).
        textColor: '#FFFFFF',   // Warna teks di dalam batang merah: Putih.
        stackOrder: 1,
        match: (w) => Number(w) >= 0.2 && Number(w) <= 0.5,
    },
    {
        key: 'tier_mid',
        label: 'Kuning: Bobot 0.6–0.8 (Menengah / Studi Lanjut)',
        shortLabel: 'Bobot 0.6–0.8',
        color: '#D97706',       // Warna segmen 2: Kuning/Amber (bobot menengah 0.6 - 0.8).
        textColor: '#FFFFFF',   // Warna teks di dalam batang amber: Putih.
        stackOrder: 2,
        match: (w) => Number(w) === 0.6 || Number(w) === 0.8,
    },
    {
        key: 'tier_high',
        label: 'Hijau: Bobot 1.0–1.2 (Penuh / Utama)',
        shortLabel: 'Bobot 1.0–1.2',
        color: '#0D542B',       // Warna segmen 3 (kanan): Hijau UKDW (bobot penuh 1.0 - 1.2).
        textColor: '#FFFFFF',   // Warna teks di dalam batang hijau: Putih.
        stackOrder: 3,
        match: (w) => Number(w) === 1.0 || Number(w) === 1.2,
    },
];

// Fungsi helper untuk mengambil deskripsi syarat bobot spesifik sesuai kategori karier (Karyawan, Founder, Studi, Freelancer).
const getCategoryTierDesc = (category, tierKey) => {
    // Normalisasi nama kategori ke huruf kecil untuk pencocokan kata kunci.
    const catLower = (category || '').toLowerCase();
    // Penanda kategori Karyawan / Bekerja.
    const isKaryawan = catLower.includes('karyawan') || catLower.includes('bekerja');
    // Penanda kategori Wirausaha / Founder.
    const isFounder = catLower.includes('founder') || catLower.includes('wirausaha');
    // Penanda kategori Melanjutkan Studi.
    const isStudi = catLower.includes('studi') || catLower.includes('pendidikan');
    // Penanda kategori Freelancer / Pekerja Lepas.
    const isFreelance = catLower.includes('freelancer') || catLower.includes('lepas');

    if (isKaryawan) {
        switch (tierKey) {
            case 'w10': return 'Tunggu ≤ 6 bln & Gaji ≥ 1,2× UMP';
            case 'w08': return 'Tunggu 6–12 bln & Gaji ≥ 1,2× UMP';
            case 'w06': return 'Tunggu ≤ 12 bln & Gaji < 1,2× UMP';
            case 'w00': return 'Tunggu ≥ 12 bln (tidak berbobot)';
            default: return '';
        }
    }

    if (isFounder) {
        switch (tierKey) {
            case 'w12': return 'Tunggu ≤ 6 bln & Omzet ≥ 1,2× UMP';
            case 'w10': return 'Tunggu > 6 bln & Omzet ≥ 1,2× UMP';
            case 'w08': return 'Tunggu ≤ 6 bln & Omzet < 1,2× UMP';
            case 'w06': return 'Tunggu > 6 bln & Omzet < 1,2× UMP';
            case 'w00': return 'Tanpa posisi terstruktur / belum berbobot';
            default: return '';
        }
    }

    if (isStudi) {
        switch (tierKey) {
            case 'w06': return 'Mulai S2/Profesi ≤ 12 bln setelah wisuda';
            case 'w00': return 'Mulai studi > 12 bln atau belum terdata';
            default: return '';
        }
    }

    if (isFreelance) {
        switch (tierKey) {
            case 'w_prop': return 'Pekerja lepas dihitung proporsional pendapatan & masa tunggu';
            case 'w00': return 'Tanpa posisi / jabatan terstruktur';
            default: return '';
        }
    }

    return '';
};

// Computed utama pembentuk opsi ECharts untuk grafik batang bertumpuk horizontal per kategori karier.
const stackedOption = computed(() => {
    // Mengambil daftar nama kategori karier beserta jumlah responden (n) untuk label sumbu Y.
    const categories = series.value.map((catItem) => `${catItem.label} (n = ${formatNumber(catItem.count || 0, 0)})`);

    // Mencari jumlah alumni terbanyak pada satu kategori untuk menentukan batas kanan sumbu X.
    const maxVal = Math.max(1, ...series.value.map((item) => item.count || 0));
    // Membulatkan batas sumbu X ke kelipatan 10 terdekat (minimal 10).
    const axisMax = Math.max(10, Math.ceil(maxVal / 10) * 10);

    return {
        // Mewarisi opsi dasar ECharts (font, latar putih, animasi).
        ...baseOption(),
        // Mengunci palet warna 4 tier agar normalizer global mempertahankan urutan warna segmen.
        themePalette: CHART_COLOR_TIERS.map((t) => t.color),
        // Menyembunyikan legend bawaan ECharts karena legenda sudah dibuat rapi dengan HTML di slot #before-chart.
        legend: { show: false },
        // Mengatur jarak area plot ke tepi kanvas; containLabel: true mencegah label kategori terpotong.
        grid: { left: 24, right: 80, top: 20, bottom: 44, containLabel: true },
        // Konfigurasi sumbu X (horizontal) untuk menampilkan jumlah alumni.
        xAxis: {
            // Tipe nilai kontinu.
            type: 'value',
            // Mulai dari 0.
            min: 0,
            // Batas atas hasil pembulatan kelipatan 10.
            max: axisMax,
            // Judul sumbu X di bawah tengah.
            name: 'Jumlah alumni (orang)',
            // Posisi judul di tengah.
            nameLocation: 'middle',
            // Jarak judul dari garis sumbu X.
            nameGap: 30,
            // Format angka ribuan Indonesia dan warna abu-abu slate pada label sumbu X.
            axisLabel: { formatter: (value) => formatNumber(value, 0), color: '#64748B' },
            // Garis bantu vertikal putus-putus.
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Konfigurasi sumbu Y (vertikal) untuk menampilkan nama kategori karier.
        yAxis: {
            // Tipe kategori.
            type: 'category',
            // Dibalik agar kategori pertama berada di baris paling atas.
            inverse: true,
            // Daftar nama kategori karier.
            data: categories,
            // Warna, ketebalan, dan batas lebar label kategori 235px agar kategori + (n = ...) tidak terpotong.
            axisLabel: { color: '#334155', fontWeight: 500, width: 235, overflow: 'truncate' },
            // Menyembunyikan garis kecil tick di sumbu Y.
            axisTick: { show: false },
        },
        // Konfigurasi tooltip HTML detail saat kursor diarahkan ke baris kategori karier.
        tooltip: {
            // Memicu tooltip berdasarkan sumbu kategori (menampilkan rincian semua tier bobot dalam kategori tersebut).
            trigger: 'axis',
            // Efek bayangan sorot di belakang batang.
            axisPointer: { type: 'shadow' },
            // Formatter HTML: memecah tiap tier bobot (1.2 s.d. 0.0), jumlah alumni memenuhi IKU, total poin, dan kontribusi.
            formatter: (params) => {
                // Mengambil indeks kategori karier yang disorot kursor dan objek ringkasannya.
                const catIdx = params?.[0]?.dataIndex;
                const catItem = series.value[catIdx];
                if (!catItem) return '';

                // Mengambil baris alumni pada kategori terkait untuk menghitung rincian per tier bobot.
                const catRows = records.value.filter((r) => r.career_category === catItem.label);
                // Total responden pada kategori karier ini (minimal 1 untuk mencegah pembagian nol).
                const total = catItem.count || catRows.length || 1;
                // Jumlah alumni yang memperoleh bobot > 0 (memenuhi kriteria IKU).
                const valid = catItem.valid_count || catRows.filter((r) => Number(r.weight || 0) > 0).length;
                // Persentase alumni berbobot terhadap total kategori.
                const validPct = Number(((valid / total) * 100).toFixed(1));
                // Rata-rata bobot per alumni yang memenuhi kriteria IKU (weighted_score / valid).
                const avgWeight = valid > 0 ? (catItem.weighted_score / valid).toFixed(2) : '0';

                // Menyusun baris HTML untuk setiap tier bobot yang memiliki jumlah > 0.
                let tierRowsHtml = '';
                WEIGHT_TIERS.forEach((tier) => {
                    // Jumlah alumni pada tier bobot ini.
                    const count = catRows.filter((r) => tier.match(r.weight)).length;
                    if (count > 0) {
                        // Persentase tier terhadap total alumni pada kategori karier.
                        const pct = ((count / total) * 100).toFixed(1);
                        // Keterangan syarat bobot khusus untuk kategori karier ini.
                        const desc = getCategoryTierDesc(catItem.label, tier.key);
                        tierRowsHtml += `<div class="py-1 border-b border-slate-100 last:border-b-0">`
                            + `<div class="flex items-center justify-between gap-3 text-xs">`
                            + `<span class="inline-flex items-center gap-1.5 font-semibold text-slate-800">`
                            + `<span class="inline-block w-2.5 h-2.5 rounded-xs" style="background:${tier.color};"></span>`
                            + `<span>${tier.label}</span>`
                            + `</span>`
                            + `<span class="font-bold text-slate-900">${formatNumber(count, 0)} alumni (${formatPercentage(pct)})</span>`
                            + `</div>`
                            + (desc ? `<div class="text-[11px] text-slate-500 pl-4 mt-0.5 leading-tight">${desc}</div>` : '')
                            + `</div>`;
                    }
                });

                return `<div class="font-sans text-xs space-y-1.5 min-w-[280px] max-w-[360px]">`
                    + `<div class="font-bold text-sm text-slate-900 border-b border-slate-200 pb-1">${catItem.label} (Total: ${formatNumber(total, 0)} alumni)</div>`
                    + `<div class="space-y-0.5">${tierRowsHtml}</div>`
                    + `<div class="mt-2 pt-1.5 border-t border-slate-200 text-slate-600 text-[11px] space-y-0.5">`
                    + `<div>Memenuhi Kriteria IKU: <strong class="text-[#0D542B]">${formatNumber(valid, 0)} alumni (${formatPercentage(validPct)})</strong></div>`
                    + `<div>Total Poin Bobot (&Sigma; Bobot): <strong>${formatNumber(catItem.weighted_score, 2)} poin</strong></div>`
                    + `<div>Rata-rata Bobot / Alumni: <strong>${avgWeight}</strong></div>`
                    + `<div>Kontribusi ke Skor Akhir IKU: <strong>${formatPercentage(catItem.percentage)}</strong></div>`
                    + `</div>`
                    + `</div>`;
            },
        },
        // Membangun 4 seri batang bertumpuk dari CHART_COLOR_TIERS (abu-abu, merah, kuning, hijau).
        series: CHART_COLOR_TIERS.map((tier) => ({
            // ID unik seri per tier bobot.
            id: `tier_${tier.key}`,
            // Nama seri.
            name: tier.label,
            // Tipe grafik batang.
            type: 'bar',
            // Grup stack yang sama agar seluruh tier menyatu dalam satu batang horizontal per kategori.
            stack: 'total',
            // Urutan posisi segmen dari kiri (0) ke kanan (3).
            stackOrder: tier.stackOrder,
            // Ketebalan maksimal batang 26px; ubah angka ini untuk mengubah tebal batang.
            barMaxWidth: 26,
            // Warna isi segmen diambil dari CHART_COLOR_TIERS.
            itemStyle: { color: tier.color },
            // Konfigurasi label angka persentase/rasio di dalam segmen batang.
            label: {
                // Tampilkan label.
                show: true,
                // Posisi di tengah dalam segmen.
                position: 'inside',
                // Warna teks menyesuaikan latar segmen (gelap untuk abu-abu, putih untuk lainnya).
                color: tier.textColor,
                // Tebal font bold (700) ukuran 10px.
                fontWeight: 700,
                fontSize: 10,
                // Formatter adaptif: sembunyikan label pada segmen sempit agar tidak bertabrakan dengan segmen sebelah.
                formatter: ({ value, data }) => {
                    // Jumlah alumni pada segmen tier bobot ini.
                    const count = Number(data?.count || value || 0);
                    // Total alumni pada kategori karier terkait.
                    const total = Number(data?.total || 0);
                    // Persentase segmen terhadap total kategori.
                    const percentage = Number(data?.percentage || 0);
                    // Batas maksimum sumbu X untuk menghitung rasio lebar segmen terhadap lebar kanvas.
                    const axisMax = Number(data?.axisMax || 0);
                    if (!count || percentage < 7) return '';

                    // Rasio lebar segmen relatif terhadap sumbu X grafik.
                    const widthRatio = axisMax > 0 ? (count / axisMax) : (percentage / 100);

                    // Sembunyikan label jika segmen terlalu sempit agar tidak menabrak segmen sebelah
                    if (widthRatio < 0.06 || (axisMax >= 40 && count < 3)) {
                        return '';
                    }

                    // Tampilkan persentase dan rasio jumlah jika segmen cukup lebar.
                    if (widthRatio >= 0.08 && percentage >= 12 && total > 0) {
                        return `${formatPercentage(percentage)} (${formatNumber(count, 0)}/${formatNumber(total, 0)})`;
                    }

                    return `${formatPercentage(percentage)}`;
                },
            },
            // Menghitung jumlah alumni yang masuk tier bobot ini untuk setiap kategori karier.
            data: series.value.map((catItem) => {
                // Menyaring records milik kategori karier terkait.
                const catRows = records.value.filter((r) => r.career_category === catItem.label);
                // Menyaring alumni yang bobotnya cocok dengan tier warna saat ini.
                const tierRows = catRows.filter((r) => tier.match(r.weight));
                // Jumlah alumni dalam tier ini.
                const count = tierRows.length;
                // Total alumni pada kategori karier (minimal 1 agar aman dari pembagian nol).
                const total = catItem.count || catRows.length || 1;
                // Persentase alumni dalam tier ini terhadap total kategori (1 desimal).
                const pct = Number(((count / total) * 100).toFixed(1));

                return {
                    name: catItem.label,
                    role: catItem.label,
                    category: tier.label,
                    value: count,
                    count: count,
                    total: total,
                    percentage: pct,
                    tierKey: tier.key,
                    tierLabel: tier.shortLabel,
                    axisMax,
                };
            }),
        })),
    };
});

// Menyusun tabel ringkasan perolehan setiap tingkat bobot (1.2 sampai 0.0) per kategori karier.
const tableData = computed(() => ({
    columns: [
        { key: 'name', label: 'Kategori Karier' },
        { key: 'count', label: 'Total Alumni (n)', align: 'right' },
        { key: 'w12', label: 'Bobot 1.2', align: 'right' },
        { key: 'w10', label: 'Bobot 1.0', align: 'right' },
        { key: 'w08', label: 'Bobot 0.8', align: 'right' },
        { key: 'w06', label: 'Bobot 0.6', align: 'right' },
        { key: 'w_prop', label: 'Bobot 0.2–0.5', align: 'right' },
        { key: 'w00', label: 'Bobot 0.0', align: 'right' },
        { key: 'valid_rate', label: 'Rasio Berbobot (%)', align: 'right' },
        { key: 'weighted_score', label: 'Total Poin', align: 'right' },
        { key: 'percentage', label: 'Kontribusi IKU (%)', align: 'right' },
    ],
    rows: series.value.map((catItem) => {
        // Menyaring data individu alumni per kategori karier.
        const catRows = records.value.filter((r) => r.career_category === catItem.label);
        // Total responden pada kategori karier ini.
        const total = catItem.count || catRows.length || 1;
        // Jumlah alumni berbobot (> 0) pada kategori karier ini.
        const valid = catItem.valid_count || catRows.filter((r) => Number(r.weight || 0) > 0).length;
        // Rasio persentase alumni berbobot terhadap total kategori.
        const validPct = Number(((valid / total) * 100).toFixed(1));

        // Helper untuk memformat isi sel tabel: jumlah alumni dan persentasenya pada tier bobot tertentu.
        const getTierCell = (tierKey) => {
            // Mencari definisi tier bobot berdasarkan key.
            const tier = WEIGHT_TIERS.find((t) => t.key === tierKey);
            // Menghitung jumlah alumni yang masuk tier tersebut.
            const count = catRows.filter((r) => tier.match(r.weight)).length;
            if (count === 0) return '-';
            // Persentase kontribusi tier dalam kategori karier.
            const pct = ((count / total) * 100).toFixed(1);
            return `${formatNumber(count, 0)} (${formatPercentage(pct)})`;
        };

        return {
            name: catItem.label,
            count: `${formatNumber(total, 0)} orang`,
            w12: getTierCell('w12'),
            w10: getTierCell('w10'),
            w08: getTierCell('w08'),
            w06: getTierCell('w06'),
            w_prop: getTierCell('w_prop'),
            w00: getTierCell('w00'),
            valid_rate: formatPercentage(validPct),
            weighted_score: `${formatNumber(catItem.weighted_score, 2)} poin`,
            percentage: formatPercentage(catItem.percentage),
        };
    }),
}));

// Menyusun kartu narasi ringkas "Kilas Distribusi Bobot" dari summary backend.
const weightAnalysis = computed(() => ({
    title: 'Kilas Distribusi Bobot Karier Lulusan S1',
    statusBadge: `${formatNumber(summary.value.weighted_score, 2)} Total Poin Bobot`,
    badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
    lead: `Dari ${formatNumber(summary.value.population, 0)} responden lulusan S1, sebanyak ${formatNumber(summary.value.valid_respondents, 0)} alumni bekerja, berwirausaha, atau studi lanjut menjadi penyebut IKU, dan ${formatNumber(summary.value.weighted_respondents ?? summary.value.valid_respondents, 0)} di antaranya memenuhi kriteria berbobot dengan akumulasi ${formatNumber(summary.value.weighted_score, 2)} poin bobot (Skor IKU Institusi: ${formatPercentage(summary.value.percentage)}).`,
    detail: 'Grafik batang bertumpuk (stacked) menyajikan perolehan bobot per kategori karier. Angka n pada label sumbu kiri menunjukkan jumlah responden per kategori, sedangkan nilai di dalam segmen batang menunjukkan jumlah alumni beserta persentase perolehan bobotnya.',
}));

// Daftar kolom tabel drill-down detail alumni yang muncul saat segmen grafik diklik.
const drillDownColumns = [
    { key: 'nim', label: 'NIM' },
    { key: 'nama', label: 'Nama Alumni' },
    { key: 'nama_prodi', label: 'Program Studi' },
    { key: 'career_status_label', label: 'Status Aktivitas' },
    { key: 'nama_perusahaan', label: 'Perusahaan / Kampus S2' },
    { key: 'posisi_jabatan', label: 'Jabatan / Posisi' },
    { key: 'study_detail', label: 'Studi Lanjut' },
    { key: 'months', label: 'Masa Tunggu' },
    { key: 'salary_comparison', label: 'Status Gaji vs 1,2× UMP' },
    { key: 'weight', label: 'Bobot IKU' },
    { key: 'qualifies', label: 'Memenuhi IKU' },
];

// Konfigurasi tab visualisasi untuk AnalyticsTabbedContainer.
const views = computed(() => [
    {
        key: 'stacked_weights',
        chartType: 'horizontal_bar',
        tabLabel: 'Distribusi Bobot Karier',
        title: 'Distribusi Perolehan Bobot IKU per Kategori Karier Lulusan S1',
        description: 'Grafik batang bertumpuk (stacked) menampilkan sebaran perolehan nilai bobot (1.2, 1.0, 0.8, 0.6, 0.2-0.5, dan 0.0) di setiap kategori karier. Label di dalam segmen menampilkan jumlah alumni dan persentase terhadap kategori tersebut.',
        option: stackedOption.value,
        tableData: tableData.value,
        // Tinggi grafik dinamis: minimal 360px, maksimal 600px, bertambah 62px per kategori; ubah angka ini untuk atur tinggi.
        height: Math.max(360, Math.min(series.value.length * 62 + 140, 600)),
        analysis: weightAnalysis.value,
        drillDownColumns,
    },
]);
</script>

<template>
    <!-- Kontainer tab terpadu yang merender:
         - Header indikator & switcher tab ("Distribusi Bobot Karier")
         - Kartu ringkasan / Kilas Indikator (weightAnalysis)
         - Area grafik ECharts (stacked horizontal bar) serta event klik (@select) dan reset (@reset)
         - Panel/tabel Data ringkasan tier bobot dan tabel drill-down inline alumni -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="IKU S1"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    >
        <!-- Slot di atas area grafik ECharts: legenda warna bobot, tombol filter panduan, dan panel formula IKU S1. -->
        <template #before-chart>
            <div class="mb-3 space-y-2.5">
                <!-- Legenda Keterangan Warna di Atas Grafik (Konsisten dengan Response Rate) -->
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs text-slate-700">
                    <div class="flex flex-wrap items-center gap-x-3.5 gap-y-2">
                        <span class="font-bold text-slate-900 pr-3 border-r border-slate-300">Keterangan Warna Bobot:</span>
                        <div class="flex items-center gap-1.5">
                            <span class="inline-block h-3 w-3 rounded-xs bg-[#CBD5E1]"></span>
                            <span><strong>Abu-abu:</strong> Bobot 0.0 (Tidak Berbobot)</span>
                        </div>
                        <span class="text-slate-300 hidden sm:inline">|</span>
                        <div class="flex items-center gap-1.5">
                            <span class="inline-block h-3 w-3 rounded-xs bg-[#0D542B]"></span>
                            <span><strong>Hijau:</strong> Bobot 1.0 – 1.2 (Penuh / Utama)</span>
                        </div>
                        <span class="text-slate-300 hidden sm:inline">|</span>
                        <div class="flex items-center gap-1.5">
                            <span class="inline-block h-3 w-3 rounded-xs bg-[#D97706]"></span>
                            <span><strong>Kuning:</strong> Bobot 0.6 – 0.8 (Menengah / Studi Lanjut)</span>
                        </div>
                        <span class="text-slate-300 hidden sm:inline">|</span>
                        <div class="flex items-center gap-1.5">
                            <span class="inline-block h-3 w-3 rounded-xs bg-[#DC2626]"></span>
                            <span><strong>Merah:</strong> Bobot 0.2 – 0.5 (Proporsional / Freelancer)</span>
                        </div>
                    </div>

                    <!-- Tombol klik untuk menampilkan atau menyembunyikan panel panduan perhitungan bobot IKU. -->
                    <button
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 shadow-xs transition-colors hover:bg-slate-100"
                        @click="showWeightGuide = !showWeightGuide"
                    >
                        <span>{{ showWeightGuide ? 'Sembunyikan Panduan Bobot' : 'Panduan Perhitungan Bobot IKU' }}</span>
                    </button>
                </div>

                <!-- Panel Keterangan Perhitungan Bobot & Formula IKU S1 -->
                <div
                    v-if="showWeightGuide"
                    class="rounded-lg border border-slate-200 bg-white p-3.5 text-xs text-slate-700 shadow-xs space-y-2.5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
                        <h4 class="font-bold text-slate-900">Keterangan Perhitungan Bobot IKU Lulusan S1</h4>
                        <span class="text-[11px] font-medium text-slate-500">Standar Kepmendikbudristek No. 210/M/2023</span>
                    </div>

                    <!-- Formula Resmi -->
                    <div class="rounded border border-emerald-200 bg-emerald-50/70 p-2.5 text-[11px] text-[#0D542B] space-y-1">
                        <div class="font-bold">Formula Skor Akhir IKU Universitas:</div>
                        <div class="font-mono text-xs font-semibold">Skor IKU = (&Sigma; Poin Bobot Seluruh Responden / Total Responden Valid IKU) &times; 100%</div>
                        <div class="text-[10px] text-slate-600 mt-0.5">
                            Total Responden Valid (t) adalah lulusan yang bekerja, berwirausaha, atau melanjutkan studi. Alumni yang memenuhi syarat akan menyumbangkan poin bobot (0,2 s.d. 1,2), sedangkan yang masa tunggunya &ge; 12 bulan bernilai bobot 0.
                        </div>
                    </div>

                    <!-- 4 Kartu Kriteria Bobot (Warna Selaras dengan Grafik & Legenda Atas) -->
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 md:grid-cols-4">
                        <div class="rounded border border-slate-200/80 bg-slate-50/70 p-2.5">
                            <div class="font-bold text-slate-900 border-b border-slate-200/60 pb-1 mb-1.5">1. Karyawan / Bekerja</div>
                            <ul class="space-y-1.5 text-[11px] text-slate-600">
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#0D542B]"></span>
                                    <span><strong class="text-[#0D542B]">Bobot 1.0:</strong> Tunggu &le; 6 bln & Gaji &ge; 1,2&times; UMP</span>
                                </li>
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#D97706]"></span>
                                    <span><strong class="text-[#D97706]">Bobot 0.8:</strong> Tunggu 6&ndash;12 bln & Gaji &ge; 1,2&times; UMP</span>
                                </li>
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#D97706]"></span>
                                    <span><strong class="text-[#D97706]">Bobot 0.6:</strong> Tunggu &le; 12 bln & Gaji &lt; 1,2&times; UMP</span>
                                </li>
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#CBD5E1]"></span>
                                    <span><strong class="text-slate-600">Bobot 0.0:</strong> Tunggu &ge; 12 bln (tidak berbobot)</span>
                                </li>
                            </ul>
                        </div>

                        <div class="rounded border border-slate-200/80 bg-slate-50/70 p-2.5">
                            <div class="font-bold text-slate-900 border-b border-slate-200/60 pb-1 mb-1.5">2. Wirausaha (Founder)</div>
                            <ul class="space-y-1.5 text-[11px] text-slate-600">
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#0D542B]"></span>
                                    <span><strong class="text-[#0D542B]">Bobot 1.2:</strong> Tunggu &le; 6 bln & Omzet &ge; 1,2&times; UMP</span>
                                </li>
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#0D542B]"></span>
                                    <span><strong class="text-[#0D542B]">Bobot 1.0:</strong> Tunggu &gt; 6 bln & Omzet &ge; 1,2&times; UMP</span>
                                </li>
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#D97706]"></span>
                                    <span><strong class="text-[#D97706]">Bobot 0.8:</strong> Tunggu &le; 6 bln & Omzet &lt; 1,2&times; UMP</span>
                                </li>
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#D97706]"></span>
                                    <span><strong class="text-[#D97706]">Bobot 0.6:</strong> Tunggu &gt; 6 bln & Omzet &lt; 1,2&times; UMP</span>
                                </li>
                            </ul>
                        </div>

                        <div class="rounded border border-slate-200/80 bg-slate-50/70 p-2.5">
                            <div class="font-bold text-slate-900 border-b border-slate-200/60 pb-1 mb-1.5">3. Melanjutkan Studi</div>
                            <ul class="space-y-1.5 text-[11px] text-slate-600">
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#D97706]"></span>
                                    <span><strong class="text-[#D97706]">Bobot 0.6:</strong> Mulai studi lanjut (S2/Profesi) &le; 12 bulan setelah tanggal wisuda.</span>
                                </li>
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#CBD5E1]"></span>
                                    <span><strong class="text-slate-600">Bobot 0.0:</strong> Mulai studi &gt; 12 bulan setelah wisuda atau tanggal studi belum terdata.</span>
                                </li>
                            </ul>
                        </div>

                        <div class="rounded border border-slate-200/80 bg-slate-50/70 p-2.5">
                            <div class="font-bold text-slate-900 border-b border-slate-200/60 pb-1 mb-1.5">4. Freelancer & Lainnya</div>
                            <ul class="space-y-1.5 text-[11px] text-slate-600">
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#DC2626]"></span>
                                    <span><strong class="text-[#DC2626]">Bobot 0.2&ndash;0.5:</strong> Pekerja lepas dihitung proporsional pendapatan & masa tunggu.</span>
                                </li>
                                <li class="flex items-start gap-1.5">
                                    <span class="mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-xs bg-[#CBD5E1]"></span>
                                    <span><strong class="text-slate-600">Bobot 0.0:</strong> Wirausaha lainnya tanpa posisi / jabatan terstruktur.</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Aturan Khusus Status Kombinasi (Bekerja / Wirausaha + Studi Lanjut) -->
                    <div class="rounded border border-slate-200 bg-slate-50 p-2.5 text-[11px] text-slate-700 space-y-1">
                        <div class="font-bold text-slate-900">Aturan Status Kombinasi (Bekerja / Founder / Freelancer + Melanjutkan Studi):</div>
                        <div class="text-slate-600 leading-relaxed">
                            1. <strong>Tidak Dihitung Ganda (Single Counting):</strong> Setiap alumni hanya dihitung 1 kali pada kategori karier utamanya (<strong>Karyawan</strong>, <strong>Founder / Co-Founder</strong>, atau <strong>Freelancer</strong>), dan diberi label <em>Kombinasi: ... + Studi Lanjut</em> pada tabel rincian.<br>
                            2. <strong>Prinsip Bobot Tertinggi (Highest Valid Weight):</strong> Sistem menghitung bobot dari jalur pekerjaan/wirausaha serta jalur studi lanjut, lalu mengambil <strong>nilai bobot tertinggi</strong> (<code class="font-mono text-[#0D542B]">max(bobot_kerja, bobot_studi)</code>). Contoh: Karyawan (<code class="font-mono">1.0</code>) + Studi S2 (<code class="font-mono">0.6</code>) diambil <strong>1.0</strong>; Founder (<code class="font-mono">1.2</code>) + Studi S2 (<code class="font-mono">0.6</code>) diambil <strong>1.2</strong>; atau jika pekerjaan belum memenuhi syarat (<code class="font-mono">0.0</code>) maupun Freelancer (<code class="font-mono">0.3</code>) tetapi kuliah S2 tepat waktu (<code class="font-mono">0.6</code>), maka diambil <strong>0.6</strong>.
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </AnalyticsTabbedContainer>
</template>
