<script setup>
/**
 * Ikon tombol unduh halaman grafik: gambar berkas yang diunduh ditambah panah ke bawah.
 * Ukuran dan ketebalan garis diatur kelas .grafik-tombol svg di app.css.
 */
defineProps({
    // Jenis berkas: 'grafik' (gambar PNG), 'excel' (tabel data), atau 'pdf' (laporan).
    type: { type: String, required: true, validator: (value) => ['grafik', 'excel', 'pdf'].includes(value) },
});

// Garis gambar tiap jenis berkas; pojok kanan bawah dikosongkan untuk panah.
const paths = {
    grafik: 'M3 3v18h9M7 14l4-5 4 3 6-7',
    excel: 'M12 20H3V4h18v7M3 10h18M10 4v16',
    pdf: 'M11 22H4V2h9l6 6v3M13 2v6h6M8 13h4M8 17h3',
};
</script>

<template>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="paths[type]" /><path d="M18 14v8m-3-3 3 3 3-3" /></svg>
</template>
