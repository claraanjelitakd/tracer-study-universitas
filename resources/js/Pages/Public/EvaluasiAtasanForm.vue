<!--
  Halaman Publik: Formulir Evaluasi Pengguna Lulusan (Atasan)
  File: resources/js/Pages/Public/EvaluasiAtasanForm.vue

  Deskripsi:
  Menampilkan sapaan formal kepada atasan, ringkasan informasi alumni yang dikelompokkan
  secara ringkas (tanpa puluhan card terpisah), avatar profil alumni bergaya dropdown di header,
  serta 3 langkah pengisian evaluasi atasan.
-->
<script setup>
// Form publik evaluasi atasan: section dan pertanyaan dirender dari metadata backend.
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Swal from 'sweetalert2';

// Props dari EvaluasiAtasanController@show
const props = defineProps({
    token: String,
    evaluasi: Object,
    pertanyaanList: {
        type: Array,
        default: () => [],
    },
    // Metadata section stepper dari backend agar formulir mengikuti kontrak master.
    sections: {
        type: Array,
        default: () => [],
    },
    existingResponses: {
        type: Object,
        default: () => ({}),
    },
    existingCatatan: {
        type: String,
        default: '',
    },
    alumniInfo: Object,
    initialCompany: Object,
    // Opsi jenis instansi dan bentuk head office diselaraskan dengan master profil alumni.
    companyOptions: {
        type: Object,
        default: () => ({}),
    },
    isSubmitted: Boolean,
});

// State dropdown profil alumni di pojok kanan header (identik dengan navbar alumni)
const isAlumniMenuOpen = ref(false);
// Referensi elemen DOM dropdown profil alumni untuk mendeteksi klik di luar area menu.
const alumniMenuRef = ref(null);

// Menutup dropdown profil alumni saat pengguna mengklik di luar area menu.
const closeAlumniMenuOnClickOutside = (event) => {
    if (alumniMenuRef.value && !alumniMenuRef.value.contains(event.target)) {
        isAlumniMenuOpen.value = false;
    }
};

onMounted(() => {
    document.addEventListener('click', closeAlumniMenuOnClickOutside);
});

onUnmounted(() => {
    document.removeEventListener('click', closeAlumniMenuOnClickOutside);
});

// Inisial nama alumni jika belum memiliki foto
const alumniInitials = computed(() => {
    const rawName = String(props.alumniInfo?.nama || 'A').trim();
    const parts = rawName.split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return rawName.slice(0, 2).toUpperCase();
});

// Inisialisasi langkah aktif: default langsung ke 'penilaian' (Skala Likert) atau mengikuti query param ?step=
const getInitialStep = () => {
    if (typeof window !== 'undefined') {
        const urlParams = new URLSearchParams(window.location.search);
        const stepParam = urlParams.get('step');
        if (stepParam && ['karakteristik', 'penilaian', 'instansi'].includes(stepParam)) {
            return stepParam;
        }
    }
    return 'penilaian';
};

// State untuk menyimpan kunci langkah formulir yang sedang aktif.
const activeStep = ref(getInitialStep());

// Daftar langkah publik menyembunyikan metadata master dan menomori ulang dua langkah yang benar-benar diisi atasan.
const steps = computed(() => {
    const sections = props.sections.length
        ? props.sections.filter((section) => section.key !== 'instansi')
        : [
            { key: 'karakteristik', title: 'Karakteristik Perusahaan & Sebaran Alumni', description: 'Jumlah pegawai, sebaran alumni UKDW, dan standar gaji pertama.', order: 1 },
            { key: 'penilaian', title: 'Penilaian Kesiapan & Kinerja Alumni', description: 'Kesiapan kerja dan kompetensi alumni.', order: 2 },
        ];

    return sections.map((section, index) => ({
        id: section.key,
        name: section.title,
        subtitle: section.description,
        step: String(index + 1),
    }));
});

// Pisahkan field perusahaan dari butir penilaian agar satu tabel master dapat mengatur seluruh stepper.
const companyQuestions = computed(() => props.pertanyaanList.filter((q) => q.is_company_field));
// Menyaring daftar pertanyaan evaluasi kinerja dan kesiapan kerja alumni.
const evaluationQuestions = computed(() => props.pertanyaanList.filter((q) => !q.is_company_field));
// Mengambil daftar pertanyaan evaluasi yang termasuk dalam langkah tertentu.
const evaluationQuestionsForStep = (stepId) => evaluationQuestions.value.filter((q) => q.langkah === stepId);
// Mengambil daftar butir penilaian skala Likert selain pertanyaan kesiapan kerja.
const likertPertanyaanList = computed(() => evaluationQuestionsForStep('penilaian').filter((q) => q.kode !== 'tingkat_kesiapan_kerja'));
// Mengambil objek pertanyaan khusus untuk tingkat kesiapan kerja alumni.
const kesiapanPertanyaan = computed(() => evaluationQuestionsForStep('penilaian').find((q) => q.kode === 'tingkat_kesiapan_kerja'));
// Opsi kesiapan kerja ditampilkan dari tingkat terendah ke tertinggi tanpa mengubah urutan master untuk scoring.
const kesiapanOptions = computed(() => [...(kesiapanPertanyaan.value?.pilihan_jawaban || [])].reverse());
// Opsi skala kinerja ditampilkan dari paling kurang ke paling baik; backend tetap memakai urutan master untuk scoring.
const skalaNilaiOptions = computed(() => [...(likertPertanyaanList.value[0]?.pilihan_jawaban || [])].reverse());

// Menentukan field perusahaan yang harus dirender pada langkah yang dipilih admin.
const evaluatorCharacteristicCodes = ['jumlah_pegawai', 'jumlah_alumni_ukdw', 'standar_gaji_pertama'];
// Menyaring field karakteristik perusahaan yang aktif untuk langkah tertentu.
const companyQuestionsForStep = (stepId) => companyQuestions.value.filter((q) => q.langkah === stepId && evaluatorCharacteristicCodes.includes(q.kode));

// Status aktif field perusahaan mengikuti tombol Aktif/Nonaktif pada halaman kelola pertanyaan.
const isCompanyQuestionActive = (code) => companyQuestions.value.some((question) => question.kode === code);

// Mengambil metadata satu field perusahaan untuk membaca opsi dari database.
const companyQuestion = (code) => companyQuestions.value.find((question) => question.kode === code);

// Mengambil opsi pilihan yang disimpan pada master pertanyaan.
const optionsForCompanyQuestion = (question) => question.pilihan_jawaban || [];

// Menentukan opsi pertanyaan umum dari metadata database tanpa daftar pilihan hardcode.
const optionsForEvaluationQuestion = (question) => question.pilihan_jawaban || [];

// Pilihan F11 dipakai bersama alumni agar klasifikasi instansi tidak berbeda antarform.
const jenisPerusahaanOptions = computed(() => props.companyOptions?.jenis_perusahaan?.length
    ? props.companyOptions.jenis_perusahaan
    : [
        'Instansi pemerintah',
        'Organisasi non-profit/Lembaga Swadaya Masyarakat',
        'Perusahaan swasta',
        'Wiraswasta/perusahaan sendiri',
        'BUMN/BUMD',
        'Institusi/Organisasi Multilateral',
        'Lainnya',
    ]);

// Siapkan state default jawaban untuk setiap butir pertanyaan
const initialJawaban = {};
evaluationQuestions.value.forEach((q) => {
    initialJawaban[q.kode] = props.existingResponses[q.kode] || '';
});

// Normalisasi nilai skala perusahaan dari profil alumni agar cocok dengan pilihan Langkah 2
const normalizeSkala = (val) => {
    if (!val) return '';
    if (val === 'Regional/Lokal') return 'Lokal';
    return val;
};

// Helper cek nilai teks tidak kosong
const cleanText = (val) => {
    const str = String(val ?? '').trim();
    return str !== '' && str !== '-' ? str : '';
};

const masterJumlahPegawai = cleanText(props.initialCompany?.jumlah_pegawai || '');
const isJumlahPegawaiLocked = computed(() => masterJumlahPegawai !== '');

// State form utama Inertia
const form = useForm({
    // Metadata master tetap dikirim untuk kompatibilitas backend, tetapi tidak ditampilkan sebagai langkah input.
    nama_perusahaan: props.initialCompany?.nama || '',
    jenis_perusahaan: props.initialCompany?.jenis_perusahaan || '',
    jenis_perusahaan_lainnya: props.initialCompany?.jenis_perusahaan_lainnya || '',
    alamat_lengkap: props.initialCompany?.alamat || '',
    kode_pos: props.initialCompany?.kode_pos || '',
    no_telp_fax: props.initialCompany?.no_telp_fax || '',
    homepage: props.initialCompany?.homepage || '',
    nama_atasan: props.initialCompany?.nama_atasan || '',

    // Langkah 1 publik: Karakteristik Perusahaan & Sebaran Alumni UKDW
    bentuk_perusahaan: props.initialCompany?.bentuk || '',
    skala_perusahaan: normalizeSkala(props.initialCompany?.skala || ''),
    jumlah_pegawai: props.existingResponses.jumlah_pegawai || masterJumlahPegawai || '',
    jumlah_alumni_ukdw: props.existingResponses.jumlah_alumni_ukdw || '',
    standar_gaji_pertama: props.existingResponses.standar_gaji_pertama || '',

    // Langkah 2 publik: Jawaban Kuesioner Evaluasi & Saran
    jawaban: initialJawaban,
    catatan_lainnya: props.existingCatatan || '',
});

// Semua metadata head office hanya dibaca oleh atasan; perubahan dilakukan admin melalui master perusahaan.
const isHeadOfficeFieldLocked = (fieldName) => [
    'nama_perusahaan',
    'jenis_perusahaan',
    'jenis_perusahaan_lainnya',
    'alamat_lengkap',
    'kode_pos',
    'no_telp_fax',
    'homepage',
].includes(fieldName);

// Nama atasan untuk sapaan pembuka
const greetingSupervisorName = computed(() => {
    return cleanText(form.nama_atasan) || cleanText(props.initialCompany?.nama_atasan) || 'Pimpinan / Atasan Penilai';
});

// Ringkasan terstruktur menjadi maksimal 3 grup bersih (Jabatan, Instansi, Studi Lanjut) agar tidak bertumpuk banyak card
const careerSummary = computed(() => {
    const info = props.alumniInfo || {};
    const jabatan = cleanText(info.posisi_jabatan);
    const divisi = cleanText(info.bidang_pekerjaan);
    const kategori = cleanText(info.kategori_pekerjaan);

    const primaryLine = [jabatan, divisi].filter(Boolean).join(' — ') || kategori;
    const secondaryLine = jabatan || divisi ? (kategori ? `Status Aktivitas: ${kategori}` : '') : '';

    if (!primaryLine && !secondaryLine) return null;
    return { primaryLine, secondaryLine };
});

// Menyusun ringkasan profil instansi dan lokasi kantor pusat tempat alumni bekerja.
const companySummary = computed(() => {
    const info = props.alumniInfo || {};
    const nama = cleanText(form.nama_perusahaan) || cleanText(info.perusahaan);
    const jenis = cleanText(form.jenis_perusahaan) || cleanText(info.jenis_perusahaan);
    const bentuk = cleanText(form.bentuk_perusahaan) || cleanText(info.bentuk_perusahaan);
    const skala = cleanText(form.skala_perusahaan) || cleanText(info.skala_perusahaan);
    const alamat = cleanText(form.alamat_lengkap) || cleanText(info.alamat_perusahaan);
    const lokasi = cleanText(info.domisili_head_office) || cleanText(info.lokasi_perusahaan);
    const kodePos = cleanText(form.kode_pos) || cleanText(info.kode_pos_perusahaan);
    const cakupan = cleanText(info.jenis_lokasi);

    const metaParts = [jenis, bentuk, skala ? `Skala ${skala}` : '', cakupan].filter(Boolean);
    const addressLine = [alamat, kodePos].filter(Boolean).join(', ');

    if (!nama && metaParts.length === 0 && !addressLine && !lokasi) return null;
    return {
        nama: nama || 'Instansi Tempat Bekerja',
        metaLine: metaParts.join(' • '),
        addressLine,
        domicileLine: lokasi,
    };
});

// Menyusun ringkasan informasi studi lanjut alumni jika sedang menempuh pendidikan lagi.
const studySummary = computed(() => {
    const info = props.alumniInfo || {};
    const jenjang = cleanText(info.pendidikan_tingkat);
    const prodi = cleanText(info.pendidikan_prodi);
    const univ = cleanText(info.perguruan_tinggi);

    if (!jenjang && !prodi && !univ) return null;
    const primaryLine = [jenjang, prodi].filter(Boolean).join(' — ') || univ;
    const secondaryLine = (jenjang || prodi) && univ ? univ : '';

    return { primaryLine, secondaryLine };
});

// Fungsi toggle / batal pilih (cancel) untuk field karakteristik.
const toggleFieldOption = (fieldName, val) => {
    if (form[fieldName] === val) {
        form[fieldName] = '';
    } else {
        form[fieldName] = val;
    }
};

// Fungsi toggle / batal pilih (cancel) untuk jawaban penilaian.
const toggleJawaban = (kode, nilai) => {
    if (form.jawaban[kode] === nilai) {
        form.jawaban[kode] = '';
    } else {
        form.jawaban[kode] = nilai;
    }
};

// Menghapus pilihan jawaban untuk kode pertanyaan evaluasi tertentu.
const clearJawaban = (kode) => {
    form.jawaban[kode] = '';
};

// State penanda apakah formulir evaluasi sudah berhasil dikirim.
const submitSuccess = ref(props.isSubmitted || false);

// Evaluasi kelengkapan per langkah
const isStepCompleted = (stepId) => {
    if (stepId === 'instansi') {
        const companyFieldsCompleted = companyQuestionsForStep(stepId).every((question) => !!form[question.kode]);
        const evaluationFieldsCompleted = evaluationQuestionsForStep(stepId).every((question) => !!form.jawaban[question.kode]);
        return !!(
            form.nama_perusahaan &&
            form.jenis_perusahaan &&
            form.alamat_lengkap &&
            form.nama_atasan &&
            companyFieldsCompleted &&
            evaluationFieldsCompleted
        );
    }
    if (stepId === 'karakteristik') {
        const companyFieldsCompleted = companyQuestionsForStep(stepId).every((question) => !!form[question.kode]);
        const evaluationFieldsCompleted = evaluationQuestionsForStep(stepId).every((question) => !!form.jawaban[question.kode]);
        return companyFieldsCompleted && evaluationFieldsCompleted;
    }
    if (stepId === 'penilaian') {
        const kesiapanOk = kesiapanPertanyaan.value ? !!form.jawaban[kesiapanPertanyaan.value.kode] : true;
        const likertOk = likertPertanyaanList.value.every((q) => !!form.jawaban[q.kode]);
        const companyFieldsCompleted = companyQuestionsForStep(stepId).every((question) => !!form[question.kode]);
        return kesiapanOk && likertOk && companyFieldsCompleted && evaluationQuestionsForStep(stepId).every((question) => !!form.jawaban[question.kode]);
    }
    return false;
};

// Navigasi langkah
const goToStep = (stepId) => {
    activeStep.value = stepId;
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

// Mengembalikan fokus ke ringkasan alumni tanpa membuka kembali metadata master.
const scrollToSummary = () => {
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

// Memvalidasi langkah aktif sebelum berpindah ke langkah pengisian berikutnya.
const nextStep = () => {
    if (activeStep.value === 'instansi') {
        if (!isStepCompleted('instansi')) {
            Swal.fire({
                icon: 'warning',
                title: 'Data Belum Lengkap',
                text: 'Mohon lengkapi Nama Perusahaan, Alamat Perusahaan, dan Nama Atasan sebelum melanjutkan.',
                confirmButtonColor: '#0D542B',
            });
            return;
        }
        goToStep('karakteristik');
    } else if (activeStep.value === 'karakteristik') {
        if (!isStepCompleted('karakteristik')) {
            Swal.fire({
                icon: 'warning',
                title: 'Karakteristik Belum Dipilih',
                text: 'Mohon lengkapi seluruh karakteristik instansi dan keberadaan alumni pada langkah 2.',
                confirmButtonColor: '#0D542B',
            });
            return;
        }
        goToStep('penilaian');
    }
};

// Kembali ke langkah pengisian sebelumnya atau ke bagian ringkasan.
const prevStep = () => {
    if (activeStep.value === 'penilaian') {
        goToStep('karakteristik');
    } else if (activeStep.value === 'karakteristik') {
        scrollToSummary();
    }
};

// Memvalidasi seluruh isian wajib lalu mengirim data evaluasi atasan ke backend.
const submitForm = () => {
    // Pastikan langkah karakteristik telah diisi sebelum mengirim
    if (!isStepCompleted('karakteristik')) {
        goToStep('karakteristik');
        Swal.fire({
            icon: 'warning',
            title: 'Karakteristik Belum Lengkap',
            text: 'Mohon lengkapi seluruh karakteristik instansi dan keberadaan alumni pada langkah 1 sebelum mengirim respon.',
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    const missingKeys = evaluationQuestions.value.filter((q) => !form.jawaban[q.kode]);
    if (missingKeys.length > 0) {
        goToStep('penilaian');
        Swal.fire({
            icon: 'warning',
            title: 'Penilaian Belum Lengkap',
            text: `Mohon lengkapi penilaian pada semua aspek (${missingKeys.length} pertanyaan/aspek belum dinilai).`,
            confirmButtonColor: '#0D542B',
        });
        return;
    }

    form.post(`/evaluasi-atasan/${props.token}`, {
        preserveScroll: true,
        onSuccess: () => {
            submitSuccess.value = true;
            Swal.fire({
                icon: 'success',
                title: 'Evaluasi Berhasil Disimpan',
                text: 'Terima kasih atas waktu dan evaluasi obyektif yang telah diberikan untuk peningkatan mutu lulusan Universitas Kristen Duta Wacana.',
                confirmButtonColor: '#0D542B',
            });
        },
        onError: (errors) => {
            const errorList = Object.values(errors).flat();
            const message = errorList.length ? errorList.join('<br>') : 'Terjadi kendala saat menyimpan evaluasi. Mohon periksa kembali kelengkapan isian.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Mengirim Respon',
                html: message,
                confirmButtonColor: '#0D542B',
            });
        },
    });
};
</script>

<template>
    <Head title="Form Evaluasi Kepuasan & Kinerja Lulusan - UKDW" />

    <!-- Kontainer Halaman Utama -->
    <div class="min-h-screen bg-slate-50 flex flex-col font-sans text-slate-900 antialiased selection:bg-emerald-100 selection:text-emerald-900">

        <!-- Header Resmi UKDW dengan Avatar Dropdown Alumni di Kanan (Seperti Navbar Alumni) -->
        <header class="static z-auto bg-[#0D542B] text-white shadow-xs w-full">
            <div class="w-full px-4 sm:px-6 lg:px-10 py-3.5 sm:py-4">
                <div class="flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3.5 min-w-0">
                        <div class="bg-white p-2 rounded-xl border border-emerald-100 shrink-0 shadow-2xs">
                            <img
                                src="/uploads/logo/logo-ukdw.png"
                                alt="Logo UKDW"
                                class="h-9 sm:h-10 w-auto object-contain"
                                onerror="this.style.display='none'"
                            />
                        </div>
                        <div class="min-w-0">
                            <span class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-emerald-200 block truncate">
                                Pusat Karir &amp; Alumni (PKA) UKDW
                            </span>
                            <h1 class="text-sm sm:text-lg font-extrabold tracking-tight text-white leading-tight mt-0.5 truncate">
                                Formulir Evaluasi Pengguna Lulusan (Atasan)
                            </h1>
                            <p class="text-[11px] text-emerald-100/90 mt-0.5 hidden sm:block">
                                Universitas Kristen Duta Wacana &bull; Yogyakarta
                            </p>
                        </div>
                    </div>

                    <!-- Pill Lingkaran Foto & Dropdown Informasi Alumni (Gaya Identik dengan Halaman Alumni) -->
                    <div ref="alumniMenuRef" class="relative shrink-0">
                        <button
                            type="button"
                            @click.stop="isAlumniMenuOpen = !isAlumniMenuOpen"
                            class="flex items-center gap-2 p-1 pr-2.5 rounded-full bg-white text-slate-800 border border-white/90 hover:bg-emerald-50 transition-all cursor-pointer shadow-xs"
                            title="Lihat Identitas Alumni"
                        >
                            <div class="w-9 h-9 rounded-full overflow-hidden bg-emerald-50 border border-emerald-200 flex items-center justify-center shrink-0">
                                <img
                                    v-if="alumniInfo.foto"
                                    :src="alumniInfo.foto"
                                    :alt="alumniInfo.nama"
                                    class="w-full h-full object-cover object-top"
                                />
                                <span v-else class="text-xs font-extrabold text-[#0D542B] tracking-tight">
                                    {{ alumniInitials }}
                                </span>
                            </div>
                            <svg
                                class="w-4 h-4 text-slate-600 transition-transform duration-200"
                                :class="{ 'rotate-180 text-[#0D542B]': isAlumniMenuOpen }"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>

                        <!-- Dropdown Detail Identitas Alumni -->
                        <div
                            v-if="isAlumniMenuOpen"
                            class="absolute right-0 mt-2 w-64 bg-white rounded-2xl shadow-lg border border-slate-200 py-3 z-50 text-slate-800"
                        >
                            <div class="px-4 pb-2.5 border-b border-slate-100">
                                <p class="text-sm font-bold text-slate-900 truncate">{{ alumniInfo.nama }}</p>
                                <p class="text-xs font-mono text-slate-500 mt-0.5">NIM: {{ alumniInfo.nim }}</p>
                            </div>
                            <div class="px-4 pt-2.5 space-y-1 text-xs">
                                <div class="flex justify-between gap-2">
                                    <span class="text-slate-400">Program Studi</span>
                                    <span class="font-semibold text-slate-800 text-right">{{ alumniInfo.prodi }}</span>
                                </div>
                                <div v-if="alumniInfo.fakultas && alumniInfo.fakultas !== '-'" class="flex justify-between gap-2">
                                    <span class="text-slate-400">Fakultas</span>
                                    <span class="font-medium text-slate-700 text-right">{{ alumniInfo.fakultas }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- Konten Utama Formulir -->
        <main class="flex-1 w-full px-4 sm:px-6 lg:px-10 py-6 sm:py-8 space-y-6">

            <!-- BANNER SAPAAN FORMAL & RINGKASAN PROFIL ALUMNI (TERPADU, TANPA BANYAK CARD) -->
            <div class="w-full bg-white rounded-xl border border-slate-200 shadow-2xs p-5 sm:p-6 space-y-4">
                <!-- Sapaan Ramah & Formal kepada Atasan + Identitas Ringkas Alumni -->
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-slate-100">
                    <div class="space-y-1">
                        <p class="text-sm sm:text-base font-bold text-slate-900">
                            Yth. <span class="text-[#0D542B]">{{ greetingSupervisorName }}</span>,
                        </p>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed max-w-4xl">
                            Terima kasih atas kesediaan Anda meluangkan waktu untuk memberikan evaluasi terhadap lulusan kami,
                            <strong class="text-slate-900 font-semibold">{{ alumniInfo.nama }}</strong>
                            (Program Studi <strong class="text-slate-800 font-semibold">{{ alumniInfo.prodi }}</strong><span v-if="alumniInfo.fakultas && alumniInfo.fakultas !== '-'">, Fakultas {{ alumniInfo.fakultas }}</span> &bull; NIM <span class="font-mono font-semibold text-slate-800">{{ alumniInfo.nim }}</span>).
                        </p>
                    </div>
                </div>

                <!-- Ringkasan Terpadu (Maksimal 3 Kolom Bersih: Peran Kerja, Instansi, & Studi Lanjut jika ada) -->
                <div
                    v-if="careerSummary || companySummary || studySummary"
                    class="grid grid-cols-1 gap-4"
                    :class="[
                        careerSummary && companySummary && studySummary ? 'md:grid-cols-3' :
                        (careerSummary && companySummary) || (careerSummary && studySummary) || (companySummary && studySummary) ? 'md:grid-cols-2' :
                        'md:grid-cols-1'
                    ]"
                >
                    <!-- 1. Ringkasan Jabatan & Divisi -->
                    <div v-if="careerSummary" class="bg-slate-50/70 rounded-lg px-4 py-3 border border-slate-200/80">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">
                            Jabatan &amp; Divisi Alumni
                        </span>
                        <p class="text-xs sm:text-sm font-bold text-slate-900 mt-0.5">
                            {{ careerSummary.primaryLine }}
                        </p>
                        <p v-if="careerSummary.secondaryLine" class="text-[11px] text-slate-500 mt-0.5">
                            {{ careerSummary.secondaryLine }}
                        </p>
                    </div>

                    <!-- 2. Ringkasan Instansi & Domisili Head Office -->
                    <div v-if="companySummary" class="bg-slate-50/70 rounded-lg px-4 py-3 border border-slate-200/80">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">
                            Instansi &amp; Domisili Head Office
                        </span>
                        <p class="text-xs sm:text-sm font-bold text-slate-900 mt-0.5">
                            {{ companySummary.nama }}
                        </p>
                        <p v-if="companySummary.metaLine" class="text-[11px] text-slate-600 font-medium mt-0.5">
                            {{ companySummary.metaLine }}
                        </p>
                        <p v-if="companySummary.addressLine" class="text-[11px] text-slate-500 mt-0.5">
                            Head office: {{ companySummary.addressLine }}
                        </p>
                        <p v-if="companySummary.domicileLine" class="text-[11px] text-slate-500 mt-0.5">
                            Domisili: {{ companySummary.domicileLine }}
                        </p>
                    </div>

                    <!-- 3. Ringkasan Studi Lanjut (Hanya muncul apabila alumni mengisi studi lanjut) -->
                    <div v-if="studySummary" class="bg-slate-50/70 rounded-lg px-4 py-3 border border-slate-200/80">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">
                            Pendidikan / Studi Lanjut Saat Ini
                        </span>
                        <p class="text-xs sm:text-sm font-bold text-slate-900 mt-0.5">
                            {{ studySummary.primaryLine }}
                        </p>
                        <p v-if="studySummary.secondaryLine" class="text-[11px] text-slate-500 mt-0.5">
                            {{ studySummary.secondaryLine }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- TAMPILAN JIKA FORMULIR SUDAH SELESAI / SUBMITTED -->
            <div v-if="submitSuccess || isSubmitted" class="w-full bg-white rounded-xl border border-slate-200 p-8 sm:p-12 text-center space-y-4 shadow-2xs">
                <div class="w-12 h-12 bg-emerald-50 text-[#0D542B] rounded-full flex items-center justify-center mx-auto text-xl font-bold border border-emerald-200">
                    &check;
                </div>
                <h3 class="text-xl sm:text-2xl font-bold text-slate-900">Evaluasi Berhasil Diterima</h3>
                <p class="text-slate-600 text-xs sm:text-sm max-w-2xl mx-auto leading-relaxed">
                    Terima kasih yang sebesar-besarnya kepada <strong>{{ greetingSupervisorName }}</strong> di <strong>{{ form.nama_perusahaan }}</strong> atas waktu, evaluasi obyektif, dan masukan konstruktif yang telah diberikan terhadap alumni kami, <strong>{{ alumniInfo.nama }}</strong>. Data respon Anda telah tersimpan secara resmi di sistem Tracer Study UKDW.
                </p>
                <div class="pt-2">
                    <a href="https://www.ukdw.ac.id" target="_blank" class="inline-flex items-center px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs rounded-lg transition-colors border border-slate-300">
                        Kunjungi Situs Resmi UKDW &rarr;
                    </a>
                </div>
            </div>

            <!-- FORMULIR INPUT DENGAN 2 LANGKAH PUBLIK -->
            <form v-else @submit.prevent="submitForm" class="space-y-6">

                <!-- STEPPER NAVIGASI 3 LANGKAH -->
                <!-- Responsif mobile: tidak memaksa min-w-[500px] pada layar kecil agar pas di ponsel tanpa horizontal overflow -->
                <div class="w-full bg-white rounded-xl border border-slate-200 overflow-hidden shadow-2xs">
                    <div class="overflow-x-auto py-3 sm:py-4 px-2 sm:px-8 border-b border-slate-200 bg-slate-50/50">
                        <div class="flex items-center justify-between w-full min-w-full sm:min-w-[500px] px-1 sm:px-6 md:px-12">
                            <template v-for="(tab, index) in steps" :key="tab.id">
                                <!-- Lingkaran & Label Langkah -->
                                <div
                                    class="flex flex-col items-center justify-center cursor-pointer group px-1 sm:px-2 py-1 transition-all"
                                    @click="goToStep(tab.id)"
                                    :title="'Langkah ' + tab.step + ': ' + tab.name"
                                >
                                    <div
                                        class="flex items-center justify-center w-8 h-8 sm:w-10 sm:h-10 rounded-full font-bold text-xs sm:text-sm transition-all duration-200 z-10 shadow-xs relative shrink-0"
                                        :class="[
                                            activeStep === tab.id
                                                ? 'bg-[#0D542B] text-white ring-4 ring-[#0D542B]/20 shadow-md scale-105' :
                                            (isStepCompleted(tab.id)
                                                ? 'bg-[#0D542B] text-white shadow-xs group-hover:bg-[#08381c]' :
                                                'bg-white text-slate-500 border border-slate-300 group-hover:bg-slate-100 group-hover:text-slate-700')
                                        ]"
                                    >
                                        <svg
                                            v-if="isStepCompleted(tab.id) && activeStep !== tab.id"
                                            class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-white"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                                        </svg>
                                        <span v-else>{{ tab.step }}</span>
                                    </div>
                                    <span
                                        class="text-[10px] sm:text-xs mt-1.5 text-center leading-tight transition-colors line-clamp-1 sm:line-clamp-none max-w-[85px] sm:max-w-none"
                                        :class="activeStep === tab.id ? 'text-[#0D542B] font-extrabold' : (isStepCompleted(tab.id) ? 'text-slate-800 font-semibold' : 'text-slate-400 font-medium')"
                                    >
                                        {{ tab.name }}
                                    </span>
                                    <span
                                        v-if="isStepCompleted(tab.id)"
                                        class="text-[9px] sm:text-[10px] text-emerald-800 font-bold mt-0.5 hidden xs:inline-block"
                                    >
                                        Sudah Lengkap
                                    </span>
                                    <span
                                        v-else
                                        class="text-[9px] sm:text-[10px] text-slate-400 font-normal mt-0.5 hidden xs:inline-block"
                                    >
                                        {{ tab.subtitle }}
                                    </span>
                                </div>

                                <!-- Garis Penghubung -->
                                <div
                                    v-if="index < steps.length - 1"
                                    class="flex-1 h-1 sm:h-1.5 rounded-full transition-colors duration-300 mx-1.5 sm:mx-6 min-w-[12px] sm:min-w-[30px]"
                                    :class="isStepCompleted(tab.id) ? 'bg-[#0D542B]' : 'bg-slate-200'"
                                ></div>
                            </template>
                        </div>
                    </div>

                    <!-- ========================================================= -->
                    <!-- METADATA MASTER: RINGKASAN READ-ONLY, TIDAK MENJADI LANGKAH PUBLIK -->
                    <!-- ========================================================= -->
                    <div v-if="activeStep === 'instansi'" class="p-5 sm:p-7 space-y-5">
                        <div class="border-b border-slate-200 pb-3">
                            <h3 class="text-sm sm:text-base font-bold text-slate-900">
                                Langkah 1: Informasi Perusahaan &amp; Atasan Langsung
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Data di bawah ini berasal dari master head office dan hanya dapat diperbarui oleh admin. Atasan cukup memastikan identitas penilai dan mengisi penilaian.
                            </p>
                        </div>

                        <div class="rounded-lg border border-emerald-200 bg-emerald-50/60 px-3.5 py-3 text-xs text-emerald-900">
                            Kode pos dan domisili pada bagian ini adalah lokasi kantor pusat. Data tersebut tidak mengubah domisili pribadi alumni.
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5">
                            <!-- Nama Perusahaan -->
                            <div class="sm:col-span-2 lg:col-span-1">
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                                    Nama Perusahaan / Lembaga / Institusi <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="form.nama_perusahaan"
                                    required
                                    :readonly="isHeadOfficeFieldLocked('nama_perusahaan')"
                                    :class="isHeadOfficeFieldLocked('nama_perusahaan') ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white'"
                                    class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs sm:text-sm font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white outline-none"
                                    placeholder="Nama resmi instansi tempat alumni bekerja"
                                />
                            </div>

                            <!-- Jenis Instansi mengikuti klasifikasi F11 profil alumni. -->
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                                    Jenis Perusahaan / Instansi (F11) <span class="text-rose-500">*</span>
                                </label>
                                <select
                                    v-model="form.jenis_perusahaan"
                                    required
                                    :disabled="isHeadOfficeFieldLocked('jenis_perusahaan')"
                                    :class="isHeadOfficeFieldLocked('jenis_perusahaan') ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white'"
                                    class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs sm:text-sm font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white outline-none"
                                >
                                    <option value="">Pilih jenis perusahaan / instansi</option>
                                    <option v-for="option in jenisPerusahaanOptions" :key="option" :value="option">
                                        {{ option }}
                                    </option>
                                </select>
                            </div>

                            <!-- Nama Atasan Langsung -->
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                                    Nama Atasan Langsung <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="form.nama_atasan"
                                    required
                                    class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs sm:text-sm font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white outline-none"
                                    placeholder="Nama lengkap atasan langsung alumni"
                                />
                            </div>

                            <!-- No Telp / Fax -->
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">No. Telp / Fax Perusahaan</label>
                                <input
                                    type="text"
                                    v-model="form.no_telp_fax"
                                    :readonly="isHeadOfficeFieldLocked('no_telp_fax')"
                                    :class="isHeadOfficeFieldLocked('no_telp_fax') ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white'"
                                    class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs sm:text-sm font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white outline-none"
                                    placeholder="Contoh: 0274-563929"
                                />
                            </div>

                            <!-- Alamat Lengkap -->
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                                    Alamat Lengkap Perusahaan <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="form.alamat_lengkap"
                                    required
                                    :readonly="isHeadOfficeFieldLocked('alamat_lengkap')"
                                    :class="isHeadOfficeFieldLocked('alamat_lengkap') ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white'"
                                    class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs sm:text-sm font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white outline-none"
                                    placeholder="Jalan, Gedung, Kota/Kabupaten, Kode Pos..."
                                />
                            </div>

                            <!-- Kode pos merupakan metadata kantor pusat, bukan domisili pribadi alumni. -->
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                                    Kode Pos Kantor / Perusahaan <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="form.kode_pos"
                                    required
                                    maxlength="15"
                                    :readonly="isHeadOfficeFieldLocked('kode_pos')"
                                    :class="isHeadOfficeFieldLocked('kode_pos') ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white'"
                                    class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs sm:text-sm font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white outline-none"
                                    placeholder="Contoh: 12950"
                                />
                            </div>

                            <!-- Homepage -->
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">Website / Homepage Perusahaan</label>
                                <input
                                    type="text"
                                    v-model="form.homepage"
                                    :readonly="isHeadOfficeFieldLocked('homepage')"
                                    :class="isHeadOfficeFieldLocked('homepage') ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white'"
                                    class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs sm:text-sm font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white outline-none"
                                    placeholder="Contoh: https://perusahaan.com"
                                />
                            </div>

                            <!-- Detail tambahan untuk klasifikasi F11. -->
                            <div v-if="form.jenis_perusahaan === 'Lainnya'" class="sm:col-span-2 lg:col-span-3">
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                                    Sebutkan Jenis Perusahaan / Instansi Lainnya <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    v-model="form.jenis_perusahaan_lainnya"
                                    :required="form.jenis_perusahaan === 'Lainnya'"
                                    maxlength="150"
                                    :readonly="isHeadOfficeFieldLocked('jenis_perusahaan_lainnya')"
                                    :class="isHeadOfficeFieldLocked('jenis_perusahaan_lainnya') ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white'"
                                    class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs sm:text-sm font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white outline-none"
                                    placeholder="Contoh: Startup teknologi, lembaga riset"
                                />
                            </div>
                        </div>

                        <!-- Butir evaluasi yang dipindahkan admin ke langkah 1 tetap dirender dari master DB. -->
                        <div v-if="evaluationQuestionsForStep('instansi').length" class="space-y-4 pt-2 border-t border-slate-200">
                            <div v-for="question in evaluationQuestionsForStep('instansi')" :key="question.id" class="space-y-2">
                                <label class="block text-xs font-bold text-slate-800">{{ question.aspek }} <span class="text-rose-500">*</span></label>
                                <p v-if="question.deskripsi" class="text-xs text-slate-500">{{ question.deskripsi }}</p>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    <button v-for="option in optionsForEvaluationQuestion(question)" :key="option" type="button" @click="toggleJawaban(question.kode, option)" @dblclick.stop="clearJawaban(question.kode)" class="p-3 border rounded-lg text-xs font-semibold text-left transition-colors" :class="form.jawaban[question.kode] === option ? 'border-[#0D542B] bg-emerald-50 text-[#0D542B]' : 'border-slate-200 text-slate-700 hover:bg-slate-50'">{{ option }}</button>
                                </div>
                            </div>
                        </div>

                        <!-- Tombol Navigasi Langkah 1 -->
                        <div class="pt-4 border-t border-slate-200 flex items-center justify-end">
                            <button
                                type="button"
                                @click="nextStep"
                                class="px-5 py-2.5 bg-[#0D542B] hover:bg-[#08381c] text-white text-xs sm:text-sm font-bold rounded-lg transition-colors cursor-pointer inline-flex items-center gap-2 shadow-2xs"
                            >
                                <span>Lanjut ke Karakteristik Instansi</span>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- ========================================================= -->
                    <!-- LANGKAH 2: KARAKTERISTIK INSTANSI & LULUSAN               -->
                    <!-- ========================================================= -->
                    <div v-else-if="activeStep === 'karakteristik'" class="p-5 sm:p-7 space-y-6">
                        <div class="border-b border-slate-200 pb-3">
                            <h3 class="text-sm sm:text-base font-bold text-slate-900">
                                Langkah 1: Karakteristik Perusahaan &amp; Sebaran Alumni UKDW
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Gambaran umum skala organisasi dan jumlah alumni UKDW yang berkarier di perusahaan ini (klik ulang atau klik 2x untuk membatalkan pilihan).
                            </p>
                        </div>

                        <!-- Data karakteristik yang diisi langsung oleh atasan disimpan sebagai snapshot evaluasi. -->
                        <!-- Jumlah Pegawai Keseluruhan -->
                        <div v-if="isCompanyQuestionActive('jumlah_pegawai')" class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="block text-xs font-bold text-slate-800">
                                    {{ companyQuestion('jumlah_pegawai')?.aspek || 'Jumlah Pegawai Keseluruhan di Perusahaan ini' }} <span class="text-rose-500">*</span>
                                </label>
                                <span
                                    v-if="isJumlahPegawaiLocked"
                                    class="inline-flex items-center rounded-md border border-slate-200 bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600"
                                >
                                    Sudah terisi dari Master Perusahaan (Read-only)
                                </span>
                            </div>
                            <div
                                v-if="isJumlahPegawaiLocked"
                                class="w-full rounded-lg border border-slate-200 bg-slate-100 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-slate-600 cursor-not-allowed"
                            >
                                {{ form.jumlah_pegawai }}
                            </div>
                            <div v-else class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5">
                                <div
                                    v-for="opt in optionsForCompanyQuestion(companyQuestion('jumlah_pegawai'))"
                                    :key="opt"
                                    @click="toggleFieldOption('jumlah_pegawai', opt)"
                                    @dblclick.stop="form.jumlah_pegawai = ''"
                                    class="flex items-center gap-2.5 p-3 border rounded-lg cursor-pointer text-xs font-semibold transition-colors select-none"
                                    :class="form.jumlah_pegawai === opt ? 'border-[#0D542B] bg-emerald-50 text-[#0D542B] ring-1 ring-[#0D542B] font-bold' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                >
                                    <input
                                        type="radio"
                                        :checked="form.jumlah_pegawai === opt"
                                        :value="opt"
                                        readonly
                                        class="accent-[#0D542B] w-4 h-4 cursor-pointer shrink-0 pointer-events-none"
                                    />
                                    <span class="truncate">{{ opt }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- 4. Jumlah Alumni UKDW yang Bekerja -->
                        <div v-if="isCompanyQuestionActive('jumlah_alumni_ukdw')" class="space-y-2">
                            <label class="block text-xs font-bold text-slate-800">
                                {{ companyQuestion('jumlah_alumni_ukdw')?.aspek || 'Jumlah Alumni UKDW yang Bekerja di Perusahaan ini' }} <span class="text-rose-500">*</span>
                            </label>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                <div
                                    v-for="opt in optionsForCompanyQuestion(companyQuestion('jumlah_alumni_ukdw'))"
                                    :key="opt"
                                    @click="toggleFieldOption('jumlah_alumni_ukdw', opt)"
                                    @dblclick.stop="form.jumlah_alumni_ukdw = ''"
                                    class="flex items-center gap-2.5 p-3 border rounded-lg cursor-pointer text-xs font-semibold transition-colors select-none"
                                    :class="form.jumlah_alumni_ukdw === opt ? 'border-[#0D542B] bg-emerald-50 text-[#0D542B] ring-1 ring-[#0D542B] font-bold' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                >
                                    <input
                                        type="radio"
                                        :checked="form.jumlah_alumni_ukdw === opt"
                                        :value="opt"
                                        readonly
                                        class="accent-[#0D542B] w-4 h-4 cursor-pointer shrink-0 pointer-events-none"
                                    />
                                    <span>{{ opt }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- 5. Standar Gaji Pertama -->
                        <!-- Responsif mobile: grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 agar nominal tidak terpotong -->
                        <div v-if="isCompanyQuestionActive('standar_gaji_pertama')" class="space-y-2">
                            <label class="block text-xs font-bold text-slate-800">
                                {{ companyQuestion('standar_gaji_pertama')?.aspek || 'Standar Gaji Pertama (per bulan) yang Diberikan ke Alumni UKDW' }} <span class="text-rose-500">*</span>
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-2.5">
                                <div
                                    v-for="opt in optionsForCompanyQuestion(companyQuestion('standar_gaji_pertama'))"
                                    :key="opt"
                                    @click="toggleFieldOption('standar_gaji_pertama', opt)"
                                    @dblclick.stop="form.standar_gaji_pertama = ''"
                                    class="flex items-center gap-2.5 p-2.5 sm:p-3 border rounded-lg cursor-pointer text-xs font-semibold transition-colors select-none"
                                    :class="form.standar_gaji_pertama === opt ? 'border-[#0D542B] bg-emerald-50 text-[#0D542B] ring-1 ring-[#0D542B] font-bold' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                >
                                    <input
                                        type="radio"
                                        :checked="form.standar_gaji_pertama === opt"
                                        :value="opt"
                                        readonly
                                        class="accent-[#0D542B] w-4 h-4 cursor-pointer shrink-0 pointer-events-none"
                                    />
                                    <span class="break-words leading-tight">{{ opt }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Butir evaluasi yang dipindahkan admin ke langkah 2 tetap dirender dari master DB. -->
                        <div v-if="evaluationQuestionsForStep('karakteristik').length" class="space-y-4 pt-2 border-t border-slate-200">
                            <div v-for="question in evaluationQuestionsForStep('karakteristik')" :key="question.id" class="space-y-2">
                                <label class="block text-xs font-bold text-slate-800">{{ question.aspek }} <span class="text-rose-500">*</span></label>
                                <p v-if="question.deskripsi" class="text-xs text-slate-500">{{ question.deskripsi }}</p>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    <button v-for="option in optionsForEvaluationQuestion(question)" :key="option" type="button" @click="toggleJawaban(question.kode, option)" @dblclick.stop="clearJawaban(question.kode)" class="p-3 border rounded-lg text-xs font-semibold text-left transition-colors" :class="form.jawaban[question.kode] === option ? 'border-[#0D542B] bg-emerald-50 text-[#0D542B]' : 'border-slate-200 text-slate-700 hover:bg-slate-50'">{{ option }}</button>
                                </div>
                            </div>
                        </div>

                        <!-- Tombol Navigasi Langkah 1 -->
                        <div class="pt-4 border-t border-slate-200 flex items-center justify-end">
                            <button
                                type="button"
                                @click="nextStep"
                                class="px-5 py-2.5 bg-[#0D542B] hover:bg-[#08381c] text-white text-xs sm:text-sm font-bold rounded-lg transition-colors cursor-pointer inline-flex items-center gap-2 shadow-2xs"
                            >
                                <span>Lanjut ke Penilaian Kinerja</span>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- ========================================================= -->
                    <!-- LANGKAH 2: PENILAIAN KINERJA LULUSAN                      -->
                    <!-- ========================================================= -->
                    <div v-else-if="activeStep === 'penilaian'" class="p-5 sm:p-7 space-y-6">
                        <div class="border-b border-slate-200 pb-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <h3 class="text-sm sm:text-base font-bold text-slate-900">
                                    Langkah 2: Penilaian Kesiapan &amp; Kinerja Lulusan
                                </h3>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    Penilaian obyektif terhadap performa kerja alumni atas nama <strong class="text-slate-900">{{ alumniInfo.nama }}</strong> (klik ulang atau klik 2x pada pilihan yang aktif untuk membatalkan jawaban).
                                </p>
                            </div>
                            <span class="text-xs text-emerald-800 bg-emerald-50 px-2.5 py-1 rounded border border-emerald-200 font-semibold self-start sm:self-auto">
                                13 Butir Penilaian
                            </span>
                        </div>

                        <!-- 1. Kesiapan Kerja (Urutan paling kiri Tidak siap, paling kanan Sangat siap) -->
                        <!-- Responsif mobile: grid-cols-1 sm:grid-cols-2 md:grid-cols-4 -->
                        <div v-if="kesiapanPertanyaan" class="p-3.5 sm:p-5 rounded-lg bg-slate-50 border border-slate-200 space-y-3">
                            <label class="block text-xs font-bold text-slate-900 leading-snug">
                                1. Tingkat kesiapan alumni UKDW dalam bekerja di Perusahaan ini <span class="text-rose-500">*</span>
                                <span class="block text-[11px] font-normal text-slate-500 mt-0.5">
                                    {{ kesiapanPertanyaan.deskripsi || 'Tingkat kesiapan alumni UKDW dalam bekerja dan beradaptasi di Perusahaan / Institusi ini.' }}
                                </span>
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-2.5">
                                <div
                                    v-for="opt in kesiapanOptions"
                                    :key="opt"
                                    @click="toggleJawaban(kesiapanPertanyaan.kode, opt)"
                                    @dblclick.stop="clearJawaban(kesiapanPertanyaan.kode)"
                                    class="flex items-center gap-2.5 p-3 sm:p-3.5 border rounded-lg cursor-pointer text-xs font-semibold transition-colors select-none bg-white"
                                    :class="form.jawaban[kesiapanPertanyaan.kode] === opt ? 'border-[#0D542B] bg-emerald-50 text-[#0D542B] ring-1 ring-[#0D542B] font-bold' : 'border-slate-200 text-slate-700 hover:bg-slate-100'"
                                >
                                    <input
                                        type="radio"
                                        :name="`jawaban_${kesiapanPertanyaan.kode}`"
                                        :checked="form.jawaban[kesiapanPertanyaan.kode] === opt"
                                        :value="opt"
                                        readonly
                                        class="accent-[#0D542B] w-4 h-4 cursor-pointer shrink-0 pointer-events-none"
                                    />
                                    <span>{{ opt }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- 2. Matriks 12 Aspek Kinerja Likert (Urutan paling kiri Sangat Kurang, paling kanan Sangat Tinggi) -->
                        <div class="space-y-3">
                            <div>
                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">
                                    2. Aspek Kinerja Lulusan (Alumni) UKDW <span class="text-rose-500">*</span>
                                </h4>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    Pilih satu tingkat penilaian pada setiap aspek kompetensi di bawah ini (klik kembali atau klik 2x untuk membatalkan pilihan):
                                </p>
                            </div>

                            <!-- Tampilan Mobile (< 768px): Card Sentuh -->
                            <div class="block md:hidden space-y-3">
                                <div
                                    v-for="(pertanyaan, idx) in likertPertanyaanList"
                                    :key="`m_${pertanyaan.id}`"
                                    class="p-4 rounded-xl border transition-colors bg-white shadow-2xs space-y-3"
                                    :class="form.jawaban[pertanyaan.kode] ? 'border-emerald-300 bg-emerald-50/20' : 'border-slate-200'"
                                >
                                    <div class="flex items-start gap-2.5">
                                        <span class="w-6 h-6 rounded-md bg-[#0D542B] text-white text-xs font-bold flex items-center justify-center shrink-0 mt-0.5">
                                            {{ idx + 1 }}
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <h5 class="text-xs font-bold text-slate-900 leading-snug">
                                                {{ pertanyaan.aspek }}
                                            </h5>
                                            <p v-if="pertanyaan.deskripsi" class="text-[11px] text-slate-500 mt-1 leading-relaxed">
                                                {{ pertanyaan.deskripsi }}
                                            </p>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                                        <button
                                            v-for="skala in skalaNilaiOptions"
                                            :key="skala"
                                            type="button"
                                            @click="toggleJawaban(pertanyaan.kode, skala)"
                                            @dblclick.stop="clearJawaban(pertanyaan.kode)"
                                            class="w-full py-2 px-3 text-xs font-semibold rounded-lg border transition-colors flex items-center justify-between cursor-pointer"
                                            :class="form.jawaban[pertanyaan.kode] === skala
                                                ? 'bg-[#0D542B] text-white border-[#0D542B] font-bold'
                                                : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'"
                                        >
                                            <span>{{ skala }}</span>
                                            <span v-if="form.jawaban[pertanyaan.kode] === skala" class="text-white text-xs font-bold">&check;</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Tampilan Tablet & Desktop (>= 768px): Tabel Matriks Rapi -->
                            <div class="hidden md:block overflow-x-auto border border-slate-200 rounded-lg shadow-2xs bg-white">
                                <table class="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr class="bg-[#0D542B] text-white font-bold text-center text-xs">
                                            <th class="p-3 w-12 border-r border-emerald-800 text-center text-white">No</th>
                                            <th class="p-3 border-r border-emerald-800 text-left min-w-[260px] text-white">
                                                Aspek Kinerja &amp; Kemampuan
                                            </th>
                                            <th v-for="skala in skalaNilaiOptions" :key="skala" class="p-3 w-28 text-center border-r border-emerald-800 last:border-r-0 text-white">
                                                {{ skala }}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 bg-white">
                                        <tr
                                            v-for="(pertanyaan, idx) in likertPertanyaanList"
                                            :key="`d_${pertanyaan.id}`"
                                            class="hover:bg-slate-50 transition-colors"
                                            :class="idx % 2 === 1 ? 'bg-slate-50/40' : 'bg-white'"
                                        >
                                            <td class="p-3 text-center font-bold text-slate-400 border-r border-slate-100">
                                                {{ idx + 1 }}
                                            </td>
                                            <td class="p-3 border-r border-slate-100">
                                                <div class="font-bold text-slate-900 text-xs leading-snug">{{ pertanyaan.aspek }}</div>
                                                <div v-if="pertanyaan.deskripsi" class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">{{ pertanyaan.deskripsi }}</div>
                                            </td>
                                            <td
                                                v-for="skala in skalaNilaiOptions"
                                                :key="skala"
                                                class="p-3 text-center border-r border-slate-100 last:border-r-0 cursor-pointer select-none transition-colors"
                                                :class="form.jawaban[pertanyaan.kode] === skala ? 'bg-emerald-50 text-[#0D542B] font-bold' : 'hover:bg-slate-100/60'"
                                                @click="toggleJawaban(pertanyaan.kode, skala)"
                                                @dblclick.stop="clearJawaban(pertanyaan.kode)"
                                            >
                                                <div class="flex items-center justify-center">
                                                    <input
                                                        type="radio"
                                                        :name="`d_jawaban_${pertanyaan.kode}`"
                                                        :checked="form.jawaban[pertanyaan.kode] === skala"
                                                        :value="skala"
                                                        readonly
                                                        class="w-4 h-4 accent-[#0D542B] cursor-pointer pointer-events-none"
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Catatan Tambahan / Saran Khusus -->
                        <div class="space-y-1.5 pt-2">
                            <label class="block text-xs font-bold text-slate-800">
                                Catatan Tambahan / Saran Khusus (Opsional):
                            </label>
                            <textarea
                                v-model="form.catatan_lainnya"
                                rows="3"
                                class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5 text-xs sm:text-sm font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white leading-relaxed outline-none"
                                placeholder="Saran, kritik, atau catatan khusus mengenai kinerja dan pengembangan kompetensi lulusan UKDW..."
                            ></textarea>
                        </div>

                        <!-- Tombol Submit Akhir & Kembali -->
                        <div class="pt-5 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-4">
                            <button
                                type="button"
                                @click="prevStep"
                                class="w-full sm:w-auto px-4 py-2.5 border border-slate-300 hover:bg-slate-100 text-slate-700 text-xs sm:text-sm font-semibold rounded-lg transition-colors cursor-pointer inline-flex items-center justify-center gap-2"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                                <span>Kembali ke Karakteristik</span>
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="w-full sm:w-auto px-7 py-3 bg-[#0D542B] hover:bg-[#08381c] text-white font-bold text-xs sm:text-sm rounded-lg transition-colors shadow-xs disabled:opacity-50 cursor-pointer inline-flex items-center justify-center gap-2"
                            >
                                <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>{{ form.processing ? 'Menyimpan Jawaban...' : 'Kirim Respon Evaluasi Kinerja' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </main>

        <!-- Footer Resmi -->
        <footer class="bg-white border-t border-slate-200 mt-10 py-5 text-xs text-slate-500 w-full">
            <div class="w-full px-4 sm:px-6 lg:px-10 flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left">
                <div>
                    <span class="font-bold text-slate-800 block text-xs">Pusat Karir &amp; Alumni Universitas Kristen Duta Wacana</span>
                    <span class="text-[11px] text-slate-400">Jl. Dr. Wahidin Sudirohusodo No. 5-19, Yogyakarta 55224 | Telp: 0274-563929</span>
                </div>
                <div class="text-[11px] text-slate-400">
                    &copy; {{ new Date().getFullYear() }} Sistem Tracer Study UKDW
                </div>
            </div>
        </footer>
    </div>
</template>
