// Kategori langkah kuesioner alumni, dicocokkan dari judul section yang dikelola admin.
const STEP_CATEGORIES = [
    { pattern: /status pekerjaan/i, name: 'Status' },
    { pattern: /waktu mulai|mendapatkan pekerjaan|riwayat lamaran|keselarasan/i, name: 'Perjalanan kerja' },
    { pattern: /evaluasi kompetensi|penekanan metode/i, name: 'Evaluasi kuliah' },
    { pattern: /peminatan/i, name: 'Minat' },
    { pattern: /pengalaman belajar|nilai-nilai/i, name: 'Proses belajar' },
    { pattern: /fasilitas|dosen|mata kuliah/i, name: 'Layanan prodi' },
    { pattern: /kepuasan total|rekomendasi|harapan/i, name: 'Penutup' },
];

// Nama kategori untuk judul section yang belum terdaftar di atas.
const FALLBACK_CATEGORY = 'Lainnya';

// Menentukan nama kategori dari judul section.
export const getStepCategory = (title) => (
    STEP_CATEGORIES.find(({ pattern }) => pattern.test(title || ''))?.name || FALLBACK_CATEGORY
);

// Menggabungkan langkah berurutan yang kategorinya sama tanpa mengubah urutan section.
export const kelompokkanLangkah = (sections) => {
    const groups = [];

    (sections || []).forEach((section, index) => {
        const name = getStepCategory(section.title);

        if (groups.length === 0 || groups[groups.length - 1].name !== name) {
            groups.push({ name, steps: [] });
        }

        groups[groups.length - 1].steps.push({ section, index });
    });

    return groups;
};
