<!--
  Komponen Anak (Child Component): Form Akademik
  File: resources/js/Pages/Alumni/Profil/Components/FormAkademik.vue
  
  DIPANGGIL OLEH (Parent Component):
  - resources/js/Pages/Alumni/Profil/Index.vue
  
  SUMBER DATA DARI BACKEND:
  - Controller: App\Http\Controllers\Alumni\Profil\ProfilController.php
-->
<script setup>
// Komponen formulir untuk menampilkan data akademik dan tugas akhir alumni secara read-only.
import { computed } from 'vue';
import ProfilPertanyaanInput from '@/Components/AlumniProfil/ProfilPertanyaanInput.vue';

/**
 * ====================================================================
 * MENERIMA DATA (PROPS) DARI PARENT (Index.vue)
 * ====================================================================
 * Variabel 'form' di bawah ini BUKAN dibuat langsung di file ini!
 * 'form' ini adalah titipan / operan dari komponen induk (Index.vue).
 * 
 * Di Index.vue ada kode:
 *   const form = useForm(props.formData);
 * Lalu dioper ke komponen ini dengan:
 *   <FormAkademik :form="form" />
 * 
 * Isi 'form' ini menampung data akademik alumni dari database (tabel 'data_akademiks'):
 * - form.nim                  : Nomor Induk Mahasiswa
 * - form.angkatan_masuk       : Tahun angkatan masuk kuliah
 * - form.status_mahasiswa     : Status kelulusan (Lulus)
 * - form.tahun_akademik_lulus : Semester/tahun akademik lulus
 * - form.tahun_lulus          : Tahun kalender kelulusan
 * - form.ipk                  : Nilai IPK kelulusan
 * - form.total_sks            : Jumlah SKS yang ditempuh
 * - form.total_angka_kualitas : Total nilai mutu akademik
 * - form.jalur_masuk          : Jalur seleksi saat masuk kampus
 * - form.beasiswa             : Keterangan penerima beasiswa
 * Data pembimbing/penguji, publikasi, dan email institusi tidak dikirim ke
 * profil self-service alumni karena merupakan data referensi resmi.
 */
const props = defineProps({
    form: Object,
    profileQuestionConfigs: {
        type: Object,
        default: () => ({}),
    },
    profileQuestions: {
        type: Array,
        default: () => [],
    },
});

// Menyaring pertanyaan profil tambahan yang ditempatkan pada langkah ke-3 (akademik).
const step3Questions = computed(() =>
    props.profileQuestions.filter((q) => q.profil_step === 3)
);

// Mengambil teks label pertanyaan dari konfigurasi backend atau memakai teks bawaan.
const getQuestionLabel = (code, fallback) => {
    return props.profileQuestionConfigs?.[code]?.subpertanyaan || fallback;
};

// Mengecek apakah kolom pertanyaan tertentu perlu ditampilkan berdasarkan konfigurasi aktif.
const isQuestionVisible = (code) => {
    if (!props.profileQuestionConfigs || Object.keys(props.profileQuestionConfigs).length === 0) {
        return true;
    }
    return Boolean(props.profileQuestionConfigs[code]);
};

// Input styling: CSS kelas abu-abu untuk kolom yang terkunci (read-only/disabled)
// karena data akademik resmi berasal dari data kampus dan tidak boleh diubah sembarangan oleh alumni
const lockedInputClass = "block w-full border border-gray-200 bg-gray-100 text-gray-700 rounded-xl px-4 py-3 text-sm font-medium cursor-not-allowed select-none";
// Kelas CSS standar untuk label setiap kolom input pada form akademik.
const labelClass = "block text-xs sm:text-sm font-bold text-gray-700 mb-1.5";
</script>

<template>
    <div class="space-y-8">
        
        <!-- Bagian 1: Informasi Akademik -->
        <div class="bg-white rounded-2xl p-4 sm:p-8 shadow-xs border border-gray-100">
            <h2 class="text-lg sm:text-xl font-bold text-gray-900 mb-6 pb-3 border-b border-gray-100 flex items-center gap-2">
                <span class="w-1.5 h-5 bg-[#0D542B] rounded-full inline-block shrink-0"></span>
                Informasi Akademik
            </h2>

            <div class="isian-ringkas grid grid-cols-2 items-end gap-x-3 gap-y-4 sm:gap-5">
                <div>
                    <label :class="labelClass">{{ getQuestionLabel('BIO_NIM', 'Nomor Induk Mahasiswa (NIM)') }}</label>
                    <input type="text" :value="form.nim" disabled :class="lockedInputClass" />
                </div>

                <div>
                    <label :class="labelClass">Angkatan Masuk</label>
                    <input type="text" :value="form.angkatan_masuk" disabled :class="lockedInputClass" />
                </div>

                <div>
                    <label :class="labelClass">Status Akademik</label>
                    <input type="text" :value="form.status_mahasiswa || 'Lulus'" disabled :class="lockedInputClass" />
                </div>

                <div>
                    <label :class="labelClass">Semester Kelulusan</label>
                    <input type="text" :value="form.tahun_akademik_lulus" disabled :class="lockedInputClass" />
                </div>

                <div>
                    <label :class="labelClass">Tahun Lulus</label>
                    <input type="text" :value="form.tahun_lulus" disabled :class="lockedInputClass" />
                </div>

                <div>
                    <label :class="labelClass">Indeks Prestasi Kumulatif (IPK)</label>
                    <input type="text" :value="form.ipk" disabled :class="lockedInputClass" />
                </div>

                <div>
                    <label :class="labelClass">Total SKS Tempuh</label>
                    <input type="text" :value="form.total_sks" disabled :class="lockedInputClass" />
                </div>

                <div>
                    <label :class="labelClass">Total Angka Kualitas</label>
                    <input type="text" :value="form.total_angka_kualitas" disabled :class="lockedInputClass" />
                </div>

            </div>
        </div>

        <!-- Bagian 2: Tugas Akhir & Kelulusan -->
        <div class="bg-white rounded-2xl p-4 sm:p-8 shadow-xs border border-gray-100">
            <h2 class="text-lg sm:text-xl font-bold text-gray-900 mb-6 pb-3 border-b border-gray-100 flex items-center gap-2">
                <span class="w-1.5 h-5 bg-[#0D542B] rounded-full inline-block shrink-0"></span>
                Tugas Akhir & Kelulusan
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div v-if="isQuestionVisible('BIO_JUDUL_TA')" class="md:col-span-2">
                    <label :class="labelClass">{{ getQuestionLabel('BIO_JUDUL_TA', 'Judul Tugas Akhir / Skripsi') }}</label>
                    <textarea :value="form.judul_ta" rows="3" disabled :class="lockedInputClass"></textarea>
                </div>

                <div v-if="isQuestionVisible('BIO_JUDUL_TA')" class="md:col-span-2">
                    <label :class="labelClass">Judul Tugas Akhir (Bahasa Inggris)</label>
                    <textarea :value="form.judul_ta_inggris" rows="3" disabled :class="lockedInputClass"></textarea>
                </div>

                <div v-if="isQuestionVisible('BIO_TGL_LULUS')">
                    <label :class="labelClass">{{ getQuestionLabel('BIO_TGL_LULUS', 'Tanggal Kelulusan') }}</label>
                    <input type="date" :value="form.tanggal_lulus" disabled :class="lockedInputClass" />
                </div>
            </div>
        </div>

        <div v-if="step3Questions.length > 0" class="bg-white rounded-2xl p-4 sm:p-8 shadow-xs border border-gray-100">
            <div class="flex items-start gap-3 mb-6 pb-4 border-b border-gray-100">
                <div>
                    <h2 class="text-base font-bold text-gray-800">Informasi Tambahan</h2>
                    <p class="text-xs text-gray-400 mt-1">Pertanyaan tambahan yang dikonfigurasi oleh Superadmin.</p>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <ProfilPertanyaanInput
                    v-for="question in step3Questions"
                    :key="question.id"
                    :question="question"
                    :profile-answers="form.profile_answers"
                />
            </div>
        </div>
    </div>
</template>
