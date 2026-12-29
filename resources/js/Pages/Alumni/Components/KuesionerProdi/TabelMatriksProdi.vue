<script setup>
/**
 * Komponen: Tabel Matriks Penilaian Kuesioner Program Studi Alumni
 * File: resources/js/Pages/Alumni/Components/KuesionerProdi/TabelMatriksProdi.vue
 * Tanggung Jawab: Merender butir-butir pertanyaan rating skala 1 s/d 5 dalam bentuk matriks tabel,
 * serta memastikan pencocokan jawaban alumni tangguh terhadap nilai angka maupun teks tersimpan.
 */

// Properti blok pertanyaan matriks, form jawaban, serta fungsi pembantu pengecekan jawaban dan skala.
const props = defineProps({
    block: {
        type: Object,
        required: true,
    },
    form: {
        type: Object,
        required: true,
    },
    isQuestionAnswered: {
        type: Function,
        required: true,
    },
    getMatrixScaleOptions: {
        type: Function,
        required: true,
    },
});

/**
 * Pengecek apakah opsi skor tertentu sedang terpilih untuk butir pertanyaan terkait.
 * Menangani format angka (1..5), string angka ('1'..'5'), maupun string label ('4 = Setuju', '5 - Sangat Tinggi').
 */
const isOptionChecked = (qId, opt) => {
    const val = props.form.answers[qId];
    if (val === undefined || val === null || val === '') {
        return false;
    }

    if (val === opt.score || Number(val) === opt.score) {
        return true;
    }

    if (typeof val === 'string') {
        const trimmed = val.trim();
        const match = trimmed.match(/^([1-5])(?:\s*[-=:\.]|\s+|$)/);
        if (match && parseInt(match[1], 10) === opt.score) {
            return true;
        }

        if (opt.label && trimmed.toLowerCase() === opt.label.toLowerCase()) {
            return true;
        }

        if (opt.rawLabel && trimmed.toLowerCase() === opt.rawLabel.toLowerCase()) {
            return true;
        }
    }

    return false;
};

/**
 * Menyimpan pilihan skor alumni ke form answers saat radio dipilih.
 */
const handleSelect = (qId, score) => {
    props.form.answers[qId] = score;
};
</script>

<template>
    <div class="bg-white rounded-2xl sm:rounded-3xl shadow-xs border border-gray-100 overflow-hidden">
        <div class="px-5 pt-4 sm:px-7 md:px-8 md:pb-4 md:border-b border-gray-100 bg-gray-50/50">
            <span class="inline-block px-3 py-1 rounded-full bg-slate-100 border border-slate-200 text-xs font-semibold text-slate-700">
                Pilih skor 1 sampai 5 untuk setiap butir
            </span>
        </div>

        <div>
            <table class="tabel-tumpuk-skala w-full text-left border-collapse">
                <thead>
                    <tr class="bg-gray-50/90 border-b border-gray-200 text-gray-700 text-xs sm:text-sm">
                        <th class="py-3.5 px-3 sm:px-4 font-bold uppercase text-gray-600 align-top text-center w-12">No</th>
                        <th class="py-3.5 px-3 sm:px-4 align-top font-bold text-gray-800">Butir Pernyataan / Evaluasi</th>
                        <th 
                            v-for="opt in getMatrixScaleOptions(block.questions)" 
                            :key="opt.score"
                            class="py-3.5 px-2 align-top text-center font-bold text-xs w-24 sm:w-28"
                        >
                            <div class="font-bold text-gray-900 text-sm sm:text-base">{{ opt.score }}</div>
                            <div class="text-xs font-medium text-gray-500 leading-tight mt-0.5">
                                {{ opt.label }}
                            </div>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr 
                        v-for="(q, qIdx) in block.questions" 
                        :key="q.id" 
                        class="transition-colors hover:bg-emerald-50/20"
                        :class="{'bg-emerald-50/30': isQuestionAnswered(q)}"
                    >
                        <!-- Nomor Urut -->
                        <td class="py-3.5 px-3 sm:px-4 text-center font-bold text-xs sm:text-sm text-gray-500">
                            {{ qIdx + 1 }}
                        </td>

                        <!-- Teks Pertanyaan & Kode -->
                        <td class="py-3.5 px-3 sm:px-4">
                            <div class="leading-snug md:flex md:items-baseline md:gap-2.5">
                                <span class="mr-2 inline-block min-w-12 shrink-0 whitespace-nowrap text-center tabular-nums md:mr-0 rounded border border-[#B7D2BF] bg-[#EAF2EC] px-2 py-0.5 text-xs font-bold uppercase tracking-wider text-[#0D542B]">
                                    {{ q.code }}
                                </span>
                                <span class="font-bold text-gray-900 text-xs sm:text-sm md:text-base leading-snug">
                                    {{ q.question_text }}<span v-if="q.is_required" class="text-rose-500 font-bold ml-1">*</span>
                                </span>
                            </div>
                        </td>

                        <!-- 5 Pilihan Skor Bulat -->
                        <td 
                            v-for="opt in getMatrixScaleOptions(block.questions)" 
                            :key="opt.score"
                            :data-label="`${opt.score} = ${opt.label}`"
                            class="py-3.5 px-2 text-center"
                        >
                            <label class="cursor-pointer inline-flex items-center justify-center p-1 group">
                                <input 
                                    type="radio" 
                                    :name="'q_' + q.id" 
                                    :value="opt.score" 
                                    :checked="isOptionChecked(q.id, opt)"
                                    @change="handleSelect(q.id, opt.score)"
                                    class="sr-only"
                                >
                                <div 
                                    class="w-8 h-8 sm:w-9 sm:h-9 rounded-full flex items-center justify-center font-bold text-xs sm:text-sm md:text-base transition-all shadow-2xs"
                                    :class="[
                                        isOptionChecked(q.id, opt)
                                            ? 'bg-[#0D542B] text-white'
                                            : 'bg-white text-gray-700 border border-gray-300 hover:bg-emerald-50 hover:border-emerald-500'
                                    ]"
                                >
                                    {{ opt.score }}
                                </div>
                            </label>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
