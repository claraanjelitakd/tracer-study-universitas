# Dokumentasi Pemetaan Relasi Kode Grafik Pengujian (Tabel 3.51) dan Hasil Tangkapan Layar (Screenshots)

Dokumen ini disusun untuk menjawab komentar penguji skripsi:
> *"Kode grafik berelasi dengan grafik yang mana? Karena di rancangan antarmuka pun tidak ada. Jadi dalam pengujian ini tidak tampak apa yang diujikan pada tahap ini."*

Dokumen ini menyajikan pemetaan komprehensif 1:1 antara seluruh **29 Kode Grafik Pengujian pada Tabel 3.51** (Skenario Pengujian Grafik Admin Program Studi dan Fakultas) dengan implementasi antarmuka aktual pada sistem Tracer Study UKDW, mencakup URL/rute sistem, parameter permintaan, komponen Vue frontend, jenis visualisasi ECharts, dan file tangkapan layar (*screenshot*) beresolusi tinggi.

---

## Ringkasan Struktur Pengujian Grafik (29 Kode Uji)

1. **Grafik Program Studi (AP-GP01 s/d AP-GP09)**: 9 grafik spesifik kuesioner prodi Sistem Informasi pada rute `/prodi/analitik-prodi`.
2. **Grafik Universitas (AP-GU01 s/d AP-GU18)**: 18 grafik analitik alumni terstandarisasi Dikti/IKU pada rute `/prodi/analitik`.
3. **Grafik Evaluasi Pengguna Lulusan / Atasan (AP-GA01 s/d AP-GA02)**: 2 grafik survei kepuasan atasan/mitra kerja alumni pada rute `/prodi/analitik-atasan`.

---

## 1. Pemetaan Grafik Program Studi (AP-GP01 s/d AP-GP09)

Halaman: **Analitik Kuesioner Program Studi**  
Rute URL: `http://127.0.0.1:8000/prodi/analitik-prodi`  
Komponen Induk: `resources/js/Pages/Shared/Analytics/ProdiAnalytics.vue`

| Kode Uji | Nama Grafik pada Skenario Uji | Parameter URL / Section ID | Komponen Vue Frontend | Tipe Visualisasi (ECharts) | Pertanyaan & Elemen Data yang Diujikan | File Screenshot |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **AP-GP01** | Minat dan Bidang Kontribusi Kerja Alumni SI | `?section_id=9` (Section 1) | `01_AlumniContribution.vue` | Horizontal Grouped Bar Chart | Bentuk kontribusi alumni (narasumber, kurikulum, magang) & sebaran konsentrasi studi | [AP-GP01](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GP01_Minat_dan_Bidang_Kontribusi_Kerja_Alumni_SI.png) |
| **AP-GP02** | Pengalaman Belajar di Program Studi | `?section_id=10` (Section 2) | `02_LearningExperience.vue` | Horizontal Bar Chart (Skor Likert 1-5) | Aspek perkuliahan, praktikum, proyek riil dengan skor rata-rata tertinggi & terendah | [AP-GP02](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GP02_Pengalaman_Belajar_di_Program_Studi.png) |
| **AP-GP03** | Internalisasi Nilai-Nilai Program Studi | `?section_id=11` (Section 3) | `03_ValuesInternalization.vue` | Horizontal Bar Chart (Skor Likert 1-5) | Ketercapaian nilai karakter & etika lulusan SI (Kedisiplinan, Integritas, Kepedulian) | [AP-GP03](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GP03_Internalisasi_Nilai_Nilai_Program_Studi.png) |
| **AP-GP04** | Fasilitas Laboratorium dan Sarana Pendukung | `?section_id=12` (Section 4) | `04_LabFacilities.vue` | Horizontal Bar Chart (Skor Likert 1-5) | Penilaian alumni terhadap lab komputer, software, akses internet, dan ruang diskusi | [AP-GP04](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GP04_Fasilitas_Laboratorium_dan_Sarana_Pendukung.png) |
| **AP-GP05** | Kinerja Dosen dan Tenaga Kependidikan | `?section_id=13` (Section 5) | `05_StaffPerformance.vue` | 100% Stacked Bar Chart | Perbandingan distribusi kepuasan kinerja dosen pengajar vs tenaga kependidikan/staf TU | [AP-GP05](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GP05_Kinerja_Dosen_dan_Tenaga_Kependidikan.png) |
| **AP-GP06** | Keselarasan Kurikulum dan Mata Kuliah | `?section_id=14` (Section 6) | `06_CurriculumRelevance.vue` | Horizontal Bar Chart (Skor Likert 1-5) | Relevansi kelompok mata kuliah terhadap kebutuhan dunia kerja alumni | [AP-GP06](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GP06_Keselarasan_Kurikulum_dan_Mata_Kuliah.png) |
| **AP-GP07** | Tingkat Kepuasan Keseluruhan terhadap Program Studi | `?section_id=15` (Section 7) | `07_OverallSatisfaction.vue` | Horizontal Bar Chart (Skor Likert 1-5) | Evaluasi kepuasan holistik alumni terhadap mutu lulusan dan layanan program studi | [AP-GP07](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GP07_Tingkat_Kepuasan_Keseluruhan_terhadap_Prodi.png) |
| **AP-GP08** | Rekomendasi Program Studi kepada Calon Mahasiswa | `?section_id=16` (Section 8) | `08_ProdiRecommendation.vue` | Horizontal Bar Chart (Skor Likert 1-5) | Kesediaan alumni merekomendasikan prodi SI kepada calon mahasiswa baru | [AP-GP08](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GP08_Rekomendasi_Program_Studi_kepada_Calon_Mahasiswa.png) |
| **AP-GP09** | Harapan, Saran, dan Masukan Kualitatif Alumni | `?section_id=42` (Section 9) | `09_HopesAndFeedback.vue` | Word Cloud (ECharts Tag Cloud) & Kartu Saran Kualitatif | Ekstraksi frekuensi kata kunci aspirasi alumni serta daftar saran terbuka | [AP-GP09](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GP09_Harapan_Saran_dan_Masukan_Kualitatif_Alumni.png) |

---

## 2. Pemetaan Grafik Tingkat Universitas (AP-GU01 s/d AP-GU18)

Halaman: **Analitik Tracer Study (Tingkat Universitas & IKU)**  
Rute URL: `http://127.0.0.1:8000/prodi/analitik`  
Komponen Induk: `resources/js/Pages/Shared/Analytics/TracerAnalytics.vue`

| Kode Uji | Nama Grafik pada Skenario Uji | Parameter URL (`?grafik=`) | Komponen Vue Frontend | Tipe Visualisasi (ECharts) | Elemen Data yang Diujikan | File Screenshot |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **AP-GU01** | Partisipasi Tracer Study per Program Studi | `response_rate` | `01_ResponseRate.vue` | Horizontal Bar Chart + Target Line | Persentase alumni mengisi kuesioner vs target universitas per prodi | [AP-GU01](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU01_Partisipasi_Tracer_Study_per_Program_Studi.png) |
| **AP-GU02** | AEE S1: Rasio Kelulusan Tepat Waktu per Program Studi | `iku_s1_aee` | `02_IkuS1Aee.vue` | Horizontal Bar Chart + Target Line | Rasio kelulusan sarjana $\le$ 4 tahun per prodi di lingkungan UKDW | [AP-GU02](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU02_AEE_S1_Rasio_Kelulusan_Tepat_Waktu_per_Prodi.png) |
| **AP-GU03** | Capaian IKU S1: Status Karier Alumni per Kategori | `iku_s1_outcomes` | `03_IkuS1Outcomes.vue` | Stacked Bar Chart per Kategori | Proporsi Bekerja, Melanjutkan Studi, Wirausaha, dan Mencari Kerja | [AP-GU03](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU03_Capaian_IKU_S1_Status_Karier_Alumni_per_Kategori.png) |
| **AP-GU04** | Audit Pendapatan Alumni terhadap 1,2x UMP | `iku_s1_ump_weighted` | `04_IkuS1UmpWeighted.vue` | Grouped Bar Chart + Persentase Layak | Alumni bekerja dengan penghasilan $\ge 1.2 \times \text{UMP}$ regional per prodi | [AP-GU04](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU04_Audit_Pendapatan_Alumni_terhadap_1_2x_UMP.png) |
| **AP-GU05** | Profil Metode Pembelajaran yang Ditekankan | `learning_methods` | `05_LearningMethods.vue` | Radar / Grouped Horizontal Bar Chart | Penekanan metode kuliah, demonstrasi, diskusi, proyek, dan riset | [AP-GU05](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU05_Profil_Metode_Pembelajaran_yang_Ditekankan.png) |
| **AP-GU06** | Kesiapan Karier: Pola Waktu Mulai Mencari Kerja | `job_search_start` | `06_JobSearchStart.vue` | Bar Chart Terdistribusi Waktu | Periode mulai melamar kerja: sebelum lulus, saat wisuda, atau setelah lulus | [AP-GU06](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU06_Kesiapan_Karier_Pola_Waktu_Mulai_Mencari_Kerja.png) |
| **AP-GU07** | Saluran Pencarian Kerja Alumni SI | `job_search_methods` | `07_JobSearchMethods.vue` | Horizontal Bar Chart Berperingkat | Efektivitas kanal loker: LinkedIn, relasi/dosen, bursa kerja, internet | [AP-GU07](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU07_Saluran_Pencarian_Kerja_Alumni_SI.png) |
| **AP-GU08** | Kecepatan Serapan Kerja: Median dan Sebaran Kuartil | `wait_time` | `08_WaitTime.vue` | Boxplot / Horizontal Bar Median Sebaran | Waktu tunggu alumni memperoleh pekerjaan pertama (bulan) | [AP-GU08](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU08_Kecepatan_Serapan_Kerja_Median_dan_Sebaran_Kuartil.png) |
| **AP-GU09** | Pipeline Rekrutmen Alumni per Program Studi | `application_pipeline` | `06_ApplicationPipeline.vue` | 100% Stacked Horizontal Bar Chart | Rasio konversi: Mengirim Lamaran $\rightarrow$ Merespons $\rightarrow$ Diwawancara | [AP-GU09](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU09_Pipeline_Rekrutmen_Alumni_per_Program_Studi.png) |
| **AP-GU10** | Status Pekerjaan Alumni (F8) | `employment_status` | `08_EmploymentStatus.vue` | Donut / Pie Chart Status | Sebaran alumni: Full-time, Part-time, Wirausaha, Studi Lanjut, Mencari Kerja | [AP-GU10](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU10_Status_Pekerjaan_Alumni_F8.png) |
| **AP-GU11** | Aktivitas Mencari Kerja (F10) | `job_search_activity` | `10_JobSearchActivity.vue` | Donut Chart & Ringkasan Alasan | Proporsi alumni yang aktif mencari kerja vs belum/tidak mencari kerja | [AP-GU11](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU11_Aktivitas_Mencari_Kerja_F10.png) |
| **AP-GU12** | Sebaran Sektor Tempat Kerja Alumni SI | `workplace_type` | `12_WorkplaceType.vue` | Donut / Horizontal Bar Chart | Distribusi sektor instansi: Swasta, BUMN/BUMD, Pemerintah, Startup, NGO | [AP-GU12](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU12_Sebaran_Sektor_Tempat_Kerja_Alumni_SI.png) |
| **AP-GU13** | Studi Lanjut: PT Tujuan dan Sumber Pembiayaan | `further_study` | `13_FurtherStudy.vue` | Nested Ring / Grouped Bar Chart | Tujuan universitas studi lanjut (Dalam/Luar Negeri) & sumber beasiswa | [AP-GU13](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU13_Studi_Lanjut_PT_Tujuan_dan_Sumber_Pembiayaan.png) |
| **AP-GU14** | Distribusi Pendapatan Alumni terhadap 1,2x UMP | `salary_vs_ump` | `14_SalaryVsUmp.vue` | Horizontal Bar Chart Kategori Gaji | Pengelompokan nominal gaji bulanan alumni terhadap batas $1.2 \times \text{UMP}$ | [AP-GU14](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU14_Distribusi_Pendapatan_Alumni_terhadap_1_2x_UMP.png) |
| **AP-GU15** | Relevansi Pekerjaan dengan Bidang Studi SI | `field_alignment` | `15_FieldAlignment.vue` | Horizontal Stacked Bar Chart | Tingkat kesesuaian keilmuan SI dengan tugas pekerjaan (Tinggi/Sedang/Rendah) | [AP-GU15](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU15_Relevansi_Pekerjaan_dengan_Bidang_Studi_SI.png) |
| **AP-GU16** | Keselarasan Tingkat Pendidikan dengan Posisi Kerja | `education_alignment` | `16_EducationAlignment.vue` | Horizontal Stacked Bar Chart | Keselarasan jenjang S1 dengan kualifikasi jabatan di perusahaan | [AP-GU16](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU16_Keselarasan_Tingkat_Pendidikan_dengan_Posisi_Kerja.png) |
| **AP-GU17** | Alasan Ketidaksesuaian Pekerjaan dengan Bidang Studi | `mismatch_reasons` | `17_MismatchReasons.vue` | Horizontal Bar Chart Berperingkat | Faktor determinan beralih bidang: prospek karier, minat baru, ketersediaan loker | [AP-GU17](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU17_Alasan_Ketidaksesuaian_Pekerjaan_dengan_Bidang_Studi.png) |
| **AP-GU18** | Gap Kompetensi Lulusan SI terhadap Dunia Kerja | `competency_gap` | `18_CompetencyGap.vue` | Bi-directional / Dual Bar Chart | Selisih antara kompetensi yang diperoleh di kampus vs kebutuhan di tempat kerja | [AP-GU18](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GU18_Gap_Kompetensi_Lulusan_SI_terhadap_Dunia_Kerja.png) |

---

## 3. Pemetaan Grafik Evaluasi Pengguna Lulusan / Atasan (AP-GA01 s/d AP-GA02)

Halaman: **Analitik Survei Kepuasan Pengguna Lulusan (Atasan)**  
Rute URL: `http://127.0.0.1:8000/prodi/analitik-atasan`  
Komponen Induk: `resources/js/Pages/Shared/Analytics/AtasanAnalytics.vue`

| Kode Uji | Nama Grafik pada Skenario Uji | Bagian Tampilan / Elemen DOM | Komponen Vue Frontend | Tipe Visualisasi (ECharts) | Elemen Data yang Diujikan | File Screenshot |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **AP-GA01** | Evaluasi Aspek Kinerja Lulusan | Card Atas: *"7 Aspek Kompetensi Pengguna Lulusan"* | `AtasanAnalytics.vue` (Chart 1) | Horizontal Grouped Bar Chart (Skor 1-4) | Penilaian atasan atas 7 kompetensi: Integritas, Keahlian TI, Bahasa Inggris, Komunikasi, Kerja Tim, Pengembangan Diri, Kepemimpinan | [AP-GA01](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GA01_Evaluasi_Aspek_Kinerja_Lulusan.png) |
| **AP-GA02** | Tingkat Kesiapan Kerja Alumni | Card Bawah: *"Kesiapan Kerja Alumni di Dunia Industri"* | `AtasanAnalytics.vue` (Chart 2) | Donut Chart (Persentase Kesiapan) | Proporsi penilaian atasan terkait kesiapan lulusan: Sangat Siap, Siap, Cukup Siap, Kurang Siap | [AP-GA02](file:///c:/study/tracer-ta/docs/screenshots/grafik/AP-GA02_Tingkat_Kesiapan_Kerja_Alumni.png) |

---

## 4. Cara Penguji Memverifikasi Langsung di Sistem

Penguji skripsi dapat memverifikasi visualisasi tersebut pada peramban web (*browser*) dengan langkah berikut:
1. Pastikan server aplikasi aktif (`php artisan serve`).
2. Masuk sebagai Admin Program Studi Sistem Informasi melalui rute otomatis: `http://127.0.0.1:8000/dev-login-prodi`.
3. Buka menu navigasi:
   - **Analitik Tracer (Universitas)**: `http://127.0.0.1:8000/prodi/analitik` $\rightarrow$ Pilih dropdown indikator untuk AP-GU01 s/d AP-GU18.
   - **Kuesioner Prodi**: `http://127.0.0.1:8000/prodi/analitik-prodi` $\rightarrow$ Pilih dropdown section untuk AP-GP01 s/d AP-GP09.
   - **Evaluasi Pengguna**: `http://127.0.0.1:8000/prodi/analitik-atasan` $\rightarrow$ Menampilkan grafik AP-GA01 dan AP-GA02.
