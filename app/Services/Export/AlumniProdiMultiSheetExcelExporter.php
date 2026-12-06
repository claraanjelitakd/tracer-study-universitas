<?php

namespace App\Services\Export;

use App\Models\EvaluasiAtasan;
use App\Models\KuesionerJawaban;
use App\Models\KuesionerOpsi;
use App\Models\KuesionerPertanyaan;
use App\Models\LinkedinSyncResult;
use App\Models\Prodi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AlumniProdiMultiSheetExcelExporter
 *
 * Layanan ekspor berkas Excel (.xls SpreadsheetML) komprehensif per Program Studi
 * yang menyajikan data seluruh alumni dalam 5 lembar kerja (worksheet):
 * 1. Sheet 1: Profil Alumni (identitas lengkap, demografi, status akademik, & karier).
 * 2. Sheet 2: Kuesioner Universitas (jawaban butir pertanyaan kuesioner tingkat universitas).
 * 3. Sheet 3: Kuesioner Prodi (jawaban butir pertanyaan spesifik program studi).
 * 4. Sheet 4: Evaluasi Atasan (identitas atasan & perusahaan serta penilaian kinerja).
 * 5. Sheet 5: Data LinkedIn (data terstruktur hasil penarikan profil LinkedIn alumni).
 *
 * Menggunakan pendekatan batch query agregat (bebas N+1) untuk mencegah timeout dan lag.
 */
class AlumniProdiMultiSheetExcelExporter
{
    /**
     * Unduh berkas Excel multi-sheet per Program Studi dalam format streaming.
     *
     * @param  int  $prodiId  ID Program Studi yang wajib menjadi constraint ekspor.
     * @param  string|null  $tahun  Filter tahun kelulusan kohort (opsional).
     * @param  string|null  $semester  Filter semester kelulusan Gasal/Genap (opsional).
     */
    public static function download(string $prodiId, ?string $tahun = null, ?string $semester = null): StreamedResponse
    {
        $prodi = Prodi::with('fakultas')->findOrFail($prodiId);
        $cleanProdiName = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $prodi->nama_prodi);
        $cleanTahun = ($tahun && $tahun !== 'all') ? preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $tahun) : 'SemuaTahun';
        $timestamp = now()->format('Ymd_His');
        $filename = "Tracer_Prodi_{$cleanProdiName}_{$cleanTahun}_{$timestamp}.xls";

        return response()->streamDownload(function () use ($prodi, $tahun, $semester) {
            echo self::generateSpreadsheetXml($prodi, $tahun, $semester);
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'max-age=0, no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Unduh berkas Excel multi-sheet seluruh Program Studi dalam satu periode tanpa batasan prodi.
     *
     * @param  string|null  $tahun  Filter tahun kelulusan kohort (opsional; kosong/ALL untuk semua tahun).
     * @param  string|null  $semester  Filter semester kelulusan Gasal/Genap (opsional).
     */
    public static function downloadAll(?string $tahun = null, ?string $semester = null): StreamedResponse
    {
        $normalizedYear = self::normalizeYearFilter($tahun);
        $cleanTahun = $normalizedYear ? preg_replace('/[^a-zA-Z0-9_-]/', '_', $normalizedYear) : 'SemuaTahun';
        $timestamp = now()->format('Ymd_His');
        $filename = "Tracer_Semua_Data_{$cleanTahun}_{$timestamp}.xls";

        return response()->streamDownload(function () use ($normalizedYear, $semester) {
            echo self::generateAllSpreadsheetXml($normalizedYear, $semester);
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'max-age=0, no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /**
     * Menghasilkan string dokumen XML Spreadsheet 2003 (SpreadsheetML) multi-sheet
     * untuk seluruh program studi pada satu periode lengkap dengan sheet Rekapitulasi.
     *
     * @param  string|null  $tahun  Tahun kelulusan
     * @param  string|null  $semester  Semester kelulusan
     */
    public static function generateAllSpreadsheetXml(?string $tahun = null, ?string $semester = null): string
    {
        return self::renderWorkbook(null, self::normalizeYearFilter($tahun), $semester);
    }

    /**
     * Menghasilkan string dokumen XML Spreadsheet 2003 (SpreadsheetML) multi-sheet per Program Studi.
     *
     * @param  Prodi  $prodi  Model Program Studi
     * @param  string|null  $tahun  Tahun kelulusan
     * @param  string|null  $semester  Semester kelulusan
     */
    public static function generateSpreadsheetXml(Prodi $prodi, ?string $tahun = null, ?string $semester = null): string
    {
        return self::renderWorkbook($prodi, $tahun, $semester);
    }

    /**
     * Menormalisasi nilai filter tahun agar nilai kosong atau 'ALL'/'Semua Tahun' dianggap tanpa filter tahun.
     */
    private static function normalizeYearFilter(?string $tahun): ?string
    {
        $trimmed = trim((string) ($tahun ?? ''));
        if ($trimmed === '' || in_array(strtolower($trimmed), ['all', 'semua tahun', 'semua'], true)) {
            return null;
        }

        return $trimmed;
    }

    /**
     * Menyusun dokumen XML SpreadsheetML baik untuk cakupan satu prodi maupun seluruh prodi.
     */
    private static function renderWorkbook(?Prodi $prodi, ?string $tahun = null, ?string $semester = null): string
    {
        $isAllProdi = $prodi === null;

        // 1. Ambil data alumni melalui view agregat v_alumni_audit_rekap beserta provinsi/kabupaten perusahaan
        $queryAlumni = DB::table('v_alumni_audit_rekap as ar')
            ->leftJoin('perusahaan as comp_ref', 'comp_ref.id', '=', 'ar.perusahaan_id')
            ->leftJoin('propinsi as comp_prov', 'comp_prov.kode_provinsi', '=', 'comp_ref.kode_provinsi')
            ->leftJoin('kabupaten as comp_kab', 'comp_kab.kode_kabupaten', '=', 'comp_ref.kode_kabupaten')
            ->select([
                'ar.*',
                'comp_prov.nama_provinsi as nama_provinsi_perusahaan',
                'comp_kab.nama_kabupaten as nama_kabupaten_perusahaan',
                'comp_ref.kode_pos as kode_pos_perusahaan',
            ]);
        if ($prodi !== null) {
            $queryAlumni->where('ar.kode_prodi', $prodi->kode_prodi);
        }

        if ($tahun && ! in_array(strtolower($tahun), ['all', 'semua tahun', 'semua'], true)) {
            $tahunNormalized = preg_match('/(\d{4})/', (string) $tahun, $matches) ? $matches[1] : $tahun;
            $queryAlumni->where(function ($q) use ($tahun, $tahunNormalized) {
                $q->where('ar.tahun_lulus', $tahunNormalized)
                    ->orWhere('ar.tahun_lulus', $tahun);
            });
        }

        if ($semester && $semester !== 'all') {
            $queryAlumni->where('ar.tahun_akademik_lulus', 'like', "%{$semester}%");
        }

        $alumnis = $isAllProdi
            ? $queryAlumni->orderBy('ar.nama_prodi', 'asc')->orderBy('ar.nim', 'asc')->get()
            : $queryAlumni->orderBy('ar.nim', 'asc')->get();
        $biodataIds = $alumnis->pluck('biodata_id')->filter()->all();

        // 2. Ambil master instrumen pertanyaan (Universitas, Prodi, & Atasan) secara batch
        $univQuestions = self::getQuestionsByTarget('univ');
        $prodiQuestions = $isAllProdi
            ? self::getQuestionsByTarget('prodi')->unique('id')->values()
            : self::getQuestionsByTarget('prodi', $prodi->kode_prodi);
        $atasanQuestions = self::getQuestionsByTarget('atasan');

        // 2b. Ambil master opsi jawaban dalam 1 kueri agregat untuk menyeragamkan kode opsi (mis. 1..5) ke label opsi
        $allQuestionIds = $univQuestions->pluck('id')
            ->merge($prodiQuestions->pluck('id'))
            ->merge($atasanQuestions->pluck('id'))
            ->unique()
            ->values()
            ->all();

        $opsiLabelByQuestion = [];
        $opsiLabelById = [];
        if (! empty($allQuestionIds)) {
            $opsiRows = KuesionerOpsi::whereIn('pertanyaan_id', $allQuestionIds)
                ->get(['id', 'pertanyaan_id', 'kode_opsi', 'label', 'nilai_skor']);
            foreach ($opsiRows as $opsi) {
                $label = trim((string) $opsi->label);
                if ($label === '') {
                    continue;
                }
                $opsiLabelById[(int) $opsi->id] = $label;
                if (filled($opsi->kode_opsi)) {
                    $opsiLabelByQuestion[(int) $opsi->pertanyaan_id][trim((string) $opsi->kode_opsi)] = $label;
                }
                if ($opsi->nilai_skor !== null) {
                    $opsiLabelByQuestion[(int) $opsi->pertanyaan_id][(string) $opsi->nilai_skor] ??= $label;
                }
            }
        }

        // 3. Ambil data jawaban kuesioner alumni dalam 1 kueri agregat
        $savedAnswers = empty($biodataIds) ? collect() : KuesionerJawaban::whereIn('biodata_id', $biodataIds)
            ->whereNull('evaluasi_atasan_id')
            ->get();

        $answersLookup = [];
        foreach ($savedAnswers as $ans) {
            $answersLookup[$ans->biodata_id][$ans->pertanyaan_id] = $ans;
        }

        // 4. Ambil data evaluasi atasan dalam 1 kueri agregat
        $evaluasiMap = empty($biodataIds) ? collect() : EvaluasiAtasan::whereIn('biodata_id', $biodataIds)
            ->with(['atasan', 'perusahaan', 'respons.pertanyaan', 'respons.opsi'])
            ->orderByDesc('id')
            ->get()
            ->keyBy('biodata_id');

        // 5. Ambil data sinkronisasi LinkedIn dalam 1 kueri agregat
        $syncMap = empty($biodataIds) ? collect() : LinkedinSyncResult::whereIn('biodata_id', $biodataIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('biodata_id');

        // 6. Susun berkas SpreadsheetML
        $exportTime = now()->format('d/m/Y H:i:s');
        $namaProdi = $prodi ? $prodi->nama_prodi : 'Seluruh Program Studi';
        $namaFakultas = $prodi ? ($prodi->fakultas?->nama_fakultas ?? 'Universitas Kristen Duta Wacana') : 'Universitas Kristen Duta Wacana';
        $filterTahunLabel = ($tahun && ! in_array(strtolower($tahun), ['all', 'semua tahun', 'semua'], true)) ? $tahun : 'Semua Angkatan';

        ob_start();
        echo '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        echo '<?mso-application progid="Excel.Sheet"?>'."\n";
        ?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:o="urn:schemas-microsoft-com:office:office"
 xmlns:x="urn:schemas-microsoft-com:office:excel"
 xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:html="http://www.w3.org/TR/REC-html40">
 <DocumentProperties xmlns="urn:schemas-microsoft-com:office:office">
  <Author>Tracer Study UKDW</Author>
  <Created><?= now()->utc()->format('Y-m-d\\TH:i:s\\Z') ?></Created>
 </DocumentProperties>
 <Styles>
  <Style ss:ID="Default" ss:Name="Normal">
   <Alignment ss:Vertical="Center"/>
   <Borders/>
   <Font ss:FontName="Calibri" ss:Size="11" ss:Color="#1E293B"/>
   <Interior/>
   <NumberFormat/>
   <Protection/>
  </Style>
  <Style ss:ID="Title">
   <Font ss:FontName="Calibri" ss:Size="13" ss:Bold="1" ss:Color="#0D542B"/>
  </Style>
  <Style ss:ID="SubTitle">
   <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#475569"/>
  </Style>
  <Style ss:ID="MetaLabel">
   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#334155"/>
   <Interior ss:Color="#F1F5F9" ss:Pattern="Solid"/>
  </Style>
  <Style ss:ID="MetaValue">
   <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#0F172A"/>
  </Style>
  <Style ss:ID="TableHeader">
   <Alignment ss:Horizontal="Center" ss:Vertical="Center" ss:WrapText="1"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/>
   <Interior ss:Color="#0D542B" ss:Pattern="Solid"/>
  </Style>
  <Style ss:ID="TableBody">
   <Alignment ss:Vertical="Center" ss:WrapText="1"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10"/>
  </Style>
  <Style ss:ID="TableBodyCenter">
   <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10"/>
  </Style>
  <Style ss:ID="TableBodyRight">
   <Alignment ss:Horizontal="Right" ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10"/>
  </Style>
  <Style ss:ID="TextFormat">
   <Alignment ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10"/>
   <NumberFormat ss:Format="@"/>
  </Style>
  <Style ss:ID="BadgeSudah">
   <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#0D542B"/>
   <Interior ss:Color="#DCFCE7" ss:Pattern="Solid"/>
  </Style>
  <Style ss:ID="BadgeBelum">
   <Alignment ss:Horizontal="Center" ss:Vertical="Center"/>
   <Borders>
    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/>
   </Borders>
   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#991B1B"/>
   <Interior ss:Color="#FEE2E2" ss:Pattern="Solid"/>
  </Style>
 </Styles>

 <?php
        if ($isAllProdi) {
            // RENDER SHEET 1: REKAPITULASI HASIL AKHIR PERIODE
            self::renderSheetRekapitulasi($alumnis, $evaluasiMap, $syncMap, $filterTahunLabel, $exportTime);
        }

        // RENDER SHEET PROFIL ALUMNI
        self::renderSheetProfil($alumnis, $namaProdi, $namaFakultas, $filterTahunLabel, $exportTime, $isAllProdi);

        // RENDER SHEET KUESIONER UNIVERSITAS
        self::renderSheetKuesionerUniv($alumnis, $univQuestions, $answersLookup, $namaProdi, $filterTahunLabel, $isAllProdi, $opsiLabelByQuestion, $opsiLabelById);

        // RENDER SHEET KUESIONER PRODI
        self::renderSheetKuesionerProdi($alumnis, $prodiQuestions, $answersLookup, $namaProdi, $filterTahunLabel, $isAllProdi, $opsiLabelByQuestion, $opsiLabelById);

        // RENDER SHEET EVALUASI ATASAN
        self::renderSheetEvaluasiAtasan($alumnis, $atasanQuestions, $evaluasiMap, $namaProdi, $filterTahunLabel, $isAllProdi, $opsiLabelByQuestion, $opsiLabelById);

        // RENDER SHEET DATA LINKEDIN
        self::renderSheetLinkedIn($alumnis, $syncMap, $namaProdi, $filterTahunLabel, $isAllProdi);
        ?>
</Workbook>
<?php
        return ob_get_clean();
    }

    /**
     * Lembar Kerja Rekapitulasi: Ringkasan Hasil Akhir Periode, Per Program Studi, dan Status Karier.
     *
     * @param  Collection<int, object>  $alumnis
     * @param  Collection<int, EvaluasiAtasan>  $evaluasiMap
     * @param  Collection<int, Collection<int, LinkedinSyncResult>>  $syncMap
     */
    private static function renderSheetRekapitulasi(
        Collection $alumnis,
        Collection $evaluasiMap,
        Collection $syncMap,
        string $tahun,
        string $exportTime
    ): void {
        $totalPopulasi = $alumnis->count();
        $totalUnivLengkap = 0;
        $totalUnivSebagian = 0;
        $totalUnivBelum = 0;
        $totalProdiLengkap = 0;
        $totalAtasanTerisi = 0;
        $totalLinkedInSync = 0;
        $prodiStats = [];
        $karierCounts = [];

        foreach ($alumnis as $row) {
            $kodeProdi = (string) ($row->kode_prodi ?? '-');
            if (! isset($prodiStats[$kodeProdi])) {
                $prodiStats[$kodeProdi] = [
                    'kode_prodi' => $kodeProdi,
                    'nama_prodi' => (string) ($row->nama_prodi ?: $kodeProdi),
                    'nama_fakultas' => (string) ($row->nama_fakultas ?: '-'),
                    'populasi' => 0,
                    'univ_lengkap' => 0,
                    'univ_sebagian' => 0,
                    'univ_belum' => 0,
                    'prodi_lengkap' => 0,
                    'atasan_terisi' => 0,
                    'linkedin_sync' => 0,
                ];
            }

            $prodiStats[$kodeProdi]['populasi']++;

            $isUnivComplete = (bool) ($row->is_complete_univ ?? false);
            $univAnswered = (int) ($row->total_answered_univ ?? 0);
            if ($isUnivComplete) {
                $totalUnivLengkap++;
                $prodiStats[$kodeProdi]['univ_lengkap']++;
            } elseif ($univAnswered > 0) {
                $totalUnivSebagian++;
                $prodiStats[$kodeProdi]['univ_sebagian']++;
            } else {
                $totalUnivBelum++;
                $prodiStats[$kodeProdi]['univ_belum']++;
            }

            if ((bool) ($row->is_complete_prodi ?? false)) {
                $totalProdiLengkap++;
                $prodiStats[$kodeProdi]['prodi_lengkap']++;
            }

            $ev = $evaluasiMap->get($row->biodata_id);
            if ($ev && (bool) ($ev->is_submitted ?? false)) {
                $totalAtasanTerisi++;
                $prodiStats[$kodeProdi]['atasan_terisi']++;
            }

            $syncList = $syncMap->get($row->biodata_id);
            if ($syncList && $syncList->isNotEmpty()) {
                $totalLinkedInSync++;
                $prodiStats[$kodeProdi]['linkedin_sync']++;
            }

            $kategoriNormalized = self::normalizeCareerCategory($row->kategori_pekerjaan ?? null);
            $kategoriLabel = $kategoriNormalized !== '-' ? $kategoriNormalized : 'Belum Mengisi';
            $karierCounts[$kategoriLabel] = ($karierCounts[$kategoriLabel] ?? 0) + 1;
        }

        uasort($prodiStats, fn (array $a, array $b) => strcmp($a['nama_prodi'], $b['nama_prodi']));
        arsort($karierCounts);

        $totalSudahIsiUniv = $totalUnivLengkap + $totalUnivSebagian;
        $responseRateUniv = $totalPopulasi > 0 ? round(($totalSudahIsiUniv / $totalPopulasi) * 100, 2) : 0.0;
        $prodiRateTotal = $totalPopulasi > 0 ? round(($totalProdiLengkap / $totalPopulasi) * 100, 2) : 0.0;
        ?>
 <Worksheet ss:Name="Rekapitulasi">
  <Table ss:DefaultRowHeight="20">
   <Column ss:Width="45"/>
   <Column ss:Width="95"/>
   <Column ss:Width="220"/>
   <Column ss:Width="180"/>
   <Column ss:Width="95"/>
   <Column ss:Width="105"/>
   <Column ss:Width="105"/>
   <Column ss:Width="105"/>
   <Column ss:Width="120"/>
   <Column ss:Width="115"/>
   <Column ss:Width="115"/>
   <Column ss:Width="115"/>

   <Row ss:Height="26">
    <Cell ss:MergeAcross="6" ss:StyleID="Title"><Data ss:Type="String">REKAPITULASI HASIL AKHIR TRACER STUDY SELURUH PROGRAM STUDI</Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:MergeAcross="6" ss:StyleID="SubTitle"><Data ss:Type="String">Periode / Kohort: <?= self::xmlEscape($tahun) ?> | Tanggal Ekspor: <?= self::xmlEscape($exportTime) ?> WIB</Data></Cell>
   </Row>
   <Row ss:Height="12"/>

   <!-- Bagian 1: Ringkasan Umum Periode -->
   <Row ss:Height="24">
    <Cell ss:MergeAcross="2" ss:StyleID="TableHeader"><Data ss:Type="String">RINGKASAN CAPAIAN PERIODE</Data></Cell>
   </Row>
   <?php
   $summaryRows = [
       ['Total Populasi Alumni', $totalPopulasi, 'Number'],
       ['Sudah Mengisi Kuesioner Univ (Lengkap + Sebagian)', $totalSudahIsiUniv, 'Number'],
       ['Kuesioner Univ Lengkap', $totalUnivLengkap, 'Number'],
       ['Kuesioner Univ Sebagian', $totalUnivSebagian, 'Number'],
       ['Belum Mengisi Kuesioner Univ', $totalUnivBelum, 'Number'],
       ['Response Rate Kuesioner Univ (%)', number_format($responseRateUniv, 2, ',', '.').'%', 'String'],
       ['Kuesioner Prodi Lengkap', $totalProdiLengkap, 'Number'],
       ['Persentase Kuesioner Prodi Lengkap (%)', number_format($prodiRateTotal, 2, ',', '.').'%', 'String'],
       ['Evaluasi Atasan Terisi', $totalAtasanTerisi, 'Number'],
       ['Data LinkedIn Tersinkron', $totalLinkedInSync, 'Number'],
   ];
        foreach ($summaryRows as [$label, $val, $type]) {
            ?>
   <Row ss:Height="20">
    <Cell ss:MergeAcross="1" ss:StyleID="MetaLabel"><Data ss:Type="String"><?= self::xmlEscape($label) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="<?= $type ?>"><?= self::xmlEscape((string) $val) ?></Data></Cell>
   </Row>
   <?php } ?>
   <Row ss:Height="14"/>

   <!-- Bagian 2: Rekapitulasi per Program Studi -->
   <Row ss:Height="26">
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">No</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Kode Prodi</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Program Studi</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Fakultas</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Populasi (N)</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Univ Lengkap</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Univ Sebagian</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Belum Mengisi</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Response Rate Univ (%)</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Prodi Lengkap</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Evaluasi Atasan</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">LinkedIn Sync</Data></Cell>
   </Row>
   <?php
   $no = 1;
        foreach ($prodiStats as $stat) {
            $sudahProdi = $stat['univ_lengkap'] + $stat['univ_sebagian'];
            $rateProdi = $stat['populasi'] > 0 ? round(($sudahProdi / $stat['populasi']) * 100, 2) : 0.0;
            ?>
   <Row ss:Height="20">
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="Number"><?= $no++ ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($stat['kode_prodi']) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($stat['nama_prodi']) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($stat['nama_fakultas']) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="Number"><?= $stat['populasi'] ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="Number"><?= $stat['univ_lengkap'] ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="Number"><?= $stat['univ_sebagian'] ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="Number"><?= $stat['univ_belum'] ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="String"><?= number_format($rateProdi, 2, ',', '.') ?>%</Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="Number"><?= $stat['prodi_lengkap'] ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="Number"><?= $stat['atasan_terisi'] ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="Number"><?= $stat['linkedin_sync'] ?></Data></Cell>
   </Row>
   <?php } ?>
   <Row ss:Height="22">
    <Cell ss:MergeAcross="3" ss:StyleID="MetaLabel"><Data ss:Type="String">TOTAL KESELURUHAN</Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="Number"><?= $totalPopulasi ?></Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="Number"><?= $totalUnivLengkap ?></Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="Number"><?= $totalUnivSebagian ?></Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="Number"><?= $totalUnivBelum ?></Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="String"><?= number_format($responseRateUniv, 2, ',', '.') ?>%</Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="Number"><?= $totalProdiLengkap ?></Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="Number"><?= $totalAtasanTerisi ?></Data></Cell>
    <Cell ss:StyleID="MetaLabel"><Data ss:Type="Number"><?= $totalLinkedInSync ?></Data></Cell>
   </Row>
   <Row ss:Height="14"/>

   <!-- Bagian 3: Distribusi Status Aktivitas / Karier Alumni -->
   <Row ss:Height="24">
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">No</Data></Cell>
    <Cell ss:MergeAcross="1" ss:StyleID="TableHeader"><Data ss:Type="String">Kategori Aktivitas / Karier Alumni</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Jumlah Alumni</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Persentase (%)</Data></Cell>
   </Row>
   <?php
   $noKarier = 1;
        foreach ($karierCounts as $kategori => $jumlah) {
            $persenKarier = $totalPopulasi > 0 ? round(($jumlah / $totalPopulasi) * 100, 2) : 0.0;
            ?>
   <Row ss:Height="20">
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="Number"><?= $noKarier++ ?></Data></Cell>
    <Cell ss:MergeAcross="1" ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape((string) $kategori) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="Number"><?= $jumlah ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="String"><?= number_format($persenKarier, 2, ',', '.') ?>%</Data></Cell>
   </Row>
   <?php } ?>
  </Table>
 </Worksheet>
        <?php
    }

    /**
     * Lembar Kerja 1: Profil & Identitas Lengkap Alumni
     *
     * @param  Collection<int, object>  $alumnis
     */
    private static function renderSheetProfil(
        Collection $alumnis,
        string $prodi,
        string $fakultas,
        string $tahun,
        string $exportTime,
        bool $includeProdiColumn = false
    ): void {
        $headers = [
            'No', 'NIM', 'Nama Lengkap',
            ...($includeProdiColumn ? ['Program Studi', 'Fakultas'] : []),
            'Jenis Kelamin', 'Tanggal Lahir', 'Warga Negara',
            'Status Mahasiswa', 'Angkatan Masuk', 'Tahun Lulus', 'Semester Lulus', 'IPK',
            'Email', 'Nomor Telepon/WA',
            'Alamat Domisili', 'Kelurahan', 'Kecamatan', 'Kabupaten/Kota', 'Provinsi', 'Kode Pos',
            'Instagram', 'Facebook', 'LinkedIn URL', 'Status Tracer', 'Kelengkapan Univ (%)', 'Kelengkapan Prodi (%)',
            'Aktivitas/Karier', 'Posisi/Jabatan', 'Bidang Pekerjaan', 'Divisi/Unit', 'Gaji Pertama (Rp)',
            'Nama Perusahaan', 'Sektor Perusahaan', 'Skala Perusahaan', 'Jenis Perusahaan', 'Lokasi Perusahaan', 'Negara Perusahaan', 'Alamat Perusahaan',
            'Pendidikan Lanjut: Tingkat', 'Pendidikan Lanjut: Perguruan Tinggi', 'Pendidikan Lanjut: Program Studi',
            'Nama Atasan', 'Email Atasan', 'Telepon Atasan',
        ];
        ?>
 <Worksheet ss:Name="Profil Alumni">
  <Table ss:DefaultRowHeight="20">
   <Column ss:Width="40"/>
   <Column ss:Width="90"/>
   <Column ss:Width="180"/>
   <?php if ($includeProdiColumn) { ?>
   <Column ss:Width="160"/>
   <Column ss:Width="160"/>
   <?php } ?>
   <Column ss:Width="90"/>
   <Column ss:Width="90"/>
   <Column ss:Width="90"/>
   <Column ss:Width="100"/>
   <Column ss:Width="90"/>
   <Column ss:Width="80"/>
   <Column ss:Width="90"/>
   <Column ss:Width="60"/>
   <Column ss:Width="160"/>
   <Column ss:Width="110"/>
   <Column ss:Width="200"/>
   <Column ss:Width="100"/>
   <Column ss:Width="100"/>
   <Column ss:Width="120"/>
   <Column ss:Width="120"/>
   <Column ss:Width="70"/>
   <Column ss:Width="120"/>
   <Column ss:Width="120"/>
   <Column ss:Width="150"/>
   <Column ss:Width="110"/>
   <Column ss:Width="90"/>
   <Column ss:Width="90"/>
   <Column ss:Width="120"/>
   <Column ss:Width="140"/>
   <Column ss:Width="130"/>
   <Column ss:Width="120"/>
   <Column ss:Width="110"/>
   <Column ss:Width="180"/>
   <Column ss:Width="120"/>
   <Column ss:Width="110"/>
   <Column ss:Width="110"/>
   <Column ss:Width="110"/>
   <Column ss:Width="110"/>
   <Column ss:Width="200"/>
   <Column ss:Width="100"/>
   <Column ss:Width="160"/>
   <Column ss:Width="140"/>
   <Column ss:Width="140"/>
   <Column ss:Width="150"/>
   <Column ss:Width="110"/>

   <!-- Header Info Dokumen -->
   <Row ss:Height="26">
    <Cell ss:MergeAcross="4" ss:StyleID="Title"><Data ss:Type="String">REKAPITULASI PROFIL ALUMNI TRACER STUDY</Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:MergeAcross="4" ss:StyleID="SubTitle"><Data ss:Type="String">Program Studi: <?= self::xmlEscape($prodi) ?> | Fakultas: <?= self::xmlEscape($fakultas) ?></Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:MergeAcross="4" ss:StyleID="SubTitle"><Data ss:Type="String">Kohort Angkatan: <?= self::xmlEscape($tahun) ?> | Tanggal Ekspor: <?= self::xmlEscape($exportTime) ?> WIB</Data></Cell>
   </Row>
   <Row ss:Height="12"/>

   <!-- Table Header -->
   <Row ss:Height="28">
    <?php foreach ($headers as $h) { ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String"><?= self::xmlEscape($h) ?></Data></Cell>
    <?php } ?>
   </Row>

   <!-- Table Body Rows -->
   <?php
   $no = 1;
        foreach ($alumnis as $row) {
            $isComplete = (bool) ($row->is_complete_total ?? false);
            $statusLabel = $isComplete ? 'Selesai' : 'Belum Selesai';
            $badgeStyle = $isComplete ? 'BadgeSudah' : 'BadgeBelum';
            $tglLahir = $row->tanggal_lahir ? date('d-m-Y', strtotime((string) $row->tanggal_lahir)) : '-';
            $emailKontak = $row->email_pribadi ?: ($row->email ?: '-');
            ?>
   <Row ss:Height="22">
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="Number"><?= $no++ ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($row->nim) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama) ?></Data></Cell>
    <?php if ($includeProdiColumn) { ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_prodi ?: ($row->kode_prodi ?: '-')) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_fakultas ?: '-') ?></Data></Cell>
    <?php } ?>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape(self::normalizeGenderLabel($row->jenis_kelamin ?? null)) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($tglLahir) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($row->warga_negara ?: 'WNI') ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($row->status_mahasiswa === 'L' ? 'Lulus' : ($row->status_mahasiswa ?: '-')) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($row->angkatan_masuk ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($row->tahun_lulus ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($row->tahun_akademik_lulus ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="<?= is_numeric($row->ipk) ? 'Number' : 'String' ?>"><?= self::xmlEscape($row->ipk ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($emailKontak) ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($row->nomor_telepon ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->alamat ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->kelurahan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->kecamatan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_kabupaten ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_provinsi ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($row->kode_pos ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->instagram_url ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->facebook_url ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->linkedin_url ?: ($row->linkedin_username ?: '-')) ?></Data></Cell>
    <Cell ss:StyleID="<?= $badgeStyle ?>"><Data ss:Type="String"><?= $statusLabel ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="String"><?= round((float) ($row->univ_percentage ?? 0), 1) ?>%</Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="String"><?= round((float) ($row->prodi_percentage ?? 0), 1) ?>%</Data></Cell>
    <?php
            $gajiProfil = (is_numeric($row->gaji) && (float) $row->gaji > 0) ? (string) (int) round((float) $row->gaji) : '-';
            $kategoriProfil = self::normalizeCareerCategory($row->kategori_pekerjaan ?? null);
            ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($kategoriProfil) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->posisi_jabatan ?: ($row->posisi_wiraswasta ?: '-')) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->bidang_pekerjaan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->divisi ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBodyRight"><Data ss:Type="<?= $gajiProfil !== '-' ? 'Number' : 'String' ?>"><?= self::xmlEscape($gajiProfil) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_perusahaan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->sektor_perusahaan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->skala_perusahaan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->jenis_perusahaan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->jenis_lokasi_perusahaan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_negara_perusahaan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->alamat_perusahaan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->pendidikan_tingkat ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->perguruan_tinggi ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->pendidikan_prodi ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_atasan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->email_atasan ?: '-') ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($row->telepon_atasan ?: '-') ?></Data></Cell>
   </Row>
   <?php } ?>
  </Table>
 </Worksheet>
        <?php
    }

    /**
     * Lembar Kerja 2: Butir Instrumen & Jawaban Kuesioner Universitas
     *
     * @param  Collection<int, object>  $alumnis
     * @param  Collection<int, object>  $questions
     * @param  array<int, array<int, mixed>>  $answersLookup
     */
    private static function renderSheetKuesionerUniv(
        Collection $alumnis,
        Collection $questions,
        array $answersLookup,
        string $prodi,
        string $tahun,
        bool $includeProdiColumn = false,
        array $opsiLabelByQuestion = [],
        array $opsiLabelById = []
    ): void {
        ?>
 <Worksheet ss:Name="Kuesioner Univ">
  <Table ss:DefaultRowHeight="20">
   <Column ss:Width="40"/>
   <Column ss:Width="90"/>
   <Column ss:Width="180"/>
   <?php if ($includeProdiColumn) { ?>
   <Column ss:Width="160"/>
   <Column ss:Width="160"/>
   <?php } ?>
   <Column ss:Width="100"/>
   <?php foreach ($questions as $q) { ?>
   <Column ss:Width="200"/>
   <?php } ?>

   <Row ss:Height="26">
    <Cell ss:MergeAcross="3" ss:StyleID="Title"><Data ss:Type="String">HASIL KUESIONER TRACER STUDY TINGKAT UNIVERSITAS</Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:MergeAcross="3" ss:StyleID="SubTitle"><Data ss:Type="String">Program Studi: <?= self::xmlEscape($prodi) ?> | Angkatan: <?= self::xmlEscape($tahun) ?></Data></Cell>
   </Row>
   <Row ss:Height="12"/>

   <!-- Header Baris Pertanyaan -->
   <Row ss:Height="40">
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">No</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">NIM</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Nama Alumni</Data></Cell>
    <?php if ($includeProdiColumn) { ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Program Studi</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Fakultas</Data></Cell>
    <?php } ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Status Univ</Data></Cell>
    <?php foreach ($questions as $q) {
        $kode = trim((string) $q->kode_pertanyaan);
        $label = trim((string) ($q->label_pertanyaan ?: $q->teks_pertanyaan));
        $headerText = "[{$kode}] {$label}";
        ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String"><?= self::xmlEscape($headerText) ?></Data></Cell>
    <?php } ?>
   </Row>

   <!-- Body Baris Responden -->
   <?php
   $no = 1;
        foreach ($alumnis as $row) {
            $isComplete = (bool) ($row->is_complete_univ ?? false);
            $badgeStyle = $isComplete ? 'BadgeSudah' : 'BadgeBelum';
            $statusLabel = $isComplete ? 'Lengkap' : round((float) ($row->univ_percentage ?? 0), 0).'%';
            ?>
   <Row ss:Height="22">
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="Number"><?= $no++ ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($row->nim) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama) ?></Data></Cell>
    <?php if ($includeProdiColumn) { ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_prodi ?: ($row->kode_prodi ?: '-')) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_fakultas ?: '-') ?></Data></Cell>
    <?php } ?>
    <Cell ss:StyleID="<?= $badgeStyle ?>"><Data ss:Type="String"><?= $statusLabel ?></Data></Cell>
    <?php foreach ($questions as $q) {
        $ans = $answersLookup[$row->biodata_id][$q->id] ?? null;
        $val = self::resolveQuestionValue($row, $q, $ans, $opsiLabelByQuestion, $opsiLabelById, true);
        ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($val) ?></Data></Cell>
    <?php } ?>
   </Row>
   <?php } ?>
  </Table>
 </Worksheet>
        <?php
    }

    /**
     * Lembar Kerja 3: Butir Instrumen & Jawaban Kuesioner Program Studi
     *
     * @param  Collection<int, object>  $alumnis
     * @param  Collection<int, object>  $questions
     * @param  array<int, array<int, mixed>>  $answersLookup
     */
    private static function renderSheetKuesionerProdi(
        Collection $alumnis,
        Collection $questions,
        array $answersLookup,
        string $prodi,
        string $tahun,
        bool $includeProdiColumn = false,
        array $opsiLabelByQuestion = [],
        array $opsiLabelById = []
    ): void {
        ?>
 <Worksheet ss:Name="Kuesioner Prodi">
  <Table ss:DefaultRowHeight="20">
   <Column ss:Width="40"/>
   <Column ss:Width="90"/>
   <Column ss:Width="180"/>
   <?php if ($includeProdiColumn) { ?>
   <Column ss:Width="160"/>
   <Column ss:Width="160"/>
   <?php } ?>
   <Column ss:Width="100"/>
   <?php foreach ($questions as $q) { ?>
   <Column ss:Width="200"/>
   <?php } ?>

   <Row ss:Height="26">
    <Cell ss:MergeAcross="3" ss:StyleID="Title"><Data ss:Type="String">HASIL KUESIONER SPESIFIK PROGRAM STUDI</Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:MergeAcross="3" ss:StyleID="SubTitle"><Data ss:Type="String">Program Studi: <?= self::xmlEscape($prodi) ?> | Angkatan: <?= self::xmlEscape($tahun) ?></Data></Cell>
   </Row>
   <Row ss:Height="12"/>

   <!-- Header Baris Pertanyaan -->
   <Row ss:Height="40">
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">No</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">NIM</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Nama Alumni</Data></Cell>
    <?php if ($includeProdiColumn) { ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Program Studi</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Fakultas</Data></Cell>
    <?php } ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Status Prodi</Data></Cell>
    <?php foreach ($questions as $q) {
        $kode = trim((string) $q->kode_pertanyaan);
        $label = trim((string) ($q->label_pertanyaan ?: $q->teks_pertanyaan));
        $headerText = "[{$kode}] {$label}";
        ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String"><?= self::xmlEscape($headerText) ?></Data></Cell>
    <?php } ?>
   </Row>

   <!-- Body Baris Responden -->
   <?php
   $no = 1;
        foreach ($alumnis as $row) {
            $isComplete = (bool) ($row->is_complete_prodi ?? false);
            $badgeStyle = $isComplete ? 'BadgeSudah' : 'BadgeBelum';
            $statusLabel = $isComplete ? 'Lengkap' : round((float) ($row->prodi_percentage ?? 0), 0).'%';
            ?>
   <Row ss:Height="22">
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="Number"><?= $no++ ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($row->nim) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama) ?></Data></Cell>
    <?php if ($includeProdiColumn) { ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_prodi ?: ($row->kode_prodi ?: '-')) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_fakultas ?: '-') ?></Data></Cell>
    <?php } ?>
    <Cell ss:StyleID="<?= $badgeStyle ?>"><Data ss:Type="String"><?= $statusLabel ?></Data></Cell>
    <?php foreach ($questions as $q) {
        $ans = $answersLookup[$row->biodata_id][$q->id] ?? null;
        $val = self::resolveQuestionValue($row, $q, $ans, $opsiLabelByQuestion, $opsiLabelById, true);
        ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($val) ?></Data></Cell>
    <?php } ?>
   </Row>
   <?php } ?>
  </Table>
 </Worksheet>
        <?php
    }

    /**
     * Lembar Kerja 4: Hasil Evaluasi Pengguna Lulusan / Atasan
     *
     * @param  Collection<int, object>  $alumnis
     * @param  Collection<int, object>  $questions
     * @param  Collection<int, EvaluasiAtasan>  $evaluasiMap
     */
    private static function renderSheetEvaluasiAtasan(
        Collection $alumnis,
        Collection $questions,
        Collection $evaluasiMap,
        string $prodi,
        string $tahun,
        bool $includeProdiColumn = false,
        array $opsiLabelByQuestion = [],
        array $opsiLabelById = []
    ): void {
        ?>
 <Worksheet ss:Name="Evaluasi Atasan">
  <Table ss:DefaultRowHeight="20">
   <Column ss:Width="40"/>
   <Column ss:Width="90"/>
   <Column ss:Width="180"/>
   <?php if ($includeProdiColumn) { ?>
   <Column ss:Width="160"/>
   <Column ss:Width="160"/>
   <?php } ?>
   <Column ss:Width="160"/>
   <Column ss:Width="150"/>
   <Column ss:Width="150"/>
   <Column ss:Width="110"/>
   <Column ss:Width="110"/>
   <Column ss:Width="130"/>
   <?php foreach ($questions as $q) { ?>
   <Column ss:Width="180"/>
   <?php } ?>

   <Row ss:Height="26">
    <Cell ss:MergeAcross="8" ss:StyleID="Title"><Data ss:Type="String">HASIL EVALUASI PENGGUNA LULUSAN (ATASAN ALUMNI)</Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:MergeAcross="8" ss:StyleID="SubTitle"><Data ss:Type="String">Program Studi: <?= self::xmlEscape($prodi) ?> | Angkatan: <?= self::xmlEscape($tahun) ?></Data></Cell>
   </Row>
   <Row ss:Height="12"/>

   <!-- Header Baris Pertanyaan -->
   <Row ss:Height="40">
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">No</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">NIM</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Nama Alumni</Data></Cell>
    <?php if ($includeProdiColumn) { ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Program Studi</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Fakultas</Data></Cell>
    <?php } ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Nama Perusahaan</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Nama Atasan</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Email Atasan</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Telepon Atasan</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Status Pengisian</Data></Cell>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String">Tanggal Pengisian</Data></Cell>
    <?php foreach ($questions as $q) {
        $kode = trim((string) $q->kode_pertanyaan);
        $label = trim((string) ($q->label_pertanyaan ?: $q->teks_pertanyaan));
        $headerText = "[{$kode}] {$label}";
        ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String"><?= self::xmlEscape($headerText) ?></Data></Cell>
    <?php } ?>
   </Row>

   <!-- Body Baris Alumni -->
   <?php
   $no = 1;
        foreach ($alumnis as $row) {
            $ev = $evaluasiMap->get($row->biodata_id);
            $atasanNama = $ev?->atasan?->nama ?: ($row->nama_atasan ?: '-');
            $atasanEmail = $ev?->atasan?->email ?: ($row->email_atasan ?: '-');
            $atasanTelp = $ev?->atasan?->telepon ?: ($row->telepon_atasan ?: '-');
            $perusahaanNama = $ev?->perusahaan?->nama_perusahaan ?: ($row->nama_perusahaan ?: '-');
            $isSubmitted = (bool) ($ev?->is_submitted ?? false);
            $statusLabel = $isSubmitted ? 'Sudah Diisi' : ($ev ? 'Menunggu Respon' : 'Belum Ada Data Atasan');
            $badgeStyle = $isSubmitted ? 'BadgeSudah' : ($ev ? 'TableBodyCenter' : 'BadgeBelum');
            $tglIsi = $ev?->submitted_at ? $ev->submitted_at->format('d-m-Y H:i') : '-';

            // Petakan jawaban butir evaluasi atasan berdasarkan pertanyaan_id
            $evAnswerMap = [];
            if ($ev && $ev->relationLoaded('respons')) {
                foreach ($ev->respons as $r) {
                    $evAnswerMap[$r->pertanyaan_id] = $r;
                }
            }
            ?>
   <Row ss:Height="22">
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="Number"><?= $no++ ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($row->nim) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama) ?></Data></Cell>
    <?php if ($includeProdiColumn) { ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_prodi ?: ($row->kode_prodi ?: '-')) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_fakultas ?: '-') ?></Data></Cell>
    <?php } ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($perusahaanNama) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($atasanNama) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($atasanEmail) ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($atasanTelp) ?></Data></Cell>
    <Cell ss:StyleID="<?= $badgeStyle ?>"><Data ss:Type="String"><?= $statusLabel ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($tglIsi) ?></Data></Cell>
    <?php foreach ($questions as $q) {
        $r = $evAnswerMap[$q->id] ?? null;
        $val = self::formatAnswerValue($r, $opsiLabelByQuestion[(int) $q->id] ?? [], $opsiLabelById);
        ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($val) ?></Data></Cell>
    <?php } ?>
   </Row>
   <?php } ?>
  </Table>
 </Worksheet>
        <?php
    }

    /**
     * Lembar Kerja 5: Data Terstruktur Profil Hasil Scraping LinkedIn
     *
     * @param  Collection<int, object>  $alumnis
     * @param  Collection<int, Collection<int, LinkedinSyncResult>>  $syncMap
     */
    private static function renderSheetLinkedIn(
        Collection $alumnis,
        Collection $syncMap,
        string $prodi,
        string $tahun,
        bool $includeProdiColumn = false
    ): void {
        $headers = [
            'No', 'NIM', 'Nama Alumni',
            ...($includeProdiColumn ? ['Program Studi', 'Fakultas'] : []),
            'Status LinkedIn', 'URL Profil LinkedIn',
            'Nama di LinkedIn', 'Headline LinkedIn', 'Tentang Profil (About)',
            'Perusahaan Terkini', 'Posisi Terkini', 'Divisi / Unit', 'Industri Perusahaan',
            'Periode Masa Kerja', 'Durasi Kerja', 'Lokasi Kerja',
            'Pendidikan LinkedIn', 'Daftar Keahlian (Skills)', 'Riwayat Pengalaman Kerja',
            'Sertifikasi', 'Koneksi & Followers', 'Tanggal Penarikan Data',
        ];
        ?>
 <Worksheet ss:Name="Data LinkedIn">
  <Table ss:DefaultRowHeight="20">
   <Column ss:Width="40"/>
   <Column ss:Width="90"/>
   <Column ss:Width="180"/>
   <?php if ($includeProdiColumn) { ?>
   <Column ss:Width="160"/>
   <Column ss:Width="160"/>
   <?php } ?>
   <Column ss:Width="120"/>
   <Column ss:Width="200"/>
   <Column ss:Width="160"/>
   <Column ss:Width="220"/>
   <Column ss:Width="250"/>
   <Column ss:Width="180"/>
   <Column ss:Width="160"/>
   <Column ss:Width="120"/>
   <Column ss:Width="150"/>
   <Column ss:Width="130"/>
   <Column ss:Width="100"/>
   <Column ss:Width="140"/>
   <Column ss:Width="220"/>
   <Column ss:Width="220"/>
   <Column ss:Width="250"/>
   <Column ss:Width="200"/>
   <Column ss:Width="130"/>
   <Column ss:Width="120"/>

   <Row ss:Height="26">
    <Cell ss:MergeAcross="4" ss:StyleID="Title"><Data ss:Type="String">DATA REKAM JEJAK KARIER LINKEDIN ALUMNI</Data></Cell>
   </Row>
   <Row ss:Height="18">
    <Cell ss:MergeAcross="4" ss:StyleID="SubTitle"><Data ss:Type="String">Program Studi: <?= self::xmlEscape($prodi) ?> | Angkatan: <?= self::xmlEscape($tahun) ?></Data></Cell>
   </Row>
   <Row ss:Height="12"/>

   <!-- Table Header -->
   <Row ss:Height="28">
    <?php foreach ($headers as $h) { ?>
    <Cell ss:StyleID="TableHeader"><Data ss:Type="String"><?= self::xmlEscape($h) ?></Data></Cell>
    <?php } ?>
   </Row>

   <!-- Body Baris LinkedIn -->
   <?php
   $no = 1;
        foreach ($alumnis as $row) {
            $syncList = $syncMap->get($row->biodata_id);
            /** @var LinkedinSyncResult|null $latestSync */
            $latestSync = $syncList ? $syncList->first() : null;

            $statusSync = 'Belum Sinkron';
            $badgeStyle = 'TableBodyCenter';
            if ($latestSync) {
                if ($latestSync->isApproved()) {
                    $statusSync = 'Disetujui (Approved)';
                    $badgeStyle = 'BadgeSudah';
                } elseif ($latestSync->isPending()) {
                    $statusSync = 'Menunggu Review';
                    $badgeStyle = 'TableBodyCenter';
                } elseif ($latestSync->isRejected()) {
                    $statusSync = 'Ditolak (Rejected)';
                    $badgeStyle = 'BadgeBelum';
                }
            }

            $preview = $latestSync ? $latestSync->getPreviewData() : [];
            $rawItem = $latestSync ? $latestSync->getProfileItem() : [];

            $liUrl = $latestSync?->linkedin_url ?: ($row->linkedin_url ?: ($row->linkedin_username ?: '-'));
            $liName = $latestSync ? ($preview['name'] ?? ($rawItem['full_name'] ?? ($rawItem['fullName'] ?? '-'))) : '-';
            $headline = $latestSync ? ($preview['headline'] ?? ($rawItem['headline'] ?? '-')) : '-';
            $about = $latestSync ? ($preview['about'] ?? ($rawItem['about'] ?? ($rawItem['summary'] ?? '-'))) : '-';
            $currentCompany = $latestSync ? ($preview['current_company'] ?? '-') : '-';
            $currentPosition = $latestSync ? ($preview['current_job'] ?? ($preview['current_position'] ?? '-')) : '-';
            $currentDivisi = $latestSync ? ($preview['current_divisi'] ?? '-') : '-';

            // Ekstraksi Industri Perusahaan dari Objek {id, name} maupun string
            $industry = $preview['industry'] ?? null;
            if (! $industry && ! empty($rawItem['industry'])) {
                $industry = is_array($rawItem['industry']) ? ($rawItem['industry']['name'] ?? null) : $rawItem['industry'];
            }
            if (! $industry && ! empty($rawItem['company_industry'])) {
                $industry = $rawItem['company_industry'];
            }
            $industry = $industry ?: '-';

            // Ekstraksi Periode Masa Kerja & Durasi
            $firstExp = ! empty($preview['experience']) && is_array($preview['experience']) ? $preview['experience'][0] : null;
            $periodeKerja = '-';
            $durasiKerja = '-';
            if ($firstExp) {
                if (! empty($firstExp['date'])) {
                    $periodeKerja = (string) $firstExp['date'];
                } elseif (! empty($firstExp['start_date']) || ! empty($firstExp['end_date'])) {
                    $st = is_array($firstExp['start_date']) ? ($firstExp['start_date']['text'] ?? '') : (string) $firstExp['start_date'];
                    $et = ! empty($firstExp['is_current']) ? 'Sekarang' : (is_array($firstExp['end_date']) ? ($firstExp['end_date']['text'] ?? '') : (string) ($firstExp['end_date'] ?? '-'));
                    $periodeKerja = trim(($st ?: '?').' s/d '.($et ?: '?'));
                }
                if (! empty($firstExp['time_period'])) {
                    $durasiKerja = (string) $firstExp['time_period'];
                }
            }

            // Lokasi Kerja
            $location = $preview['location'] ?? ($firstExp['location'] ?? '-');

            // Riwayat Pendidikan LinkedIn
            $eduLines = [];
            if (! empty($preview['education']) && is_array($preview['education'])) {
                foreach ($preview['education'] as $edu) {
                    $sch = $edu['school'] ?? '';
                    $deg = $edu['degree'] ?? '';
                    $fld = $edu['field_of_study'] ?? '';
                    $dt = $edu['date'] ?? '';
                    $part = array_filter([$sch, $deg, $fld, $dt]);
                    if (! empty($part)) {
                        $eduLines[] = implode(' - ', $part);
                    }
                }
            }
            $eduSummary = ! empty($eduLines) ? implode(' | ', $eduLines) : '-';

            // Keahlian / Skills (khusus hasil ekstraksi LinkedIn)
            $skillsList = ($latestSync && ! empty($preview['skills']) && is_array($preview['skills']))
                ? implode(', ', $preview['skills'])
                : '-';

            // Riwayat Pengalaman Kerja Lengkap (khusus hasil ekstraksi LinkedIn)
            $expLines = [];
            if ($latestSync && ! empty($preview['experiences']) && is_array($preview['experiences'])) {
                foreach ($preview['experiences'] as $exp) {
                    $t = $exp['position'] ?? ($exp['title'] ?? '');
                    $c = $exp['company'] ?? '';
                    $d = $exp['date'] ?? ($exp['time_period'] ?? '');
                    $line = trim("{$t} di {$c}");
                    if ($d) {
                        $line .= " ({$d})";
                    }
                    if ($line !== 'di' && $line !== '') {
                        $expLines[] = $line;
                    }
                }
            }
            $expHistory = ! empty($expLines) ? implode(' | ', $expLines) : '-';

            // Sertifikasi
            $certLines = [];
            if (! empty($preview['certifications']) && is_array($preview['certifications'])) {
                foreach ($preview['certifications'] as $cert) {
                    $ct = $cert['title'] ?? '';
                    $ca = $cert['issued_by'] ?? '';
                    if ($ct || $ca) {
                        $certLines[] = trim("{$ct}".($ca ? " ({$ca})" : ''));
                    }
                }
            }
            $certSummary = ! empty($certLines) ? implode(' | ', $certLines) : '-';

            // Koneksi & Followers
            $conn = $preview['connections'] ?? ($rawItem['connectionsCount'] ?? ($rawItem['li_number_connections'] ?? null));
            $foll = $preview['followers'] ?? ($rawItem['followerCount'] ?? ($rawItem['li_number_followers'] ?? null));
            $connFollText = ($conn !== null || $foll !== null) ? "{$conn} koneksi / {$foll} followers" : '-';

            $scrapedAt = $latestSync?->scraped_at ? $latestSync->scraped_at->format('d-m-Y H:i') : '-';
            ?>
   <Row ss:Height="22">
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="Number"><?= $no++ ?></Data></Cell>
    <Cell ss:StyleID="TextFormat"><Data ss:Type="String"><?= self::xmlEscape($row->nim) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama) ?></Data></Cell>
    <?php if ($includeProdiColumn) { ?>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_prodi ?: ($row->kode_prodi ?: '-')) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($row->nama_fakultas ?: '-') ?></Data></Cell>
    <?php } ?>
    <Cell ss:StyleID="<?= $badgeStyle ?>"><Data ss:Type="String"><?= $statusSync ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($liUrl) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($liName) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($headline) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($about) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($currentCompany) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($currentPosition) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($currentDivisi) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($industry) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($periodeKerja) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($durasiKerja) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($location) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($eduSummary) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($skillsList) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($expHistory) ?></Data></Cell>
    <Cell ss:StyleID="TableBody"><Data ss:Type="String"><?= self::xmlEscape($certSummary) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($connFollText) ?></Data></Cell>
    <Cell ss:StyleID="TableBodyCenter"><Data ss:Type="String"><?= self::xmlEscape($scrapedAt) ?></Data></Cell>
   </Row>
   <?php } ?>
  </Table>
 </Worksheet>
        <?php
    }

    /**
     * Mengambil daftar pertanyaan instrumen berdasarkan target kuesioner.
     *
     * @return Collection<int, object>
     */
    private static function getQuestionsByTarget(string $target, ?string $prodiId = null): Collection
    {
        $query = KuesionerPertanyaan::query()
            ->join('kuesioner_section_pertanyaan as sp', 'sp.pertanyaan_id', '=', 'kuesioner_pertanyaan.id')
            ->join('kuesioner_section as s', 's.id', '=', 'sp.section_id')
            ->where('s.target', $target)
            ->where('kuesioner_pertanyaan.is_active', true)
            ->where('s.is_active', true)
            ->where(function ($q) {
                $q->whereNull('sp.is_active')->orWhere('sp.is_active', true);
            })
            ->whereNotIn('kuesioner_pertanyaan.tipe', ['header', 'section_header']);

        if ($target === 'univ') {
            $query->where('kuesioner_pertanyaan.kode_pertanyaan', 'not like', 'BIO_%');
        }

        if ($target === 'prodi' && $prodiId) {
            $query->where('s.kode_prodi', $prodiId);
        }

        return $query->select([
            'kuesioner_pertanyaan.id',
            'kuesioner_pertanyaan.kode_pertanyaan',
            'kuesioner_pertanyaan.label_pertanyaan',
            'kuesioner_pertanyaan.teks_pertanyaan',
            'kuesioner_pertanyaan.tipe',
            's.judul as section_judul',
        ])
            ->orderBy('s.order', 'asc')
            ->orderBy('sp.order', 'asc')
            ->get();
    }

    /**
     * Memecahkan nilai pertanyaan kuesioner dengan fallback akurat ke field profil alumni
     * hanya apabila alumni sudah mengisi kuesioner universitas.
     *
     * @param  object  $alumni  Data baris alumni dari view agregat
     * @param  object  $pertanyaan  Master butir pertanyaan kuesioner
     * @param  object|null  $jawaban  Jawaban kuesioner alumni jika ada
     * @param  array<int, array<string, string>>  $opsiLabelByQuestion
     * @param  array<int, string>  $opsiLabelById
     */
    private static function resolveQuestionValue(
        object $alumni,
        object $pertanyaan,
        ?object $jawaban,
        array $opsiLabelByQuestion = [],
        array $opsiLabelById = [],
        bool $isUnivTarget = false
    ): string {
        $kode = strtoupper(trim((string) ($pertanyaan->kode_pertanyaan ?? '')));

        // 1. Jika ada respons tersimpan di kuesioner_jawaban dan tidak kosong, format sesuai tipe kanoniknya
        $formatted = self::formatAnswerValue(
            $jawaban,
            $opsiLabelByQuestion[(int) ($pertanyaan->id ?? 0)] ?? [],
            $opsiLabelById,
            $kode
        );
        if ($formatted !== '-') {
            return $formatted;
        }

        // 2. Untuk Kuesioner Univ, jangan mengisi fallback profil bila alumni sama sekali belum mengisi kuesioner
        if ($isUnivTarget && (int) ($alumni->total_answered_univ ?? 0) === 0) {
            return '-';
        }

        $careerCategory = self::normalizeCareerCategory($alumni->kategori_pekerjaan ?? null);
        $isWorking = in_array($careerCategory, ['Pekerja', 'Wiraswasta'], true);

        $companyAddressParts = array_filter([
            $alumni->alamat_perusahaan ?? null,
            ($alumni->jenis_lokasi_perusahaan ?? null) === 'Luar Negeri'
                ? ($alumni->nama_negara_perusahaan ?? null)
                : ($alumni->nama_kabupaten_perusahaan ?? null),
            ($alumni->jenis_lokasi_perusahaan ?? null) === 'Luar Negeri'
                ? null
                : ($alumni->nama_provinsi_perusahaan ?? null),
            $alumni->kode_pos_perusahaan ?? null,
        ]);
        $fullCompanyAddress = ! empty($companyAddressParts) ? implode(', ', $companyAddressParts) : '-';

        return match ($kode) {
            'BIO_WARGA_NEGARA' => (string) ($alumni->warga_negara ?: 'WNI'),
            'BIO_JK' => self::normalizeGenderLabel($alumni->jenis_kelamin ?? null),
            'BIO_TANGGAL_LAHIR' => $alumni->tanggal_lahir ? date('d-m-Y', strtotime((string) $alumni->tanggal_lahir)) : '-',
            'BIO_TGL_LULUS' => $alumni->tanggal_lulus ? date('d-m-Y', strtotime((string) $alumni->tanggal_lulus)) : '-',
            'BIO_JUDUL_TA' => (string) ($alumni->judul_ta ?: '-'),
            'BIO_PROVINSI' => (string) ($alumni->nama_provinsi ?: '-'),
            'BIO_KABUPATEN' => (string) ($alumni->nama_kabupaten ?: '-'),
            'BIO_KECAMATAN' => (string) ($alumni->kecamatan ?: '-'),
            'BIO_KELURAHAN' => (string) ($alumni->kelurahan ?: '-'),
            'BIO_KODE_POS' => (string) ($alumni->kode_pos ?: '-'),
            'BIO_LINKEDIN_URL' => (string) ($alumni->linkedin_url ?: ($alumni->linkedin_username ?: '-')),
            'BIO_LINKEDIN_USER' => (string) ($alumni->linkedin_username ?: '-'),
            'BIO_INSTAGRAM_URL' => (string) ($alumni->instagram_url ?: '-'),
            'BIO_FACEBOOK_URL' => (string) ($alumni->facebook_url ?: '-'),
            'BIO_SKILLS' => (string) ($alumni->skills ?: '-'),
            'BIO_EXPERIENCE' => (string) ($alumni->experience ?: '-'),
            'BIO_BIDANG_DIVISI' => $isWorking ? (string) ($alumni->divisi ?: ($alumni->bidang_pekerjaan ?: '-')) : '-',
            'BIO_INST_BENTUK' => $isWorking ? (string) ($alumni->jenis_perusahaan ?: '-') : '-',
            'BIO_INST_LOKASI' => $isWorking ? (string) ($alumni->jenis_lokasi_perusahaan ?: '-') : '-',
            'BIO_INST_NEGARA' => $isWorking ? (string) ($alumni->nama_negara_perusahaan ?: '-') : '-',
            'BIO_PEND_TINGKAT' => (string) ($alumni->pendidikan_tingkat ?: '-'),
            'BIO_PEND_KAMPUS' => (string) ($alumni->perguruan_tinggi ?: '-'),
            'BIO_PEND_PRODI' => (string) ($alumni->pendidikan_prodi ?: '-'),
            'F1' => (string) ($alumni->nim ?: '-'),
            'F2A' => (string) ($alumni->nama ?: '-'),
            'F2B' => (string) ($alumni->nomor_telepon ?: '-'),
            'F2C' => (string) ($alumni->email_pribadi ?: ($alumni->email ?: '-')),
            'F2D' => (string) ($alumni->alamat ?: '-'),
            'F2E', 'F5B' => $isWorking ? (string) ($alumni->nama_perusahaan ?: '-') : '-',
            'F2E1' => $isWorking ? (string) ($alumni->nama_atasan ?: '-') : '-',
            'F2E2' => $isWorking ? (string) ($alumni->telepon_atasan ?: '-') : '-',
            'F2E3' => $isWorking ? (string) ($alumni->email_atasan ?: '-') : '-',
            'F2F', 'F510' => $isWorking ? $fullCompanyAddress : '-',
            'F2G' => $isWorking ? (string) ($alumni->posisi_jabatan ?: '-') : '-',
            'F2H', 'F5D' => $isWorking ? (string) ($alumni->skala_perusahaan ?: '-') : '-',
            'F5A1' => $isWorking
                ? (string) (($alumni->jenis_lokasi_perusahaan ?? null) === 'Luar Negeri'
                    ? ($alumni->nama_negara_perusahaan ?: '-')
                    : ($alumni->nama_provinsi_perusahaan ?: '-'))
                : '-',
            'F5A2' => $isWorking
                ? (string) (($alumni->jenis_lokasi_perusahaan ?? null) === 'Luar Negeri'
                    ? ($alumni->nama_negara_perusahaan ?: '-')
                    : ($alumni->nama_kabupaten_perusahaan ?: '-'))
                : '-',
            'F5C' => $careerCategory === 'Wiraswasta' ? (string) ($alumni->posisi_wiraswasta ?: '-') : '-',
            'F11' => $isWorking ? (string) ($alumni->jenis_perusahaan ?: '-') : '-',
            'F505' => ($isWorking && is_numeric($alumni->gaji) && (float) $alumni->gaji > 0)
                ? (string) (int) round((float) $alumni->gaji)
                : '-',
            default => '-',
        };
    }

    /**
     * Menyeragamkan label kategori karier agar konsisten dengan pilihan form profil alumni.
     */
    private static function normalizeCareerCategory(?string $raw): string
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '') {
            return '-';
        }

        $lower = mb_strtolower($trimmed);
        if (in_array($lower, ['pekerja', 'bekerja', 'bekerja (full time)', 'bekerja (part time)', 'bekerja (full time/part time)', 'pekerja / karyawan'], true)) {
            return 'Pekerja';
        }
        if (in_array($lower, ['wiraswasta', 'wirausaha', 'freelance / konsultan mandiri', 'freelancer', 'wiraswasta/perusahaan sendiri'], true)) {
            return 'Wiraswasta';
        }
        if (str_contains($lower, 'melanjutkan pendidikan')) {
            return 'Melanjutkan Pendidikan';
        }
        if (str_contains($lower, 'mencari kerja')) {
            return 'Mencari Kerja';
        }
        if (str_contains($lower, 'belum memungkinkan') || $lower === 'tidak bekerja' || $lower === 'belum bekerja') {
            return 'Belum Memungkinkan Bekerja';
        }

        return $trimmed;
    }

    /**
     * Menyeragamkan label jenis kelamin.
     */
    private static function normalizeGenderLabel(?string $raw): string
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '') {
            return '-';
        }

        $lower = mb_strtolower($trimmed);
        if ($lower === 'l' || str_contains($lower, 'laki')) {
            return 'Laki-laki';
        }
        if ($lower === 'p' || str_contains($lower, 'perempuan')) {
            return 'Perempuan';
        }

        return $trimmed;
    }

    /**
     * Memformat objek KuesionerJawaban menjadi string jawaban yang ramah dibaca manusia,
     * serta menormalisasi kode opsi / opsi_id / format waktu F3 / angka desimal ke bentuk kanonik.
     *
     * @param  array<string, string>  $opsiMap
     * @param  array<int, string>  $opsiById
     */
    private static function formatAnswerValue(?object $jawaban, array $opsiMap = [], array $opsiById = [], string $kode = ''): string
    {
        if (! $jawaban) {
            return '-';
        }

        $kodeUpper = strtoupper($kode !== '' ? $kode : trim((string) ($jawaban->kode_pertanyaan ?? '')));

        if ($kodeUpper === 'F3' && filled($jawaban->jawaban_teks ?? null)) {
            return self::normalizeF3Text((string) $jawaban->jawaban_teks);
        }

        if ($kodeUpper === 'F505' && filled($jawaban->jawaban_teks ?? null) && is_numeric($jawaban->jawaban_teks)) {
            $intVal = (int) round((float) $jawaban->jawaban_teks);

            return $intVal > 0 ? (string) $intVal : '-';
        }

        if (in_array($kodeUpper, ['BIO_TANGGAL_LAHIR', 'BIO_TGL_LULUS'], true) && filled($jawaban->jawaban_teks ?? null)) {
            $ts = strtotime((string) $jawaban->jawaban_teks);

            return $ts !== false ? date('d-m-Y', $ts) : (string) $jawaban->jawaban_teks;
        }

        if (! empty($jawaban->opsi_id) && isset($opsiById[(int) $jawaban->opsi_id]) && $kodeUpper !== 'F3') {
            return $opsiById[(int) $jawaban->opsi_id];
        }

        if (filled($jawaban->jawaban_teks ?? null)) {
            $rawText = trim((string) $jawaban->jawaban_teks);
            if ($rawText !== '' && isset($opsiMap[$rawText])) {
                return $opsiMap[$rawText];
            }

            return $rawText;
        }

        if (! empty($jawaban->jawaban_json)) {
            $json = is_string($jawaban->jawaban_json) ? json_decode($jawaban->jawaban_json, true) : $jawaban->jawaban_json;
            if (is_array($json)) {
                if (isset($json['catatan'])) {
                    return (string) $json['catatan'];
                }

                if (isset($json['selected'])) {
                    $sel = trim((string) $json['selected']);
                    $inp = trim((string) ($json['input'] ?? ''));
                    if ($kodeUpper === 'F3') {
                        return self::normalizeF3Text($inp !== '' ? "{$sel}: {$inp}" : $sel);
                    }

                    return $inp !== '' ? "{$sel}: {$inp}" : ($opsiMap[$sel] ?? $sel);
                }

                $mapped = array_map(function ($item) use ($opsiMap): string {
                    $val = trim((string) $item);

                    return $opsiMap[$val] ?? (string) $item;
                }, $json);

                return implode(', ', $mapped);
            }
        }

        return '-';
    }

    /**
     * Menyeragamkan teks jawaban F3 agar selalu sesuai format input UI alumni.
     */
    private static function normalizeF3Text(string $raw): string
    {
        $text = trim($raw);
        if ($text === '') {
            return '-';
        }

        if (stripos($text, 'tidak mencari kerja') !== false) {
            return 'Saya tidak mencari kerja';
        }

        if (preg_match('/^(sebelum|sesudah|setelah)\s+lulus(?:\s*\.\.\.\s*bulan)?\s*:?\s*(\d+)?(?:\s*bulan)?$/iu', $text, $m)) {
            $prefix = strtolower($m[1]) === 'sebelum' ? 'Sebelum lulus ... bulan' : 'Sesudah lulus ... bulan';
            $months = isset($m[2]) && $m[2] !== '' ? trim($m[2]) : '';

            return $months !== '' ? "{$prefix}: {$months}" : $prefix;
        }

        return $text;
    }

    /**
     * Helper sanitasi string XML untuk keamanan output berkas SpreadsheetML.
     */
    private static function xmlEscape(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
