<script setup>
/**
 * Komponen Grafik Universitas GU07 (Indikator 07): Cara Mencari Pekerjaan (Instrumen F4).
 *
 * Jenis visualisasi:
 * - Horizontal Bar Chart distribusi saluran pencarian pekerjaan resmi yang benar-benar terisi (> 0).
 * - Word Cloud (Awan Kata) untuk memvisualisasikan isian teks bebas saluran "Lainnya".
 *
 * Tab / mode yang tersedia:
 * - Dikelola melalui `AnalyticsTabbedContainer` dengan tab `Distribusi Saluran` (`distribution`),
 *   tab kondisional `Awan Kata Lainnya` (`lainnya_detail` bila ada isian "Lainnya"), serta mode `Grafik` dan `Data`.
 *
 * Inti perhitungan:
 * - Menyaring saluran F4 dengan jumlah responden > 0 dan membalik urutan array agar saluran terbesar
 *   tampil di bagian paling atas sumbu Y.
 * - Mengurutkan saluran menurun berdasarkan `count` untuk menyusun narasi otomatis saluran peringkat 1
 *   dan peringkat 2 (termasuk deteksi seri/berimbang), serta menyaring `records` kategori "Lainnya".
 */
// Mengimpor helper reaktif `computed` dari Vue untuk nilai turunan yang otomatis terbarui saat props berubah.
import { computed } from 'vue';
// Mengimpor komponen wadah tab analitik terpadu (menangani tab Grafik, Data Tabel, dan panel Drill-Down).
import AnalyticsTabbedContainer from '../AnalyticsTabbedContainer.vue';
// Mengimpor fungsi bantuan grafik dan pemformatan dari `analyticsChartOptions.js`.
import {
    baseOption, // Opsi dasar ECharts (font, grid default, animasi, tooltip dasar).
    escapeHtml, // Membersihkan karakter HTML agar tooltip aman dari XSS.
    formatNumber, // Memformat angka dengan pemisah ribuan/desimal Indonesia.
    formatPercentage, // Memformat angka persentase agar seragam.
    recordCategory, // Mengambil kategori dari objek record alumni.
    seriesLabel, // Mengambil label utama item seri dari backend.
    seriesMetric, // Mengambil nilai metrik (jumlah alumni) item seri dari backend.
} from '../analyticsChartOptions';

// Mendefinisikan props yang diterima komponen ini dari panel induk `AnalyticsChartsPanel.vue`.
const props = defineProps({
    chart: { type: Object, default: () => ({}) }, // Data payload grafik F4 dari backend (berisi `series`, `records`, dan `summary`).
    selectedLabel: { type: String, default: '' }, // Label saluran yang sedang dipilih untuk cross-filter antar komponen.
    heatmapMode: { type: String, default: 'count' }, // Mode tampilan heatmap jika dipakai oleh kontainer induk ('count' atau 'percentage').
    loading: { type: Boolean, default: false }, // Status loading dari induk; jika true, grafik menampilkan animasi memuat.
});

// Mendefinisikan event yang dikirim komponen ini ke induk saat pengguna klik batang grafik (`select`) atau reset filter (`reset`).
const emit = defineEmits(['select', 'reset']);

// Mengambil array `series` (daftar saluran pencarian kerja F4) dari `props.chart`; fallback ke array kosong jika belum ada.
const series = computed(() => props.chart?.series || []);
// Mengambil array `records` (daftar individu alumni responden F4) dari `props.chart`; dipakai untuk tabel "Lainnya" dan drill-down.
const records = computed(() => props.chart?.records || []);
// Mengambil jumlah total responden valid dari `props.chart.summary.answered_count`, atau menghitung panjang `records` jika kosong.
const validResponses = computed(() => props.chart?.summary?.answered_count || records.value.length);
// Mengambil jumlah total seluruh pilihan saluran F4 (bisa > validResponses karena pilihan jamak).
const totalChoices = computed(() => props.chart?.summary?.response_count || records.value.length);

// -----------------------------------------------------------------------------
// 1. HORIZONTAL BAR: Distribusi Seluruh Saluran (Opsi Terisi)
// -----------------------------------------------------------------------------
// Menyusun objek konfigurasi lengkap ECharts untuk grafik batang horizontal saluran pencarian kerja (F4).
const barOption = computed(() => {
    // Menyaring hanya saluran yang memiliki responden (> 0), memetakan format datanya, lalu membalik urutan (.reverse()) agar nilai terbesar tampil di paling atas sumbu Y.
    const rows = [...series.value].filter((item) => seriesMetric(item) > 0).map((item) => {
        const label = item.short_label || seriesLabel(item); // Label ringkas saluran untuk sumbu Y (fallback ke `seriesLabel`).
        const fullLabel = item.full_label || label; // Label lengkap saluran untuk ditampilkan di tooltip.
        const count = seriesMetric(item); // Jumlah alumni yang memilih saluran ini (dari `item.count` / `item.value`).
        const selected = !props.selectedLabel || props.selectedLabel === label || props.selectedLabel === fullLabel; // Menentukan apakah batang ini aktif disorot atau diredupkan.
        return {
            name: label, // Nama kategori yang dicocokkan dengan sumbu Y.
            fullLabel, // Teks lengkap saluran untuk detail tooltip.
            value: count, // Nilai panjang batang (jumlah alumni).
            percentage: item.percentage || 0, // Persentase responden dari backend untuk tooltip.
            itemStyle: {
                color: '#0D542B', // Warna batang saluran: Hijau UKDW. Jika ingin ganti warna batang, ubah kode hex di baris ini.
                opacity: selected ? 1 : 0.22, // Transparansi batang: 1 (jelas) jika dipilih/tidak ada filter, 0.22 (redup) untuk batang lain saat difilter.
                borderRadius: [0, 4, 4, 0], // Kelengkungan sudut batang [kiri-atas, kanan-atas, kanan-bawah, kiri-bawah]; sisi kanan dibuat membulat 4px.
            },
        };
    }).reverse(); // Dibalik karena ECharts menggambar kategori sumbu Y dari bawah ke atas, sehingga yang terakhir di array tampil di atas.

    // Menghitung tinggi kanvas grafik secara dinamis (minimal 380px, atau 48px per baris + 80px margin) agar label saluran tidak bertumpuk.
    const chartHeight = Math.max(380, rows.length * 48 + 80);

    return {
        ...baseOption(validResponses.value), // Mewarisi konfigurasi dasar ECharts (font, animasi, tooltip dasar) dari `analyticsChartOptions.js`.
        // Menampilkan jumlah responden unik sekaligus total pilihan saluran F4 agar penyebut persentase (96) jelas terbaca.
        graphic: validResponses.value > 0 ? [{
            type: 'text',
            right: 8,
            bottom: 0,
            silent: true,
            style: {
                text: `N valid: ${formatNumber(validResponses.value, 0)} · Total pilihan: ${formatNumber(totalChoices.value, 0)}`,
                fill: '#64748B',
                fontSize: 11,
            },
        }] : [],
        // Mengatur jarak tepi area plot grafik di dalam kanvas; `right: 130` memberi ruang luas agar label angka di kanan batang tidak terpotong.
        grid: {
            left: 20, // Jarak dari tepi kiri kanvas ke area grafik (px).
            right: 130, // Jarak dari tepi kanan kanvas (px); perbesar angka ini jika label jumlah alumni di kanan terpotong.
            top: 24, // Jarak dari tepi atas kanvas (px).
            bottom: 44, // Jarak dari tepi bawah kanvas (px) untuk memberi ruang judul sumbu X.
            containLabel: true, // Memastikan label sumbu Y ikut dihitung dalam area grid sehingga tidak terpotong di kiri.
        },
        // Mengatur sumbu X (horizontal) sebagai skala nilai numerik jumlah alumni.
        xAxis: {
            type: 'value', // Tipe sumbu angka kontinu.
            name: 'Jumlah Alumni', // Judul sumbu X di bagian bawah grafik.
            nameLocation: 'middle', // Posisi judul sumbu X berada di tengah garis sumbu.
            nameGap: 28, // Jarak antara angka skala sumbu X dan teks judul "Jumlah Alumni" (px).
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } }, // Garis bantu vertikal putus-putus warna abu-abu muda; ubah `color` di sini jika ingin warna garis bantu lain.
        },
        // Mengatur sumbu Y (vertikal) sebagai daftar kategori saluran pencarian kerja.
        yAxis: {
            type: 'category', // Tipe sumbu kategori teks.
            data: rows.map((r) => r.name), // Sumber label sumbu Y diambil dari `rows` yang sudah difilter dan dibalik urutannya.
            axisLabel: {
                width: 200, // Lebar maksimal area teks nama saluran (px) sebelum dibungkus ke baris baru.
                overflow: 'break', // Memecah teks label panjang ke baris berikutnya (word-wrap) alih-alih memotongnya.
                fontSize: 11, // Ukuran huruf label saluran (px); ubah angka ini untuk memperbesar/memperkecil teks sumbu Y.
                lineHeight: 14, // Jarak antarbaris jika nama saluran terbungkus menjadi 2 baris.
                color: '#334155', // Warna teks nama saluran: Slate gelap. Ganti kode hex di sini untuk mengubah warna label sumbu Y.
            },
        },
        // Mengatur tooltip HTML kustom yang muncul saat kursor diarahkan ke batang saluran.
        tooltip: {
            ...baseOption().tooltip, // Mewarisi gaya kotak tooltip dasar (background, border, shadow) dari `analyticsChartOptions.js`.
            trigger: 'axis', // Tooltip muncul saat kursor menyentuh baris sumbu kategori mana pun.
            axisPointer: { type: 'shadow' }, // Menampilkan sorotan bayangan abu-abu di belakang baris yang sedang disentuh kursor.
            formatter: (params) => {
                const item = rows[params[0]?.dataIndex]; // Mengambil objek data saluran dari `rows` berdasarkan indeks baris yang disentuh.
                if (!item) return ''; // Jika data tidak ditemukan, jangan tampilkan tooltip.
                const hasDifferentFull = item.fullLabel && item.fullLabel !== item.name; // Mengecek apakah label lengkap berbeda dari label ringkas.
                return `
                    <div style="min-width: 190px;">
                        <div style="font-weight: 700; color: #0F172A; font-size: 13px; ${hasDifferentFull ? 'margin-bottom: 2px;' : 'border-bottom: 1px solid #F1F5F9; padding-bottom: 4px; margin-bottom: 6px;'}">
                            ${escapeHtml(item.name)}
                        </div>
                        ${hasDifferentFull ? `<div style="font-size: 11px; color: #64748B; border-bottom: 1px solid #F1F5F9; padding-bottom: 4px; margin-bottom: 6px; line-height: 1.35;">${escapeHtml(item.fullLabel)}</div>` : ''}
                        <div style="font-size: 12px; color: #475569; margin-bottom: 2px;">
                            Jumlah: <strong style="color: #0D542B; font-size: 13px;">${formatNumber(item.value, 0)} alumni</strong>
                        </div>
                        <div style="font-size: 11px; color: #64748B;">
                            Proporsi: <strong style="color: #334155;">${formatPercentage(item.percentage)}</strong>
                        </div>
                    </div>
                `;
            },
        },
        // Mengatur seri batang horizontal utama.
        series: [{
            name: 'Jumlah Alumni', // Nama seri yang muncul di metadata ECharts.
            type: 'bar', // Jenis grafik batang (horizontal karena `yAxis` bertipe `category` dan `xAxis` bertipe `value`).
            barMaxWidth: 22, // Ketebalan maksimal batang dalam pixel; ubah nilai ini jika ingin batang lebih tebal atau lebih ramping.
            data: rows, // Sumber data batang dari `rows` (masing-masing membawa `value` dan `itemStyle`).
            label: {
                show: true, // Menampilkan label angka langsung di ujung batang.
                position: 'right', // Meletakkan teks jumlah alumni di sebelah kanan ujung batang.
                distance: 8, // Jarak antara ujung kanan batang dan teks label (px).
                formatter: ({ data }) => data.value > 0 ? `${formatNumber(data.value, 0)} (${formatPercentage(data.percentage)})` : '0', // Format teks label ujung batang n (persentase).
                fontSize: 11, // Ukuran huruf label di ujung batang.
                fontWeight: 700, // Ketebalan huruf bold agar angka mudah dibaca.
                color: '#0F172A', // Warna teks label ujung batang; ganti hex ini untuk mengubah warna angka di kanan batang.
            },
            labelLayout: {
                hideOverlap: false, // Memaksa semua label ujung batang tetap tampil tanpa disembunyikan otomatis oleh ECharts.
            },
        }],
        _dynamicHeight: chartHeight, // Properti internal untuk menyimpan tinggi dinamis kanvas grafik.
    };
});

// Menyusun data tabel ringkas (tab "Data") untuk distribusi saluran pencarian pekerjaan alumni.
const barTable = computed(() => ({
    columns: [
        { key: 'name', label: 'Saluran Pencarian Pekerjaan (Instrumen F4)' }, // Kolom nama saluran pencarian kerja.
        { key: 'count', label: 'Jumlah Alumni', align: 'right' }, // Kolom jumlah alumni rata kanan.
        { key: 'percentage', label: 'Persentase Responden', align: 'right' }, // Kolom persentase responden rata kanan.
    ],
    rows: series.value.filter((item) => seriesMetric(item) > 0).map((item) => {
        const short = item.short_label || seriesLabel(item); // Nama ringkas saluran.
        const full = item.full_label || short; // Nama lengkap saluran.
        return {
            name: short !== full ? `${short} (${full})` : short, // Menggabungkan label singkat dan lengkap jika berbeda.
            count: formatNumber(seriesMetric(item), 0), // Format angka bulat jumlah alumni.
            percentage: formatPercentage(item.percentage || 0), // Format persentase dari payload backend.
        };
    }),
}));

// -----------------------------------------------------------------------------
// 2. TABEL KHUSUS: Isian Saluran Lainnya (Transparansi Respon Alumni)
// -----------------------------------------------------------------------------
// Menyaring `records` untuk mengambil alumni yang mengisi opsi "Lainnya" / "Other" pada instrumen F4.
const lainnyaRecords = computed(() => {
    return records.value.filter((r) => {
        const cat = String(r.category || recordCategory(r) || '').toLowerCase(); // Kategori record dalam huruf kecil.
        const ans = String(r.answer || '').toLowerCase(); // Teks jawaban alumni dalam huruf kecil.
        return cat.includes('lain') || cat.includes('other') || ans.includes('lain') || ans.includes('other'); // Cocokkan kata kunci 'lain' atau 'other'.
    });
});

// Menyusun struktur kolom dan baris tabel khusus untuk menampilkan isian teks bebas saluran kerja "Lainnya".
const lainnyaTable = computed(() => ({
    columns: [
        { key: 'nim', label: 'NIM' }, // Kolom NIM alumni.
        { key: 'nama', label: 'Nama Alumni' }, // Kolom nama alumni.
        { key: 'nama_prodi', label: 'Program Studi' }, // Kolom program studi asal alumni.
        { key: 'answer', label: 'Isian / Catatan Saluran' }, // Kolom teks bebas saluran alternatif yang ditulis alumni.
    ],
    rows: lainnyaRecords.value.map((r) => ({
        nim: r.nim || '-', // Fallback tanda hubung jika NIM kosong.
        nama: r.nama || '-', // Fallback tanda hubung jika nama kosong.
        nama_prodi: r.nama_prodi || '-', // Fallback tanda hubung jika prodi kosong.
        answer: r.detail || r.answer || 'Lainnya', // Prioritaskan `detail`, lalu `answer`, atau teks default 'Lainnya'.
    })),
}));

// Menyusun daftar tab `views` yang dikirim ke komponen `AnalyticsTabbedContainer`.
const views = computed(() => {
    // Mengurutkan saluran yang terisi (> 0) dari jumlah terbanyak ke paling sedikit untuk menyusun narasi otomatis.
    const filledSeries = [...series.value.filter((item) => seriesMetric(item) > 0)]
        .sort((a, b) => (b.count || 0) - (a.count || 0));
    const topMethod = filledSeries[0]; // Saluran peringkat 1 dengan pengguna terbanyak.

    let leadText = 'Data saluran pencarian kerja tersaji lengkap.'; // Kalimat utama default jika data masih kosong.
    let detailText = `Sebanyak ${formatNumber(validResponses.value, 0)} alumni berkontribusi pada penelusuran saluran perolehan kerja.`; // Kalimat detail default.

    if (topMethod) {
        const nextList = filledSeries.slice(1); // Daftar saluran selain peringkat pertama.
        const secondCount = nextList[0]?.count ?? null; // Jumlah alumni pada saluran peringkat kedua.
        const secondTies = secondCount !== null ? nextList.filter((m) => m.count === secondCount) : []; // Mengecek apakah ada beberapa saluran dengan jumlah sama di posisi kedua.

        if (secondTies.length > 1) {
            // Narasi jika peringkat kedua ditempati oleh lebih dari satu saluran secara berimbang.
            leadText = `Saluran terbanyak yang digunakan alumni adalah "${topMethod.label}" (${topMethod.count} alumni · ${formatPercentage(topMethod.percentage)}), disusul oleh ${secondTies.length} saluran yang masing-masing memperoleh ${secondCount} alumni (${formatPercentage(secondTies[0].percentage)}).`;
            detailText = `Saluran dengan perolehan berimbang tersebut mencakup: ${secondTies.map((m) => `"${m.label}"`).join(', ')}. Responden dapat memilih lebih dari satu saluran pada instrumen F4 (tercatat ${formatNumber(totalChoices.value, 0)} total pilihan dari ${formatNumber(validResponses.value, 0)} responden).`;
        } else if (secondTies.length === 1) {
            // Narasi standar jika ada satu saluran peringkat pertama dan satu saluran peringkat kedua.
            leadText = `Saluran paling dominan yang digunakan alumni adalah "${topMethod.label}" (${topMethod.count} alumni · ${formatPercentage(topMethod.percentage)}), disusul oleh "${secondTies[0].label}" (${secondTies[0].count} alumni · ${formatPercentage(secondTies[0].percentage)}).`;
            detailText = `Responden dapat memilih lebih dari satu saluran pada instrumen F4 (tercatat ${formatNumber(totalChoices.value, 0)} total pilihan dari ${formatNumber(validResponses.value, 0)} responden).`;
        } else {
            // Narasi jika hanya ada satu saluran yang terisi.
            leadText = `Saluran yang tercatat adalah "${topMethod.label}" (${topMethod.count} alumni · ${formatPercentage(topMethod.percentage)}).`;
        }
    }

    // Tab pertama: Grafik Batang Horizontal Distribusi Saluran.
    const list = [
        {
            key: 'distribution', // Identifier unik tab pertama.
            chartType: 'horizontal_bar', // Menandai jenis grafik sebagai batang horizontal.
            tabLabel: 'Distribusi Saluran', // Teks label pada tombol tab.
            title: 'Distribusi saluran pencarian pekerjaan alumni UKDW', // Judul kartu grafik.
            description: 'Opsi resmi instrumen Tracer Study F4 yang memiliki jawaban terisi untuk penelusuran saluran perolehan kerja alumni.', // Subjudul penjelas di bawah judul.
            option: barOption.value, // Mengirim konfigurasi ECharts `barOption` ke wadah grafik.
            tableData: barTable.value, // Mengirim data tabel `barTable` untuk mode tampilan "Data".
            height: Math.max(380, filledSeries.length * 40 + 90), // Tinggi area grafik dalam pixel; ubah pengali `40` atau batas minimum `380` untuk mengubah ukuran grafik.
            analysis: {
                title: 'Kilas Analisis Saluran Pencarian Kerja', // Judul kartu ringkasan narasi.
                statusBadge: 'Saluran Utama', // Teks lencana status di kanan kartu ringkasan.
                badgeClass: 'bg-emerald-50 text-[#0D542B] border border-emerald-200', // Kelas warna Tailwind untuk lencana status.
                lead: leadText, // Paragraf utama hasil analisis otomatis.
                detail: detailText, // Paragraf pendukung analisis.
            },
        },
    ];

    // Jika ada alumni yang mengisi saluran "Lainnya", tambahkan tab kedua berupa Word Cloud interaktif.
    if (lainnyaRecords.value.length > 0) {
        list.push({
            key: 'lainnya_detail', // Identifier unik tab kedua.
            chartType: 'word_cloud', // Menandai tipe visualisasi sebagai Word Cloud.
            tabLabel: `Awan Kata Lainnya (${lainnyaRecords.value.length})`, // Label tab disertai jumlah isian "Lainnya".
            title: 'Awan Kata (Word Cloud) Isian Saluran Kerja Lainnya', // Judul tab Word Cloud.
            description: 'Visualisasi frekuensi kata kunci dari saluran alternatif dan metode kerja yang disampaikan alumni pada instrumen F4.', // Subjudul tab Word Cloud.
            wordCloudTitle: 'Awan Kata (Word Cloud) Saluran Pencarian Kerja Lainnya', // Judul internal komponen Word Cloud.
            wordCloudSubtitle: 'Visualisasi kata kunci dari metode alternatif yang dituliskan alumni di luar pilihan baku instrumen F4.', // Subjudul internal komponen Word Cloud.
            wordCloudRecords: lainnyaRecords.value, // Sumber data teks alumni untuk membentuk awan kata.
            option: barOption.value, // Fallback opsi ECharts yang dibutuhkan struktur view.
            tableData: lainnyaTable.value, // Data tabel `lainnyaTable` saat pengguna beralih ke mode "Data".
            height: 380, // Tinggi area Word Cloud dalam pixel.
            analysis: {
                title: 'Kilas Isian Saluran Alternatif', // Judul kartu ringkasan tab kedua.
                statusBadge: 'Word Cloud', // Teks lencana status tab kedua.
                badgeClass: 'bg-amber-50 text-amber-800 border border-amber-200', // Kelas warna lencana status.
                lead: `Terdapat ${lainnyaRecords.value.length} alumni yang mencantumkan saluran kerja di luar pilihan baku yang diolah dalam bentuk awan kata interaktif.`, // Narasi utama tab kedua.
                detail: 'Isian ini mencerminkan dinamika saluran kerja modern, seperti proyek portofolio mandiri, platform freelancing internasional, hackathon, dan rekrutmen tertutup melalui komunitas profesional.', // Narasi pendukung tab kedua.
            },
        });
    }

    return list; // Mengembalikan daftar tab aktif ke `AnalyticsTabbedContainer`.
});
</script>

<template>
    <!-- Wadah terpadu grafik & tabel: meneruskan `views` dan `records`, serta meneruskan event klik batang (`@select`) dan reset (`@reset`) ke komponen induk -->
    <AnalyticsTabbedContainer
        :views="views"
        :rows="records"
        :selected-label="selectedLabel"
        :loading="loading"
        indicator-badge="Indikator 07"
        @select="emit('select', $event)"
        @reset="emit('reset')"
    />
</template>
