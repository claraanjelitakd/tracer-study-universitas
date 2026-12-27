<!--
  Halaman Utama (Parent Component): Kelola Profil Alumni
  File: resources/js/Pages/Alumni/Profil/Index.vue

  DIRELOAD OLEH BACKEND DARI:
  - Controller Tampil : App\Http\Controllers\Alumni\Profil\ProfilController.php (method tampilkanHalamanProfil)
  - Route URL (GET)   : /alumni/profile

  DISIMPAN KE BACKEND OLEH:
  - Controller Simpan : App\Http\Controllers\Alumni\Profil\SimpanProfilController.php (method simpanProfil)
  - Route URL (POST)  : /alumni/profile
-->
<script setup>
// Halaman profil alumni: form menerima data ter-normalisasi dari controller dan mengirim perubahan melalui Inertia.
import { Head, router, useForm, usePage, Link } from '@inertiajs/vue3';
import { computed, ref, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';
import Swal from 'sweetalert2';

import FormPribadi from '@/components/AlumniProfil/FormPribadi.vue';
import FormAkademik from '@/components/AlumniProfil/FormAkademik.vue';
import FormKarier from '@/components/AlumniProfil/FormKarier.vue';
import Stepper from '@/components/AlumniProfil/Stepper.vue';
import Navbar from '../Components/Navbar.vue';

/**
 * ====================================================================
 * MENERIMA DATA (PROPS) DARI CONTROLLER (ProfilController.php)
 * ====================================================================
 * - alumniData : Konteks minimum alumni yang dibutuhkan FormKarier
 * - formData   : Objek data awal gabungan (data akademik, pribadi, domisili, pekerjaan)
 * - provinces  : Array master data provinsi dari tabel 'provinces'
 * - kabupatens : Array master data kabupaten dari tabel 'kabupatens'
 * - companies  : Array master data perusahaan dari tabel 'companies'
 */
const props = defineProps({
    alumniData: Object,
    formData: Object,
    provinces: Array,
    kabupatens: Array,
    negaras: Array,
    companies: Array,
    refOptions: Object,
    profileQuestions: Array,
    profileQuestionConfigs: {
        type: Object,
        default: () => ({}),
    },
    evaluasiAtasan: Object,
});

// Mengambil objek halaman Inertia untuk mengakses data autentikasi pengguna.
const page = usePage();
// Mengambil data pengguna yang sedang login dari props auth Inertia.
const user = computed(() => page.props.auth.user);

// Storage key untuk mengingat tab aktif saat refresh
const PROFILE_TAB_STORAGE_KEY = 'tracerstudy_alumni_profile_tab';
// Daftar ID tab resmi yang tersedia pada halaman profil alumni.
const PROFILE_TAB_IDS = ['pribadi', 'karier', 'jejaring', 'akademik'];

// Memastikan nama tab valid dan mengembalikannya ke 'pribadi' jika tidak dikenali.
const normalizeProfileTab = (tabName) => {
    return PROFILE_TAB_IDS.includes(tabName) ? tabName : 'pribadi';
};

// Inisialisasi activeTab dari URL param atau localStorage
const getInitialTab = () => {
    if (typeof window !== 'undefined') {
        // Hapus cache draft profil lama jika pernah tersimpan di browser
        localStorage.removeItem('tracerstudy_alumni_profile_draft');

        const urlParams = new URLSearchParams(window.location.search);
        const tabParam = urlParams.get('tab');
        if (tabParam && PROFILE_TAB_IDS.includes(tabParam)) {
            return tabParam;
        }
        const cached = localStorage.getItem(PROFILE_TAB_STORAGE_KEY);
        if (cached && PROFILE_TAB_IDS.includes(cached)) {
            return cached;
        }
    }
    return 'pribadi';
};

/**
 * ====================================================================
 * MEMBUAT OBJEK FORM DENGAN useForm DARI INERTIA
 * ====================================================================
 * Di sinilah 'form' lahir!
 * Nilai awalnya diambil dari props.formData yang dikirim oleh ProfilController.php.
 *
 * Objek 'form' inilah yang nanti dioper ke 3 komponen anak:
 * <FormPribadi  :form="form" />
 * <FormAkademik :form="form" />
 * <FormKarier   :form="form" />
 */
const form = useForm(JSON.parse(JSON.stringify(props.formData || {}))).transform((data) => {
    if (typeof File !== 'undefined' && data.foto instanceof File) {
        return data;
    }

    const { foto, ...dataWithoutExistingPhoto } = data;

    return dataWithoutExistingPhoto;
});

// Mengunci baseline default form setelah render awal agar normalisasi anak komponen tidak memicu isDirty palsu.
onMounted(() => {
    nextTick(() => {
        form.defaults();
    });
});

// Mengecek apakah pilihan jawaban merujuk pada opsi isian tambahan seperti 'Lainnya'.
const isOtherProfileOption = (value) => {
    const normalized = String(value || '').trim().toLowerCase();

    return normalized.includes('lainnya') || normalized.includes('tuliskan') || normalized.includes('...');
};

// Mengecek apakah pertanyaan profil dinamis sudah memiliki jawaban yang valid.
const hasDynamicProfileAnswer = (question) => {
    const selected = form.profile_answers?.[question.id];
    if (!selected || !String(selected).trim()) {
        return false;
    }

    if (!isOtherProfileOption(selected)) {
        return true;
    }

    return Boolean(form.profile_answer_custom?.[question.id]?.trim());
};

// Sinkronkan data form jika props berubah dari backend (misal setelah simpan)
watch(() => props.formData, (newData) => {
    if (newData) {
        Object.assign(form, JSON.parse(JSON.stringify(newData)));
    }
}, { deep: true });

// State untuk tab yang sedang aktif ('pribadi', 'karier', 'jejaring', 'akademik')
const activeTab = ref(normalizeProfileTab(getInitialTab()));

// Konfigurasi daftar tab langkah pengisian profil beserta judul dan subjudulnya.
const tabs = [
    { id: 'pribadi', name: 'Identitas & Alamat', subtitle: 'Biodata & Kontak', step: '1' },
    { id: 'karier', name: 'Pekerjaan', subtitle: 'Status, Perusahaan & Atasan', step: '2' },
    { id: 'jejaring', name: 'Jejaring & Keahlian', subtitle: 'Medsos & Pengalaman', step: '3' },
    { id: 'akademik', name: 'Akademik', subtitle: 'Riwayat Studi', step: '4' },
];

// Helper validasi email
const isValidEmail = (val) => {
    if (!val) return false;
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(val).trim());
};

// Helper validasi telepon
const isValidPhone = (val) => {
    if (!val) return false;
    const clean = String(val).replace(/[^0-9+]/g, '');
    return clean.length >= 10 && clean.length <= 15;
};

// Helper validasi URL
const isValidUrl = (val) => {
    if (!val) return false;
    return /^https?:\/\/.+/i.test(String(val).trim());
};

// Helper untuk mengecek status wajib dan label butir pertanyaan dari konfigurasi Super Admin
const isFieldMandatory = (code, fallback = true) => {
    if (!props.profileQuestionConfigs || Object.keys(props.profileQuestionConfigs).length === 0) {
        return fallback;
    }
    const config = props.profileQuestionConfigs[code];
    // Jika pertanyaan tidak terdaftar di konfigurasi aktif (disembunyikan Superadmin), otomatis tidak wajib
    if (!config) {
        return false;
    }
    return Boolean(config.wajib);
};

// Helper untuk mengecek apakah suatu field diizinkan tampil di form profil oleh Super Admin
const isFieldVisible = (code) => {
    if (!props.profileQuestionConfigs || Object.keys(props.profileQuestionConfigs).length === 0) {
        return true;
    }
    return Boolean(props.profileQuestionConfigs[code]);
};

// Mengambil label pertanyaan dari konfigurasi admin atau memakai label bawaan.
const getFieldLabel = (code, fallback) => {
    return props.profileQuestionConfigs?.[code]?.subpertanyaan || fallback;
};

// Evaluasi kelengkapan data tiap tab secara realtime
const tabCompleteness = computed(() => {
    // 1. Tab Pribadi
    const missingPribadi = [];
    if (isFieldMandatory('F2A') && (!form.nama || !String(form.nama).trim())) missingPribadi.push(getFieldLabel('F2A', 'Nama Lengkap'));
    if (isFieldMandatory('BIO_TANGGAL_LAHIR') && !form.tanggal_lahir) missingPribadi.push(getFieldLabel('BIO_TANGGAL_LAHIR', 'Tanggal Lahir'));
    if (isFieldMandatory('BIO_JK') && !form.jenis_kelamin) missingPribadi.push(getFieldLabel('BIO_JK', 'Jenis Kelamin'));
    if (isFieldMandatory('BIO_WARGA_NEGARA') && (!form.warga_negara || !String(form.warga_negara).trim())) missingPribadi.push(getFieldLabel('BIO_WARGA_NEGARA', 'Kewarganegaraan'));
    if (isFieldMandatory('F2B') && (!form.nomor_telepon || !isValidPhone(form.nomor_telepon))) missingPribadi.push(getFieldLabel('F2B', 'Nomor Telepon / WhatsApp'));
    if (isFieldMandatory('F2C') && (!form.email_pribadi || !isValidEmail(form.email_pribadi))) missingPribadi.push(getFieldLabel('F2C', 'Email Pribadi'));
    if (isFieldMandatory('F2D') && (!form.alamat_saat_ini || !String(form.alamat_saat_ini).trim())) missingPribadi.push(getFieldLabel('F2D', 'Alamat Domisili'));
    if (isFieldMandatory('BIO_PROVINSI') && !form.kode_provinsi) missingPribadi.push(getFieldLabel('BIO_PROVINSI', 'Provinsi Domisili'));
    if (isFieldMandatory('BIO_KABUPATEN') && !form.kode_kabupaten) missingPribadi.push(getFieldLabel('BIO_KABUPATEN', 'Kabupaten/Kota Domisili'));
    if (isFieldMandatory('BIO_KECAMATAN') && (!form.kecamatan || !String(form.kecamatan).trim())) missingPribadi.push(getFieldLabel('BIO_KECAMATAN', 'Kecamatan Domisili'));
    if (isFieldMandatory('BIO_KELURAHAN') && (!form.kelurahan || !String(form.kelurahan).trim())) missingPribadi.push(getFieldLabel('BIO_KELURAHAN', 'Kelurahan/Desa Domisili'));
    if (isFieldMandatory('BIO_KODE_POS') && (!form.kode_pos || !String(form.kode_pos).trim())) missingPribadi.push(getFieldLabel('BIO_KODE_POS', 'Kode Pos Domisili'));

    // 2. Tab Pekerjaan (karier) dan 3. Tab Jejaring & Keahlian (jejaring)
    const missingKarier = [];
    const missingJejaring = [];
    if (isFieldMandatory('BIO_LINKEDIN_URL') && (!form.linkedin_url || !isValidUrl(form.linkedin_url))) missingJejaring.push(getFieldLabel('BIO_LINKEDIN_URL', 'LinkedIn URL'));
    if (isFieldMandatory('BIO_LINKEDIN_USER') && (!form.linkedin_username || !String(form.linkedin_username).trim())) missingJejaring.push(getFieldLabel('BIO_LINKEDIN_USER', 'LinkedIn Username'));
    if (isFieldMandatory('BIO_INSTAGRAM_URL') && (!form.instagram_url || !isValidUrl(form.instagram_url))) missingJejaring.push(getFieldLabel('BIO_INSTAGRAM_URL', 'Instagram URL'));
    if (isFieldMandatory('BIO_FACEBOOK_URL') && (!form.facebook_url || !isValidUrl(form.facebook_url))) missingJejaring.push(getFieldLabel('BIO_FACEBOOK_URL', 'Facebook URL'));
    const hasSkills = form.skills && String(form.skills).trim();
    if (isFieldMandatory('BIO_SKILLS') && !hasSkills) missingJejaring.push(getFieldLabel('BIO_SKILLS', 'Keahlian (Skills)'));

    const hasExperience = form.experience && String(form.experience).trim();
    if (isFieldMandatory('BIO_EXPERIENCE') && !hasExperience) missingJejaring.push(getFieldLabel('BIO_EXPERIENCE', 'Pengalaman Kerja (Experience)'));

    const kategori = (form.kategori_pekerjaan || '').trim();
    // Field kantor pusat yang terkunci tidak boleh menggagalkan profil ketika
    // master perusahaan sudah dipilih tetapi datanya belum lengkap.
    const hasSelectedCompanyMaster = Boolean(form.company_status_verifikasi || form.perusahaan_status_verifikasi);
    if (!kategori) {
        missingKarier.push(getFieldLabel('F8', 'Status Pekerjaan / Aktivitas Utama'));
    } else if (kategori === 'Pekerja') {
        if (isFieldMandatory('F2E') && (!form.nama_perusahaan || !String(form.nama_perusahaan).trim())) missingKarier.push(getFieldLabel('F2E', 'Nama Perusahaan / Instansi'));
        if (!hasSelectedCompanyMaster && isFieldMandatory('BIO_INST_BENTUK') && !form.perusahaan_bentuk && !form.company_bentuk) missingKarier.push(getFieldLabel('BIO_INST_BENTUK', 'Bentuk Perusahaan / Institusi'));
        if (!hasSelectedCompanyMaster && isFieldMandatory('F2F') && ((!form.perusahaan_alamat || !String(form.perusahaan_alamat).trim()) && (!form.company_alamat || !String(form.company_alamat).trim()))) missingKarier.push(getFieldLabel('F2F', 'Alamat Perusahaan'));
        if (!hasSelectedCompanyMaster && isFieldMandatory('F2H') && !form.perusahaan_skala && !form.company_skala) missingKarier.push(getFieldLabel('F2H', 'Skala Perusahaan'));
        if (!hasSelectedCompanyMaster && isFieldMandatory('F11') && !form.perusahaan_jenis_perusahaan && !form.company_jenis_perusahaan) missingKarier.push(getFieldLabel('F11', 'Jenis Perusahaan'));
        const hasKodePosKantor = (form.company_kode_pos && String(form.company_kode_pos).trim()) || (form.perusahaan_kode_pos && String(form.perusahaan_kode_pos).trim()) || (form.zipcode && String(form.zipcode).trim());
        if (!hasSelectedCompanyMaster && isFieldMandatory('BIO_INST_KODEPOS') && !hasKodePosKantor) missingKarier.push(getFieldLabel('BIO_INST_KODEPOS', 'Kode Pos Perusahaan'));
        if (isFieldMandatory('F505') && (!form.gaji || Number(form.gaji) < 1000)) missingKarier.push(getFieldLabel('F505', 'Rata-rata Pendapatan / Gaji (Min Rp 1.000)'));
        if (isFieldMandatory('F2G') && (!form.posisi_jabatan || !String(form.posisi_jabatan).trim())) missingKarier.push(getFieldLabel('F2G', 'Posisi Jabatan'));
        if (isFieldMandatory('F2E1') && (!form.nama_atasan || !String(form.nama_atasan).trim())) missingKarier.push(getFieldLabel('F2E1', 'Nama Atasan Langsung'));
        if (isFieldMandatory('F2E3') && (!form.email_atasan || !isValidEmail(form.email_atasan))) missingKarier.push(getFieldLabel('F2E3', 'Email Atasan'));
        if (isFieldMandatory('F2E2') && (!form.telepon_atasan || !isValidPhone(form.telepon_atasan))) missingKarier.push(getFieldLabel('F2E2', 'Nomor Telepon Atasan'));
    } else if (kategori === 'Wiraswasta') {
        if (isFieldMandatory('F2E') && (!form.nama_perusahaan || !String(form.nama_perusahaan).trim())) missingKarier.push(getFieldLabel('F2E', 'Nama Usaha / Bisnis'));
        if (isFieldMandatory('F5C') && !form.posisi_wiraswasta) missingKarier.push(getFieldLabel('F5C', 'Posisi / Jabatan dalam Usaha'));
        if (!hasSelectedCompanyMaster && isFieldMandatory('F2F') && ((!form.perusahaan_alamat || !String(form.perusahaan_alamat).trim()) && (!form.company_alamat || !String(form.company_alamat).trim()))) missingKarier.push(getFieldLabel('F2F', 'Alamat Usaha'));
        if (!hasSelectedCompanyMaster && isFieldMandatory('F2H') && !form.perusahaan_skala && !form.company_skala) missingKarier.push(getFieldLabel('F2H', 'Skala Usaha'));
        if (!hasSelectedCompanyMaster && isFieldMandatory('F11') && !form.perusahaan_jenis_perusahaan && !form.company_jenis_perusahaan) missingKarier.push(getFieldLabel('F11', 'Jenis Usaha'));
        const hasKodePosUsaha = (form.company_kode_pos && String(form.company_kode_pos).trim()) || (form.perusahaan_kode_pos && String(form.perusahaan_kode_pos).trim()) || (form.zipcode && String(form.zipcode).trim());
        if (!hasSelectedCompanyMaster && isFieldMandatory('BIO_INST_KODEPOS') && !hasKodePosUsaha) missingKarier.push(getFieldLabel('BIO_INST_KODEPOS', 'Kode Pos Lokasi Usaha'));
        if (isFieldMandatory('F505') && (!form.gaji || Number(form.gaji) < 1000)) missingKarier.push(getFieldLabel('F505', 'Rata-rata Pendapatan / Gaji (Min Rp 1.000)'));
        if (isFieldMandatory('F2E1') && (!form.nama_atasan || !String(form.nama_atasan).trim())) missingKarier.push(getFieldLabel('F2E1', 'Nama Atasan / Pemilik Usaha'));
        if (isFieldMandatory('F2E3') && (!form.email_atasan || !isValidEmail(form.email_atasan))) missingKarier.push(getFieldLabel('F2E3', 'Email Atasan / Pemilik Usaha'));
        if (isFieldMandatory('F2E2') && (!form.telepon_atasan || !isValidPhone(form.telepon_atasan))) missingKarier.push(getFieldLabel('F2E2', 'Nomor Telepon Atasan / Pemilik Usaha'));
    }

    for (const question of props.profileQuestions || []) {
        if (question.wajib && !hasDynamicProfileAnswer(question)) {
            missingKarier.push(question.subpertanyaan);
        }
    }

    // Validasi studi lanjut jika alumni memilih melanjutkan pendidikan atau mengisinya
    if (form.pendidikan_tingkat || form.perguruan_tinggi || form.pendidikan_prodi || form.kategori_pekerjaan === 'Melanjutkan Pendidikan') {
        if (isFieldMandatory('BIO_PEND_TINGKAT') && (!form.pendidikan_tingkat || !String(form.pendidikan_tingkat).trim())) missingKarier.push(getFieldLabel('BIO_PEND_TINGKAT', 'Jenjang Pendidikan'));
        if (isFieldMandatory('BIO_PEND_KAMPUS', false) && (!form.perguruan_tinggi || !String(form.perguruan_tinggi).trim())) missingKarier.push(getFieldLabel('BIO_PEND_KAMPUS', 'Perguruan Tinggi Studi Lanjut'));
        if (isFieldMandatory('BIO_PEND_PRODI', false) && (!form.pendidikan_prodi || !String(form.pendidikan_prodi).trim())) missingKarier.push(getFieldLabel('BIO_PEND_PRODI', 'Program Studi Lanjut'));
    }

    // 4. Tab Akademik
    const missingAkademik = [];
    if (isFieldMandatory('F1') && !form.nim) missingAkademik.push(getFieldLabel('F1', 'NIM'));

    return {
        pribadi: {
            isComplete: missingPribadi.length === 0,
            missing: missingPribadi,
        },
        karier: {
            isComplete: missingKarier.length === 0,
            missing: missingKarier,
        },
        jejaring: {
            isComplete: missingJejaring.length === 0,
            missing: missingJejaring,
        },
        akademik: {
            isComplete: missingAkademik.length === 0,
            missing: missingAkademik,
        },
    };
});

// Mengecek apakah seluruh isian wajib pada tab tertentu sudah lengkap.
const isTabCompleted = (tabId) => {
    return Boolean(tabCompleteness.value[tabId]?.isComplete);
};

// Menentukan apakah tab boleh dibuka berdasarkan kelengkapan seluruh tab sebelumnya.
const canSelectTab = (tabId) => {
    const targetIndex = tabs.findIndex((tab) => tab.id === tabId);

    if (targetIndex < 0) {
        return false;
    }

    return tabs.slice(0, targetIndex).every((tab) => isTabCompleted(tab.id));
};

// Menampilkan alasan ketika alumni mencoba melewati tab yang belum lengkap.
const notifyIncompleteTab = (tabId) => {
    const missing = tabCompleteness.value[tabId]?.missing || [];
    const firstMissing = missing[0] || 'isian wajib pada langkah ini';

    Swal.fire({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        icon: 'warning',
        title: `Lengkapi ${firstMissing} terlebih dahulu`,
    });
};

// Menghitung indeks posisi tab yang sedang aktif saat ini.
const currentTabIndex = computed(() => tabs.findIndex(t => t.id === activeTab.value));
// Mengambil objek tab sebelumnya untuk tombol navigasi kembali.
const prevTab = computed(() => currentTabIndex.value > 0 ? tabs[currentTabIndex.value - 1] : null);
// Mengambil objek tab berikutnya untuk tombol navigasi lanjut.
const nextTab = computed(() => currentTabIndex.value < tabs.length - 1 ? tabs[currentTabIndex.value + 1] : null);

// Berpindah ke tab tujuan jika tab sebelumnya sudah lengkap dan menggulir ke atas form.
const switchTab = (tabName, shouldScroll = true) => {
    if (!PROFILE_TAB_IDS.includes(tabName)) {
        return;
    }

    if (!canSelectTab(tabName)) {
        const targetIndex = tabs.findIndex((tab) => tab.id === tabName);
        const firstIncompleteTab = tabs.slice(0, targetIndex).find((tab) => !isTabCompleted(tab.id));

        notifyIncompleteTab(firstIncompleteTab?.id || tabName);

        return;
    }

    const isDifferentTab = activeTab.value !== tabName;
    activeTab.value = tabName;
    if (shouldScroll && isDifferentTab && typeof window !== 'undefined') {
        const container = document.getElementById('profile-form-container');
        if (container) {
            // Jarak mengikuti posisi stepper yang menempel agar judul kartu tidak tertutup.
            const stepperElement = container.querySelector('.sticky');
            const topOffset = -(parseFloat(getComputedStyle(stepperElement).top) + 8);
            const targetY = container.getBoundingClientRect().top + window.pageYOffset + topOffset;
            window.scrollTo({ top: targetY, behavior: 'smooth' });
        }
    }
};

// Sinkronkan activeTab ke URL dan localStorage agar tidak reset saat refresh
watch(activeTab, (newTab) => {
    const normalizedTab = normalizeProfileTab(newTab);

    if (normalizedTab !== newTab) {
        activeTab.value = normalizedTab;
        return;
    }

    if (typeof window !== 'undefined') {
        localStorage.setItem(PROFILE_TAB_STORAGE_KEY, newTab);
        const url = new URL(window.location.href);
        url.searchParams.set('tab', newTab);
        window.history.replaceState({}, '', url.toString());
    }
});

// Menggulir halaman secara halus ke bagian paling atas.
const scrollToTop = () => {
    if (typeof window !== 'undefined') {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
};

// Menggulir halaman secara halus ke bagian paling bawah.
const scrollToBottom = () => {
    if (typeof window !== 'undefined') {
        window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' });
    }
};

/**
 * ====================================================================
 * FUNGSI SUBMIT (SIMPAN SELURUH PROFIL KE BACKEND)
 * Jika nextTabId diberikan, setelah simpan berhasil langsung pindah tab.
 * ====================================================================
 */
const submit = (nextTabId = null, redirectTo = null) => {
    const firstIncompleteTab = tabs.find((tab) => !isTabCompleted(tab.id));

    if (firstIncompleteTab) {
        if (activeTab.value !== firstIncompleteTab.id) {
            activeTab.value = firstIncompleteTab.id;
        }
        notifyIncompleteTab(firstIncompleteTab.id);

        return;
    }

    // Validasi nominal gaji sebelum submit
    if (form.gaji && Number(form.gaji) > 0 && Number(form.gaji) < 1000) {
        activeTab.value = 'karier';
        Swal.fire({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3500,
            icon: 'warning',
            title: 'Nominal pendapatan minimal Rp 1.000 (ribuan)',
        });
        return;
    }

    form.post('/alumni/profile', {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            Swal.fire({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 2000,
                icon: 'success',
                title: 'Data profil berhasil disimpan',
            });
            form.clearErrors();

            if (redirectTo) {
                router.visit(redirectTo);

                return;
            }

            if (nextTabId && PROFILE_TAB_IDS.includes(nextTabId)) {
                switchTab(nextTabId, true);
            } else {
                // Jika menyimpan tanpa pindah tab (misal dari floating bar), tetap di tab yang sama
                // dan pertahankan posisi scroll (shouldScroll = false agar tidak melompat ke atas)
                switchTab(activeTab.value, false);
            }
        },
        onError: (errors) => {
            const firstErr = Object.values(errors)[0] || 'Ada data yang belum lengkap atau salah';
            Swal.fire({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3500,
                icon: 'error',
                title: firstErr,
            });
        }
    });
};

/**
 * Membatalkan seluruh perubahan yang belum disimpan dan mengembalikan form ke data tersimpan.
 */
const handleCancelChanges = () => {
    Swal.fire({
        title: 'Batalkan Semua Perubahan?',
        text: 'Seluruh isian formulir yang belum disimpan akan dikembalikan ke data awal Anda.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#0D542B',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Batalkan',
        cancelButtonText: 'Lanjut Mengisi',
    }).then((result) => {
        if (result.isConfirmed) {
            form.reset();
            form.clearErrors();
            Swal.fire({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 2500,
                icon: 'info',
                title: 'Perubahan profil berhasil dibatalkan',
            });
        }
    });
};

// Peringatan sebelum meninggalkan halaman jika ada perubahan yang belum disimpan
const handleBeforeUnload = (e) => {
    if (form.isDirty) {
        e.preventDefault();
        e.returnValue = '';
    }
};

onMounted(() => {
    const firstIncompleteTab = tabs.find((tab) => !isTabCompleted(tab.id));

    if (firstIncompleteTab && !canSelectTab(activeTab.value)) {
        activeTab.value = firstIncompleteTab.id;
    }

    window.addEventListener('beforeunload', handleBeforeUnload);
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', handleBeforeUnload);
});
</script>

<template>
    <Head title="Profil Alumni - Tracer Study" />

    <div class="form-alumni min-h-screen bg-slate-50 pb-24 font-sans">
        <!-- Navigasi Utama Terpadu Alumni -->
        <Navbar :user="user" />

        <!-- Header Halaman Profil Alumni Bersih & Formal (Selaras Navbar max-w-7xl) -->
        <header class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-8 sm:pt-10 pb-6">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">
                    Profil & Riwayat Karier
                </h1>
                <p class="text-sm sm:text-base text-slate-500 mt-1.5">
                    Pemutakhiran data domisili, kontak, serta riwayat pekerjaan alumni.
                </p>
            </div>
        </header>

        <main id="profile-form-container" class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-20">
            <form @submit.prevent="submit(null, currentTabIndex === tabs.length - 1 ? '/alumni/kuesioner' : null)" autocomplete="off" class="bingkai-profil bg-white rounded-2xl shadow-xs border border-gray-200 relative transition-all duration-300">

                <!-- Sticky Stepper Navigation; offset mengikuti navbar satu atau dua baris. -->
                <div class="sticky top-[130px] lg:top-[82px] z-40">
                    <Stepper
                        :tabs="tabs"
                        :active-tab="activeTab"
                        :is-tab-completed="isTabCompleted"
                        :can-select-tab="canSelectTab"
                        @select-tab="switchTab"
                    />
                </div>

                <!-- ============================================================= -->
                <!-- KONTEN TAB FORM PROFIL -->
                <!-- Responsif mobile: tanpa bingkai luar pada layar kecil agar field input leluasa, sm:p-6 md:p-10 di desktop -->
                <!-- ============================================================= -->
                <div class="pt-4 pb-1 sm:p-6 md:p-10 sm:min-h-[500px]">
                    <!-- Tab 1: Identitas & Alamat Pribadi -->
                    <div v-show="activeTab === 'pribadi'">
                        <FormPribadi
                            :form="form"
                            :provinces="provinces"
                            :kabupatens="kabupatens"
                            :negaras="negaras"
                            :profileQuestionConfigs="profileQuestionConfigs"
                            :profileQuestions="profileQuestions"
                        />
                    </div>

                    <!-- Tab 2 & 3: Pekerjaan dan Jejaring memakai satu komponen; prop bagian menentukan kartu yang tampil -->
                    <div v-show="activeTab === 'karier' || activeTab === 'jejaring'">
                        <FormKarier
                            :bagian="activeTab"
                            :form="form"
                            :provinces="provinces"
                            :kabupatens="kabupatens"
                            :negaras="negaras"
                            :companies="companies"
                            :alumniData="alumniData"
                            :refOptions="refOptions"
                            :profileQuestions="profileQuestions"
                            :profileQuestionConfigs="profileQuestionConfigs"
                            :evaluasiAtasan="evaluasiAtasan"
                        />
                    </div>

                    <!-- Tab 4: Data Akademik & Yudisium -->
                    <div v-show="activeTab === 'akademik'">
                        <FormAkademik
                            :form="form"
                            :profileQuestionConfigs="profileQuestionConfigs"
                            :profileQuestions="profileQuestions"
                        />
                    </div>

                </div>

                <!-- Bottom Sticky / Action Bar: Navigasi Antar Tab & Tombol Simpan di Langkah Terakhir -->
                <!-- Responsif mobile: px-4 py-4 dan tombol w-full/sm:w-auto agar mudah ditekan di layar HP -->
                <div class="aksi-profil sm:px-6 md:px-10 py-4 sm:py-5 bg-gray-50/90 backdrop-blur-md rounded-b-[2rem] flex flex-row justify-between items-end sm:items-center gap-3 sm:gap-4 border-t border-gray-100">
                    <!-- Left: Navigasi Sebelumnya -->
                    <div class="flex items-center gap-3 shrink-0 justify-start">
                        <button
                            v-if="prevTab"
                            type="button"
                            @click="switchTab(prevTab.id)"
                            class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 text-xs sm:text-sm font-semibold transition-all flex items-center justify-center gap-1.5 shadow-2xs cursor-pointer"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
                            <span class="sm:hidden">Kembali</span>
                            <span class="hidden sm:inline truncate">Sebelumnya: {{ prevTab.name }}</span>
                        </button>
                        <span v-else class="text-xs text-gray-400 font-medium text-center sm:text-left w-full sm:w-auto">Langkah 1 dari {{ tabs.length }}</span>
                    </div>

                    <!-- Right: Alur Lanjut Antar Langkah (Tanpa Duplikasi Tombol Simpan) -->
                    <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 justify-end flex-col sm:flex-row">
                        <!-- Tombol Batalkan Perubahan (Muncul jika ada isian yang diubah) -->
                        <button
                            v-if="form.isDirty"
                            type="button"
                            @click="handleCancelChanges"
                            :disabled="form.processing"
                            class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-gray-300 hover:border-rose-300 bg-white hover:bg-rose-50 text-gray-700 hover:text-rose-700 text-xs sm:text-sm font-semibold transition-all cursor-pointer shadow-2xs text-center"
                        >
                            Batalkan Perubahan
                        </button>

                        <!-- Tombol Lanjut ke Langkah Berikutnya (Otomatis simpan jika ada isian yang diubah) -->
                        <button
                            v-if="nextTab"
                            type="button"
                            @click="form.isDirty ? submit(nextTab.id) : switchTab(nextTab.id, true)"
                            :disabled="form.processing"
                            class="w-full sm:w-auto px-5 sm:px-6 py-2.5 sm:py-3 bg-[#0D542B] hover:bg-[#08381c] text-white text-xs sm:text-sm font-extrabold rounded-xl shadow-xs transition-all flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
                        >
                            <span>{{ form.isDirty && form.processing ? 'Menyimpan...' : `Lanjut: ${nextTab.name}` }}</span>
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                        </button>

                        <!-- Tombol Utama di Langkah Terakhir: Simpan Seluruh Profil -->
                        <button
                            v-else
                            type="submit"
                            :disabled="form.processing"
                            class="w-full sm:w-auto px-4 sm:px-8 py-2.5 sm:py-3 whitespace-nowrap bg-[#0D542B] hover:bg-[#08381c] text-white text-xs sm:text-sm font-extrabold rounded-xl shadow-xs transition-all disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2 cursor-pointer"
                        >
                            <svg v-if="form.processing" class="animate-spin h-4 w-4 text-white shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                            <svg v-else class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Seluruh Profil' }}</span>
                        </button>
                    </div>
                </div>
            </form>
        </main>

        <!-- Popup Melayang Indikator Perubahan Belum Disimpan (Non-Intrusive Floating Bar) -->
        <!-- Responsif mobile: w-[calc(100%-1.5rem)] agar tidak menabrak tepi layar di HP -->
        <transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="transform translate-y-6 opacity-0"
            enter-to-class="transform translate-y-0 opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="transform translate-y-0 opacity-100"
            leave-to-class="transform translate-y-6 opacity-0"
        >
            <div
                v-if="form.isDirty"
                class="fixed bottom-4 sm:bottom-6 left-1/2 -translate-x-1/2 z-50 w-[calc(100%-1.5rem)] sm:w-[calc(100%-5rem)] max-w-xl pointer-events-none"
            >
                <div class="pointer-events-auto flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 sm:gap-4 rounded-2xl border border-[#0D542B]/30 bg-white p-3.5 sm:px-5 sm:py-3.5 text-gray-900 shadow-xl ring-1 ring-[#0D542B]/10">
                    <div class="min-w-0 flex-1 flex items-center gap-2.5 sm:gap-3">
                        <span class="h-2.5 w-2.5 rounded-full bg-[#0D542B] shrink-0"></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs sm:text-sm font-bold text-gray-900 truncate">
                                Perubahan Belum Disimpan
                            </p>
                            <p class="text-xs text-gray-500 truncate">
                                Ada isian yang diubah. Simpan perubahan atau batalkan.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0 justify-end">
                        <button
                            type="button"
                            @click="handleCancelChanges"
                            :disabled="form.processing"
                            class="rounded-xl border border-gray-300 hover:border-gray-400 bg-white hover:bg-gray-50 px-3 py-1.5 sm:px-3.5 sm:py-2 text-xs font-bold text-gray-700 transition-all cursor-pointer disabled:opacity-50"
                        >
                            Batalkan
                        </button>
                        <button
                            type="button"
                            @click="submit()"
                            :disabled="form.processing"
                            class="rounded-xl bg-[#0D542B] hover:bg-[#093d1f] px-3.5 py-1.5 sm:px-4 sm:py-2 text-xs font-bold text-white shadow-xs transition-all cursor-pointer disabled:opacity-50"
                        >
                            {{ form.processing ? 'Menyimpan...' : 'Simpan Sekarang' }}
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- Tombol Gulir Cepat (Caping Ke Atas / Ke Bawah) -->
        <!-- Responsif mobile: berjajar di pojok bawah agar tidak menutupi isian; naik jika floating bar tampil -->
        <div
            class="fixed right-3 sm:right-6 z-40 flex sm:flex-col gap-2"
            :class="form.isDirty ? 'bottom-36 sm:bottom-6' : 'bottom-3 sm:bottom-6'"
        >
            <button
                type="button"
                @click="scrollToTop"
                class="w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 shadow-md flex items-center justify-center transition-all hover:scale-105 active:scale-95 cursor-pointer"
                title="Gulir ke paling atas"
                aria-label="Gulir ke paling atas"
            >
                <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                </svg>
            </button>
            <button
                type="button"
                @click="scrollToBottom"
                class="w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 shadow-md flex items-center justify-center transition-all hover:scale-105 active:scale-95 cursor-pointer"
                title="Gulir ke paling bawah"
                aria-label="Gulir ke paling bawah"
            >
                <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </button>
        </div>
    </div>
</template>
