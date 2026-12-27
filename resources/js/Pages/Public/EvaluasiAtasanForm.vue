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

// Butir Langkah 1 (field perusahaan + butir evaluasi tambahan dari admin) disatukan agar grid 2 kolom menyesuaikan otomatis.
const defaultCompanyLabels = {
    jumlah_pegawai: 'Jumlah Pegawai Keseluruhan di Perusahaan ini',
    jumlah_alumni_ukdw: 'Jumlah Alumni UKDW yang Bekerja di Perusahaan ini',
    standar_gaji_pertama: 'Standar Gaji Pertama (per bulan) yang Diberikan ke Alumni UKDW',
};

const karakteristikItems = computed(() => {
    const fieldItems = evaluatorCharacteristicCodes
        .filter((code) => isCompanyQuestionActive(code))
        .map((code) => {
            const question = companyQuestion(code);
            return {
                key: `field_${code}`,
                kind: 'field',
                kode: code,
                label: question?.aspek || defaultCompanyLabels[code],
                deskripsi: '',
                options: question ? optionsForCompanyQuestion(question) : [],
                locked: code === 'jumlah_pegawai' && isJumlahPegawaiLocked.value,
            };
        });

    const jawabanItems = evaluationQuestionsForStep('karakteristik').map((question) => ({
        key: `jawaban_${question.id}`,
        kind: 'jawaban',
        kode: question.kode,
        label: question.aspek,
        deskripsi: question.deskripsi || '',
        options: optionsForEvaluationQuestion(question),
        locked: false,
    }));

    return [...fieldItems, ...jawabanItems];
});

// Butir terakhir pada jumlah ganjil dilebarkan penuh agar tidak ada ruang kosong di grid 2 kolom.
const isLastOddItem = (index) => {
    const total = karakteristikItems.value.length;
    return index === total - 1 && total % 2 === 1;
};

const selectedValueFor = (item) => (item.kind === 'field' ? form[item.kode] : form.jawaban[item.kode]);

const selectItemOption = (item, option) => {
    if (item.kind === 'field') {
        toggleFieldOption(item.kode, option);
    } else {
        toggleJawaban(item.kode, option);
    }
};

const clearItemOption = (item) => {
    if (item.kind === 'field') {
        form[item.kode] = '';
    } else {
        clearJawaban(item.kode);
    }
};

// Huruf urutan pilihan (A, B, C, ...) seperti format kuesioner kertas.
const optionLetter = (index) => String.fromCharCode(65 + index);

// Tombol gulir mengambang: saat menggulir ke bawah menampilkan panah ke atas (kembali ke atas), saat menggulir ke atas menampilkan panah ke bawah.
const scrollButtonDirection = ref('down');
const isScrollButtonVisible = ref(false);
let lastScrollY = 0;

const handleScrollButton = () => {
    const currentY = window.scrollY;
    const maxY = document.documentElement.scrollHeight - window.innerHeight;
    isScrollButtonVisible.value = maxY > 200;

    if (currentY <= 80) {
        scrollButtonDirection.value = 'down';
    } else if (currentY >= maxY - 80) {
        scrollButtonDirection.value = 'up';
    } else if (Math.abs(currentY - lastScrollY) > 4) {
        scrollButtonDirection.value = currentY > lastScrollY ? 'up' : 'down';
    }
    lastScrollY = currentY;
};

const scrollPage = () => {
    const target = scrollButtonDirection.value === 'up' ? 0 : document.documentElement.scrollHeight;
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: target, behavior: prefersReducedMotion ? 'auto' : 'smooth' });
};

onMounted(() => {
    lastScrollY = window.scrollY;
    handleScrollButton();
    window.addEventListener('scroll', handleScrollButton, { passive: true });
    window.addEventListener('resize', handleScrollButton);
});

onUnmounted(() => {
    window.removeEventListener('scroll', handleScrollButton);
    window.removeEventListener('resize', handleScrollButton);
});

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
    <div class="min-h-screen bg-slate-50 flex flex-col font-sans text-slate-900 antialiased selection:bg-[#D5E6DA] selection:text-[#08381c]">

        <!-- Header Resmi UKDW dengan Avatar Dropdown Alumni di Kanan (Seperti Navbar Alumni) -->
        <header class="static z-auto bg-[#0D542B] text-white shadow-xs w-full">
            <div class="w-full px-4 sm:px-6 lg:px-10 py-3.5 sm:py-4">
                <div class="flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3.5 min-w-0">
                        <div class="bg-white p-2 rounded-xl border border-[#D5E6DA] shrink-0 shadow-2xs">
                            <img
                                src="/uploads/logo/logo-ukdw.png"
                                alt="Logo UKDW"
                                class="h-9 sm:h-10 w-auto object-contain"
                                onerror="this.style.display='none'"
                            />
                        </div>
                        <div class="min-w-0">
                            <span class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-[#FFC72C] block truncate">
                                Pusat Karir &amp; Alumni (PKA) UKDW
                            </span>
                            <h1 class="text-sm sm:text-lg font-extrabold tracking-tight text-white leading-tight mt-0.5 truncate">
                                Formulir Evaluasi Pengguna Lulusan (Atasan)
                            </h1>
                            <p class="text-[11px] text-white/85 mt-0.5 hidden sm:block">
                                Universitas Kristen Duta Wacana &bull; Yogyakarta
                            </p>
                        </div>
                    </div>

                    <!-- Pill Lingkaran Foto & Dropdown Informasi Alumni (Gaya Identik dengan Halaman Alumni) -->
                    <div ref="alumniMenuRef" class="relative shrink-0">
                        <button
                            type="button"
                            @click.stop="isAlumniMenuOpen = !isAlumniMenuOpen"
                            class="flex items-center gap-2 p-1 pr-2.5 rounded-full bg-white text-slate-800 border border-white/90 hover:bg-[#EAF2EC] transition-all cursor-pointer shadow-xs"
                            title="Lihat Identitas Alumni"
                        >
                            <div class="w-9 h-9 rounded-full overflow-hidden bg-[#EAF2EC] border border-[#B7D2BF] flex items-center justify-center shrink-0">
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
                            class="absolute right-0 mt-2 w-64 bg-white rounded-xl shadow-lg border border-slate-200 py-3 z-50 text-slate-800"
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

            <!-- SAPAAN & PROFIL ALUMNI: foto besar + identitas dalam satu panel (common region), kartu ringkasan berbentuk seragam (similarity). -->
            <section class="w-full bg-white rounded-xl border border-slate-200 shadow-2xs p-5 sm:p-8 space-y-6">
                <div>
                    <p class="text-lg sm:text-2xl font-extrabold text-slate-900">
                        Yth. <span class="text-[#0D542B]">{{ greetingSupervisorName }}</span>,
                    </p>
                    <p class="text-base sm:text-lg text-slate-700 leading-relaxed mt-2 max-w-4xl">
                        Terima kasih atas kesediaan Anda meluangkan waktu untuk memberikan evaluasi terhadap lulusan kami berikut ini.
                    </p>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center gap-4 sm:gap-5 rounded-xl border border-[#B7D2BF] bg-[#EAF2EC] px-4 py-3.5 sm:px-5 sm:py-4">
                    <div class="w-20 h-24 sm:w-24 sm:h-[116px] shrink-0 rounded-xl overflow-hidden bg-[#D5E6DA] border-[3px] border-white shadow-sm flex items-center justify-center">
                        <img
                            v-if="alumniInfo.foto"
                            :src="alumniInfo.foto"
                            :alt="`Foto ${alumniInfo.nama}`"
                            class="w-full h-full object-cover object-top"
                        />
                        <span v-else class="text-2xl font-extrabold text-[#0D542B] tracking-tight">{{ alumniInitials }}</span>
                    </div>
                    <div class="flex-1 min-w-0 space-y-2.5">
                        <div>
                            <span class="block text-xs font-extrabold uppercase tracking-wider text-[#0D542B]">Alumni yang dievaluasi</span>
                            <h2 class="text-lg sm:text-[22px] font-extrabold text-slate-900 leading-tight mt-0.5 break-words">{{ alumniInfo.nama }}</h2>
                        </div>
                        <dl class="grid grid-cols-1 sm:grid-cols-3 gap-2 sm:gap-4">
                            <div>
                                <dt class="text-[13px] font-bold text-slate-600">NIM</dt>
                                <dd class="text-[15px] sm:text-base font-extrabold font-mono text-slate-900 mt-0.5">{{ alumniInfo.nim }}</dd>
                            </div>
                            <div>
                                <dt class="text-[13px] font-bold text-slate-600">Program Studi</dt>
                                <dd class="text-[15px] sm:text-base font-extrabold text-slate-900 mt-0.5">{{ alumniInfo.prodi }}</dd>
                            </div>
                            <div v-if="alumniInfo.fakultas && alumniInfo.fakultas !== '-'">
                                <dt class="text-[13px] font-bold text-slate-600">Fakultas</dt>
                                <dd class="text-[15px] sm:text-base font-extrabold text-slate-900 mt-0.5">{{ alumniInfo.fakultas }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <!-- Kartu ringkasan: maksimal 3 kolom sesuai data yang tersedia -->
                <div
                    v-if="careerSummary || companySummary || studySummary"
                    class="grid grid-cols-1 gap-4 sm:gap-5 items-stretch"
                    :class="[
                        careerSummary && companySummary && studySummary ? 'md:grid-cols-3' :
                        (careerSummary && companySummary) || (careerSummary && studySummary) || (companySummary && studySummary) ? 'md:grid-cols-2' :
                        'md:grid-cols-1'
                    ]"
                >
                    <div v-if="careerSummary" class="rounded-xl border border-slate-200 border-t-4 border-t-[#0D542B] bg-white px-5 py-4 sm:px-6 sm:py-5 space-y-1.5">
                        <span class="block text-sm font-extrabold uppercase tracking-wider text-[#0D542B]">Jabatan &amp; Divisi</span>
                        <p class="text-lg sm:text-xl font-extrabold text-slate-900 leading-snug">{{ careerSummary.primaryLine }}</p>
                        <p v-if="careerSummary.secondaryLine" class="text-base text-slate-600">{{ careerSummary.secondaryLine }}</p>
                    </div>

                    <div v-if="companySummary" class="rounded-xl border border-slate-200 border-t-4 border-t-[#0D542B] bg-white px-5 py-4 sm:px-6 sm:py-5 space-y-1.5">
                        <span class="block text-sm font-extrabold uppercase tracking-wider text-[#0D542B]">Instansi Tempat Bekerja</span>
                        <p class="text-lg sm:text-xl font-extrabold text-slate-900 leading-snug">{{ companySummary.nama }}</p>
                        <p v-if="companySummary.metaLine" class="text-base font-semibold text-slate-700">{{ companySummary.metaLine }}</p>
                        <p v-if="companySummary.addressLine" class="text-base text-slate-600 leading-relaxed">Kantor pusat: {{ companySummary.addressLine }}</p>
                        <p v-if="companySummary.domicileLine" class="text-base text-slate-600">Domisili: {{ companySummary.domicileLine }}</p>
                    </div>

                    <div v-if="studySummary" class="rounded-xl border border-slate-200 border-t-4 border-t-[#0D542B] bg-white px-5 py-4 sm:px-6 sm:py-5 space-y-1.5">
                        <span class="block text-sm font-extrabold uppercase tracking-wider text-[#0D542B]">Studi Lanjut Saat Ini</span>
                        <p class="text-lg sm:text-xl font-extrabold text-slate-900 leading-snug">{{ studySummary.primaryLine }}</p>
                        <p v-if="studySummary.secondaryLine" class="text-base text-slate-600">{{ studySummary.secondaryLine }}</p>
                    </div>
                </div>
            </section>

            <!-- TAMPILAN JIKA FORMULIR SUDAH SELESAI / SUBMITTED -->
            <div v-if="submitSuccess || isSubmitted" class="w-full bg-white rounded-xl border border-slate-200 p-8 sm:p-12 text-center space-y-4 shadow-2xs">
                <div class="w-12 h-12 bg-[#EAF2EC] text-[#0D542B] rounded-full flex items-center justify-center mx-auto text-xl font-bold border border-[#B7D2BF]">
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
                                        class="flex items-center justify-center w-9 h-9 sm:w-11 sm:h-11 rounded-full font-bold text-sm sm:text-base transition-all duration-200 z-10 shadow-xs relative shrink-0"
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
                                        class="text-xs sm:text-base mt-1.5 text-center leading-tight transition-colors line-clamp-1 sm:line-clamp-none max-w-[85px] sm:max-w-none"
                                        :class="activeStep === tab.id ? 'text-[#0D542B] font-extrabold' : (isStepCompleted(tab.id) ? 'text-slate-800 font-semibold' : 'text-slate-400 font-medium')"
                                    >
                                        {{ tab.name }}
                                    </span>
                                    <span
                                        v-if="isStepCompleted(tab.id)"
                                        class="text-[11px] sm:text-sm text-[#0D542B] font-bold mt-0.5 hidden xs:inline-block"
                                    >
                                        Sudah Lengkap
                                    </span>
                                    <span
                                        v-else
                                        class="text-[11px] sm:text-sm text-slate-500 font-normal mt-0.5 hidden xs:inline-block"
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
                            <h3 class="text-xl sm:text-2xl font-extrabold text-slate-900">
                                Langkah 1: Informasi Perusahaan &amp; Atasan Langsung
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Data di bawah ini berasal dari master head office dan hanya dapat diperbarui oleh admin. Atasan cukup memastikan identitas penilai dan mengisi penilaian.
                            </p>
                        </div>

                        <div class="rounded-lg border border-[#B7D2BF] bg-[#EAF2EC] px-3.5 py-3 text-xs text-[#08381c]">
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
                                    <button v-for="option in optionsForEvaluationQuestion(question)" :key="option" type="button" @click="toggleJawaban(question.kode, option)" @dblclick.stop="clearJawaban(question.kode)" class="p-3 border rounded-lg text-xs font-semibold text-left transition-colors" :class="form.jawaban[question.kode] === option ? 'border-[#0D542B] bg-[#EAF2EC] text-[#0D542B]' : 'border-slate-200 text-slate-700 hover:bg-slate-50'">{{ option }}</button>
                                </div>
                            </div>
                        </div>

                        <!-- Tombol Navigasi Langkah 1 -->
                        <div class="pt-4 border-t border-slate-200 flex items-center justify-end">
                            <button
                                type="button"
                                @click="nextStep"
                                class="pl-6 pr-2.5 inline-flex items-center gap-3.5 min-h-[56px] rounded-full bg-[#FFC72C] hover:bg-[#FFB800] border-2 border-[#E5A800] text-slate-800 text-base sm:text-lg font-extrabold shadow-sm active:translate-y-px transition cursor-pointer"
                            >
                                <span>Lanjut ke Karakteristik Instansi</span>
                                <span class="w-[38px] h-[38px] rounded-full bg-white/60 flex items-center justify-center shrink-0" aria-hidden="true"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M9 6l6 6-6 6"/></svg></span>
                            </button>
                        </div>
                    </div>

                    <!-- ========================================================= -->
                    <!-- LANGKAH 2: KARAKTERISTIK INSTANSI & LULUSAN               -->
                    <!-- ========================================================= -->
                    <div v-else-if="activeStep === 'karakteristik'" class="p-5 sm:p-7 space-y-6">
                        <div class="border-b border-slate-200 pb-3">
                            <h3 class="text-xl sm:text-2xl font-extrabold text-slate-900">
                                Langkah 1: Karakteristik Perusahaan &amp; Sebaran Alumni UKDW
                            </h3>
                            <p class="text-base text-slate-600 mt-1.5 leading-relaxed">
                                Gambaran umum skala organisasi dan jumlah alumni UKDW yang berkarier di perusahaan ini (klik ulang atau klik 2x untuk membatalkan pilihan).
                            </p>
                        </div>

                        <!-- Butir Langkah 1 memakai grid 2 kolom: butir terakhir yang ganjil dilebarkan penuh dan pilihannya dibagi 2 kolom, sehingga tata letak menyesuaikan otomatis saat admin menambah pertanyaan. -->
                        <div v-if="karakteristikItems.length" class="grid grid-cols-1 md:grid-cols-2 gap-5 items-stretch">
                            <div
                                v-for="(item, itemIndex) in karakteristikItems"
                                :key="item.key"
                                role="group"
                                :aria-labelledby="`label_${item.key}`"
                                class="flex flex-col gap-3.5 min-w-0 rounded-xl border border-slate-200 bg-slate-50 p-5 sm:p-6"
                                :class="isLastOddItem(itemIndex) ? 'md:col-span-2' : ''"
                            >
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div :id="`label_${item.key}`" class="flex items-baseline gap-2.5 text-lg sm:text-xl font-extrabold leading-snug text-slate-900">
                                        <span class="text-[#0D542B]">{{ itemIndex + 1 }}.</span>
                                        <span>{{ item.label }} <span class="text-rose-500">*</span></span>
                                    </div>
                                    <span
                                        v-if="item.locked"
                                        class="inline-flex items-center rounded-md border border-slate-200 bg-slate-100 px-2.5 py-1 text-sm font-semibold text-slate-600"
                                    >
                                        Sudah terisi dari Master Perusahaan (Read-only)
                                    </span>
                                </div>
                                <p v-if="item.deskripsi" class="-mt-1 text-base text-slate-600 leading-relaxed">{{ item.deskripsi }}</p>

                                <div
                                    v-if="item.locked"
                                    class="w-full rounded-xl border-2 border-slate-200 bg-slate-100 px-4 py-3 text-base sm:text-lg font-semibold text-slate-600 cursor-not-allowed"
                                >
                                    {{ form[item.kode] }}
                                </div>
                                <div
                                    v-else
                                    role="radiogroup"
                                    :aria-labelledby="`label_${item.key}`"
                                    class="gap-2"
                                    :class="isLastOddItem(itemIndex)
                                        ? 'grid grid-cols-1 sm:grid-cols-2 sm:grid-flow-col sm:[grid-template-rows:repeat(var(--option-rows),minmax(0,auto))] sm:gap-x-6'
                                        : 'flex flex-col'"
                                    :style="{ '--option-rows': Math.ceil(item.options.length / 2) }"
                                >
                                    <button
                                        v-for="(opt, optIndex) in item.options"
                                        :key="opt"
                                        type="button"
                                        role="radio"
                                        :aria-checked="selectedValueFor(item) === opt"
                                        @click="selectItemOption(item, opt)"
                                        @dblclick.stop="clearItemOption(item)"
                                        class="w-full flex items-center gap-3.5 min-h-[50px] px-4 py-2 rounded-xl border-2 text-left text-base sm:text-lg transition-colors cursor-pointer select-none"
                                        :class="[
                                            selectedValueFor(item) === opt
                                                ? 'border-[#0D542B] bg-[#EAF2EC] text-[#0D542B] font-bold'
                                                : 'border-slate-200 bg-white text-slate-800 font-semibold hover:bg-slate-50 hover:border-slate-400'
                                        ]"
                                    >
                                        <span
                                            class="w-[22px] h-[22px] rounded-full border-2 flex items-center justify-center shrink-0"
                                            :class="selectedValueFor(item) === opt ? 'border-[#0D542B]' : 'border-slate-400'"
                                            aria-hidden="true"
                                        >
                                            <span v-if="selectedValueFor(item) === opt" class="w-3 h-3 rounded-full bg-[#0D542B]"></span>
                                        </span>
                                        <span class="min-w-[22px] font-extrabold text-slate-500">{{ optionLetter(optIndex) }}.</span>
                                        <span class="flex-1 break-words leading-snug">{{ opt }}</span>
                                        <svg v-if="selectedValueFor(item) === opt" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" d="M5 13l4 4L19 7" /></svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Tombol Navigasi Langkah 1 -->
                        <div class="pt-4 border-t border-slate-200 flex items-center justify-end">
                            <button
                                type="button"
                                @click="nextStep"
                                class="pl-6 pr-2.5 inline-flex items-center gap-3.5 min-h-[56px] rounded-full bg-[#FFC72C] hover:bg-[#FFB800] border-2 border-[#E5A800] text-slate-800 text-base sm:text-lg font-extrabold shadow-sm active:translate-y-px transition cursor-pointer"
                            >
                                <span>Lanjut ke Penilaian Kinerja</span>
                                <span class="w-[38px] h-[38px] rounded-full bg-white/60 flex items-center justify-center shrink-0" aria-hidden="true"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M9 6l6 6-6 6"/></svg></span>
                            </button>
                        </div>
                    </div>

                    <!-- ========================================================= -->
                    <!-- LANGKAH 2: PENILAIAN KINERJA LULUSAN                      -->
                    <!-- ========================================================= -->
                    <div v-else-if="activeStep === 'penilaian'" class="p-5 sm:p-7 space-y-6">
                        <div class="border-b border-slate-200 pb-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <h3 class="text-xl sm:text-2xl font-extrabold text-slate-900">
                                    Langkah 2: Penilaian Kesiapan &amp; Kinerja Lulusan
                                </h3>
                                <p class="text-base text-slate-600 mt-1.5 leading-relaxed">
                                    Penilaian obyektif terhadap performa kerja alumni atas nama <strong class="text-slate-900">{{ alumniInfo.nama }}</strong> (klik ulang atau klik 2x pada pilihan yang aktif untuk membatalkan jawaban).
                                </p>
                            </div>
                        </div>

                        <!-- 1. Kesiapan Kerja: pilihan disusun ke bawah (A-D) dan dibagi 2 kolom agar memenuhi lebar halaman. -->
                        <div
                            v-if="kesiapanPertanyaan"
                            role="group"
                            aria-labelledby="label_kesiapan"
                            class="flex flex-col gap-3.5 rounded-xl border border-slate-200 bg-slate-50 p-5 sm:p-6"
                        >
                            <div id="label_kesiapan" class="flex items-baseline gap-2.5 text-lg sm:text-xl font-extrabold leading-snug text-slate-900">
                                <span class="text-[#0D542B]">1.</span>
                                <span>Tingkat kesiapan alumni UKDW dalam bekerja di Perusahaan ini <span class="text-rose-500">*</span></span>
                            </div>
                            <p class="-mt-1 text-base text-slate-600 leading-relaxed">
                                {{ kesiapanPertanyaan.deskripsi || 'Tingkat kesiapan alumni UKDW dalam bekerja dan beradaptasi di Perusahaan / Institusi ini.' }}
                            </p>
                            <div
                                role="radiogroup"
                                aria-labelledby="label_kesiapan"
                                class="grid grid-cols-1 sm:grid-cols-2 sm:grid-flow-col sm:[grid-template-rows:repeat(var(--option-rows),minmax(0,auto))] gap-2 sm:gap-x-6"
                                :style="{ '--option-rows': Math.ceil(kesiapanOptions.length / 2) }"
                            >
                                <button
                                    v-for="(opt, optIndex) in kesiapanOptions"
                                    :key="opt"
                                    type="button"
                                    role="radio"
                                    :aria-checked="form.jawaban[kesiapanPertanyaan.kode] === opt"
                                    @click="toggleJawaban(kesiapanPertanyaan.kode, opt)"
                                    @dblclick.stop="clearJawaban(kesiapanPertanyaan.kode)"
                                    class="w-full flex items-center gap-3.5 min-h-[50px] px-4 py-2 rounded-xl border-2 text-left text-base sm:text-lg transition-colors cursor-pointer select-none"
                                    :class="form.jawaban[kesiapanPertanyaan.kode] === opt
                                        ? 'border-[#0D542B] bg-[#EAF2EC] text-[#0D542B] font-bold'
                                        : 'border-slate-200 bg-white text-slate-800 font-semibold hover:bg-slate-50 hover:border-slate-400'"
                                >
                                    <span
                                        class="w-[22px] h-[22px] rounded-full border-2 flex items-center justify-center shrink-0"
                                        :class="form.jawaban[kesiapanPertanyaan.kode] === opt ? 'border-[#0D542B]' : 'border-slate-400'"
                                        aria-hidden="true"
                                    >
                                        <span v-if="form.jawaban[kesiapanPertanyaan.kode] === opt" class="w-3 h-3 rounded-full bg-[#0D542B]"></span>
                                    </span>
                                    <span class="min-w-[22px] font-extrabold text-slate-500">{{ optionLetter(optIndex) }}.</span>
                                    <span class="flex-1 leading-snug">{{ opt }}</span>
                                    <svg v-if="form.jawaban[kesiapanPertanyaan.kode] === opt" class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" d="M5 13l4 4L19 7" /></svg>
                                </button>
                            </div>
                        </div>

                        <!-- 2. Aspek Kinerja: tabel NO | Aspek | Nilai 1-5 dengan lingkaran angka bergaya F17 (paling kiri Sangat Kurang, paling kanan Sangat Tinggi). -->
                        <div role="group" aria-labelledby="label_aspek_kinerja" class="flex flex-col gap-3.5 rounded-xl border border-slate-200 bg-slate-50 p-5 sm:p-6">
                            <div>
                                <h4 id="label_aspek_kinerja" class="flex items-baseline gap-2.5 text-lg sm:text-xl font-extrabold leading-snug text-slate-900">
                                    <span class="text-[#0D542B]">2.</span>
                                    <span>Aspek Kinerja Lulusan (Alumni) UKDW <span class="text-rose-500">*</span></span>
                                </h4>
                                <p class="text-base text-slate-600 mt-2 leading-relaxed">
                                    Pilih satu nilai pada setiap aspek di bawah ini (klik kembali atau klik 2x untuk membatalkan pilihan).
                                </p>
                            </div>

                            <!-- Keterangan arti angka skala -->
                            <div v-if="skalaNilaiOptions.length" class="flex flex-wrap gap-x-5 gap-y-1.5 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm sm:text-base text-slate-700">
                                <span v-for="(skala, skalaIndex) in skalaNilaiOptions" :key="`legend_${skala}`">
                                    <strong class="text-slate-900">{{ skalaIndex + 1 }}</strong> = {{ skala }}
                                </span>
                            </div>

                            <!-- Tampilan Mobile (< 768px): kartu per aspek dengan lingkaran angka -->
                            <div class="block md:hidden space-y-3">
                                <div
                                    v-for="(pertanyaan, idx) in likertPertanyaanList"
                                    :key="`m_${pertanyaan.id}`"
                                    class="p-4 rounded-xl border bg-white space-y-3"
                                    :class="form.jawaban[pertanyaan.kode] ? 'border-[#8DB79A]' : 'border-slate-200'"
                                >
                                    <div class="flex items-start gap-3">
                                        <span class="text-base font-extrabold text-slate-500 shrink-0">{{ idx + 1 }}.</span>
                                        <div class="min-w-0 flex-1">
                                            <h5 class="text-base font-bold text-slate-900 leading-snug">{{ pertanyaan.aspek }}</h5>
                                            <p v-if="pertanyaan.deskripsi" class="text-sm text-slate-500 mt-1 leading-relaxed">{{ pertanyaan.deskripsi }}</p>
                                        </div>
                                    </div>
                                    <div role="radiogroup" :aria-label="pertanyaan.aspek" class="flex items-start justify-between gap-1">
                                        <div v-for="(skala, skalaIndex) in skalaNilaiOptions" :key="skala" class="flex flex-col items-center gap-1 flex-1">
                                            <button
                                                type="button"
                                                role="radio"
                                                :aria-checked="form.jawaban[pertanyaan.kode] === skala"
                                                :aria-label="`${skalaIndex + 1} - ${skala}`"
                                                @click="toggleJawaban(pertanyaan.kode, skala)"
                                                @dblclick.stop="clearJawaban(pertanyaan.kode)"
                                                class="w-11 h-11 rounded-full flex items-center justify-center text-lg transition-all cursor-pointer select-none"
                                                :class="form.jawaban[pertanyaan.kode] === skala
                                                    ? 'bg-[#0D542B] text-white font-extrabold ring-2 ring-offset-2 ring-[#0D542B]'
                                                    : 'bg-white text-slate-700 font-bold border-2 border-[#8DB79A] hover:bg-[#D5E6DA]'"
                                            >
                                                {{ skalaIndex + 1 }}
                                            </button>
                                            <span class="text-[11px] font-semibold text-slate-500 text-center leading-tight">{{ skala }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Tampilan Tablet & Desktop (>= 768px): tabel matriks -->
                            <div class="hidden md:block overflow-x-auto border border-slate-200 rounded-xl bg-white">
                                <table class="w-full text-left border-collapse text-base lg:text-lg">
                                    <thead>
                                        <tr class="bg-slate-100">
                                            <th rowspan="2" class="w-16 px-3 py-3.5 text-center text-sm lg:text-base font-extrabold tracking-wide text-slate-600">NO</th>
                                            <th rowspan="2" class="px-3 py-3.5 text-sm lg:text-base font-extrabold tracking-wide text-slate-600">ASPEK KINERJA</th>
                                            <th :colspan="skalaNilaiOptions.length || 1" class="px-3 pt-3 pb-1 text-center text-sm lg:text-base font-extrabold tracking-wide text-slate-600 border-b border-slate-200">NILAI</th>
                                        </tr>
                                        <tr class="bg-slate-100">
                                            <th v-for="(skala, skalaIndex) in skalaNilaiOptions" :key="`h_${skala}`" class="w-24 px-1 pt-2 pb-3 text-center align-top">
                                                <div class="text-base lg:text-lg font-extrabold text-slate-900">{{ skalaIndex + 1 }}</div>
                                                <div class="text-xs font-bold text-slate-500 leading-tight">{{ skala }}</div>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="(pertanyaan, idx) in likertPertanyaanList"
                                            :key="`d_${pertanyaan.id}`"
                                            class="border-t border-slate-200 hover:bg-slate-50 transition-colors"
                                        >
                                            <td class="px-3 py-3.5 text-center font-extrabold text-slate-500">{{ idx + 1 }}</td>
                                            <td class="px-3 py-3.5">
                                                <div class="font-bold text-slate-900 leading-snug">{{ pertanyaan.aspek }}</div>
                                                <div v-if="pertanyaan.deskripsi" class="text-sm lg:text-[15px] text-slate-500 mt-0.5 leading-relaxed">{{ pertanyaan.deskripsi }}</div>
                                            </td>
                                            <td v-for="(skala, skalaIndex) in skalaNilaiOptions" :key="skala" class="px-1 py-2.5 text-center">
                                                <button
                                                    type="button"
                                                    role="radio"
                                                    :aria-checked="form.jawaban[pertanyaan.kode] === skala"
                                                    :aria-label="`${pertanyaan.aspek}: ${skalaIndex + 1} - ${skala}`"
                                                    @click="toggleJawaban(pertanyaan.kode, skala)"
                                                    @dblclick.stop="clearJawaban(pertanyaan.kode)"
                                                    class="w-11 h-11 rounded-full inline-flex items-center justify-center text-lg transition-all cursor-pointer select-none"
                                                    :class="form.jawaban[pertanyaan.kode] === skala
                                                        ? 'bg-[#0D542B] text-white font-extrabold ring-2 ring-offset-2 ring-[#0D542B]'
                                                        : 'bg-white text-slate-700 font-bold border-2 border-[#8DB79A] hover:bg-[#D5E6DA]'"
                                                >
                                                    {{ skalaIndex + 1 }}
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Catatan Tambahan / Saran Khusus -->
                        <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50 p-5 sm:p-6">
                            <label for="catatan_lainnya" class="flex items-baseline gap-2.5 text-lg sm:text-xl font-extrabold leading-snug text-slate-900">
                                <span class="text-[#0D542B]">3.</span> Catatan Tambahan / Saran Khusus <span class="font-semibold text-slate-500">(Opsional)</span>
                            </label>
                            <textarea
                                id="catatan_lainnya"
                                v-model="form.catatan_lainnya"
                                rows="3"
                                class="w-full border-2 border-slate-300 rounded-xl px-4 py-3 text-base sm:text-[17px] font-medium focus:ring-1 focus:ring-[#0D542B] focus:border-[#0D542B] transition-colors bg-white leading-relaxed outline-none"
                                placeholder="Saran, kritik, atau catatan khusus mengenai kinerja dan pengembangan kompetensi lulusan UKDW..."
                            ></textarea>
                        </div>

                        <!-- Tombol Submit Akhir & Kembali -->
                        <div class="pt-5 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-4">
                            <button
                                type="button"
                                @click="prevStep"
                                class="w-full sm:w-auto justify-center pl-2.5 pr-6 inline-flex items-center gap-3.5 min-h-[56px] rounded-full bg-[#FFC72C] hover:bg-[#FFB800] border-2 border-[#E5A800] text-slate-800 text-base sm:text-lg font-extrabold shadow-sm active:translate-y-px transition cursor-pointer"
                            >
                                <span class="w-[38px] h-[38px] rounded-full bg-white/60 flex items-center justify-center shrink-0" aria-hidden="true"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M15 6l-6 6 6 6"/></svg></span>
                                <span>Kembali ke Karakteristik</span>
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="w-full sm:w-auto justify-center pl-2.5 pr-6 disabled:opacity-50 disabled:cursor-not-allowed inline-flex items-center gap-3.5 min-h-[56px] rounded-full bg-[#FFC72C] hover:bg-[#FFB800] border-2 border-[#E5A800] text-slate-800 text-base sm:text-lg font-extrabold shadow-sm active:translate-y-px transition cursor-pointer"
                            >
                                <span class="w-[38px] h-[38px] rounded-full bg-white/60 flex items-center justify-center shrink-0" aria-hidden="true">
                                    <svg v-if="form.processing" class="animate-spin h-5 w-5" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                </span>
                                <span>{{ form.processing ? 'Menyimpan Jawaban...' : 'Kirim Respon Evaluasi Kinerja' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </main>

        <!-- Tombol gulir mengambang (kuning, sama dengan tombol aksi lain) -->
        <button
            v-if="isScrollButtonVisible"
            type="button"
            @click="scrollPage"
            :aria-label="scrollButtonDirection === 'up' ? 'Gulir ke atas halaman' : 'Gulir ke bawah halaman'"
            :title="scrollButtonDirection === 'up' ? 'Ke atas' : 'Ke bawah'"
            class="fixed bottom-6 right-6 z-40 w-14 h-14 rounded-full bg-[#FFC72C] hover:bg-[#FFB800] border-2 border-[#E5A800] text-slate-800 shadow-md flex items-center justify-center transition-colors cursor-pointer"
        >
            <svg class="w-6 h-6 transition-transform duration-200" :class="scrollButtonDirection === 'down' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.8" d="M6 15l6-6 6 6"/></svg>
        </button>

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
