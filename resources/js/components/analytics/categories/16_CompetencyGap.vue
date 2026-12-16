<script setup>
/**
 * Komponen Indikator GU18: Gap Kompetensi Lulusan (F17).
 *
 * Jenis visualisasi & tab yang tersedia:
 * 1. Tab "Diagram Gap per Dimensi": Diagram garis dan area segitiga "THE GAP" per dimensi kompetensi (dengan selector 7 aspek).
 * 2. Tab "Komparasi Seluruh Dimensi": Grafik batang berpasangan (grouped bar) membandingkan skor saat lulus vs kebutuhan kerja pada 7 aspek F17.
 *
 * Inti perhitungan:
 * - Membandingkan skor Performance (bekal kompetensi saat lulus) terhadap Potential (tuntutan kompetensi dunia kerja) pada skala Likert 1-5.
 * - Rumus Gap Selisih: Performance - Potential (bernilai negatif jika defisit, 0 jika selaras, dan positif jika surplus).
 */
// Mengimpor helper computed dan ref dari Vue untuk nilai turunan reaktif dan state dimensi kompetensi terpilih.
import { computed, ref } from 'vue';
// Mengimpor komponen kontainer tab yang membungkus grafik, slot tombol pemilih dimensi, tabel, dan analisis.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor palet warna bersama, opsi dasar ECharts, dan helper pemformatan angka/teks.
import {
    analyticsColors,
    baseOption,
    escapeHtml,
    formatNumber,
    seriesLabel,
} from '../analyticsChartOptions';

// Mendefinisikan props (input data dari komponen induk) untuk indikator gap kompetensi lulusan (F17).
const props = defineProps({
    // Objek utama data grafik dari backend (berisi series 7 aspek F17, records, dan summary).
    chart: { type: Object, default: () => ({}) },
    // Label kategori yang sedang aktif dipilih user untuk cross-filtering.
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap (disiapkan untuk konsistensi kontrak antar-komponen kategori).
    heatmapMode: { type: String, default: 'count' },
    // Status loading boolean; jika true maka kontainer menampilkan animasi memuat data.
    loading: { type: Boolean, default: false },
});

// Mendefinisikan event emit ('select' saat elemen grafik diklik, 'reset' saat filter dikosongkan) ke induk.
const emit = defineEmits(['select', 'reset']);

// Mengambil array 7 dimensi kompetensi F17 beserta skor kelulusan dan kebutuhan kerja dari props.chart.series.
const series = computed(() => props.chart?.series || []);
// Mengambil array catatan responden individu dari props.chart.records untuk tabel detail.
const records = computed(() => props.chart?.records || []);
// Mengambil objek ringkasan statistik evaluasi kompetensi dari props.chart.summary.
const summary = computed(() => props.chart?.summary || {});
// Mengambil jumlah total responden valid dari summary.answered_count atau panjang records.
const validResponses = computed(() => summary.value.answered_count || records.value.length);

// State reaktif indeks aspek kompetensi yang sedang diamati satu per satu pada Diagram Gap (default: 0 / aspek pertama).
const selectedAspectIndex = ref(0);

// Memetakan daftar aspek kompetensi dari props.chart.series menjadi struktur yang rapi untuk tombol selector dan grafik.
const aspects = computed(() => {
    return series.value.map((item, index) => ({
        ...item,
        index,
        key: item.key || `aspect_${index}`,
        label: seriesLabel(item),
        // Skor rata-rata bekal kompetensi saat lulus (Performance / Where We Are).
        grad: Number(item.graduation_score || 0),
        // Skor rata-rata kompetensi yang dibutuhkan di dunia kerja (Potential / Where We Want To Be).
        need: Number(item.need_score || 0),
        // Selisih gap (grad - need); bernilai negatif jika defisit dan positif jika surplus.
        gap: Number(item.gap || 0),
        count: Number(item.count || 0),
        // Penanda boolean apakah dimensi ini mengalami defisit (bekal < tuntutan kerja).
        isDeficit: Boolean(item.is_deficit),
    }));
});

// Mengambil objek aspek kompetensi yang sedang aktif sesuai selectedAspectIndex (dengan fallback aman jika data kosong).
const activeAspect = computed(() => {
    return aspects.value[selectedAspectIndex.value] || aspects.value[0] || {
        label: 'Etika',
        grad: 3,
        need: 5,
        gap: -2,
        isDeficit: true,
    };
});

// Fungsi handler saat user mengklik tombol pill dimensi kompetensi untuk mengganti grafik Gap Analysis yang tampil.
const selectAspect = (index) => {
    selectedAspectIndex.value = index;
};

// Kamus warna utama grafik kompetensi mengikuti tema hijau UKDW; ganti kode hex di sini untuk mengubah warna garis/batang.
const chartColors = {
    // Warna hijau institusi UKDW (#0D542B) untuk garis Potential (tuntutan kerja) dan batang saat lulus pada komparasi.
    potential: '#0D542B',
    // Warna hijau emerald (#059669) untuk garis Performance (bekal saat lulus) pada Diagram Gap.
    performance: '#059669',
    // Warna teks label sumbu Y pada grafik komparasi (#64748B).
    axis: '#64748B',
    // Warna garis bantu kisi horizontal (#E2E8F0).
    gridLine: '#E2E8F0',
};

// -----------------------------------------------------------------------------
// 1. GAP ANALYSIS DIAGRAM (VISUALISASI SATU PER SATU SESUAI GAMBAR POWERPOINT)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts untuk Diagram Gap Analysis per dimensi (membandingkan garis Potential vs Performance dan area segitiga THE GAP).
const gapDiagramOption = computed(() => {
    // Mengambil data aspek kompetensi yang sedang aktif dipilih user.
    const item = activeAspect.value;
    // Skor bekal kompetensi saat lulus (Performance).
    const gradScore = item.grad;
    // Skor tuntutan kompetensi dunia kerja (Potential).
    const needScore = item.need;
    // Nilai selisih gap dari backend.
    const gap = item.gap;
    // Status apakah dimensi ini mengalami defisit.
    const isDeficit = item.isDeficit;
    // Jika gap === 0 atau skor sama, gabungkan label kanan agar teks Potential dan Performance tidak saling menumpuk.
    const isNeutral = gap === 0 || needScore === gradScore;
    // Format angka gap dengan tanda '+' di depan jika bernilai positif.
    const gapSign = gap > 0 ? `+${gap}` : `${gap}`;
    // Teks status evaluasi berdasarkan nilai gap dari server.
    const statusText = gap === 0
        ? 'Selaras (Tidak ada gap)'
        : (gap > 0 ? 'Surplus (Bekal Terpenuhi)' : 'Defisit (Kebutuhan Penguatan)');

    // Titik awal bersama di sumbu X=0 (Skala Likert minimal 1.0) tempat kedua garis mulai bercabang.
    const baselineY = 1.0;

    // Warna arsiran area segitiga THE GAP: oranye lembut jika defisit, hijau lembut jika surplus; ubah RGBA di sini jika ingin ganti warna arsiran.
    const gapAreaColor = isDeficit ? 'rgba(234, 88, 12, 0.14)' : 'rgba(13, 84, 43, 0.14)';
    // Warna garis tepi segitiga dan garis penghubung vertikal di sisi kanan.
    const gapBorderColor = isDeficit ? 'rgba(234, 88, 12, 0.55)' : 'rgba(13, 84, 43, 0.55)';
    // Warna teks selisih poin di tengah segitiga THE GAP.
    const gapTextColor = isDeficit ? '#9A3412' : '#0D542B';

    // Mengembalikan objek konfigurasi lengkap ECharts untuk Diagram Gap Analysis.
    return {
        // Mewarisi konfigurasi dasar ECharts termasuk catatan total responden N.
        ...baseOption(validResponses.value),
        // Judul dan subjudul grafik di bagian kiri atas kanvas yang dinamis mengikuti dimensi aktif.
        title: {
            text: `Gap Analysis Diagram: ${item.label}`,
            subtext: `Evaluasi selisih bekal lulusan (Performance) vs tuntutan dunia kerja (Potential) • N valid: ${formatNumber(validResponses.value, 0)}`,
            left: 20,
            top: 12,
            textStyle: {
                fontSize: 16,
                fontWeight: 'bold',
                color: '#0F172A',
            },
            subtextStyle: {
                fontSize: 11,
                color: '#64748B',
            },
        },
        // Legenda garis Potential vs Performance di bagian bawah kanvas.
        legend: {
            show: true,
            bottom: 10,
            itemGap: 24,
            icon: 'circle',
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
            data: [
                'Potential (Where We Want To Be) - Tuntutan Kerja',
                'Performance (Where We Are) - Bekal Saat Lulus',
            ],
        },
        // Mengatur margin area plot; right: 250 memberi ruang lebar agar label keterangan di kanan titik tidak terpotong.
        grid: {
            left: 48,
            right: 250,
            top: 76,
            bottom: 64,
            containLabel: true,
        },
        // Sumbu X: dua titik fase waktu dari Titik Masuk Kuliah hingga Evaluasi di Dunia Kerja.
        xAxis: {
            type: 'category',
            // boundaryGap: false agar titik pertama menempel tepat di sumbu Y dan titik kedua di ujung kanan plot.
            boundaryGap: false,
            data: ['Titik Masuk Kuliah (Baseline)', 'Evaluasi di Dunia Kerja'],
            axisLine: { lineStyle: { color: '#94A3B8', width: 2 } },
            axisTick: { show: false },
            axisLabel: {
                color: '#334155',
                fontWeight: 700,
                fontSize: 12,
                margin: 14,
            },
            splitLine: { show: false },
        },
        // Sumbu Y: skala Likert terkunci dari 1 sampai 5 dengan interval 1 poin.
        yAxis: {
            type: 'value',
            min: 1,
            max: 5,
            interval: 1,
            name: 'Skor Likert (1 - 5)',
            nameGap: 26,
            nameTextStyle: { color: '#475569', fontWeight: 700, fontSize: 11 },
            axisLine: { show: true, lineStyle: { color: '#94A3B8', width: 2 } },
            axisLabel: { color: '#475569', fontWeight: 600, fontSize: 11 },
            splitLine: { lineStyle: { color: chartColors.gridLine, type: 'dashed' } },
        },
        // Tooltip HTML saat kursor menyentuh titik atau garis grafik.
        tooltip: {
            trigger: 'item',
            formatter: () => `
                <div class="space-y-1 p-1">
                    <p class="font-extrabold text-sm border-b pb-1 text-[#0D542B]">${item.label}</p>
                    <p class="text-xs text-slate-600">Potential (Tuntutan Kerja): <strong class="text-[#0D542B]">${needScore}</strong></p>
                    <p class="text-xs text-slate-600">Performance (Saat Lulus): <strong class="text-emerald-700">${gradScore}</strong></p>
                    <p class="text-xs text-slate-600">Gap Selisih: <strong class="${isDeficit ? 'text-amber-700' : 'text-[#0D542B]'}">${gapSign} poin</strong> (${statusText})</p>
                </div>
            `,
        },
        // Tiga seri pembentuk Diagram Gap: 1) Poligon area segitiga kustom, 2) Garis Potential, 3) Garis Performance.
        series: [
            // Series 1: Area Segitiga Arsiran "THE GAP" menggunakan tipe 'custom' (hanya digambar jika ada selisih gap).
            {
                id: 'gap_triangle_area',
                name: 'The Gap Area',
                type: 'custom',
                // z: 2 menempatkan arsiran segitiga di belakang garis (z: 5) agar garis tetap tajam.
                z: 2,
                // Fungsi renderItem menggambar poligon segitiga, garis penutup vertikal, dan teks "THE GAP" di titik tengah segitiga.
                renderItem: (params, api) => {
                    // Jika nilai Potential dan Performance sama (netral), kembalikan grup kosong tanpa segitiga.
                    if (isNeutral) {
                        return {
                            type: 'group',
                            children: [],
                        };
                    }

                    // Mengonversi koordinat data [x, y] menjadi posisi piksel layar [px, py] pada kanvas.
                    const p0 = api.coord([0, baselineY]);
                    const pPotential = api.coord([1, needScore]);
                    const pPerformance = api.coord([1, gradScore]);

                    // Menghitung titik tengah (centroid) segitiga untuk meletakkan tulisan "THE GAP".
                    const centerX = (p0[0] + pPotential[0] + pPerformance[0]) / 3;
                    const centerY = (p0[1] + pPotential[1] + pPerformance[1]) / 3;

                    // Mengembalikan grup elemen grafis penyusun area segitiga gap.
                    return {
                        type: 'group',
                        children: [
                            // Poligon segitiga arsiran antara titik awal, titik Potential, dan titik Performance.
                            {
                                type: 'polygon',
                                shape: {
                                    points: [p0, pPotential, pPerformance],
                                },
                                style: {
                                    fill: gapAreaColor,
                                    stroke: gapBorderColor,
                                    lineWidth: 1.5,
                                    lineDash: [4, 4],
                                },
                            },
                            // Garis penutup vertikal di sisi kanan yang menghubungkan titik Potential dan Performance.
                            {
                                type: 'line',
                                shape: {
                                    x1: pPotential[0],
                                    y1: pPotential[1],
                                    x2: pPerformance[0],
                                    y2: pPerformance[1],
                                },
                                style: {
                                    stroke: gapBorderColor,
                                    lineWidth: 2,
                                },
                            },
                            // Teks judul "THE GAP" di tengah area segitiga.
                            {
                                type: 'text',
                                style: {
                                    text: 'THE GAP',
                                    x: centerX + 20,
                                    y: centerY - 9,
                                    textAlign: 'center',
                                    textVerticalAlign: 'middle',
                                    fill: '#0F172A',
                                    fontSize: 13,
                                    fontWeight: 900,
                                    letterSpacing: 2,
                                },
                            },
                            // Teks angka selisih poin (Defisit/Surplus) tepat di bawah tulisan "THE GAP".
                            {
                                type: 'text',
                                style: {
                                    text: `${gapSign} Poin (${isDeficit ? 'Defisit' : 'Surplus'})`,
                                    x: centerX + 20,
                                    y: centerY + 11,
                                    textAlign: 'center',
                                    textVerticalAlign: 'middle',
                                    fill: gapTextColor,
                                    fontSize: 11,
                                    fontWeight: 700,
                                },
                            },
                        ],
                    };
                },
                // Data pemicu renderItem (menyertakan item.key dan selectedAspectIndex agar selalu re-render saat dimensi diganti).
                data: isNeutral ? [] : [[needScore, gradScore, gap, item.key, selectedAspectIndex.value]],
            },
            // Series 2: Garis Potential (Where We Want To Be) - Tuntutan Kerja.
            {
                id: 'line_potential',
                name: 'Potential (Where We Want To Be) - Tuntutan Kerja',
                type: 'line',
                z: 5,
                // Dua titik data: baselineY di awal dan needScore di evaluasi dunia kerja.
                data: [baselineY, needScore],
                // Garis putus-putus tebal 3.5px berwarna Hijau UKDW (#0D542B).
                lineStyle: {
                    width: 3.5,
                    type: 'dashed',
                    color: chartColors.potential,
                },
                // Titik simpul berwarna Hijau UKDW dengan border putih 2.5px.
                itemStyle: {
                    color: chartColors.potential,
                    borderColor: '#FFFFFF',
                    borderWidth: 2.5,
                },
                symbol: 'circle',
                symbolSize: 13,
                // Label keterangan yang hanya ditampilkan pada titik ujung kanan (dataIndex === 1).
                label: {
                    show: true,
                    formatter: (param) => {
                        if (param.dataIndex === 1) {
                            if (isNeutral) {
                                return `Potential & Performance\nSkor ${needScore}`;
                            }
                            return `Potential (Where We Want To Be)\nTuntutan Kerja: Skor ${needScore}`;
                        }
                        return '';
                    },
                    position: 'right',
                    distance: 14,
                    color: chartColors.potential,
                    fontSize: 11,
                    fontWeight: 700,
                    lineHeight: 16,
                },
            },
            // Series 3: Garis Performance (Where We Are) - Bekal Saat Lulus.
            {
                id: 'line_performance',
                name: 'Performance (Where We Are) - Bekal Saat Lulus',
                type: 'line',
                z: 5,
                // Dua titik data: baselineY di awal dan gradScore di evaluasi dunia kerja.
                data: [baselineY, gradScore],
                // Garis solid tebal 3.5px berwarna Hijau Emerald (#059669).
                lineStyle: {
                    width: 3.5,
                    type: 'solid',
                    color: chartColors.performance,
                },
                // Titik simpul berwarna Hijau Emerald dengan border putih 2.5px.
                itemStyle: {
                    color: chartColors.performance,
                    borderColor: '#FFFFFF',
                    borderWidth: 2.5,
                },
                symbol: 'circle',
                symbolSize: 13,
                // Label keterangan hanya tampil di ujung kanan jika nilainya tidak sama dengan Potential (tidak netral).
                label: {
                    show: true,
                    formatter: (param) => {
                        if (param.dataIndex === 1 && !isNeutral) {
                            return `Performance (Where We Are)\nBekal Saat Lulus: Skor ${gradScore}`;
                        }
                        return '';
                    },
                    position: 'right',
                    distance: 14,
                    color: chartColors.performance,
                    fontSize: 11,
                    fontWeight: 700,
                    lineHeight: 16,
                },
            },
        ],
    };
});

// Narasi analisis dinamis khusus dimensi kompetensi yang sedang dipilih pada tab Diagram Gap.
const aspectAnalysis = computed(() => {
    const item = activeAspect.value;
    const isDeficit = item.isDeficit;
    // Gap nol dimaknai sebagai selaras (bukan surplus).
    const isNeutral = item.gap === 0;
    const gapSign = item.gap > 0 ? `+${item.gap}` : `${item.gap}`;

    // Kalimat pembuka yang membandingkan skor Performance vs Potential dimensi aktif.
    const lead = `Pada dimensi "${item.label}", alumni menilai rata-rata bekal kompetensi saat lulus berada pada skor ${item.grad} (Performance / Where We Are), sementara tuntutan kebutuhan nyata di dunia kerja berada pada skor ${item.need} (Potential / Where We Want To Be).`;

    // Kalimat detail rekomendasi berdasarkan kondisi netral, defisit, atau surplus.
    const detail = isNeutral
        ? `Bekal kompetensi "${item.label}" dan tuntutan dunia kerja berada pada skor yang sama. Tidak terdapat gap yang perlu ditutup pada dimensi ini.`
        : (isDeficit
        ? `Terdapat defisit gap sebesar ${gapSign} poin. Hal ini mengindikasikan bahwa dunia industri menuntut penguasaan "${item.label}" yang lebih tinggi dibandingkan bekal awal kelulusan, sehingga program studi direkomendasikan memperkuat integrasi materi dan praktik pada dimensi ini ke dalam kurikulum pembelajaran.`
        : `Tercatat surplus gap sebesar ${gapSign} poin. Bekal kompetensi "${item.label}" yang ditanamkan selama perkuliahan di UKDW telah melampaui ekspektasi tuntutan operasional di lingkungan kerja alumni.`);

    return {
        title: `Kilas Gap Analisis · ${item.label}`,
        statusBadge: isNeutral ? 'Gap Selaras' : (isDeficit ? 'Defisit Kompetensi' : 'Surplus Kompetensi'),
        badgeClass: isNeutral
            ? 'bg-slate-50 text-slate-700 border border-slate-300'
            : (isDeficit ? 'bg-amber-50 text-amber-900 border border-amber-300' : 'bg-emerald-50 text-[#0D542B] border border-emerald-300'),
        lead,
        detail,
    };
});

// Data tabel ringkasan 3 baris (Potential, Performance, dan THE GAP) khusus dimensi aktif.
const aspectTable = computed(() => ({
    columns: [
        { key: 'metric', label: 'Indikator Evaluasi' },
        { key: 'score', label: 'Nilai Skor', align: 'right' },
        { key: 'description', label: 'Keterangan' },
    ],
    rows: [
        {
            metric: 'Potential (Where We Want To Be)',
            score: formatNumber(activeAspect.value.need, 0),
            description: 'Tingkat kompetensi yang dibutuhkan dalam dunia kerja',
        },
        {
            metric: 'Performance (Where We Are)',
            score: formatNumber(activeAspect.value.grad, 0),
            description: 'Tingkat penguasaan kompetensi saat lulus dari UKDW',
        },
        {
            metric: 'THE GAP (Selisih Evaluasi)',
            score: activeAspect.value.gap > 0 ? `+${activeAspect.value.gap}` : `${activeAspect.value.gap}`,
            description: activeAspect.value.gap === 0
                ? 'Selaras (Bekal dan kebutuhan berada pada skor yang sama)'
                : (activeAspect.value.isDeficit ? 'Defisit (Kebutuhan penguatan kurikulum)' : 'Surplus (Bekal melampaui kebutuhan)'),
        },
    ],
}));

// -----------------------------------------------------------------------------
// 2. GRAFIK KOMPARASI SELURUH DIMENSI (PETA KOMPARASI MAKRO 7 ASPEK)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts untuk grafik batang berpasangan (grouped bar) seluruh 7 aspek kompetensi F17 sekaligus.
const unifiedOption = computed(() => {
    // Daftar nama 7 dimensi kompetensi untuk sumbu X.
    const labels = series.value.map(seriesLabel);
    // Array nilai skor saat lulus untuk masing-masing dimensi.
    const gradScores = series.value.map((item) => Number(item.graduation_score || 0));
    // Array nilai skor kebutuhan dunia kerja untuk masing-masing dimensi.
    const needScores = series.value.map((item) => Number(item.need_score || 0));
    // Array nilai gap selisih per dimensi.
    const gapScores = series.value.map((item) => Number(item.gap || 0));

    // Mengembalikan objek konfigurasi ECharts untuk grafik komparasi 7 dimensi.
    return {
        // Mewarisi konfigurasi dasar ECharts.
        ...baseOption(validResponses.value),
        // Judul dan subjudul grafik komparasi makro.
        title: {
            text: 'Peta Komparasi Seluruh Dimensi Kompetensi (7 Aspek F17)',
            subtext: `Perbandingan bekal saat lulus dan tuntutan kerja seluruh aspek • N valid: ${formatNumber(validResponses.value, 0)}`,
            left: 20,
            top: 10,
            textStyle: { fontSize: 16, fontWeight: 'bold', color: '#0F172A' },
            subtextStyle: { fontSize: 11, color: '#64748B' },
        },
        // Legenda dua seri batang berpasangan di bagian bawah kanvas.
        legend: {
            data: ['Kompetensi Saat Lulus', 'Kompetensi Diperlukan Kerja'],
            bottom: 8,
            itemGap: 16,
            icon: 'circle',
            textStyle: { color: '#334155', fontWeight: 600, fontSize: 11 },
        },
        // Mengatur margin ruang kanvas grafik.
        grid: { left: 40, right: 30, top: 64, bottom: 48, containLabel: true },
        // Sumbu X: 7 nama dimensi kompetensi dengan pembungkusan baris otomatis (width: 118).
        xAxis: {
            type: 'category',
            data: labels,
            axisLabel: {
                color: '#334155',
                fontSize: 11,
                interval: 0,
                width: 118,
                overflow: 'break',
                lineHeight: 14,
            },
            axisLine: { lineStyle: { color: '#CBD5E1', width: 1 } },
        },
        // Sumbu Y: skala Likert 0 sampai 5.
        yAxis: {
            type: 'value',
            min: 0,
            max: 5,
            interval: 1,
            name: 'Skor Likert (1 - 5)',
            nameGap: 16,
            nameTextStyle: { color: '#475569', fontWeight: 600, fontSize: 11 },
            axisLabel: { color: chartColors.axis },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Tooltip HTML yang menampilkan perbandingan skor Saat Lulus dan Diperlukan Kerja pada satu dimensi.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const titleText = escapeHtml(params[0]?.name || '');
                const grad = Number(params.find((p) => p.seriesName.includes('Saat Lulus'))?.value || 0);
                const need = Number(params.find((p) => p.seriesName.includes('Diperlukan'))?.value || 0);

                return `
                    <div class="space-y-1">
                        <p class="font-extrabold text-sm border-b border-emerald-100 pb-1 text-[#0D542B]">${titleText}</p>
                        <p class="text-xs text-slate-600">Saat Lulus: <strong class="text-[#0D542B]">${formatNumber(grad, 0)}</strong></p>
                        <p class="text-xs text-slate-600">Diperlukan Kerja: <strong class="text-slate-800">${formatNumber(need, 0)}</strong></p>
                    </div>
                `;
            },
        },
        // Dua seri batang berpasangan: Kompetensi Saat Lulus (Hijau UKDW) dan Kompetensi Diperlukan Kerja (Slate Abu-abu).
        series: [
            {
                // Seri batang kiri: rata-rata bekal kompetensi saat lulus.
                name: 'Kompetensi Saat Lulus',
                type: 'bar',
                // Ketebalan maksimal batang (22px); ubah angka ini jika ingin batang lebih lebar/ramping.
                barMaxWidth: 22,
                // Jarak antar dua batang dalam satu dimensi (18%).
                barGap: '18%',
                data: gradScores,
                // Warna batang Hijau UKDW (#0D542B) dengan sudut atas membulat 4px.
                itemStyle: { color: chartColors.potential, borderRadius: [4, 4, 0, 0] },
                // Label skor angka tepat di atas ujung batang.
                label: {
                    show: true,
                    position: 'top',
                    formatter: ({ value }) => formatNumber(value, 0),
                    fontSize: 10,
                    fontWeight: 'bold',
                    color: chartColors.potential,
                },
            },
            {
                // Seri batang kanan: rata-rata kompetensi yang dibutuhkan di dunia kerja.
                name: 'Kompetensi Diperlukan Kerja',
                type: 'bar',
                barMaxWidth: 22,
                barGap: '18%',
                data: needScores,
                // Warna batang Slate sedang (#64748B) dengan sudut atas membulat 4px; ganti hex ini untuk mengubah warna batang kebutuhan.
                itemStyle: { color: '#64748B', borderRadius: [4, 4, 0, 0] },
                // Label skor angka tepat di atas ujung batang.
                label: {
                    show: true,
                    position: 'top',
                    formatter: ({ value }) => formatNumber(value, 0),
                    fontSize: 10,
                    fontWeight: 'bold',
                    color: '#475569',
                },
            },
        ],
    };
});

// Data tabel komparasi skor saat lulus, kebutuhan kerja, gap selisih, dan status evaluasi untuk seluruh 7 dimensi.
const unifiedTable = computed(() => ({
    columns: [
        { key: 'name', label: 'Dimensi Kompetensi (7 Aspek F17)' },
        { key: 'graduation', label: 'Saat Lulus (A)', align: 'right' },
        { key: 'need', label: 'Diperlukan Kerja (B)', align: 'right' },
        { key: 'gap', label: 'Gap Selisih (A - B)', align: 'right' },
        { key: 'status', label: 'Status Evaluasi', align: 'center' },
    ],
    rows: series.value.map((item) => {
        const gap = Number(item.gap || 0);
        return {
            name: seriesLabel(item),
            graduation: formatNumber(item.graduation_score, 0),
            need: formatNumber(item.need_score, 0),
            gap: gap > 0 ? `+${formatNumber(gap, 0)}` : formatNumber(gap, 0),
            status: gap === 0 ? 'Sesuai' : (item.is_deficit ? 'Defisit (Evaluasi)' : 'Surplus (Terpenuhi)'),
        };
    }),
}));

// Narasi analisis dinamis yang otomatis mencari dimensi dengan kepemilikan tertinggi/terendah dan gap surplus/defisit terbesar.
const dynamicGapAnalysis = computed(() => {
    const items = aspects.value;
    if (items.length === 0) {
        return {
            title: 'Kilas Analisis Kompetensi & Gap Lulusan',
            statusBadge: 'Kompetensi & Gap',
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            lead: 'Data kompetensi lulusan sedang dimuat.',
            detail: '',
        };
    }

    // Urutkan aspek dari gap tertinggi (paling surplus) ke terendah (paling defisit).
    const sortedByGap = [...items].sort((a, b) => b.gap - a.gap);
    const topGap = sortedByGap[0];
    const bottomGap = sortedByGap[sortedByGap.length - 1];

    // Urutkan aspek dari skor bekal saat lulus tertinggi ke terendah.
    const sortedByGrad = [...items].sort((a, b) => b.grad - a.grad);
    const topGrad = sortedByGrad[0];
    const bottomGrad = sortedByGrad[sortedByGrad.length - 1];

    const rincianList = sortedByGap.map((i, idx) => `${idx + 1}. ${i.label} (${i.gap > 0 ? `+${formatNumber(i.gap, 0)}` : formatNumber(i.gap, 0)})`).join(', ');

    const lead = `Grafik menyajikan perbandingan bekal kompetensi saat lulus dengan kebutuhan dunia kerja beserta gap selisihnya pada 7 dimensi. Kompetensi dengan kepemilikan tertinggi saat lulus adalah ${topGrad.label} (skor ${formatNumber(topGrad.grad, 0)}), sedangkan terendah adalah ${bottomGrad.label} (skor ${formatNumber(bottomGrad.grad, 0)}).`;

    const detail = `Berdasarkan selisih gap (bekal lulus dikurangi kebutuhan kerja), dimensi dengan gap paling surplus/selaras adalah ${topGap.label} (${topGap.gap > 0 ? `+${formatNumber(topGap.gap, 0)}` : formatNumber(topGap.gap, 0)}), sementara dimensi dengan defisit terbesar yang paling membutuhkan penguatan kurikulum adalah ${bottomGap.label} (${bottomGap.gap > 0 ? `+${formatNumber(bottomGap.gap, 0)}` : formatNumber(bottomGap.gap, 0)}). Rincian urutan gap 7 dimensi dari tertinggi ke terendah: ${rincianList}.`;

    return {
        title: 'Kilas Analisis Kompetensi & Gap Lulusan',
        statusBadge: 'Kompetensi & Gap',
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        lead,
        detail,
    };
});

// Menyusun konfigurasi 2 tab visualisasi (Diagram Gap per Dimensi dan Komparasi Seluruh Dimensi) untuk AnalyticsTabbedContainer.
const views = computed(() => [
    {
        // Tab 1: Diagram Gap Analysis segitiga per dimensi yang dapat diganti melalui bar tombol pills.
        key: 'gap_analysis_diagram',
        chartType: 'line',
        tabLabel: 'Diagram Gap per Dimensi',
        title: `Gap Analysis Diagram: ${activeAspect.value.label}`,
        description: 'Visualisasi Gap Analysis Diagram: membandingkan garis ekspektasi tuntutan kerja (Potential / Where We Want To Be) dengan garis bekal kelulusan (Performance / Where We Are) serta area selisih (THE GAP).',
        option: gapDiagramOption.value,
        tableData: aspectTable.value,
        // Tinggi kanvas grafik tab 1 (440px); ubah angka ini untuk menyesuaikan tinggi Diagram Gap.
        height: 440,
        analysis: aspectAnalysis.value,
    },
    {
        // Tab 2: Grafik batang berpasangan seluruh 7 aspek kompetensi F17.
        key: 'unified_gap',
        chartType: 'combo_bar_line',
        tabLabel: 'Komparasi Seluruh Dimensi',
        title: 'Peta Komparasi Seluruh Dimensi Kompetensi (7 Aspek F17)',
        description: 'Grafik komparasi makro: batang hijau menunjukkan rata-rata bekal saat lulus UKDW dan batang abu-abu menunjukkan rata-rata kebutuhan dunia kerja.',
        option: unifiedOption.value,
        tableData: unifiedTable.value,
        // Tinggi kanvas grafik tab 2 (420px); ubah angka ini untuk menyesuaikan tinggi grafik komparasi.
        height: 420,
        analysis: dynamicGapAnalysis.value,
    },
]);
</script>

<template>
    <!-- Kontainer tab terpadu (GU18): merender header & switcher tab, Kilas Indikator, area grafik ECharts, dan panel/tabel Data serta meneruskan event klik (@select) dan reset (@reset) ke induk -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 18"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    >
        <!-- Slot Kontrol Tambahan di atas kanvas grafik: hanya tampil saat tab 'gap_analysis_diagram' aktif -->
        <template #before-chart="{ view }">
            <div v-if="view.key === 'gap_analysis_diagram'" class="mb-4 space-y-3">
                <!-- Baris Tombol Pemilih Dimensi Kompetensi (Chips Pills) -->
                <div>
                    <!-- Label instruksi dan indikator posisi dimensi yang sedang dilihat -->
                    <div class="flex items-center justify-between mb-1.5 flex-wrap gap-2">
                        <span class="text-xs font-bold text-slate-700">
                            Pilih Dimensi Kompetensi untuk Ditinjau Satu per Satu:
                        </span>
                        <span class="text-[11px] text-slate-500 font-medium">
                            Menampilkan <strong>{{ activeAspect.label }}</strong> (Dimensi {{ selectedAspectIndex + 1 }} dari {{ aspects.length }})
                        </span>
                    </div>

                    <!-- Daftar tombol dimensi kompetensi; klik tombol memanggil selectAspect(idx) untuk memperbarui grafik dan kartu ringkasan -->
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-1 scrollbar-none flex-wrap sm:flex-nowrap">
                        <button
                            v-for="(asp, idx) in aspects"
                            :key="asp.key"
                            type="button"
                            @click="selectAspect(idx)"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold transition-all cursor-pointer whitespace-nowrap flex items-center gap-1.5 border"
                            :class="selectedAspectIndex === idx
                                ? 'bg-[#0D542B] text-white border-[#0D542B] shadow-xs'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50 hover:border-slate-300'"
                        >
                            <span>{{ asp.label }}</span>
                            <!-- Lencana nilai gap pada setiap tombol dimensi (abu-abu jika 0, amber jika defisit, hijau jika surplus) -->
                            <span
                                class="text-[10px] px-1.5 py-0.2 rounded-md font-mono"
                                :class="selectedAspectIndex === idx
                                    ? 'bg-white/20 text-white'
                                    : (asp.gap === 0 ? 'bg-slate-100 text-slate-700' : (asp.isDeficit ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'))"
                            >
                                {{ asp.gap > 0 ? `+${asp.gap}` : asp.gap }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Kartu Ringkasan Indikator Cepat (Potential, Performance, dan THE GAP) untuk Dimensi Aktif -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                    <!-- Kolom 1: Skor Potential (Tuntutan Kerja) -->
                    <div class="flex items-center gap-2.5">
                        <div class="w-2.5 h-2.5 rounded-full bg-[#0D542B] shrink-0"></div>
                        <div>
                            <span class="block text-slate-500 text-[11px] font-semibold">Tuntutan Dunia Kerja (Potential)</span>
                            <span class="font-extrabold text-sm text-[#0D542B]">Skor {{ activeAspect.need }} / 5</span>
                        </div>
                    </div>

                    <!-- Kolom 2: Skor Performance (Bekal Lulus) -->
                    <div class="flex items-center gap-2.5">
                        <div class="w-2.5 h-2.5 rounded-full bg-[#059669] shrink-0"></div>
                        <div>
                            <span class="block text-slate-500 text-[11px] font-semibold">Bekal Saat Lulus (Performance)</span>
                            <span class="font-extrabold text-sm text-emerald-700">Skor {{ activeAspect.grad }} / 5</span>
                        </div>
                    </div>

                    <!-- Kolom 3: Nilai THE GAP (Selisih Evaluasi) -->
                    <div class="flex items-center gap-2.5 sm:border-l sm:border-slate-200 sm:pl-3">
                        <div
                            class="w-2.5 h-2.5 rounded-full shrink-0"
                            :class="activeAspect.gap === 0 ? 'bg-slate-400' : (activeAspect.isDeficit ? 'bg-amber-600' : 'bg-[#0D542B]')"
                        ></div>
                        <div>
                            <span class="block text-slate-500 text-[11px] font-semibold">THE GAP (Selisih Evaluasi)</span>
                            <span
                                class="font-extrabold text-sm"
                                :class="activeAspect.gap === 0 ? 'text-slate-700' : (activeAspect.isDeficit ? 'text-amber-800' : 'text-[#0D542B]')"
                            >
                                {{ activeAspect.gap > 0 ? `+${activeAspect.gap}` : activeAspect.gap }} Poin
                                ({{ activeAspect.gap === 0 ? 'Selaras' : (activeAspect.isDeficit ? 'Defisit' : 'Surplus') }})
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </AnalyticsTabbedContainer>
</template>
