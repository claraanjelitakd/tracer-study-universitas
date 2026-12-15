<?php

namespace App\Http\Controllers\Alumni\Kuesioner;

use App\Http\Controllers\Controller;
use App\Models\Kuesioner;
use App\Models\KuesionerJawaban;
use App\Models\KuesionerPertanyaan;
use App\Models\KuesionerSection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * SimpanJawabanController
 *
 * Menangani validasi dan persistensi array jawaban kuesioner tracer study alumni
 * ke tabel `kuesioner_jawaban`. Pembaruan profil, perusahaan, dan atasan dikelola
 * sepenuhnya melalui modul Profil & Karier (`SimpanProfilController`).
 */
class SimpanJawabanController extends Controller
{
    /**
     * Simpan respon kuesioner tracer study
     */
    public function store(Request $request): RedirectResponse
    {
        return $this->simpanJawabanKuesioner($request);
    }

    /**
     * Mengonversi input jawaban apa pun ke bentuk string yang bersih dan representatif.
     */
    private function flattenToString(mixed $value): string
    {
        if (is_array($value)) {
            // 1. Jika memiliki struktur radio_input (selected / pilihan & input / text)
            if (isset($value['selected']) || isset($value['pilihan'])) {
                $sel = $value['selected'] ?? ($value['pilihan'] ?? '');
                $inp = $value['input'] ?? ($value['text'] ?? '');
                if (is_scalar($sel) && trim((string) $sel) !== '') {
                    $selStr = trim((string) $sel);

                    return (is_scalar($inp) && trim((string) $inp) !== '')
                        ? $selStr.': '.trim((string) $inp)
                        : $selStr;
                }
            }

            // 2. Jika merupakan array umum, ekstrak secara rekursif
            $parts = [];
            foreach ($value as $item) {
                $str = $this->flattenToString($item);
                if ($str !== '') {
                    $parts[] = $str;
                }
            }

            return implode(', ', array_unique($parts));
        }

        // 3. Jika skalar (string / number / float) dan bukan boolean
        if (is_scalar($value) && ! is_bool($value)) {
            return trim((string) $value);
        }

        return '';
    }

    /**
     * Method pemroses utama penyimpanan jawaban kuesioner alumni
     */
    public function simpanJawabanKuesioner(Request $request): RedirectResponse
    {
        // 1. Validasi keberadaan profil alumni
        $pengguna = $request->user();
        $biodata = $pengguna->biodata;

        if (! $biodata) {
            return redirect()->back()->with('error', 'Data biodata alumni tidak ditemukan.');
        }

        // 2. Ambil data array jawaban dari request form
        $jawabanMasuk = $request->input('answers', []);
        if (empty($jawabanMasuk) || ! is_array($jawabanMasuk)) {
            return redirect()->back()->with('error', 'Tidak ada data jawaban yang dikirim.');
        }

        // 3. Filter key numerik (ID butir pertanyaan), abaikan key suffix '_custom'.
        $kumpulanIdPertanyaan = array_filter(array_keys($jawabanMasuk), 'is_numeric');

        // Muat metadata seluruh pertanyaan yang dikirim beserta opsi dan relasi sectionnya dalam satu query.
        $pertanyaanModels = KuesionerPertanyaan::whereIn('id', $kumpulanIdPertanyaan)
            ->with(['opsi', 'sections'])
            ->get()
            ->keyBy('id');

        // Ambil section default universitas dan ID kuesioner aktif sebagai fallback penyimpanan.
        $defaultUnivSection = KuesionerSection::where('target', 'univ')->first();
        $activeKuesionerId = Kuesioner::where('is_active', true)->value('id') ?? Kuesioner::value('id');

        // Ambil riwayat respon kuesioner yang sudah tersimpan untuk mencegah N+1 query updateOrCreate.
        $existingAnswers = KuesionerJawaban::where('biodata_id', $biodata->id)
            ->where('responden_type', 'alumni')
            ->whereIn('pertanyaan_id', $kumpulanIdPertanyaan)
            ->get()
            ->keyBy('pertanyaan_id');

        // Validasi konsistensi pipeline rekrutmen: Wawancara (F7A) <= Respons (F7) <= Dilamar (F6).
        $pertanyaanF6 = $pertanyaanModels->first(fn ($p) => strtoupper((string) $p->kode_pertanyaan) === 'F6');
        $pertanyaanF7 = $pertanyaanModels->first(fn ($p) => strtoupper((string) $p->kode_pertanyaan) === 'F7');
        $pertanyaanF7a = $pertanyaanModels->first(fn ($p) => strtoupper((string) $p->kode_pertanyaan) === 'F7A');

        // Tolak penyimpanan jika jumlah perusahaan yang merespons (F7) melebihi jumlah yang dilamar (F6).
        if ($pertanyaanF6 && $pertanyaanF7 && isset($jawabanMasuk[$pertanyaanF6->id], $jawabanMasuk[$pertanyaanF7->id])) {
            $f6Val = is_numeric($jawabanMasuk[$pertanyaanF6->id]) ? (float) $jawabanMasuk[$pertanyaanF6->id] : null;
            $f7Val = is_numeric($jawabanMasuk[$pertanyaanF7->id]) ? (float) $jawabanMasuk[$pertanyaanF7->id] : null;
            if ($f6Val !== null && $f7Val !== null && $f7Val > $f6Val) {
                return redirect()->back()->withErrors([
                    'answers.'.$pertanyaanF7->id => 'Jumlah perusahaan yang merespons (F7) tidak boleh melebihi jumlah perusahaan yang dilamar (F6).',
                ])->withInput();
            }
        }

        // Tolak penyimpanan jika jumlah panggilan wawancara (F7a) melebihi jumlah perusahaan yang merespons (F7).
        if ($pertanyaanF7 && $pertanyaanF7a && isset($jawabanMasuk[$pertanyaanF7->id], $jawabanMasuk[$pertanyaanF7a->id])) {
            $f7Val = is_numeric($jawabanMasuk[$pertanyaanF7->id]) ? (float) $jawabanMasuk[$pertanyaanF7->id] : null;
            $f7aVal = is_numeric($jawabanMasuk[$pertanyaanF7a->id]) ? (float) $jawabanMasuk[$pertanyaanF7a->id] : null;
            if ($f7Val !== null && $f7aVal !== null && $f7aVal > $f7Val) {
                return redirect()->back()->withErrors([
                    'answers.'.$pertanyaanF7a->id => 'Jumlah panggilan wawancara (F7a) tidak boleh melebihi jumlah perusahaan yang merespons (F7).',
                ])->withInput();
            }
        }

        // Validasi rentang waktu memperoleh pekerjaan: F502 maksimal 6 bulan dan F506 minimal 7 bulan.
        $pertanyaanF502 = $pertanyaanModels->first(fn ($p) => strtoupper((string) $p->kode_pertanyaan) === 'F502');
        $pertanyaanF506 = $pertanyaanModels->first(fn ($p) => strtoupper((string) $p->kode_pertanyaan) === 'F506');

        if ($pertanyaanF502 && isset($jawabanMasuk[$pertanyaanF502->id]) && is_numeric($jawabanMasuk[$pertanyaanF502->id])) {
            $f502Val = (float) $jawabanMasuk[$pertanyaanF502->id];
            if ($f502Val < 0 || $f502Val > 6) {
                return redirect()->back()->withErrors([
                    'answers.'.$pertanyaanF502->id => 'Waktu memperoleh pekerjaan (F502) harus berada di rentang 0 sampai 6 bulan.',
                ])->withInput();
            }
        }

        if ($pertanyaanF506 && isset($jawabanMasuk[$pertanyaanF506->id]) && is_numeric($jawabanMasuk[$pertanyaanF506->id])) {
            $f506Val = (float) $jawabanMasuk[$pertanyaanF506->id];
            if ($f506Val < 7) {
                return redirect()->back()->withErrors([
                    'answers.'.$pertanyaanF506->id => 'Waktu memperoleh pekerjaan lebih dari 6 bulan (F506) minimal 7 bulan.',
                ])->withInput();
            }
        }

        $hasProfileFieldChanges = false;

        foreach ($jawabanMasuk as $idPertanyaan => $jawaban) {
            if (is_string($idPertanyaan) && str_ends_with($idPertanyaan, '_custom')) {
                continue;
            }

            if (! is_numeric($idPertanyaan)) {
                continue;
            }

            $pertanyaan = $pertanyaanModels[$idPertanyaan] ?? null;
            if (! $pertanyaan) {
                continue;
            }

            $customText = isset($jawabanMasuk[$idPertanyaan.'_custom']) ? trim((string) $jawabanMasuk[$idPertanyaan.'_custom']) : null;

            $answerText = null;
            $answerJson = null;

            /**
             * Jawaban memakai dua wadah kanonik: jawaban_teks untuk nilai scalar
             * atau representasi baca, dan jawaban_json untuk data terstruktur.
             * Tipe master menentukan normalisasi sebelum kedua wadah tersebut
             * diisi; tipe angka tetap perlu divalidasi/cast saat dianalisis.
             */
            switch ($pertanyaan->tipe) {
                case 'multiple_choice':
                case 'checkbox':
                case 'multiple_choice_text':
                    if (is_array($jawaban)) {
                        $processedArray = [];
                        foreach ($jawaban as $item) {
                            $textItem = $this->flattenToString($item);
                            if ($textItem === '') {
                                continue;
                            }
                            $isLainnya = str_contains(strtolower($textItem), 'lainnya')
                                || str_contains(strtolower($textItem), 'tuliskan')
                                || str_contains(strtolower($textItem), '...')
                                || str_starts_with($textItem, 'Lainnya: ');

                            if ($isLainnya && ! empty($customText)) {
                                $processedArray[] = 'Lainnya: '.$customText;
                            } else {
                                $processedArray[] = $textItem;
                            }
                        }
                        if (! empty($processedArray)) {
                            $answerJson = array_values(array_unique($processedArray));
                            $answerText = implode(', ', $answerJson);
                        }
                    } elseif (is_scalar($jawaban) && ! is_bool($jawaban) && trim((string) $jawaban) !== '') {
                        $textVal = trim((string) $jawaban);
                        $answerJson = [$textVal];
                        $answerText = $textVal;
                    }
                    break;

                case 'rating_5':
                case 'single_choice':
                case 'radio':
                case 'dropdown':
                case 'searchable_select':
                    $textVal = $this->flattenToString($jawaban);

                    if ($textVal !== '') {
                        $isLainnya = str_contains(strtolower($textVal), 'lainnya')
                            || str_contains(strtolower($textVal), 'tuliskan')
                            || str_contains(strtolower($textVal), '...')
                            || str_starts_with($textVal, 'Lainnya: ');

                        if ($isLainnya && ! empty($customText)) {
                            $answerText = 'Lainnya: '.$customText;
                            $answerJson = ['selected' => $textVal, 'custom' => $customText];
                        } else {
                            $answerText = $textVal;
                        }
                    }
                    break;

                case 'radio_input':
                case 'radio_text':
                    if (is_array($jawaban)) {
                        $selected = trim((string) ($jawaban['selected'] ?? ($jawaban['pilihan'] ?? '')));
                        $inputVal = trim((string) ($jawaban['input'] ?? ($jawaban['text'] ?? '')));
                        $inputsMap = is_array($jawaban['inputs'] ?? null) ? $jawaban['inputs'] : [];

                        // Opsi "Sebelum lulus" pada F3 tidak memerlukan isian bulan, sehingga teks "... bulan" dibersihkan.
                        if (
                            strtoupper((string) $pertanyaan->kode_pertanyaan) === 'F3'
                            && str_contains(strtolower($selected), 'sebelum lulus')
                            && $inputVal === ''
                        ) {
                            $selected = 'Sebelum lulus';
                        }

                        if (! empty($selected)) {
                            $answerJson = [
                                'selected' => $selected,
                                'input' => $inputVal,
                                'inputs' => $inputsMap,
                            ];
                            $answerText = ! empty($inputVal) ? "{$selected}: {$inputVal}" : $selected;
                        }
                    } elseif (is_scalar($jawaban) && ! is_bool($jawaban) && trim((string) $jawaban) !== '') {
                        $answerText = trim((string) $jawaban);
                        if (
                            strtoupper((string) $pertanyaan->kode_pertanyaan) === 'F3'
                            && str_contains(strtolower($answerText), 'sebelum lulus')
                        ) {
                            $answerText = 'Sebelum lulus';
                        }
                        $answerJson = ['selected' => $answerText, 'input' => ''];
                    }
                    break;

                case 'matrix':
                case 'matrix_dual':
                case 'multiple_textbox':
                    if (is_array($jawaban)) {
                        $answerJson = $jawaban;
                        $answerText = json_encode($jawaban, JSON_UNESCAPED_UNICODE);
                    } elseif (is_string($jawaban) && trim($jawaban) !== '') {
                        $decoded = json_decode($jawaban, true);
                        if (is_array($decoded)) {
                            $answerJson = $decoded;
                            $answerText = $jawaban;
                        } else {
                            $answerText = trim($jawaban);
                        }
                    }
                    break;

                case 'multiple_number':
                    // Simpan nominal Rupiah apa adanya tanpa pengalian otomatis * 1000 agar input < 1 juta tidak berubah ratusan juta.
                    if (is_array($jawaban)) {
                        $formattedNumbers = [];
                        $total = 0;
                        $opsiList = $pertanyaan->opsi->keyBy('kode_opsi');
                        $parts = [];

                        foreach ($jawaban as $k => $v) {
                            if ($k === 'total') {
                                continue;
                            }
                            $num = is_numeric($v) ? (float) $v : 0;
                            $intNum = (int) $num;
                            $formattedNumbers[$k] = $intNum;
                            $total += $intNum;

                            $optLabel = $opsiList->get($k)?->label ?? $k;
                            $parts[] = "{$optLabel}: Rp ".number_format($intNum, 0, ',', '.');
                        }

                        $formattedNumbers['total'] = $total;
                        $parts[] = 'Total Pendapatan: Rp '.number_format($total, 0, ',', '.');

                        $answerJson = $formattedNumbers;
                        $answerText = implode(', ', $parts);
                    } elseif (is_numeric($jawaban)) {
                        $num = (float) $jawaban;
                        $intNum = (int) $num;
                        $answerText = (string) $intNum;
                        $answerJson = ['value' => $intNum, 'total' => $intNum];
                    }
                    break;

                case 'date':
                case 'text':
                case 'textarea':
                case 'number':
                default:
                    $strVal = $this->flattenToString($jawaban);
                    if ($strVal !== '') {
                        $answerText = $strVal;
                    }
                    break;
            }

            // Tentukan section tujuan
            $targetSectionId = $pertanyaan->sections->first()?->id ?? $defaultUnivSection?->id;

            // Cari opsi pencocokan
            $opsi = null;
            $kodeOpsiResult = null;

            if (! empty($answerText)) {
                $opsi = $pertanyaan->opsi->first(fn ($o) => strcasecmp($o->label, $answerText) === 0 || $o->kode_opsi === $answerText);
                $kodeOpsiResult = $opsi?->kode_opsi;
            }

            if (empty($kodeOpsiResult) && ! empty($answerJson) && is_array($answerJson)) {
                $matchingCodes = $pertanyaan->opsi
                    ->filter(fn ($o) => in_array($o->label, $answerJson, true) || in_array($o->kode_opsi, $answerJson, true))
                    ->pluck('kode_opsi')
                    ->filter()
                    ->values()
                    ->all();
                if (! empty($matchingCodes)) {
                    $kodeOpsiResult = json_encode($matchingCodes, JSON_UNESCAPED_UNICODE);
                }
            }

            // Simpan langsung ke kuesioner_jawaban terpadu (lewati query jika data jawaban identik)
            $targetKuesionerId = $pertanyaan->sections->first()?->kuesioner_id
                ?? $defaultUnivSection?->kuesioner_id
                ?? $activeKuesionerId;

            $existing = $existingAnswers->get($pertanyaan->id);

            // Jika jawaban kosong (misal dibersihkan karena percabangan F504/F8), hapus record lama jika ada dan jangan simpan baris kosong.
            if ($answerText === null && $answerJson === null) {
                if ($existing) {
                    $existing->delete();
                }

                continue;
            }

            $payloadJawaban = [
                'kuesioner_id' => $targetKuesionerId,
                'section_id' => $targetSectionId,
                'evaluasi_atasan_id' => null,
                'kode_pertanyaan' => $pertanyaan->kode_pertanyaan,
                'opsi_id' => $opsi?->id,
                'kode_opsi' => $kodeOpsiResult,
                'jawaban_teks' => $answerText,
                'jawaban_json' => $answerJson,
            ];

            if ($existing) {
                $isIdentical = (string) $existing->jawaban_teks === (string) $answerText
                    && $existing->jawaban_json == $answerJson
                    && (int) $existing->opsi_id === (int) ($opsi?->id ?? 0)
                    && (string) $existing->kode_opsi === (string) ($kodeOpsiResult ?? '');

                if (! $isIdentical) {
                    $existing->update($payloadJawaban);
                }
            } else {
                KuesionerJawaban::create(array_merge([
                    'responden_type' => 'alumni',
                    'biodata_id' => $biodata->id,
                    'pertanyaan_id' => $pertanyaan->id,
                ], $payloadJawaban));
            }
        }

        return redirect()->back()->with('success', 'Jawaban berhasil disimpan.');
    }
}
