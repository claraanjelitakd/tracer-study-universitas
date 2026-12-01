import os
import time
from selenium import webdriver
from selenium.webdriver.chrome.options import Options
from selenium.webdriver.common.by import By

BASE_URL = "http://127.0.0.1:8000"
OUTPUT_DIR = r"c:\study\tracer-ta\docs\screenshots\grafik"
os.makedirs(OUTPUT_DIR, exist_ok=True)

opts = Options()
opts.add_argument('--headless=new')
opts.add_argument('--window-size=1920,1080')
opts.add_argument('--disable-gpu')
opts.add_argument('--no-sandbox')
opts.add_argument('--disable-dev-shm-usage')

driver = webdriver.Chrome(options=opts)

def scroll_and_capture(filename, scroll_offset=None, selector=None):
    time.sleep(1.0)
    if selector:
        elements = driver.find_elements(By.CSS_SELECTOR, selector)
        if elements:
            driver.execute_script("arguments[0].scrollIntoView({behavior: 'instant', block: 'center'});", elements[0])
            time.sleep(0.8)
        elif scroll_offset is not None:
            driver.execute_script(f"window.scrollTo(0, {scroll_offset});")
            time.sleep(0.8)
    elif scroll_offset is not None:
        driver.execute_script(f"window.scrollTo(0, {scroll_offset});")
        time.sleep(0.8)
    else:
        canvases = driver.find_elements(By.TAG_NAME, "canvas")
        if canvases:
            driver.execute_script("arguments[0].scrollIntoView({behavior: 'instant', block: 'center'});", canvases[0])
            time.sleep(0.8)
        else:
            driver.execute_script("window.scrollTo(0, 360);")
            time.sleep(0.8)

    filepath = os.path.join(OUTPUT_DIR, filename)
    driver.save_screenshot(filepath)
    size_kb = os.path.getsize(filepath) / 1024
    print(f"[SAVED] {filename} ({size_kb:.1f} KB)")

try:
    print("1. Login sebagai Admin Prodi SI...")
    driver.get(f"{BASE_URL}/dev-login-prodi")
    time.sleep(2)
    print("Logged in successfully.\n")

    # =========================================================================
    # A. GRAFIK TINGKAT UNIVERSITAS (GU-01 s/d GU-18)
    # =========================================================================
    gu_charts = [
        ("GU-01", "response_rate", "Partisipasi_Tracer_Study_per_Program_Studi"),
        ("GU-02", "iku_s1_aee", "AEE_S1_Rasio_Kelulusan_Tepat_Waktu_per_Prodi"),
        ("GU-03", "iku_s1_outcomes", "Capaian_IKU_S1_Status_Karier_Alumni_per_Kategori"),
        ("GU-04", "iku_s1_ump_weighted", "Audit_Pendapatan_Alumni_terhadap_1_2x_UMP"),
        ("GU-05", "learning_methods", "Profil_Metode_Pembelajaran_yang_Ditekankan"),
        ("GU-06", "job_search_start", "Kesiapan_Karier_Pola_Waktu_Mulai_Mencari_Kerja"),
        ("GU-07", "job_search_methods", "Saluran_Pencarian_Kerja_Alumni_SI"),
        ("GU-08", "wait_time", "Kecepatan_Serapan_Kerja_Median_dan_Sebaran_Kuartil"),
        ("GU-09", "application_pipeline", "Pipeline_Rekrutmen_Alumni_per_Program_Studi"),
        ("GU-10", "employment_status", "Status_Pekerjaan_Alumni_F8"),
        ("GU-11", "job_search_activity", "Aktivitas_Mencari_Kerja_F10"),
        ("GU-12", "workplace_type", "Sebaran_Sektor_Tempat_Kerja_Alumni_SI"),
        ("GU-13", "further_study", "Studi_Lanjut_PT_Tujuan_dan_Sumber_Pembiayaan"),
        ("GU-14", "salary_vs_ump", "Distribusi_Pendapatan_Alumni_terhadap_1_2x_UMP"),
        ("GU-15", "field_alignment", "Relevansi_Pekerjaan_dengan_Bidang_Studi_SI"),
        ("GU-16", "education_alignment", "Keselarasan_Tingkat_Pendidikan_dengan_Posisi_Kerja"),
        ("GU-17", "mismatch_reasons", "Alasan_Ketidaksesuaian_Pekerjaan_dengan_Bidang_Studi"),
        ("GU-18", "competency_gap", "Gap_Kompetensi_Lulusan_SI_terhadap_Dunia_Kerja"),
    ]

    print("--- Capturing Grafik Universitas (GU-01 s/d GU-18) ---")
    for code, key, name in gu_charts:
        target_url = f"{BASE_URL}/prodi/analitik?grafik={key}&tahun=ALL"
        driver.get(target_url)
        time.sleep(2.5)
        filename = f"{code}_{name}.png"
        scroll_and_capture(filename)

    # =========================================================================
    # B. GRAFIK TINGKAT PROGRAM STUDI (GP-01 s/d GP-09)
    # =========================================================================
    gp_sections = [
        ("GP-01", 9, "Minat_dan_Bidang_Kontribusi_Kerja_Alumni_SI"),
        ("GP-02", 10, "Pengalaman_Belajar_di_Program_Studi"),
        ("GP-03", 11, "Internalisasi_Nilai_Nilai_Program_Studi"),
        ("GP-04", 12, "Fasilitas_Laboratorium_dan_Sarana_Pendukung"),
        ("GP-05", 13, "Kinerja_Dosen_dan_Tenaga_Kependidikan"),
        ("GP-06", 14, "Keselarasan_Kurikulum_dan_Mata_Kuliah"),
        ("GP-07", 15, "Tingkat_Kepuasan_Keseluruhan_terhadap_Prodi"),
        ("GP-08", 16, "Rekomendasi_Program_Studi_kepada_Calon_Mahasiswa"),
        ("GP-09", 42, "Harapan_Saran_dan_Masukan_Kualitatif_Alumni"),
    ]

    print("\n--- Capturing Grafik Program Studi (GP-01 s/d GP-09) ---")
    for code, sec_id, name in gp_sections:
        target_url = f"{BASE_URL}/prodi/analitik-prodi?section_id={sec_id}&tahun=ALL"
        driver.get(target_url)
        time.sleep(3.0)
        filename = f"{code}_{name}.png"
        
        # Untuk GP-09 Word Cloud, scroll ke container word cloud/visualisasi teks
        if sec_id == 42:
            scroll_and_capture(filename, selector="figure, [role='region'], .wordcloud, .grid, canvas")
        else:
            scroll_and_capture(filename)

    # =========================================================================
    # C. GRAFIK EVALUASI PENGGUNA LULUSAN / ATASAN (GA-01 & GA-02)
    # =========================================================================
    print("\n--- Capturing Grafik Evaluasi Atasan (GA-01 & GA-02) ---")
    driver.get(f"{BASE_URL}/prodi/analitik-atasan?tahun=ALL")
    time.sleep(3.0)

    # GA-01: Aspek Kinerja Lulusan (Horizontal Stacked Bar 100%)
    scroll_and_capture("GA-01_Evaluasi_Aspek_Kinerja_Lulusan.png", scroll_offset=380)

    # GA-02: Kesiapan Kerja Alumni (Horizontal Bar Distribusi Kesiapan Kerja)
    # Switch select indicator ke 'kesiapan' agar grafik Indikator 02 aktif
    from selenium.webdriver.support.ui import Select
    select_elements = driver.find_elements(By.TAG_NAME, "select")
    for sel in select_elements:
        if "Indikator 01" in sel.text or "Kesiapan Kerja" in sel.text:
            Select(sel).select_by_value("kesiapan")
            time.sleep(2.0)
            break
            
    scroll_and_capture("GA-02_Tingkat_Kesiapan_Kerja_Alumni.png", scroll_offset=380)

    print("\nSeluruh 29 grafik (GU-01..18, GP-01..09, GA-01..02) selesai dicapture dengan rapi!")

finally:
    driver.quit()
