<script setup>
/**
 * Komponen Indikator GU17: Alasan Mengambil Pekerjaan Tidak Sesuai Pendidikan (F16).
 *
 * Jenis visualisasi & tab yang tersedia:
 * 1. Tab "Distribusi Alasan": Grafik batang horizontal proporsi opsi alasan kuesioner F16.
 * 2. Tab "Awan Kata Lainnya" (kondisional): Visualisasi Word Cloud dari isian teks bebas opsi "Lainnya" beserta tabel rinciannya.
 *
 * Inti perhitungan:
 * - Tabulasi frekuensi dan persentase pilihan ganda responden pada instrumen F16.
 * - Penyaringan isian teks bebas ("detail" atau pola "Lainnya: ...") untuk menghasilkan dataset Word Cloud.
 */
// Mengimpor helper computed dari Vue untuk membuat data reaktif yang otomatis berubah saat props berubah.
import { computed } from 'vue';
// Mengimpor komponen wadah tab (Grafik, Tabel, Analisis, Awan Kata) yang membungkus tampilan indikator ini.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor fungsi-fungsi utilitas grafik ECharts dan pemformatan angka/teks dari analyticsChartOptions.
import {
    baseOption,
    escapeHtml,
    formatNumber,
    formatPercentage,
    recordCategory,
    seriesLabel,
    seriesMetric,
} from '../analyticsChartOptions';

// Mendefinisikan props (input data dari komponen induk) untuk indikator alasan ketidaksesuaian pekerjaan (F16).
const props = defineProps({
    // Objek utama data grafik dari backend (berisi series, records, dan summary hasil kuesioner F16).
    chart: { type: Object, default: () => ({}) },
    // Label alasan yang sedang dipilih user untuk fitur cross-filtering (menyorot 1 batang dan meredupkan yang lain).
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap (disiapkan untuk konsistensi kontrak antar-komponen kategori).
    heatmapMode: { type: String, default: 'count' },
    // Status loading boolean dari induk; jika true maka kontainer menampilkan animasi memuat data.
    loading: { type: Boolean, default: false },
});

// Mendefinisikan event emit agar klik batang grafik ('select') atau tombol reset ('reset') bisa diteruskan ke komponen induk.
const emit = defineEmits(['select', 'reset']);

// Mengambil array ringkasan per opsi alasan F16 dari props.chart.series (fallback array kosong jika belum ada).
const series = computed(() => props.chart?.series || []);
// Mengambil array daftar baris data alumni dari props.chart.records untuk tabel detail dan word cloud "Lainnya".
const records = computed(() => props.chart?.records || []);
// Mengambil jumlah responden valid dari summary.answered_count atau panjang records sebagai catatan N di footer grafik.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);

// -----------------------------------------------------------------------------
// 1. HORIZONTAL BAR: Opsi F16 yang memiliki respons (Gambar 4.16 PDF Laporan Resmi)
// -----------------------------------------------------------------------------
// Konfigurasi lengkap opsi ECharts untuk grafik batang horizontal distribusi alasan ketidaksesuaian (F16).
const barOption = computed(() => {
    // Menyalin series.value, memetakan ke format objek ECharts, lalu .reverse() agar alasan terbanyak tampil di paling atas sumbu Y.
    const rows = [...series.value].map((item) => {
        // Mengambil teks label alasan F16 menggunakan helper seriesLabel.
        const label = seriesLabel(item);
        // Mengambil jumlah pemilih alasan tersebut menggunakan helper seriesMetric.
        const count = seriesMetric(item);
        // Mengecek apakah batang ini sedang aktif/terpilih (true jika belum ada filter atau labelnya cocok).
        const selected = !props.selectedLabel || props.selectedLabel === label;
        // Mengembalikan objek data per batang beserta gaya warna dan radius sudutnya.
        return {
            // Nama kategori alasan yang akan terbaca di tooltip dan event klik.
            name: label,
            // Nilai numerik panjang batang horizontal (jumlah alumni pemilih alasan ini).
            value: count,
            // Persentase pemilih dari data backend untuk ditampilkan di tooltip dan label kanan batang.
            percentage: item.percentage || 0,
            // Gaya visual batang individual; ganti warna atau kelengkungan sudut batang di blok ini.
            itemStyle: {
                // Warna batang utama menggunakan hijau institusi UKDW (#0D542B); ganti hex ini jika ingin mengubah warna batang.
                color: '#1E6B37',
                // Transparansi batang: 1 (penuh) jika dipilih/netral, 0.22 (redup) jika user memilih alasan lain.
                opacity: selected ? 1 : 0.22,
                // Kelengkungan sudut kanan atas dan kanan bawah batang (4px) agar tampilan batang horizontal lebih halus.
                borderRadius: [0, 4, 4, 0],
            },
        };
    }).reverse();

    // Mengembalikan objek konfigurasi ECharts final untuk grafik batang horizontal.
    return {
        // Mewarisi konfigurasi dasar ECharts (font, warna, animasi, dan label total N responden).
        ...baseOption(validResponses.value),
        // Mengatur jarak ruang kanvas grafik agar teks alasan panjang di kiri dan angka di kanan tidak terpotong.
        grid: {
            // Jarak tepi kiri kanvas grafik (20px).
            left: 20,
            // Jarak tepi kanan kanvas (64px) agar label angka + persentase di ujung kanan batang tetap muat.
            right: 64,
            // Jarak tepi atas kanvas (24px).
            top: 24,
            // Jarak tepi bawah kanvas (30px).
            bottom: 44,
            // Memastikan label sumbu Y dan X ikut dihitung dalam area grid sehingga tidak terpotong keluar kanvas.
            containLabel: true,
        },
        // Konfigurasi sumbu X (horizontal) untuk skala nilai jumlah alumni.
        xAxis: {
            // Tipe sumbu nilai numerik karena panjang batang diukur ke kanan.
            type: 'value',
            // Judul sumbu X yang tampil di ujung sumbu horizontal.
            name: 'Jumlah Alumni',
            // Judul sumbu di tengah bawah, sama seperti grafik lain dan tidak terpotong di tepi kanan.
            nameLocation: 'middle',
            nameGap: 28,
            // Garis bantu vertikal putus-putus berwarna abu-abu lembut (#E2E8F0) agar pembacaan nilai lebih mudah.
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Konfigurasi sumbu Y (vertikal) untuk daftar teks alasan kuesioner F16.
        yAxis: {
            // Tipe sumbu kategori berisi daftar teks alasan.
            type: 'category',
            // Sumber data label sumbu Y diambil dari properti name pada array rows yang sudah dibalik urutannya.
            data: rows.map((r) => r.name),
            // Pengaturan tampilan teks label di sebelah kiri batang; ubah width/fontSize di sini jika teks alasan terpotong.
            axisLabel: {
                // Lebar maksimal teks label (340px) agar kalimat opsi F16 yang panjang tetap terbaca jelas.
                width: 340,
                // Membungkus teks ke baris baru secara otomatis jika melebihi lebar 340px.
                overflow: 'break',
                // Ukuran huruf label alasan (11px).
                fontSize: 11,
                // Tinggi baris antar-baris teks yang terbungkus (14px).
                lineHeight: 14,
                // Warna teks label alasan menggunakan slate gelap (#334155).
                color: '#334155',
            },
        },
        // Konfigurasi tooltip (kotak info saat kursor diarahkan ke batang grafik).
        tooltip: {
            // Mewarisi gaya tooltip standar dari baseOption (latar putih, bayangan halus).
            ...baseOption().tooltip,
            // Pemicu tooltip per sumbu ('axis') agar menyorot seluruh baris batang saat kursor berada di area sumbu tersebut.
            trigger: 'axis',
            // Efek bayangan latar belakang baris saat di-hover.
            axisPointer: { type: 'shadow' },
            // Fungsi pemformat isi HTML tooltip dengan escapeHtml untuk mencegah XSS.
            formatter: (params) => {
                // Mengambil item data sesuai indeks baris yang sedang di-hover kursor.
                const item = rows[params[0]?.dataIndex];
                // Jika tidak ada data valid, jangan tampilkan tooltip.
                if (!item) return '';
                // Merangkai HTML tooltip berisi nama alasan, jumlah alumni, dan persentasenya.
                return `<strong>${escapeHtml(item.name)}</strong><br>Jumlah: <strong>${formatNumber(item.value, 0)} alumni</strong><br>Proporsi: <strong>${formatPercentage(item.percentage)}</strong>`;
            },
        },
        // Daftar seri grafik; hanya 1 seri batang horizontal.
        series: [{
            // Nama seri yang muncul sebagai referensi internal ECharts.
            name: 'Jumlah Alumni',
            // Tipe grafik batang ('bar'); karena yAxis bertipe 'category', ECharts otomatis menggambarnya horizontal.
            type: 'bar',
            // Ketebalan maksimal batang (22px); ubah angka ini jika ingin batang lebih tebal atau lebih ramping.
            barMaxWidth: 22,
            // Sumber data batang dari array rows di atas.
            data: rows,
            // Pengaturan label angka yang menempel di ujung kanan setiap batang.
            label: {
                // Menampilkan label angka secara permanen di grafik.
                show: true,
                // Posisi label di sebelah kanan ujung batang.
                position: 'right',
                // Format teks label: tampilkan "jumlah (persentase%)" jika > 0, atau "0" jika kosong.
                formatter: ({ data }) => data.value > 0 ? `${formatPercentage(data.percentage)} (${formatNumber(data.value, 0)})` : '0',
                // Ukuran huruf label angka (10px).
                fontSize: 10,
                // Warna teks label angka menggunakan slate sedang (#475569).
                color: '#475569',
            },
        }],
    };
});

// Data tabel ringkasan distribusi alasan ketidaksesuaian (F16) yang tampil pada tab/panel tabel.
const barTable = computed(() => ({
    // Definisi kolom tabel: nama alasan, jumlah responden (rata kanan), dan persentase (rata kanan).
    columns: [
        { key: 'name', label: 'Alasan Mengambil Pekerjaan (Instrumen F16)' },
        { key: 'count', label: 'Jumlah Responden (n)', align: 'right' },
        { key: 'percentage', label: 'Persentase', align: 'right' },
    ],
    // Memetakan setiap item dari props.chart.series menjadi baris tabel yang sudah diformat rapi.
    rows: series.value.map((item) => ({
        name: seriesLabel(item),
        count: formatNumber(seriesMetric(item), 0),
        percentage: formatPercentage(item.percentage || 0),
    })),
}));

// Menyaring daftar catatan alumni yang mengisi teks alasan khusus pada opsi "Lainnya" untuk fitur Awan Kata (Word Cloud).
const lainnyaRecords = computed(() => {
    // Menyaring array records dari backend berdasarkan keberadaan detail teks tambahan.
    return records.value.filter((record) => {
        // Mengambil isi kolom detail dan membersihkan spasi di awal/akhir.
        const detail = String(record.detail || '').trim();
        // Mengambil isi kolom answer dan membersihkan spasi di awal/akhir.
        const answer = String(record.answer || '').trim();
        // Valid jika detail tidak kosong dan bukan sekadar kata generik "lainnya" atau "other".
        const detailIsReal = detail !== '' && !['lainnya', 'other'].includes(detail.toLowerCase());
        // Valid jika kolom answer berpola "Lainnya: <isian teks>" atau "Other: <isian teks>".
        const answerHasDetail = /^(?:lainnya|other)\s*:\s*.+$/i.test(answer);

        // Mengembalikan true jika salah satu kondisi isian teks bebas terpenuhi.
        return detailIsReal || answerHasDetail;
    });
});

// Data tabel rincian alumni yang mengisi alasan tambahan pada opsi "Lainnya".
const lainnyaTable = computed(() => ({
    // Definisi kolom tabel rincian isian bebas: NIM, Nama, Prodi, dan Isian Alasan.
    columns: [
        { key: 'nim', label: 'NIM' },
        { key: 'nama', label: 'Nama Alumni' },
        { key: 'nama_prodi', label: 'Program Studi' },
        { key: 'answer', label: 'Isian Alasan' },
    ],
    // Memetakan tiap record lainnyaRecords menjadi baris tabel dengan fallback '-'.
    rows: lainnyaRecords.value.map((r) => ({
        nim: r.nim || '-',
        nama: r.nama || '-',
        nama_prodi: r.nama_prodi || '-',
        answer: r.detail || r.answer || 'Lainnya',
    })),
}));

// Menyusun daftar tab (views) untuk AnalyticsTabbedContainer: tab utama Distribusi Alasan dan tab kondisional Awan Kata Lainnya.
const views = computed(() => {
    // Tab pertama (selalu ada): grafik batang horizontal dan tabel distribusi alasan F16.
    const list = [
        {
            // Kunci unik tab pertama.
            key: 'reasons_distribution',
            // Tipe visualisasi yang dibaca kontainer.
            chartType: 'horizontal_bar',
            // Judul tombol tab.
            tabLabel: 'Distribusi Alasan',
            // Judul utama kartu grafik.
            title: 'Alasan mengambil pekerjaan yang tidak sesuai pendidikan',
            // Subjudul deskripsi singkat di bawah judul kartu.
            description: 'Respon alumni terhadap alasan mengambil pekerjaan yang tidak sesuai pendidikan.',
            // Opsi ECharts yang sudah dibangun di computed barOption.
            option: barOption.value,
            // Data tabel pendamping yang sudah dibangun di computed barTable.
            tableData: barTable.value,
            // Tinggi kanvas grafik dinamis (minimal 560px atau bertambah 38px per baris opsi); ubah rumus ini jika grafik terasa terlalu sempit/tinggi.
            height: Math.max(560, series.value.length * 44 + 90),
            // Konfigurasi kartu narasi "Kilas Analisis" yang otomatis menghitung alasan terbanyak dan alasan urutan kedua.
            analysis: {
                // Judul kartu narasi analisis.
                title: 'Kilas Analisis Alasan Ketidaksesuaian',
                // Teks lencana status di kanan atas kartu narasi.
                statusBadge: 'Alasan Ketidaksesuaian',
                // Kelas warna Tailwind untuk lencana status (hijau lembut UKDW).
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                // Fungsi IIFE untuk menyusun kalimat utama narasi berdasarkan data terbanyak dan seri (tie) dari series.value.
                lead: (() => {
                    // Menyaring opsi dengan jumlah > 0 lalu mengurutkan dari jumlah terbanyak ke terkecil.
                    const sorted = [...series.value].filter((s) => (s.count || 0) > 0).sort((a, b) => (b.count || 0) - (a.count || 0));
                    // Mengambil alasan peringkat pertama.
                    const top = sorted[0];
                    // Fallback kalimat jika belum ada data.
                    if (!top) return 'Data alasan ketidaksesuaian tersaji lengkap.';
                    // Mengambil sisa daftar selain peringkat pertama untuk mencari peringkat kedua.
                    const nextList = sorted.slice(1);
                    // Jumlah pilihan pada peringkat kedua.
                    const nextCount = nextList[0]?.count;
                    // Mencari semua alasan yang memiliki jumlah sama dengan peringkat kedua (antisipasi nilai seri).
                    const nextTies = nextCount !== undefined ? nextList.filter((s) => s.count === nextCount) : [];
                    // Menyusun teks lanjutan peringkat kedua jika ada.
                    const nextText = nextTies.length > 0
                        ? `, disusul oleh ${nextTies.map((s) => `"${s.label}"`).join(' dan ')} masing-masing ${nextCount} pilihan (${formatPercentage(nextTies[0].percentage)})`
                        : '';
                    // Mengembalikan kalimat ringkasan utama yang tampil di kartu Kilas Analisis.
                    return `Alasan terbanyak yang disampaikan alumni adalah "${top.label}" dengan ${top.count} pilihan (${formatPercentage(top.percentage)})${nextText}.`;
                })(),
                // Penjelasan metodologi instrumen F16 (pilihan ganda).
                detail: 'Instrumen F16 bersifat pilihan ganda (multiple choice) di mana responden dapat memilih lebih dari satu alasan yang mendasari keputusan bekerja di luar bidang pendidikan.',
            },
        },
    ];

    // Jika ada alumni yang mengisi teks bebas pada opsi "Lainnya", tambahkan tab kedua berupa Awan Kata (Word Cloud).
    if (lainnyaRecords.value.length > 0) {
        list.push({
            // Kunci unik tab kedua.
            key: 'lainnya_detail',
            // Tipe visualisasi word_cloud yang dirender khusus oleh AnalyticsTabbedContainer.
            chartType: 'word_cloud',
            // Judul tab beserta jumlah alumni yang mengisi isian bebas.
            tabLabel: `Awan Kata Lainnya (${lainnyaRecords.value.length})`,
            // Judul utama kartu tab kedua.
            title: 'Awan Kata (Word Cloud) Alasan Ketidaksesuaian Lainnya',
            // Deskripsi singkat tab kedua.
            description: 'Visualisasi frekuensi kata kunci dari pertimbangan personal dan alasan alternatif yang disampaikan alumni pada instrumen F16.',
            // Judul khusus komponen Word Cloud di dalam kontainer.
            wordCloudTitle: 'Awan Kata (Word Cloud) Alasan Mengambil Pekerjaan Lainnya',
            // Subjudul khusus komponen Word Cloud.
            wordCloudSubtitle: 'Visualisasi kata kunci dari motivasi kerja alumni di luar opsi baku instrumen F16.',
            // Sumber data record isian bebas untuk diolah menjadi kata kunci.
            wordCloudRecords: lainnyaRecords.value,
            // Opsi fallback ECharts jika diperlukan kontainer.
            option: barOption.value,
            // Tabel rincian alumni pengisi opsi Lainnya.
            tableData: lainnyaTable.value,
            // Tinggi area visualisasi Word Cloud (380px).
            height: 380,
            // Narasi analisis khusus untuk tab isian bebas F16.
            analysis: {
                title: 'Kilas Isian Bebas F16',
                statusBadge: 'Word Cloud',
                badgeClass: 'bg-amber-50 text-amber-800 border border-amber-200',
                lead: `Terdapat ${lainnyaRecords.value.length} alumni yang mencantumkan penjelasan alasan khusus di luar opsi baku yang diolah dalam bentuk awan kata.`,
                detail: 'Membantu universitas memahami motivasi unik karir alumni dalam dinamika pasar tenaga kerja modern seperti peluang bisnis, fleksibilitas kerja, dan pengembangan minat baru.',
            },
        });
    }

    // Mengembalikan daftar tab final ke AnalyticsTabbedContainer.
    return list;
});
</script>

<template>
    <!-- Kontainer tab terpadu (GU17): merender header & switcher tab, Kilas Indikator, area grafik ECharts / Word Cloud, dan panel/tabel Data serta meneruskan event klik (@select) dan reset (@reset) -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 17"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    />
</template>
