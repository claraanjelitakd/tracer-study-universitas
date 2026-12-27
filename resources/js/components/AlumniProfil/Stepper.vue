<script setup>
// Komponen stepper untuk menampilkan dan memilih tahapan pengisian profil alumni.
// Properti dari komponen induk untuk daftar tab, tab aktif, serta cek akses dan kelengkapan tab.
defineProps({
    tabs: {
        type: Array,
        required: true,
    },
    activeTab: {
        type: String,
        required: true,
    },
    isTabCompleted: {
        type: Function,
        required: true,
    },
    canSelectTab: {
        type: Function,
        required: true,
    },
});

// Event yang dikirim ke komponen induk saat pengguna memilih tab tahapan.
const emit = defineEmits(['select-tab']);
</script>

<template>
    <!-- Stepper Responsif: Tetap proporsional dan fleksibel di HP tanpa scrollbar paksa -->
    <div class="w-full bg-white/95 backdrop-blur-md border-b border-gray-200 overflow-x-auto py-2.5 sm:py-4 no-scrollbar rounded-t-2xl shadow-2xs">
        <div class="flex items-start justify-between px-1 sm:px-6 md:px-10 w-full min-w-full sm:min-w-[500px]">
            <template v-for="(tab, index) in tabs" :key="tab.id">
                <!-- Bulatan & Label Tahapan Stepper Profil -->
                <div 
                    class="flex flex-col items-center justify-center group px-0.5 sm:px-2 py-1 transition-all flex-1 basis-0 min-w-0 text-center"
                    :class="canSelectTab(tab.id) ? 'cursor-pointer' : 'cursor-not-allowed opacity-55'"
                    @click="canSelectTab(tab.id) && emit('select-tab', tab.id)"
                    :title="canSelectTab(tab.id) ? ('Langkah ' + tab.step + ': ' + tab.name) : 'Lengkapi langkah sebelumnya terlebih dahulu'"
                    :aria-disabled="!canSelectTab(tab.id)"
                >
                    <!-- Lingkaran Angka Tahapan -->
                    <div
                        class="flex items-center justify-center w-8 h-8 sm:w-11 sm:h-11 rounded-full font-bold text-xs sm:text-sm transition-all duration-200 z-10 shadow-xs relative"
                        :class="[
                            activeTab === tab.id
                                ? 'bg-[#0D542B] text-white ring-2 sm:ring-4 ring-[#0D542B]/20 shadow-md scale-105' :
                            (isTabCompleted(tab.id)
                                ? 'bg-[#0D542B] text-white shadow-xs group-hover:bg-[#08381c] group-hover:scale-105' :
                                'bg-slate-100 text-slate-500 border border-slate-300 group-hover:bg-slate-200 group-hover:text-slate-700')
                        ]"
                    >
                        <!-- Langkah yang sudah lengkap memakai centang, sama seperti stepper kuesioner -->
                        <svg v-if="isTabCompleted(tab.id)" class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                        <span v-else>{{ tab.step }}</span>
                    </div>

                    <!-- Judul Nama Langkah di Bawah Lingkaran -->
                    <span
                        class="hidden sm:block text-xs mt-1.5 text-center leading-tight transition-colors"
                        :class="[
                            activeTab === tab.id
                                ? 'text-[#0D542B] font-extrabold' :
                            (isTabCompleted(tab.id)
                                ? 'text-slate-800 font-semibold group-hover:text-slate-900' :
                                'text-slate-400 group-hover:text-slate-600 font-medium')
                        ]"
                    >
                        {{ tab.name }}
                    </span>

                    <!-- Keterangan Status Kelengkapan Langkah -->
                    <span
                        v-if="isTabCompleted(tab.id)"
                        class="hidden sm:block text-xs text-emerald-700 font-bold mt-0.5"
                    >
                        Sudah Lengkap
                    </span>
                    <span
                        v-else
                        class="hidden sm:inline-block text-xs text-slate-400 font-normal mt-0.5"
                    >
                        {{ tab.subtitle }}
                    </span>
                </div>

                <!-- Garis Penghubung Antar Lingkaran Stepper (Fleksibel mengecil di HP) -->
                <div
                    v-if="index < tabs.length - 1"
                    class="mt-5 sm:mt-6 flex-none h-0.5 sm:h-1.5 rounded-full transition-colors duration-300 w-1.5 -mx-[3px] sm:w-10 sm:-mx-5 lg:w-24 lg:-mx-12"
                    :class="isTabCompleted(tab.id) ? 'bg-[#0D542B]' : 'bg-slate-200'"
                ></div>
            </template>
        </div>
        <p class="sm:hidden px-3 pt-1 text-center text-sm font-bold text-[#0D542B]">
            {{ tabs.find((tab) => tab.id === activeTab)?.name }}<template v-if="isTabCompleted(activeTab)"> (sudah lengkap)</template>
        </p>
    </div>
</template>

<style scoped>
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>
