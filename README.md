# Tracer Study UKDW (SERU)

Sistem informasi pelacakan alumni (Tracer Study) Universitas Kristen Duta Wacana berbasis **Laravel 13 + Inertia.js (Vue 3) + MySQL**.

Seluruh penjelasan lengkap mengenai arsitektur, alur fitur langkah demi langkah, kontrak data, dan dokumentasi teknis berada pada direktori [`docs/`](docs/). Gunakan daftar isi di bawah ini sebagai panduan navigasi.

---

## Daftar Isi Dokumentasi

### 1. Panduan Utama & Alur Fitur (Langkah Pertama, Kedua, dst.)
| Dokumen | Isi |
| --- | --- |
| [Panduan Sistem Lengkap](docs/PANDUAN_SISTEM_LENGKAP.md) | Penjelasan lengkap seluruh fitur beserta urutan alur langkah demi langkah (Langkah 1, 2, 3, dst.), controller, service, dan komponen Vue. |
| [User Flow per Peran](docs/user-flow.md) | Alur penggunaan terperinci untuk Alumni, Admin Prodi, Admin Fakultas, Admin Biro III, Superadmin, Tamu, dan Atasan bertoken. |
| [Panduan Aplikasi](PANDUAN_APLIKASI.md) | Ringkasan modul aplikasi, hak akses, dan konfigurasi environment. |
| [Panduan Analitik & Rumus](docs/panduan-analitik.md) | Definisi 18+ indikator Grafik Universitas (GU), IKU S1 (AEE & bobot karier), Grafik Prodi (GP), dan Grafik Atasan (GA). |

### 2. Arsitektur, Basis Data, & Kontrak Data
| Dokumen | Isi |
| --- | --- |
| [Arsitektur Antarmuka & Role](docs/ARCHITECTURE.md) | Struktur komponen bersama lintas-role, batas akses backend, dan kontrak metrik dashboard. |
| [Arsitektur Autentikasi](docs/arsitektur-autentikasi.md) | Mekanisme login, password default tanggal lahir, wajib ganti sandi, dan reset password. |
| [ERD & Kamus Data](ERD.md) | Relasi tabel database, primary key natural (`kode_prodi`, `kode_fakultas`, `nim`), dan deskripsi kolom. |
| [Database Views](docs/database-views.md) | Kontrak SQL view aktif (`v_analytics_*`, `v_iku_s1_*`, `v_alumni_*`) beserta penggunaannya di service. |
| [Audit Wilayah & UMP](docs/audit-konsistensi-wilayah.md) | Kontrak master provinsi, kabupaten/kota, negara, dan sumber data CSV UMP. |

### 3. Kuesioner, Perusahaan, & Integrasi LinkedIn
| Dokumen | Isi |
| --- | --- |
| [Kuesioner & Percabangan](KUESIONER.md) | Struktur bagian kuesioner universitas/prodi dan aturan percabangan (`F8`, `F504`). |
| [Kontrak Data Kuesioner](docs/kuesioner-data-contract.md) | Tipe input (`multiple_number`, `rating_5`, dll.), penyimpanan jawaban, dan validasi. |
| [Pemetaan Pertanyaan](DAFTAR_PERTANYAAN_MAPPING.md) | Pemetaan kode pertanyaan kanonik (`F1`–`F27`, `BIO_*`) ke kolom `biodata` dan `perusahaan`. |
| [Integrasi LinkedIn & Apify](docs/linkedin-mcp-integration.md) | Alur scraping Apify/mock, penyimpanan staging `scraped_data`, dan proses Approve/Plot. |
| [Verifikasi & Kemiripan Perusahaan](docs/verifikasi-perusahaan-similarity.md) | Algoritma rekomendasi kemiripan perusahaan, referensi LinkedIn, dan konsolidasi (`replaceCompany`). |

### 4. Diagram, Use Case, & Dokumentasi Tugas Akhir
| Dokumen | Isi |
| --- | --- |
| [Use Case Sistem](USE_CASE.md) | Daftar aktor dan spesifikasi kebutuhan fungsional (`UC-01` s.d. `UC-22`). |
| [Data Flow Diagram (DFD)](docs/dfd.md) | Batas sistem, kamus data aliran, dan referensi file sumber `docs/tracer-study-dfd.drawio`. |
| [Activity Diagram](docs/activitydiagram.md) | Aktivitas, percabangan keputusan, dan pemetaan ke implementasi kode. |
| [Dokumentasi BAB 3 & BAB 4](docs/BAB3/README.md) | Kumpulan dokumen perancangan (BAB 3) dan implementasi/pengujian (BAB 4). |

### 5. Catatan Pembaruan
| Dokumen | Isi |
| --- | --- |
| [Update Log](UPDATE_LOG.md) | Catatan pembaruan terbaru, perbaikan hasil audit, dan sinkronisasi skema. |
| [Changelog Arsip](docs/changelog.md) | Arsip riwayat perubahan teknis sebelumnya. |
