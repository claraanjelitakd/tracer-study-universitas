<script setup>
/**
 * Komponen Indikator GU13 (Indikator 13): Studi Lanjut dan Pembiayaan (Instrumen F12, F18).
 *
 * Jenis visualisasi:
 * - Grafik batang horizontal (Jenjang Studi Lanjut & Sumber Pembiayaan F12).
 * - Panel drill-down inline interaktif di bawah grafik (Daftar Perguruan Tinggi Tujuan per Jenjang).
 *
 * Tab yang tersedia di AnalyticsTabbedContainer:
 * 1. Jenjang Studi Lanjut
 * 2. Sumber Pembiayaan
 *
 * Inti perhitungan:
 * Menyaring jenjang pendidikan dengan responden > 0, mengurutkan distribusi jenjang
 * dan sumber pembiayaan F12, menyinkronkan jenjang aktif (`activeSelectedDegree`)
 * untuk memfilter daftar perguruan tinggi tujuan (`universityByDegree`) secara inline,
 * serta menyusun narasi dinamis perbandingan kategori tertinggi dan terendah.
 */
// Mengimpor computed (nilai turunan reaktif), ref (state lokal), dan watch (pemantau perubahan data) dari Vue.
import { computed, ref, watch } from 'vue';
// Mengimpor kontainer tab analitik standar untuk menampilkan grafik, tabel, dan kartu ringkasan.
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor utilitas konfigurasi dasar dan pemformatan angka/teks dari analyticsChartOptions.
import {
    // Mengimpor fungsi opsi dasar ECharts (font, animasi, tooltip default).
    baseOption,
    // Mengimpor fungsi sanitasi HTML untuk mencegah XSS pada isi tooltip.
    escapeHtml,
    // Mengimpor fungsi pemformat angka ribuan lokal Indonesia.
    formatNumber,
    // Mengimpor fungsi pemformat persentase dengan simbol %.
    formatPercentage,
    // Mengimpor helper pembaca nama kategori dari objek item seri.
    seriesLabel,
    // Mengimpor helper pembaca angka jumlah responden dari objek item seri.
    seriesMetric,
} from '../analyticsChartOptions';

// Kontrak properti data indikator, filter aktif, dan status pemuatan data dari komponen induk.
const props = defineProps({
    // Objek data grafik studi lanjut dari backend (series, funding_series, university_by_degree, records, summary).
    chart: { type: Object, default: () => ({}) },
    // Label kategori (jenjang atau sumber biaya) yang sedang dipilih dari komponen induk.
    selectedLabel: { type: String, default: '' },
    // Mode tampilan heatmap jika diteruskan oleh kontainer induk.
    heatmapMode: { type: String, default: 'count' },
    // Status loading untuk menampilkan indikator pemuatan data.
    loading: { type: Boolean, default: false },
});

// Event seleksi data diteruskan ke panel induk untuk cross-filtering dan reset filter.
const emit = defineEmits(['select', 'reset']);

// Mengambil array distribusi jenjang studi lanjut (misal S2, S3, Profesi) dari props.chart.series.
const degreeSeries = computed(() => props.chart?.series || []);
// Mengambil array distribusi sumber pembiayaan studi lanjut (F12) dari props.chart.funding_series.
const fundingSeries = computed(() => props.chart?.funding_series || []);
// Mengambil peta daftar perguruan tinggi tujuan yang dikelompokkan berdasarkan jenjang studi dari backend.
const universityByDegree = computed(() => props.chart?.university_by_degree || {});
// Mengambil daftar catatan responden individu alumni yang melanjutkan studi.
const records = computed(() => props.chart?.records || []);
// Mengambil total responden valid dari summary backend, atau panjang records sebagai cadangan.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);

// State lokal untuk menyimpan jenjang yang sedang aktif dipilih pada panel drill-down perguruan tinggi di bawah grafik.
const activeSelectedDegree = ref('');

// Memantau perubahan degreeSeries dan props.selectedLabel agar pilihan jenjang drill-down selalu sinkron secara otomatis.
watch([degreeSeries, () => props.selectedLabel], ([series, selected]) => {
    // Jika induk mengirim selectedLabel yang cocok dengan salah satu jenjang, jadikan jenjang tersebut aktif.
    if (selected && series.some((s) => s.label === selected)) {
        activeSelectedDegree.value = selected;
    // Jika belum ada jenjang aktif dan data jenjang sudah tersedia, pilih otomatis jenjang pertama sebagai default.
    } else if (!activeSelectedDegree.value && series.length > 0) {
        activeSelectedDegree.value = series[0].label;
    }
// Opsi immediate: true menjalankan sinkronisasi langsung saat komponen pertama kali dipasang.
}, { immediate: true });

// Fungsi handler saat pengguna mengklik batang grafik jenjang/pembiayaan atau tombol pill jenjang di bawah grafik.
const handleDegreeSelect = (payload) => {
    // Mengekstrak teks label baik jika payload berupa string (dari tombol pill) maupun objek (dari klik grafik ECharts).
    const label = typeof payload === 'string' ? payload : (payload?.label || payload?.name || '');
    // Hentikan eksekusi jika label kosong agar tidak memicu filter yang tidak valid.
    if (!label) return;
    // Jika label yang diklik termasuk dalam daftar jenjang studi, perbarui state drill-down perguruan tinggi.
    if (degreeSeries.value.some((s) => s.label === label)) {
        activeSelectedDegree.value = label;
    }
    // Teruskan event select ke komponen induk dengan format objek { label, name } yang seragam.
    emit('select', typeof payload === 'string' ? { label, name: label } : payload);
};

// -----------------------------------------------------------------------------
// 1. BAR CHART: Jenjang Studi Lanjut (Hanya Menampilkan Jenjang yang Ada Data)
// -----------------------------------------------------------------------------
// Konfigurasi opsi ECharts grafik batang horizontal untuk distribusi jenjang studi lanjut.
const degreeBarOption = computed(() => {
    // Menyaring hanya jenjang yang memiliki responden (> 0) lalu memetakannya ke format data ECharts.
    const rows = [...degreeSeries.value].filter((item) => seriesMetric(item) > 0).map((item) => {
        // Mengambil nama jenjang (misal 'S2', 'Lainnya').
        const label = seriesLabel(item);
        // Mengambil jumlah alumni pada jenjang tersebut.
        const count = seriesMetric(item);
        // Menentukan apakah batang ini sedang aktif/terpilih (ikut menyorot berdasarkan activeSelectedDegree atau props.selectedLabel).
        const isSelected = activeSelectedDegree.value === label || (!activeSelectedDegree.value && (!props.selectedLabel || props.selectedLabel === label));
        // Mengembalikan objek item batang ECharts.
        return {
            // Nama kategori jenjang yang tampil di sumbu Y.
            name: label,
            // Nilai panjang batang (jumlah alumni).
            value: count,
            // Persentase responden untuk referensi data.
            percentage: item.percentage || 0,
            // Pengaturan gaya visual per batang (seragam hijau UKDW #0D542B di semua jenjang).
            itemStyle: {
                // Warna batang diseragamkan memakai Hijau UKDW (#0D542B). Ubah kode hex di baris ini untuk mengganti warna batang.
                color: '#0D542B',
                opacity: 1,
                // Membulatkan sudut kanan batang sebesar 4px.
                borderRadius: [0, 4, 4, 0],
            },
        };
    // Membalik urutan array agar jenjang terbanyak tampil di bagian atas grafik horizontal.
    }).reverse();

    // Menghitung tinggi kanvas grafik dinamis; ubah angka minimum (260) atau pengali baris (52) untuk mengubah ukuran grafik.
    const chartHeight = Math.max(260, rows.length * 52 + 70);

    // Mengembalikan objek konfigurasi lengkap ECharts.
    return {
        // Mewarisi opsi dasar ECharts dengan jumlah total responden valid.
        ...baseOption(validResponses.value),
        // Margin area plot grafik di dalam kanvas; right: 140 memberi ruang cukup untuk label "<jumlah> alumni (<persen>%)".
        grid: { left: 24, right: 140, top: 20, bottom: 44, containLabel: true },
        // Sumbu X (horizontal): menampilkan skala numerik jumlah alumni dengan judul terpusat di bawah.
        xAxis: {
            type: 'value',
            name: 'Jumlah Alumni',
            nameLocation: 'middle',
            nameGap: 28,
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y (vertikal): menampilkan daftar nama jenjang pendidikan.
        yAxis: {
            // Tipe sumbu kategori.
            type: 'category',
            // Daftar nama jenjang dari hasil pemetaan rows.
            data: rows.map((r) => r.name),
            // Gaya teks label sumbu Y; ubah color atau fontSize di baris ini untuk menyesuaikan tampilan label jenjang.
            axisLabel: { color: '#334155', fontSize: 12, fontWeight: 'bold' },
        },
        // Tooltip HTML saat kursor diarahkan ke batang jenjang.
        tooltip: {
            // Mewarisi gaya dasar tooltip dari analyticsChartOptions.
            ...baseOption().tooltip,
            // Memicu tooltip berdasarkan baris sumbu yang disorot.
            trigger: 'axis',
            // Menampilkan sorotan bayangan di sepanjang batang yang disorot.
            axisPointer: { type: 'shadow' },
            // Fungsi pembentuk isi HTML tooltip; ubah string HTML di sini jika ingin menambah persentase atau detail lain.
            formatter: (params) => {
                // Mengambil data baris sesuai indeks batang yang disentuh kursor.
                const item = rows[params[0]?.dataIndex];
                // Kembalikan string kosong jika baris tidak ditemukan.
                if (!item) return '';
                // Mengembalikan HTML aman berisi nama jenjang, jumlah alumni, dan petunjuk klik drill-down.
                return `<strong>Jenjang: ${escapeHtml(item.name)}</strong><br>Jumlah: <strong>${formatNumber(item.value, 0)} alumni (${formatPercentage(item.percentage)})</strong><br><span class="text-xs text-slate-500">Klik untuk melihat sebaran universitas</span>`;
            },
        },
        // Definisi seri batang horizontal untuk jumlah alumni per jenjang.
        series: [{
            // Nama seri data.
            name: 'Jumlah Alumni',
            // Jenis grafik batang.
            type: 'bar',
            // Ketebalan maksimum batang (26px); ubah angka ini untuk menebalkan atau menipiskan batang.
            barMaxWidth: 26,
            // Array data batang jenjang.
            data: rows,
            // Label jumlah alumni di ujung kanan setiap batang.
            label: {
                // Menampilkan label angka pada batang.
                show: true,
                // Posisi label di sebelah kanan ujung batang.
                position: 'right',
                // Jarak antara ujung batang dan teks label (8px).
                distance: 8,
                // Format teks label kanan: "<jumlah> (<persen>%)".
                formatter: ({ data }) => `${formatNumber(data.value, 0)} (${formatPercentage(data.percentage)})`,
                // Ukuran font label kanan.
                fontSize: 11,
                // Ketebalan huruf label kanan.
                fontWeight: 'bold',
                // Warna teks label kanan: Hijau UKDW (#0D542B). Ubah kode hex di baris ini untuk mengganti warna teks label.
                color: '#0D542B',
            },
        }],
        // Menyimpan tinggi dinamis grafik untuk dibaca oleh pembungkus grafik.
        _dynamicHeight: chartHeight,
    };
});

// Mengambil daftar perguruan tinggi tujuan sesuai jenjang yang sedang dipilih di activeSelectedDegree.
const currentUniversityList = computed(() => {
    // Menentukan jenjang aktif, atau fallback ke jenjang pertama di degreeSeries.
    const deg = activeSelectedDegree.value || degreeSeries.value[0]?.label || '';
    // Mengambil array perguruan tinggi dari peta universityByDegree (atau array kosong jika belum ada).
    return universityByDegree.value[deg] || [];
});

// Menghitung total alumni pada jenjang yang sedang aktif dipilih untuk ditampilkan pada header panel drill-down.
const currentDegreeCount = computed(() => {
    // Menentukan jenjang aktif, atau fallback ke jenjang pertama.
    const deg = activeSelectedDegree.value || degreeSeries.value[0]?.label || '';
    // Mencari objek ringkasan jenjang di degreeSeries.
    const found = degreeSeries.value.find((s) => s.label === deg);
    // Gunakan count dari degreeSeries jika ketemu; jika tidak, jumlahkan count dari daftar universitas.
    return found ? found.count : currentUniversityList.value.reduce((a, b) => a + b.count, 0);
});

// Menyusun data tabel ringkasan jumlah dan persentase jenjang studi lanjut untuk tab Tabel Data.
const degreeTable = computed(() => ({
    // Definisi kolom tabel jenjang.
    columns: [
        // Kolom nama jenjang studi lanjut.
        { key: 'name', label: 'Jenjang Pendidikan Lanjut' },
        // Kolom jumlah alumni rata kanan.
        { key: 'count', label: 'Jumlah Alumni (n)', align: 'right' },
        // Kolom persentase rata kanan.
        { key: 'percentage', label: 'Persentase', align: 'right' },
        // Kolom keterangan penjelasan program/profesi.
        { key: 'description', label: 'Keterangan Program / Profesi' },
    ],
    // Memetakan setiap item jenjang menjadi baris tabel dengan deskripsi yang lebih jelas untuk S2 dan Lainnya.
    rows: degreeSeries.value.map((item) => {
        // Mengambil nama jenjang asli.
        const label = seriesLabel(item);
        // Menentukan keterangan program sesuai jenjangnya.
        const desc = label === 'S2'
            ? 'Program Pascasarjana Magister (S2)'
            : (label === 'Lainnya' ? 'Pendidikan Profesi, Spesialis, dan Program Sertifikasi Keahlian' : `Pendidikan ${label}`);
        // Mengembalikan objek baris tabel.
        return {
            // Memperjelas label 'Lainnya' menjadi 'Lainnya (Profesi / Pelatihan)'.
            name: label === 'Lainnya' ? 'Lainnya (Profesi / Pelatihan)' : label,
            // Jumlah alumni diformat ribuan.
            count: formatNumber(seriesMetric(item), 0),
            // Persentase diformat dengan simbol %.
            percentage: formatPercentage(item.percentage || 0),
            // Deskripsi jenjang/program.
            description: desc,
        };
    }),
}));

// -----------------------------------------------------------------------------
// 2. HORIZONTAL BAR CHART: Sumber Pembiayaan Studi (F12)
// -----------------------------------------------------------------------------
// Konfigurasi opsi ECharts grafik batang horizontal untuk distribusi sumber pembiayaan studi (F12).
const fundingOption = computed(() => {
    // Memetakan data fundingSeries menjadi item batang ECharts, diurutkan agar nilai terbesar berada di paling atas.
    const data = [...fundingSeries.value].map((item) => {
        // Mengambil label sumber pembiayaan.
        const label = seriesLabel(item);
        // Mengambil jumlah alumni pada sumber pembiayaan tersebut.
        const count = seriesMetric(item);
        // Mengecek apakah sumber pembiayaan ini sedang dipilih atau belum ada filter aktif.
        const selected = !props.selectedLabel || props.selectedLabel === label;
        // Mengembalikan objek data batang ECharts.
        return {
            // Label kategori sumber biaya di sumbu Y.
            name: label,
            // Nilai panjang batang (jumlah alumni).
            value: count,
            // Nilai persentase untuk referensi.
            percentage: item.percentage || 0,
            // Pengaturan gaya visual batang.
            itemStyle: {
                // Warna batang: Hijau UKDW (#0D542B). Ubah kode hex di baris ini untuk mengganti warna batang pembiayaan.
                color: '#0D542B',
                // Opasitas penuh (1) jika dipilih, redup (0.22) jika kategori lain dipilih.
                opacity: selected ? 1 : 0.22,
                // Membulatkan sudut kanan batang sebesar 5px.
                borderRadius: [0, 5, 5, 0],
            },
        };
    // Mengurutkan turun terlebih dahulu lalu membaliknya (.reverse()) agar nilai terbesar tampil di paling atas sumbu Y.
    }).sort((left, right) => right.value - left.value).reverse();

    // Mengembalikan objek konfigurasi ECharts grafik sumber pembiayaan.
    return {
        // Mewarisi opsi dasar ECharts dengan jumlah responden valid.
        ...baseOption(validResponses.value),
        // Margin area plot grafik; right: 140 memberi ruang cukup untuk label "<jumlah> alumni (<persen>%)".
        grid: { left: 24, right: 140, top: 24, bottom: 44, containLabel: true },
        // Sumbu X (horizontal): skala jumlah alumni.
        xAxis: {
            // Tipe sumbu nilai numerik.
            type: 'value',
            // Judul sumbu X.
            name: 'Jumlah Alumni',
            // Menempatkan judul sumbu X tepat di tengah bawah.
            nameLocation: 'middle',
            // Jarak antara garis sumbu X dengan judulnya.
            nameGap: 28,
            // Memformat angka tick sumbu X dengan pemisah ribuan.
            axisLabel: { formatter: (value) => formatNumber(value, 0) },
            // Garis bantu vertikal putus-putus abu-abu lembut (#E2E8F0).
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Sumbu Y (vertikal): daftar nama sumber pembiayaan studi.
        yAxis: {
            // Tipe sumbu kategori teks.
            type: 'category',
            // Daftar label sumber pembiayaan.
            data: data.map((item) => item.name),
            // Membatasi lebar label 160px dan membungkus teks panjang ke baris baru; ubah color di sini untuk warna teks sumbu Y.
            axisLabel: { width: 160, overflow: 'break', color: '#334155' },
        },
        // Tooltip HTML saat kursor diarahkan ke batang sumber pembiayaan.
        tooltip: {
            // Mewarisi gaya dasar tooltip.
            ...baseOption().tooltip,
            // Memicu tooltip berdasarkan baris sumbu.
            trigger: 'axis',
            // Menampilkan bayangan sorotan di sepanjang baris batang.
            axisPointer: { type: 'shadow' },
            // Pembentuk HTML tooltip berisi nama sumber biaya dan jumlah alumni.
            formatter: (params) => {
                // Mengambil data item dari params pertama.
                const item = params[0]?.data;
                // Mengembalikan HTML aman jika item ada, atau string kosong jika tidak ada.
                return item ? `<strong>${escapeHtml(item.name)}</strong><br>Jumlah: <strong>${formatNumber(item.value, 0)} alumni (${formatPercentage(item.percentage)})</strong>` : '';
            },
        },
        // Definisi seri batang horizontal sumber pembiayaan.
        series: [{
            // Nama seri data.
            name: 'Sumber Pembiayaan',
            // Tipe grafik batang.
            type: 'bar',
            // Ketebalan maksimum batang (30px); ubah angka 30 ini untuk mengubah ketebalan batang.
            barMaxWidth: 30,
            // Array data batang sumber pembiayaan.
            data,
            // Label jumlah alumni di ujung kanan batang.
            label: {
                // Menampilkan label angka.
                show: true,
                // Posisi label di kanan batang.
                position: 'right',
                // Format teks label kanan: "<jumlah> (<persen>%)".
                formatter: ({ data }) => `${formatNumber(data.value, 0)} (${formatPercentage(data.percentage)})`,
                // Ukuran font label kanan.
                fontSize: 11,
                // Ketebalan huruf label kanan.
                fontWeight: 'bold',
                // Warna teks label kanan (#1E293B); ubah kode hex ini untuk mengganti warna label.
                color: '#1E293B',
            },
        }],
    };
});

// Menyusun definisi kolom dan baris tabel ringkasan sumber pembiayaan studi lanjut (F12).
const fundingTable = computed(() => ({
    // Daftar header kolom tabel sumber pembiayaan.
    columns: [
        // Kolom nama skema pembiayaan F12.
        { key: 'name', label: 'Sumber Pembiayaan Studi (F12)' },
        // Kolom jumlah alumni rata kanan.
        { key: 'count', label: 'Jumlah Alumni (n)', align: 'right' },
        // Kolom persentase rata kanan.
        { key: 'percentage', label: 'Persentase', align: 'right' },
    ],
    // Memetakan setiap sumber biaya menjadi baris tabel terformat.
    rows: fundingSeries.value.map((item) => ({
        // Nama sumber biaya.
        name: seriesLabel(item),
        // Jumlah alumni diformat ribuan.
        count: formatNumber(seriesMetric(item), 0),
        // Persentase diformat dengan simbol %.
        percentage: formatPercentage(item.percentage || 0),
    })),
}));

// -----------------------------------------------------------------------------
// 3. TABEL DETAIL LENGKAP: Daftar Responden Alumni
// -----------------------------------------------------------------------------
// Menyusun tabel detail seluruh responden alumni yang melanjutkan studi beserta prodi lanjut dan sumber biayanya.
const recordsTable = computed(() => ({
    // Definisi 7 kolom rincian responden studi lanjut.
    columns: [
        // Kolom NIM alumni.
        { key: 'nim', label: 'NIM' },
        // Kolom nama alumni.
        { key: 'nama', label: 'Nama Alumni' },
        // Kolom program studi asal di UKDW.
        { key: 'nama_prodi', label: 'Prodi Asal UKDW' },
        // Kolom jenjang studi lanjut.
        { key: 'degree', label: 'Jenjang' },
        // Kolom nama perguruan tinggi tujuan.
        { key: 'university', label: 'Perguruan Tinggi' },
        // Kolom nama program studi tujuan.
        { key: 'study_program', label: 'Program Studi Lanjut' },
        // Kolom sumber biaya studi.
        { key: 'funding_source', label: 'Sumber Biaya' },
    ],
    // Memetakan setiap record menjadi baris tabel lengkap dengan nilai fallback jika ada field kosong.
    rows: records.value.map((r) => ({
        // NIM alumni atau '-'.
        nim: r.nim || '-',
        // Nama alumni atau '-'.
        nama: r.nama || '-',
        // Prodi asal atau '-'.
        nama_prodi: r.nama_prodi || '-',
        // Jenjang studi atau '-'.
        degree: r.degree || '-',
        // Nama universitas tujuan atau fallback 'Universitas Mitra'.
        university: r.university || 'Universitas Mitra',
        // Program studi lanjut atau '-'.
        study_program: r.study_program || '-',
        // Sumber biaya atau fallback 'Biaya Sendiri / Keluarga'.
        funding_source: r.funding_source || 'Biaya Sendiri / Keluarga',
    })),
}));

// Menyusun narasi kartu ringkasan "Kilas" secara dinamis untuk tab Jenjang Studi Lanjut.
const dynamicDegreeAnalysis = computed(() => {
    // Mengurutkan salinan degreeSeries dari jumlah alumni terbanyak ke paling sedikit.
    const list = [...degreeSeries.value].sort((a, b) => b.count - a.count);
    // Jika data jenjang masih kosong, kembalikan pesan status pemuatan.
    if (list.length === 0) {
        return {
            // Judul kartu ringkasan.
            title: 'Kilas Peminatan Jenjang Akademik',
            // Teks lencana status.
            statusBadge: 'Jenjang Studi Lanjut',
            // Kelas warna lencana hijau UKDW.
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            // Teks utama saat data belum tersedia.
            lead: 'Data jenjang studi lanjut sedang dimuat.',
            // Detail kosong saat loading.
            detail: '',
        };
    }
    // Jenjang dengan peminatan tertinggi.
    const top = list[0];
    // Jenjang dengan peminatan terendah.
    const bottom = list[list.length - 1];
    // Merangkai daftar rincian berurut seluruh jenjang beserta jumlah dan persentasenya.
    const rincian = list.map((i, idx) => `${idx + 1}. ${i.label}: ${i.count} alumni (${formatPercentage(i.percentage)})`).join(', ');

    // Mengecek apakah hanya ada 1 jenjang aktif agar kalimat perbandingan tidak terasa janggal.
    const isSingle = list.length === 1 || top.label === bottom.label;
    // Menyusun kalimat utama (lead) sesuai jumlah jenjang yang tersedia.
    const leadText = isSingle
        ? `Distribusi jenjang studi lanjut alumni UKDW terkonsentrasi pada jenjang ${top.label} (${top.count} alumni · ${formatPercentage(top.percentage)}).`
        : `Distribusi jenjang studi lanjut alumni UKDW menunjukkan bahwa peminatan terbesar berada pada jenjang ${top.label} (${top.count} alumni · ${formatPercentage(top.percentage)}), sedangkan peminatan terkecil tercatat pada jenjang ${bottom.label} (${bottom.count} alumni · ${formatPercentage(bottom.percentage)}).`;

    // Mengembalikan objek narasi analisis lengkap untuk kontainer tab.
    return {
        // Judul kartu ringkasan.
        title: 'Kilas Peminatan Jenjang Akademik',
        // Teks lencana kartu.
        statusBadge: 'Jenjang Studi Lanjut',
        // Kelas warna lencana hijau UKDW.
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        // Kalimat utama ringkasan capaian jenjang.
        lead: leadText,
        // Rincian angka per jenjang serta instruksi klik untuk melihat daftar PT di bawah grafik.
        detail: `Rincian lengkap ${list.length} jenjang pendidikan: ${rincian}. Klik salah satu jenjang untuk melihat daftar perguruan tinggi tujuan di bawah grafik.`,
    };
});

// Menyusun narasi kartu ringkasan "Kilas" secara dinamis untuk tab Sumber Pembiayaan Studi (F12).
const dynamicFundingAnalysis = computed(() => {
    // Mengurutkan salinan fundingSeries dari jumlah pengguna terbanyak ke paling sedikit.
    const list = [...fundingSeries.value].sort((a, b) => b.count - a.count);
    // Fallback narasi jika data pembiayaan belum dimuat.
    if (list.length === 0) {
        return {
            // Judul kartu ringkasan.
            title: 'Kilas Sumber Pendanaan Studi',
            // Teks lencana kartu.
            statusBadge: 'Skema Biaya F12',
            // Kelas warna lencana hijau UKDW.
            badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
            // Kalimat utama saat data belum tersedia.
            lead: 'Data pembiayaan studi lanjut sedang dimuat.',
            // Detail kosong.
            detail: '',
        };
    }
    // Skema pembiayaan terbanyak.
    const top = list[0];
    // Skema pembiayaan terendah.
    const bottom = list[list.length - 1];
    // Merangkai rincian seluruh skema biaya beserta jumlah alumni dan persentasenya.
    const rincian = list.map((i, idx) => `${idx + 1}. ${i.label}: ${i.count} alumni (${formatPercentage(i.percentage)})`).join(', ');

    // Mengembalikan objek analisis lengkap untuk tab Sumber Pembiayaan.
    return {
        // Judul kartu ringkasan.
        title: 'Kilas Sumber Pendanaan Studi',
        // Teks lencana kartu.
        statusBadge: 'Skema Biaya F12',
        // Kelas warna lencana hijau UKDW.
        badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200',
        // Kalimat utama membandingkan skema pendanaan tertinggi dan terendah.
        lead: `Skema pembiayaan studi lanjut alumni terbesar bersumber dari "${top.label}" (${top.count} alumni · ${formatPercentage(top.percentage)}), sedangkan skema terendah adalah "${bottom.label}" (${bottom.count} alumni · ${formatPercentage(bottom.percentage)}).`,
        // Rincian seluruh 5 opsi pilihan F12.
        detail: `Rincian lengkap seluruh 5 opsi pilihan sumber pembiayaan instrumen F12: ${rincian}.`,
    };
});

// Konfigurasi views untuk kontainer terpadu: menampilkan 2 tab grafik utama (Jenjang & Sumber Pembiayaan).
const views = computed(() => [
    {
        // Kunci unik tab pertama (Jenjang Studi Lanjut).
        key: 'degree_view',
        // Jenis visualisasi grafik batang horizontal.
        chartType: 'horizontal_bar',
        // Nama tombol tab.
        tabLabel: 'Jenjang Studi Lanjut',
        // Judul utama grafik.
        title: 'Distribusi jenjang studi lanjut alumni UKDW',
        // Deskripsi singkat grafik.
        description: 'Sebaran jenjang studi yang ditempuh lulusan, termasuk alumni yang bekerja atau berwirausaha sambil studi (klik salah satu jenjang untuk melihat rincian universitas tujuan).',
        // Mengikat konfigurasi ECharts dari degreeBarOption.
        option: degreeBarOption.value,
        // Mengikat data tabel ringkasan dari degreeTable.
        tableData: degreeTable.value,
        // Tinggi kanvas grafik dalam piksel; ubah angka di baris ini untuk mengatur tinggi area grafik jenjang.
        height: Math.max(260, degreeSeries.value.filter((s) => s.count > 0).length * 52 + 70),
        // Mengikat narasi analisis dinamis jenjang studi lanjut.
        analysis: dynamicDegreeAnalysis.value,
    },
    {
        // Kunci unik tab kedua (Sumber Pembiayaan).
        key: 'funding_view',
        // Jenis visualisasi grafik batang horizontal.
        chartType: 'horizontal_bar',
        // Nama tombol tab.
        tabLabel: 'Sumber Pembiayaan',
        // Judul utama grafik.
        title: 'Skema pembiayaan studi lanjut alumni (Instrumen F12)',
        // Deskripsi singkat sumber instrumen F12.
        description: 'Perbandingan sumber pendanaan antara biaya mandiri/keluarga dengan beasiswa pemerintah, perusahaan, atau lembaga mitra.',
        // Mengikat konfigurasi ECharts dari fundingOption.
        option: fundingOption.value,
        // Mengikat data tabel ringkasan dari fundingTable.
        tableData: fundingTable.value,
        // Tinggi tetap kanvas grafik sumber pembiayaan (380px); ubah angka ini untuk mengubah tinggi grafik.
        height: 380,
        // Mengikat narasi analisis dinamis sumber pembiayaan.
        analysis: dynamicFundingAnalysis.value,
    },
]);
</script>

<template>
    <!-- Pembungkus utama menjaga jarak vertikal antara kontainer grafik dan panel drill-down perguruan tinggi -->
    <div class="space-y-4">
        <!-- Kontainer Navigasi Tab Grafik & Analisis Utama (AnalyticsTabbedContainer): merender header & switcher tab, kartu ringkasan Kilas Indikator, area grafik ECharts, dan tab Tabel Data -->
        <!-- Event @select memanggil handleDegreeSelect agar klik batang grafik langsung memperbarui tabel PT tujuan di bawah -->
        <!-- Event @reset meneruskan permintaan hapus filter ke komponen induk -->
        <AnalyticsTabbedContainer
            :views="views"
            :rows="records"
            :selected-label="selectedLabel"
            :loading="loading"
            indicator-badge="Indikator 13"
            @select="handleDegreeSelect($event)"
            @reset="emit('reset')"
        />

        <!-- DRILL-DOWN PANEL: DAFTAR UNIVERSITAS TUJUAN PER JENJANG (SESUAI REQUEST PENGGUNA) -->
        <!-- Panel tampil langsung di bawah grafik (seamless inline context) tanpa perlu pindah tab -->
        <div class="rounded-xl border border-emerald-200 bg-white p-5 shadow-sm">
            <!-- Header panel drill-down berisi judul jenjang aktif dan tombol pill pemilih jenjang -->
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between border-b border-slate-100 pb-3">
                <div>
                    <!-- Lencana penanda panel drill-down perguruan tinggi -->
                    <span class="rounded bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-[#0D542B] border border-emerald-200">
                        Drill-down Perguruan Tinggi
                    </span>
                    <!-- Judul dinamis menampilkan nama jenjang aktif dan total alumninya -->
                    <h4 class="mt-1 text-sm font-bold text-slate-900">
                        Daftar Perguruan Tinggi Tujuan:
                        <span class="text-[#0D542B] underline">{{ activeSelectedDegree === 'Lainnya' ? 'Lainnya (Pendidikan Profesi / Pelatihan)' : (activeSelectedDegree || 'Semua Jenjang') }}</span>
                        ({{ formatNumber(currentDegreeCount, 0) }} Alumni)
                    </h4>
                    <!-- Keterangan interaksi bagi pengguna -->
                    <p class="text-xs text-slate-500">
                        Pilih jenjang di grafik atas untuk memperbarui rincian universitas dan jumlah alumni secara langsung.
                    </p>
                </div>
                <!-- Deretan tombol pill untuk memilih jenjang secara cepat di luar klik batang grafik -->
                <div class="flex gap-1.5 flex-wrap">
                    <!-- Setiap tombol mewakili satu jenjang dari degreeSeries; klik memanggil handleDegreeSelect -->
                    <!-- Warna tombol aktif menggunakan hijau UKDW (#0D542B), sedangkan nonaktif menggunakan slate lembut -->
                    <button
                        v-for="deg in degreeSeries"
                        :key="deg.label"
                        type="button"
                        class="px-2.5 py-1 text-xs font-semibold rounded transition"
                        :class="activeSelectedDegree === deg.label ? 'bg-[#0D542B] text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        @click="handleDegreeSelect(deg.label)"
                    >
                        {{ deg.label === 'Lainnya' ? 'Lainnya (Profesi)' : deg.label }} ({{ deg.count }})
                    </button>
                </div>
            </div>

            <!-- TABEL DAFTAR PERGURUAN TINGGI & JUMLAH MAHASISWA -->
            <!-- Kontainer scroll horizontal agar tabel tetap rapi pada layar sempit -->
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <!-- Header kolom tabel perguruan tinggi tujuan -->
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase text-slate-600">
                        <tr>
                            <th class="px-3 py-2.5 w-12">No</th>
                            <th class="px-3 py-2.5">Perguruan Tinggi / Lembaga Tujuan</th>
                            <!-- Judul kolom prodi menyesuaikan konteks jenjang aktif (S2, Lainnya, atau umum) -->
                            <th class="px-3 py-2.5">
                                {{ activeSelectedDegree === 'S2' ? 'Program Studi S2 (Magister)' : (activeSelectedDegree === 'Lainnya' ? 'Program Studi / Keahlian Profesi' : 'Program Studi / Bidang Peminatan') }}
                            </th>
                            <th class="px-3 py-2.5 text-right w-36">Jumlah Alumni</th>
                        </tr>
                    </thead>
                    <!-- Isi baris tabel berasal dari computed currentUniversityList -->
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        <!-- Merender satu baris untuk setiap perguruan tinggi pada jenjang aktif -->
                        <tr
                            v-for="(item, idx) in currentUniversityList"
                            :key="item.university"
                            class="hover:bg-emerald-50/40 transition"
                        >
                            <!-- Nomor urut baris -->
                            <td class="px-3 py-2.5 font-medium text-slate-500">{{ idx + 1 }}</td>
                            <!-- Nama perguruan tinggi atau lembaga tujuan -->
                            <td class="px-3 py-2.5 font-semibold text-slate-900">
                                {{ item.university }}
                            </td>
                            <!-- Daftar program studi yang diambil di perguruan tinggi tersebut -->
                            <td class="px-3 py-2.5 text-slate-600">
                                <span v-if="item.programs && item.programs.length">
                                    {{ item.programs.join(', ') }}
                                </span>
                                <span v-else class="text-slate-400 italic">Program studi tidak spesifik</span>
                            </td>
                            <!-- Jumlah alumni pada perguruan tinggi tersebut dengan warna hijau UKDW -->
                            <td class="px-3 py-2.5 text-right font-bold text-[#0D542B]">
                                {{ formatNumber(item.count, 0) }} orang
                            </td>
                        </tr>
                        <!-- Baris fallback jika jenjang terpilih belum memiliki data perguruan tinggi -->
                        <tr v-if="currentUniversityList.length === 0">
                            <td colspan="4" class="px-3 py-4 text-center text-slate-400">
                                Belum ada data perguruan tinggi untuk jenjang ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
