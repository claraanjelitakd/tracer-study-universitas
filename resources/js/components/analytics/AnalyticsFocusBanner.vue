<script setup>
/**
 * Kotak fokus di atas grafik: keterangan pilihan yang sedang aktif dan satu-satunya tombol kembali.
 * Dipakai semua halaman grafik (universitas, prodi, atasan) agar letak dan tulisan tombolnya sama.
 */
defineProps({
    // Kategori, prodi, atau kata yang sedang dipilih.
    label: { type: String, required: true },
    // Keterangan tambahan, misalnya jumlah alumni.
    note: { type: String, default: '' },
});

defineEmits(['reset']);
</script>

<template>
    <div class="grafik-filter-aktif" role="status">
        <span>
            Analisis terfokus: <strong class="text-[#0D542B]">{{ label }}</strong>
            <template v-if="note"> ({{ note }})</template>
        </span>
        <button type="button" class="grafik-tombol grafik-tombol-kecil no-print" @click="$emit('reset')">
            Kembali ke Analisis Keseluruhan
        </button>
    </div>
</template>
