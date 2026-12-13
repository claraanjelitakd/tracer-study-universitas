/**
 * Opsi ECharts bersama untuk grafik Analitik Program Studi.
 *
 * File ini hanya berisi fungsi pembentuk opsi dan ukuran grafik. Logika
 * pemilihan bagian, tab, dan event klik tetap berada di masing-masing file
 * `categories/*.vue` agar mudah dibaca saat live coding.
 */

// Memecah label panjang per kata agar sumbu Y tidak bertumpuk pada grafik horizontal dan tidak terpotong (...).
export const wrapChartLabel = (label, maxLength = 36) => {
    const lines = []; // Penampung baris-baris hasil pemecahan teks.
    let current = ''; // Penampung baris yang sedang dirangkai.

    // Pecah label berdasarkan spasi, lalu gabungkan kata demi kata hingga batas maxLength.
    String(label || '').split(/\s+/).forEach((word) => {
        if ((`${current} ${word}`).trim().length > maxLength && current) {
            lines.push(current); // Simpan baris yang sudah penuh.
            current = word;      // Mulai baris baru dengan kata berikutnya.
        } else {
            current = `${current} ${word}`.trim(); // Tambahkan kata ke baris aktif.
        }
    });

    // Masukkan sisa baris terakhir jika masih ada teks.
    if (current) {
        lines.push(current);
    }

    // Gabungkan semua baris dengan karakter newline (\n) agar ECharts merender multi-baris.
    return lines.join('\n');
};

// Mengamankan karakter khusus HTML (&, <, >, ", ') sebelum teks dimasukkan ke tooltip HTML agar bebas XSS.
const escapeHtml = (text) => String(text ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

// Skala warna Likert 1-5 selaras dengan palet institusional UKDW dan indikator atasan.
// Setiap objek mengatur angka level, teks label legenda, warna batang (color), dan warna teks angka di dalam batang (textColor).
export const prodiLikertLevels = [
    { level: 1, label: 'Sangat Tidak Setuju', color: '#B91C1C', textColor: '#FFFFFF' }, // Merah tegas, teks putih.
    { level: 2, label: 'Tidak Setuju', color: '#EA580C', textColor: '#FFFFFF' },        // Oranye gelap, teks putih.
    { level: 3, label: 'Netral', color: '#FACC15', textColor: '#1E293B' },              // Kuning cerah, teks slate gelap agar terbaca.
    { level: 4, label: 'Setuju', color: '#2F7D4A', textColor: '#FFFFFF' },              // Hijau sedang, teks putih.
    { level: 5, label: 'Sangat Setuju', color: '#0D542B', textColor: '#FFFFFF' },       // Hijau primer UKDW, teks putih.
];

// Menghitung tinggi grafik Likert dari jumlah butir pertanyaan.
export const likertChartHeight = (items) => Math.max(460, (items || []).reduce((total, item) => {
    const labelLines = wrapChartLabel(item.title, 36).split('\n').length;
    return total + Math.max(72, labelLines * 16 + 32);
}, 110));

// Menghitung tinggi grafik pilihan dari jumlah kategori jawaban aktif.
export const choiceChartHeight = (item) => Math.max(280, (item?.categories?.length || 1) * 46 + 100);

// Membuat opsi grafik Horizontal Stacked Bar Skala Likert 1-5 dengan rata-rata skor bulat (INT).
export const buildLikertOption = (items) => {
    const aspectNames = (items || []).map((item) => wrapChartLabel(item.title, 36));

    const seriesList = prodiLikertLevels.map((scale) => {
        const data = (items || []).map((item) => {
            const dist = item.stat?.distribution || {};
            const count = Number(dist[scale.level] ?? 0);
            const total = item.stat?.valid_count > 0 ? item.stat.valid_count : 0;
            const percentage = total > 0 ? Number(((count / total) * 100).toFixed(1)) : 0;

            const validCounts = (items || [])
        .map((item) => Number(item?.stat?.valid_count || 0))
        .filter((n) => n > 0);
    const validLabel = validCounts.length > 0
        ? (Math.min(...validCounts) === Math.max(...validCounts)
            ? `N valid: ${Math.max(...validCounts)}`
            : `N valid: ${Math.min(...validCounts)}–${Math.max(...validCounts)}`)
        : '';

    return {
                value: count,
                count,
                total,
                percentage,
                aspek: item.title,
                kode: item.key,
                scaleLevel: scale.level,
                scaleLabel: scale.label,
                avg: Math.round(Number(item.stat?.average || 0)),
                itemStyle: {
                    color: scale.color,
                    borderColor: '#FFFFFF',
                    borderWidth: 1.2,
                },
            };
        });

        const validCounts = (items || [])
        .map((item) => Number(item?.stat?.valid_count || 0))
        .filter((n) => n > 0);
    const validLabel = validCounts.length > 0
        ? (Math.min(...validCounts) === Math.max(...validCounts)
            ? `N valid: ${Math.max(...validCounts)}`
            : `N valid: ${Math.min(...validCounts)}–${Math.max(...validCounts)}`)
        : '';

    return {
            // Nama seri di legenda (contoh: "5 - Sangat Setuju").
            name: `${scale.level} - ${scale.label}`,
            // Tipe grafik batang horizontal bertumpuk (stacked bar).
            type: 'bar',
            stack: 'likert',
            // Lebar maksimum tiap batang dalam piksel.
            barMaxWidth: 26,
            // Warna isi segmen batang mengikuti warna skala Likert.
            itemStyle: {
                color: scale.color,
            },
            // Pengaturan label angka & persentase di dalam segmen batang.
            label: {
                show: true,
                position: 'inside',
                formatter: (param) => {
                    const cnt = Number(param.value ?? 0);
                    if (cnt <= 0) return ''; // Sembunyikan label jika jumlah 0 agar tidak menumpuk.
                    const pct = param.data?.percentage ?? 0;
                    // Tampilkan "jumlah (persen%)" jika lebar segmen >= 14%, selain itu cukup jumlahnya.
                    return pct >= 14 ? `${cnt} (${Math.round(pct)}%)` : `${cnt}`;
                },
                color: scale.textColor, // Warna teks mengikuti kontras segmen batang.
                fontSize: 10,
                fontWeight: 700,
            },
            data,
        };
    });

    const validCounts = (items || [])
        .map((item) => Number(item?.stat?.valid_count || 0))
        .filter((n) => n > 0);
    const validLabel = validCounts.length > 0
        ? (Math.min(...validCounts) === Math.max(...validCounts)
            ? `N valid: ${Math.max(...validCounts)}`
            : `N valid: ${Math.min(...validCounts)}–${Math.max(...validCounts)}`)
        : '';

    return {
        // Pengaturan legenda skala Likert di bagian atas grafik (5 -> 1).
        legend: {
            show: true,
            orient: 'horizontal', // Susunan mendatar.
            top: 0,               // Posisi di paling atas kanvas.
            left: 'center',       // Rata tengah.
            icon: 'rect',         // Ikon kotak warna.
            itemWidth: 12,
            itemHeight: 12,
            itemGap: 14,
            // Urutan label legenda dari skor tertinggi (5) ke terendah (1).
            data: [
                '5 - Sangat Setuju',
                '4 - Setuju',
                '3 - Netral',
                '2 - Tidak Setuju',
                '1 - Sangat Tidak Setuju',
            ],
            textStyle: { color: '#334155', fontSize: 11, fontWeight: 600 }, // Warna teks legenda: Slate gelap.
        },
        // Margin area grafik di dalam kanvas ECharts (top 38px untuk legenda, bottom 28px untuk N valid).
        grid: { left: 20, right: 32, top: 38, bottom: 28, containLabel: true },
        // Sumbu X (nilai jumlah responden): garis dan angka disembunyikan karena angka sudah tampil di batang.
        xAxis: {
            type: 'value',
            min: 0,
            axisLabel: { show: false },
            axisTick: { show: false },
            axisLine: { show: false },
            splitLine: { show: false },
        },
        // Sumbu Y (daftar teks pernyataan kuesioner): dibalik (inverse: true) agar nomor 1 berada di paling atas.
        yAxis: {
            type: 'category',
            inverse: true,
            data: aspectNames,
            axisTick: { show: false },
            axisLine: { lineStyle: { color: '#CBD5E1' } }, // Warna garis sumbu Y: Slate terang.
            axisLabel: {
                color: '#1E293B', // Warna teks pernyataan: Slate gelap.
                fontSize: 11,
                fontWeight: 600,
                width: 280,
                overflow: 'break', // Bungkus teks panjang ke baris baru agar tidak terpotong.
                lineHeight: 14,
            },
        },
        // Tooltip interaktif saat kursor diarahkan ke salah satu segmen batang Likert.
        tooltip: {
            trigger: 'item',
            backgroundColor: '#FFFFFF', // Latar tooltip putih.
            borderColor: '#CBD5E1',     // Garis tepi tooltip abu-abu slate.
            textStyle: { color: '#0F172A', fontSize: 12 }, // Warna teks dasar tooltip.
            formatter: (params) => {
                const d = params.data || {};
                if (!d.aspek || d.scaleLevel === undefined) return '';
                return `
                    <div style="min-width: 210px; font-family: inherit;">
                        <div style="font-weight: 700; color: #0F172A; font-size: 13px; border-bottom: 1px solid #F1F5F9; padding-bottom: 4px; margin-bottom: 6px;">
                            ${escapeHtml(d.aspek)}
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Skala: <strong style="color: #0F172A;">${escapeHtml(d.scaleLabel)} (${d.scaleLevel})</strong>
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-bottom: 3px;">
                            Jumlah Responden: <strong style="color: #0D542B; font-size: 13px;">${d.count} alumni</strong>
                        </div>
                        <div style="font-size: 11px; color: #64748B; margin-bottom: 3px;">
                            Proporsi: <strong style="color: #334155;">${d.percentage}%</strong> dari total ${d.total} alumni
                        </div>
                        <div style="font-size: 11px; color: #0D542B; font-weight: 600; border-top: 1px dashed #E2E8F0; padding-top: 4px; margin-top: 4px;">
                            Rata-rata Skor Butir: ${d.avg} / 5 (INT)
                        </div>
                    </div>
                `;
            },
        },
        graphic: validLabel ? [{
            type: 'text',
            right: 12,
            bottom: 0,
            silent: true,
            style: { text: validLabel, fill: '#475569', fontSize: 11 },
        }] : [],
        series: seriesList,
    };
};

// ALUR 10: fungsi ini mengubah categories dan values dari satu item menjadi
// konfigurasi ECharts batang horizontal. ECharts kemudian menggambar batang berdasarkan data itu.
export const buildChoiceOption = (item) => {
    const statCategories = item?.stat?.categories || [];
    const validCount = Number(item?.stat?.valid_count || 0);

    return {
        // Tooltip saat kursor diarahkan ke batang pilihan jawaban.
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'shadow' }, // Efek bayangan sorotan pada baris yang dipilih.
            backgroundColor: '#FFFFFF',      // Latar tooltip putih.
            borderColor: '#CBD5E1',          // Garis tepi tooltip slate.
            textStyle: { color: '#0F172A', fontSize: 12 },
            formatter: (params) => {
                const point = params?.[0];
                const category = statCategories[point?.dataIndex] || {};

                return `<strong>${point?.name || ''}</strong><br/>Jumlah: <b>${category.count ?? point?.value ?? 0}</b><br/>Proporsi: <b>${category.percentage ?? point?.data?.percentage ?? 0}%</b>`;
            },
        },
        // Margin area grafik di dalam kanvas ECharts (right 120px untuk label "n alumni (%)", bottom 32px untuk N valid).
        grid: { left: 24, right: 120, top: 20, bottom: 32, containLabel: true },
        // Sumbu X (nilai jumlah pemilih).
        xAxis: {
            type: 'value',
            min: 0,
            axisLabel: { show: false },
            axisTick: { show: false },
            axisLine: { show: false },
            splitLine: { lineStyle: { color: '#E2E8F0', type: 'dashed' } }, // Garis bantu putus-putus abu-abu lembut.
        },
        // Sumbu Y (daftar label opsi pilihan jawaban).
        yAxis: {
            type: 'category',
            inverse: true, // Opsi teratas di indeks 0 tampil di paling atas.
            data: item?.categories || [],
            axisLabel: { color: '#334155', fontSize: 11, width: 240, overflow: 'break' }, // Label opsi berwarna slate gelap.
            axisLine: { lineStyle: { color: '#CBD5E1' } },
        },
        // Teks N valid di pojok kanan bawah agar jumlah responden aktif langsung terbaca.
        graphic: validCount > 0 ? [{
            type: 'text',
            right: 12,
            bottom: 0,
            silent: true,
            style: { text: `N valid: ${validCount}`, fill: '#475569', fontSize: 11 },
        }] : [],
        // Seri tunggal batang horizontal berwarna hijau institusi UKDW.
        series: [{
            name: 'Jumlah alumni', // Label seri data.
            type: 'bar',
            barMaxWidth: 30,
            data: (item?.values || []).map((value, idx) => {
                const count = Number(value) || 0;
                const category = statCategories[idx] || {};
                const pct = category.percentage !== undefined
                    ? Number(category.percentage)
                    : (validCount > 0 ? Number(((count / validCount) * 100).toFixed(1)) : 0);

                return {
                    value: count,
                    percentage: pct,
                };
            }),
            itemStyle: { color: '#0D542B', borderRadius: [0, 4, 4, 0] }, // Warna batang: Hijau UKDW #0D542B, sudut kanan membulat 4px.
            label: {
                show: true,
                position: 'right',  // Angka jumlah & persentase diletakkan di ujung kanan batang.
                color: '#334155',   // Warna angka label: Slate gelap.
                fontWeight: 'bold',
                formatter: (params) => {
                    const cnt = Number(params.value ?? 0);
                    const pct = Number(params.data?.percentage ?? 0);
                    const pctText = Number.isInteger(pct) ? `${pct}%` : `${String(pct).replace('.', ',')}%`;

                    return `${cnt} alumni (${pctText})`;
                },
            },
        }],
    };
};

// Menyusun ringkasan analisis pilihan dominan dan terendah dari frekuensi aktual tanpa hardcode.
export const choiceAnalysis = (item) => {
    const categories = item?.stat?.categories || []; // Daftar kategori beserta jumlah & persentase dari backend.
    const highestCount = Math.max(...categories.map((category) => Number(category.count || 0)), 0); // Cari jumlah pemilih terbanyak.
    const leadingCategories = categories.filter((category) => Number(category.count || 0) === highestCount); // Ambil semua kategori yang nilainya sama dengan tertinggi (antisipasi seri/tie).
    const validCount = Number(item?.stat?.valid_count || 0); // Total responden valid pada pertanyaan aktif.
    const totalSelections = categories.reduce((total, category) => total + Number(category.count || 0), 0); // Total seluruh pilihan yang masuk (bisa > validCount jika pilihan ganda).
    const lowestCategory = [...categories]
        .filter((category) => Number(category.count || 0) > 0) // Abaikan opsi 0 agar tidak disebut terendah.
        .sort((left, right) => Number(left.count || 0) - Number(right.count || 0))[0]; // Ambil opsi terisi paling sedikit.

    // Jika belum ada jawaban sama sekali, jangan tampilkan kotak analisis.
    if (!item || highestCount === 0) {
        return null;
    }

    // Gabungkan nama kategori teratas dengan tanda kutip dan koma.
    const labels = leadingCategories.map((category) => `"${category.label}"`).join(', ');

    // Kembalikan teks lead (kalimat utama) dan detail (kalimat penjelas) untuk kotak analisis di bawah grafik.
    const validCounts = (items || [])
        .map((item) => Number(item?.stat?.valid_count || 0))
        .filter((n) => n > 0);
    const validLabel = validCounts.length > 0
        ? (Math.min(...validCounts) === Math.max(...validCounts)
            ? `N valid: ${Math.max(...validCounts)}`
            : `N valid: ${Math.min(...validCounts)}–${Math.max(...validCounts)}`)
        : '';

    return {
        lead: leadingCategories.length > 1
            ? `Belum ada satu pilihan dominan: ${labels} masing-masing dipilih ${highestCount} alumni.`
            : `Pilihan dominan adalah ${labels} dengan ${highestCount} jawaban (${leadingCategories[0].percentage}%).`,
        detail: `${validCount} jawaban valid membentuk ${totalSelections} pilihan tercatat pada pertanyaan ini.${lowestCategory && lowestCategory.label !== leadingCategories[0]?.label ? ` Pilihan dengan frekuensi terendah adalah "${lowestCategory.label}" (${lowestCategory.count} jawaban).` : ''} Persentase lengkap tersedia saat grafik diarahkan dengan kursor.`,
    };
};
