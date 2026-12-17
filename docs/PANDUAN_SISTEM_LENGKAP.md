# Panduan Sistem Lengkap — Tracer Study UKDW

Dokumen ini adalah peta belajar terpadu dari seluruh alur aplikasi **Tracer Study UKDW** (versi baseline sebelum penyelarasan 2026), mulai dari **routes**, **controller**, **service**, **model**, **database view**, **komponen Vue**, **rumus grafik**, hingga **Word Cloud**.

---

## 0. Ringkasan Alur Sistem Berurutan (Langkah 1, 2, 3, ...)

Agar mudah memahami urutan proses dari hulu ke hilir saat demo maupun pengujian, berikut peta alur utama sistem:

1. **Alur 1 — Persiapan Data Master & Akun**:
   - Pertama: Superadmin menyiapkan master Fakultas (`ref_fakultas`), Prodi (`ref_prodi`), Wilayah (`propinsi`, `kabupaten`, `ref_negara`), dan standar **UMP** (`ump`) per tahun.
   - Kedua: Data kelulusan (`data_akademik` & `yudisium`) disinkronkan menjadi akun pengguna (`users`) dan `biodata` awal alumni.
2. **Alur 2 — Login & Pengisian Data oleh Alumni**:
   - Pertama: Alumni login lewat `/login` (password bawaan tanggal lahir `DDMMYYYY`), lalu diarahkan ke `/change-password` jika `must_change_password = true`.
   - Kedua: Alumni melengkapi **Profil & Karier** (`/alumni/profile` — `FormPribadi`, `FormKarier`, `FormAkademik`), termasuk memilih atau mengajukan nama perusahaan dan mengisi data atasan.
   - Ketiga: Alumni mengisi **Kuesioner Universitas** (`/alumni/kuesioner`, dengan percabangan dinamis `F8`/`F504`) dan **Kuesioner Prodi** (`/alumni/kuesioner-prodi`).
   - Keempat: Alumni (atau Admin) mengirim **Undangan Evaluasi Atasan** ke email atasan langsung.
3. **Alur 3 — Evaluasi Atasan (Tanpa Login)**:
   - Pertama: Atasan membuka tautan bertoken (`/evaluasi-atasan/{token}`) dari email undangan.
   - Kedua: Atasan memeriksa info alumni & perusahaan, mengisi penilaian kompetensi, lalu mengirim formulir (token ditandai selesai agar tidak diisi ulang).
4. **Alur 4 — Sinkronisasi LinkedIn & Plotting (`Approve / Plot`)**:
   - Pertama: Admin (Superadmin / Fakultas / Prodi) memastikan URL LinkedIn alumni valid, lalu memicu scraping (mode `apify` live atau `mock_apify`).
   - Kedua: Hasil mentah disimpan sementara di tabel staging `linkedin_sync_results` (`scraped_data`, status `pending`) tanpa menimpa `biodata`.
   - Ketiga: Admin meninjau hasil di modal preview lalu menekan **Approve / Plot**: sistem memperbarui jabatan, bidang pekerjaan (`industry`), divisi, skills, experience, studi lanjut, serta menautkan perusahaan ke master atau membuat kandidat `Menunggu Verifikasi` dengan nilai awal `sektor` dari `industry`.
5. **Alur 5 — Verifikasi & Konsolidasi Perusahaan**:
   - Pertama: Perusahaan baru (dari input alumni, atasan, atau plotting LinkedIn) masuk daftar `Menunggu Verifikasi` di `/superadmin/perusahaan` (dan rute Prodi/Fakultas).
   - Kedua: Admin memeriksa panel **Referensi Hasil Scraping LinkedIn** (tautan halaman LinkedIn & cuplikan JSON) serta **Rekomendasi Master** berdasarkan skor kemiripan.
   - Ketiga: Admin memilih **Terima sebagai master resmi** (melengkapi lokasi *head office*), **Sinkronkan (`replaceCompany`)** ke master terverifikasi yang sudah ada (memindahkan relasi `biodata`, `evaluasi_atasan`, dan jawaban kuesioner `F5B%` saja tanpa menimpa data atasan `F2E1`–`F2E3`), atau **Tolak usulan**.
6. **Alur 6 — Monitoring Dashboard, Analitik Grafik, & Ekspor**:
   - Pertama: Pengelola memantau ringkasan pada `RoleDashboard` (Response Rate, Kelengkapan Gabungan, Populasi, Perusahaan Utama).
   - Kedua: Pengelola menganalisis 18+ indikator Grafik Universitas (`TracerAnalyticsService`), IKU S1 (`IkuS1AnalyticsService`: AEE & capaian berbobot), Grafik Prodi (`ProdiAnalyticsService`), dan Grafik Atasan (`AtasanAnalyticsService`), serta mengunduh laporan Excel/PDF.

---

## 1. Arsitektur Umum & Peran Pengguna

Aplikasi menggunakan arsitektur **Laravel + Inertia.js (Vue 3) + MySQL**:
- **Routing & Middleware**: `routes/web.php`
  - `auth` & `must_change_password`: wajib login dan wajib ganti password default bagi alumni baru (`UbahKataSandiController`).
  - `role:alumni | superadmin | admin_prodi | admin_fakultas | admin_biro3`: pembatasan akses per peran (`app/Http/Middleware/RoleMiddleware.php`).
- **6 Peran Utama**:
  1. **Alumni**: Mengisi profil (`FormPribadi`, `FormKarier`, `FormAkademik`), kuesioner universitas, kuesioner prodi, dan mengirim undangan evaluasi atasan.
  2. **Atasan / Tamu (Publik)**: Mengisi kuesioner evaluasi pengguna lulusan melalui *magic link* bertoken (`/evaluasi-atasan/{token}`).
  3. **Admin Prodi**: Audit alumni prodi sendiri, kelola kuesioner prodi, verifikasi perusahaan prodi, lihat analitik prodi & atasan.
  4. **Admin Fakultas**: Audit alumni lintas prodi dalam fakultasnya, verifikasi perusahaan fakultas, analitik universitas/prodi/atasan.
  5. **Admin Biro 3**: Monitoring seluruh alumni universitas (*read-only* pada profil), analitik universitas (GU) dan atasan (GA), akses direktori & export (tanpa rute mutasi LinkedIn maupun analitik prodi).
  6. **Super Admin**: Kendali penuh seluruh alumni, manajemen akun, master wilayah & UMP, master kuesioner universitas/prodi/atasan, verifikasi & konsolidasi perusahaan (termasuk pada entitas terverifikasi), sinkronisasi LinkedIn, dan log aktivitas.

---

## 2. Alur LinkedIn End-to-End (URL → Mock/Apify → Staging → Plotting)

### 2.1 Ringkasan Alur
1. **Input / Update URL LinkedIn Alumni**
   - Route per peran (`routes/web.php`):
     - Super Admin: `PATCH /superadmin/linkedin-sync/{id}/url`
     - Admin Fakultas: `PATCH /fakultas/linkedin-sync/{id}/url`
     - Admin Prodi: `PATCH /prodi/linkedin-sync/{id}/url`
     - *(Catatan: **Admin Biro 3 tidak memiliki route `linkedin-sync`**; Biro 3 hanya melihat hasil LinkedIn secara read-only di detail alumni).*
   - Controller: `app/Http/Controllers/Shared/LinkedInSyncController.php` → `updateUrl()`.
   - Validasi format URL menggunakan `ApifyLinkedInProvider::isValidLinkedInUrl($linkedinUrl)` dan disimpan ke `biodata.linkedin_url`.
2. **Penarikan Data (Single Sync vs Batch Sync)**
   - Route: `POST /{superadmin|fakultas|prodi}/linkedin-sync/{id}` → `LinkedInSyncController::syncSingle()` (dan `POST .../linkedin-sync/batch` → `syncBatch()`).
   - Pemilihan provider diatur oleh `config('linkedin.provider')` / `config('services.linkedin.provider')`:
     - **`mock_apify`** → `app/Services/LinkedIn/Providers/MockApifyLinkedInProvider.php`
       Membaca dataset JSON lokal di `storage/app/mock/apify` (berdasarkan handle URL profil) tanpa akses internet, lalu memprosesnya dengan normalizer Apify yang sama.
     - **`apify`** → `app/Services/LinkedIn/Providers/ApifyLinkedInProvider.php`
       Memanggil Apify Actor (`harvestapi/linkedin-profile-scraper`) dengan header `Authorization: Bearer {token}` dari `config('services.apify.api_token')`. Bulk sync (`syncBatch`) otomatis diblokir pada mode `apify` & `mock_apify` demi keamanan biaya (*cost safety*: 1 klik = 1 request).
     - **`api` / `mock`** (jalur provider standar/legacy) → `ApiLinkedInProvider.php` / `MockLinkedInProvider.php` melalui `LinkedInProfileService.php` (juga dapat dijalankan lewat job antrean `app/Jobs/ScrapeLinkedInProfileJob.php`).
3. **Penjelasan Struktur Folder `app/Services/LinkedIn/`**
   - `Contracts/LinkedInProfileProvider.php`: Interface kontrak standar untuk semua provider LinkedIn.
   - `DTOs/LinkedInProfile.php` & `DTOs/LinkedInPosition.php`: *Data Transfer Object* (cetakan objek terstruktur untuk profil & riwayat posisi kerja hasil tarikan provider `api`/`mock` agar seragam sebelum masuk ke mapper).
   - `Exceptions/LinkedInProfileNotFoundException.php` & `LinkedInSyncException.php`: Exception khusus untuk membedakan profil tidak ditemukan/privat vs error koneksi/API.
   - `Mappers/LinkedInProfileMapper.php`: Penerjemah payload LinkedIn ke kolom `biodata`, `perusahaan`, `skills`, `experience`, dan wilayah.
   - `Providers/`: Implementasi 4 provider (`ApifyLinkedInProvider`, `MockApifyLinkedInProvider`, `ApiLinkedInProvider`, `MockLinkedInProvider`).
   - `LinkedInProfileService.php`: Orkestrator pemanggilan provider pada mode `api`/`mock` dan batch job.
3. **Penyimpanan Staging (`linkedin_sync_results`)**
   - Hasil scraping disimpan sebagai record staging di tabel `linkedin_sync_results` dengan `status = 'pending'`, kolom `scraped_data` (JSON asli), serta snapshot ringkas (`headline`, `posisi_saat_ini`, `nama_perusahaan`, `skills`, `experience`, dll.).
   - Data utama `biodata` dan `perusahaan` **belum diubah** sampai admin menekan **Approve / Plot**.
4. **Preview, Trace Mapping, & Plotting (`Approve` / `Plot Again` / `Reject`)**
   - **Database View Pembanding**: `v_alumni_linkedin_plot` (`database/migrations/2026_09_02_000002_create_v_alumni_linkedin_plot_view.php`) membandingkan data aktif di `biodata` dengan hasil staging terbaru.
   - **Service & Method Utama**:
     - `LinkedinSyncResult::getPreviewData()` (`app/Models/LinkedinSyncResult.php`): mengekstrak & menormalisasi JSON mentah `scraped_data` menjadi payload preview terstruktur.
     - `LinkedinTraceHelper::buildTraceMapping()` (`app/Services/Alumni/LinkedinTraceHelper.php`): menyusun ringkasan perbandingan sebelum/sesudah untuk modal preview.
     - `LinkedInProfileMapper` (`app/Services/LinkedIn/Mappers/LinkedInProfileMapper.php`): `determineCurrentPosition()` (memilih posisi aktif `endDate == null` terbaru, atau posisi terakhir jika tidak ada yang aktif), `resolveCompany()` & `findOrCreateCompany()`.
   - **Pemetaan Field Raw JSON Apify (`scraped_data`) -> Kolom Target**:
     | Raw JSON Apify (`scraped_data`) | Output `getPreviewData()` | Target di `biodata` / `perusahaan` (via `approveResult()`) |
     |---|---|---|
     | `currentPosition[]` / `experience[]` (`position` / `title` / `jobTitle` / `role`) | `current_job` | `biodata.posisi_jabatan` (jika `tipe_pekerjaan = 'pekerja'`) atau `biodata.posisi_wiraswasta` (`'wirausaha'`) |
     | `currentPosition[]` / `experience[]` (`companyName` / `company` / `name`) | `current_company` | Dicocokkan/ditautkan ke `perusahaan.id` -> `biodata.perusahaan_id` (kandidat baru berstatus `Menunggu Verifikasi`) |
     | `industry` / `companyIndustry` | `industry` / `bidang_pekerjaan` | `biodata.bidang_pekerjaan` & nilai awal `perusahaan.sektor` (untuk kandidat baru) |
     | `division` / `department` / `departmentName` / `unit` / `team` | `current_divisi` | `biodata.divisi` |
     | `skills[]` (`name` / `title` / `skill`, maks 15 item) | `skills` | `biodata.skills` (string dipisah koma) |
     | `currentPosition[]` + `experience[]` (lengkap) | `experiences` / `experience` | `biodata.experience` (digabung via `formatExperienceHistory()` & `appendExperienceHistory()`) |
     | `education[]` (`degree`, `school`, `field_of_study`) | `further_study` / `education` | `biodata.pendidikan_tingkat`, `biodata.perguruan_tinggi`, `biodata.pendidikan_prodi` |
     | `publicIdentifier` / regex URL | `handle` | `biodata.linkedin_username` |
     | `profilePicture` / `photo` / `li_profile_image_url` | `profile_picture` | `biodata.foto` (diunduh ke `public/uploads/profile/` pada mode live) |
     *(Kebijakan integritas: data identitas/kontak/domisili pribadi alumni dan alamat head office perusahaan terverifikasi tidak pernah ditimpa oleh scraping).*
   - **Aksi Admin (`LinkedInSyncController.php`) & Audit Log (`log_activities.action`)**:
     - `PATCH .../linkedin-sync/{id}/url` → `updateUrl()` (log: `linkedin_url_updated`)
     - `POST .../linkedin-sync/{id}` → `syncSingle()` (log: `linkedin_sync_apify`)
     - `GET .../linkedin-sync/results/{id}` → `showResult()` (preview modal review)
     - `POST .../linkedin-sync/results/{id}/approve` → `approveResult()` (log: `linkedin_sync_approved`)
     - `POST .../linkedin-sync/results/{id}/plot-again` → `plotAgain()` (memanggil `approveResult()` dengan flag `plot_ulang = true`, log: `linkedin_sync_replotted`)
     - `POST .../linkedin-sync/results/{id}/reject` → `rejectResult()` (status `rejected`, `biodata` tidak diubah, log: `linkedin_sync_rejected`)
     - `GET .../linkedin-sync/alumni/{id}/history` → `history()` (riwayat 10 tarikan terakhir)
     - `POST .../linkedin-sync/batch` → `syncBatch()` (hanya mode `api`/`mock`; diblokir pada `apify`/`mock_apify`)
   - **Kenapa Pakai Staging & Anti-Duplikasi `resolveCompany()`**:
     - Data hasil scraping disimpan dulu di `linkedin_sync_results` (status `pending`) dan **belum menimpa `biodata`** agar admin dapat meninjau akurasi data serta mencegah data profil/perusahaan yang sudah terverifikasi tertimpa secara otomatis.
     - Saat admin menekan Approve/Plot, `LinkedInProfileMapper::resolveCompany()` mencocokkan nama perusahaan (`LOWER(TRIM(nama_perusahaan))`) ke tabel `perusahaan`—termasuk kandidat yang masih berstatus `Menunggu Verifikasi`. Jika 2 alumni bekerja di perusahaan baru yang sama, Alumni 2 otomatis ditautkan ke record `Menunggu Verifikasi` yang sama (`created = false`), sehingga tidak tercipta baris perusahaan kembar dan admin cukup memverifikasi satu kali.

---

## 3. Alur Profil Alumni, Pengajuan Perusahaan, Replace, & Verifikasi

### 3.1 Pengisian Profil Alumni
- **Routes**:
  - `GET /alumni/profile` → `app/Http/Controllers/Alumni/Profil/ProfilController.php` (`tampilkanHalamanProfil()`)
  - `POST /alumni/profile` → `app/Http/Controllers/Alumni/Profil/SimpanProfilController.php` (`simpanPerubahanProfil()`)
- **Komponen Frontend**: `resources/js/Pages/Alumni/Profil/Index.vue` yang memuat:
  - `FormPribadi.vue` (identitas, kontak, alamat domisili)
  - `FormKarier.vue` (status pekerjaan, posisi, bidang, divisi, gaji, studi lanjut, perusahaan, data atasan)
  - `FormAkademik.vue` (data akademik & yudisium *read-only*)
- **Sinkronisasi Otomatis ke Kuesioner**:
  - Setiap simpan profil memanggil `KuesionerSyncService::syncProfileResponses($biodata)` (`app/Services/Kuesioner/KuesionerSyncService.php`) agar jawaban yang melekat di profil (`F8`, `F1101`, `F505`, `F18*`, dll.) tersinkron otomatis ke `kuesioner_jawaban`.
  - Database View `v_alumni_kuesioner_autofill` (`2026_09_02_000001_create_v_alumni_kuesioner_autofill_view.php`) menyediakan data *autofill* antara `biodata` dan `kuesioner_jawaban`.
- **Update Profil oleh Admin**: `app/Services/Alumni/AdminAlumniProfileService.php` (`buildFormData()` & `updateProfile()`), dipakai oleh Super Admin, Admin Fakultas, dan Admin Prodi via `TabProfil.vue`.

### 3.2 Pengajuan, Verifikasi, & Auto-Replace Perusahaan
- **Dari Sisi Alumni** (`SimpanProfilController.php`):
  - `POST /alumni/company` → `tambahPerusahaanBaru()` (membuat kandidat perusahaan dengan `status_verifikasi = 'Menunggu Verifikasi'`).
  - `POST /alumni/company/request-update` → `usulkanPembaruanPerusahaan()` (mengusulkan pembaruan data head office perusahaan; disimpan sebagai antrean di `log_activities` dengan `action = 'REQUEST_UPDATE_PERUSAHAAN'` dan `new_values->status = 'pending'`).
- **Dari Sisi Admin (Super Admin / Fakultas / Prodi)**:
  - Controller: `VerifikasiPerusahaanSuperAdminController.php`, `VerifikasiPerusahaanFakultasController.php`, `VerifikasiPerusahaanProdiController.php`.
  - Halaman Vue: `resources/js/Pages/SuperAdmin/Perusahaan/Index.vue`.
- **Algoritma Kemiripan, Auto-Replace, & Persetujuan Usulan** (`app/Services/Perusahaan/PerusahaanVerificationService.php`):
  - `getSimilarRecommendations()`: *Rule-Based Multi-level String Similarity Matching & Geographic Scoring* (normalisasi badan hukum `PT/CV/Yayasan`, exact & akronim match, substring, irisan token kata `array_intersect()`, `similar_text()` berbasis algoritma Ratcliff/Obershelp untuk deteksi typo, serta bonus kecocokan kota `+20` / provinsi `+10`) menghasilkan rekomendasi master `Terverifikasi`. Untuk **Super Admin**, perbandingan juga aktif antar sesama master `Terverifikasi` (selain dirinya sendiri) untuk kebutuhan konsolidasi/deduplikasi data master.
  - `replaceCompany($pendingCompany, $verifiedCompany)` (**Auto-Replace**, log: `GANTI_PERUSAHAAN_MASTER`): Memindahkan seluruh relasi `biodata.perusahaan_id`, `evaluasi_atasan.perusahaan_id`, serta `kuesioner_jawaban` (`F5B%` dan nama perusahaan) dari perusahaan kandidat (`pending` maupun master duplikat) ke perusahaan master terverifikasi, lalu menghapus kandidat duplikat secara atomik.
  - `approveUpdateRequest()` (log: `APPROVE_UPDATE_PERUSAHAAN`): Menimpa field master `perusahaan` dari usulan `REQUEST_UPDATE_PERUSAHAAN` yang dipilih admin dan menandai log `approved`.
  - `rejectUpdateRequest()` (log: `REJECT_UPDATE_PERUSAHAAN`): Menolak usulan pembaruan (`status = 'rejected'`) tanpa mengubah data master.
  - `verifyDirectly()` (log: `ACC_VERIFIKASI_PERUSAHAAN`), `updateAndVerify()` (log: `UPDATE_VERIFIKASI_PERUSAHAAN`), `rejectCompany()` (log: `REJECT_PERUSAHAAN`): Verifikasi langsung, edit-lalu-verifikasi, atau penolakan kandidat perusahaan baru. Saat `rejectCompany()` dijalankan, tautan `biodata.perusahaan_id` otomatis dilepas (`null`) agar perusahaan yang ditolak tidak terus tertahan di profil alumni (sementara jejak `created_by_user_id` tetap tersimpan untuk kolom *Pengaju Usulan*).
  - `cleanupAbandonedPendingCompany()`: Otomatis menghapus kandidat `Menunggu Verifikasi` yang sudah tidak lagi direferensikan oleh `biodata`, `atasan`, maupun `evaluasi_atasan` mana pun ketika alumni berganti perusahaan atau diplotting via LinkedIn (`SimpanProfilController.php` & `LinkedInSyncController.php`). Daftar dropdown di `ProfilController.php` juga hanya menampilkan `Terverifikasi` serta `Menunggu Verifikasi` milik pengaju sendiri (tidak menampilkan `Ditolak`), dan modal *Daftar Alumni Bekerja* di `Perusahaan/Index.vue` hanya menampilkan alumni dengan `biodata.perusahaan_id` aktif (tanpa fallback `creator`).

---

## 4. Alur Kuesioner (Universitas & Prodi) & Perhitungan Kelengkapan

### 4.1 Pengisian oleh Alumni
- **Kuesioner Universitas**:
  - `GET /alumni/kuesioner` → `app/Http/Controllers/Alumni/Kuesioner/KuesionerController.php`
  - `POST /alumni/kuesioner` → `app/Http/Controllers/Alumni/Kuesioner/SimpanJawabanController.php`
  - Komponen Vue: `resources/js/Pages/Alumni/Kuesioner.vue`, `KartuPertanyaan.vue`, `TabelF2.vue` (metode pembelajaran `F21`–`F37`), `TabelF17.vue` (kompetensi lulusan `F17a`/`F17b`).
  - **Pembatasan Pipeline Lamaran (`F6 >= F7 >= F7A`)**:
    - **Frontend (`resources/js/Pages/Alumni/Kuesioner.vue`)**: `getMaxNumberForQuestion()` membatasi atribut `max` input angka (`F7 <= F6`, `F7A <= F7`), `watch(...)` otomatis menyesuaikan nilai jika `F6`/`F7` diturunkan, dan `handleNextOrSubmit()` menampilkan peringatan SweetAlert jika tidak konsisten.
    - **Backend (`app/Http/Controllers/Alumni/Kuesioner/SimpanJawabanController.php`, baris 108–133)**: Memvalidasi ulang di server dan menolak penyimpanan (`withErrors`) jika `F7 > F6` atau `F7A > F7`.
  - Helper Parsing: `F3AnswerParser.php` (memecah jawaban `radio_input` `F3`/`F301` menjadi pilihan + jumlah bulan).
- **Kuesioner Prodi**:
  - `GET /alumni/kuesioner-prodi` & `POST /alumni/kuesioner-prodi` → `KuesionerProdiController.php` (`KuesionerProdi.vue`, `KartuPertanyaanProdi.vue`).
- **Penguncian Tombol Next & Stepper Antar-Section (`Kuesioner.vue` & `KuesionerProdi.vue`)**:
  - Setiap penempatan soal memiliki flag wajib di `kuesioner_section_pertanyaan.wajib` (`is_required`).
  - `isQuestionAnswered(q)`: memeriksa apakah pertanyaan sudah terisi.
  - `isSectionPassable(section)`: menyaring soal yang tampil (`isQuestionVisible`) dan wajib (`q.is_required`), lalu memastikan `requiredQuestions.every(q => isQuestionAnswered(q))`.
  - `canSelectSection(index)`: mengunci tab stepper agar section ke-`index` baru bisa dibuka jika semua section sebelumnya sudah lolos `isSectionPassable()`.
  - `handleNextOrSubmit()`: saat tombol **Selanjutnya** diklik, menahan perpindahan section dan memanggil `notifyIncompleteSection()` jika `!isSectionPassable(currentSection.value)`.
- **Manajemen Instrumen & Proteksi Kanonik**:
  - Kuesioner Universitas: `DaftarPertanyaanController.php`, `SimpanPertanyaanController.php`, `KelolaOpsiController.php`, `KelolaSectionController.php`, `KelolaKuesionerController.php`.
  - Kuesioner Prodi: `Shared/Kuesioner/KelolaKuesionerProdiController.php` & `AdminProdi/KelolaPertanyaan/KelolaSectionProdiController.php`.
  - **Proteksi Kode Kanonik**: `app/Services/Kuesioner/CanonicalQuestionRegistry.php` menjaga agar kode baku DIKTI (`F8`, `F14`, `F15`, `F17*`, `F21`–`F37`, `BIO_*`, `EVA_*`) tidak dapat diubah kodenya atau dihapus.

### 4.2 Perhitungan Status & Persentase Kelengkapan
- **Service PHP (`app/Services/Kuesioner/KelengkapanTracerService.php`)**:
  - `evaluasiProfil($biodata)`: Mengevaluasi kelengkapan kolom wajib profil sesuai status pekerjaan.
  - `evaluasiKuesionerWajib($biodata)`: Mengevaluasi butir wajib (`wajib = 1`) di luar butir yang dilewati oleh percabangan `F8` (`getSkippedQuestionCodes()`).
  - `evaluasiKelengkapanTotal($biodata)`: Menggabungkan kelengkapan profil + kuesioner universitas.
- **Database Views (untuk tabel direktori & analitik cepat)**:
  - `v_alumni_profile_summary` (`2026_09_02_000003`)
  - `v_alumni_tracer_univ_status` (`2026_09_02_000005`)
  - `v_alumni_tracer_prodi_status` (`2026_09_02_000004`)
  - `v_alumni_audit_rekap` (`2026_09_02_000006`) → menggabungkan profil, univ, dan prodi (`is_complete_total = 1` jika ketiganya lengkap).

---

## 5. Alur Evaluasi Atasan (Pengguna Lulusan)

1. **Pengiriman Undangan & Pembuatan Token**
   - Route: `POST /alumni/kirim-email-atasan` → `SimpanProfilController::kirimEmailAtasan()`.
   - Membuat/memperbarui baris pada tabel `evaluasi_atasan` dengan `token = Str::random(40)` (40 karakter acak sebagai *magic link*).
2. **Pengisian Form Publik oleh Atasan**
   - Routes (tanpa login, dilindungi `throttle` & CSRF):
     - `GET /evaluasi-atasan` → halaman panduan/info (`EvaluasiAtasanController::index()`).
     - `GET /evaluasi-atasan/{token}` → `EvaluasiAtasanController::show()` (komponen `resources/js/Pages/Public/EvaluasiAtasanForm.vue`).
     - `POST /evaluasi-atasan/{token}` → `EvaluasiAtasanController::store()` (dijalankan di dalam `DB::transaction`, menyimpan jawaban ke `kuesioner_jawaban` dengan `responden_type = 'atasan'`, memperbarui kontak atasan jika diubah, serta mengunci `evaluasi_atasan.is_submitted = true` dan `submitted_at`).
3. **Pengelolaan & Analitik Atasan**
   - Kelola instrumen evaluasi atasan: `SuperAdmin/KelolaEvaluasiAtasanController.php` + export `EvaluasiAtasanExcelExporter.php`.
   - Direktori daftar atasan: `Shared/DataAtasan/DaftarAtasanController.php` (`AtasanDirectoryQueryService.php`).
   - Grafik evaluasi atasan: `Shared/Analytics/AtasanAnalyticsController.php` (`AtasanAnalyticsService.php` & `GrafikAtasan.vue`).

---

## 6. Direktori Alumni, Pencarian, Pemecahan Skills, & Export Excel

### 6.1 Alur Pencarian & Filter Multi-Dimensi (Langkah 1–3)
1. **Langkah 1 — Cakupan Role & Sumber Data**:
   - `app/Services/Alumni/AlumniDirectoryQueryService.php` (`getDirectoryData()`) membaca view `v_alumni_audit_rekap` dan otomatis membatasi scope sesuai role (`superadmin`/`admin_biro3` seluruh universitas, `admin_fakultas` lintas prodi dalam fakultas, `admin_prodi` prodi sendiri).
2. **Langkah 2 — Cascading Dependent Filter**:
   - Pilihan filter (`skills`, `head_office`, `bidang`, `unit`) disaring secara dinamis mengikuti `tahun` dan `kode_prodi` yang sedang dipilih, dan otomatis di-reset jika kombinasi nilai menjadi tidak valid.
   - **Pencarian (`search`)**: mencocokkan teks pada `nim` dan `nama` alumni.
   - **Filter wilayah**: mendukung `kode_negara`, `kode_provinsi` (termasuk opsi khusus `LUAR_NEGERI`), dan `kode_kabupaten`.
3. **Langkah 3 — Pemecahan & Normalisasi `skills` (`normalizeSkills()`)**:
   - Pada database, keahlian alumni disimpan sebagai string teks di `biodata.skills` (mis. `"Analisis Data, Manajemen Risiko, Business Analysis"`).
   - `AlumniDirectoryQueryService::normalizeSkills()` memecah string tersebut menjadi array item skill yang bersih (`skills_list`) untuk ditampilkan sebagai daftar tag per alumni serta dikumpulkan menjadi daftar unik `availableSkills` di dropdown filter.
   - Saat admin memilih salah satu skill di filter, query menyaring alumni dengan pencocokan `LIKE '%skill%'`.

### 6.2 Komponen UI & Export Excel
- **Komponen UI**: `resources/js/Pages/Alumni/Components/AlumniDirectoryShared.vue` & `AlumniDetailShared.vue` (dipakai bersama oleh Superadmin, Biro 3, Fakultas, dan Prodi, lengkap dengan `FloatingTableScroll.vue` untuk geser horizontal tabel).
- **Export Excel**:
  - `AlumniTracerExcelExporter.php` (direktori alumni universitas)
  - `AlumniProdiMultiSheetExcelExporter.php` (export multi-sheet per prodi)
  - `ResponseRateExcelExporter.php` (export rincian response rate berdasarkan `ref_prodi.kode_prodi`)
  - `EvaluasiAtasanExcelExporter.php` (export hasil evaluasi atasan)

---

## 6A. Pengisian Profil, Kuesioner, Autosync Jawaban, & Bank Soal

### 6A.1 Alur Pengisian Profil & Autosync ke Kuesioner (`SimpanProfilController` & `KuesionerSyncService`)
1. **Langkah 1 — Pengisian Form Profil (`/alumni/profile`)**:
   - Alumni mengisi `FormPribadi` (kontak & domisili), `FormKarier` (status kerja, posisi, perusahaan, atasan, gaji), dan `FormAkademik`.
   - Pada `SimpanProfilController.php` (dan `AdminAlumniProfileService.php`), berlaku aturan saling eksklusif: memilih `Pekerja` otomatis mengosongkan `posisi_wiraswasta`, memilih `Wiraswasta` mengosongkan `posisi_jabatan`, dan memilih status non-kerja mengosongkan seluruh atribut pekerjaan/perusahaan/gaji.
   - Pada floating bar admin (`TabProfil.vue`), tersedia tombol **Batalkan** di sebelah **Simpan Sekarang** untuk mengembalikan isian ke data awal.
2. **Langkah 2 — Autosync Profil → `kuesioner_jawaban` (`KuesionerSyncService::syncProfileResponses()`)**:
   - Setiap kali profil disimpan, `KuesionerSyncService` otomatis menyinkronkan field kanonik profil (`F1`, `F2A`–`F2H`, `F5A1`–`F5D`, `F505`, `F8`, `F11`, dll.) ke tabel `kuesioner_jawaban` agar alumni tidak perlu mengisi ulang data yang sama di kuesioner.
3. **Langkah 3 — Pengisian Kuesioner & Nominal Gaji (`SimpanJawabanController`)**:
   - Kuesioner universitas (`/alumni/kuesioner`) dan prodi (`/alumni/kuesioner-prodi`) membaca aturan percabangan `jump_to` (mis. `F8` dan `F504`) secara dinamis.
   - Input tipe `multiple_number` (`F505` / `F13`) menyimpan nominal Rupiah apa adanya (tanpa pengalian otomatis `* 1000`).
   - Persentase kelengkapan dihitung terpusat oleh `KelengkapanTracerService` (`evaluasiProfil()`, `evaluasiKuesionerWajib()`, dan `evaluasiKuesionerProdi()`).

### 6A.2 Bank Soal & Manajemen Kuesioner (`KelolaPertanyaanController` & `ProdiKuesionerController`)
1. **Bank Soal Terpusat (`kuesioner_pertanyaan`)**:
   - Pertanyaan disimpan terpisah dari penempatannya di `kuesioner_section_pertanyaan`. Satu butir pertanyaan dari Bank Soal dapat disematkan ulang ke beberapa bagian/kuesioner (universitas, prodi, maupun evaluasi atasan) serta diatur lokasi tampilnya (`tampil_di`: `kuesioner`, `profil`, atau `both`).
2. **Proteksi Kode Kanonik (`CanonicalQuestionRegistry`)**:
   - Kode pertanyaan standar Dikti/profil (`F1`–`F27`, `BIO_*`) dilindungi agar tidak dapat diubah kodenya atau dihapus secara tidak sengaja, sedangkan teks label dan opsi tetap dapat dikelola.
3. **Pemisahan Peran Tabel & Konsistensi Analitik (*Single Source of Truth*)**:
   - Tabel `kuesioner_pertanyaan` berperan murni sebagai Master/Bank Pertanyaan (sehingga tidak memiliki kolom `univ` atau `profil`). Penanda instrumen (`univ`, `prodi`, `atasan`) berada pada `kuesioner_section.target`, sedangkan lokasi tampil (`kuesioner`, `profil`, `both`, `hidden`) dan langkahnya (`profil_step`) berada pada `kuesioner_section_pertanyaan`.
   - Asal pembuat pertanyaan di Bank Soal dibaca dari `kuesioner_pertanyaan.pemilik_kode_prodi` (atau `EVA_` / `target = 'atasan'`), sedangkan pemakaiannya lintas prodi/universitas dibaca dari relasi `kuesioner_section_pertanyaan` -> `kuesioner_section`.
   - Data Profil (status kerja `F8`, masa tunggu `F504`/`F502`/`F506`, gaji `F505`) disinkronkan ke `kuesioner_jawaban` menggunakan kode kanonik yang sama sehingga Grafik Analitik & IKU 1 selalu membaca satu sumber kebenaran tanpa data ganda.
4. **Penghapusan Aman & Perlindungan `ON DELETE CASCADE`**:
   - Saat admin/SuperAdmin menghapus pertanyaan dari UI (`KelolaKuesionerProdiController::destroyQuestion()` atau `SimpanPertanyaanController::destroy()`), sistem terlebih dahulu menghapus penempatannya di `kuesioner_section_pertanyaan` sehingga pertanyaan langsung hilang dari UI & form alumni.
   - Master di `kuesioner_pertanyaan` (beserta `kuesioner_opsi`) **hanya dihapus permanen** jika milik prodi tersebut, **tidak sedang dipakai di section/prodi lain**, dan **belum memiliki jawaban alumni** di `kuesioner_jawaban` (`answersCount === 0`). Jika sudah ada jawaban atau masih dipakai tempat lain, master tetap dipertahankan agar riwayat jawaban alumni tidak ikut terhapus oleh foreign key `ON DELETE CASCADE`. Dialog konfirmasi dan flash message di `ProdiKuesionerIndex.vue` dan `SuperAdmin/Pertanyaan/Index.vue` membedakan kedua kondisi ini secara eksplisit.
5. **Auto-Kode Global & Validasi Anti-Timpa (`storeQuestion()`)**:
   - Form tambah pertanyaan baru di `ProdiKuesionerIndex.vue` menerima `allQuestionCodes` dari seluruh `kuesioner_pertanyaan` agar kode otomatis (`P{n}`) langsung melompati kode yang sudah ada di database (termasuk yang tidak *reusable* atau sudah dilepas namun masih punya jawaban).
   - `KelolaKuesionerProdiController::storeQuestion()` menolak kode pertanyaan baru jika sudah ada di database dan telah memiliki jawaban alumni atau dimiliki oleh prodi lain (`ValidationException` pada field `code`), sehingga tidak diam-diam menimpa pertanyaan lama.

### 6A.3 Master Wilayah, UMP, & Sinkronisasi Akun
- **Master Wilayah & UMP (`MasterWilayahController`)**:
  - Mengelola master `propinsi` (`kode_provinsi`), `kabupaten` (`kode_kabupaten`), `ref_negara` (`kode_negara`), serta standar **UMP** (`ump` / `ref_ump`) per provinsi & tahun (sumber awal dari `database/data/ump_2026.csv`, mendukung salin data UMP antartahun).
  - Pada analitik gaji (`v_analytics_salary_ump`) dan IKU S1 (`v_iku_s1_lulusan`), pembanding `1,2 × UMP` selalu mengacu pada `perusahaan.kode_provinsi` (lokasi perusahaan), bukan domisili pribadi alumni.
- **Manajemen & Sinkronisasi Akun (`ManajemenAkunController`, `AccountSyncController`)**:
  - Mengelola role pengguna (`superadmin`, `admin_biro3`, `admin_fakultas`, `admin_prodi`, `alumni`) serta menyinkronkan data kelulusan `data_akademik`/`yudisium` menjadi akun `users` dan `biodata` awal.

---

## 7. Grafik Analitik, Warna, Komponen Vue, Sumber Database, & Rumus Detail

### 7.1 Komponen Inti & Tempat Edit Warna Grafik
Seluruh grafik dibangun menggunakan **Apache ECharts** melalui komponen bersama di `resources/js/components/analytics/`:
- **`analyticsChartOptions.js`** — *Pusat palet warna & factory ECharts*:
  - `analyticsColors`:
    - `green`: `#0D542B` (hijau utama UKDW), `greenMid`: `#2F7D4A`, `greenSoft`: `#78B18B`, `greenPale`: `#B7D7C0`, `greenMist`: `#DCEBE0`
    - `text`: `#334155`, `textStrong`: `#0F172A`, `grid`: `rgba(13, 84, 43, 0.14)`, `axis`: `rgba(13, 84, 43, 0.36)`
  - `responseRatePalette`: `['#0D542B', '#94A3B8']` (hijau untuk terpenuhi/sudah mengisi, slate untuk belum mengisi).
  - `analyticsScalePalette` (Skala Likert 1–5):
    - `1` (`#B91C1C` Merah — Tidak Sama Sekali / Sangat Rendah)
    - `2` (`#EA580C` Oranye — Kurang)
    - `3` (`#FACC15` Kuning Emas — Cukup Besar / Sedang)
    - `4` (`#5EBA7D` Hijau Muda — Besar / Baik)
    - `5` (`#1E6B37` Hijau Tua — Sangat Besar / Sangat Baik)
- **`AnalyticsEChart.vue`**: Wrapper komponen Apache ECharts (rendering SVG/Canvas responsif + event klik batang/segmen untuk drill-down).
- **`AnalyticsTabbedContainer.vue`**: Kerangka tab switcher (`Grafik | Data | Ringkasan`), tabel drill-down inline, serta tombol export PDF (`analyticsPdfExporter.js`).
- **`AnalyticsChartsPanel.vue`**: Panel pengatur daftar indikator grafik.
- **`AnalyticsMap.vue`**: Peta geografis interaktif (MapLibre GL) untuk sebaran lokasi kerja alumni.
- **`AnalyticsWordCloud.vue`**: Komponen SVG Word Cloud interaktif.

> **Cara mengedit warna grafik**:
> - Untuk mengubah warna **global** semua grafik, ubah konstanta di `resources/js/components/analytics/analyticsChartOptions.js`.
> - Untuk mengubah warna **khusus 1 indikator** (misal warna batang, garis target, heatmap, atau badge status), edit file Vue indikator terkait di `resources/js/components/analytics/categories/XX_NamaIndikator.vue`.

### 7.2 Rincian Lengkap 18 Indikator Dropdown Grafik Universitas (`GrafikUniv.vue`)
- **Controller**: `app/Http/Controllers/Shared/Analytics/TracerAnalyticsController.php`
- **Service**: `app/Services/Analytics/TracerAnalyticsService.php` & `app/Services/Analytics/IkuS1AnalyticsService.php`
- **Halaman Vue**: `resources/js/Pages/Shared/Analytics/GrafikUniv.vue` (urutan nomor `1`–`18` mengikuti `mandatoryChartKeys` pada dropdown UI).

| No (UI) | Judul di Frontend (`GrafikUniv.vue`) | `chartKey` | Komponen Vue (`categories/`) | Method Service | Sumber Tabel / View & Kolom | Rumus Perhitungan Persis |
|---|---|---|---|---|---|---|
| 01 | Response rate universitas | `response_rate` | `01_ResponseRate.vue` | `TracerAnalyticsService::build()` / `responseByProdi()` | `v_analytics_population`, `v_analytics_response_rate` (`biodata`, `data_akademik`, `kuesioner_jawaban`, `kuesioner`) | `Response Rate (%) = (t / N) × 100%`; `Target Slovin = ceil(N / (1 + N × e²))` (`e = 0.023`) |
| 02 | Angka Efisiensi Edukasi S1 | `iku_s1_aee` | `19_IkuS1Aee.vue` | `IkuS1AnalyticsService::buildAeeChart()` | `v_iku_s1_aee` (`data_akademik`, `ref_prodi`, `biodata`) | `AEE = (Lulusan S1 Tepat Waktu <= 4 thn / Seluruh Lulusan S1 Eligible) × 100%` |
| 03 | Lulusan S1 bekerja, berwirausaha, atau studi lanjut | `iku_s1_outcomes` | `20_IkuS1Outcomes.vue` | `IkuS1AnalyticsService::buildOutcomeChart()` | `v_iku_s1_lulusan`, `biodata`, `data_akademik`, `perusahaan`, `ump` | `IKU = Σ(nᵢ × kᵢ) / t × 100%` (`kᵢ` bobot kategori karier, `t` penyebut IKU) |
| 04 | Audit Pendapatan dan Masa Tunggu Lulusan S1 | `iku_s1_ump_weighted` | `21_IkuS1UmpWeighted.vue` | `IkuS1AnalyticsService::buildUmpWeightedChart()` | `v_iku_s1_lulusan`, `biodata`, `perusahaan`, `ump` | Pembobotan `kᵢ` IKU 1 berdasarkan masa tunggu (`<= 6 bln` vs `6–12 bln`) & gaji vs `1,2 × UMP` |
| 05 | Penekanan metode pembelajaran | `learning_methods` | `02_LearningMethods.vue` | `TracerAnalyticsService::learningMethodsChart()` | `v_analytics_tracer_answers` (`F21`–`F27` di `kuesioner_jawaban`) | `Skor Rerata = ROUND(Σ skor(1..5) / n)`; `Proporsi Skala (%) = (n_skala / n_total) × 100%` |
| 06 | Waktu mulai mencari pekerjaan | `job_search_start` | `03_JobSearchStart.vue` | `TracerAnalyticsService::jobSearchStartChart()` | `v_analytics_tracer_answers` (`F3` / `F301` di `kuesioner_jawaban`) | `Proporsi Fase (%) = (n_fase / n_valid_F3) × 100%`; `Median Bulan = P_50(bulan_F3)` |
| 07 | Cara mencari pekerjaan | `job_search_methods` | `04_JobSearchMethods.vue` | `TracerAnalyticsService::questionChart()` | `v_analytics_tracer_answers` (`F4` pilihan jamak, `kuesioner_opsi`) | `Persentase Saluran (%) = (n_pemilih_saluran / total_pilihan_F4) × 100%` |
| 08 | Waktu memperoleh pekerjaan | `wait_time` | `05_WaitTime.vue` | `TracerAnalyticsService::waitTimeChart()` | `v_analytics_wait_time` (`F502`, `F504`, `F506`) | `W_i = COALESCE(F502_i, F506_i)`; `Median = P_50(W)`, `Q1 = P_25(W)`, `Q3 = P_75(W)`, `IQR = Q3 - Q1` |
| 09 | Lamaran, respons, dan wawancara | `application_pipeline` | `06_ApplicationPipeline.vue` | `TracerAnalyticsService::applicationPipelineChart()` | `v_analytics_application_pipeline`, `v_analytics_tracer_answers` (`F6`, `F7`, `F7A`) | `Respons = (Σ F7 / Σ F6) × 100%`; `Wawancara = (Σ F7A / Σ F7) × 100%`; `Konversi = (Σ F7A / Σ F6) × 100%`; Spearman `ρ` |
| 10 | Status pekerjaan dan IKU 1 | `employment_status` | `07_EmploymentStatus.vue` | `TracerAnalyticsService::employmentStatusChart()` | `v_analytics_employment_status` (`F8`, `biodata.kategori_pekerjaan`) | `Proporsi Status (%) = (n_status / n_total_F8) × 100%`; `IKU 1 awal = (Bekerja + Wiraswasta + Studi) / n_total_F8` |
| 11 | Aktivitas mencari pekerjaan | `job_search_activity` | `08_JobSearchActivity.vue` | `TracerAnalyticsService::questionChart()` | `v_analytics_tracer_answers` (`F10`) | `Proporsi Aktif (%) = (n_opsi / n_valid_F10) × 100%` |
| 12 | Jenis tempat kerja | `workplace_type` | `09_WorkplaceType.vue` | `TracerAnalyticsService::questionChart()` | `v_analytics_tracer_answers` (`F11`) | `Proporsi Instansi (%) = (n_jenis / n_valid_F11) × 100%` |
| 13 | Studi lanjut dan sumber pembiayaan | `further_study` | `10_FurtherStudy.vue` | `TracerAnalyticsService::furtherStudyChart()` | `v_analytics_tracer_answers`, `biodata` (`pendidikan_tingkat`, `perguruan_tinggi`), `F12`, `F18*` | `Proporsi Jenjang (%) = (n_jenjang / n_studi_lanjut) × 100%` + rincian kampus & sumber biaya |
| 14 | Pendapatan per bulan dibandingkan 1,2× UMP | `salary_vs_ump` | `11_SalaryVsUmp.vue` | `TracerAnalyticsService::salaryChart()` | `v_analytics_salary_ump`, `biodata.gaji`, `perusahaan.kode_provinsi`, `ump` | `Memenuhi jika Gaji >= 1,2 × UMP_provinsi`; `Capaian (%) = (n_memenuhi / n_dapat_dibandingkan) × 100%` |
| 15 | Hubungan bidang studi dengan pekerjaan | `field_alignment` | `12_FieldAlignment.vue` | `TracerAnalyticsService::alignmentChart('F14')` | `v_analytics_alignment` (`F14`) | `Horizontal Match (%) = ((n_{Sangat erat} + n_{Erat}) / N_valid_F14) × 100%` |
| 16 | Keselarasan tingkat pendidikan per prodi | `education_alignment` | `13_EducationAlignment.vue` | `TracerAnalyticsService::alignmentChart('F15')` | `v_analytics_alignment` (`F15`) | `Vertical Match (%) = (n_{Tingkat yang sama} / N_valid_F15) × 100%` |
| 17 | Alasan ketidaksesuaian pekerjaan | `mismatch_reasons` | `15_MismatchReasons.vue` | `TracerAnalyticsService::questionChart()` | `v_analytics_tracer_answers` (`F16` pilihan jamak) | `Persentase Alasan (%) = (n_alasan / Total_pilihan_F16) × 100%` |
| 18 | Gap kompetensi lulusan | `competency_gap` | `16_CompetencyGap.vue` | `TracerAnalyticsService::competencyGapChart()` | `v_analytics_tracer_answers` (`F17a1`–`F17a7` & `F17b1`–`F17b7`) | `A_d = ROUND(Σ skor_lulus / n)`, `B_d = ROUND(Σ skor_kerja / n)`, `Gap = A_d - B_d` |

> **Grafik Tambahan (di luar dropdown 1–18 `GrafikUniv.vue`, dipakai di Dashboard / Wilayah)**:
> - `profile_completion` → `17_ProfileCompletion.vue` (`TracerAnalyticsService::profileCompletionChart()`, sumber `v_analytics_profile_completion` & `v_alumni_profile_summary`).
> - `work_location` → `18_WorkLocation.vue` (`TracerAnalyticsService::workLocationChart()`, sumber `v_analytics_work_location`, `perusahaan`, `propinsi`, `kabupaten`, `ref_negara`).

### 7.3 Grafik Kuesioner Prodi & Evaluasi Atasan
- **Grafik Prodi**:
  - Controller & Service: `ProdiAnalyticsController.php` → `ProdiAnalyticsService.php`
  - View Vue: `resources/js/Pages/Shared/Analytics/GrafikProdi.vue`
  - Sumber data: `kuesioner_jawaban` (target `prodi`), `kuesioner_pertanyaan`, `kuesioner_opsi`. Menghitung distribusi pilihan per pertanyaan prodi, rata-rata skor rating, serta teks jawaban terbuka (dengan Word Cloud).
- **Grafik Evaluasi Atasan**:
  - Controller & Service: `AtasanAnalyticsController.php` → `AtasanAnalyticsService.php`
  - View Vue: `resources/js/Pages/Shared/Analytics/GrafikAtasan.vue`
  - Sumber data: `evaluasi_atasan` (`is_submitted = 1`) dan `kuesioner_jawaban` (`responden_type = 'atasan'`). Menghitung tingkat kepuasan pengguna lulusan per kompetensi & masukan tekstual.

### 7.4 Cara Kerja Word Cloud (`AnalyticsWordCloud.vue`)
- Lokasi: `resources/js/components/analytics/AnalyticsWordCloud.vue`.
- **Proses**:
  1. Menerima daftar kata (`words`) atau daftar teks mentah (`texts` / `records`).
  2. `extractWordsFromTexts()` memecah teks menjadi token kata, membersihkan tanda baca, dan membuang *stop words* bahasa Indonesia & Inggris (`stopWords`).
  3. Menghitung frekuensi kemunculan tiap kata, mengurutkan dari frekuensi tertinggi, dan membatasi hingga `maxWords` (default `150`).
  4. `layoutWords` menghitung koordinat spiral SVG `(x, y)`, ukuran font proporsional terhadap frekuensi, warna tier, serta variasi rotasi horizontal/vertikal ala Wordle.
  5. **Interaksi Drill-down**: Klik salah satu kata pada Word Cloud memicu event filter sehingga tabel rincian responden di bawah grafik langsung tersaring menampilkan alumni yang relevan dengan kata tersebut.

---

## 8. Peta Routes Utama (`routes/web.php`)
- **Publik & Autentikasi**: `/`, `/login`, `/forgot-password`, `/reset-password/{token}`, `/logout`, `/change-password`, `/evaluasi-atasan`, `/evaluasi-atasan/{token}`, `/api/wilayah/kabupaten/{kodeProvinsi}`.
- **Alumni (`/alumni/...`)**: `/alumni/dashboard`, `/alumni/profile`, `/alumni/company`, `/alumni/company/request-update`, `/alumni/kuesioner`, `/alumni/kuesioner-prodi`, `/alumni/kirim-email-atasan`.
- **Super Admin (`/superadmin/...`)**:
  - Dashboard & Analitik: `/superadmin/dashboard`, `/superadmin/analitik/*`
  - Alumni & Atasan: `/superadmin/alumni`, `/superadmin/alumni/{id}`, `/superadmin/atasan`
  - Kuesioner: `/superadmin/pertanyaan`, `/superadmin/prodi-kuesioner`, `/superadmin/evaluasi-atasan`
  - Master & Verifikasi: `/superadmin/perusahaan`, `/superadmin/master-wilayah`, `/superadmin/manajemen-akun`, `/superadmin/logs`
  - LinkedIn: `/superadmin/linkedin-sync`, `/superadmin/linkedin-sync/results/{id}/approve`, `/superadmin/linkedin-sync/results/{id}/plot-again`, `/superadmin/linkedin-sync/results/{id}/reject`
- **Admin Biro 3 (`/admin-biro-tiga/...`), Admin Fakultas (`/admin-fakultas/...`), Admin Prodi (`/admin-prodi/...`)**: Memiliki prefix route masing-masing untuk dashboard, daftar & detail alumni, analitik, data atasan, verifikasi perusahaan (Fakultas & Prodi), dan kelola kuesioner prodi (Prodi).

---

## 9. Referensi Dokumentasi Pendukung di `docs/`
Untuk pendalaman per topik, silakan buka dokumen spesifik berikut:
- [ARCHITECTURE.md](file:///C:/study/tracer-ta-sebelum-perubahan/docs/ARCHITECTURE.md) — Arsitektur keseluruhan sistem.
- [database-views.md](file:///C:/study/tracer-ta-sebelum-perubahan/docs/database-views.md) — Detail definisi SQL View.
- [linkedin-mcp-integration.md](file:///C:/study/tracer-ta-sebelum-perubahan/docs/linkedin-mcp-integration.md) — Integrasi LinkedIn & Apify.
- [verifikasi-perusahaan-similarity.md](file:///C:/study/tracer-ta-sebelum-perubahan/docs/verifikasi-perusahaan-similarity.md) — Algoritma kemiripan nama perusahaan & Auto-Replace.
- [panduan-analitik.md](file:///C:/study/tracer-ta-sebelum-perubahan/docs/panduan-analitik.md) — Panduan indikator analitik.
- [kuesioner-data-contract.md](file:///C:/study/tracer-ta-sebelum-perubahan/docs/kuesioner-data-contract.md) — Kontrak data kuesioner.
- [BAB3/README.md](file:///C:/study/tracer-ta-sebelum-perubahan/docs/BAB3/README.md) & [BAB4/bab4-implementasi-sistem.md](file:///C:/study/tracer-ta-sebelum-perubahan/docs/BAB4/bab4-implementasi-sistem.md) — Dokumentasi BAB 3 & BAB 4.

---

## 10. Inventaris Lengkap Komponen Sistem

### 10.1 Models & Tabel Database (`app/Models/`)
- **Master & Referensi**: `RefFakultas` (`ref_fakultas`), `Prodi` (`ref_prodi`), `RefNegara` (`ref_negara`), `Propinsi` (`propinsi`), `Kabupaten` (`kabupaten`), `Ump` (`ref_ump`), `Perusahaan` (`perusahaan`), `Atasan` (`atasan`).
- **Akademik, Alumni, & Autentikasi**: `User` (`users`), `DataAkademik` (`data_akademik`), `Yudisium` (`yudisium`), `Biodata` (`biodata`), `LogActivity` (`log_activities`).
- **Kuesioner & Evaluasi**: `Kuesioner` (`kuesioner`), `KuesionerSection` (`kuesioner_section`), `KuesionerPertanyaan` (`kuesioner_pertanyaan`), `KuesionerSectionPertanyaan` (`kuesioner_section_pertanyaan`), `KuesionerOpsi` (`kuesioner_opsi`), `KuesionerJawaban` (`kuesioner_jawaban`), `QuestionMapping` (`question_mappings`), `EvaluasiAtasan` (`evaluasi_atasan`).
- **LinkedIn Staging**: `LinkedinSyncResult` (`linkedin_sync_results`).
- **Model Read-Only untuk Database Views**: `AlumniAuditRekap` (`v_alumni_audit_rekap`), `AlumniLinkedinPlot` (`v_alumni_linkedin_plot`), `AlumniProfileSummary` (`v_alumni_profile_summary`), `AlumniTracerProdiStatus` (`v_alumni_tracer_prodi_status`), `AlumniTracerUnivStatus` (`v_alumni_tracer_univ_status`).

### 10.2 Seluruh Database Views (`database/migrations/*view*.php`)
1. `v_question_mappings`
2. `v_alumni_kuesioner_autofill`
3. `v_alumni_linkedin_plot`
4. `v_alumni_profile_summary`
5. `v_alumni_tracer_prodi_status`
6. `v_alumni_tracer_univ_status`
7. `v_alumni_audit_rekap`
8. `v_analytics_population`
9. `v_analytics_response_rate`
10. `v_analytics_profile_completion`
11. `v_analytics_wait_time`
12. `v_analytics_salary_ump`
13. `v_analytics_work_location`
14. `v_analytics_employment_status`
15. `v_analytics_alignment`
16. `v_analytics_tracer_answers`
17. `v_analytics_learning_methods`
18. `v_analytics_job_search_start`
19. `v_analytics_job_search_methods`
20. `v_analytics_application_pipeline`
21. `v_analytics_job_search_activity`
22. `v_analytics_workplace_type`
23. `v_analytics_further_study`
24. `v_analytics_mismatch_reasons`
25. `v_analytics_competency_gap`
26. `v_kuesioner_rekap_jawaban`
27. `v_iku_s1_lulusan`
28. `v_iku_s1_aee`

### 10.3 Jobs, Mail, & Blade Views
- **Jobs (`app/Jobs/`)**:
  - `ScrapeLinkedInProfileJob.php`: Job antrean untuk penarikan profil LinkedIn secara asinkron (jalur provider `api`/`mock`).
  - `SendBlastReminderEmailJob.php`: Job antrean untuk mengirim email pengingat kuesioner ke banyak alumni sekaligus (*blast reminder*).
- **Mail (`app/Mail/`)**:
  - `UndanganEvaluasiAtasanMail.php`, `KonfirmasiEvaluasiAtasanTerkirimMail.php`, `PengingatKuesionerAlumniMail.php`, `ResetPasswordMail.php`.
- **Blade Views (`resources/views/`)**:
  - `app.blade.php` (shell HTML utama untuk Inertia/Vue 3)
  - `welcome.blade.php`
  - `emails/layout.blade.php`, `emails/undangan_evaluasi_atasan.blade.php`, `emails/konfirmasi_evaluasi_atasan.blade.php`, `emails/pengingat_kuesioner_alumni.blade.php`, `emails/reset_password.blade.php`.

### 10.4 Konfigurasi (`config/`)
- `config/iku.php`: Konfigurasi target response rate & parameter perhitungan IKU S1.
- `config/linkedin.php` & `config/services.php`: Pengaturan `LINKEDIN_PROVIDER` (`mock_apify`, `apify`, `api`, `mock`), `APIFY_API_TOKEN`, `APIFY_ACTOR_ID`, serta `mock_path`.
- `config/database.php`, `config/auth.php`, `config/mail.php`, `config/queue.php`, `config/session.php`, `config/filesystems.php`, `config/logging.php`, `config/cache.php`, `config/app.php`.

### 10.5 Halaman Vue (`resources/js/Pages/`)
- **Tamu & Otentikasi**: `Tamu/Beranda.vue`, `Otentikasi/Login.vue`, `Otentikasi/ForgotPassword.vue`, `Otentikasi/ResetPassword.vue`, `Otentikasi/UbahKataSandi.vue`.
- **Publik (Atasan)**: `Public/EvaluasiAtasanForm.vue`, `Public/EvaluasiAtasanNotFound.vue`.
- **Alumni**: `Alumni/Dashboard.vue`, `Alumni/Profil/Index.vue`, `Alumni/Kuesioner.vue`, `Alumni/KuesionerProdi.vue`, beserta komponen di `Alumni/Components/` (`AlumniDirectoryShared.vue`, `AlumniDetailShared.vue`, `Navbar.vue`, `Kuesioner/*`, `KuesionerProdi/*`).
- **Shared (Lintas Peran Admin)**: `Shared/Analytics/GrafikUniv.vue`, `Shared/Analytics/GrafikProdi.vue`, `Shared/Analytics/GrafikAtasan.vue`, `Shared/DataAtasan/Index.vue`, `Shared/Kuesioner/ProdiKuesionerIndex.vue`, `Shared/Components/Sidebar.vue`.
- **Super Admin**: `SuperAdmin/Dashboard.vue`, `SuperAdmin/Alumni/Index.vue`, `SuperAdmin/Alumni/Show.vue`, `SuperAdmin/Perusahaan/Index.vue`, `SuperAdmin/Pertanyaan/Index.vue`, `SuperAdmin/Section/Index.vue`, `SuperAdmin/EvaluasiAtasan/Index.vue`, `SuperAdmin/MasterWilayah/Index.vue`, `SuperAdmin/ManajemenAkun/Index.vue`, `SuperAdmin/Logs/Index.vue`.
- **Admin Fakultas / Prodi / Biro 3**: `AdminFakultas/Dashboard.vue`, `AdminFakultas/Alumni/{Index,Show}.vue`, `AdminProdi/Dashboard.vue`, `AdminProdi/Alumni/{Index,Show}.vue`, `AdminProdi/Section/Index.vue`, `AdminBiroTiga/Dashboard.vue`, `AdminBiroTiga/AlumniIndex.vue`, `AdminBiroTiga/AlumniShow.vue`.

### 10.6 Peta Lengkap `DB::transaction()` & Aliran Data Mutasi Database
Seluruh operasi mutasi yang menyentuh lebih dari satu tabel atau membutuhkan atomisitas (*all-or-nothing*) dibungkus dengan `DB::transaction(...)` agar tidak terjadi data setengah tersimpan:

| Modul / Fitur | File & Baris | Method | Tabel yang Dimutasi | Aliran Data & Tujuan Transaksi |
|---|---|---|---|---|
| **Approval Plotting LinkedIn** | `app/Http/Controllers/Shared/LinkedInSyncController.php:486` | `approveResult()` & `plotAgain()` | `linkedin_sync_results`, `biodata`, `perusahaan`, `log_activities` | Mengunci baris staging (`lockForUpdate()`), memetakan jabatan/bidang/divisi/skills/experience/studi lanjut/foto ke `biodata`, menautkan atau membuat kandidat `perusahaan`, menandai `approved`, & mencatat log (`linkedin_sync_approved` / `linkedin_sync_replotted`). |
| **Penolakan Staging LinkedIn** | `app/Http/Controllers/Shared/LinkedInSyncController.php:912` | `rejectResult()` | `linkedin_sync_results`, `log_activities` | Mengubah status staging ke `rejected` tanpa menyentuh `biodata`, lalu mencatat log `linkedin_sync_rejected`. |
| **Auto-Replace Perusahaan Duplikat** | `app/Services/Perusahaan/PerusahaanVerificationService.php:750` | `replaceCompany()` | `biodata`, `evaluasi_atasan`, `kuesioner_jawaban`, `perusahaan`, `log_activities` | Mengalihkan relasi alumni (`biodata.perusahaan_id`), evaluasi atasan (`evaluasi_atasan.perusahaan_id`), & jawaban `F5B%` ke master terverifikasi, menghapus kandidat duplikat, lalu mencatat `GANTI_PERUSAHAAN_MASTER`. |
| **Persetujuan Usulan Update Kantor Pusat** | `app/Services/Perusahaan/PerusahaanVerificationService.php:1086` | `approveUpdateRequest()` | `perusahaan`, `log_activities` | Menimpa field master `perusahaan` dari usulan `REQUEST_UPDATE_PERUSAHAAN` yang dipilih admin, mengubah status log menjadi `approved`, & mencatat `APPROVE_UPDATE_PERUSAHAAN`. |
| **Penolakan Usulan Update Kantor Pusat** | `app/Services/Perusahaan/PerusahaanVerificationService.php:1127` | `rejectUpdateRequest()` | `log_activities` | Mengubah status log usulan menjadi `rejected` beserta `reject_reason` & mencatat `REJECT_UPDATE_PERUSAHAAN`. |
| **Kirim Email Undangan Atasan** | `app/Http/Controllers/Alumni/Profil/SimpanProfilController.php:383` | `kirimEmailAtasan()` | `biodata`, `atasan`, `evaluasi_atasan` | Menyimpan/memperbarui kontak atasan & membuat/memperbarui token unik undangan evaluasi atasan secara atomik sebelum mengirim email. |
| **Submit Evaluasi Atasan (Publik)** | `app/Http/Controllers/EvaluasiAtasanController.php:367` | `store()` | `evaluasi_atasan`, `atasan`, `biodata`, `kuesioner_jawaban` | Menyimpan seluruh jawaban kuesioner atasan (`responden_type = 'atasan'`), memperbarui profil atasan/karier jika ada, dan mengunci token (`is_submitted = true`). |
| **Manajemen Data Atasan (Admin/Prodi)** | `app/Http/Controllers/Shared/DataAtasan/DaftarAtasanController.php:136` | `store()` | `atasan`, `biodata`, `evaluasi_atasan` | Menambahkan atasan baru untuk alumni tertentu dan menyinkronkan `perusahaan_id` terkait. |
| **Bank Soal Kuesioner Universitas** | `app/Http/Controllers/SuperAdmin/KelolaPertanyaan/SimpanPertanyaanController.php:65, 155` | `store()`, `update()` | `kuesioner_pertanyaan`, `kuesioner_section_pertanyaan`, `kuesioner_opsi` | Menyimpan/memperbarui pertanyaan, penempatan section, dan daftar opsi jawaban sekaligus. |
| **Bank Soal Kuesioner Prodi** | `app/Http/Controllers/Shared/Kuesioner/KelolaKuesionerProdiController.php:681, 855` | `store()`, `update()` | `kuesioner_pertanyaan`, `kuesioner_section_pertanyaan`, `kuesioner_opsi` | Menyimpan/memperbarui instrumen kuesioner khusus prodi beserta opsi jawabannya secara atomik. |
| **Bank Soal Evaluasi Atasan** | `app/Http/Controllers/SuperAdmin/KelolaEvaluasiAtasanController.php:360, 447` | `store()`, `update()` | `kuesioner_pertanyaan`, `kuesioner_section_pertanyaan`, `kuesioner_opsi` | Menyimpan/memperbarui pertanyaan evaluasi atasan beserta opsi skalanya secara atomik. |
| **Sinkronisasi Akun Alumni Massal** | `app/Http/Controllers/SuperAdmin/ManajemenAkunController.php:324` | `syncAccounts()` | `users`, `biodata` | Membuat akun `users` (password default `DDMMYYYY`, `must_change_password = true`) dan `biodata` awal bagi lulusan `data_akademik` yang belum punya akun. |
| **Reset Password (Publik)** | `app/Http/Controllers/Otentikasi/LupaKataSandiController.php:195` | `reset()` | `users`, `password_reset_tokens` | Memperbarui password pengguna dan menghapus token reset password agar tidak dapat dipakai ulang. |

