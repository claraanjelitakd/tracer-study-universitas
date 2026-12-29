/**
 * Factory opsi Apache ECharts untuk seluruh indikator Grafik Universitas.
 *
 * Mengimplementasikan visualisasi data flat, bersih, tanpa tekstur decal,
 * mendukung satu warna kohesif untuk metrik sejenis, grafik garis perbandingan
 * gap sesuai laporan resmi Tracer Study, serta kontrak data tabel terintegrasi
 * (Grafik | Data) untuk setiap visualisasi.
 */

// ATURAN WARNA BERSAMA (grafik universitas, prodi, dan atasan), mengikuti grafik Keselarasan Bidang:
// - Data tunggal, capaian baik, atau skala 5 : hijau tua.
// - Skala 4 (baik)                          : hijau muda.
// - Menengah atau skala 3                   : kuning.
// - Skala 2 (kurang)                        : oranye.
// - Kurang, di bawah target, atau skala 1   : merah.
// - Belum ada data, belum mengisi, lainnya  : abu-abu.
// - Kategori lain (mis. jenis tempat kerja) : lima warna yang sama (analyticsPalette).
// - Peta panas jumlah atau proporsi         : hijau muda ke hijau tua (analyticsSequentialPalette).
// Komponen grafik mengambil warna dari sini, bukan menentukan sendiri.
export const analyticsColors = {
    green: '#1E6B37',      // Hijau primer UKDW (digunakan untuk batang utama & capaian terpenuhi).
    greenMid: '#2F7D4A',   // Hijau sedang (seri pembanding ke-2).
    greenSoft: '#5EBA7D',  // Hijau lembut (seri pembanding ke-3).
    greenPale: '#B7D7C0',  // Hijau pucat (seri pembanding ke-4).
    greenMist: '#DCEBE0',  // Hijau kabut sangat muda (seri ke-5 / latar ringan).
    white: '#FFFFFF',      // Putih bersih (latar kanvas grafik & tooltip).
    scaleOne: '#B91C1C',   // Merah tegas (Skala 1: Tidak Sama Sekali / Sangat Kurang / Di bawah target).
    scaleTwo: '#EA580C',   // Oranye (Skala 2: Kurang).
    scaleThree: '#FACC15', // Kuning (Skala 3: Cukup / Menengah).
    scaleFour: '#5EBA7D',  // Hijau muda (Skala 4: Baik / Besar).
    scaleFive: '#1E6B37',  // Hijau tua (Skala 5: Sangat Baik / Sangat Besar).
    empty: '#CBD5E1',      // Abu-abu (belum ada data, belum mengisi, lainnya).
    text: '#334155',       // Slate gelap (warna teks label sumbu & legenda).
    textStrong: '#0F172A', // Slate sangat gelap (warna judul & teks utama tooltip).
    grid: 'rgba(13, 84, 43, 0.14)', // Garis bantu grid hijau transparan 14%.
    axis: 'rgba(13, 84, 43, 0.36)', // Garis sumbu utama hijau transparan 36%.
};

// Palet khusus komposisi biner (2 kategori): hijau UKDW untuk terpenuhi dan abu-abu slate untuk sisa/belum.
export const responseRatePalette = [analyticsColors.scaleFive, analyticsColors.empty];

// Urutan warna seri untuk grafik dengan dua atau lebih kategori: lima warna tema dari hijau tua ke merah.
export const analyticsPalette = [
    analyticsColors.scaleFive,
    analyticsColors.scaleFour,
    analyticsColors.scaleThree,
    analyticsColors.scaleTwo,
    analyticsColors.scaleOne,
];

// Urutan warna ordinal skala 1-5 sesuai standar distribusi penilaian alumni & atasan.
export const analyticsScalePalette = [
    analyticsColors.scaleOne,   // Skala 1: Tidak Sama Sekali / Sangat Kurang.
    analyticsColors.scaleTwo,   // Skala 2: Kurang.
    analyticsColors.scaleThree, // Skala 3: Cukup.
    analyticsColors.scaleFour,  // Skala 4: Besar / Baik.
    analyticsColors.scaleFive,  // Skala 5: Sangat Besar / Sangat Baik.
];

// Gradasi peta panas untuk jumlah atau proporsi: makin tua makin banyak. Tanpa merah karena sedikit bukan berarti kurang baik.
export const analyticsSequentialPalette = ['#EAF2EC', '#B7D7C0', '#5EBA7D', '#2F7D4A', '#1E6B37'];

// Kamus pusat nama tipe grafik agar label tampilan tidak bergantung pada nama key view.
export const analyticsChartTypes = Object.freeze({
    horizontal_bar: 'Diagram Batang Horizontal',
    stacked_horizontal: 'Diagram Batang Bertumpuk Horizontal',
    stacked_horizontal_100: 'Diagram Batang Bertumpuk 100% Horizontal',
    stacked_vertical: 'Diagram Kolom Bertumpuk',
    grouped_bar: 'Diagram Batang Berkelompok',
    diverging_bar: 'Diagram Batang Divergen',
    line: 'Diagram Garis',
    median_line: 'Diagram Garis Median',
    quartile_line: 'Diagram Garis Kuartil dan Median',
    percentage_line: 'Diagram Garis Persentase',
    comparison_line: 'Diagram Garis Perbandingan',
    radar: 'Diagram Radar',
    donut: 'Diagram Donat',
    heatmap: 'Peta Panas',
    sankey: 'Diagram Aliran Sankey',
    treemap: 'Treemap',
    funnel: 'Diagram Corong',
    boxplot: 'Diagram Box Plot',
    histogram: 'Histogram Distribusi',
    cumulative: 'Kurva Kumulatif',
    scatter: 'Diagram Sebar',
    bullet: 'Diagram Bullet',
    dumbbell: 'Diagram Dumbbell',
    combo_bar_line: 'Diagram Kombinasi Batang dan Garis',
    map: 'Peta Geografis Interaktif',
    table: 'Tabel Data Detail',
    word_cloud: 'Awan Kata (Word Cloud)',
});

// Alasan pemilihan grafik disimpan bersama kamus tipe agar narasi tetap konsisten.
export const analyticsChartTypeReasons = Object.freeze({
    horizontal_bar: 'Dipilih untuk membandingkan jumlah atau persentase kategori secara langsung dari satu baseline horizontal.',
    stacked_horizontal: 'Dipilih untuk membandingkan dua status jumlah pada setiap program studi tanpa menghilangkan total responden.',
    stacked_horizontal_100: 'Dipilih untuk membandingkan komposisi kategori dalam total 100% pada setiap program studi.',
    stacked_vertical: 'Dipilih untuk membandingkan beberapa fase dalam batang vertikal dengan pembagian kategori yang konsisten.',
    grouped_bar: 'Dipilih untuk membandingkan dua atau lebih jumlah pada kategori yang sama secara berdampingan.',
    diverging_bar: 'Dipilih untuk memperjelas perbedaan kategori yang berada di dua sisi titik acuan.',
    line: 'Dipilih untuk membaca perubahan nilai antar kategori dalam urutan yang jelas.',
    median_line: 'Dipilih untuk membandingkan nilai median antar kategori tanpa terpengaruh pencilan.',
    quartile_line: 'Dipilih untuk menunjukkan median sekaligus rentang kuartil pada setiap program studi.',
    percentage_line: 'Dipilih untuk membandingkan persentase capaian antar program studi dalam urutan yang jelas.',
    comparison_line: 'Dipilih untuk membandingkan dua seri nilai pada dimensi yang sama.',
    radar: 'Dipilih untuk melihat profil beberapa dimensi sekaligus dalam satu skala.',
    donut: 'Dipilih untuk membaca proporsi kategori terhadap keseluruhan responden secara cepat.',
    heatmap: 'Dipilih untuk menemukan pola intensitas antar program studi dan kategori melalui warna sel.',
    sankey: 'Dipilih untuk memperlihatkan aliran hubungan dari program studi ke kategori tujuan.',
    treemap: 'Dipilih untuk membandingkan besaran kategori melalui luas area yang proporsional.',
    funnel: 'Dipilih untuk memperlihatkan penyusutan jumlah pada setiap tahap proses.',
    boxplot: 'Dipilih untuk melihat median, kuartil, sebaran, dan pencilan dalam satu tampilan ringkas.',
    histogram: 'Dipilih untuk melihat konsentrasi frekuensi data pada setiap rentang nilai.',
    cumulative: 'Dipilih untuk menunjukkan akumulasi persentase alumni dari waktu ke waktu.',
    scatter: 'Dipilih untuk melihat hubungan dua variabel pada tingkat responden individual.',
    bullet: 'Dipilih untuk membandingkan capaian terhadap ambang atau target yang telah ditentukan.',
    dumbbell: 'Dipilih untuk menonjolkan jarak antara dua nilai pada setiap kategori.',
    combo_bar_line: 'Dipilih untuk melihat dua ukuran batang dan satu ukuran gap dalam satu tampilan terpadu.',
    map: 'Dipilih untuk memperlihatkan lokasi geografis penempatan alumni dan mendukung penyaringan berbasis wilayah.',
    table: 'Dipilih sebagai tabel detail karena data individu perlu ditampilkan dalam bentuk baris yang dapat ditelusuri.',
    word_cloud: 'Dipilih untuk memetakan frekuensi kata kunci dan topik yang paling sering muncul dari isian terbuka responden secara visual dan intuitif.',
});

// Preset grid bersama menjaga margin dan ruang label tetap seragam antar tipe grafik.
// Kalau mau ubah jarak margin standar kiri/kanan/atas/bawah grafik, edit angka di objek ini.
export const analyticsChartGrids = Object.freeze({
    standard: { left: 40, right: 32, top: 24, bottom: 40, containLabel: true }, // Margin standar grafik umum.
    category_x: { left: 40, right: 32, top: 24, bottom: 72, containLabel: true }, // Margin bawah lebih lebar (72px) untuk label sumbu X yang miring.
    category_y: { left: 40, right: 32, top: 24, bottom: 40, containLabel: true }, // Margin standar untuk kategori di sumbu Y.
    stacked_horizontal: { left: 40, right: 32, top: 24, bottom: 56, containLabel: true }, // Margin batang bertumpuk horizontal.
    stacked_vertical: { left: 40, right: 32, top: 24, bottom: 72, containLabel: true }, // Margin batang bertumpuk vertikal.
    heatmap: { left: 56, right: 24, top: 24, bottom: 88, containLabel: true }, // Margin bawah ekstra (88px) agar visualMap heatmap tidak menabrak sumbu X.
});

// Menghasilkan grid baru dari preset agar override lokal tidak mengubah preset pusat.
export const getAnalyticsChartGrid = (preset = 'standard', overrides = {}) => ({
    ...(analyticsChartGrids[preset] || analyticsChartGrids.standard), // Salin preset grid sesuai nama tipe.
    ...overrides, // Timpa dengan margin khusus jika grafik memintanya.
    containLabel: true, // Pastikan label sumbu selalu dihitung masuk ke dalam area kanvas.
});

// Menghasilkan tinggi standar berdasarkan tipe grafik dan jumlah kategori yang ditampilkan.
// Kalau mau ubah batas tinggi minimal/maksimal kanvas grafik per tipe, edit angka di fungsi ini.
export const getAnalyticsChartHeight = (chartType = 'standard', itemCount = 0) => {
    const count = Math.max(0, Number(itemCount) || 0); // Pastikan jumlah item minimal 0.
    if (chartType === 'heatmap') return Math.max(360, Math.min(count * 34 + 140, 580)); // Tinggi heatmap: 360px - 580px.
    if (chartType === 'stacked_horizontal_100') return Math.max(380, Math.min(count * 44 + 110, 760)); // Tinggi stacked 100%: 380px - 760px.
    if (chartType === 'horizontal_bar') return Math.max(360, Math.min(count * 44 + 90, 760)); // Tinggi batang horizontal: 360px - 760px.
    if (chartType === 'stacked_vertical') return 420; // Tinggi tetap stacked vertikal 420px.
    if (chartType === 'word_cloud') return 420; // Tinggi tetap word cloud 420px.
    return 400; // Tinggi bawaan untuk tipe grafik lainnya.
};

// Format angka Indonesia untuk label, tooltip, dan sumbu.
export const formatNumber = (value, digits = 1) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: digits });

// Format persentase standar dengan simbol persen.
export const formatPercentage = (value, digits = 1) => `${formatNumber(value, digits)}%`;

// Persentase di kartu informasi: dibulatkan biasa tanpa koma (48,3 menjadi 48%; 48,5 menjadi 49%).
export const formatCardPercentage = (value) => `${formatNumber(Math.round(Number(value || 0)) || 0, 0)}%`; // `|| 0` mencegah tampilan "-0".

// Keterangan kecil di bawah persentase kartu, misalnya "Dibulatkan dari 48,3%". Kosong jika angkanya memang sudah bulat.
export const cardRoundingNote = (value) => {
    const number = Number(value || 0);
    const rounded = Math.round(number);
    // Cukup satu angka di belakang koma; ditambah hanya jika menyesatkan (48,46 jangan tertulis 48,5 sementara kartunya 48%).
    const digits = [1, 2, 3].find((digit) => Math.round(Number(number.toFixed(digit))) === rounded) ?? 3;
    const exact = formatNumber(number, digits);
    return exact === formatNumber(rounded, 0) ? '' : `Dibulatkan dari ${exact}%`;
};

// Format rupiah ringkas untuk sumbu dan label grafik.
export const formatCompactCurrency = (value) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    notation: 'compact',
    maximumFractionDigits: 1,
}).format(Number(value || 0));

// Format rupiah penuh untuk tabel ringkasan data.
export const formatFullCurrency = (value) => value === null || value === undefined || value === ''
    ? '-'
    : new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value || 0));

// Escape teks agar tidak dirender sebagai markup HTML pada tooltip.
export const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

// Label seri mendukung kontrak kategori, prodi, dan provinsi.
export const seriesLabel = (item) => item?.label || item?.nama_prodi || item?.province_name || item?.key || 'Tanpa label';

// Nilai metrik utama menyesuaikan tipe indikator.
export const seriesMetric = (item, type = '') => {
    if (type === 'learning_methods') return Number(item?.score || 0);
    if (type === 'application_pipeline') return Number(item?.median || 0);
    if (type === 'competency') return Number(item?.gap || 0);
    if (type === 'response_rate') return Number(item?.response_rate || 0);

    return Number(item?.count ?? item?.respondents ?? item?.population ?? 0);
};

// Kategori record dipakai bersama oleh bar, heatmap, dan tabel data.
export const recordCategory = (record) => record?.answer || record?.status || record?.comparison || record?.method || record?.competency || record?.kode_pertanyaan || 'Tanpa kategori';

// Perhitungan median numerik dari daftar nilai.
export const calculateMedian = (values) => {
    if (!values || !values.length) return 0;
    const sorted = [...values].filter(Number.isFinite).sort((a, b) => a - b);
    if (!sorted.length) return 0;
    const mid = Math.floor(sorted.length / 2);
    return sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
};

// Pengelompokan record per program studi untuk metrik median dan jumlah sampel n.
export const getProdiMedians = (records, valueKey) => {
    const prodiMap = new Map();
    records.forEach((record) => {
        const prodi = record.nama_prodi || 'Tanpa prodi';
        const val = Number(record[valueKey]);
        if (Number.isFinite(val)) {
            if (!prodiMap.has(prodi)) prodiMap.set(prodi, []);
            prodiMap.get(prodi).push(val);
        }
    });

    return [...prodiMap.entries()]
        .map(([prodi, vals]) => ({
            prodi,
            count: vals.length,
            median: Number(calculateMedian(vals).toFixed(1)),
        }))
        .filter((item) => item.count > 0)
        .sort((left, right) => right.median - left.median || right.count - left.count);
};

// Opsi dasar ECharts dengan decal dinonaktifkan dan animasi halus agar tampilan seragam di semua grafik.
// Kalau mau ubah font, durasi animasi, atau gaya tooltip global, edit di fungsi baseOption ini.
export const baseOption = (validResponses = 0) => ({
    color: analyticsPalette, // Palet warna bawaan jika seri tidak mendefinisikan warna sendiri.
    aria: { enabled: true, decal: { show: false } }, // Aksesibilitas aktif, pola garis/decal dimatikan agar flat.
    backgroundColor: analyticsColors.white, // Latar kanvas putih bersih (#FFFFFF).
    textStyle: { fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif', color: analyticsColors.textStrong }, // Font standar antarmuka.
    animation: true, // Aktifkan animasi transisi saat grafik pertama kali muncul.
    animationDuration: 700, // Durasi animasi awal 700ms.
    animationEasing: 'cubicOut', // Kurva perlambatan halus di akhir animasi.
    animationDurationUpdate: 450, // Durasi animasi saat filter/data diperbarui 450ms.
    animationEasingUpdate: 'cubicOut',
    // Pengaturan standar kotak tooltip saat kursor diarahkan ke elemen grafik.
    tooltip: {
        trigger: 'item', // Default dipicu per item (batang/irisan/titik).
        confine: true, // Menahan kotak tooltip agar tidak keluar dari batas kanvas grafik.
        appendToBody: false, // Render tooltip di dalam kontainer grafik agar z-index tetap rapi.
        backgroundColor: analyticsColors.white, // Latar tooltip putih.
        borderColor: 'transparent', // Tanpa garis tepi keras.
        borderWidth: 0,
        textStyle: { color: analyticsColors.textStrong, fontSize: 12 }, // Teks tooltip slate sangat gelap ukuran 12px.
        extraCssText: 'max-width:320px;white-space:normal;border:0;box-shadow:none;border-radius:6px;padding:10px 14px;', // Lebar maks 320px & wrap teks.
    },
    // Teks pojok kanan bawah yang menampilkan jumlah sampel valid (N valid: ...).
    graphic: validResponses > 0 ? [{
        type: 'text',
        right: 8,
        bottom: 0,
        silent: true, // Tidak menangkap event klik mouse.
        style: { text: `N valid: ${formatNumber(validResponses, 0)}`, fill: analyticsColors.text, fontSize: 11 }, // Teks N valid di pojok kanan bawah.
    }] : [],
});

// Menyalin opsi ECharts tanpa merusak formatter function yang disediakan tiap grafik.
const cloneChartOption = (value) => {
    if (Array.isArray(value)) return value.map(cloneChartOption);
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, cloneChartOption(item)]));
    }

    return value;
};

// Mengambil panjang teks sumbu agar margin dapat mengikuti label terpanjang.
const axisTextLength = (value) => {
    if (Array.isArray(value)) return value.reduce((max, item) => Math.max(max, axisTextLength(item)), 0);
    if (value && typeof value === 'object') return axisTextLength(value.value ?? value.name ?? '');
    return String(value ?? '').length;
};

// Panjang baris terpanjang pada label kategori (label bisa sudah berisi baris baru).
const longestLabelLine = (labels) => Math.max(0, ...(labels || []).flatMap((label) => String(label?.value ?? label ?? '').split('\n').map((line) => line.length)));

// Menentukan margin minimum agar judul sumbu dan label kategori tidak terpotong.
const normalizeChartGrid = (option) => {
    const xAxes = Array.isArray(option.xAxis) ? option.xAxis : (option.xAxis ? [option.xAxis] : []);
    const yAxes = Array.isArray(option.yAxis) ? option.yAxis : (option.yAxis ? [option.yAxis] : []);
    const hasCategoryX = xAxes.some((axis) => axis?.type === 'category');
    const longestXLabel = xAxes.reduce((max, axis) => Math.max(
        max,
        axisTextLength(axis?.name),
        axisTextLength(axis?.data),
    ), 0);
    // `containLabel` sudah menambahkan ruang label di luar grid; jangan menggandakan
    // lebar label ke grid.left karena hasilnya membuat plot terdorong terlalu kanan.
    const defaultGrid = getAnalyticsChartGrid(hasCategoryX ? 'category_x' : 'standard');
    // Tanpa judul sumbu Y, grafik mulai dekat tepi kiri agar area batang selebar mungkin.
    const compactLeft = yAxes.length > 0 && yAxes.every((axis) => !axis?.name);
    const requiredLeft = compactLeft ? 8 : defaultGrid.left;
    const requiredBottom = hasCategoryX
        ? Math.min(128, Math.max(72, longestXLabel * 2.6 + 42))
        : defaultGrid.bottom;
    const grids = Array.isArray(option.grid) ? option.grid : (option.grid ? [option.grid] : []);

    grids.forEach((grid) => {
        grid.left = compactLeft ? requiredLeft : Math.max(Number(grid.left) || 0, requiredLeft);
        grid.right = Math.max(Number(grid.right) || 0, defaultGrid.right);
        grid.top = Math.max(Number(grid.top) || 0, defaultGrid.top);
        grid.bottom = Math.max(Number(grid.bottom) || 0, requiredBottom);
        grid.containLabel = true;
    });

    if (grids.length === 0 && (xAxes.length > 0 || yAxes.length > 0)) {
        option.grid = [{
            left: requiredLeft,
            right: defaultGrid.right,
            top: defaultGrid.top,
            bottom: requiredBottom,
            containLabel: true,
        }];
    }

    yAxes.forEach((axis) => {
        if (axis?.name) {
            // Judul sumbu Y dipusatkan vertikal agar tidak terpotong di tepi canvas.
            axis.nameLocation = 'middle';
            axis.nameGap = Math.max(Number(axis.nameGap) || 0, 46);
            axis.nameRotate = Number.isFinite(Number(axis.nameRotate)) ? Number(axis.nameRotate) : 90;
            axis.nameTextStyle = {
                ...(axis.nameTextStyle || {}),
                color: analyticsColors.text,
                fontSize: Number(axis.nameTextStyle?.fontSize) || 11,
                align: 'center',
            };
        }
        if (axis?.type !== 'category') return;
        axis.axisLabel = axis.axisLabel || {};
        // Lebar label mengikuti teks terpanjang; lebar dari grafik hanya menjadi batas atas, bukan ruang kosong tetap.
        const labelLimit = Math.max(Number(axis.axisLabel.width) || 0, 250);
        axis.axisLabel.width = Math.min(labelLimit, Math.ceil(longestLabelLine(axis.data) * 7) + 8);
        axis.axisLabel.lineHeight = Math.max(Number(axis.axisLabel.lineHeight) || 0, 16);
        axis.axisLabel.margin = Math.max(Number(axis.axisLabel.margin) || 0, 14);
        axis.axisLabel.overflow = 'break';
    });
};

// Menghapus warna lokal yang tidak konsisten, border, dan shadow dari setiap elemen data.
const normalizeChartStyle = (style, color) => {
    if (!style || typeof style !== 'object') return;

    if (typeof style.color !== 'function') {
        style.color = typeof style.color === 'string' ? style.color : color;
    }
    style.borderColor = 'transparent';
    style.borderWidth = 0;
    style.shadowBlur = 0;
    style.shadowColor = 'transparent';
};

// Menghitung kecerahan relatif warna hex (rumus kontras WCAG).
const relativeLuminance = (color) => {
    const hex = String(color || '').replace('#', '');
    if (hex.length !== 6) return 1;
    const [red, green, blue] = [0, 2, 4]
        .map((index) => Number.parseInt(hex.slice(index, index + 2), 16) / 255)
        .map((channel) => channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4);
    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
};

// Memilih warna angka di atas batang atau sel: putih, kecuali di atas warna terang (kuning, abu-abu, hijau pucat).
const readableLabelColor = (color) => {
    const whiteContrast = 1.05 / (relativeLuminance(color) + 0.05);
    return whiteContrast >= 2.2 ? analyticsColors.white : analyticsColors.textStrong;
};

// Mengambil warna sel peta panas dari gradasi visualMap agar warna angkanya ikut menyesuaikan.
const visualMapColor = (visualMap, value) => {
    const colors = visualMap?.inRange?.color;
    if (!Array.isArray(colors) || colors.length < 2) return null;
    const minimum = Number(visualMap.min) || 0;
    const range = Math.max((Number(visualMap.max) || 0) - minimum, 1e-6);
    const position = Math.min(1, Math.max(0, (Number(value) - minimum) / range)) * (colors.length - 1);
    const index = Math.min(colors.length - 2, Math.floor(position));
    const mix = (channel) => {
        const [from, to] = [colors[index], colors[index + 1]].map((color) => Number.parseInt(color.slice(1 + channel * 2, 3 + channel * 2), 16));
        return Math.round(from + (to - from) * (position - index)).toString(16).padStart(2, '0');
    };
    return `#${mix(0)}${mix(1)}${mix(2)}`;
};

// Gaya angka yang sama di semua grafik.
const chartLabelStyle = { fontSize: 11, fontWeight: 700, lineHeight: 14 };

// Nilai maksimum sumbu untuk mengukur lebar segmen batang bertumpuk.
const stackedAxisMaximum = (option) => {
    const axis = [option.xAxis, option.yAxis].flat().find((item) => item?.type === 'value');
    if (Number.isFinite(Number(axis?.max)) && Number(axis.max) > 0) return Number(axis.max);
    const totals = [];
    option.series.filter((series) => series.stack && Array.isArray(series.data)).forEach((series) => {
        series.data.forEach((datum, index) => {
            totals[index] = (totals[index] || 0) + (Number(datum?.value ?? datum) || 0);
        });
    });
    return Math.max(...totals, 1);
};

// Batas label batang bertumpuk: segmen yang lebarnya kurang dari 5% panjang sumbu tidak diberi angka. Ubah angka ini untuk menggeser batasnya.
const minimumLabelWidth = 5;

// Isi label batang bertumpuk: "persen (n)" dalam satu baris. Angka segmen sempit tetap ada di tooltip dan tabel Data.
const stackedBarLabel = (params, axisMaximum) => {
    const datum = params?.data;
    const value = Number(datum?.value ?? params?.value ?? 0);
    if (!(value > 0) || (value / axisMaximum) * 100 < minimumLabelWidth) return '';
    const percentage = datum?.percentage ?? (axisMaximum === 100 ? value : null);
    if (percentage === null) return formatNumber(value, 0);
    const label = `${Math.round(Number(percentage))}%`;
    if (!Number.isFinite(Number(datum?.count ?? NaN))) return label;
    return `${label} (${formatNumber(datum.count, 0)})`;
};

// Keterangan warna semua grafik: bilah kotak tegak di kanan. Batang bertumpuk diurutkan dari segmen kanan (atas) ke kiri (bawah).
// `legendItems` ([{ label, color }]) dipakai grafik yang warnanya per batang, sehingga tidak punya satu seri per warna.
const legendRight = 8;
const legendBoxWidth = 22;
const legendTextGap = 5; // Jarak bawaan ECharts antara kotak warna dan teks legenda.

const normalizeChartLegend = (option, legendItems) => {
    const legend = option.legend;
    const series = Array.isArray(option.series) ? option.series : [];
    if (legendItems) {
        // Seri kosong hanya untuk memunculkan warna di legenda; tipe garis tidak mengambil tempat batang.
        series.push(...legendItems.map(({ label, color }) => ({ name: label, type: 'line', data: [], itemStyle: { color }, tooltip: { show: false } })));
    } else if (!legend || Array.isArray(legend) || legend.show === false) {
        return;
    }

    const isStacked = !legendItems && series.length > 0 && series.every((item) => item.type === 'bar' && item.stack);
    let data;
    if (legendItems) data = legendItems.map(({ label }) => label).reverse();
    // Urutan batang bertumpuk sudah dirapikan normalizeStackOrder(), jadi legenda mengikuti urutan seri.
    else if (isStacked) data = series.map((item) => item.name).reverse();
    else if (Array.isArray(legend.data)) data = legend.data;
    else data = series.flatMap((item) => (item.type === 'pie' ? (item.data || []).map((datum) => datum.name) : [item.name]));

    const names = data.map((item) => String(item?.name ?? item));
    const scalePattern = /^([1-5])\s*[-=]\s*/;
    const isScale = names.every((name) => scalePattern.test(name));
    const longest = Math.max(...names.map((name) => name.replace(isScale ? scalePattern : '', '').length), 0);
    const textWidth = Math.min(140, Math.max(56, Math.ceil(longest * 6.4) + 4));
    const boxHeight = Math.max(30, Math.min(44, Math.floor(264 / Math.max(names.length, 1))));
    const legendWidth = legendRight + textWidth + legendTextGap + legendBoxWidth;

    option.legend = {
        show: true,
        type: 'plain',
        orient: 'vertical',
        align: 'left',
        right: legendRight,
        top: 'middle',
        padding: 0,
        icon: 'rect',
        itemWidth: legendBoxWidth,
        itemHeight: boxHeight,
        itemGap: 0,
        itemStyle: { borderColor: '#1E293B', borderWidth: 1, opacity: 1 },
        data: names,
        selectedMode: legendItems ? false : legend.selectedMode ?? true,
        formatter: (name) => (isScale ? String(name).replace(scalePattern, '') : name),
        textStyle: { color: analyticsColors.text, fontSize: 12, fontWeight: 500, lineHeight: 14, width: textWidth, overflow: 'break' },
    };

    if (isScale) {
        const height = boxHeight * names.length;
        const textStyle = { fill: analyticsColors.textStrong, fontSize: 11, align: 'right', verticalAlign: 'middle' };
        option.graphic = [option.graphic || []].flat().concat({
            type: 'group',
            right: legendWidth + 6,
            top: 'middle',
            silent: true,
            children: [
                // Kotak tak terlihat menyamakan tinggi kelompok angka dengan bilah warna.
                { type: 'rect', shape: { x: -28, y: 0, width: 28, height }, style: { fill: 'transparent' } },
                { type: 'text', x: -22, y: height / 2, rotation: Math.PI / 2, style: { ...textStyle, text: 'Skala Penilaian', fontWeight: 700, align: 'center' } },
                ...names.map((name, index) => ({
                    type: 'text',
                    x: 0,
                    y: boxHeight * (index + 0.5),
                    style: { ...textStyle, text: name.match(scalePattern)[1], fontWeight: 600 },
                })),
            ],
        });
    }

    const reserved = legendWidth + (isScale ? 46 : 18);
    [option.grid].flat().filter(Boolean).forEach((grid) => {
        grid.right = Math.max(Number(grid.right) || 0, reserved);
        // Ruang bekas legenda bawah dikembalikan ke area plot.
        if (legend?.bottom !== undefined) grid.bottom = Math.max(0, (Number(grid.bottom) || 0) - 28);
    });
    const pies = series.filter((item) => item.type === 'pie');
    pies.forEach((item) => { item.right = reserved; });
    if (pies.length > 0) {
        // Teks di tengah donat ikut bergeser: kotak tak terlihat memberi lebar tambahan selebar ruang legenda.
        option.graphic = [option.graphic || []].flat().map((item) => (item.type === 'text' && item.left === 'center' ? {
            type: 'group',
            left: 'center',
            top: item.top,
            silent: true,
            children: [
                { type: 'rect', shape: { x: -100, y: 0, width: 200 + reserved, height: 1 }, style: { fill: 'transparent' } },
                { type: 'text', x: 0, y: 0, style: { ...item.style, align: 'center' } },
            ],
        } : item));
    }
    if (Array.isArray(option.radar?.center)) option.radar.center = ['42%', option.radar.center[1]];
};

// Menentukan urutan segmen bertumpuk secara semantik dan stabil antarindikator.
const stackOrderKey = (label) => {
    const text = String(label || '').toLowerCase();
    const isUnmet = text.includes('belum memenuhi') || text.includes('tidak memenuhi') || text.includes('belum mengisi');
    const isMet = (text.includes('memenuhi') || text.includes('sudah mengisi')) && !isUnmet;
    if (isMet) return [1, 0, text];
    if (isUnmet) return [1, 1, text];
    const scale = text.match(/^([1-5])\s*[-=]/);
    if (scale) return [0, Number(scale[1]), text];
    const orderedTerms = [
        '< 2',
        '2-6',
        '> 6',
        'setelah',
        'sebelum',
        'tidak mencari',
        'bekerja',
        'wiraswasta',
        'melanjutkan',
        'mencari kerja',
        'memenuhi',
        'belum',
    ];
    const priority = orderedTerms.findIndex((term) => text.includes(term));
    return [1, priority < 0 ? orderedTerms.length : priority, text];
};

// Mengurutkan seri pada setiap kelompok stack tanpa mengubah seri non-stack.
const normalizeStackOrder = (series) => {
    const stackNames = [...new Set(series.filter((item) => item?.stack).map((item) => item.stack))];
    stackNames.forEach((stackName) => {
        const indexes = series
            .map((item, index) => item?.stack === stackName ? index : -1)
            .filter((index) => index >= 0);
        const ordered = indexes.map((index) => series[index]).sort((left, right) => {
            // Grafik tertentu membutuhkan urutan stack eksplisit agar segmen sisa
            // denominator tetap berada di ujung kanan setelah normalisasi warna.
            const leftKey = Number.isFinite(Number(left.stackOrder))
                ? [0, Number(left.stackOrder), 0, String(left.name || '')]
                : [1, ...stackOrderKey(left.name)];
            const rightKey = Number.isFinite(Number(right.stackOrder))
                ? [0, Number(right.stackOrder), 0, String(right.name || '')]
                : [1, ...stackOrderKey(right.name)];
            return leftKey[0] - rightKey[0]
                || leftKey[1] - rightKey[1]
                || leftKey[2] - rightKey[2]
                || String(leftKey[3] || '').localeCompare(String(rightKey[3] || ''), 'id');
        });
        indexes.forEach((index, position) => {
            series[index] = ordered[position];
        });
    });
};

// Menyamakan warna seri, tooltip, legenda, dan elemen sumbu pada semua tipe grafik.
// Dipanggil otomatis sebelum grafik dirender agar semua komponen punya tampilan konsisten tanpa border/shadow liar.
export const normalizeAnalyticsOption = (option) => {
    // Salin opsi ECharts agar tidak memutasi objek asli milik komponen pemanggil.
    const normalized = cloneChartOption(option || {});
    // Ambil palet warna khusus (themePalette) jika komponen mengunci urutan warna sendiri (mis. AEE & IKU Outcomes).
    const customPalette = Array.isArray(option?.themePalette) && option.themePalette.length
        ? option.themePalette
        : null;

    // Hapus properti themePalette karena bukan properti resmi ECharts.
    delete normalized.themePalette;
    delete normalized.legendItems;
    // Terapkan palet warna tema ke tingkat root grafik.
    normalized.color = customPalette || analyticsPalette;
    // Pastikan latar belakang kanvas selalu putih bersih.
    normalized.backgroundColor = analyticsColors.white;

    if (Array.isArray(normalized.series)) {
        // Urutkan seri bertumpuk agar segmen negatif/belum selalu konsisten posisinya.
        normalizeStackOrder(normalized.series);
    }
    // Seragamkan legenda lebih dulu karena menentukan ruang kanan area plot.
    normalizeChartLegend(normalized, option?.legendItems);
    // Normalisasi margin grid dan pembungkus teks label sumbu Y agar tidak terpotong.
    normalizeChartGrid(normalized);

    // Ambil semua sumbu X dan Y (bisa berupa objek tunggal atau array).
    const xAxes = Array.isArray(normalized.xAxis) ? normalized.xAxis : (normalized.xAxis ? [normalized.xAxis] : []);
    const yAxes = Array.isArray(normalized.yAxis) ? normalized.yAxis : (normalized.yAxis ? [normalized.yAxis] : []);
    // Seragamkan warna garis sumbu, warna teks label sumbu, dan warna garis bantu grid di semua grafik.
    [...xAxes, ...yAxes].forEach((axis) => {
        if (!axis) return;
        axis.axisLine = axis.axisLine || {};
        axis.axisLine.lineStyle = axis.axisLine.lineStyle || {};
        axis.axisLine.lineStyle.color = analyticsColors.axis; // Warna garis sumbu hijau transparan.
        axis.axisLabel = axis.axisLabel || {};
        axis.axisLabel.color = analyticsColors.text; // Warna teks label sumbu slate gelap.
        axis.axisLabel.fontSize = axis.type === 'category' ? 12 : 11;
        axis.axisLabel.fontWeight = axis.type === 'category' ? 500 : 400;
        if (axis.type === 'category') {
            axis.axisLabel.overflow = 'break'; // Izinkan teks kategori panjang turun baris.
            axis.axisLabel.hideOverlap = false; // Jangan sembunyikan label kategori secara otomatis.
        }
        if (axis.name) axis.nameTextStyle = { ...(axis.nameTextStyle || {}), color: analyticsColors.text, fontSize: 11, fontWeight: 500 }; // Judul sumbu.
        if (axis.splitLine) {
            axis.splitLine.lineStyle = axis.splitLine.lineStyle || {};
            axis.splitLine.lineStyle.color = analyticsColors.grid; // Warna garis bantu grid hijau lembut.
        }
    });

    // Seragamkan warna judul internal ECharts jika ada.
    if (normalized.title) {
        const titles = Array.isArray(normalized.title) ? normalized.title : [normalized.title];
        titles.forEach((title) => {
            title.textStyle = title.textStyle || {};
            title.textStyle.color = analyticsColors.textStrong;
        });
    }

    // Seragamkan gaya kotak tooltip dan warna penunjuk sumbu (axisPointer) di seluruh grafik.
    if (normalized.tooltip) {
        normalized.tooltip.backgroundColor = analyticsColors.white;
        normalized.tooltip.borderColor = 'transparent';
        normalized.tooltip.borderWidth = 0;
        normalized.tooltip.textStyle = normalized.tooltip.textStyle || {};
        normalized.tooltip.textStyle.color = analyticsColors.textStrong;
        normalized.tooltip.extraCssText = 'max-width:320px;white-space:normal;border:0;box-shadow:none;border-radius:6px;padding:10px 14px;';
        if (normalized.tooltip.axisPointer) {
            normalized.tooltip.axisPointer.lineStyle = normalized.tooltip.axisPointer.lineStyle || {};
            normalized.tooltip.axisPointer.lineStyle.color = analyticsColors.greenMid;
            normalized.tooltip.axisPointer.shadowStyle = normalized.tooltip.axisPointer.shadowStyle || {};
            normalized.tooltip.axisPointer.shadowStyle.color = 'rgba(13, 84, 43, 0.12)';
        }
    }

    // Normalisasi urutan stack, warna seri, warna label, dan style per tipe grafik.
    if (Array.isArray(normalized.series)) {
        const axisMaximum = stackedAxisMaximum(normalized);
        normalized.series.forEach((series, seriesIndex) => {
            // Deteksi apakah nama seri berawalan skala 1-5 untuk memakai palet Likert.
            const scaleValue = /^([1-5])\s*[-=]/.exec(String(series.name || ''))?.[1];
            // Pertahankan warna eksplisit jika komponen sudah menetapkan itemStyle.color berupa string.
            const explicitSeriesColor = typeof series.itemStyle?.color === 'string' ? series.itemStyle.color : null;
            const seriesColor = explicitSeriesColor
                || (scaleValue ? analyticsScalePalette[Number(scaleValue) - 1] : (customPalette || analyticsPalette)[seriesIndex % (customPalette || analyticsPalette).length]);
            // Hapus border & shadow pada itemStyle seri (tetap pertahankan jika color berupa fungsi dinamis).
            if (typeof series.itemStyle?.color !== 'function') {
                normalizeChartStyle(series.itemStyle, seriesColor);
            } else {
                series.itemStyle.borderColor = 'transparent';
                series.itemStyle.borderWidth = 0;
                series.itemStyle.shadowBlur = 0;
                series.itemStyle.shadowColor = 'transparent';
            }
            if (series.lineStyle) {
                series.lineStyle.color = seriesColor;
                series.lineStyle.shadowBlur = 0;
            }
            if (series.areaStyle) {
                series.areaStyle.color = seriesColor;
                series.areaStyle.shadowBlur = 0;
            }
            if (series.type !== 'heatmap') {
                normalizeChartStyle(series.emphasis?.itemStyle, seriesColor);
            }
            if (series.emphasis?.lineStyle) series.emphasis.lineStyle.color = seriesColor;
            if (series.type === 'bar' && !series.barWidth && yAxes.some((axis) => axis?.type === 'category')) {
                series.barMaxWidth = 32; // Tebal batang mendatar sama di semua grafik.
                series.barCategoryGap = '28%';
            }
            if (series.type === 'bar' && series.stack) {
                // Garis putih tipis memisahkan segmen berisi; segmen nol tidak digambar garisnya.
                series.itemStyle = { ...(series.itemStyle || {}), borderColor: analyticsColors.white, borderWidth: 1 };
                series.data = (series.data || []).map((datum) => {
                    const item = datum && typeof datum === 'object' ? datum : { value: datum };
                    return Number(item.value) > 0 ? item : { ...item, itemStyle: { ...(item.itemStyle || {}), borderWidth: 0 } };
                });
                series.label = {
                    show: series.label?.show !== false,
                    position: 'inside',
                    formatter: (params) => stackedBarLabel(params, axisMaximum),
                };
                // Jangan menghilangkan label hanya karena dua segmen kecil berada pada satu batang.
                series.labelLayout = { ...(series.labelLayout || {}), hideOverlap: false };
            }
            if (series.label) {
                Object.assign(series.label, chartLabelStyle);
                const isInside = String(series.label.position || '').startsWith('inside');
                series.label.color = series.type === 'bar' && isInside ? readableLabelColor(seriesColor) : analyticsColors.textStrong;
            }
            if (series.type === 'heatmap') {
                series.itemStyle = series.itemStyle || {};
                series.itemStyle.borderColor = analyticsColors.white;
                series.itemStyle.borderWidth = 1.5;
                series.emphasis = series.emphasis || {};
                series.emphasis.focus = 'none';
                series.emphasis.itemStyle = series.emphasis.itemStyle || {};
                delete series.emphasis.itemStyle.color;
                series.emphasis.itemStyle.borderColor = analyticsColors.white;
                series.emphasis.itemStyle.borderWidth = 1.5;
                series.emphasis.itemStyle.shadowBlur = 0;
            }
            if (series.markLine) {
                series.markLine.lineStyle = series.markLine.lineStyle || {};
                series.markLine.lineStyle.color = analyticsColors.greenMid;
                if (series.markLine.label) series.markLine.label.color = analyticsColors.text;
            }
            if (series.type === 'sankey' && Array.isArray(series.links)) {
                series.links.forEach((link, linkIndex) => {
                    link.lineStyle = link.lineStyle || {};
                    link.lineStyle.color = analyticsPalette[linkIndex % analyticsPalette.length];
                    link.lineStyle.opacity = 0.42;
                    link.lineStyle.shadowBlur = 0;
                });
            }

            if (Array.isArray(series.data)) {
                series.data.forEach((datum, datumIndex) => {
                    if (!datum || typeof datum !== 'object') return;
                    if (series.type === 'heatmap') {
                        if (datum.emphasis?.itemStyle) {
                            delete datum.emphasis.itemStyle.color;
                            datum.emphasis.itemStyle.shadowBlur = 0;
                            datum.emphasis.itemStyle.borderColor = analyticsColors.white;
                        }
                        if (datum.itemStyle) {
                            delete datum.itemStyle.color;
                        }
                        const cellColor = visualMapColor(normalized.visualMap, datum.value?.[2]);
                        datum.label = {
                            ...(datum.label && typeof datum.label === 'object' ? datum.label : {}),
                            color: cellColor ? readableLabelColor(cellColor) : analyticsColors.textStrong,
                        };
                        return;
                    }
                    const explicitDatumColor = typeof datum.itemStyle?.color === 'string'
                        ? datum.itemStyle.color
                        : null;
                    // Warna per batang (mis. status capaian) perlu warna angka sendiri agar tetap terbaca.
                    if (explicitDatumColor && ['bar', 'treemap'].includes(series.type)
                        && (series.type === 'treemap' || String(series.label?.position || '').startsWith('inside'))) {
                        datum.label = { ...(typeof datum.label === 'object' ? datum.label : {}), color: readableLabelColor(explicitDatumColor) };
                    }
                    // Warna data dipakai bersama oleh itemStyle, lineStyle, dan areaStyle.
                    const datumColor = explicitDatumColor
                        || (['pie', 'funnel', 'treemap', 'sankey'].includes(series.type)
                            ? (customPalette || analyticsPalette)[datumIndex % (customPalette || analyticsPalette).length]
                            : seriesColor);
                    if (explicitDatumColor) {
                        normalizeChartStyle(datum.itemStyle, explicitDatumColor);
                        normalizeChartStyle(datum.emphasis?.itemStyle, explicitDatumColor);
                        if (series.type === 'bar' && series.stack && Number(datum.value) > 0) {
                            datum.itemStyle.borderColor = analyticsColors.white;
                            datum.itemStyle.borderWidth = 1;
                        }
                    } else if (typeof series.itemStyle?.color !== 'function') {
                        normalizeChartStyle(datum.itemStyle, datumColor);
                        normalizeChartStyle(datum.emphasis?.itemStyle, datumColor);
                    }
                    if (datum.lineStyle) {
                        datum.lineStyle.color = datumColor;
                        datum.lineStyle.shadowBlur = 0;
                    }
                    if (datum.areaStyle) {
                        // Pertahankan warna arsiran transparan bila grafik sudah menentukannya.
                        datum.areaStyle.color = datum.areaStyle.color || datumColor;
                        datum.areaStyle.shadowBlur = 0;
                    }
                    // Sebagian data membawa `label` berupa teks nama kategori, bukan objek gaya label ECharts.
                    if (typeof datum.label === 'string') {
                        delete datum.label;
                    } else if (datum.label) {
                        Object.assign(datum.label, chartLabelStyle, { color: datum.label.color && ['bar', 'treemap'].includes(series.type) ? datum.label.color : analyticsColors.textStrong });
                    }
                });
            }
        });
    }

    if (Array.isArray(normalized.series)) {
        normalized.series.forEach((series) => {
            if (series.type !== 'pie') return;
            series.label = {
                ...(series.label || {}),
                show: true,
                position: 'outside',
                color: analyticsColors.textStrong,
                overflow: 'break',
            };
            series.labelLine = {
                ...(series.labelLine || {}),
                show: true,
                length: Math.max(Number(series.labelLine?.length) || 0, 14),
                length2: Math.max(Number(series.labelLine?.length2) || 0, 10),
                lineStyle: {
                    ...(series.labelLine?.lineStyle || {}),
                    color: analyticsColors.greenMid,
                    width: 1.5,
                },
            };
        });
    }

    // Bilah warna peta panas selalu tegak di kanan matriks.
    if (normalized.visualMap && !Array.isArray(normalized.visualMap)) {
        const { left, bottom, ...visualMap } = normalized.visualMap;
        normalized.visualMap = {
            ...visualMap,
            calculable: false,
            orient: 'vertical',
            right: 18,
            top: 'middle',
            itemWidth: 18,
            itemHeight: 200,
            textGap: 10,
            textStyle: { color: analyticsColors.text, fontSize: 11, fontWeight: 500 },
        };
        [normalized.grid].flat().filter(Boolean).forEach((grid) => { grid.right = Math.max(Number(grid.right) || 0, 150); });
    }
    if (normalized.visualMap?.pieces) {
        normalized.visualMap.pieces.forEach((piece, index) => {
            const value = Number(piece.value);
            piece.color = value >= 1 && value <= 5
                ? analyticsScalePalette[value - 1]
                : analyticsPalette[index % analyticsPalette.length];
        });
    }
    if (normalized.visualMap?.inRange && !normalized.visualMap.inRange.color) {
        normalized.visualMap.inRange.color = analyticsScalePalette;
    }

    if (normalized.radar) {
        normalized.radar.axisName = normalized.radar.axisName || {};
        normalized.radar.axisName.color = analyticsColors.text;
        normalized.radar.splitLine = normalized.radar.splitLine || {};
        normalized.radar.splitLine.lineStyle = normalized.radar.splitLine.lineStyle || {};
        normalized.radar.splitLine.lineStyle.color = analyticsColors.grid;
        normalized.radar.splitArea = normalized.radar.splitArea || {};
        normalized.radar.splitArea.show = false;
        normalized.radar.splitArea.areaStyle = normalized.radar.splitArea.areaStyle || {};
        normalized.radar.splitArea.areaStyle.color = [analyticsColors.white, analyticsColors.greenMist];
    }

    if (Array.isArray(normalized.graphic)) {
        normalized.graphic.forEach((graphic, graphicIndex) => {
            if (!graphic.style) return;
            if (graphic.type === 'text') {
                if (graphic.style.fill) graphic.style.fill = analyticsColors.text;
                return;
            }
            if (graphic.style.fill) graphic.style.fill = (customPalette || analyticsPalette)[graphicIndex % (customPalette || analyticsPalette).length];
            if (graphic.style.stroke) graphic.style.stroke = analyticsColors.greenMid;
            graphic.style.shadowBlur = 0;
            graphic.style.shadowColor = 'transparent';
        });
    }

    return normalized;
};

// Mengenali kategori yang belum terpenuhi (mis. 'Belum lengkap', 'Tidak bersedia').
const isUnfilledCategory = (label) => /belum|tidak/i.test(String(label || ''));

// Datum kategori dengan dukungan warna solid tunggal atau palet warna.
// Mengubah setiap item series backend menjadi objek datum ECharts dengan efek redup (opacity 0.22) jika ada filter aktif.
const categoryDatum = (item, index, selectedLabel, metric, type, forcedColor = null) => {
    const label = seriesLabel(item); // Ambil nama kategori/prodi/provinsi.
    const selected = !selectedLabel || selectedLabel === label; // Cek apakah item ini sedang dipilih atau tidak ada filter.
    const baseColor = forcedColor || analyticsPalette[index % analyticsPalette.length]; // Pakai warna paksa jika ada, atau ambil dari palet hijau.

    return {
        ...item,
        name: label, // Nama kategori untuk ECharts & event klik.
        value: metric(item, type), // Nilai metrik numerik untuk panjang batang/luas segmen.
        itemStyle: { color: baseColor, opacity: selected ? 1 : 0.22 }, // Warna batang & transparansi 0.22 untuk item yang tidak terpilih.
    };
};

/**
 * Batang horizontal dengan satu warna solid konsisten untuk metrik pada kategori yang sama.
 */
// Factory grafik batang horizontal (dipakai di Sebaran Wilayah Kerja, Metode Pencarian, dll).
// Parameter solidColor menentukan warna seluruh batang (default hijau UKDW '#1E6B37').
export const horizontalBar = (series, type, selectedLabel, validResponses, title = 'Jumlah', solidColor = '#1E6B37') => {
    // Petakan data lalu urutkan dari nilai terbesar ke terkecil.
    const rows = [...series]
        .map((item, index) => categoryDatum(item, index, selectedLabel, seriesMetric, type, solidColor))
        .sort((left, right) => right.value - left.value);

    const option = {
        ...baseOption(validResponses), // Mewarisi opsi dasar ECharts & label N valid.
        // Margin area plot; containLabel: true menjaga label kategori sumbu Y tetap muat.
        grid: { left: 12, right: 38, top: 12, bottom: rows.length > 8 ? 44 : 24, containLabel: true },
        // Sumbu X (horizontal): nilai numerik metrik.
        xAxis: {
            type: 'value', // Skala angka kontinu.
            name: title, // Judul sumbu X dari parameter title.
            nameLocation: 'middle', // Judul di tengah bawah.
            nameGap: 26, // Jarak judul ke garis sumbu X.
            axisLabel: { color: '#64748B' }, // Warna angka sumbu X slate lembut.
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } }, // Garis bantu vertikal putus-putus.
        },
        // Sumbu Y (vertikal): daftar nama kategori (inverse: true agar nilai tertinggi di baris paling atas).
        yAxis: {
            type: 'category', // Tipe kategori.
            inverse: true, // Urutan dari atas ke bawah.
            data: rows.map((item) => item.name), // Daftar nama kategori.
            axisLabel: { color: '#334155', width: 170, overflow: 'truncate' }, // Lebar maks label 170px sebelum dipotong elipsis.
            axisTick: { show: false }, // Sembunyikan garis tick kecil.
            axisLine: { lineStyle: { color: '#CBD5E1' } }, // Warna garis sumbu Y.
        },
        // Aktifkan scroll zoom di dalam kanvas jika kategori lebih dari 10 baris.
        dataZoom: rows.length > 10 ? [{ type: 'inside', yAxisIndex: 0 }] : [],
        // Tooltip saat kursor diarahkan ke batang: tampilkan nama, nilai, persentase (jika ada), dan N valid.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const point = params[0]?.data || {};
                const percentage = point.percentage !== undefined ? `<br>Persentase: <strong>${formatNumber(point.percentage)}%</strong>` : '';
                return `<strong>${escapeHtml(point.name)}</strong><br>${escapeHtml(title)}: <strong>${formatNumber(point.value)}</strong>${percentage}<br>N valid: ${formatNumber(validResponses, 0)}`;
            },
        },
        // Seri tunggal batang horizontal; ubah barMaxWidth untuk ketebalan batang atau label.color untuk warna angka.
        series: [{
            name: title,
            type: 'bar',
            barMaxWidth: 26, // Ketebalan maksimal batang 26px.
            emphasis: { focus: 'self', itemStyle: { opacity: 1 } }, // Saat hover, batang disorot penuh (opacity 1).
            label: {
                show: true,
                position: 'right',
                // Format sama dengan grafik lain: jumlah (persen), atau nilai saja jika persentasenya tidak tersedia.
                formatter: ({ data }) => data.percentage !== undefined
                    ? `${formatPercentage(data.percentage)} (${formatNumber(data.value)})`
                    : formatNumber(data.value),
            },
            data: rows, // Data batang sudah termasuk warna & opacity dari categoryDatum().
        }],
    };

    // Struktur tabel data pendukung yang tampil di tab Tabel atau saat mode tabel aktif.
    const tableData = {
        columns: [
            { key: 'name', label: 'Kategori / Label' },
            { key: 'formattedValue', label: title, align: 'right' },
            ...(rows.some((row) => row.percentage !== undefined) ? [{ key: 'percentage', label: 'Persentase', align: 'right' }] : []),
        ],
        rows: rows.map((item) => ({
            name: item.name,
            value: item.value,
            formattedValue: formatNumber(item.value, 1),
            percentage: item.percentage !== undefined ? `${formatNumber(item.percentage)}%` : undefined,
        })),
    };

    return { option, tableData };
};

/**
 * Line Chart perbandingan gap kompetensi (mengadopsi Gambar 4.17 Laporan Tracer Study).
 * Membandingkan skor kompetensi saat lulus vs skor yang dibutuhkan pekerjaan.
 */
// Factory grafik garis ganda pembanding kompetensi saat lulus vs dibutuhkan (skala Likert 1-5).
export const competencyLine = (series, validResponses) => {
    const labels = series.map(seriesLabel); // Label dimensi kompetensi untuk sumbu X.
    const gradScores = series.map((item) => Number(item.graduation_score || 0)); // Skor saat lulus.
    const needScores = series.map((item) => Number(item.need_score || 0)); // Skor yang dibutuhkan kerja.

    const option = {
        ...baseOption(validResponses),
        // Legenda lingkaran di bawah grafik untuk membedakan dua garis kompetensi.
        legend: {
            data: ['Kompetensi Saat Lulus', 'Kompetensi Dibutuhkan'],
            bottom: 0,
            icon: 'circle',
            textStyle: { color: '#334155', fontWeight: 600 },
        },
        grid: { left: 16, right: 34, top: 28, bottom: 48, containLabel: true }, // Margin area plot.
        xAxis: {
            type: 'category',
            data: labels,
            axisLabel: { rotate: labels.length > 5 ? 24 : 0, color: '#334155', width: 110, overflow: 'truncate' }, // Miring 24 derajat jika dimensi > 5.
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        yAxis: {
            type: 'value',
            min: 1, // Skala Likert minimal 1.
            max: 5, // Skala Likert maksimal 5.
            interval: 0.5, // Garis bantu setiap 0.5 poin.
            name: 'Skor Likert (1 - 5)',
            axisLabel: { color: '#64748B' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        // Tooltip saat hover: menghitung selisih (gap) antara dibutuhkan dan saat lulus secara langsung.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            formatter: (params) => {
                const titleText = escapeHtml(params[0]?.name || '');
                const grad = Number(params.find((p) => p.seriesName === 'Kompetensi Saat Lulus')?.value || 0);
                const need = Number(params.find((p) => p.seriesName === 'Kompetensi Dibutuhkan')?.value || 0);
                const gap = Number((need - grad).toFixed(2));
                const gapNote = gap > 0 ? `<span style="color:#F59E0B">Gap deficit: +${formatNumber(gap, 2)} (perlu ditingkatkan)</span>` : `<span style="color:#10B981">Gap surplus: ${formatNumber(gap, 2)} (terpenuhi)</span>`;
                return `<strong>${titleText}</strong><br>Saat lulus: <strong>${formatNumber(grad, 2)}</strong><br>Dibutuhkan: <strong>${formatNumber(need, 2)}</strong><br>${gapNote}<br>N valid: ${formatNumber(validResponses, 0)}`;
            },
        },
        // Dua seri garis: biru (#2563EB) untuk Saat Lulus dan hijau UKDW (#0D542B) untuk Dibutuhkan.
        series: [
            {
                name: 'Kompetensi Saat Lulus',
                type: 'line',
                data: gradScores,
                itemStyle: { color: '#5EBA7D' }, // Warna titik hijau muda.
                lineStyle: { width: 3, color: '#5EBA7D' }, // Tebal garis 3px hijau muda.
                symbol: 'circle',
                symbolSize: 8,
                label: { show: true, position: 'top', color: '#1D4ED8', fontWeight: 600, formatter: ({ value }) => formatNumber(value, 2) }, // Angka di atas titik.
            },
            {
                name: 'Kompetensi Dibutuhkan',
                type: 'line',
                data: needScores,
                itemStyle: { color: '#1E6B37' }, // Warna titik hijau UKDW.
                lineStyle: { width: 3, color: '#1E6B37' }, // Tebal garis 3px hijau UKDW.
                symbol: 'rect',
                symbolSize: 8,
                label: { show: true, position: 'bottom', color: '#0A4322', fontWeight: 600, formatter: ({ value }) => formatNumber(value, 2) }, // Angka di bawah titik.
            },
        ],
    };

    const tableData = {
        columns: [
            { key: 'name', label: 'Dimensi Kompetensi' },
            { key: 'graduation', label: 'Saat Lulus', align: 'right' },
            { key: 'need', label: 'Dibutuhkan', align: 'right' },
            { key: 'gap', label: 'Gap (Selisih)', align: 'right' },
            { key: 'status', label: 'Status Evaluasi', align: 'center' },
        ],
        rows: series.map((item) => {
            const grad = Number(item.graduation_score || 0);
            const need = Number(item.need_score || 0);
            const gap = Number((need - grad).toFixed(2));
            return {
                name: seriesLabel(item),
                graduation: formatNumber(grad, 2),
                need: formatNumber(need, 2),
                gap: gap > 0 ? `+${formatNumber(gap, 2)}` : formatNumber(gap, 2),
                status: gap > 0 ? 'Perlu Ditingkatkan' : 'Terpenuhi',
                isDeficit: gap > 0,
            };
        }),
    };

    return { option, tableData };
};

/**
 * Line Chart penekanan metode belajar (mengadopsi Gambar 4.3 Laporan Tracer Study).
 */
// Factory grafik garis median metode pembelajaran (skala 1-5, garis hijau UKDW '#1E6B37').
export const methodsLine = (series, validResponses) => {
    const labels = series.map(seriesLabel); // Nama metode pembelajaran untuk sumbu X.
    const scores = series.map((item) => Number(item.score || 0)); // Skor median tiap metode.

    const option = {
        ...baseOption(validResponses),
        grid: { left: 16, right: 28, top: 28, bottom: 44, containLabel: true }, // Margin area plot.
        xAxis: {
            type: 'category',
            data: labels,
            axisLabel: { rotate: labels.length > 5 ? 24 : 0, color: '#334155', width: 115, overflow: 'truncate' }, // Miring 24 derajat jika > 5 metode.
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        yAxis: {
            type: 'value',
            min: 0, // Skala minimal 0.
            max: 5, // Skala maksimal 5.
            interval: 1, // Garis bantu setiap 1 poin.
            name: 'Median Skor (Skala 1 - 5)',
            axisLabel: { color: '#64748B' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            formatter: (params) => {
                const point = params[0] || {};
                return `<strong>${escapeHtml(point.name)}</strong><br>Median skor: <strong>${formatNumber(point.value, 1)}</strong><br>N valid: ${formatNumber(validResponses, 0)}`;
            },
        },
        // Seri garis tunggal hijau UKDW '#1E6B37' dengan label angka di atas tiap titik.
        series: [{
            name: 'Median skor',
            type: 'line',
            data: scores,
            itemStyle: { color: '#1E6B37' },
            lineStyle: { width: 3, color: '#1E6B37' },
            symbol: 'circle',
            symbolSize: 8,
            label: { show: true, position: 'top', color: '#1E6B37', fontWeight: 700, formatter: ({ value }) => formatNumber(value, 1) },
        }],
    };

    const tableData = {
        columns: [
            { key: 'name', label: 'Metode Pembelajaran' },
            { key: 'score', label: 'Median Skor (1-5)', align: 'right' },
            { key: 'count', label: 'Responden (N)', align: 'right' },
        ],
        rows: series.map((item) => ({
            name: seriesLabel(item),
            score: formatNumber(item.score, 1),
            count: formatNumber(item.count || validResponses, 0),
        })),
    };

    return { option, tableData };
};

/**
 * Line Chart per program studi dengan sampel n (mengadopsi Gambar 4.6 & 4.12 Laporan Tracer Study).
 */
// Factory grafik garis median per program studi (dipakai untuk Waktu Tunggu & Gaji Alumni).
export const prodiMetricLine = (records, valueKey, metricTitle, yName, isCurrency = false) => {
    const prodiData = getProdiMedians(records, valueKey); // Hitung median & jumlah n per prodi dari records.
    const labelsWithN = prodiData.map((item) => `${item.prodi}\n(n=${item.count})`); // Label sumbu X menyertakan (n=...).
    const values = prodiData.map((item) => item.median); // Nilai median untuk sumbu Y.

    const option = {
        ...baseOption(records.length),
        grid: { left: 16, right: 30, top: 28, bottom: prodiData.length > 5 ? 56 : 38, containLabel: true }, // Margin area plot.
        xAxis: {
            type: 'category',
            data: labelsWithN,
            axisLabel: { color: '#334155', fontSize: 11, interval: 0 }, // interval: 0 paksa semua nama prodi tampil.
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        yAxis: {
            type: 'value',
            name: yName, // Nama satuan sumbu Y ('Median (Bulan)' atau 'Rupiah').
            axisLabel: {
                color: '#64748B',
                formatter: (val) => isCurrency ? formatCompactCurrency(val) : formatNumber(val), // Format ringkas Rp jika mata uang.
            },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            formatter: (params) => {
                const index = params[0]?.dataIndex ?? 0;
                const item = prodiData[index] || {};
                const displayVal = isCurrency ? formatFullCurrency(item.median) : `${formatNumber(item.median, 1)} ${yName}`;
                return `<strong>${escapeHtml(item.prodi)}</strong><br>${escapeHtml(metricTitle)}: <strong>${displayVal}</strong><br>Jumlah responden: <strong>n = ${formatNumber(item.count, 0)}</strong>`;
            },
        },
        // Seri garis biru (#2563EB) dengan label nilai median di atas titik.
        series: [{
            name: metricTitle,
            type: 'line',
            data: values,
            itemStyle: { color: '#5EBA7D' },
            lineStyle: { width: 3, color: '#5EBA7D' },
            symbol: 'circle',
            symbolSize: 8,
            label: {
                show: true,
                position: 'top',
                color: '#1E3A8A',
                fontWeight: 700,
                formatter: ({ value }) => isCurrency ? formatCompactCurrency(value) : formatNumber(value, 1),
            },
        }],
    };

    const tableData = {
        columns: [
            { key: 'prodi', label: 'Program Studi' },
            { key: 'medianDisplay', label: metricTitle, align: 'right' },
            { key: 'count', label: 'Responden (n)', align: 'right' },
        ],
        rows: prodiData.map((item) => ({
            prodi: item.prodi,
            medianDisplay: isCurrency ? formatFullCurrency(item.median) : formatNumber(item.median, 1),
            count: formatNumber(item.count, 0),
        })),
    };

    return { option, tableData };
};

/**
 * Line Chart tahapan lamaran per program studi (mengadopsi Gambar 4.7 Laporan Tracer Study).
 */
export const prodiPipelineLine = (records) => {
    const prodis = [...new Set(records.map((r) => r.nama_prodi || 'Tanpa prodi'))];
    const grouped = prodis.map((prodi) => {
        const prodiRows = records.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi);
        const f6 = prodiRows.filter((r) => r.kode_pertanyaan === 'F6').map((r) => Number(r.value));
        const f7 = prodiRows.filter((r) => r.kode_pertanyaan === 'F7').map((r) => Number(r.value));
        const f7a = prodiRows.filter((r) => r.kode_pertanyaan === 'F7A' || r.kode_pertanyaan === 'F7a').map((r) => Number(r.value));

        return {
            prodi,
            count: new Set(prodiRows.map((r) => r.biodata_id)).size,
            dilamar: calculateMedian(f6),
            merespon: calculateMedian(f7),
            wawancara: calculateMedian(f7a),
        };
    }).filter((item) => item.count > 0).sort((a, b) => b.count - a.count);

    const labelsWithN = grouped.map((item) => `${item.prodi}\n(n=${item.count})`);

    const option = {
        ...baseOption(records.length),
        legend: {
            data: ['Perusahaan Dilamar', 'Merespon', 'Mewawancara'],
            bottom: 0,
            icon: 'circle',
            textStyle: { color: '#334155', fontWeight: 600 },
        },
        grid: { left: 16, right: 30, top: 28, bottom: 58, containLabel: true },
        xAxis: {
            type: 'category',
            data: labelsWithN,
            axisLabel: { color: '#334155', fontSize: 11, interval: 0 },
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        yAxis: {
            type: 'value',
            name: 'Median Jumlah Perusahaan',
            axisLabel: { color: '#64748B' },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } },
        },
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            formatter: (params) => {
                const item = grouped[params[0]?.dataIndex ?? 0] || {};
                return `<strong>${escapeHtml(item.prodi)}</strong> (n=${item.count})<br>Median dilamar: <strong>${formatNumber(item.dilamar, 0)}</strong><br>Median merespon: <strong>${formatNumber(item.merespon, 0)}</strong><br>Median wawancara: <strong>${formatNumber(item.wawancara, 0)}</strong>`;
            },
        },
        series: [
            {
                name: 'Perusahaan Dilamar',
                type: 'line',
                data: grouped.map((g) => g.dilamar),
                itemStyle: { color: '#5EBA7D' },
                lineStyle: { width: 3, color: '#5EBA7D' },
                symbol: 'circle',
                symbolSize: 8,
                label: { show: true, position: 'top', formatter: ({ value }) => formatNumber(value, 0) },
            },
            {
                name: 'Merespon',
                type: 'line',
                data: grouped.map((g) => g.merespon),
                itemStyle: { color: '#B91C1C' },
                lineStyle: { width: 3, color: '#B91C1C' },
                symbol: 'rect',
                symbolSize: 8,
                label: { show: true, position: 'bottom', formatter: ({ value }) => formatNumber(value, 0) },
            },
            {
                name: 'Mewawancara',
                type: 'line',
                data: grouped.map((g) => g.wawancara),
                itemStyle: { color: '#1E6B37' },
                lineStyle: { width: 3, color: '#1E6B37' },
                symbol: 'triangle',
                symbolSize: 8,
                label: { show: true, position: 'right', formatter: ({ value }) => formatNumber(value, 0) },
            },
        ],
    };

    const tableData = {
        columns: [
            { key: 'prodi', label: 'Program Studi' },
            { key: 'dilamar', label: 'Dilamar (Median)', align: 'right' },
            { key: 'merespon', label: 'Merespon (Median)', align: 'right' },
            { key: 'wawancara', label: 'Wawancara (Median)', align: 'right' },
            { key: 'count', label: 'Responden (n)', align: 'right' },
        ],
        rows: grouped.map((item) => ({
            prodi: item.prodi,
            dilamar: formatNumber(item.dilamar, 0),
            merespon: formatNumber(item.merespon, 0),
            wawancara: formatNumber(item.wawancara, 0),
            count: formatNumber(item.count, 0),
        })),
    };

    return { option, tableData };
};

/**
 * Donut chart proporsi dengan solid colors dan tabel data ringkasan.
 */
// Factory grafik donat (dipakai di Kelengkapan Profil, Status Pekerjaan, dll).
// Kalau mau ubah ukuran lubang donat, ubah radius ['48%', '72%']; kalau mau ubah posisi tengah, ubah center ['50%', '44%'].
export const donut = (series, selectedLabel, validResponses) => {
    // Urutkan kategori dari jumlah terbesar ke terkecil.
    const sorted = [...series].sort((left, right) => seriesMetric(right) - seriesMetric(left));
    // Ambil maksimal 5 kategori teratas agar donat tetap terbaca rapi.
    // Kategori 'belum' atau 'tidak' memakai abu-abu, sama seperti pada batang bertumpuk per prodi.
    const visible = sorted.slice(0, 5).map((item, index) => categoryDatum(item, index, selectedLabel, seriesMetric, '', isUnfilledCategory(seriesLabel(item)) ? analyticsColors.empty : null));
    // Gabungkan kategori urutan ke-6 dst menjadi satu irisan 'Kategori lainnya'.
    const remainder = sorted.slice(5).reduce((total, item) => total + seriesMetric(item), 0);
    if (remainder > 0) visible.push(categoryDatum({ label: 'Kategori lainnya', count: remainder }, 5, selectedLabel, seriesMetric));

    // Hitung total keseluruhan untuk perhitungan persentase di tabel.
    const totalCount = sorted.reduce((sum, item) => sum + seriesMetric(item), 0);

    const option = {
        ...baseOption(validResponses), // Mewarisi opsi dasar ECharts & teks N valid.
        // Legenda horizontal di bagian bawah kanvas yang bisa di-scroll jika banyak kategori.
        legend: { type: 'scroll', orient: 'horizontal', bottom: 0, textStyle: { color: '#475569' } },
        // Tooltip saat kursor diarahkan ke irisan donat: tampilkan nama, jumlah, persentase, dan N valid.
        tooltip: {
            ...baseOption().tooltip,
            formatter: ({ data, percent }) => `<strong>${escapeHtml(data.name)}</strong><br>Jumlah: <strong>${formatNumber(data.value)}</strong><br>Persentase: <strong>${formatNumber(percent)}%</strong><br>N valid: ${formatNumber(validResponses, 0)}`,
        },
        // Seri tunggal pie/donut; ubah radius untuk ketebalan cincin donat dan labelLine untuk panjang garis penunjuk.
        series: [{
            name: 'Proporsi',
            type: 'pie', // Tipe pie dengan radius dalam-luar membentuk donat.
            radius: ['48%', '72%'], // Radius dalam 48%, radius luar 72%.
            center: ['50%', '44%'], // Posisi pusat donat agak ke atas.
            selectedMode: 'single', // Mendukung klik memilih satu irisan pada satu waktu.
            minAngle: 4, // Sudut minimal irisan kecil agar tetap terlihat.
            avoidLabelOverlap: true, // Otomatis geser label luar jika berdekatan.
            itemStyle: { borderColor: '#FFFFFF', borderWidth: 2 }, // Pemisah putih tipis antaririsan.
            emphasis: { scale: true, scaleSize: 6, focus: 'self' }, // Efek membesar 6px saat irisan di-hover.
            label: { formatter: ({ name, value, percent }) => `${name}\n${formatPercentage(percent)} (${formatNumber(value, 0)})` }, // Nama kategori, persentase, dan jumlah di luar donat.
            labelLine: {
                show: true,
                length: 16,
                length2: 12,
                lineStyle: { color: analyticsColors.greenMid, width: 1.5 }, // Garis penunjuk label berwarna hijau sedang.
            },
            data: visible, // Data irisan sudah termasuk warna palet dan opacity dari categoryDatum().
        }],
        // Elemen teks di tengah lubang donat yang menampilkan angka total responden valid.
        graphic: [
            ...baseOption(validResponses).graphic,
            { type: 'text', left: 'center', top: '38%', silent: true, style: { text: formatNumber(validResponses, 0), fill: '#1E6B37', fontSize: 24, fontWeight: 800, textAlign: 'center' } },
            { type: 'text', left: 'center', top: '47%', silent: true, style: { text: 'respon valid', fill: '#64748B', fontSize: 11, textAlign: 'center' } },
        ],
    };

    // Data tabel ringkasan donat.
    const tableData = {
        columns: [
            { key: 'name', label: 'Kategori' },
            { key: 'count', label: 'Jumlah Alumni', align: 'right' },
            { key: 'percentage', label: 'Persentase', align: 'right' },
        ],
        rows: sorted.map((item) => {
            const count = seriesMetric(item);
            const percentage = totalCount > 0 ? Number(((count / totalCount) * 100).toFixed(1)) : 0;
            return {
                name: seriesLabel(item),
                count: formatNumber(count, 0),
                percentage: `${formatNumber(percentage)}%`,
            };
        }),
    };

    return { option, tableData };
};

/**
 * Treemap komposisi kategori.
 */
// Factory grafik treemap (dipakai di Sebaran Wilayah Kerja, Jenis Perusahaan, dll).
// Luas kotak proporsional terhadap nilai metrik; warna kotak berasal dari categoryDatum().
export const treemap = (series, selectedLabel, validResponses) => {
    // Saring item bernilai > 0 dan petakan ke format datum ECharts dengan sorotan selectedLabel.
    const dataItems = series
        .filter((item) => seriesMetric(item) > 0)
        .map((item, index) => categoryDatum(item, index, selectedLabel, seriesMetric));

    const option = {
        ...baseOption(validResponses), // Mewarisi opsi dasar ECharts & teks N valid.
        // Tooltip saat hover kotak treemap: tampilkan nama kategori, jumlah, dan persentase terhadap N valid.
        tooltip: {
            ...baseOption().tooltip,
            formatter: ({ data }) => `<strong>${escapeHtml(data.name)}</strong><br>Jumlah: <strong>${formatNumber(data.value)}</strong><br>${formatNumber((data.value / Math.max(validResponses, 1)) * 100)}% dari N valid`,
        },
        // Seri treemap; ubah label.formatter jika ingin mengubah format teks di dalam kotak.
        series: [{
            name: 'Komposisi',
            type: 'treemap',
            roam: false, // Matikan pan/zoom agar pengguna tidak tersesat saat scroll halaman.
            nodeClick: 'link', // Klik kotak diteruskan sebagai event seleksi, bukan zoom ke dalam node.
            breadcrumb: { show: true, bottom: 0 }, // Navigasi breadcrumb di bawah kanvas.
            top: 6,
            bottom: 28,
            label: { show: true, formatter: ({ name, value }) => `${name}\n${formatPercentage((value / Math.max(validResponses, 1)) * 100)} (${formatNumber(value, 0)})`, overflow: 'break' }, // Nama, jumlah, dan persentase di dalam kotak.
            upperLabel: { show: false },
            itemStyle: { borderColor: '#FFFFFF', borderWidth: 2, gapWidth: 2 }, // Celah putih 2px antarkotak.
            emphasis: { focus: 'ancestor' }, // Sorot node saat kursor diarahkan.
            data: dataItems,
        }],
    };

    // Data tabel ringkasan treemap.
    const tableData = {
        columns: [
            { key: 'name', label: 'Kategori' },
            { key: 'count', label: 'Jumlah', align: 'right' },
            { key: 'percentage', label: 'Persentase', align: 'right' },
        ],
        rows: dataItems.map((item) => ({
            name: item.name,
            count: formatNumber(item.value, 0),
            percentage: `${formatNumber((item.value / Math.max(validResponses, 1)) * 100)}%`,
        })),
    };

    return { option, tableData };
};

/**
 * Heatmap pola antarprogram studi tanpa decal, dengan nilai angka langsung di sel.
 */
// Factory grafik heatmap matriks (Program Studi di sumbu Y vs Kategori di sumbu X).
// mode: 'count' (jumlah alumni) atau 'percentage' (persentase dalam satu prodi).
export const heatmap = (records, selectedLabel, mode = 'count') => {
    // Ekstrak daftar prodi unik dan kategori jawaban unik dari records.
    const prodis = [...new Set(records.map((record) => record.nama_prodi || 'Tanpa prodi'))];
    const categories = [...new Set(records.map(recordCategory))];
    // Hitung total responden per prodi untuk pembagi saat mode === 'percentage'.
    const totalsByProdi = Object.fromEntries(prodis.map((prodi) => [prodi, records.filter((record) => (record.nama_prodi || 'Tanpa prodi') === prodi).length]));
    const values = [];

    // Bangun koordinat [xIndex, yIndex, value] untuk setiap sel matriks prodi x kategori.
    prodis.forEach((prodi, yIndex) => {
        categories.forEach((category, xIndex) => {
            const count = records.filter((record) => (record.nama_prodi || 'Tanpa prodi') === prodi && recordCategory(record) === category).length;
            const value = mode === 'percentage' ? Number(((count / Math.max(totalsByProdi[prodi], 1)) * 100).toFixed(1)) : count;
            values.push({
                value: [xIndex, yIndex, value], // Koordinat X, Y, dan intensitas nilai sel.
                category,
                prodi,
                count,
                itemStyle: { opacity: !selectedLabel || category === selectedLabel ? 1 : 0.22 }, // Redupkan kolom yang tidak dipilih.
            });
        });
    });

    // Nilai maksimum sel untuk skala warna visualMap.
    const maximum = Math.max(...values.map((item) => item.value[2]), 1);

    const option = {
        ...baseOption(records.length), // Mewarisi opsi dasar ECharts & teks N valid.
        // Margin area plot; atas untuk label kategori, kanan untuk bilah warna.
        grid: { left: 12, right: 150, top: 75, bottom: 24, containLabel: true },
        // Sumbu X (horizontal): daftar kategori jawaban.
        xAxis: {
            type: 'category',
            position: 'top',
            data: categories,
            axisLabel: { rotate: categories.length > 4 ? 26 : 0, color: '#334155', width: 110, overflow: 'truncate' }, // Putar 26 derajat jika > 4 kategori.
            splitArea: { show: false },
        },
        // Sumbu Y (vertikal): daftar program studi.
        yAxis: {
            type: 'category',
            data: prodis,
            axisLabel: { color: '#334155', width: 130, overflow: 'truncate' }, // Lebar maks label prodi 130px.
            splitArea: { show: false },
        },
        // Pengatur gradasi warna sel heatmap dari nilai terendah ke tertinggi; ubah inRange.color untuk ganti palet warna sel.
        visualMap: {
            min: 0,
            max: maximum,
            inRange: { color: analyticsSequentialPalette }, // Gradasi jumlah/proporsi bersama.
            text: [mode === 'percentage' ? 'Tinggi (%)' : 'Tinggi', 'Rendah'],
        },
        // Tooltip saat hover sel heatmap: tampilkan prodi, kategori, jumlah, dan persentase prodi.
        tooltip: {
            ...baseOption().tooltip,
            formatter: ({ data }) => `<strong>${escapeHtml(data.prodi)}</strong><br>${escapeHtml(data.category)}<br>Jumlah: <strong>${formatNumber(data.count, 0)}</strong>${mode === 'percentage' ? `<br>Proporsi prodi: <strong>${formatNumber(data.value[2])}%</strong>` : ''}`,
        },
        // Seri heatmap; angka di dalam sel otomatis disembunyikan jika total sel > 80 agar tidak penuh sesak.
        series: [{
            name: mode === 'percentage' ? 'Persentase' : 'Jumlah',
            type: 'heatmap',
            data: values,
            itemStyle: { borderColor: '#FFFFFF', borderWidth: 1 }, // Garis putih pemisah antarsel.
            label: {
                show: values.length <= 80, // Tampilkan angka di sel jika total sel <= 80.
                fontSize: 10,
                formatter: ({ value }) => value[2] > 0 ? `${formatNumber(value[2])}${mode === 'percentage' ? '%' : ''}` : '', // Kosongkan teks jika nilainya 0.
            },
            emphasis: { itemStyle: { shadowBlur: 6, shadowColor: 'rgba(15,23,42,.2)' } },
            progressive: 1000,
        }],
    };

    // Tabel ringkasan heatmap per prodi (total jawaban & kategori terbanyak).
    const tableData = {
        columns: [
            { key: 'prodi', label: 'Program Studi' },
            { key: 'total', label: 'Total Jawaban', align: 'right' },
            { key: 'topCategory', label: 'Kategori Terbanyak', align: 'left' },
        ],
        rows: prodis.map((prodi) => {
            const prodiValues = values.filter((v) => v.prodi === prodi);
            const total = prodiValues.reduce((sum, v) => sum + v.count, 0);
            const top = [...prodiValues].sort((a, b) => b.count - a.count)[0];
            return {
                prodi,
                total: formatNumber(total, 0),
                topCategory: top && top.count > 0 ? `${top.category} (${top.count})` : '-',
            };
        }),
    };

    return { option, tableData };
};

/**
 * Batang 100% bertumpuk antarprogram studi dengan tabel ringkasan.
 */
// Factory grafik batang bertumpuk 100% per program studi (dipakai di Kelengkapan Profil, Status Kerja, dll).
export const stackedByProdi = (records, selectedLabel) => {
    // Urutkan prodi dari jumlah responden terbanyak ke tersedikit.
    const prodis = [...new Set(records.map((record) => record.nama_prodi || 'Tanpa prodi'))]
        .sort((left, right) => {
            const leftTotal = records.filter((record) => (record.nama_prodi || 'Tanpa prodi') === left).length;
            const rightTotal = records.filter((record) => (record.nama_prodi || 'Tanpa prodi') === right).length;
            return rightTotal - leftTotal || left.localeCompare(right, 'id');
        });
    // Ekstrak daftar kategori jawaban unik.
    const categories = [...new Set(records.map(recordCategory))];

    const option = {
        ...baseOption(new Set(records.map((record) => record.biodata_id)).size), // Hitung N valid berdasarkan biodata_id unik.
        // Legenda horizontal scrollable di bagian bawah kanvas.
        legend: { type: 'scroll', bottom: 0, textStyle: { color: '#475569' } },
        // Margin area plot; containLabel: true mencegah nama prodi terpotong.
        grid: { left: 12, right: 24, top: 18, bottom: 52, containLabel: true },
        // Sumbu X (horizontal): skala tetap 0% - 100%.
        xAxis: { type: 'value', max: 100, axisLabel: { formatter: '{value}%', color: '#64748B' }, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        // Sumbu Y (vertikal): daftar prodi (inverse: true agar prodi terbanyak di atas).
        yAxis: { type: 'category', inverse: true, data: prodis, axisLabel: { color: '#334155', width: 140, overflow: 'truncate' } },
        // Tooltip per baris prodi dengan format angka persen.
        tooltip: { ...baseOption().tooltip, trigger: 'axis', axisPointer: { type: 'shadow' }, valueFormatter: (value) => `${formatNumber(value)}%` },
        // Buat satu seri batang bertumpuk untuk setiap kategori; ubah itemStyle.color untuk ganti warna segmen.
        series: categories.map((category, index) => ({
            name: category,
            type: 'bar',
            stack: 'total', // Semua kategori bertumpuk hingga total 100%.
            barMaxWidth: 26, // Ketebalan maksimal batang 26px.
            emphasis: { focus: 'series' },
            itemStyle: {
                // Kategori bermakna 'belum'/'tidak' diberi warna abu-abu slate '#CBD5E1', lainnya hijau UKDW '#1E6B37'.
                color: isUnfilledCategory(category) ? analyticsColors.empty : analyticsColors.scaleFive,
                opacity: !selectedLabel || selectedLabel === category ? 1 : 0.2, // Redupkan seri yang tidak dipilih.
            },
            label: { show: true, position: 'inside' }, // Isi, ukuran, dan warna angka diatur terpusat di normalizeAnalyticsOption().
            // Hitung persentase tiap kategori terhadap total responden di prodi tersebut.
            data: prodis.map((prodi) => {
                const prodiRows = records.filter((record) => (record.nama_prodi || 'Tanpa prodi') === prodi);
                const count = prodiRows.filter((record) => recordCategory(record) === category).length;
                return { value: Number(((count / Math.max(prodiRows.length, 1)) * 100).toFixed(1)), count };
            }),
        })),
    };

    // Data tabel ringkasan per program studi.
    const tableData = {
        columns: [
            { key: 'prodi', label: 'Program Studi' },
            { key: 'totalRespondents', label: 'Responden', align: 'right' },
            { key: 'dominantCategory', label: 'Kategori Dominan', align: 'left' },
        ],
        rows: prodis.map((prodi) => {
            const prodiRows = records.filter((r) => (r.nama_prodi || 'Tanpa prodi') === prodi);
            const counts = categories.map((cat) => ({
                cat,
                count: prodiRows.filter((r) => recordCategory(r) === cat).length,
            })).sort((a, b) => b.count - a.count);
            const top = counts[0];
            const pct = prodiRows.length > 0 && top ? ((top.count / prodiRows.length) * 100).toFixed(1) : 0;
            return {
                prodi,
                totalRespondents: formatNumber(prodiRows.length, 0),
                dominantCategory: top && top.count > 0 ? `${top.cat} (${pct}%)` : '-',
            };
        }),
    };

    return { option, tableData };
};

/**
 * Diagram Sankey untuk alur program studi ke kategori jawaban.
 */
export const sankey = (records, selectedLabel) => {
    const linksMap = new Map();
    records.forEach((record) => {
        const source = record.nama_prodi || 'Tanpa prodi';
        const target = recordCategory(record);
        const key = `${source}::${target}`;
        linksMap.set(key, { source, target, value: (linksMap.get(key)?.value || 0) + 1 });
    });
    const links = [...linksMap.values()];
    const nodes = [...new Set(links.flatMap((link) => [link.source, link.target]))].map((name) => ({
        name,
        itemStyle: { opacity: !selectedLabel || selectedLabel === name || links.some((link) => link.target === selectedLabel && link.source === name) ? 1 : 0.28 },
    }));

    const option = {
        ...baseOption(new Set(records.map((record) => record.biodata_id)).size),
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ dataType, data }) => dataType === 'edge' ? `${escapeHtml(data.source)} → ${escapeHtml(data.target)}<br><strong>${formatNumber(data.value, 0)} alumni</strong>` : `<strong>${escapeHtml(data.name)}</strong>`,
        },
        series: [{
            type: 'sankey',
            data: nodes,
            links,
            left: 16,
            right: 16,
            top: 16,
            bottom: 16,
            draggable: true,
            nodeAlign: 'justify',
            lineStyle: { color: 'gradient', curveness: 0.5, opacity: 0.35 },
            emphasis: { focus: 'adjacency', lineStyle: { opacity: 0.75 } },
            label: { color: '#334155', fontSize: 11 },
        }],
    };

    const tableData = {
        columns: [
            { key: 'source', label: 'Program Studi' },
            { key: 'target', label: 'Kategori Tujuan' },
            { key: 'value', label: 'Jumlah Alumni', align: 'right' },
        ],
        rows: links.sort((a, b) => b.value - a.value).slice(0, 15).map((link) => ({
            source: link.source,
            target: link.target,
            value: formatNumber(link.value, 0),
        })),
    };

    return { option, tableData };
};

/**
 * Box plot sebaran data per program studi dengan tabel statistik ringkasan.
 */
export const boxplot = (records, valueKey, currency = false) => {
    const groups = [...new Set(records.map((record) => record.nama_prodi || 'Universitas'))];
    const quantile = (sorted, percentile) => {
        if (!sorted.length) return 0;
        const position = (sorted.length - 1) * percentile;
        const base = Math.floor(position);
        const rest = position - base;
        return sorted[base + 1] === undefined ? sorted[base] : sorted[base] + rest * (sorted[base + 1] - sorted[base]);
    };

    const outliers = [];
    const statsTable = [];

    const values = groups.map((group, groupIndex) => {
        const sorted = records
            .filter((record) => (record.nama_prodi || 'Universitas') === group)
            .map((record) => Number(record[valueKey]))
            .filter(Number.isFinite)
            .sort((a, b) => a - b);

        const q1 = quantile(sorted, 0.25);
        const median = quantile(sorted, 0.5);
        const q3 = quantile(sorted, 0.75);
        const iqr = q3 - q1;
        const lowerLimit = q1 - (1.5 * iqr);
        const upperLimit = q3 + (1.5 * iqr);
        const whiskerMin = sorted.find((value) => value >= lowerLimit) ?? sorted[0] ?? 0;
        const whiskerMax = [...sorted].reverse().find((value) => value <= upperLimit) ?? sorted.at(-1) ?? 0;

        sorted.filter((value) => value < whiskerMin || value > whiskerMax).forEach((value) => outliers.push([groupIndex, value]));

        statsTable.push({
            group,
            n: sorted.length,
            q1,
            median,
            q3,
        });

        return [whiskerMin, q1, median, q3, whiskerMax];
    });

    const option = {
        ...baseOption(records.length),
        legend: { data: ['Distribusi', 'Outlier'], bottom: 0 },
        grid: { left: 16, right: 24, top: 20, bottom: groups.length > 6 ? 90 : 54, containLabel: true },
        xAxis: { type: 'category', data: groups, axisLabel: { rotate: groups.length > 5 ? 25 : 0, width: 120, overflow: 'truncate' } },
        yAxis: { type: 'value', axisLabel: { formatter: (value) => currency ? formatCompactCurrency(value) : formatNumber(value) }, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        dataZoom: groups.length > 8 ? [{ type: 'inside' }] : [],
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'item',
            formatter: ({ seriesType, name, value }) => {
                if (seriesType === 'scatter') return `<strong>${escapeHtml(groups[value[0]])}</strong><br>Outlier: ${currency ? formatCompactCurrency(value[1]) : formatNumber(value[1])}`;
                const statistics = value.length > 5 ? value.slice(-5) : value;
                const display = (item) => currency ? formatCompactCurrency(item) : formatNumber(item);
                return `<strong>${escapeHtml(name)}</strong><br>Whisker bawah: ${display(statistics[0])}<br>Q1: ${display(statistics[1])}<br>Median: ${display(statistics[2])}<br>Q3: ${display(statistics[3])}<br>Whisker atas: ${display(statistics[4])}`;
            },
        },
        series: [
            { name: 'Distribusi', type: 'boxplot', data: values, itemStyle: { color: '#8DD8AE', borderColor: '#1E6B37', borderWidth: 2 } },
            { name: 'Outlier', type: 'scatter', data: outliers, symbolSize: 7, itemStyle: { color: '#B91C1C' } },
        ],
    };

    const tableData = {
        columns: [
            { key: 'group', label: 'Program Studi' },
            { key: 'medianDisplay', label: 'Median', align: 'right' },
            { key: 'iqrDisplay', label: 'Q1 – Q3', align: 'right' },
            { key: 'nDisplay', label: 'Sampel (n)', align: 'right' },
        ],
        rows: statsTable.map((item) => ({
            group: item.group,
            medianDisplay: currency ? formatFullCurrency(item.median) : formatNumber(item.median, 1),
            iqrDisplay: currency ? `${formatCompactCurrency(item.q1)} – ${formatCompactCurrency(item.q3)}` : `${formatNumber(item.q1, 1)} – ${formatNumber(item.q3, 1)}`,
            nDisplay: formatNumber(item.n, 0),
        })),
    };

    return { option, tableData };
};

/**
 * Histogram waktu tunggu dengan 1 warna solid emerald dan garis batas median.
 */
// Factory histogram rentang waktu tunggu (0-3, 4-6, 7-12, >12 bulan) dengan garis referensi median.
export const waitHistogram = (records, median, selectedLabel) => {
    // Kelompokkan record ke 4 interval bulan dengan warna batang hijau UKDW '#1E6B37'.
    const bins = [
        { label: '0–3 bulan', min: 0, max: 3 },
        { label: '4–6 bulan', min: 4, max: 6 },
        { label: '7–12 bulan', min: 7, max: 12 },
        { label: '>12 bulan', min: 13, max: Number.POSITIVE_INFINITY },
    ].map((bin, index) => {
        const count = records.filter((record) => Number(record.months) >= bin.min && Number(record.months) <= bin.max).length;
        return categoryDatum({ ...bin, count, percentage: (count / Math.max(records.length, 1)) * 100 }, index, selectedLabel, seriesMetric, '', '#1E6B37');
    });

    const option = {
        ...baseOption(records.length),
        grid: { left: 16, right: 28, top: 34, bottom: 42, containLabel: true }, // Margin area plot.
        xAxis: { type: 'category', data: bins.map((bin) => bin.name), axisLabel: { color: '#334155', fontWeight: 600 } }, // 4 rentang bulan di sumbu X.
        yAxis: { type: 'value', name: 'Jumlah Alumni', splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } }, // Frekuensi di sumbu Y.
        tooltip: {
            ...baseOption().tooltip,
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            formatter: (params) => {
                const bin = params[0].data;
                return `<strong>${escapeHtml(bin.name)}</strong><br>Frekuensi: <strong>${formatNumber(bin.value, 0)}</strong><br>Persentase: <strong>${formatNumber(bin.percentage)}%</strong><br>Median keseluruhan: ${formatNumber(median)} bulan`;
            },
        },
        // Seri batang histogram (lebar maks 56px) disertai garis vertikal penanda posisi median.
        series: [{
            name: 'Frekuensi',
            type: 'bar',
            barMaxWidth: 56,
            data: bins,
            markLine: {
                silent: true,
                symbol: 'none',
                label: { formatter: `Median: ${formatNumber(median)} bln`, color: '#1E6B37', fontWeight: 700 },
                lineStyle: { color: '#1E6B37', type: 'dashed', width: 2 },
                data: [{ xAxis: median <= 3 ? '0–3 bulan' : median <= 6 ? '4–6 bulan' : median <= 12 ? '7–12 bulan' : '>12 bulan' }],
            },
        }],
    };

    const tableData = {
        columns: [
            { key: 'name', label: 'Rentang Waktu Tunggu' },
            { key: 'count', label: 'Jumlah Alumni', align: 'right' },
            { key: 'percentage', label: 'Persentase', align: 'right' },
        ],
        rows: bins.map((bin) => ({
            name: bin.name,
            count: formatNumber(bin.value, 0),
            percentage: `${formatNumber(bin.percentage)}%`,
        })),
    };

    return { option, tableData };
};

/**
 * Kurva kumulatif waktu tunggu memperoleh pekerjaan.
 */
export const cumulativeWait = (records) => {
    const values = records.map((record) => Number(record.months)).filter(Number.isFinite).sort((a, b) => a - b);
    const months = [...new Set(values)];
    const data = months.map((month) => [month, Number(((values.filter((value) => value <= month).length / Math.max(values.length, 1)) * 100).toFixed(1))]);

    const option = {
        ...baseOption(records.length),
        grid: { left: 16, right: 26, top: 22, bottom: 44, containLabel: true },
        xAxis: { type: 'value', name: 'Bulan ke-', nameLocation: 'middle', nameGap: 26, min: 0, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        yAxis: { type: 'value', name: 'Persentase Kumulatif', max: 100, axisLabel: { formatter: '{value}%' }, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        tooltip: { ...baseOption().tooltip, trigger: 'axis', formatter: (params) => `<strong>Bulan ke-${formatNumber(params[0].value[0])}</strong><br>${formatNumber(params[0].value[1])}% alumni telah memperoleh pekerjaan` },
        series: [{ name: 'Kumulatif', type: 'line', smooth: true, symbolSize: 6, lineStyle: { color: '#1E6B37', width: 3 }, itemStyle: { color: '#1E6B37' }, areaStyle: { color: 'rgba(13,84,43,.08)' }, data }],
    };

    const milestones = [1, 2, 3, 6, 12];
    const tableData = {
        columns: [
            { key: 'milestone', label: 'Bulan Target' },
            { key: 'cumulativeDisplay', label: 'Capaian Kumulatif', align: 'right' },
        ],
        rows: milestones.map((m) => {
            const count = values.filter((v) => v <= m).length;
            const pct = values.length ? ((count / values.length) * 100).toFixed(1) : 0;
            return {
                milestone: `≤ ${m} bulan`,
                cumulativeDisplay: `${formatNumber(pct)}% (${formatNumber(count, 0)} alumni)`,
            };
        }),
    };

    return { option, tableData };
};

/**
 * Radar penilaian metode pembelajaran atau kompetensi.
 */
export const radar = (series, competency = false) => {
    const validCount = Math.max(...series.map((item) => Number(item.count || 0)), 0);

    const option = {
        ...baseOption(validCount),
        legend: { data: competency ? ['Saat lulus', 'Dibutuhkan'] : ['Median penilaian'], bottom: 0 },
        radar: {
            center: ['50%', '47%'],
            radius: '66%',
            indicator: series.map((item) => ({ name: seriesLabel(item), max: 5 })),
            axisName: { color: '#334155', fontSize: 11 },
            splitArea: { areaStyle: { color: ['#FFFFFF', '#F8FAFC'] } },
            splitLine: { lineStyle: { color: '#CBD5E1' } },
        },
        tooltip: { ...baseOption().tooltip, trigger: 'item' },
        series: [{
            type: 'radar',
            data: competency
                ? [
                    { name: 'Saat lulus', value: series.map((item) => Number(item.graduation_score || 0)), areaStyle: { color: 'rgba(37,99,235,.15)' }, lineStyle: { color: '#5EBA7D', width: 2 }, itemStyle: { color: '#5EBA7D' } },
                    { name: 'Dibutuhkan', value: series.map((item) => Number(item.need_score || 0)), areaStyle: { color: 'rgba(13,84,43,.15)' }, lineStyle: { color: '#1E6B37', width: 2 }, itemStyle: { color: '#1E6B37' } },
                ]
                : [{ name: 'Median penilaian', value: series.map((item) => Number(item.score || 0)), areaStyle: { color: 'rgba(13,84,43,.15)' }, lineStyle: { color: '#1E6B37', width: 2 }, itemStyle: { color: '#1E6B37' } }],
        }],
    };

    const tableData = {
        columns: competency
            ? [
                { key: 'name', label: 'Dimensi Kompetensi' },
                { key: 'grad', label: 'Saat Lulus', align: 'right' },
                { key: 'need', label: 'Dibutuhkan', align: 'right' },
            ]
            : [
                { key: 'name', label: 'Metode Pembelajaran' },
                { key: 'score', label: 'Median Skor (1-5)', align: 'right' },
            ],
        rows: series.map((item) => competency ? {
            name: seriesLabel(item),
            grad: formatNumber(item.graduation_score, 2),
            need: formatNumber(item.need_score, 2),
        } : {
            name: seriesLabel(item),
            score: formatNumber(item.score, 1),
        }),
    };

    return { option, tableData };
};

/**
 * Diagram Dumbbell untuk selisih skor kompetensi.
 */
export const dumbbell = (series) => {
    const sorted = [...series].sort((left, right) => Number(right.gap || 0) - Number(left.gap || 0));

    const option = {
        ...baseOption(Math.max(...sorted.map((item) => Number(item.count || 0)), 0)),
        grid: { left: 16, right: 32, top: 20, bottom: 30, containLabel: true },
        xAxis: { type: 'value', min: 0, max: 5, interval: 1, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        yAxis: { type: 'category', inverse: true, data: sorted.map(seriesLabel), axisLabel: { width: 160, overflow: 'truncate' } },
        tooltip: { ...baseOption().tooltip, formatter: ({ data }) => `<strong>${escapeHtml(data.name)}</strong><br>Saat lulus: <strong>${formatNumber(data.value[0], 2)}</strong><br>Dibutuhkan: <strong>${formatNumber(data.value[1], 2)}</strong><br>Gap: <strong>${formatNumber(data.value[1] - data.value[0], 2)}</strong>` },
        series: [{
            name: 'Gap kompetensi',
            type: 'custom',
            renderItem: (params, api) => {
                const graduation = api.coord([api.value(0), api.value(2)]);
                const need = api.coord([api.value(1), api.value(2)]);
                return {
                    type: 'group',
                    children: [
                        { type: 'line', shape: { x1: graduation[0], y1: graduation[1], x2: need[0], y2: need[1] }, style: { stroke: '#CBD5E1', lineWidth: 4 } },
                        { type: 'circle', shape: { cx: graduation[0], cy: graduation[1], r: 7 }, style: { fill: '#5EBA7D' } },
                        { type: 'circle', shape: { cx: need[0], cy: need[1], r: 7 }, style: { fill: '#1E6B37' } },
                    ],
                };
            },
            encode: { x: [0, 1], y: 2 },
            data: sorted.map((item, index) => ({ name: seriesLabel(item), value: [Number(item.graduation_score || 0), Number(item.need_score || 0), index] })),
        }],
    };

    const tableData = {
        columns: [
            { key: 'name', label: 'Dimensi' },
            { key: 'grad', label: 'Saat Lulus', align: 'right' },
            { key: 'need', label: 'Dibutuhkan', align: 'right' },
            { key: 'gap', label: 'Gap', align: 'right' },
        ],
        rows: sorted.map((item) => ({
            name: seriesLabel(item),
            grad: formatNumber(item.graduation_score, 2),
            need: formatNumber(item.need_score, 2),
            gap: formatNumber(Number(item.need_score || 0) - Number(item.graduation_score || 0), 2),
        })),
    };

    return { option, tableData };
};

/**
 * Diagram Funnel proses lamaran pekerjaan.
 */
export const funnel = (series) => {
    const option = {
        ...baseOption(Math.max(...series.map((item) => Number(item.count || 0)), 0)),
        tooltip: { ...baseOption().tooltip, formatter: ({ data }) => `<strong>${escapeHtml(data.name)}</strong><br>Median: <strong>${formatNumber(data.value)}</strong><br>Jawaban valid: ${formatNumber(data.count, 0)}` },
        series: [{
            name: 'Tahap lamaran',
            type: 'funnel',
            left: '10%',
            width: '80%',
            top: 20,
            bottom: 24,
            minSize: '16%',
            maxSize: '100%',
            sort: 'descending',
            gap: 4,
            label: { show: true, position: 'inside', formatter: '{b}: {c}', fontWeight: 700 },
            emphasis: { focus: 'self' },
            data: series.map((item, index) => ({ name: seriesLabel(item), value: Number(item.median || 0), count: item.count, itemStyle: { color: analyticsPalette[index] } })),
        }],
    };

    const tableData = {
        columns: [
            { key: 'name', label: 'Tahapan Lamaran' },
            { key: 'medianDisplay', label: 'Median Perusahaan', align: 'right' },
            { key: 'count', label: 'Responden Valid', align: 'right' },
        ],
        rows: series.map((item) => ({
            name: seriesLabel(item),
            medianDisplay: formatNumber(item.median, 1),
            count: formatNumber(item.count || 0, 0),
        })),
    };

    return { option, tableData };
};

/**
 * Scatter plot F6 terhadap F7.
 */
export const pipelineScatter = (records) => {
    const grouped = new Map();
    records.forEach((record) => {
        const current = grouped.get(record.biodata_id) || { nama: record.nama, prodi: record.nama_prodi };
        current[record.kode_pertanyaan] = Number(record.value);
        grouped.set(record.biodata_id, current);
    });
    const data = [...grouped.values()].filter((item) => Number.isFinite(item.F6) && Number.isFinite(item.F7)).map((item) => ({ name: item.nama, prodi: item.prodi, value: [item.F6, item.F7] }));

    const option = {
        ...baseOption(data.length),
        grid: { left: 16, right: 24, top: 18, bottom: 48, containLabel: true },
        xAxis: { type: 'value', name: 'Lamaran', nameLocation: 'middle', nameGap: 26, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        yAxis: { type: 'value', name: 'Respons', splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        tooltip: { ...baseOption().tooltip, formatter: ({ data: point }) => `<strong>${escapeHtml(point.name)}</strong><br>${escapeHtml(point.prodi)}<br>Lamaran: ${formatNumber(point.value[0], 0)}<br>Respons: ${formatNumber(point.value[1], 0)}` },
        series: [{ name: 'Alumni', type: 'scatter', symbolSize: 9, data, itemStyle: { color: '#5EBA7D', opacity: 0.72 } }],
    };

    const tableData = {
        columns: [
            { key: 'name', label: 'Nama Alumni' },
            { key: 'prodi', label: 'Program Studi' },
            { key: 'applied', label: 'Dilamar', align: 'right' },
            { key: 'responded', label: 'Merespon', align: 'right' },
        ],
        rows: data.slice(0, 15).map((item) => ({
            name: item.name,
            prodi: item.prodi,
            applied: formatNumber(item.value[0], 0),
            responded: formatNumber(item.value[1], 0),
        })),
    };

    return { option, tableData };
};

/**
 * Scatter plot gaji terhadap ambang UMP.
 */
export const salaryScatter = (records) => {
    const meetsRows = records.filter((record) => record.meets_ump === true);
    const belowRows = records.filter((record) => record.meets_ump === false);
    const notComparableRows = records.filter((record) => record.meets_ump === null || record.meets_ump === undefined);

    const option = {
        ...baseOption(records.length),
        // Urutan seri mengikuti legenda: di atas ambang, di bawah ambang, lalu belum dapat dibandingkan.
        themePalette: ['#1E6B37', '#B91C1C', '#CBD5E1'],
        legend: { data: ['Di atas 1,2× UMP', 'Di bawah 1,2× UMP', 'Belum dapat dibandingkan'], bottom: 0 },
        grid: { left: 16, right: 24, top: 18, bottom: 52, containLabel: true },
        xAxis: { type: 'value', name: 'Ambang 1,2 × UMP', nameLocation: 'middle', nameGap: 28, axisLabel: { formatter: formatCompactCurrency }, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        yAxis: { type: 'value', name: 'Gaji alumni', axisLabel: { formatter: formatCompactCurrency }, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        tooltip: { ...baseOption().tooltip, formatter: ({ data }) => `<strong>${escapeHtml(data.name)}</strong><br>${escapeHtml(data.prodi)}<br>${escapeHtml(data.company)}<br>Gaji: <strong>${formatCompactCurrency(data.value[1])}</strong><br>Ambang: ${formatCompactCurrency(data.value[0])}<br>Status: ${data.status}` },
        series: [
            { name: 'Di atas 1,2× UMP', type: 'scatter', symbolSize: 10, data: meetsRows.map((record) => ({ name: record.nama, prodi: record.nama_prodi, company: record.nama_perusahaan, status: 'Di atas 1,2× UMP', value: [Number(record.threshold), Number(record.salary)] })), itemStyle: { color: '#1E6B37', opacity: 0.75 } },
            { name: 'Di bawah 1,2× UMP', type: 'scatter', symbolSize: 10, data: belowRows.map((record) => ({ name: record.nama, prodi: record.nama_prodi, company: record.nama_perusahaan, status: 'Di bawah 1,2× UMP', value: [Number(record.threshold), Number(record.salary)] })), itemStyle: { color: '#B91C1C', opacity: 0.75 } },
            { name: 'Belum dapat dibandingkan', type: 'scatter', symbolSize: 10, data: notComparableRows.filter((record) => Number.isFinite(Number(record.salary)) && Number.isFinite(Number(record.threshold))).map((record) => ({ name: record.nama, prodi: record.nama_prodi, company: record.nama_perusahaan, status: 'Belum dapat dibandingkan', value: [Number(record.threshold), Number(record.salary)] })), itemStyle: { color: '#CBD5E1', opacity: 0.75 } },
        ],
    };

    const tableData = {
        columns: [
            { key: 'name', label: 'Nama Alumni' },
            { key: 'company', label: 'Perusahaan' },
            { key: 'salary', label: 'Gaji Aktual', align: 'right' },
            { key: 'status', label: 'Status UMP', align: 'center' },
        ],
        rows: records.slice(0, 15).map((record) => ({
            name: record.nama,
            company: record.nama_perusahaan || '-',
            salary: formatFullCurrency(record.salary),
            status: record.meets_ump ? 'Memenuhi 1,2×' : 'Belum Memenuhi',
        })),
    };

    return { option, tableData };
};

/**
 * Bullet status persentase pemenuhan 1,2x UMP.
 */
export const bullet = (positive, negative, positiveLabel, negativeLabel) => {
    const total = Math.max(positive + negative, 1);
    const posPct = Number(((positive / total) * 100).toFixed(1));
    const negPct = Number(((negative / total) * 100).toFixed(1));

    const option = {
        ...baseOption(total),
        legend: { data: [positiveLabel, negativeLabel], bottom: 0 },
        grid: { left: 18, right: 18, top: 40, bottom: 44, containLabel: true },
        xAxis: { type: 'value', max: 100, axisLabel: { formatter: '{value}%' }, splitLine: { show: false } },
        yAxis: { type: 'category', data: ['Komposisi'], axisTick: { show: false }, axisLine: { show: false } },
        tooltip: { ...baseOption().tooltip, trigger: 'axis', axisPointer: { type: 'shadow' }, valueFormatter: (value) => `${formatNumber(value)}%` },
        series: [
            { name: positiveLabel, type: 'bar', stack: 'total', barWidth: 38, itemStyle: { color: '#1E6B37' }, label: { show: posPct >= 10, position: 'inside', formatter: `${posPct}%`, color: '#FFFFFF', fontWeight: 700 }, data: [posPct] },
            { name: negativeLabel, type: 'bar', stack: 'total', barWidth: 38, itemStyle: { color: '#B91C1C' }, label: { show: negPct >= 10, position: 'inside', formatter: `${negPct}%`, color: '#FFFFFF', fontWeight: 700 }, data: [negPct] },
        ],
    };

    const tableData = {
        columns: [
            { key: 'status', label: 'Status Kelayakan' },
            { key: 'count', label: 'Jumlah Alumni', align: 'right' },
            { key: 'percentage', label: 'Persentase', align: 'right' },
        ],
        rows: [
            { status: positiveLabel, count: formatNumber(positive, 0), percentage: `${posPct}%` },
            { status: negativeLabel, count: formatNumber(negative, 0), percentage: `${negPct}%` },
        ],
    };

    return { option, tableData };
};

/**
 * Batang divergen F3 (sebelum vs sesudah lulus).
 */
export const diverging = (series, selectedLabel, validResponses) => {
    const normalized = series.map((item, index) => {
        const label = seriesLabel(item);
        const isBefore = label.toLowerCase().includes('sebelum');
        const value = seriesMetric(item) * (isBefore ? -1 : 1);
        return { ...categoryDatum(item, index, selectedLabel, seriesMetric, '', isBefore ? '#5EBA7D' : '#1E6B37'), value, absoluteValue: seriesMetric(item) };
    });

    const option = {
        ...baseOption(validResponses),
        grid: { left: 18, right: 18, top: 22, bottom: 44, containLabel: true },
        xAxis: { type: 'value', axisLabel: { formatter: (value) => Math.abs(value) }, splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } },
        yAxis: { type: 'category', data: normalized.map((item) => item.name), axisLabel: { width: 170, overflow: 'truncate' } },
        tooltip: { ...baseOption().tooltip, formatter: ({ data }) => `<strong>${escapeHtml(data.name)}</strong><br>Jumlah: <strong>${formatNumber(data.absoluteValue, 0)}</strong><br>${data.value < 0 ? 'Sebelum kelulusan' : 'Setelah atau saat kelulusan'}` },
        series: [{ name: 'Alumni', type: 'bar', data: normalized, label: { show: true, formatter: ({ data }) => formatNumber(data.absoluteValue, 0), position: 'inside' } }],
    };

    const tableData = {
        columns: [
            { key: 'name', label: 'Kategori Waktu' },
            { key: 'timing', label: 'Posisi Kelulusan' },
            { key: 'count', label: 'Jumlah Alumni', align: 'right' },
        ],
        rows: normalized.map((item) => ({
            name: item.name,
            timing: item.value < 0 ? 'Sebelum Lulus' : 'Setelah Lulus',
            count: formatNumber(item.absoluteValue, 0),
        })),
    };

    return { option, tableData };
};

/**
 * Grouped bar response rate universitas per prodi.
 */
// Factory grafik batang berkelompok untuk membandingkan Populasi Target vs Responden Mengisi per prodi.
export const responseGroupedBar = (series) => {
    const totalPop = series.reduce((sum, item) => sum + Number(item.population || 0), 0); // Total populasi kohort untuk N valid.

    const option = {
        ...baseOption(totalPop),
        legend: { data: ['Populasi Target', 'Responden Mengisi'], bottom: 0 }, // Letak akhir (kanan) diatur normalizeChartLegend().
        grid: { left: 16, right: 22, top: 20, bottom: 64, containLabel: true }, // Margin area plot.
        xAxis: { type: 'category', data: series.map(seriesLabel), axisLabel: { rotate: series.length > 5 ? 26 : 0, width: 110, overflow: 'truncate' } }, // Daftar prodi di sumbu X.
        yAxis: { type: 'value', name: 'Jumlah Alumni', splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } } }, // Jumlah alumni di sumbu Y.
        tooltip: { ...baseOption().tooltip, trigger: 'axis', axisPointer: { type: 'shadow' } }, // Tooltip per prodi.
        // Dua seri batang berdampingan: abu-abu slate '#CBD5E1' untuk Populasi Target & hijau UKDW '#1E6B37' untuk Responden Mengisi.
        series: [
            { name: 'Populasi Target', type: 'bar', barMaxWidth: 28, itemStyle: { color: '#CBD5E1' }, data: series.map((item) => Number(item.population || 0)) },
            { name: 'Responden Mengisi', type: 'bar', barMaxWidth: 28, itemStyle: { color: '#1E6B37' }, data: series.map((item) => Number(item.respondents || 0)) },
        ],
    };

    const tableData = {
        columns: [
            { key: 'name', label: 'Program Studi' },
            { key: 'population', label: 'Populasi Kohort', align: 'right' },
            { key: 'respondents', label: 'Responden', align: 'right' },
            { key: 'rate', label: 'Response Rate', align: 'right' },
        ],
        rows: series.map((item) => {
            const pop = Number(item.population || 0);
            const resp = Number(item.respondents || 0);
            const rate = pop > 0 ? ((resp / pop) * 100).toFixed(1) : '0';
            return {
                name: seriesLabel(item),
                population: formatNumber(pop, 0),
                respondents: formatNumber(resp, 0),
                rate: `${formatNumber(rate)}%`,
            };
        }),
    };

    return { option, tableData };
};

/**
 * Factory pembangun definisi visualisasi dan data pendukung untuk 16 indikator analitik.
 */
// Dipanggil oleh komponen indikator 1-16 untuk menghasilkan array tab (views) lengkap dengan option, tableData, dan height.
export const buildAnalyticsChartDefinitions = ({ chart, selectedChart, selectedLabel = '', heatmapMode = 'count' }) => {
    const series = chart?.series || []; // Data agregasi ringkasan dari backend.
    const records = chart?.records || []; // Data baris individu alumni untuk heatmap, boxplot, dan drill-down.
    const validResponses = chart?.summary?.answered_count || chart?.summary?.response_count || records.length; // Total responden valid.

    // Helper pembungkus kartu standar batang horizontal (hijau UKDW '#1E6B37').
    const genericBar = () => {
        const { option, tableData } = horizontalBar(series, chart.type, selectedLabel, validResponses, 'Jumlah', '#1E6B37');
        return {
            key: 'distribution',
            title: 'Distribusi utama',
            description: 'Pilih baris pada grafik atau tabel untuk menyaring visual terkait dan melihat detail responden.',
            option,
            tableData,
            rows: records,
            height: Math.max(340, Math.min(series.length * 38 + 90, 640)), // Tinggi dinamis 340px - 640px.
        };
    };

    // Helper pembungkus kartu standar heatmap antarprodi.
    const genericHeatmap = () => {
        const { option, tableData } = heatmap(records, selectedLabel, heatmapMode);
        return {
            key: 'heatmap',
            title: 'Pola antarprogram studi',
            description: heatmapMode === 'percentage'
                ? 'Intensitas dan angka sel menunjukkan persentase kategori dalam setiap program studi.'
                : 'Intensitas dan angka sel menunjukkan jumlah record pada setiap kategori dan program studi.',
            option,
            tableData,
            rows: records,
            height: Math.max(360, Math.min(new Set(records.map((item) => item.nama_prodi)).size * 34 + 140, 580)), // Tinggi dinamis 360px - 580px.
        };
    };

    // Helper pembungkus kartu standar batang bertumpuk 100% per prodi.
    const genericStacked = () => {
        const { option, tableData } = stackedByProdi(records, selectedLabel);
        return {
            key: 'stacked',
            title: 'Komposisi per program studi',
            description: 'Setiap batang dinormalisasi menjadi 100% agar prodi dengan jumlah responden berbeda tetap dapat dibandingkan.',
            option,
            tableData,
            rows: records,
            height: Math.max(340, Math.min(new Set(records.map((item) => item.nama_prodi)).size * 34 + 110, 560)), // Tinggi dinamis 340px - 560px.
        };
    };

    // Helper pembungkus kartu standar donat proporsi universitas (tinggi tetap 380px).
    const genericDonut = () => {
        const { option, tableData } = donut(series, selectedLabel, validResponses);
        return {
            key: 'donut',
            title: 'Proporsi universitas',
            description: 'Menampilkan distribusi kategori proporsi keseluruhan universitas.',
            option,
            tableData,
            rows: records,
            height: 380,
        };
    };

    // Helper pembungkus kartu standar treemap (tinggi tetap 380px).
    const genericTreemap = () => {
        const { option, tableData } = treemap(series, selectedLabel, validResponses);
        return {
            key: 'treemap',
            title: 'Komposisi kategori',
            description: 'Luas petak mengikuti jumlah jawaban aktual; klik petak untuk memilih kategori.',
            option,
            tableData,
            rows: records,
            height: 380,
        };
    };

    // Helper pembungkus kartu standar diagram aliran Sankey (tinggi tetap 420px).
    const genericSankey = () => {
        const { option, tableData } = sankey(records, selectedLabel);
        return {
            key: 'sankey',
            title: 'Aliran program studi ke kategori',
            description: 'Aliran hubungan program studi dan kategori jawaban aktual.',
            option,
            tableData,
            rows: records,
            height: 420,
        };
    };

    // Kamus definisi chart per indikator spesifik
    const definitions = {
        response_rate: [
            (() => {
                const { option, tableData } = responseGroupedBar(series);
                return { key: 'grouped', title: 'Populasi dan responden per program studi', description: 'Perbandingan jumlah alumni kohort dengan responden pengisi kuesioner universitas.', option, tableData, rows: records, height: 400 };
            })(),
            (() => {
                const { option, tableData } = horizontalBar(series, 'response_rate', selectedLabel, chart.summary?.population || records.length, 'Response rate (%)', '#1E6B37');
                return { key: 'rate', title: 'Response rate per program studi', description: 'Urutan capaian persentase partisipasi per program studi.', option, tableData, rows: records, height: 400 };
            })(),
            genericHeatmap(),
        ],
        learning_methods: [
            (() => {
                const { option, tableData } = methodsLine(series, validResponses);
                return { key: 'methods_line', title: 'Penekanan metode pembelajaran (median)', description: 'Tren nilai median penekanan metode belajar (mengadopsi Gambar 4.3 Laporan Tracer Study).', option, tableData, rows: records, height: 380 };
            })(),
            (() => {
                const { option, tableData } = horizontalBar(series, 'learning_methods', selectedLabel, validResponses, 'Median skor', '#1E6B37');
                return { key: 'likert', title: 'Perbandingan median metode', description: 'Metode diurutkan dari skor paling ditekankan ke paling kurang ditekankan dengan 1 warna konsisten.', option, tableData, rows: records, height: 380 };
            })(),
            genericHeatmap(),
        ],
        job_search_start: [
            (() => {
                const { option, tableData } = diverging(series, selectedLabel, validResponses);
                return { key: 'diverging', title: 'Posisi waktu terhadap kelulusan', description: 'Kategori sebelum lulus ditempatkan di kiri dan setelah lulus di kanan.', option, tableData, rows: records, height: 360 };
            })(),
            genericBar(),
            genericHeatmap(),
        ],
        job_search_methods: [genericBar(), genericTreemap(), genericHeatmap()],
        wait_time: [
            (() => {
                const { option, tableData } = prodiMetricLine(records, 'months', 'Median Waktu Tunggu', 'Median (Bulan)');
                return { key: 'prodi_line', title: 'Waktu memperoleh pekerjaan per program studi', description: 'Median bulan waktu tunggu alumni per program studi dengan ukuran sampel n (mengadopsi Gambar 4.6 Laporan Tracer Study).', option, tableData, rows: records, height: 390 };
            })(),
            (() => {
                const { option, tableData } = waitHistogram(records, chart.summary?.median_months || 0, selectedLabel);
                return { key: 'histogram', title: 'Distribusi waktu tunggu', description: 'Frekuensi alumni pada interval bulan aktual dengan garis referensi median.', option, tableData, rows: records, height: 380 };
            })(),
            (() => {
                const { option, tableData } = boxplot(records, 'months');
                return { key: 'boxplot', title: 'Box plot sebaran waktu tunggu per program studi', description: 'Whisker menggunakan 1,5 × IQR; titik di luar batas adalah outlier.', option, tableData, rows: records, height: 410 };
            })(),
            (() => {
                const { option, tableData } = cumulativeWait(records);
                return { key: 'cumulative', title: 'Kurva kumulatif memperoleh pekerjaan', description: 'Persentase kumulatif alumni yang memperoleh pekerjaan dari bulan ke bulan.', option, tableData, rows: records, height: 380 };
            })(),
        ],
        application_pipeline: [
            (() => {
                const { option, tableData } = prodiPipelineLine(records);
                return { key: 'pipeline_line', title: 'Jumlah perusahaan dilamar, merespon, dan wawancara per program studi', description: 'Perbandingan median tiga tahapan lamaran per prodi (mengadopsi Gambar 4.7 Laporan Tracer Study).', option, tableData, rows: records, height: 410 };
            })(),
            (() => {
                const { option, tableData } = horizontalBar(series, 'application_pipeline', selectedLabel, validResponses, 'Median tahapan', '#1E6B37');
                return { key: 'stages', title: 'Median tahapan lamaran universitas', description: 'Perbandingan median lamaran, respons, dan wawancara universitas.', option, tableData, rows: records, height: 330 };
            })(),
            (() => {
                const { option, tableData } = funnel(series);
                return { key: 'funnel', title: 'Funnel proses lamaran', description: 'Penyusutan dari jumlah lamaran menuju panggilan wawancara.', option, tableData, rows: records, height: 380 };
            })(),
            (() => {
                const { option, tableData } = pipelineScatter(records);
                return { key: 'scatter', title: 'Hubungan lamaran dan respons individu', description: 'Setiap titik adalah alumni dengan pasangan jawaban F6 dan F7.', option, tableData, rows: records, height: 390 };
            })(),
        ],
        employment_status: [genericDonut(), genericStacked(), genericSankey()],
        job_search_activity: [genericDonut(), genericStacked(), genericHeatmap()],
        workplace_type: [genericTreemap(), genericDonut(), genericStacked()],
        further_study: [genericSankey(), genericStacked(), genericTreemap()],
        salary_vs_ump: [
            (() => {
                const { option, tableData } = prodiMetricLine(records, 'salary', 'Median Gaji', 'Rupiah', true);
                return { key: 'prodi_salary_line', title: 'Pendapatan per bulan per program studi', description: 'Median gaji alumni per program studi dalam rupiah (mengadopsi Gambar 4.12 Laporan Tracer Study).', option, tableData, rows: records, height: 410 };
            })(),
            (() => {
                const { option, tableData } = boxplot(records, 'salary', true);
                return { key: 'boxplot', title: 'Sebaran gaji per program studi', description: 'Median, kuartil, whisker 1,5 × IQR, dan outlier gaji alumni.', option, tableData, rows: records, height: 430 };
            })(),
            (() => {
                const { option, tableData } = bullet(chart.summary?.meeting_count || 0, chart.summary?.below_count || 0, 'Memenuhi 1,2× UMP', 'Belum memenuhi');
                return { key: 'bullet', title: 'Pemenuhan ambang 1,2 × UMP', description: 'Proporsi alumni yang gajinya memenuhi vs belum memenuhi ambang provinsi.', option, tableData, rows: records, height: 280 };
            })(),
            (() => {
                const { option, tableData } = salaryScatter(records);
                return { key: 'scatter', title: 'Gaji aktual terhadap ambang provinsi', description: 'Sebaran alumni terhadap ambang provinsi kerja.', option, tableData, rows: records, height: 420 };
            })(),
        ],
        field_alignment: [genericStacked(), genericHeatmap(), genericSankey()],
        education_alignment: [
            genericStacked(),
            genericHeatmap(),
            (() => {
                const { option, tableData } = horizontalBar(series, chart.type, selectedLabel, validResponses, 'Jumlah', '#1E6B37');
                return { key: 'rate', title: 'Distribusi keselarasan pendidikan', description: 'Perbandingan proporsi keselarasan pendidikan alumni.', option, tableData, rows: records, height: 380 };
            })(),
        ],
        mismatch_reasons: [genericBar(), genericTreemap(), genericHeatmap()],
        competency_gap: [
            (() => {
                const { option, tableData } = competencyLine(series, validResponses);
                return { key: 'competency_line', title: 'Perbandingan kompetensi saat lulus dan yang diperlukan (Means)', description: 'Grafik garis perbandingan skor penguasaan saat lulus vs kebutuhan pekerjaan (mengadopsi Gambar 4.17 Laporan Tracer Study).', option, tableData, rows: records, height: 420 };
            })(),
            (() => {
                const { option, tableData } = dumbbell(series);
                return { key: 'dumbbell', title: 'Rentang gap kompetensi', description: 'Dua titik dan garis rentang memperlihatkan selisih kompetensi pada setiap dimensi.', option, tableData, rows: records, height: Math.max(360, series.length * 42 + 90) };
            })(),
            (() => {
                const { option, tableData } = radar(series, true);
                return { key: 'radar', title: 'Profil radar kompetensi', description: 'Visualisasi jaring laba-laba untuk perbandingan dimensi pada skala 1-5.', option, tableData, rows: records, height: 420 };
            })(),
            genericHeatmap(),
        ],
        profile_completion: [genericDonut(), genericStacked(), genericHeatmap()],
        work_location: [genericBar(), genericTreemap(), genericHeatmap()],
    };

    return definitions[selectedChart] || [genericBar(), genericHeatmap()];
};
