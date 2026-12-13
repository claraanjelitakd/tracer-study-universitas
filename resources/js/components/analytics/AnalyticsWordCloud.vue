<script setup>
/**
 * Komponen Visualisasi Word Cloud Interaktif (Tag/Wordle Cloud).
 *
 * Mengolah sekumpulan teks bebas (jawaban terbuka, opsi lainnya, aspirasi, saran)
 * menjadi awan kata dinamis berbasis SVG vektor resolusi tinggi.
 *
 * Fitur Utama:
 * 1. Ekstraksi otomatis kata kunci & eliminasi stop words bahasa Indonesia & Inggris.
 * 2. Tata letak spiral dinamis dengan variasi rotasi horizontal dan vertikal ala Wordle.
 * 3. Skala ukuran font proporsional dengan frekuensi kemunculan kata.
 * 4. Palet warna harmonis UKDW (hijau institusi, emerald, slate, amber, terracotta).
 * 5. Interaksi hover dengan tooltip frekuensi dan klik untuk filter inline seketika.
 */
import { computed, ref, watch } from 'vue';

// Properti masukan dari komponen induk untuk sumber data dan tampilan word cloud.
const props = defineProps({
    // Array string teks mentah yang akan diekstrak menjadi kata-kata.
    texts: { type: Array, default: () => [] },
    // Array objek record responden (mengambil field jawaban_lainnya/jawaban_teks/catatan).
    records: { type: Array, default: () => [] },
    // Array kata yang sudah terformat ({ text, count, value }) jika tidak mengekstrak dari teks.
    words: { type: Array, default: () => [] },
    // Tinggi minimum kontainer visualisasi dalam piksel (dipakai saat empty state).
    height: { type: Number, default: 380 },
    // Kata yang sedang aktif terpilih untuk cross-filtering tabel rincian di bawah grafik.
    selectedWord: { type: String, default: '' },
    // Judul utama di pojok kiri atas kartu word cloud.
    title: { type: String, default: '' },
    // Subjudul/deskripsi singkat di bawah judul (opsional).
    subtitle: { type: String, default: '' },
    // Teks pesan yang tampil saat belum ada data kata untuk ditampilkan.
    emptyText: { type: String, default: 'Belum ada data teks untuk ditampilkan dalam word cloud.' },
    // Batas maksimal kata unik yang dirender di kanvas SVG agar tidak terlalu padat.
    maxWords: { type: Number, default: 150 },
});

// Event yang dikirim ke komponen induk saat kata dipilih atau filter direset.
const emit = defineEmits(['select', 'reset']);

// State lokal kata yang dipilih dan tooltip
const activeWord = ref(props.selectedWord || '');
// State untuk menyimpan kata yang sedang disorot kursor.
const hoveredWord = ref(null);
// State untuk menyimpan posisi koordinat tooltip word cloud.
const tooltipPos = ref({ x: 0, y: 0 });
// Referensi elemen DOM pembungkus word cloud untuk menghitung posisi tooltip.
const containerRef = ref(null);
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

// Palet warna harmonis UKDW (berakar pada hijau UKDW #0D542B dan aksen penyeimbang hangat)
const palette = [
    '#0D542B', // Hijau Institusi Utama
    '#15803D', // Hijau Daun
    '#059669', // Emerald
    '#D97706', // Amber Emas
    '#B45309', // Amber Tua
    '#C2410C', // Oranye Terracotta
    '#334155', // Slate Tegas
    '#0E7490', // Teal Dalam
    '#1E6B37', // Hijau Lumut
    '#475569', // Slate Netral
];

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

// Hitung tata letak visual Word Cloud (koordinat X, Y, rotasi, ukuran font, dan warna tiap kata).
const layoutWords = computed(() => {
    const list = filteredWords.value;
    if (list.length === 0) return [];

    // Dimensi virtual kanvas SVG (viewBox 800x400) beserta titik tengahnya.
    const width = 800;
    const height = 400;
    const centerX = width / 2;
    const centerY = height / 2;

    // Frekuensi tertinggi dan terendah untuk normalisasi rasio ukuran font (0 s.d. 1).
    const maxCount = Math.max(...list.map((w) => w.count), 1);
    const minCount = Math.min(...list.map((w) => w.count), 1);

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
        // Rentang ukuran font kontras & pembeda visual tajam sesuai permintaan:
        // Semakin banyak frekuensinya -> semakin BESAR dan TEBAL (hingga 62px, font-black 900)
        // Semakin sedikit frekuensinya -> semakin KECIL dan LEMBUT (11px - 14px, font-medium 500)
        const ratio = maxCount === minCount ? 1 : (item.count - minCount) / (maxCount - minCount);

        let fontSize;
        let fontWeight;
        let color;
        let tierLabel;

        if (index === 0) {
            // Peringkat 1 (paling dominan): tampil paling besar di tengah kanvas.
            fontSize = Math.min(62, Math.max(48, Math.round(48 + ratio * 14))); // Ukuran 48px-62px.
            fontWeight = '900';
            color = '#0D542B'; // Warna teks: Hijau UKDW Primer Sangat Tegas.
            tierLabel = 'Topik Paling Dominan'; // Label tier pada tooltip.
        } else if (index < 3) {
            // Peringkat 2 - 3: topik utama dengan ukuran besar & warna kontras.
            fontSize = Math.min(46, Math.max(34, Math.round(34 + ratio * 12))); // Ukuran 34px-46px.
            fontWeight = '900';
            color = index === 1 ? '#C2410C' : '#15803D'; // Peringkat 2 Terracotta (#C2410C), peringkat 3 Hijau Daun (#15803D).
            tierLabel = 'Topik Utama'; // Label tier pada tooltip.
        } else if (index < 8) {
            // Peringkat 4 - 7: frekuensi tinggi dengan variasi warna aksen hangat & sejuk.
            fontSize = Math.round(24 + Math.pow(ratio, 1.1) * 10); // Ukuran 24px - 34px.
            fontWeight = '800';
            color = ['#D97706', '#0E7490', '#0D542B', '#B45309', '#059669'][index % 5]; // Amber, Teal, Hijau UKDW, Amber Tua, Emerald.
            tierLabel = 'Frekuensi Tinggi'; // Label tier pada tooltip.
        } else if (index < 20) {
            // Peringkat 8 - 19: frekuensi sedang dengan warna slate & hijau gelap.
            fontSize = Math.round(15 + Math.pow(ratio, 1.4) * 7); // Ukuran 15px - 21px.
            fontWeight = '700';
            color = ['#334155', '#475569', '#166534', '#9A3412', '#0F766E'][index % 5]; // Slate gelap, Slate netral, Hijau tua, Cokelat tua, Teal.
            tierLabel = 'Frekuensi Sedang'; // Label tier pada tooltip.
        } else {
            // Peringkat 20 ke atas (frekuensi sedikit: 1 - 2 responden): ukuran kecil & warna netral lembut.
            fontSize = Math.round(11 + Math.pow(ratio, 1.8) * 3); // Ukuran 11px - 13px.
            fontWeight = '500';
            color = ['#64748B', '#94A3B8', '#78716C', '#6B7280'][index % 4]; // Variasi abu-abu slate netral.
            tierLabel = 'Frekuensi Rendah'; // Label tier pada tooltip.
        }

        // Rotasi: 80% horizontal (0°), 20% vertikal (-90° atau 90°)
        // Kata top 3 selalu horizontal agar fokus utama jelas terbaca
        let rotate = 0;
        if (index >= 3 && (index % 5 === 2 || index % 7 === 3)) {
            rotate = index % 2 === 0 ? -90 : 90;
        }

        // Estimasi dimensi kotak teks berdasarkan panjang kata dan ukuran font
        const textLen = item.text.length;
        const approxCharWidth = fontSize * 0.58;
        const boxWidth = rotate === 0 ? textLen * approxCharWidth : fontSize * 1.25;
        const boxHeight = rotate === 0 ? fontSize * 1.25 : textLen * approxCharWidth;

        // Penempatan spiral Archimedes (r = a * theta)
        let posX = centerX;
        let posY = centerY;
        let placed = false;

        if (index === 0) {
            posX = centerX;
            posY = centerY;
            placed = true;
        } else {
            const step = 0.38;
            const spiralGrowth = 3.6;
            let theta = (index * 1.35) % (Math.PI * 2);
            let radius = 10;

            const marginX = 20;
            const marginY = 18;

            for (let stepIdx = 0; stepIdx < 450; stepIdx++) {
                radius = spiralGrowth * theta;
                // Sedikit elips mendatar agar sesuai proporsi layar (16:9 / 2:1)
                const currentX = centerX + Math.cos(theta) * radius * 1.35;
                const currentY = centerY + Math.sin(theta) * radius * 0.85;

                const candidateBox = {
                    x: currentX - boxWidth / 2,
                    y: currentY - boxHeight / 2,
                    w: boxWidth + 6,
                    h: boxHeight + 4,
                };

                // Pastikan berada di dalam batas kanvas yang aman tanpa terpotong
                const insideBounds =
                    candidateBox.x >= marginX &&
                    candidateBox.x + candidateBox.w <= width - marginX &&
                    candidateBox.y >= marginY &&
                    candidateBox.y + candidateBox.h <= height - marginY;

                if (insideBounds) {
                    const hasCollision = placedBoxes.some((box) => intersects(box, candidateBox));
                    if (!hasCollision) {
                        posX = currentX;
                        posY = currentY;
                        placed = true;
                        break;
                    }
                }

                theta += step;
            }
        }

        // Jika spiral penuh, posisikan dengan offset deterministik yang dijamin aman di dalam batas kanvas
        if (!placed) {
            const angle = (index / list.length) * Math.PI * 2;
            const halfW = boxWidth / 2 + 18;
            const halfH = boxHeight / 2 + 15;
            const maxRadiusX = Math.max(40, centerX - halfW);
            const maxRadiusY = Math.max(30, centerY - halfH);
            const rRatio = 0.45 + ((index % 6) * 0.08);

            posX = Math.min(width - halfW, Math.max(halfW, centerX + Math.cos(angle) * (maxRadiusX * rRatio)));
            posY = Math.min(height - halfH, Math.max(halfH, centerY + Math.sin(angle) * (maxRadiusY * rRatio)));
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
            color,
            tierLabel,
            isTop: index < 5,
        };
    });
});

// Penanganan hover kata untuk menampilkan tooltip presisi anti-potong
const handleWordHover = (event, word) => {
    hoveredWord.value = word;
    if (containerRef.value) {
        const rect = containerRef.value.getBoundingClientRect();
        const rawX = event.clientX - rect.left;
        const rawY = event.clientY - rect.top;

        // Cegah tooltip terpotong di tepi kiri/kanan kartu
        const clampedX = Math.min(rect.width - 130, Math.max(130, rawX));

        // Auto-flip: Jika kursor berada di 75px teratas kartu, tampilkan tooltip di bawah kursor
        // Jika kursor berada lebih ke bawah, tampilkan di atas kursor
        const isNearTop = rawY < 75;

        tooltipPos.value = {
            x: clampedX,
            y: isNearTop ? rawY + 18 : rawY - 12,
            placement: isNearTop ? 'bottom' : 'top',
        };
    }
};

// Menghapus status sorotan kata saat kursor meninggalkan elemen teks.
const handleWordLeave = () => {
    hoveredWord.value = null;
};

// Penanganan klik kata untuk cross-filtering
const handleWordClick = (word) => {
    if (activeWord.value === word.text) {
        activeWord.value = '';
        emit('reset');
    } else {
        activeWord.value = word.text;
        emit('select', word.text);
    }
};

// Reset seleksi kata
const resetWordFilter = () => {
    activeWord.value = '';
    emit('reset');
};
</script>

<template>
    <div ref="containerRef" class="relative flex flex-col rounded-xl border border-slate-200 bg-white p-4 transition-all">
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

            <!-- Toolbar Pencarian Kata & Indikator Kata Aktif di pojok kanan header -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Pill indikator kata yang sedang diklik (latar hijau muda emerald-50, teks hijau UKDW #0D542B) -->
                <div v-if="activeWord" class="flex items-center gap-1.5 rounded-md border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-xs">
                    <span class="text-slate-600">Kata terpilih:</span>
                    <strong class="text-[#0D542B] font-bold">{{ activeWord }}</strong>
                    <!-- Tombol silang (x) untuk menghapus filter kata aktif -->
                    <button
                        type="button"
                        class="ml-1 text-slate-400 hover:text-slate-700 font-bold cursor-pointer"
                        title="Hapus filter kata"
                        @click="resetWordFilter"
                    >
                        ×
                    </button>
                </div>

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

        <!-- Kanvas SVG Word Cloud (Bebas overflow-hidden agar elemen SVG & margin tidak terpotong) -->
        <div v-if="layoutWords.length > 0" class="relative w-full flex items-center justify-center bg-radial from-slate-50/60 to-transparent rounded-lg">
            <svg
                viewBox="0 0 800 400"
                class="w-full h-auto select-none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <!-- Render Tiap Kata dengan Hit Target Stabil Bebas Jitter -->
                <g
                    v-for="word in layoutWords"
                    :key="word.text"
                    class="cursor-pointer word-cloud-group"
                    @mouseenter="handleWordHover($event, word)"
                    @mouseleave="handleWordLeave"
                    @click="handleWordClick(word)"
                >
                    <!-- Background Pill Saat Kata Aktif Dipilih -->
                    <rect
                        v-if="activeWord && activeWord.toLowerCase() === word.text.toLowerCase()"
                        :x="word.boxX"
                        :y="word.boxY"
                        :width="word.boxW"
                        :height="word.boxH"
                        rx="6"
                        ry="6"
                        fill="#ECFDF5"
                        stroke="#0D542B"
                        stroke-width="1.5"
                    />

                    <!-- Hit-Box Transparan untuk Target Klik yang Stabil (Mencegah Kursor Keluar-Masuk Antarhuruf) -->
                    <rect
                        :x="word.boxX"
                        :y="word.boxY"
                        :width="word.boxW"
                        :height="word.boxH"
                        fill="transparent"
                    />

                    <!-- Elemen Teks Vektor Statis (Bebas dari Lonjakan Ukuran Font/Transform) -->
                    <text
                        :x="word.x"
                        :y="word.y"
                        :font-size="word.fontSize"
                        :fill="word.color"
                        :transform="word.rotate !== 0 ? `rotate(${word.rotate}, ${word.x}, ${word.y})` : undefined"
                        text-anchor="middle"
                        dominant-baseline="central"
                        font-family="system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif"
                        :font-weight="word.fontWeight"
                        :letter-spacing="word.isTop ? '-0.5px' : '0'"
                        class="transition-opacity duration-150 select-none"
                        :class="[
                            activeWord && activeWord.toLowerCase() === word.text.toLowerCase()
                                ? 'opacity-100'
                                : activeWord
                                ? 'opacity-30 hover:opacity-90'
                                : 'opacity-90 hover:opacity-100'
                        ]"
                    >
                        {{ word.text }}
                    </text>
                </g>
            </svg>
        </div>

        <!-- Empty State HANYA jika tidak ada data kata yang valid -->
        <div v-else class="flex flex-col items-center justify-center p-10 text-center rounded-lg bg-slate-50 border border-dashed border-slate-200" :style="{ minHeight: `${height}px` }">
            <p class="text-sm font-semibold text-slate-700">{{ emptyText }}</p>
            <p class="mt-1 text-xs text-slate-500">Kata kunci akan otomatis terbentang ketika responden mengisi opsi ini.</p>
        </div>

        <!-- Tooltip Interaktif Hover di Level Kartu (latar gelap slate-900, teks putih, mendukung auto-flip atas/bawah) -->
        <div
            v-if="hoveredWord"
            class="pointer-events-none absolute z-50 -translate-x-1/2 rounded-md border border-slate-700 bg-slate-900/95 px-2.5 py-1.5 text-xs text-white shadow-xl backdrop-blur-xs transition-opacity duration-150"
            :class="tooltipPos.placement === 'top' ? '-translate-y-full' : ''"
            :style="{ left: `${tooltipPos.x}px`, top: `${tooltipPos.y}px` }"
        >
            <!-- Baris pertama tooltip: nama kata, badge jumlah kemunculan, dan label tier -->
            <div class="font-bold flex items-center gap-1.5">
                <span>{{ hoveredWord.text }}</span>
                <!-- Badge frekuensi kemunculan kata berwarna emerald -->
                <span class="rounded bg-emerald-500/30 px-1.5 py-0.5 text-[10px] text-emerald-300 font-extrabold">
                    {{ hoveredWord.count }} kali
                </span>
                <!-- Label tingkatan frekuensi (Dominan / Utama / Tinggi / Sedang / Rendah) -->
                <span class="text-[10px] text-slate-300 font-normal">({{ hoveredWord.tierLabel }})</span>
            </div>
            <!-- Baris kedua tooltip: petunjuk interaksi klik -->
            <div class="text-[10px] text-slate-400 mt-0.5">Klik kata untuk memfilter rincian responden</div>
        </div>

        <!-- Legenda Pembeda Skala Frekuensi & Keterangan Interaksi -->
        <div class="mt-3 flex flex-col gap-2 border-t border-slate-100 pt-2.5 text-[11px] text-slate-500">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <!-- Legenda Skala Ukuran & Warna pada bagian bawah kartu Word Cloud -->
                <div class="flex flex-wrap items-center gap-3">
                    <!-- Label judul legenda pembeda ukuran -->
                    <span class="font-medium text-slate-600">Pembeda Ukuran:</span>
                    <!-- Kotak indikator warna hijau UKDW (#0D542B) untuk kata paling dominan -->
                    <div class="flex items-center gap-1">
                        <span class="inline-block h-3 w-3 rounded-xs bg-[#0D542B]"></span>
                        <span class="text-[10px] font-bold text-slate-700">Dominan (Paling Besar)</span>
                    </div>
                    <!-- Kotak indikator warna terracotta (#C2410C) untuk topik utama -->
                    <div class="flex items-center gap-1">
                        <span class="inline-block h-2.5 w-2.5 rounded-xs bg-[#C2410C]"></span>
                        <span class="text-[10px] font-semibold text-slate-700">Topik Utama</span>
                    </div>
                    <!-- Kotak indikator warna teal (#0E7490) untuk frekuensi sedang -->
                    <div class="flex items-center gap-1">
                        <span class="inline-block h-2 w-2 rounded-xs bg-[#0E7490]"></span>
                        <span class="text-[10px] text-slate-600">Sedang</span>
                    </div>
                    <!-- Kotak indikator warna slate (#94A3B8) untuk frekuensi rendah -->
                    <div class="flex items-center gap-1">
                        <span class="inline-block h-1.5 w-1.5 rounded-xs bg-[#94A3B8]"></span>
                        <span class="text-[10px] text-slate-500">Rendah (Paling Kecil)</span>
                    </div>
                </div>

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

<style scoped>
/* Mencegah teks kata di dalam SVG ikut terblok/terseleksi saat user mengklik cepat */
.word-cloud-group {
    user-select: none;
}
/* Memastikan kata yang disorot kursor tampil dengan opasitas penuh 100% */
.word-cloud-group:hover text {
    opacity: 1;
}
</style>

