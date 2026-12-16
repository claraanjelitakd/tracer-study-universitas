<script setup>
/**
 * Komponen Indikator GU12 (Indikator 12): Jenis Tempat Bekerja (Instrumen F11).
 *
 * Jenis visualisasi:
 * - Grafik batang horizontal (Proporsi Universitas).
 * - Grafik batang bertumpuk 100% horizontal dengan legenda kategori vertikal kustom (Komposisi Bertumpuk).
 * - Awan kata (Awan Kata Lainnya, muncul kondisional bila ada isian jenis tempat kerja lainnya yang valid).
 * - Opsi konfigurasi matriks heatmap cadangan (`heatmapOption`) untuk sebaran sektor per prodi.
 *
 * Tab yang tersedia di AnalyticsTabbedContainer:
 * 1. Proporsi Universitas
 * 2. Komposisi Bertumpuk
 * 3. Awan Kata Lainnya (opsional jika lainnyaRecords.length > 0)
 *
 * Inti perhitungan:
 * Menyaring dan mengurutkan distribusi sektor kerja F11 tingkat universitas,
 * menghitung persentase komposisi tiap sektor per program studi (count / total * 100),
 * menormalisasi intensitas sel matriks skala 1-5 untuk heatmap, serta memisahkan
 * isian teks bebas Lainnya dari distribusi utama.
 */
// Mengimpor fungsi computed dari Vue untuk membangun properti turunan reaktif.
import { computed } from 'vue';
// Mengimpor kontainer tab analitik standar untuk merender grafik, tabel data, dan kartu analisis.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor utilitas palet, konfigurasi dasar grafik, dan pemformatan teks/angka dari modul bersama.
import {
    // Mengimpor palet skala warna ordinal 5 tingkat (merah hingga hijau tua).
    analyticsScalePalette,
    // Mengimpor fungsi opsi dasar ECharts (font, animasi, tooltip default).
    baseOption,
    // Mengimpor fungsi sanitasi HTML agar karakter khusus di tooltip aman dirender.
    escapeHtml,
    // Mengimpor pemformat angka ribuan lokal Indonesia.
    formatNumber,
    // Mengimpor pemformat angka persentase dengan simbol %.
    formatPercentage,
    // Mengimpor helper pembaca kategori standar dari objek record responden.
    recordCategory,
    // Mengimpor helper pembaca label kategori dari objek item seri.
    seriesLabel,
    // Mengimpor helper pembaca nilai jumlah dari objek item seri.
    seriesMetric,
} from '../analyticsChartOptions';

// Kontrak properti data indikator, filter aktif, dan status pemuatan data dari komponen induk.
const props = defineProps({
    // Data utama F11 dari backend (series, prodi_series, records, summary).
    chart: { type: Object, default: () => ({}) },
    // Label kategori jenis tempat bekerja yang sedang dipilih pengguna untuk cross-filtering.
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap yang diteruskan kontainer induk (default 'count').
    heatmapMode: { type: String, default: 'count' },
    // Penanda status loading saat data sedang diambil dari server.
    loading: { type: Boolean, default: false },
});

// Event seleksi data diteruskan ke panel induk untuk cross-filtering dan reset filter.
const emit = defineEmits(['select', 'reset']);

// Mengambil array distribusi jenis tempat bekerja tingkat universitas dari props.chart.series.
const series = computed(() => props.chart?.series || []);
// Mengambil data agregat jenis tempat bekerja per program studi yang sudah dihitung backend (dipakai heatmap & stacked bar).
const prodiSeries = computed(() => props.chart?.prodi_series || []);
// Mengambil daftar catatan responden individu untuk jenis tempat bekerja.
const records = computed(() => props.chart?.records || []);
// Mengambil total responden valid dari summary backend, atau panjang records sebagai cadangan.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);

// Peta warna tetap per sektor tempat bekerja agar warna kategori konsisten di grafik stacked bar dan legendanya.
// Jika ingin mengganti warna salah satu sektor tempat bekerja, ubah kode hex pada baris kategori terkait di bawah ini.
const workplaceColorMap = {
    // Merah untuk sektor Wiraswasta/perusahaan sendiri.
    'Wiraswasta/perusahaan sendiri': '#B91C1C',
    // Oranye untuk sektor Perusahaan swasta.
    'Perusahaan swasta': '#EA580C',
    // Kuning emas untuk sektor BUMN/BUMD.
    'BUMN/BUMD': '#FACC15',
    // Hijau muda untuk sektor Organisasi non-profit/LSM.
    'Organisasi non-profit/LSM': '#5EBA7D',
    // Hijau tua untuk sektor Instansi pemerintah.
    'Instansi pemerintah': '#1E6B37',
    // Slate/abu-abu netral untuk kategori Lainnya.
    'Lainnya': '#94A3B8',
};
// Fungsi helper untuk mengambil warna kategori dari workplaceColorMap (fallback ke abu-abu slate #64748B jika tidak terdaftar).
const getWorkplaceColor = (cat) => workplaceColorMap[cat] || '#64748B';

// Fungsi pemendek label sektor khusus untuk legenda vertikal agar teks tidak bertabrakan dengan area batang grafik.
// Jika ingin mengubah singkatan teks di legenda kanan stacked bar, ubah nilai string di objek ini.
const workplaceLegendLabel = (label) => ({
    'Perusahaan swasta': 'Perusahaan swasta',
    'Instansi pemerintah': 'Instansi pemerintah',
    'Organisasi non-profit/LSM': 'Organisasi nirlaba/LSM',
    'BUMN/BUMD': 'BUMN/BUMD',
    'Wiraswasta/perusahaan sendiri': 'Wiraswasta',
    'Institusi/Organisasi Multilateral': 'Multilateral',
    'Lainnya': 'Lainnya',
}[label] || label);

// Fungsi pembangun komponen ECharts `graphic` berupa legenda kategori vertikal di sisi kanan grafik stacked bar.
// Mengikuti tata letak Indikator 02 tanpa memberi makna peringkat nilai pada kategori nominal F11.
const workplaceStackLegend = (categories) => {
    // Menentukan tinggi tiap baris kotak legenda: lebih rapat (36px) jika kategori > 5 agar muat vertikal.
    const rowHeight = categories.length > 5 ? 36 : 44;
    // Menghitung total tinggi blok legenda untuk menentukan posisi tengah judul vertikal.
    const totalHeight = categories.length * rowHeight;
    // Membalik urutan kategori agar urutan dari atas ke bawah cocok dengan tumpukan batang.
    const reversedCategories = [...categories].reverse();
    // Elemen pertama: judul vertikal "Jenis tempat kerja" yang diputar 90 derajat di sebelah kiri kotak warna.
    const children = [{
        type: 'text',
        left: 0,
        top: Math.max(0, (totalHeight / 2) - 8),
        rotation: -Math.PI / 2,
        style: {
            text: 'Jenis tempat kerja',
            fill: '#0F172A',
            font: 'bold 11px Inter, sans-serif',
            textAlign: 'center',
        },
    }];

    // Melakukan perulangan setiap kategori untuk menggambar kotak warna (rect) dan label teksnya.
    reversedCategories.forEach((category, index) => {
        // Mengambil warna resmi kategori dari workplaceColorMap.
        const color = getWorkplaceColor(category);
        // Menghitung posisi vertikal (top) baris legenda ke-index.
        const top = index * rowHeight;
        // Menambahkan elemen kotak warna dan teks label ke array children graphic.
        children.push(
            {
                // Bentuk persegi panjang penanda warna kategori.
                type: 'rect',
                left: 28,
                top,
                shape: { width: 22, height: rowHeight },
                style: { fill: color, stroke: '#1E293B', lineWidth: 1 },
            },
            {
                // Teks nama kategori ringkas di sebelah kanan kotak warna.
                type: 'text',
                left: 58,
                top: top + Math.max(10, (rowHeight / 2) - 6),
                style: {
                    text: workplaceLegendLabel(category),
                    fill: '#1E293B',
                    font: '500 11px Inter, sans-serif',
                },
            },
        );
    });

    // Mengembalikan grup elemen graphic yang ditempatkan di kanan tengah area kanvas.
    return [{ type: 'group', right: 18, top: 'middle', children }];
};

// -----------------------------------------------------------------------------
// 1. BAR CHART: Proporsi Jenis Tempat Bekerja Universitas (Horizontal Bar)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts grafik batang horizontal untuk distribusi jenis tempat bekerja tingkat universitas.
const barOption = computed(() => {
    // Menyaring hanya kategori dengan jumlah > 0 lalu mengurutkan naik agar nilai terbanyak tampil di paling atas.
    const activeSeries = [...series.value]
        .filter((item) => seriesMetric(item) > 0)
        .sort((a, b) => seriesMetric(a) - seriesMetric(b));

    // Memetakan setiap kategori aktif menjadi objek item batang ECharts.
    const data = activeSeries.map((item) => {
        // Mengambil nama kategori jenis tempat bekerja.
        const label = seriesLabel(item);
        // Mengambil jumlah alumni pada kategori tersebut.
        const count = seriesMetric(item);
        // Mengecek apakah batang ini sedang aktif dipilih (atau belum ada filter aktif).
        const selected = !props.selectedLabel || props.selectedLabel === label;
        // Mengembalikan konfigurasi titik data batang.
        return {
            // Nama kategori di sumbu Y.
            name: label,
            // Panjang batang (jumlah alumni).
            value: count,
            // Persentase responden untuk ditampilkan di label kanan dan tooltip.
            percentage: item.percentage || 0,
            // Gaya visual batang individual.
            itemStyle: {
                // Warna batang: Hijau UKDW (#0D542B). Ubah kode hex di baris ini untuk mengganti warna batang grafik utama.
                color: '#0D542B',
                // Opasitas penuh (1) jika aktif, redup (0.22) jika kategori lain sedang dipilih.
                opacity: selected ? 1 : 0.22,
                // Membulatkan sudut kanan batang sebesar 4px.
                borderRadius: [0, 4, 4, 0],
            },
        };
    });

    // Menghitung tinggi kanvas dinamis; ubah angka minimum (340) atau pengali baris (44) untuk mengubah ukuran tinggi grafik.
    const chartHeight = Math.max(340, data.length * 44 + 70);

    // Mengembalikan objek konfigurasi lengkap ECharts.
    return {
        // Mewarisi opsi dasar ECharts dengan jumlah responden valid.
        ...baseOption(validResponses.value),
        // Pengaturan margin area plot grafik; ubah left/right/top/bottom jika label sumbu atau angka kanan terpotong.
        grid: {
            left: 20,
            right: 110,
            top: 24,
            bottom: 40,
            containLabel: true,
        },
        // Pengaturan sumbu X (horizontal): skala numerik jumlah alumni.
        xAxis: {
            // Tipe sumbu nilai numerik.
            type: 'value',
            // Judul sumbu X; ubah string ini untuk mengganti keterangan sumbu horizontal.
            name: 'Jumlah Alumni',
            // Menempatkan judul sumbu X di tengah bawah.
            nameLocation: 'middle',
            // Jarak judul dari garis sumbu X.
            nameGap: 28,
            // Garis bantu vertikal putus-putus abu-abu lembut (#E2E8F0).
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Pengaturan sumbu Y (vertikal): daftar nama jenis tempat bekerja.
        yAxis: {
            // Tipe sumbu kategori teks.
            type: 'category',
            // Mengambil daftar nama kategori dari data.
            data: data.map((d) => d.name),
            // Gaya label sumbu Y; ubah width, fontSize, atau color di sini jika ingin menyesuaikan teks kategori.
            axisLabel: {
                width: 260,
                overflow: 'break',
                fontSize: 11,
                lineHeight: 14,
                color: '#334155',
            },
        },
        // Pengaturan tooltip HTML saat kursor diarahkan ke batang.
        tooltip: {
            // Mewarisi gaya dasar tooltip.
            ...baseOption().tooltip,
            // Memicu tooltip berdasarkan baris sumbu.
            trigger: 'axis',
            // Sorotan bayangan di sepanjang baris batang.
            axisPointer: { type: 'shadow' },
            // Pembentuk HTML tooltip berisi nama instansi, jumlah alumni, dan persentase.
            formatter: (params) => {
                // Mengambil data item pada indeks yang disorot.
                const item = data[params[0]?.dataIndex];
                // Kembalikan string kosong jika data tidak ada.
                if (!item) return '';
                // Mengembalikan HTML aman yang diformat.
                return `<strong>${escapeHtml(item.name)}</strong><br>Jumlah: <strong>${formatNumber(item.value, 0)} alumni</strong> (${formatPercentage(item.percentage)})`;
            },
        },
        // Definisi seri batang horizontal utama.
        series: [{
            // Nama seri data.
            name: 'Jumlah Alumni',
            // Jenis grafik batang.
            type: 'bar',
            // Ketebalan maksimum batang (22px); ubah angka 22 ini untuk menebalkan atau menipiskan batang.
            barMaxWidth: 22,
            // Memasukkan array data batang.
            data,
            // Pengaturan label angka di ujung kanan setiap batang.
            label: {
                // Menampilkan label angka.
                show: true,
                // Posisi label di kanan batang.
                position: 'right',
                // Jarak label dari ujung batang (8px).
                distance: 8,
                // Format isi label: jumlah alumni diikuti persentase.
                formatter: ({ data }) => `${formatNumber(data.value, 0)} (${formatPercentage(data.percentage)})`,
                // Ukuran font label.
                fontSize: 11,
                // Ketebalan font label.
                fontWeight: 700,
                // Warna teks label kanan (#0F172A); ubah kode hex ini untuk mengganti warna teks angka.
                color: '#0F172A',
            },
            // Memastikan semua label tetap tampil meskipun berdekatan.
            labelLayout: {
                hideOverlap: false,
            },
        }],
        // Menyimpan tinggi kanvas dinamis untuk pembungkus grafik.
        _dynamicHeight: chartHeight,
    };
});

// Menyusun kolom dan baris tabel ringkasan proporsi jenis tempat bekerja tingkat universitas.
const barTable = computed(() => ({
    // Definisi header kolom tabel.
    columns: [
        // Kolom nama jenis perusahaan/instansi F11.
        { key: 'name', label: 'Jenis Perusahaan / Instansi (F11)' },
        // Kolom jumlah alumni rata kanan.
        { key: 'count', label: 'Jumlah Alumni (n)', align: 'right' },
        // Kolom persentase rata kanan.
        { key: 'percentage', label: 'Persentase', align: 'right' },
    ],
    // Memetakan seluruh item series menjadi baris tabel.
    rows: series.value.map((item) => ({
        // Nama kategori tempat bekerja.
        name: seriesLabel(item),
        // Jumlah alumni diformat ribuan.
        count: formatNumber(seriesMetric(item), 0),
        // Persentase diformat dengan simbol %.
        percentage: formatPercentage(item.percentage || 0),
    })),
}));

// Menyaring responden dengan kategori 'Lainnya'/'Other' yang memiliki rincian teks valid (dari jawaban F11 atau metadata perusahaan).
const lainnyaRecords = computed(() => records.value.flatMap((record) => {
    // Menormalisasi kategori jawaban menjadi huruf kecil tanpa spasi tepi.
    const category = String(record.category || record.answer || '').trim().toLowerCase();
    // Mengambil detail teks dari field detail atau jenis_perusahaan_lainnya.
    const detail = String(record.detail || record.jenis_perusahaan_lainnya || '').trim();
    // Memastikan teks detail benar-benar informatif (bukan kosong, '-', atau sekadar mengulang kata 'lainnya'/'other').
    const hasValidDetail = detail !== '' && detail !== '-' && !['lainnya', 'other'].includes(detail.toLowerCase());

    // Lewati record jika bukan kategori lainnya atau detailnya tidak valid.
    if (!['lainnya', 'other'].includes(category) || !hasValidDetail) {
        return [];
    }

    // Kembalikan record beserta properti other_detail untuk dipakai tabel dan awan kata.
    return [{ ...record, other_detail: detail }];
}));

// Menyusun kolom dan baris tabel daftar alumni dengan klasifikasi tempat kerja Lainnya.
const lainnyaTable = computed(() => ({
    // Definisi kolom tabel rincian tempat kerja Lainnya.
    columns: [
        // Kolom NIM alumni.
        { key: 'nim', label: 'NIM' },
        // Kolom nama lengkap alumni.
        { key: 'nama', label: 'Nama Alumni' },
        // Kolom program studi asal.
        { key: 'nama_prodi', label: 'Program Studi' },
        // Kolom nama perusahaan/instansi.
        { key: 'nama_perusahaan', label: 'Perusahaan / Instansi' },
        // Kolom teks jenis tempat kerja lainnya.
        { key: 'answer', label: 'Jenis Tempat Kerja Lainnya' },
    ],
    // Memetakan setiap record Lainnya menjadi baris tabel.
    rows: lainnyaRecords.value.map((record) => ({
        nim: record.nim || '-',
        nama: record.nama || '-',
        nama_prodi: record.nama_prodi || '-',
        nama_perusahaan: record.nama_perusahaan || '-',
        answer: record.other_detail,
    })),
}));

// Memproyeksikan field other_detail ke field answer karena komponen AnalyticsWordCloud membaca properti `answer`.
const lainnyaWordCloudRecords = computed(() => lainnyaRecords.value.map((record) => ({
    ...record,
    answer: record.other_detail,
})));

// -----------------------------------------------------------------------------
// 2. MATRIKS HEATMAP: Sebaran Sektor per Program Studi (Mengadopsi Indikator 02)
// -----------------------------------------------------------------------------
// Mengambil daftar nama program studi dari prodiSeries backend (atau diekstrak unik dari records jika prodiSeries kosong).
const prodis = computed(() => prodiSeries.value.length > 0
    ? prodiSeries.value.map((item) => item.prodi)
    : [...new Set(records.value.map((r) => r.nama_prodi || 'Tanpa prodi'))].sort());

// Palet warna diskret 5 tingkat untuk sel heatmap: merah (proporsi terendah) hingga hijau tua (proporsi tertinggi).
// Ubah array kode hex di baris ini jika ingin mengganti gradasi warna heatmap.
const workplaceHeatmapPalette = ['#B91C1C', '#EF4444', '#E2F3E7', '#2F7D4A', '#0D542B'];
// Mengumpulkan daftar unik seluruh kategori tempat bekerja yang memiliki minimal 1 responden agar komposisi prodi genap 100%.
const categories = computed(() => {
    // Mengambil kategori aktif dari data agregat per program studi.
    const fromProdi = prodiSeries.value.flatMap((p) => (p.items || []).filter((i) => i.count > 0).map((i) => i.label));
    // Mengambil kategori aktif dari data ringkasan tingkat universitas.
    const fromUniv = series.value.filter((s) => seriesMetric(s) > 0).map((s) => s.label);
    // Menggabungkan dan menghilangkan duplikasi kategori.
    const combined = [...new Set([...fromUniv, ...fromProdi])];
    // Kembalikan gabungan kategori aktif, atau fallback ke seluruh label di series jika gabungan kosong.
    return combined.length > 0 ? combined : [...new Set(series.value.map((s) => s.label))];
});

// Mengolah data matriks persentase dan jumlah alumni untuk setiap kombinasi (program studi, jenis tempat bekerja).
const heatmapData = computed(() => {
    // Daftar program studi untuk sumbu Y.
    const listProdis = prodis.value;
    // Daftar kategori sektor untuk sumbu X.
    const cats = categories.value;
    // Jika agregat prodiSeries dari backend tersedia, gunakan langsung agar konsisten dan cepat.
    if (prodiSeries.value.length > 0) {
        // Peta total responden per program studi untuk label sumbu Y.
        const prodiTotals = Object.fromEntries(prodiSeries.value.map((item) => [item.prodi, item.total]));
        // Menyusun sel matriks untuk setiap pasang (prodi, kategori).
        const rawValues = listProdis.flatMap((prodi, yIndex) => {
            // Mencari objek agregat milik prodi terkait.
            const backendProdi = prodiSeries.value.find((item) => item.prodi === prodi);

            // Memetakan setiap kategori menjadi sel pada baris prodi ini.
            return cats.map((cat, xIndex) => {
                // Mencari item kategori di dalam prodi terkait.
                const backendItem = backendProdi?.items?.find((item) => item.label === cat);
                // Mengambil jumlah alumni pada sel tersebut.
                const count = backendItem?.count || 0;

                // Mengembalikan objek data sel matriks sebelum normalisasi skala warna.
                return {
                    xIndex,
                    yIndex,
                    percentage: backendItem?.percentage || 0,
                    prodi,
                    category: cat,
                    count,
                    total: backendProdi?.total || 0,
                };
            });
        });
        // Mencari persentase tertinggi di seluruh matriks (minimal 1 untuk mencegah pembagian dengan nol).
        const maxPct = Math.max(...rawValues.map((value) => value.percentage), 1);
        // Menambahkan properti `value: [x, y, tingkat 1..5]` yang dibutuhkan oleh ECharts heatmap.
        const values = rawValues.map((value) => ({
            ...value,
            value: [
                value.xIndex,
                value.yIndex,
                Math.max(1, Math.min(5, Math.round((value.percentage / maxPct) * 4) + 1)),
            ],
        }));

        // Mengembalikan nilai sel, persentase maksimum, dan total per prodi.
        return { values, maxPct, prodiTotals };
    }

    // Fallback perhitungan di sisi klien jika prodiSeries backend belum tersedia.
    const prodiTotals = Object.fromEntries(
        listProdis.map((p) => [p, records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === p).length]),
    );

    // Array penampung sel matriks hasil agregasi manual dari records.
    const rawValues = [];
    // Melakukan iterasi tiap prodi dan kategori untuk menghitung count dan persentase.
    listProdis.forEach((prodi, yIndex) => {
        cats.forEach((cat, xIndex) => {
            const count = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi && recordCategory(r) === cat).length;
            const total = Math.max(prodiTotals[prodi], 1);
            const pct = Number(((count / total) * 100).toFixed(1));
            rawValues.push({
                xIndex,
                yIndex,
                percentage: pct,
                prodi,
                category: cat,
                count,
                total,
            });
        });
    });

    // Persentase tertinggi untuk normalisasi skala intensitas warna 1-5.
    const maxPct = Math.max(...rawValues.map((value) => value.percentage), 1);
    // Tingkat 1–5 hanya mengendalikan intensitas visual relatif; persentase asli tetap dipakai pada tooltip dan tabel.
    const values = rawValues.map((value) => ({
        ...value,
        value: [
            value.xIndex,
            value.yIndex,
            Math.max(1, Math.min(5, Math.round((value.percentage / maxPct) * 4) + 1)),
        ],
    }));

    return { values, maxPct, prodiTotals };
});

// Konfigurasi ECharts grafik heatmap sebaran jenis tempat bekerja antarprogram studi.
const heatmapOption = computed(() => {
    // Mengekstrak array sel dan total responden per prodi dari heatmapData.
    const { values, prodiTotals } = heatmapData.value;
    // Daftar kategori untuk sumbu X.
    const cats = categories.value;
    // Daftar program studi untuk sumbu Y.
    const listProdis = prodis.value;
    // Format label sumbu Y menyertakan jumlah sampel responden `(n=...)`.
    const yLabels = listProdis.map((p) => `${p} (n=${prodiTotals[p]})`);

    // Mengembalikan objek konfigurasi lengkap ECharts heatmap.
    return {
        // Mewarisi opsi dasar ECharts.
        ...baseOption(validResponses.value),
        // Margin area matriks; right: 150 menyediakan ruang untuk bilah visualMap di kanan.
        grid: { left: 20, right: 150, top: 75, bottom: 20, containLabel: true },
        // Sumbu X (atas): nama jenis tempat bekerja dimiringkan -35 derajat agar tidak bertabrakan.
        xAxis: {
            type: 'category',
            position: 'top',
            data: cats,
            axisLabel: {
                rotate: -35,
                color: '#1E293B',
                fontSize: 11,
                fontWeight: 600,
                interval: 0,
            },
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: '#CBD5E1' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            splitArea: { show: false },
        },
        // Sumbu Y (kiri): daftar program studi dari atas ke bawah.
        yAxis: {
            type: 'category',
            inverse: true,
            data: yLabels,
            axisLabel: { color: '#1E293B', fontSize: 11, fontWeight: 500 },
            axisTick: { show: true, alignWithLabel: true, lineStyle: { color: '#CBD5E1' } },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
            splitArea: { show: false },
        },
        // Peta warna kontinu (skala 1-5) di sebelah kanan matriks; ubah inRange.color lewat workplaceHeatmapPalette.
        visualMap: {
            type: 'continuous',
            min: 1,
            max: 5,
            precision: 0,
            orient: 'vertical',
            right: 18,
            top: 'middle',
            itemWidth: 18,
            itemHeight: 240,
            inRange: {
                color: workplaceHeatmapPalette,
            },
            text: ['5 (Proporsi tertinggi)', '1 (Proporsi terendah)'],
            textGap: 10,
            textStyle: { color: '#1E293B', fontSize: 11, fontWeight: 600 },
        },
        // Tooltip HTML saat kursor menyentuh salah satu sel heatmap.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `
                    <div class="font-sans text-xs">
                        <div class="font-bold text-slate-900 border-b border-slate-200 pb-1 mb-1.5">${escapeHtml(data.prodi)}</div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Instansi:</span> <strong>${escapeHtml(data.category)}</strong></div>
                        <div class="text-slate-600 mb-0.5"><span class="text-slate-500">Jumlah Alumni:</span> <strong>${formatNumber(data.count, 0)}</strong> (dari n=${data.total})</div>
                        <div class="text-slate-600"><span class="text-slate-500">Proporsi di Prodi:</span> <strong class="text-emerald-700 font-mono text-sm">${formatNumber(data.percentage, 1)}%</strong></div>
                    </div>
                `;
            },
        },
        // Seri tunggal bertipe heatmap dengan garis pemisah putih antar-sel.
        series: [{
            name: 'Proporsi Tempat Bekerja',
            type: 'heatmap',
            data: values,
            itemStyle: {
                borderColor: '#FFFFFF',
                borderWidth: 1.5,
            },
            // Label sel disembunyikan secara default dan baru muncul saat disorot (emphasis) agar matriks bersih.
            label: {
                show: false,
            },
            // Efek saat kursor mengarah ke sel: tampilkan persentase tebal di tengah sel.
            emphasis: {
                focus: 'none',
                itemStyle: {
                    borderColor: '#FFFFFF',
                    borderWidth: 1.5,
                    shadowBlur: 0,
                    shadowColor: 'transparent',
                },
                label: {
                    show: true,
                    formatter: ({ data }) => (data?.percentage > 0 ? `${formatNumber(data.percentage, 0)}%` : '-'),
                    fontSize: 12,
                    fontWeight: 800,
                },
            },
        }],
    };
});

// Menyusun data tabel matriks sebaran jenis tempat bekerja per program studi.
const heatmapTable = computed(() => {
    // Daftar kategori sektor sebagai kolom dinamis.
    const cats = categories.value;
    // Total responden per prodi.
    const prodiTotals = heatmapData.value.prodiTotals;

    // Definisi kolom: Prodi, total n, lalu satu kolom untuk setiap sektor tempat bekerja.
    const columns = [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'total', label: 'Responden (n)', align: 'right' },
        ...cats.map((cat, i) => ({
            key: `cat_${i}`,
            label: cat,
            align: 'right',
        })),
    ];

    // Menyusun baris per program studi berisi jumlah dan persentase di tiap sektor.
    const rows = prodis.value.map((prodi) => {
        const row = {
            prodi,
            total: formatNumber(prodiTotals[prodi] || 0, 0),
        };
        cats.forEach((cat, i) => {
            const backendItem = prodiSeries.value.find((item) => item.prodi === prodi)?.items?.find((item) => item.label === cat);
            const count = backendItem?.count ?? records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi && recordCategory(r) === cat).length;
            const total = Math.max(prodiTotals[prodi], 1);
            const pct = backendItem?.percentage ?? ((count / total) * 100).toFixed(1);
            row[`cat_${i}`] = `${formatNumber(count, 0)} (${pct}%)`;
        });
        return row;
    });

    return { columns, rows };
});

// -----------------------------------------------------------------------------
// 3. STACKED BAR: Komposisi Sektor per Program Studi (Lengkap dengan Label %)
// -----------------------------------------------------------------------------
// Konfigurasi ECharts grafik batang bertumpuk 100% horizontal untuk komposisi sektor kerja per program studi.
const stackedOption = computed(() => {
    // Daftar program studi untuk sumbu Y.
    const listProdis = prodis.value;
    // Daftar kategori sektor tempat kerja.
    const cats = categories.value;
    // Peta total responden tiap prodi (dari prodiSeries backend atau hitung manual dari records).
    const prodiTotals = Object.fromEntries(prodiSeries.value.length > 0
        ? prodiSeries.value.map((item) => [item.prodi, item.total])
        : listProdis.map((p) => [p, records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === p).length]));

    // Membentuk satu objek seri batang bertumpuk untuk setiap kategori sektor.
    const seriesList = cats.map((cat, index) => {
        // Mengambil warna kategori dari workplaceColorMap.
        const color = getWorkplaceColor(cat);
        // Menyusun data persentase untuk setiap prodi pada kategori ini.
        const catData = listProdis.map((prodi) => {
            // Mencari data agregat kategori ini pada prodi terkait dari backend.
            const backendItem = prodiSeries.value.find((item) => item.prodi === prodi)?.items?.find((item) => item.label === cat);
            // Mengambil jumlah alumni (fallback ke filter records jika backendItem tidak ada).
            const count = backendItem?.count ?? records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi && recordCategory(r) === cat).length;
            // Total responden prodi (minimal 1 untuk menghindari pembagian nol).
            const total = Math.max(prodiTotals[prodi], 1);
            // Persentase kategori pada prodi ini.
            const pct = backendItem?.percentage ?? Number(((count / total) * 100).toFixed(1));
            // Mengembalikan objek data segmen batang.
            return {
                value: pct,
                count,
                total,
                prodi,
                category: cat,
            };
        });

        // Mengecek apakah kategori ini aktif dipilih (atau belum ada filter aktif).
        const selected = !props.selectedLabel || props.selectedLabel === cat;

        // Mengembalikan konfigurasi seri batang bertumpuk untuk kategori ini.
        return {
            // Nama seri kategori.
            name: cat,
            // Tipe grafik batang.
            type: 'bar',
            // Mengelompokkan semua kategori ke satu tumpukan 'total' hingga 100%.
            stack: 'total',
            // Menjaga urutan tumpukan konsisten sesuai indeks kategori.
            stackOrder: index + 1,
            // Ketebalan maksimum batang bertumpuk (26px); ubah angka 26 ini untuk mengatur ketebalan batang.
            barMaxWidth: 26,
            // Label persentase di dalam segmen batang (hanya muncul jika lebar segmen >= 2%).
            label: {
                show: true,
                position: 'inside',
                formatter: (params) => params.value >= 2 ? `${formatNumber(params.value, 1)}%` : '',
                fontSize: 10,
                // Menggunakan teks gelap (#1E293B) di atas warna kuning emas BUMN/BUMD agar tetap kontras terbaca.
                color: cat === 'BUMN/BUMD' ? '#1E293B' : '#FFFFFF',
                fontWeight: 'bold',
            },
            // Gaya segmen batang: warna dari workplaceColorMap dengan batas garis putih 1px antar-segmen.
            itemStyle: {
                color,
                opacity: selected ? 1 : 0.22,
                borderColor: '#FFFFFF',
                borderWidth: 1,
            },
            // Array data segmen untuk seluruh prodi.
            data: catData,
        };
    });

    // Label sumbu Y menampilkan nama prodi diikuti jumlah responden `(n=...)`.
    const labels = listProdis.map((p) => `${p} (n=${prodiTotals[p]})`);

    // Mengembalikan objek konfigurasi lengkap ECharts stacked bar.
    return {
        // Mewarisi opsi dasar ECharts.
        ...baseOption(validResponses.value),
        // Palet tema mengikuti urutan kategori aktual agar warna tetap konsisten saat filter aktif.
        themePalette: cats.map((cat) => getWorkplaceColor(cat)),
        // Legenda bawaan ECharts dimatikan karena digantikan oleh legenda kustom `graphic` di kanan.
        legend: {
            show: false,
        },
        // Margin area plot; right: 244 memberi ruang cukup untuk legenda vertikal kustom di sisi kanan.
        grid: { left: 24, right: 244, top: 24, bottom: 32, containLabel: true },
        // Sumbu X (horizontal): skala 0% sampai 100% dengan garis bantu putus-putus.
        xAxis: {
            type: 'value',
            max: 100,
            axisLabel: { formatter: '{value}%' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y (vertikal): daftar program studi (inverse: true agar urutan pertama di paling atas).
        yAxis: {
            type: 'category',
            inverse: true,
            data: labels,
            axisLabel: { color: '#334155', fontSize: 11, width: 200, overflow: 'break' },
        },
        // Tooltip HTML menampilkan detail prodi, nama instansi, jumlah alumni, dan persentase saat segmen disorot.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ data }) => {
                if (!data) return '';
                return `<strong>${escapeHtml(data.prodi)}</strong><br>Instansi: <strong>${escapeHtml(data.category)}</strong><br>Jumlah: <strong>${data.count} alumni</strong> (dari total n=${data.total})<br>Proporsi: <strong>${data.value}%</strong>`;
            },
        },
        // Menempelkan legenda kategori vertikal kustom di sisi kanan grafik.
        graphic: workplaceStackLegend(cats),
        // Daftar seri batang bertumpuk per kategori sektor.
        series: seriesList,
    };
});

// Menyusun data tabel ringkasan komposisi sektor tempat bekerja per program studi.
const stackedTable = computed(() => ({
    // Definisi kolom tabel komposisi prodi.
    columns: [
        { key: 'prodi', label: 'Program Studi' },
        { key: 'total', label: 'Total Alumni (n)', align: 'right' },
        { key: 'summary', label: 'Rincian Sektor Terbanyak', align: 'left' },
    ],
    // Menggunakan prodiSeries backend jika tersedia; jika tidak, menghitung ringkasan dari records.
    rows: prodiSeries.value.length > 0
        ? prodiSeries.value.map((item) => {
            return {
                prodi: item.prodi,
                total: formatNumber(item.total, 0),
                summary: item.items.map((status) => `${status.label}: ${status.count} (${formatPercentage(status.percentage)})`).join('; '),
            };
        })
        : prodis.value.map((prodi) => {
        const rows = records.value.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi);
        const summary = categories.value
            .map((cat) => ({ cat, count: rows.filter((r) => recordCategory(r) === cat).length }))
            .filter((i) => i.count > 0)
            .map((i) => `${i.cat}: ${i.count}`)
            .join(' | ');

        return {
            prodi,
            total: formatNumber(rows.length, 0),
            summary: summary || '-',
        };
    }),
}));

// Menyusun konfigurasi daftar tab tampilan (views) untuk komponen AnalyticsTabbedContainer.
const views = computed(() => {
    // Mengambil sektor pertama yang memiliki responden sebagai sektor penyerap terbesar untuk narasi analisis.
    const topSector = series.value.find((s) => seriesMetric(s) > 0) || series.value[0];

    // Daftar tab utama: Proporsi Universitas dan Komposisi Bertumpuk per Prodi.
    const list = [
        {
            // Kunci unik tab pertama.
            key: 'proportion',
            // Tipe grafik batang horizontal.
            chartType: 'horizontal_bar',
            // Label tombol tab.
            tabLabel: 'Proporsi Universitas',
            // Judul grafik.
            title: 'Distribusi jenis tempat bekerja tingkat universitas',
            // Deskripsi grafik.
            description: 'Distribusi alumni bekerja berdasarkan klasifikasi badan usaha atau instansi tempat kerja (Instrumen F11).',
            // Konfigurasi ECharts dari barOption.
            option: barOption.value,
            // Data tabel ringkasan dari barTable.
            tableData: barTable.value,
            // Tinggi kanvas dinamis; ubah angka di baris ini untuk mengubah tinggi grafik Proporsi Universitas.
            height: Math.max(340, series.value.filter((s) => seriesMetric(s) > 0).length * 44 + 70),
            // Narasi kartu analisis "Kilas" untuk tab pertama.
            analysis: {
                title: 'Kilas Penyerapan Sektor Kerja Alumni',
                statusBadge: 'Klasifikasi Sektor F11',
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                lead: topSector?.label
                    ? `Sektor dengan penyerapan alumni terbesar adalah "${topSector.label}" dengan jumlah ${topSector.count} alumni (${formatPercentage(topSector.percentage)}).`
                    : 'Data jenis tempat bekerja tersaji lengkap.',
                detail: 'Karakteristik serapan kerja alumni UKDW terdistribusi aktif di berbagai sektor strategis: perusahaan swasta korporasi nasional/multinasional, instansi pemerintah (ASN/kementerian), badan usaha milik negara (BUMN/BUMD), serta organisasi non-profit/LSM dan kewirausahaan mandiri.',
            },
        },
        {
            // Kunci unik tab kedua.
            key: 'by_prodi_stacked',
            // Tipe grafik batang bertumpuk 100% horizontal.
            chartType: 'stacked_horizontal_100',
            // Label tombol tab.
            tabLabel: 'Komposisi Bertumpuk',
            // Judul grafik.
            title: 'Komposisi jenis tempat bekerja per program studi',
            // Deskripsi grafik.
            description: 'Perbandingan proporsi sektor tempat bekerja alumni pada masing-masing program studi dalam diagram batang bertumpuk 100% horizontal.',
            // Konfigurasi ECharts dari stackedOption.
            option: stackedOption.value,
            // Data tabel ringkasan dari stackedTable.
            tableData: stackedTable.value,
            // Tinggi kanvas dinamis sesuai jumlah prodi; ubah angka di baris ini untuk mengatur tinggi grafik stacked bar.
            height: Math.max(400, prodis.value.length * 36 + 120),
            // Narasi kartu analisis "Kilas" untuk tab komposisi per prodi.
            analysis: {
                title: 'Kilas Pola Sektor Antarjurusan',
                statusBadge: 'Sebaran Program Studi',
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                lead: `Komposisi sektor kerja bervariasi sesuai profil lulusan di ${prodis.value.length} program studi yang berpartisipasi.`,
                // Menghitung total jumlah alumni sektor utama untuk narasi Kilas Pola Sektor Antarjurusan.
                detail: (() => {
                    const totalSwasta = records.value.filter((r) => String(r.category || r.answer || '').includes('swasta')).length;
                    const totalWiraswasta = records.value.filter((r) => String(r.category || r.answer || '').toLowerCase().includes('wiraswasta')).length;
                    const totalBumn = records.value.filter((r) => String(r.category || r.answer || '').includes('BUMN')).length;
                    return `Sebagian besar alumni terkonsentrasi pada perusahaan swasta (${totalSwasta} alumni), wiraswasta (${totalWiraswasta} alumni), dan BUMN/BUMD (${totalBumn} alumni), sementara sektor publik dan organisasi nirlaba menyerap sebagian kecil lulusan. Klik segmen batang untuk melihat rincian alumni per program studi.`;
                })(),
            },
        },
    ];

    // Jika terdapat alumni dengan klasifikasi tempat kerja Lainnya yang terisi valid, tambahkan tab Awan Kata.
    if (lainnyaRecords.value.length > 0) {
        list.push({
            // Kunci unik tab awan kata.
            key: 'lainnya_detail',
            // Tipe tampilan awan kata.
            chartType: 'word_cloud',
            // Label tab menyertakan jumlah responden Lainnya.
            tabLabel: `Awan Kata Lainnya (${lainnyaRecords.value.length})`,
            // Judul tampilan tab awan kata.
            title: 'Awan Kata Jenis Tempat Kerja Lainnya',
            // Deskripsi sumber data awan kata.
            description: 'Kata kunci dari klasifikasi perusahaan atau instansi di luar pilihan baku F11.',
            // Judul di dalam komponen awan kata.
            wordCloudTitle: 'Awan Kata Jenis Tempat Kerja Lainnya',
            // Subjudul di dalam komponen awan kata.
            wordCloudSubtitle: 'Visualisasi hanya dari isian tambahan alumni atau metadata master perusahaan.',
            // Data record dengan field answer untuk komponen awan kata.
            wordCloudRecords: lainnyaWordCloudRecords.value,
            // Fallback option grafik.
            option: barOption.value,
            // Data tabel rincian alumni tempat kerja Lainnya.
            tableData: lainnyaTable.value,
            // Tinggi area awan kata (380px); ubah angka ini untuk mengubah tinggi area awan kata.
            height: 380,
            // Narasi analisis untuk tab awan kata.
            analysis: {
                title: 'Kilas Isian Bebas F11',
                statusBadge: 'Awan Kata',
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                lead: `${lainnyaRecords.value.length} alumni memiliki klasifikasi tempat kerja di luar opsi baku F11.`,
                detail: 'Awan kata membantu membaca variasi klasifikasi tersebut tanpa menjadikannya kategori pembanding pada grafik utama.',
            },
        });
    }

    // Mengembalikan daftar tab tampilan lengkap.
    return list;
});
</script>

<template>
    <!-- Kontainer tab terpadu (AnalyticsTabbedContainer): merender header & switcher tab, kartu ringkasan Kilas Indikator, area grafik ECharts/Awan Kata, dan tab Tabel Data -->
    <!-- Event @select meneruskan klik batang/segmen grafik ke komponen induk untuk cross-filtering -->
    <!-- Event @reset meneruskan permintaan hapus filter ke komponen induk -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 12"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    />
</template>
