<script setup>
/**
 * Komponen Indikator GU11 (Indikator 11): Keaktifan Mencari Pekerjaan (Instrumen F10).
 *
 * Jenis visualisasi:
 * - Grafik batang horizontal (Keaktifan 4 Minggu Terakhir).
 * - Awan kata / word cloud (Awan Kata Lainnya, muncul kondisional bila ada isian teks bebas).
 *
 * Tab yang tersedia di AnalyticsTabbedContainer:
 * 1. Keaktifan 4 Minggu Terakhir
 * 2. Awan Kata Lainnya (opsional jika lainnyaRecords.length > 0)
 *
 * Inti perhitungan:
 * Menyaring opsi jawaban F10 yang memiliki respons > 0 dan mengurutkannya menurun
 * berdasarkan jumlah pemilih, serta mengekstrak record kategori 'Lainnya'/'Other'
 * yang memiliki teks penjelasan bebas untuk analisis awan kata dan tabel rincian.
 */
// Mengimpor fungsi computed dari Vue untuk membuat nilai reaktif yang otomatis dihitung ulang saat data berubah.
import { computed } from 'vue';
// Mengimpor komponen kontainer tab standar agar grafik, tabel, dan ringkasan analisis tampil seragam.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor kumpulan helper grafik dan pemformatan angka/teks dari modul bersama analyticsChartOptions.
import {
    // Mengimpor fungsi konfigurasi dasar ECharts (background, font, tooltip default, animasi).
    baseOption,
    // Mengimpor fungsi pengaman HTML agar karakter khusus di nama/label tidak merusak tooltip.
    escapeHtml,
    // Mengimpor fungsi pemformat angka ribuan dengan pemisah lokal Indonesia.
    formatNumber,
    // Mengimpor fungsi pemformat persentase dengan tanda persen yang konsisten.
    formatPercentage,
    // Mengimpor helper untuk mengambil teks label kategori dari objek item seri.
    seriesLabel,
    // Mengimpor helper untuk mengambil angka jumlah responden dari objek item seri.
    seriesMetric,
} from '../analyticsChartOptions';

// Kontrak properti data indikator, filter aktif, dan status pemuatan data dari komponen induk.
const props = defineProps({
    // Data utama grafik F10 dari backend (berisi series, records, dan summary).
    chart: { type: Object, default: () => ({}) },
    // Label kategori yang sedang diklik/dipilih pengguna untuk menyorot batang tertentu.
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap jika dibutuhkan oleh kontainer induk (default 'count').
    heatmapMode: { type: String, default: 'count' },
    // Penanda status loading untuk menampilkan kerangka muat saat data sedang diambil.
    loading: { type: Boolean, default: false },
});

// Event seleksi data diteruskan ke panel induk untuk cross-filtering (klik batang atau tombol reset filter).
const emit = defineEmits(['select', 'reset']);

// Mengambil array ringkasan per opsi jawaban F10 dari props.chart.series (fallback ke array kosong jika belum ada).
const series = computed(() => props.chart?.series || []);
// Mengambil daftar catatan responden individu dari props.chart.records untuk tabel detail dan awan kata.
const records = computed(() => props.chart?.records || []);
// Mengambil jumlah total responden valid dari summary backend, atau menghitung panjang records jika summary kosong.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);

// Hanya menampilkan kategori opsi F10 yang memiliki respons (> 0) dan mengurutkannya dari jumlah pemilih terbanyak ke paling sedikit.
const filledSeries = computed(() => [...series.value].filter((item) => seriesMetric(item) > 0).sort((a, b) => seriesMetric(b) - seriesMetric(a)));

// -----------------------------------------------------------------------------
// HORIZONTAL BAR: Distribusi Keaktifan Mencari Kerja (F10)
// -----------------------------------------------------------------------------
// Konfigurasi opsi ECharts untuk grafik batang horizontal distribusi jawaban instrumen F10.
const barOption = computed(() => {
    // Memetakan setiap opsi F10 yang terisi menjadi objek titik data batang ECharts.
    const rows = filledSeries.value.map((item, idx) => {
        // Mengambil teks label opsi jawaban dari item seri.
        const label = seriesLabel(item);
        // Mengambil jumlah alumni yang memilih opsi tersebut.
        const count = seriesMetric(item);
        // Mengecek apakah opsi ini aktif dipilih (atau belum ada filter sama sekali).
        const selected = !props.selectedLabel || props.selectedLabel === label;
        // Menggunakan label bersih tanpa prefix nomor duplikat.
        return {
            // Menampilkan teks kategori opsi F10 yang sudah terurut dari terbanyak.
            name: label,
            // Menyimpan label asli tanpa nomor untuk keperluan pencocokan jika dibutuhkan.
            rawLabel: label,
            // Nilai numerik panjang batang (jumlah alumni).
            value: count,
            // Nilai persentase responden untuk ditampilkan pada label kanan dan tooltip.
            percentage: item.percentage || 0,
            // Pengaturan gaya visual batang individual.
            itemStyle: {
                // Warna batang: Hijau institusi UKDW. Jika ingin mengganti warna batang, ubah kode hex di baris ini.
                color: '#1E6B37',
                // Tingkat transparansi: penuh (1) jika aktif/terpilih, redup (0.22) jika opsi lain sedang dipilih.
                opacity: selected ? 1 : 0.22,
                // Membulatkan sudut kanan atas dan kanan bawah batang sebesar 4px agar tampak modern.
                borderRadius: [0, 4, 4, 0],
            },
        };
    });

    // Menghitung tinggi kanvas grafik secara dinamis agar label panjang antar-opsi tidak saling bertumpuk.
    // Jika ingin mengubah ukuran tinggi grafik, sesuaikan tinggi minimum (380) atau pengali per baris (56) di baris ini.
    const chartHeight = Math.max(380, rows.length * 56 + 80);

    // Mengembalikan objek konfigurasi lengkap ECharts.
    return {
        // Mewarisi konfigurasi dasar grafik (font, animasi, tooltip dasar) sambil menyertakan total responden.
        ...baseOption(validResponses.value),
        // Pengaturan margin area plot grafik di dalam kanvas; ubah left/right/top/bottom jika label terpotong.
        grid: {
            // Jarak tepi kiri area plot ke tepi kanvas (containLabel: true membuat label sumbu Y ikut dihitung).
            left: 20,
            // Jarak tepi kanan agar label angka dan persentase di ujung batang tidak terpotong.
            right: 90,
            // Jarak tepi atas area plot.
            top: 24,
            // Jarak tepi bawah area plot.
            bottom: 44,
            // Memastikan label sumbu X dan Y otomatis masuk di dalam area margin grid.
            containLabel: true,
        },
        // Pengaturan sumbu X (horizontal): menampilkan skala nilai jumlah alumni.
        xAxis: {
            // Tipe sumbu numerik kontinu.
            type: 'value',
            // Judul sumbu X; ubah teks ini jika ingin mengganti keterangan sumbu horizontal.
            name: 'Jumlah Alumni',
            // Judul sumbu di tengah bawah, sama seperti grafik lain dan tidak terpotong di tepi kanan.
            nameLocation: 'middle',
            nameGap: 28,
            // Garis bantu vertikal putus-putus abu-abu lembut agar pembacaan nilai lebih mudah.
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Pengaturan sumbu Y (vertikal): menampilkan teks opsi jawaban F10.
        yAxis: {
            // Tipe sumbu kategori teks.
            type: 'category',
            // Membalik urutan agar opsi nomor 1 berada di paling atas grafik.
            inverse: true,
            // Daftar label kategori diambil dari properti name tiap baris data.
            data: rows.map((r) => r.name),
            // Pengaturan tampilan teks label sumbu Y.
            axisLabel: {
                // Lebar maksimum area teks opsi sebelum dibungkus ke baris baru; perbesar jika ingin teks lebih melebar.
                width: 360,
                // Membungkus teks panjang ke baris berikutnya agar tidak terpotong elipsis.
                overflow: 'break',
                // Ukuran font label opsi dalam piksel.
                fontSize: 11,
                // Jarak antarbaris saat teks opsi terbungkus menjadi beberapa baris.
                lineHeight: 15,
                // Warna teks label opsi: Slate gelap. Ubah kode hex di baris ini untuk mengganti warna teks sumbu Y.
                color: '#1E293B',
                // Ketebalan huruf label opsi (semi-bold).
                fontWeight: 600,
            },
        },
        // Pengaturan tooltip melayang saat kursor diarahkan ke salah satu batang.
        tooltip: {
            // Mewarisi gaya dasar tooltip (background, border, shadow) dari analyticsChartOptions.
            ...baseOption().tooltip,
            // Memicu tooltip berdasarkan sumbu/baris yang disentuh kursor.
            trigger: 'axis',
            // Menampilkan bayangan sorotan di sepanjang baris batang yang sedang diarahkan kursor.
            axisPointer: { type: 'shadow' },
            // Fungsi pembentuk konten HTML tooltip; ubah template string di sini untuk mengganti isi tooltip.
            formatter: (params) => {
                // Mengambil objek baris data sesuai indeks batang yang disorot.
                const item = rows[params[0]?.dataIndex];
                // Jika data tidak ditemukan, kembalikan string kosong agar tooltip tidak error.
                if (!item) return '';
                // Mengembalikan HTML aman berisi nama opsi, jumlah alumni, dan persentase proporsi.
                return `<strong>${escapeHtml(item.name)}</strong><br>Jumlah: <strong>${formatNumber(item.value, 0)} alumni</strong><br>Proporsi: <strong>${formatPercentage(item.percentage)}</strong>`;
            },
        },
        // Daftar seri grafik yang digambar ECharts (hanya satu seri batang horizontal).
        series: [{
            // Nama seri untuk identifikasi internal ECharts.
            name: 'Jumlah Alumni',
            // Jenis visualisasi batang.
            type: 'bar',
            // Ketebalan maksimum batang dalam piksel; ubah angka 26 ini jika ingin batang lebih tebal atau tipis.
            barMaxWidth: 26,
            // Memasukkan array data baris yang sudah dipetakan di atas.
            data: rows,
            // Pengaturan label angka yang tampil permanen di ujung kanan setiap batang.
            label: {
                // Menampilkan label angka pada batang.
                show: true,
                // Menempatkan label di sebelah kanan ujung batang.
                position: 'right',
                // Format isi label: jumlah alumni diikuti persentase dalam tanda kurung.
                formatter: ({ data }) => `${formatPercentage(data.percentage)} (${formatNumber(data.value, 0)})`,
                // Ukuran font label angka.
                fontSize: 11,
                // Ketebalan font label angka.
                fontWeight: 600,
                // Warna teks label angka di kanan batang; ubah kode hex ini untuk mengganti warna label.
                color: '#334155',
            },
        }],
        // Properti internal tambahan untuk memberi tahu pembungkus grafik berapa tinggi kanvas yang dibutuhkan.
        _dynamicHeight: chartHeight,
    };
});

// Menyusun definisi kolom dan baris tabel ringkasan distribusi jawaban instrumen F10.
const barTable = computed(() => ({
    // Daftar header kolom tabel ringkasan.
    columns: [
        // Kolom nomor kode opsi kuesioner rata tengah.
        { key: 'no', label: 'No.', align: 'center' },
        // Kolom teks opsi jawaban F10.
        { key: 'status', label: 'Opsi Jawaban (Instrumen F10)' },
        // Kolom jumlah alumni rata kanan.
        { key: 'count', label: 'Jumlah Alumni (n)', align: 'right' },
        // Kolom persentase rata kanan.
        { key: 'percentage', label: 'Persentase', align: 'right' },
    ],
    // Memetakan setiap opsi terisi menjadi baris tabel yang siap dirender dan diekspor.
    rows: filledSeries.value.map((item, idx) => ({
        // Nomor opsi dari backend atau urutan indeks + 1.
        no: item.kode_opsi || (idx + 1),
        // Label teks opsi jawaban.
        status: seriesLabel(item),
        // Jumlah responden diformat ribuan tanpa desimal.
        count: formatNumber(seriesMetric(item), 0),
        // Persentase diformat dengan simbol %.
        percentage: formatPercentage(item.percentage || 0),
    })),
}));

// Menyaring catatan responden yang memilih opsi 'Lainnya'/'Other' dan mengisi teks penjelasan bebas yang tidak kosong.
// Dipisahkan agar pola kata bebas dapat dibaca di tab Awan Kata tanpa mencampuri pilihan baku F10.
const lainnyaRecords = computed(() => records.value.filter((record) => {
    // Menormalisasi kategori jawaban menjadi huruf kecil tanpa spasi tepi.
    const category = String(record.category || '').trim().toLowerCase();
    // Mengambil isi teks detail penjelasan bebas dari responden.
    const detail = String(record.detail || '').trim();

    // Mengembalikan true hanya jika kategori adalah 'lainnya'/'other' dan teks detailnya terisi.
    return (category === 'lainnya' || category === 'other') && detail !== '';
}));

// Menyusun kolom dan baris tabel daftar isian bebas alumni yang memilih opsi Lainnya.
const lainnyaTable = computed(() => ({
    // Definisi kolom tabel rincian isian bebas.
    columns: [
        // Kolom Nomor Induk Mahasiswa.
        { key: 'nim', label: 'NIM' },
        // Kolom nama lengkap alumni.
        { key: 'nama', label: 'Nama Alumni' },
        // Kolom nama program studi asal.
        { key: 'nama_prodi', label: 'Program Studi' },
        // Kolom teks isian bebas aktivitas lainnya.
        { key: 'answer', label: 'Isian Aktivitas Lainnya' },
    ],
    // Memetakan setiap record Lainnya menjadi baris tabel dengan fallback '-' jika ada field kosong.
    rows: lainnyaRecords.value.map((record) => ({
        // NIM alumni.
        nim: record.nim || '-',
        // Nama alumni.
        nama: record.nama || '-',
        // Nama program studi.
        nama_prodi: record.nama_prodi || '-',
        // Teks penjelasan bebas dari field detail.
        answer: record.detail,
    })),
}));

// Menyusun daftar tab tampilan (views) untuk komponen AnalyticsTabbedContainer.
const views = computed(() => {
    // Tab pertama (utama): grafik batang horizontal keaktifan 4 minggu terakhir.
    const list = [
        {
            // Kunci unik tab pertama.
            key: 'activity_bar',
            // Tipe visualisasi yang dirender oleh kontainer.
            chartType: 'horizontal_bar',
            // Teks judul tombol tab.
            tabLabel: 'Keaktifan 4 Minggu Terakhir',
            // Judul utama di atas grafik.
            title: 'Keaktifan mencari pekerjaan dalam 4 minggu terakhir',
            // Subjudul/deskripsi sumber pertanyaan instrumen F10.
            description: 'Instrumen F10: Apakah anda aktif mencari pekerjaan dalam 4 minggu terakhir? Pilihlah Satu Jawaban. KEMUDIAN LANJUT KE F17.',
            // Mengikat konfigurasi ECharts dari computed barOption.
            option: barOption.value,
            // Mengikat data tabel ringkasan dari computed barTable.
            tableData: barTable.value,
            // Tinggi kanvas grafik dinamis sesuai jumlah opsi; ubah angka di sini jika ingin tinggi berbeda di kontainer.
            height: Math.max(380, filledSeries.value.length * 56 + 80),
            // Konfigurasi kartu narasi ringkasan "Kilas" di samping/bawah grafik.
            analysis: {
                // Judul kartu ringkasan.
                title: 'Kilas Keaktifan dan Transisi Karir Alumni',
                // Teks lencana status di pojok kartu.
                statusBadge: 'Instrumen F10 Dikti',
                // Kelas Tailwind untuk warna lencana hijau lembut UKDW.
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                // Kalimat pembuka dinamis yang mencari opsi jawaban dengan jumlah responden terbanyak.
                lead: (() => {
                    // Mengurutkan salinan filledSeries dari jumlah responden terbesar ke terkecil.
                    const sorted = [...filledSeries.value].sort((a, b) => (b.count || 0) - (a.count || 0));
                    // Mengambil peringkat pertama (opsi terbanyak).
                    const top = sorted[0];
                    // Fallback teks jika belum ada data opsi.
                    if (!top) return 'Data keaktifan mencari pekerjaan tersaji lengkap.';
                    // Mengembalikan kalimat ringkasan opsi terbanyak beserta persentase dan jumlahnya.
                    return `Pilihan terbanyak adalah "${top.label}" dengan proporsi ${formatPercentage(top.percentage)} (${formatNumber(top.count, 0)} dari ${formatNumber(validResponses.value, 0)} responden).`;
                })(),
                // Penjelasan kontekstual lanjutan mengenai distribusi transisi karir alumni pada instrumen F10.
                detail: 'Responden terdistribusi ke dalam berbagai kondisi transisi karir pada 4 minggu terakhir sebelum melangkah ke instrumen F17, termasuk alumni yang telah bekerja, menempuh studi lanjut, sedang menunggu hasil lamaran, atau telah memiliki kepastian mulai bekerja.',
            },
        },
    ];

    // Jika ada alumni yang mengisi teks bebas pada opsi Lainnya, tambahkan tab kedua berupa Awan Kata.
    if (lainnyaRecords.value.length > 0) {
        list.push({
            // Kunci unik tab awan kata.
            key: 'lainnya_detail',
            // Tipe visualisasi word_cloud agar kontainer merender komponen awan kata.
            chartType: 'word_cloud',
            // Label tab menyertakan jumlah isian bebas Lainnya.
            tabLabel: `Awan Kata Lainnya (${lainnyaRecords.value.length})`,
            // Judul tampilan tab awan kata.
            title: 'Awan Kata Isian Aktivitas Pencarian Kerja Lainnya',
            // Deskripsi penjelasan sumber kata kunci.
            description: 'Kata kunci dari penjelasan bebas alumni yang memilih opsi Lainnya pada instrumen F10.',
            // Judul di dalam komponen awan kata.
            wordCloudTitle: 'Awan Kata Aktivitas Pencarian Kerja Lainnya',
            // Subjudul di dalam komponen awan kata.
            wordCloudSubtitle: 'Visualisasi kata kunci hanya dari isian teks bebas yang benar-benar ditulis alumni.',
            // Data record teks bebas yang dikirim ke komponen awan kata.
            wordCloudRecords: lainnyaRecords.value,
            // Tetap menyertakan fallback option grafik batang agar properti option selalu valid.
            option: barOption.value,
            // Data tabel rincian alumni yang memilih opsi Lainnya.
            tableData: lainnyaTable.value,
            // Tinggi kontainer awan kata dalam piksel; ubah angka 380 ini untuk mengubah tinggi area awan kata.
            height: 380,
            // Kartu narasi ringkasan khusus untuk tab awan kata.
            analysis: {
                // Judul kartu ringkasan.
                title: 'Kilas Isian Bebas F10',
                // Teks lencana kartu.
                statusBadge: 'Awan Kata',
                // Kelas warna lencana hijau UKDW.
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
                // Ringkasan jumlah alumni yang mengisi teks bebas di luar opsi baku.
                lead: `${lainnyaRecords.value.length} alumni memberikan penjelasan aktivitas pencarian kerja di luar opsi baku F10.`,
                // Catatan metodologis mengapa isian bebas dipisahkan dari grafik utama.
                detail: 'Awan kata membantu melihat tema yang muncul tanpa mengubah pilihan jawaban resmi pada distribusi utama.',
            },
        });
    }

    // Mengembalikan daftar tab final yang siap dirender.
    return list;
});
</script>

<template>
    <!-- Komponen kontainer tab terpadu (AnalyticsTabbedContainer): merender header & switcher tab, kartu ringkasan Kilas Indikator, area grafik ECharts/Awan Kata, dan tab Tabel Data -->
    <!-- Event @select meneruskan klik batang/kategori dari grafik ke komponen induk untuk cross-filtering -->
    <!-- Event @reset meneruskan permintaan hapus filter kembali ke komponen induk -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 11"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    />
</template>
