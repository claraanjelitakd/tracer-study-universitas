<script setup>
/**
 * Komponen Visualisasi Word Cloud Interaktif (Tag/Wordle Cloud).
 *
 * Mengolah sekumpulan teks bebas (jawaban terbuka, opsi lainnya, aspirasi, saran)
 * menjadi awan kata yang digambar Apache ECharts (seri custom) lewat AnalyticsEChart.vue.
 * Paket echarts-wordcloud tidak dipakai karena hanya mendukung ECharts 5, sedangkan proyek ini memakai ECharts 6.
 *
 * Fitur Utama:
 * 1. Ekstraksi otomatis kata kunci & eliminasi stop words bahasa Indonesia & Inggris.
 * 2. Tata letak spiral dinamis dengan variasi rotasi horizontal dan vertikal ala Wordle.
 * 3. Skala ukuran font proporsional dengan frekuensi kemunculan kata.
 * 4. Palet warna harmonis UKDW (hijau institusi, emerald, slate, amber, terracotta).
 * 5. Interaksi hover dengan tooltip frekuensi dan klik untuk filter inline seketika.
 */
import { computed, ref, watch } from 'vue';
import AnalyticsEChart from './AnalyticsEChart.vue';
import { escapeHtml } from './analyticsChartOptions';

// Properti masukan dari komponen induk untuk sumber data dan tampilan word cloud.
const props = defineProps({
    // Array string teks mentah yang akan diekstrak menjadi kata-kata.
    texts: { type: Array, default: () => [] },
    // Array objek record responden (mengambil field jawaban_lainnya/jawaban_teks/catatan).
    records: { type: Array, default: () => [] },
    // Array kata yang sudah terformat ({ text, count, value }) jika tidak mengekstrak dari teks.
    words: { type: Array, default: () => [] },
    // Tinggi minimum kontainer visualisasi dalam piksel (dipakai saat empty state).
    height: { type: Number, default: 420 },
    // Kata yang sedang aktif terpilih untuk cross-filtering tabel rincian di bawah grafik.
    selectedWord: { type: String, default: '' },
    // Judul utama di pojok kiri atas kartu word cloud.
    title: { type: String, default: '' },
    // Subjudul/deskripsi singkat di bawah judul (opsional).
    subtitle: { type: String, default: '' },
    // Teks pesan yang tampil saat belum ada data kata untuk ditampilkan.
    emptyText: { type: String, default: 'Belum ada data teks untuk ditampilkan dalam word cloud.' },
    // Batas maksimal kata unik yang dirender di kanvas agar tidak terlalu padat.
    maxWords: { type: Number, default: 150 },
});

// Event yang dikirim ke komponen induk saat kata dipilih atau filter direset.
const emit = defineEmits(['select', 'reset']);

// State lokal kata yang dipilih dan tooltip
const activeWord = ref(props.selectedWord || '');
// Tingkat warna dibaca dari jumlah kemunculan kata dibanding kata terbanyak (`minShare`), bukan dari nomor urut,
// sehingga kata yang jumlahnya sama selalu berwarna sama.
const wordTiers = [
    { label: 'Paling dominan', color: '#1E6B37', fontWeight: 900, minShare: 0.8 },
    { label: 'Topik utama', color: '#5EBA7D', fontWeight: 900, minShare: 0.6 },
    { label: 'Frekuensi tinggi', color: '#CA8A04', fontWeight: 800, minShare: 0.4 }, // Kuning tema digelapkan agar terbaca di latar putih.
    { label: 'Sedang', color: '#EA580C', fontWeight: 700, minShare: 0.2 },
    { label: 'Rendah', color: '#B91C1C', fontWeight: 600, minShare: 0 },
];
// Referensi grafik ECharts untuk mengunduh gambar dan menyisipkannya ke laporan PDF.
const chartRef = ref(null);
// State untuk menyimpan kata kunci pencarian di toolbar word cloud.
const searchQuery = ref('');

// Menyinkronkan kata aktif lokal saat prop selectedWord berubah dari induk.
watch(() => props.selectedWord, (newVal) => {
    activeWord.value = newVal || '';
});

// Daftar stop words bahasa Indonesia & Inggris yang diabaikan dalam ekstraksi kata
const stopWords = new Set([
    // Kata sambung, preposisi, kata ganti Bahasa Indonesia
    'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'pada', 'dengan', 'ini', 'itu',
    'atau', 'karena', 'adalah', 'agar', 'bisa', 'sudah', 'saya', 'kami', 'kita',
    'mereka', 'juga', 'lebih', 'sangat', 'akan', 'ada', 'tidak', 'dapat', 'hanya',
    'dalam', 'hal', 'oleh', 'maka', 'bagi', 'tentang', 'seperti', 'sebagai', 'banyak',
    'harus', 'tetapi', 'namun', 'masih', 'belum', 'lagi', 'supaya', 'ketika', 'saat',
    'secara', 'antara', 'tanpa', 'lainnya', 'lain', 'dll', 'dsb', 'dst', 'ia', 'dia',
    'kamu', 'anda', 'kalian', 'apa', 'siapa', 'dimana', 'kapan', 'mengapa', 'bagaimana',
    'tersebut', 'setiap', 'selalu', 'sering', 'terkadang', 'jarang', 'pernah', 'selama',
    'setelah', 'sebelum', 'hingga', 'sampai', 'sejak', 'sehingga', 'meskipun', 'walaupun',
    'adanya', 'menjadi', 'merupakan', 'yaitu', 'yakni', 'ialah', 'pun', 'saja', 'hanya',
    'pula', 'tentu', 'pasti', 'agak', 'cukup', 'amat', 'terlalu', 'paling', 'kurang',
    'sedikit', 'bila', 'jika', 'kalau', 'supaya', 'biar', 'mohon', 'tolong', 'silakan',
    'baik', 'bagus', 'terima', 'kasih', 'makasih', 'halo', 'hai', 'hehe', 'ya', 'tidak',
    // Kata umum aspirasi dan pengisi kalimat yang tidak informatif
    'semoga', 'sebaiknya', 'perlu', 'semakin', 'harap', 'harapan', 'depan', 'depannya',
    'ditingkatkan', 'moga', 'hendaknya', 'seyogianya', 'tentunya', 'kiranya', 'adapun',
    // Kata umum Bahasa Inggris
    'the', 'and', 'to', 'of', 'in', 'for', 'on', 'with', 'is', 'at', 'by', 'from',
    'as', 'it', 'an', 'are', 'this', 'that', 'be', 'or', 'was', 'have', 'has', 'had',
    'not', 'but', 'what', 'all', 'were', 'when', 'we', 'there', 'can', 'so', 'said',
]);

// Helper ekstraksi kata dari array teks bebas menjadi daftar { text, count, value } terurut.
const extractWordsFromTexts = (textList) => {
    // Peta frekuensi: key = kata (lowercase), value = jumlah kemunculan.
    const frequencyMap = new Map();

    // Telusuri setiap teks jawaban responden.
    textList.forEach((raw) => {
        // Lewati jika nilai kosong atau bukan string.
        if (!raw || typeof raw !== 'string') return;

        // Bersihkan prefix opsi jika ada (misal "Lainnya: " atau "Other: ").
        let clean = raw.replace(/^(?:lainnya|other)\s*:\s*/i, ' ');
        // Ganti seluruh tanda baca/simbol selain huruf, angka, spasi, dan strip menjadi spasi, lalu kecilkan huruf.
        clean = clean.replace(/[^a-zA-Z0-9\s-]/g, ' ').toLowerCase();

        // Pecah teks per spasi menjadi token kata; ambil hanya kata >= 3 huruf dan bukan angka murni.
        const tokens = clean.split(/\s+/).filter((t) => t.length >= 3 && !/^\d+$/.test(t));

        // Hitung frekuensi setiap token yang bukan merupakan stop word.
        tokens.forEach((token) => {
            if (stopWords.has(token)) return; // Abaikan kata sambung/umum.
            const count = frequencyMap.get(token) || 0;
            frequencyMap.set(token, count + 1);
        });
    });

    // Ubah Map menjadi array objek agar mudah diurutkan.
    const list = [];
    frequencyMap.forEach((count, text) => {
        list.push({ text, count, value: count });
    });

    // Urutkan dari frekuensi kemunculan tertinggi ke terendah.
    return list.sort((a, b) => b.count - a.count);
};

// Hitung daftar kata beserta frekuensinya dari salah satu sumber: props.words, props.texts, atau props.records.
const processedWords = computed(() => {
    // Prioritas 1: Jika komponen induk sudah mengirim array kata terformat (props.words).
    if (props.words && props.words.length > 0) {
        return [...props.words].map((w) => ({
            text: w.text || w.label || w.name,
            count: Number(w.count || w.value || 1),
            value: Number(w.value || w.count || 1),
        })).sort((a, b) => b.count - a.count);
    }

    // Prioritas 2 & 3: Kumpulkan teks mentah dari props.texts atau ekstrak dari props.records.
    const allTexts = [];
    if (props.texts && props.texts.length > 0) {
        allTexts.push(...props.texts);
    } else if (props.records && props.records.length > 0) {
        props.records.forEach((r) => {
            // Ambil kolom teks yang tersedia pada record responden.
            const val = r.jawaban_lainnya || r.jawaban_teks || r.answer || r.text || r.catatan || r.jawaban_label;
            if (typeof val === 'string' && val.trim() !== '') {
                allTexts.push(val);
            }
        });
    }

    // Ekstrak dan hitung frekuensi kata dari seluruh teks terkumpul.
    return extractWordsFromTexts(allTexts);
});

// Filter kata berdasarkan kata kunci pencarian pengguna (dicari ke seluruh kata sebelum dipotong maxWords).
const filteredWords = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    // Jika kolom pencarian kosong, tampilkan kata teratas hingga batas maxWords.
    if (!q) {
        return processedWords.value.slice(0, props.maxWords);
    }
    // Jika ada kata kunci pencarian, saring kata yang mengandung substring pencarian.
    return processedWords.value.filter((w) => w.text.toLowerCase().includes(q)).slice(0, props.maxWords);
});

// Font kata; dipakai saat mengukur dan menggambar agar ukurannya sama.
const wordFontFamily = "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif";

// Hitung tata letak visual Word Cloud (koordinat X, Y, rotasi, ukuran font, dan warna tiap kata).
const layoutWords = computed(() => {
    const list = filteredWords.value;
    if (list.length === 0) return [];

    // Jumlah kata terbanyak dari semua kata, agar warna tidak berubah saat pencarian dipakai.
    const maxCount = Math.max(...processedWords.value.map((word) => word.count), 1);

    // Konteks kanvas sementara untuk mengukur lebar kata.
    const measureContext = document.createElement('canvas').getContext('2d');

    // Menyimpan kotak pembatas (bounding box) kata-kata yang sudah ditempatkan agar tidak bertabrakan.
    const placedBoxes = [];

    // Helper uji tabrakan (intersection) antara dua kotak pembatas b1 dan b2.
    const intersects = (b1, b2) => {
        return !(
            b1.x + b1.w < b2.x ||
            b1.x > b2.x + b2.w ||
            b1.y + b1.h < b2.y ||
            b1.y > b2.y + b2.h
        );
    };

    return list.map((item, index) => {
        // Ukuran huruf sebanding dengan jumlah kemunculan; ukuran akhir diperbesar atau diperkecil agar pas di kartu.
        const share = item.count / maxCount;
        const tier = wordTiers.find(({ minShare }) => share >= minShare);
        const fontSize = 16 + share * 40;
        const { fontWeight } = tier;

        // Rotasi: 80% horizontal (0°), 20% vertikal (-90° atau 90°)
        // Kata top 3 selalu horizontal agar fokus utama jelas terbaca
        let rotate = 0;
        if (index >= 3 && (index % 5 === 2 || index % 7 === 3)) {
            rotate = index % 2 === 0 ? -90 : 90;
        }

        // Dimensi kotak teks diukur dari font sebenarnya agar kata tidak saling menempel
        measureContext.font = `${fontWeight} ${fontSize}px ${wordFontFamily}`;
        const textWidth = measureContext.measureText(item.text).width + 4;
        const boxWidth = rotate === 0 ? textWidth : fontSize * 1.25;
        const boxHeight = rotate === 0 ? fontSize * 1.25 : textWidth;

        // Penempatan spiral dari tengah ke luar sampai ada tempat kosong; mendatar mengikuti bentuk kartu
        let posX = 0;
        let posY = 0;
        for (let theta = 0; ; theta += 0.3) {
            posX = Math.cos(theta) * theta * 2.4;
            posY = Math.sin(theta) * theta;
            const candidateBox = { x: posX - boxWidth / 2, y: posY - boxHeight / 2, w: boxWidth + 6, h: boxHeight + 4 };
            if (!placedBoxes.some((box) => intersects(box, candidateBox))) break;
        }

        placedBoxes.push({
            x: posX - boxWidth / 2,
            y: posY - boxHeight / 2,
            w: boxWidth + 6,
            h: boxHeight + 4,
        });

        return {
            text: item.text,
            count: item.count,
            x: posX,
            y: posY,
            boxX: posX - boxWidth / 2,
            boxY: posY - boxHeight / 2,
            boxW: boxWidth + 8,
            boxH: boxHeight + 6,
            fontSize,
            fontWeight,
            rotate,
            tier,
        };
    });
});

// Area kata dipotong pas di sekeliling kata agar memenuhi lebar kartu, juga saat katanya sedikit.
const cloudBounds = computed(() => {
    const words = layoutWords.value;
    const padding = 16;
    const left = Math.min(...words.map((word) => word.boxX)) - padding;
    const top = Math.min(...words.map((word) => word.boxY)) - padding;
    const right = Math.max(...words.map((word) => word.boxX + word.boxW)) + padding;
    const bottom = Math.max(...words.map((word) => word.boxY + word.boxH)) + padding;
    return {
        centerX: (left + right) / 2,
        centerY: (top + bottom) / 2,
        // Batas minimal mencegah satu atau dua kata menjadi terlalu besar.
        width: Math.max(right - left, 420),
        height: Math.max(bottom - top, 180),
    };
});

// Memeriksa apakah sebuah kata adalah kata yang sedang dipilih.
const isActiveWord = (word) => activeWord.value.toLowerCase() === word.text.toLowerCase();

// Menggambar satu kata: kotak area klik (sekaligus penanda kata terpilih) dan teksnya.
const renderWord = (params, api, word, bounds, isActive, isDimmed) => {
    // Lebar mengikuti grid (sisa kanan untuk legenda); tinggi memakai seluruh kanvas.
    const area = { x: params.coordSys.x, width: params.coordSys.width, y: 8, height: api.getHeight() - 16 };
    const scale = Math.min(area.width / bounds.width, area.height / bounds.height);
    const boxWidth = word.boxW * scale;
    const boxHeight = word.boxH * scale;
    return {
        type: 'group',
        x: area.x + area.width / 2 + (word.x - bounds.centerX) * scale,
        y: area.y + area.height / 2 + (word.y - bounds.centerY) * scale,
        children: [
            {
                type: 'rect',
                shape: { x: -boxWidth / 2, y: -boxHeight / 2, width: boxWidth, height: boxHeight, r: 6 },
                style: isActive ? { fill: '#ECFDF5', stroke: '#0D542B', lineWidth: 1.5 } : { fill: 'transparent' },
            },
            {
                type: 'text',
                rotation: (-word.rotate * Math.PI) / 180,
                style: {
                    text: word.text,
                    fill: word.tier.color,
                    opacity: isDimmed ? 0.3 : 1,
                    fontSize: word.fontSize * scale,
                    fontWeight: word.fontWeight,
                    fontFamily: wordFontFamily,
                    align: 'center',
                    verticalAlign: 'middle',
                },
                emphasis: { style: { opacity: 1 } },
            },
        ],
    };
};

// Keterangan warna beserta jumlah kemunculannya; tingkat yang tidak punya kata tidak ditampilkan.
const legendItems = computed(() => wordTiers.flatMap((tier) => {
    const counts = layoutWords.value.filter((word) => word.tier === tier).map((word) => word.count);
    if (counts.length === 0) return [];
    const lowest = Math.min(...counts);
    const highest = Math.max(...counts);
    return [{ label: `${tier.label}: ${lowest === highest ? lowest : `${lowest}-${highest}`} kali`, color: tier.color }];
}).reverse());

// Opsi ECharts awan kata. Legenda memakai legendItems agar bentuk dan letaknya sama dengan grafik lain.
const cloudOption = computed(() => {
    const words = layoutWords.value;
    const bounds = cloudBounds.value;
    const hasActiveWord = words.some(isActiveWord);
    return {
        animation: false,
        grid: { left: 8, right: 8, top: 8, bottom: 8 },
        xAxis: { type: 'value', min: 0, max: 1, show: false },
        yAxis: { type: 'value', min: 0, max: 1, show: false },
        tooltip: {
            trigger: 'item',
            confine: true,
            formatter: ({ dataIndex }) => {
                const word = words[dataIndex];
                return word ? `<strong>${escapeHtml(word.text)}</strong>: ${word.count} kali<br>${word.tier.label}<br>Klik kata untuk menyaring rincian responden` : '';
            },
        },
        legendItems: legendItems.value,
        series: [{
            type: 'custom',
            data: words.map((word) => ({ name: word.text, value: [0.5, 0.5, word.count] })),
            renderItem: (params, api) => {
                const word = words[params.dataIndex];
                const isActive = isActiveWord(word);
                return renderWord(params, api, word, bounds, isActive, hasActiveWord && !isActive);
            },
        }],
    };
});

// Penanganan klik kata untuk cross-filtering
const handleWordClick = ({ seriesType, dataIndex }) => {
    const word = seriesType === 'custom' ? layoutWords.value[dataIndex] : null;
    if (!word) return;
    if (activeWord.value === word.text) {
        activeWord.value = '';
        emit('reset');
    } else {
        activeWord.value = word.text;
        emit('select', word.text);
    }
};

// Method yang sama dengan AnalyticsEChart agar tombol Unduh Grafik dan Laporan PDF juga berlaku untuk awan kata.
defineExpose({
    downloadPng: (filename) => chartRef.value?.downloadPng(filename),
    getImageDataUrl: () => chartRef.value?.getImageDataUrl() ?? null,
});

</script>

<template>
    <div class="relative flex flex-col rounded-xl border border-slate-200 bg-white p-4 transition-all">
        <!-- Header Word Cloud & Toolbar -->
        <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between border-b border-slate-100 pb-3">
            <!-- Bagian kiri header: judul dan ringkasan jumlah kata yang tampil -->
            <div>
                <!-- Judul kartu jika prop title diberikan -->
                <h4 v-if="title" class="text-sm font-bold text-slate-900">{{ title }}</h4>
                <!-- Subjudul khusus jika prop subtitle diberikan -->
                <p v-if="subtitle" class="text-xs text-slate-500">{{ subtitle }}</p>
                <!-- Keterangan default jumlah kata kunci yang ditampilkan -->
                <p v-else class="text-xs text-slate-500">
                    Menampilkan <strong class="text-slate-800">{{ layoutWords.length }}</strong> kata kunci paling sering muncul (ukuran proporsional frekuensi).
                </p>
            </div>

            <!-- Toolbar pencarian kata; kata terpilih tampil di kotak fokus milik komponen induk -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Kotak input pencarian kata kunci di dalam Word Cloud -->
                <div class="relative">
                    <!-- Input teks dengan border fokus hijau UKDW (#0D542B) -->
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari kata kunci..."
                        class="w-36 sm:w-44 rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-800 placeholder-slate-400 outline-none focus:border-[#0D542B] focus:bg-white focus:ring-1 focus:ring-[#0D542B]"
                    />
                    <!-- Tombol hapus isi pencarian saat searchQuery tidak kosong -->
                    <button
                        v-if="searchQuery"
                        type="button"
                        class="absolute right-2 top-1 text-xs text-slate-400 hover:text-slate-600 cursor-pointer"
                        @click="searchQuery = ''"
                    >
                        ×
                    </button>
                </div>
            </div>
        </div>

        <!-- Awan kata ECharts; keterangan warna ada di kanan kanvas seperti grafik lain -->
        <AnalyticsEChart
            v-if="layoutWords.length > 0"
            ref="chartRef"
            :option="cloudOption"
            :height="height"
            :aria-label="title || 'Word cloud jawaban responden'"
            @select="handleWordClick"
        />

        <!-- Empty State HANYA jika tidak ada data kata yang valid -->
        <div v-else class="flex flex-col items-center justify-center p-10 text-center rounded-lg bg-slate-50 border border-dashed border-slate-200" :style="{ minHeight: `${height}px` }">
            <p class="text-sm font-semibold text-slate-700">{{ emptyText }}</p>
            <p class="mt-1 text-xs text-slate-500">Kata kunci akan otomatis terbentang ketika responden mengisi opsi ini.</p>
        </div>

        <!-- Keterangan Interaksi -->
        <div class="mt-3 flex flex-col gap-2 border-t border-slate-100 pt-2.5 text-[11px] text-slate-500">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span v-if="activeWord" class="font-bold text-[#0D542B]">
                    Menyaring respon yang memuat kata "{{ activeWord }}"
                </span>
            </div>
            <div class="text-[10px] text-slate-400">
                Tip: Klik kata dalam Word Cloud untuk menyaring langsung tabel rincian responden di bawahnya.
            </div>
        </div>
    </div>
</template>
