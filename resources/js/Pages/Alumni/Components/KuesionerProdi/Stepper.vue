<script setup>
// Komponen navigasi stepper kuesioner program studi dengan label tahapan lengkap.
import { ref, watch, onMounted } from 'vue';

// Properti data section dan fungsi validasi navigasi dari halaman kuesioner.
const props = defineProps({
    sections: {
        type: Array,
        default: () => [],
    },
    activeIndex: {
        type: Number,
        default: 0,
    },
    completedIndices: {
        type: Object, // Set
        default: () => new Set(),
    },
    isSectionCompleted: {
        type: Function,
        required: true,
    },
    isLineCompleted: {
        type: Function,
        required: true,
    },
    canSelectSection: {
        type: Function,
        required: true,
    },
});

// Event perpindahan section ketika pengguna memilih langkah yang tersedia.
const emit = defineEmits(['select-section']);

// Referensi container dan elemen langkah untuk auto-scroll ke section aktif.
const stepperContainerRef = ref(null);
// Menyimpan referensi elemen DOM setiap langkah stepper berdasarkan indeks bagian.
const stepRefs = ref({});

// Mendaftarkan elemen DOM langkah berdasarkan indeks section.
const setStepRef = (el, index) => {
    if (el) stepRefs.value[index] = el;
};

// Menggeser stepper agar section aktif tetap terlihat setelah navigasi.
const scrollActiveStepIntoView = (index) => {
    if (typeof window === 'undefined') return;
    setTimeout(() => {
        const el = stepRefs.value[index];
        if (el && stepperContainerRef.value) {
            el.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        }
    }, 50);
};

// Memantau perubahan indeks bagian aktif agar stepper otomatis bergulir ke langkah yang aktif.
watch(() => props.activeIndex, (newIdx) => {
    scrollActiveStepIntoView(newIdx);
});

onMounted(() => {
    scrollActiveStepIntoView(props.activeIndex);
});
</script>

<template>
    <div 
        v-if="sections && sections.length > 0" 
        ref="stepperContainerRef"
        class="w-full bg-white/95 backdrop-blur-md border-b border-gray-200 overflow-x-auto py-2 sm:py-3 custom-scrollbar"
    >
        <div class="flex items-start justify-between px-2 sm:px-4 md:px-6 max-w-6xl xl:max-w-7xl mx-auto">
            <template v-for="(section, index) in sections" :key="section.id">
                
                <!-- Bulatan & Label Tahapan Seksi -->
                <div 
                    :ref="el => setStepRef(el, index)"
                    class="flex flex-1 basis-0 min-w-0 flex-col relative items-center justify-start group px-0 lg:px-1.5 py-0.5 sm:py-1 transition-all duration-200"
                    :class="canSelectSection(index) ? 'cursor-pointer' : 'cursor-not-allowed opacity-50'"
                    @click="canSelectSection(index) && emit('select-section', index)"
                    :title="canSelectSection(index) ? ('Bagian ' + (index + 1) + ': ' + section.title) : 'Lengkapi bagian sebelumnya terlebih dahulu'"
                    :aria-disabled="!canSelectSection(index)"
                >
                    <!-- Lingkaran Angka / Centang Selesai -->
                    <div 
                        class="flex items-center justify-center w-7 h-7 sm:w-9 sm:h-9 lg:w-12 lg:h-12 rounded-full font-bold text-xs sm:text-sm md:text-base transition-all duration-200 z-10 shadow-xs relative"
                        :class="[
                            activeIndex === index
                                ? 'bg-[#0D542B] text-white ring-3 lg:ring-4 ring-[#0D542B]/25 shadow-md' : 
                            (isSectionCompleted(index) 
                                ? 'bg-[#0D542B] text-white shadow-xs group-hover:bg-[#08381c] group-hover:scale-105' : 
                                'bg-slate-100 text-slate-500 group-hover:bg-slate-200 group-hover:text-slate-700')
                        ]"
                    >
                        <!-- Tanda centang putih jika seksi sudah lengkap terisi -->
                        <svg
                            v-if="isSectionCompleted(index)"
                            class="w-4 h-4 sm:w-5 sm:h-5 md:w-6 md:h-6 text-white" 
                            fill="none" 
                            stroke="currentColor" 
                            viewBox="0 0 24 24"
                        >
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path>
                        </svg>
                        
                        <!-- Angka urutan (1, 2, 3..) jika belum lengkap -->
                        <span v-else>{{ index + 1 }}</span>
                    </div>
                    
                    <!-- Judul section ditampilkan utuh dan boleh membungkus beberapa baris. -->
                    <span 
                        class="mt-1 hidden lg:block w-full whitespace-normal text-center text-xs leading-snug transition-colors sm:mt-2"
                        :class="[
                            activeIndex === index
                                ? 'text-[#0D542B] font-extrabold' : 
                            (isSectionCompleted(index) 
                                ? 'text-slate-800 font-semibold group-hover:text-slate-900' : 
                                'text-slate-400 group-hover:text-slate-600 font-medium')
                        ]"
                    >
                        {{ section.title }}
                    </span>
                </div>
                
                <!-- Garis Penghubung Antar Lingkaran Stepper -->
                <div 
                    v-if="index < sections.length - 1" 
                    class="shrink-0 h-1 lg:h-1.5 rounded-full transition-colors duration-300 w-1.5 -mx-[3px] sm:w-6 sm:-mx-3 lg:w-10 lg:-mx-5 mt-3.5 sm:mt-5 lg:mt-6"
                    :class="isLineCompleted(index) ? 'bg-[#0D542B]' : 'bg-slate-200'"
                ></div>
            </template>
        </div>
    </div>
</template>

<style scoped>
.custom-scrollbar::-webkit-scrollbar {
    display: none;
}
.custom-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>
