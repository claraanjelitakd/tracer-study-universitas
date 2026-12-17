<?php

namespace App\Http\Controllers\SuperAdmin\KelolaPertanyaan;

use App\Http\Controllers\Controller;
use App\Models\KuesionerOpsi;
use App\Models\KuesionerPertanyaan;
use App\Models\KuesionerSectionPertanyaan;
use App\Models\LogActivity;
use App\Services\Kuesioner\CanonicalQuestionRegistry;
use App\Services\Kuesioner\QuestionDefaultOptionsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Class SimpanPertanyaanController
 *
 * Fungsi:
 * Controller khusus untuk menangani aksi manipulasi data butir pertanyaan kuesioner universitas:
 * 1. Tambah pertanyaan baru (store)
 * 2. Perbarui data pertanyaan (update)
 * 3. Hapus pertanyaan beserta opsinya (destroy)
 * 4. Pindah urutan pertanyaan naik/turun dalam section yang sama (reorder)
 * 5. Toggle visibilitas kuesioner / profil (toggleVisibility)
 */
class SimpanPertanyaanController extends Controller
{
    /**
     * Menyimpan butir pertanyaan baru ke dalam database.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'section_id' => 'required|exists:kuesioner_section,id',
            'kode_pertanyaan' => 'required|string|max:50|unique:kuesioner_pertanyaan,kode_pertanyaan',
            'label_pertanyaan' => 'nullable|string|max:255',
            'subpertanyaan' => 'required|string',
            'type' => 'required|string|in:radio,single_choice,radio_input,radio_text,multiple_choice,checkbox,multiple_choice_text,rating_5,multiple_number,matrix,matrix_dual,multiple_textbox,text,textarea,number,date,time,dropdown,searchable_select,file,header',
            'keterangan' => 'nullable|string|max:500',
            'wajib' => 'required|boolean',
            'tampil_di' => 'nullable|string|in:kuesioner,profile,profil,both,hidden,none',
            'profil_step' => 'nullable|integer|in:1,2,3',
            'order' => 'nullable|integer',
            'options' => 'nullable|array',
            'options.*.code' => 'nullable|string|max:50|distinct',
            'options.*.label' => 'required_with:options.*.code|nullable|string',
            'options.*.jump_to' => 'nullable|string|max:50',
        ]);

        $sectionId = (int) $validated['section_id'];

        if (empty($validated['order'])) {
            $validated['order'] = (int) ((KuesionerSectionPertanyaan::where('section_id', $sectionId)->max('order') ?? 0) + 1);
        }

        if (empty($validated['tampil_di'])) {
            $validated['tampil_di'] = 'kuesioner';
        }

        if (empty($validated['keterangan'])) {
            $validated['keterangan'] = QuestionDefaultOptionsService::getDefaultInstruction($validated['type']);
        }

        $pertanyaan = DB::transaction(function () use ($validated, $sectionId, $request) {
            $pertanyaan = KuesionerPertanyaan::create([
                'kode_pertanyaan' => trim($validated['kode_pertanyaan']),
                'label_pertanyaan' => filled($validated['label_pertanyaan'] ?? null) ? trim($validated['label_pertanyaan']) : null,
                'teks_pertanyaan' => trim($validated['subpertanyaan']),
                'tipe' => $validated['type'],
                'keterangan' => $validated['keterangan'],
                'pemilik_kode_prodi' => null,
                'is_reusable' => true,
                'is_active' => true,
            ]);

            KuesionerSectionPertanyaan::create([
                'section_id' => $sectionId,
                'pertanyaan_id' => $pertanyaan->id,
                'order' => (int) $validated['order'],
                'wajib' => (bool) $validated['wajib'],
                'tampil_di' => $validated['tampil_di'],
                'profil_step' => isset($validated['profil_step']) ? (int) $validated['profil_step'] : null,
            ]);

            if ($request->has('options') && is_array($validated['options'] ?? null) && count($validated['options']) > 0) {
                foreach ($validated['options'] as $index => $option) {
                    $label = trim((string) ($option['label'] ?? ''));
                    if ($label === '') {
                        continue;
                    }

                    $optionOrder = $index + 1;
                    $optionCode = trim((string) ($option['code'] ?? '')) ?: $pertanyaan->kode_pertanyaan.'-'.str_pad((string) $optionOrder, 2, '0', STR_PAD_LEFT);
                    KuesionerOpsi::updateOrCreate(
                        [
                            'pertanyaan_id' => $pertanyaan->id,
                            'kode_opsi' => $optionCode,
                        ],
                        [
                            'label' => $label,
                            'nilai_skor' => $pertanyaan->tipe === 'rating_5' ? $optionOrder : null,
                            'lompat_ke_pertanyaan_id' => filled($option['jump_to'] ?? null) ? trim((string) $option['jump_to']) : null,
                            'order' => $optionOrder,
                        ]
                    );
                }
            } else {
                QuestionDefaultOptionsService::generateForUnifiedQuestion($pertanyaan);
            }

            return $pertanyaan;
        });

        LogActivity::record('KUESIONER_UNIV_QUESTION_CREATED', 'Membuat pertanyaan kuesioner universitas: '.$pertanyaan->kode_pertanyaan.'.', $pertanyaan, null, $validated);

        return redirect()->back()->with('success', 'Pertanyaan baru beserta pilihan opsi jawaban default berhasil ditambahkan.');
    }

    /**
     * Memperbarui data butir pertanyaan yang sudah ada.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $pertanyaan = KuesionerPertanyaan::findOrFail($id);

        $validated = $request->validate([
            'section_id' => 'required|exists:kuesioner_section,id',
            'kode_pertanyaan' => 'required|string|max:50|unique:kuesioner_pertanyaan,kode_pertanyaan,'.$pertanyaan->id,
            'label_pertanyaan' => 'nullable|string|max:255',
            'subpertanyaan' => 'required|string',
            'type' => 'required|string|in:radio,single_choice,radio_input,radio_text,multiple_choice,checkbox,multiple_choice_text,rating_5,multiple_number,matrix,matrix_dual,multiple_textbox,text,textarea,number,date,time,dropdown,searchable_select,file,header',
            'keterangan' => 'nullable|string|max:500',
            'wajib' => 'required|boolean',
            'tampil_di' => 'nullable|string|in:kuesioner,profile,profil,both,hidden,none',
            'profil_step' => 'nullable|integer|in:1,2,3',
            'order' => 'nullable|integer',
        ]);

        $submittedCode = trim($validated['kode_pertanyaan']);
        $currentCode = trim((string) $pertanyaan->kode_pertanyaan);

        // Kode pertanyaan kanonik terhubung langsung ke analitik, view database, dan modul profil sehingga kodenya tidak boleh diubah.
        if (CanonicalQuestionRegistry::isCanonicalCode($currentCode) && strtoupper($submittedCode) !== strtoupper($currentCode)) {
            $description = CanonicalQuestionRegistry::describe($currentCode);
            $detail = $description ? " ({$description})" : '';

            return redirect()->back()->withErrors([
                'kode_pertanyaan' => "Kode pertanyaan kanonik [{$currentCode}]{$detail} tidak dapat diubah karena terhubung langsung ke sistem analitik dan modul profil.",
            ]);
        }

        $sectionId = (int) $validated['section_id'];

        DB::transaction(function () use ($pertanyaan, $validated, $sectionId) {
            $pertanyaan->update([
                'kode_pertanyaan' => trim($validated['kode_pertanyaan']),
                'label_pertanyaan' => filled($validated['label_pertanyaan'] ?? null) ? trim($validated['label_pertanyaan']) : null,
                'teks_pertanyaan' => trim($validated['subpertanyaan']),
                'tipe' => $validated['type'],
                'keterangan' => $validated['keterangan'] ?? $pertanyaan->keterangan,
            ]);

            $sp = KuesionerSectionPertanyaan::where('pertanyaan_id', $pertanyaan->id)->first();
            $profilStep = array_key_exists('profil_step', $validated) ? ($validated['profil_step'] !== null ? (int) $validated['profil_step'] : null) : null;

            if ($sp) {
                $sp->update([
                    'section_id' => $sectionId,
                    'order' => $validated['order'] ?? $sp->order,
                    'wajib' => (bool) $validated['wajib'],
                    'tampil_di' => $validated['tampil_di'] ?? $sp->tampil_di,
                    'profil_step' => $profilStep,
                ]);
            } else {
                KuesionerSectionPertanyaan::create([
                    'section_id' => $sectionId,
                    'pertanyaan_id' => $pertanyaan->id,
                    'order' => $validated['order'] ?? 1,
                    'wajib' => (bool) $validated['wajib'],
                    'tampil_di' => $validated['tampil_di'] ?? 'kuesioner',
                    'profil_step' => $profilStep,
                ]);
            }
        });

        LogActivity::record('KUESIONER_UNIV_QUESTION_UPDATED', 'Memperbarui pertanyaan kuesioner universitas: '.$pertanyaan->kode_pertanyaan.'.', $pertanyaan, null, $validated);

        return redirect()->back()->with('success', 'Data pertanyaan berhasil diperbarui.');
    }

    /**
     * Menghapus butir pertanyaan.
     */
    public function destroy(int $id): RedirectResponse
    {
        $pertanyaan = KuesionerPertanyaan::findOrFail($id);

        if (CanonicalQuestionRegistry::isCanonicalCode($pertanyaan->kode_pertanyaan)) {
            $description = CanonicalQuestionRegistry::describe($pertanyaan->kode_pertanyaan);
            $detail = $description ? " ({$description})" : '';

            return redirect()->back()->withErrors([
                'message' => "Pertanyaan kanonik [{$pertanyaan->kode_pertanyaan}]{$detail} tidak dapat dihapus karena terhubung langsung ke sistem analitik dan modul profil.",
            ]);
        }

        KuesionerSectionPertanyaan::where('pertanyaan_id', $pertanyaan->id)->delete();

        $answersCount = $pertanyaan->jawaban()->count();
        $isMasterDeleted = false;

        if ($answersCount === 0) {
            $pertanyaan->opsi()->delete();
            $pertanyaan->delete();
            $isMasterDeleted = true;
        }

        LogActivity::record('KUESIONER_UNIV_QUESTION_DELETED', 'Menghapus pertanyaan kuesioner universitas: '.$pertanyaan->kode_pertanyaan.'.', null, $pertanyaan->toArray(), [
            'master_deleted' => $isMasterDeleted,
            'answers_count' => $answersCount,
        ]);

        $message = $isMasterDeleted
            ? 'Pertanyaan dan data masternya berhasil dihapus permanen karena belum memiliki jawaban.'
            : 'Pertanyaan dilepas dari kuesioner. Data master dan '.$answersCount.' riwayat jawaban alumni tetap disimpan di database.';

        return redirect()->back()->with('success', $message);
    }

    /**
     * Mengubah status aktif master pertanyaan tanpa menghapus penempatan atau jawaban historis.
     */
    public function toggleActive(int $id): RedirectResponse
    {
        $pertanyaan = KuesionerPertanyaan::findOrFail($id);
        $pertanyaan->update(['is_active' => ! $pertanyaan->is_active]);

        $status = $pertanyaan->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->back()->with('success', "Pertanyaan [{$pertanyaan->kode_pertanyaan}] berhasil {$status}.");
    }

    /**
     * Mengatur ulang urutan butir pertanyaan.
     */
    public function reorder(Request $request): RedirectResponse
    {
        if ($request->has(['id', 'direction'])) {
            $validated = $request->validate([
                'id' => 'required|exists:kuesioner_pertanyaan,id',
                'direction' => 'required|in:up,down',
            ]);

            $currentSp = KuesionerSectionPertanyaan::where('pertanyaan_id', $validated['id'])->firstOrFail();
            $operator = $validated['direction'] === 'up' ? '<' : '>';
            $sortOrder = $validated['direction'] === 'up' ? 'desc' : 'asc';

            $adjacentSp = KuesionerSectionPertanyaan::where('section_id', $currentSp->section_id)
                ->where('order', $operator, $currentSp->order)
                ->orderBy('order', $sortOrder)
                ->first();

            if ($adjacentSp) {
                $tempOrder = $currentSp->order;
                $currentSp->update(['order' => $adjacentSp->order]);
                $adjacentSp->update(['order' => $tempOrder]);
            }

            return redirect()->back()->with('success', 'Urutan pertanyaan berhasil diperbarui.');
        }

        if ($request->has('orders')) {
            $validated = $request->validate([
                'orders' => 'required|array',
                'orders.*.id' => 'required|exists:kuesioner_pertanyaan,id',
                'orders.*.order' => 'required|integer',
            ]);

            foreach ($validated['orders'] as $item) {
                KuesionerSectionPertanyaan::where('pertanyaan_id', $item['id'])->update(['order' => $item['order']]);
            }

            return redirect()->back()->with('success', 'Seluruh urutan pertanyaan berhasil diperbarui.');
        }

        return redirect()->back()->withErrors(['message' => 'Parameter pengurutan tidak valid.']);
    }

    /**
     * Mengubah visibilitas tampilnya butir pertanyaan (di Profil Alumni atau Kuesioner Tracer).
     */
    public function toggleVisibility(Request $request, int $id): RedirectResponse
    {
        $pertanyaan = KuesionerPertanyaan::findOrFail($id);
        $sp = KuesionerSectionPertanyaan::where('pertanyaan_id', $pertanyaan->id)->firstOrFail();
        $target = $request->input('target', 'profil');
        $current = $sp->tampil_di ?? 'kuesioner';

        if ($target === 'profil') {
            $isCurrentlyInProfile = in_array($current, ['profil', 'profile', 'both'], true);

            if ($isCurrentlyInProfile) {
                // 'both' atau 'profil' → 'kuesioner' (tidak pernah jadi hidden)
                $newTampilDi = 'kuesioner';
                $message = 'Pertanyaan ['.$pertanyaan->kode_pertanyaan.'] disembunyikan dari Profil Alumni.';
            } else {
                // 'kuesioner' → 'both'; 'hidden' → 'profil'
                $newTampilDi = ($current === 'kuesioner') ? 'both' : 'profil';
                $message = 'Pertanyaan ['.$pertanyaan->kode_pertanyaan.'] kini ditampilkan di Profil Alumni.';
            }
        } else {
            $isCurrentlyInTracer = in_array($current, ['kuesioner', 'both'], true) || empty($current);

            if ($isCurrentlyInTracer) {
                // 'both' atau 'kuesioner' → 'profil' (tidak pernah jadi hidden)
                $newTampilDi = 'profil';
                $message = 'Pertanyaan ['.$pertanyaan->kode_pertanyaan.'] disembunyikan dari Kuesioner Tracer.';
            } else {
                // 'profil' → 'both'; 'hidden' → 'kuesioner'
                $newTampilDi = ($current === 'profil') ? 'both' : 'kuesioner';
                $message = 'Pertanyaan ['.$pertanyaan->kode_pertanyaan.'] kini ditampilkan di Kuesioner Tracer.';
            }
        }

        $sp->update(['tampil_di' => $newTampilDi]);

        return redirect()->back()->with('success', $message);
    }

    /**
     * Menyematkan pertanyaan dari Bank Soal ke bagian (section) instrumen universitas.
     */
    public function attachFromBank(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'section_id' => 'required|exists:kuesioner_section,id',
            'pertanyaan_ids' => 'required|array|min:1',
            'pertanyaan_ids.*' => 'required|exists:kuesioner_pertanyaan,id',
        ]);

        $sectionId = (int) $validated['section_id'];
        $selectedQuestions = KuesionerPertanyaan::whereIn('id', $validated['pertanyaan_ids'])->get();

        $maxOrder = (int) (KuesionerSectionPertanyaan::where('section_id', $sectionId)->max('order') ?: 0);
        $addedCount = 0;

        foreach ($selectedQuestions as $bankQuestion) {
            $maxOrder++;

            $created = KuesionerSectionPertanyaan::firstOrCreate(
                [
                    'section_id' => $sectionId,
                    'pertanyaan_id' => $bankQuestion->id,
                ],
                [
                    'order' => $maxOrder,
                    'wajib' => true,
                    'tampil_di' => 'kuesioner',
                    'is_active' => true,
                ]
            );

            if ($created->wasRecentlyCreated) {
                $addedCount++;
            }
        }

        LogActivity::record('KUESIONER_UNIV_BANK_ATTACHED', 'Menyematkan '.$addedCount.' pertanyaan dari Bank Soal ke section universitas.', null, null, [
            'section_id' => $sectionId,
            'pertanyaan_ids' => $validated['pertanyaan_ids'],
        ], KuesionerSectionPertanyaan::class, $sectionId);

        return redirect()->back()->with('success', "{$addedCount} butir pertanyaan dari Bank Soal berhasil disematkan ke instrumen kuesioner universitas.");
    }
}
