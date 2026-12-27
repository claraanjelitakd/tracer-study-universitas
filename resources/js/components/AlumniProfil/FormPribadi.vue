<!--
  Komponen Anak (Child Component): Form Data Pribadi
  File: resources/js/Pages/Alumni/Profil/Components/FormPribadi.vue

  DIPANGGIL OLEH (Parent Component):
  - resources/js/Pages/Alumni/Profil/Index.vue

  SUMBER DATA DARI BACKEND:
  - Controller: App\Http\Controllers\Alumni\Profil\ProfilController.php
-->
<script setup>
// Form pribadi alumni: menyimpan identitas dan relasi wilayah dengan field kode kanonik.
import { ref, computed } from 'vue';
import Swal from 'sweetalert2';
import ProfilPertanyaanInput from '@/Components/AlumniProfil/ProfilPertanyaanInput.vue';

/**
 * ====================================================================
 * MENERIMA DATA (PROPS) DARI PARENT (Profil/Index.vue atau TabProfil.vue)
 * Sumber backend: `ProfilController::index()` atau `AdminAlumniProfileService::buildFormData()`
 * ====================================================================
 */
const props = defineProps({
    // Objek form Inertia (`useForm(props.formData)`) yang menyimpan seluruh field `biodata` & `data_akademik`.
    form: Object,
    // Daftar seluruh provinsi dari tabel `propinsi` (`kode_provinsi`, `nama_provinsi`).
    provinces: Array,
    // Daftar kabupaten/kota dari tabel `kabupaten` (`kode_kabupaten`, `kode_provinsi`, `nama_kabupaten`).
    kabupatens: Array,
    // Daftar negara dari tabel `ref_negara` (`kode_negara`, `nama_negara`).
    negaras: Array,
    // Peta konfigurasi pertanyaan profil per kode (`F2B`, `F2C`, `F2D`, `BIO_PROVINSI`, dll.) dari
    // `AdminAlumniProfileService::getProfileQuestionConfigs()` (tabel `kuesioner_pertanyaan` & `kuesioner_section_pertanyaan`).
    profileQuestionConfigs: {
        type: Object,
        default: () => ({}),
    },
    // Daftar pertanyaan dinamis tambahan untuk modul profil dari `KuesionerSyncService::getDynamicProfileQuestions()`.
    profileQuestions: {
        type: Array,
        default: () => [],
    },
});

// Pertanyaan dinamis yang dikonfigurasi SuperAdmin untuk Step 1 (profil_step = 1)
const step1Questions = computed(() =>
    props.profileQuestions.filter((q) => q.profil_step === 1)
);

// Helper pembacaan konfigurasi pertanyaan dinamis dari Super Admin
const getQuestionLabel = (code, fallback) => {
    return props.profileQuestionConfigs?.[code]?.subpertanyaan || fallback;
};

// Mengecek apakah pertanyaan pada kode tertentu bersifat wajib diisi sesuai konfigurasi admin.
const isQuestionRequired = (code, fallback = true) => {
    return props.profileQuestionConfigs?.[code]?.wajib ?? fallback;
};

// Mengambil teks petunjuk atau keterangan tambahan untuk pertanyaan berdasarkan kodenya.
const getQuestionHint = (code, fallback = '') => {
    return props.profileQuestionConfigs?.[code]?.keterangan || fallback;
};

// Menentukan apakah pertanyaan dengan kode tertentu perlu ditampilkan di form.
const isQuestionVisible = (code) => {
    if (!props.profileQuestionConfigs || Object.keys(props.profileQuestionConfigs).length === 0) {
        return true;
    }
    return Boolean(props.profileQuestionConfigs[code]);
};

// State untuk menyimpan URL pratinjau foto profil yang baru dipilih dari perangkat.
const fotoPreview = ref(null);
// Referensi elemen input file tersembunyi untuk memilih file foto profil.
const fileInputRef = ref(null);

// Memicu klik pada input file tersembunyi saat pengguna menekan tombol unggah foto.
const triggerFileInput = () => {
    fileInputRef.value?.click();
};

// Memvalidasi format dan ukuran file foto yang dipilih lalu membuat pratinjau gambar.
const handleFotoChange = (e) => {
    const file = e.target.files?.[0];
    if (file) {
        if (!file.type.startsWith('image/')) {
            Swal.fire({
                title: 'Format file tidak sesuai',
                text: 'Silakan pilih file gambar JPG, PNG, atau WebP.',
                icon: 'warning',
                confirmButtonColor: '#0D542B',
            });
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            Swal.fire({
                title: 'Ukuran foto terlalu besar',
                text: 'Ukuran file foto maksimal 2MB.',
                icon: 'warning',
                confirmButtonColor: '#0D542B',
            });
            return;
        }
        props.form.foto = file;
        const reader = new FileReader();
        reader.onload = (event) => {
            fotoPreview.value = event.target?.result;
        };
        reader.readAsDataURL(file);
    }
};

// Menampilkan modal pratinjau foto profil dalam ukuran lebih besar menggunakan SweetAlert.
const previewFoto = () => {
    const fotoUrl = fotoPreview.value || (typeof props.form.foto === 'string' ? props.form.foto : null);

    if (!fotoUrl) {
        return;
    }

    Swal.fire({
        title: 'Pratinjau Foto Profil',
        imageUrl: fotoUrl,
        imageAlt: props.form.nama || 'Foto Profil Alumni',
        showCloseButton: true,
        showConfirmButton: false,
        width: 'min(32rem, calc(100vw - 2rem))',
        customClass: {
            popup: 'rounded-2xl',
            image: 'max-h-[70vh] rounded-xl object-contain',
        },
    });
};

// Helper validasi email
const isValidEmail = (val) => {
    if (!val) return false;
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(val).trim());
};

// Helper validasi No HP
const isValidPhone = (val) => {
    if (!val) return false;
    const clean = String(val).replace(/[^0-9+]/g, '');
    return clean.length >= 10 && clean.length <= 15;
};

// Handler input telepon hanya angka & tanda +
const handlePhoneInput = (e) => {
    props.form.nomor_telepon = e.target.value.replace(/[^0-9+]/g, '').slice(0, 15);
};

// Kelas CSS standar untuk kolom input data akademik yang dikunci dan tidak dapat diubah.
const lockedInputClass = "block w-full border border-gray-200 bg-gray-100 text-gray-700 rounded-xl px-4 py-3 text-sm font-medium cursor-not-allowed select-none";
</script>

<template>
    <div class="space-y-8">

        <!-- ================================================================= -->
        <!-- BAGIAN 1: IDENTITAS DIRI RESMI (DARI DATA AKADEMIK)              -->
        <!-- ================================================================= -->
        <div class="bg-white rounded-2xl p-4 sm:p-8 shadow-xs border border-gray-100">
            <div class="flex items-center justify-between flex-wrap gap-x-3 gap-y-1 mb-4 pb-3 border-b border-gray-100 flex-wrap gap-2">
                <h2 class="text-lg sm:text-xl font-bold text-gray-900 flex items-center gap-2">
                    <span class="w-1.5 h-5 bg-[#0D542B] rounded-full inline-block shrink-0"></span>
                    Identitas Diri Resmi
                </h2>
                <span class="text-xs font-semibold px-2.5 py-1 bg-gray-100 text-gray-600 rounded-lg border border-gray-200">
                    Data Induk Akademik (Terkunci Otomatis)
                </span>
            </div>

            <details class="lipat-info mb-5">
                <summary>Kenapa sebagian data dikunci?</summary>
                <div>
                    Nama, tanggal lahir, jenis kelamin, kewarganegaraan, dan dokumen akademik terhubung langsung dari Pangkalan Data Akademik resmi kampus dan dikunci secara permanen untuk menjamin validitas serta mencegah duplikasi data.
                </div>
            </details>

            <!-- Foto Profil Resmi Alumni -->
            <div
                class="mb-6 p-4 sm:p-5 rounded-2xl border flex flex-col sm:flex-row items-center sm:items-start gap-5 transition-colors"
                :class="fotoPreview || form.foto ? 'bg-slate-50 border-slate-200' : 'bg-emerald-50/40 border-[#0D542B]/30'"
            >
                <div class="relative shrink-0">
                    <div
                        class="w-24 h-24 sm:w-28 sm:h-28 rounded-2xl overflow-hidden shadow-xs flex items-center justify-center transition-colors cursor-pointer"
                        :class="fotoPreview || form.foto ? 'border-2 border-white bg-slate-100' : 'border-2 border-dashed border-[#0D542B]/50 bg-white hover:bg-emerald-50/50'"
                        @click="!fotoPreview && !form.foto ? triggerFileInput() : null"
                    >
                        <img
                            v-if="fotoPreview"
                            :src="fotoPreview"
                            alt="Pratinjau Foto"
                            class="w-full h-full object-cover object-top"
                        />
                        <img
                            v-else-if="form.foto && typeof form.foto === 'string'"
                            :src="form.foto"
                            :alt="form.nama || 'Foto Profil'"
                            class="w-full h-full object-cover object-top"
                        />
                        <div v-else class="flex flex-col items-center justify-center text-[#0D542B] px-2 text-center">
                            <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                            <span v-if="isQuestionRequired('BIO_FOTO', false)" class="text-xs font-extrabold text-[#0D542B] mt-1 leading-tight">Wajib Diisi</span>
                            <span v-else class="text-xs font-bold text-slate-400 mt-1 leading-tight">Opsional</span>
                        </div>
                    </div>
                </div>

                <div class="flex-1 text-center sm:text-left space-y-2">
                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                        <h3 class="text-sm font-bold text-gray-900">
                            Foto Profil Alumni <span v-if="isQuestionRequired('BIO_FOTO', false)" class="text-rose-500 font-bold">*</span>
                        </h3>
                        <span v-if="form.foto && typeof form.foto === 'string' && form.foto.includes('uploads/profile')" class="px-2 py-0.5 bg-emerald-100 text-[#0D542B] text-xs font-bold rounded-md">
                            Tersinkron LinkedIn / Terverifikasi
                        </span>
                        <span v-else-if="fotoPreview || form.foto" class="px-2 py-0.5 bg-emerald-100 text-[#0D542B] text-xs font-bold rounded-md">
                            Foto Tersedia
                        </span>
                        <span v-else class="px-2 py-0.5 bg-emerald-50 text-[#0D542B] border border-[#0D542B]/30 text-xs font-bold rounded-md">
                            Belum Ada Foto
                        </span>
                    </div>

                    <p class="text-xs text-gray-600 leading-relaxed max-w-xl">
                        Dapat disinkronkan otomatis dari LinkedIn atau diunggah mandiri (JPG/PNG max 2MB).
                    </p>
                    <details class="lipat-info">
                        <summary>Foto ini dipakai untuk apa?</summary>
                        <div>
                            Foto resmi alumni akan ditampilkan pada direktori alumni kampus, berkas tracer study, dan verifikasi profil lulusan.
                        </div>
                    </details>

                    <div class="pt-1 flex flex-wrap items-center justify-center sm:justify-start gap-2">
                        <input
                            ref="fileInputRef"
                            type="file"
                            accept="image/jpeg,image/png,image/webp,image/jpg"
                            class="hidden"
                            @change="handleFotoChange"
                        />
                        <button
                            type="button"
                            @click="triggerFileInput"
                            class="px-4 py-2 rounded-xl text-xs font-bold transition shadow-xs cursor-pointer"
                            :class="fotoPreview || form.foto ? 'bg-white hover:bg-gray-50 border border-gray-300 text-gray-700' : 'bg-[#0D542B] hover:bg-[#093d1f] text-white'"
                        >
                            <span>{{ fotoPreview || form.foto ? 'Ganti Foto' : 'Unggah Foto Sekarang' }}</span>
                        </button>

                        <button
                            v-if="fotoPreview || (form.foto && typeof form.foto === 'string')"
                            type="button"
                            @click="previewFoto"
                            class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition cursor-pointer"
                        >
                            <span>Lihat Foto</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-x-3 gap-y-5 sm:gap-5">
                <!-- NIM (Terkunci) -->
                <div v-if="isQuestionVisible('F1')" class="max-md:col-span-2">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5">
                        {{ getQuestionLabel('F1', 'Nomor Induk Mahasiswa (NIM)') }}
                    </label>
                    <input type="text" :value="form.nim" disabled :class="lockedInputClass" />
                </div>

                <!-- Nama Lengkap (Terkunci dari Data Akademik) -->
                <div v-if="isQuestionVisible('F2A')" class="max-md:col-span-2">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5 flex flex-wrap items-center justify-between gap-x-3">
                        <span>{{ getQuestionLabel('F2A', 'Nama Lengkap (Sesuai Ijazah)') }}</span>
                        <span class="max-sm:hidden text-xs text-gray-400 font-normal">Data Akademik</span>
                    </label>
                    <input
                        type="text"
                        :value="form.nama"
                        disabled
                        :class="lockedInputClass"
                        title="Nama lengkap sesuai data akademik resmi kampus"
                    />
                </div>

                <!-- Tanggal Lahir -->
                <div v-if="isQuestionVisible('BIO_TANGGAL_LAHIR')">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5 flex flex-wrap items-center justify-between gap-x-3">
                        <span>{{ getQuestionLabel('BIO_TANGGAL_LAHIR', 'Tanggal Lahir') }}</span>
                        <span class="max-sm:hidden text-xs text-gray-400 font-normal">Data Akademik</span>
                    </label>
                    <input
                        type="text"
                        :value="form.tanggal_lahir"
                        disabled
                        :class="lockedInputClass"
                    />
                </div>

                <!-- Jenis Kelamin -->
                <div v-if="isQuestionVisible('BIO_JK')">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5 flex flex-wrap items-center justify-between gap-x-3">
                        <span>{{ getQuestionLabel('BIO_JK', 'Jenis Kelamin') }}</span>
                        <span class="max-sm:hidden text-xs text-gray-400 font-normal">Data Akademik</span>
                    </label>
                    <input
                        type="text"
                        :value="form.jenis_kelamin"
                        disabled
                        :class="lockedInputClass"
                    />
                </div>

                <!-- Kewarganegaraan -->
                <div v-if="isQuestionVisible('BIO_WARGA_NEGARA')" class="max-md:col-span-2">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5 flex flex-wrap items-center justify-between gap-x-3">
                        <span>{{ getQuestionLabel('BIO_WARGA_NEGARA', 'Kewarganegaraan') }}</span>
                        <span class="max-sm:hidden text-xs text-gray-400 font-normal">Data Akademik</span>
                    </label>
                    <input
                        type="text"
                        :value="form.warga_negara || 'WNI'"
                        disabled
                        :class="lockedInputClass"
                    />
                </div>

            </div>
        </div>

        <!-- ================================================================= -->
        <!-- BAGIAN 2: KONTAK & ALAMAT DOMISILI (LOKASI PENUGASAN / CABANG)    -->
        <!-- ================================================================= -->
        <div class="bg-white rounded-2xl p-4 sm:p-8 shadow-xs border border-gray-100">
            <div class="flex items-center justify-between flex-wrap gap-x-3 gap-y-1 mb-4 pb-3 border-b border-gray-100 flex-wrap gap-2">
                <h2 class="text-lg sm:text-xl font-bold text-gray-900 flex items-center gap-2">
                    <span class="w-1.5 h-5 bg-[#0D542B] rounded-full inline-block shrink-0"></span>
                    Kontak & Alamat Domisili (Lokasi Penugasan / Kantor Cabang)
                </h2>
                <span class="text-xs text-gray-400 font-medium">Kolom bertanda <span class="text-rose-500 font-bold">*</span> wajib diisi</span>
            </div>

            <details class="lipat-info mb-5">
                <summary>Pedoman Domisili & Wilayah Kantor Cabang</summary>
                <div>
                    Alamat domisili pada bagian ini mencatat lokasi tempat tinggal Anda sekaligus wilayah kantor cabang/lokasi operasional tempat Anda bertugas saat ini. Jika perusahaan tempat Anda bekerja memiliki kantor pusat (Head Office) di kota atau negara lain, data kantor pusat dipilih pada langkah Pekerjaan (Data Perusahaan / Head Office), sedangkan domisili cabang/tempat penugasan Anda dicatat di sini.
                </div>
            </details>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <h3 class="form-kelompok md:col-span-2 text-base font-bold text-[#0D542B]">Kontak</h3>

                <!-- Nomor Telepon / WA -->
                <div v-if="isQuestionVisible('F2B')">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5">
                        {{ getQuestionLabel('F2B', 'Nomor Telepon / WhatsApp') }} <span v-if="isQuestionRequired('F2B')" class="text-rose-500 font-bold">*</span>
                    </label>
                    <input
                        type="tel"
                        :value="form.nomor_telepon"
                        @input="handlePhoneInput"
                        autocomplete="off"
                        class="block w-full border border-gray-300 bg-white text-gray-900 rounded-xl shadow-xs px-4 py-3 text-sm font-medium transition-colors focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B] outline-none"
                        placeholder="Contoh: 081234567890"
                    />
                </div>

                <!-- Email Pribadi -->
                <div v-if="isQuestionVisible('F2C')">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5">
                        {{ getQuestionLabel('F2C', 'Email Pribadi') }} <span v-if="isQuestionRequired('F2C')" class="text-rose-500 font-bold">*</span>
                    </label>
                    <input
                        type="email"
                        v-model="form.email_pribadi"
                        autocomplete="off"
                        class="block w-full border border-gray-300 bg-white text-gray-900 rounded-xl shadow-xs px-4 py-3 text-sm font-medium transition-colors focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B] outline-none"
                        placeholder="contoh: nama.alumni@gmail.com"
                    />
                </div>

                <h3 class="form-kelompok md:col-span-2 text-base font-bold text-[#0D542B]">Alamat domisili</h3>

                <!-- Alamat Domisili -->
                <div v-if="isQuestionVisible('F2D')" class="md:col-span-2">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5">
                        {{ getQuestionLabel('F2D', 'Alamat Domisili Tempat Tinggal / Kantor Cabang Saat Ini') }} <span v-if="isQuestionRequired('F2D')" class="text-rose-500 font-bold">*</span>
                    </label>
                    <textarea
                        v-model="form.alamat_saat_ini"
                        rows="3"
                        class="block w-full border border-gray-300 bg-white text-gray-900 rounded-xl shadow-xs px-4 py-3 text-sm font-medium transition-colors focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B] outline-none"
                        placeholder="Nama Jalan, RT/RW, Dusun/Kelurahan (Alamat domisili tempat tinggal atau lokasi kantor cabang bertugas)..."
                    ></textarea>
                </div>

                <!-- Provinsi -->
                <div v-if="isQuestionVisible('BIO_PROVINSI')">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5">
                        {{ getQuestionLabel('BIO_PROVINSI', 'Provinsi Domisili / Penugasan Cabang') }} <span v-if="isQuestionRequired('BIO_PROVINSI')" class="text-rose-500 font-bold">*</span>
                    </label>
                    <select
                        v-model="form.kode_provinsi"
                        class="block w-full border border-gray-300 bg-white text-gray-900 rounded-xl shadow-xs px-4 py-3 text-sm font-medium transition-colors focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B] outline-none"
                    >
                        <option value="">-- Pilih Provinsi Domisili / Cabang --</option>
                        <option v-for="prov in provinces" :key="prov.kode_provinsi" :value="prov.kode_provinsi">{{ prov.nama_provinsi }}</option>
                    </select>
                </div>

                <!-- Kabupaten / Kota -->
                <div v-if="isQuestionVisible('BIO_KABUPATEN')">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5">
                        {{ getQuestionLabel('BIO_KABUPATEN', 'Kabupaten / Kota Domisili / Penugasan Cabang') }} <span v-if="isQuestionRequired('BIO_KABUPATEN')" class="text-rose-500 font-bold">*</span>
                    </label>
                    <select
                        v-model="form.kode_kabupaten"
                        class="block w-full border border-gray-300 bg-white text-gray-900 rounded-xl shadow-xs px-4 py-3 text-sm font-medium transition-colors focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B] outline-none"
                    >
                        <option value="">-- Pilih Kabupaten/Kota Domisili / Cabang --</option>
                        <option v-for="kab in kabupatens" :key="kab.kode_kabupaten" :value="kab.kode_kabupaten" v-show="!form.kode_provinsi || kab.kode_provinsi == form.kode_provinsi">
                            {{ kab.nama_kabupaten }}
                        </option>
                    </select>
                </div>

                <!-- Kecamatan -->
                <div v-if="isQuestionVisible('BIO_KECAMATAN')">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5">
                        {{ getQuestionLabel('BIO_KECAMATAN', 'Kecamatan') }} <span v-if="isQuestionRequired('BIO_KECAMATAN')" class="text-rose-500 font-bold">*</span>
                    </label>
                    <input
                        type="text"
                        v-model="form.kecamatan"
                        autocomplete="off"
                        class="block w-full border border-gray-300 bg-white text-gray-900 rounded-xl shadow-xs px-4 py-3 text-sm font-medium transition-colors focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B] outline-none"
                        placeholder="Kecamatan"
                    />
                </div>

                <!-- Kelurahan / Desa -->
                <div v-if="isQuestionVisible('BIO_KELURAHAN')">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5">
                        {{ getQuestionLabel('BIO_KELURAHAN', 'Kelurahan / Desa') }} <span v-if="isQuestionRequired('BIO_KELURAHAN')" class="text-rose-500 font-bold">*</span>
                    </label>
                    <input
                        type="text"
                        v-model="form.kelurahan"
                        autocomplete="off"
                        class="block w-full border border-gray-300 bg-white text-gray-900 rounded-xl shadow-xs px-4 py-3 text-sm font-medium transition-colors focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B] outline-none"
                        placeholder="Kelurahan/Desa"
                    />
                </div>

                <!-- Kode Pos -->
                <div v-if="isQuestionVisible('BIO_KODE_POS')">
                    <label class="block text-xs sm:text-sm font-bold text-gray-700 mb-1.5">
                        {{ getQuestionLabel('BIO_KODE_POS', 'Kode Pos') }} <span v-if="isQuestionRequired('BIO_KODE_POS')" class="text-rose-500 font-bold">*</span>
                    </label>
                    <input
                        type="text"
                        v-model="form.kode_pos"
                        autocomplete="off"
                        class="block w-full border border-gray-300 bg-white text-gray-900 rounded-xl shadow-xs px-4 py-3 text-sm font-medium transition-colors focus:border-[#0D542B] focus:ring-1 focus:ring-[#0D542B] outline-none"
                        placeholder="Kode Pos (5 digit)"
                    />
                </div>
            </div>
        </div>

        <div v-if="step1Questions.length > 0" class="bg-white rounded-2xl p-4 sm:p-8 shadow-xs border border-gray-100">
            <div class="flex items-start gap-3 mb-6 pb-4 border-b border-gray-100">
                <div>
                    <h2 class="text-base font-bold text-gray-800">Informasi Tambahan</h2>
                    <p class="text-xs text-gray-400 mt-1">Pertanyaan tambahan yang dikonfigurasi oleh Superadmin.</p>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <ProfilPertanyaanInput
                    v-for="question in step1Questions"
                    :key="question.id"
                    :question="question"
                    :profile-answers="form.profile_answers"
                />
            </div>
        </div>

    </div>
</template>
