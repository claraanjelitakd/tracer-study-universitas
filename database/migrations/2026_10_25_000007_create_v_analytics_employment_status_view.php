<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Membuat view status pekerjaan dari jawaban F8 terbaru.
 */
return new class extends Migration
{
    /**
     * Membuat satu jawaban F8 kanonik per alumni.
     */
    public function up(): void
    {
        // MySQL menolak view yang merujuk view lain yang belum ada; pada fresh install
        // v_analytics_tracer_answers baru dibuat oleh migration 000010.
        if (! Schema::hasView('v_analytics_tracer_answers')) {
            (require __DIR__.'/2026_10_25_000010_create_v_analytics_tracer_answers_view.php')->up();
        }

        DB::statement('DROP VIEW IF EXISTS v_analytics_employment_status');
        DB::statement(<<<'SQL'
CREATE VIEW v_analytics_employment_status AS
SELECT
    population.*,
    f8.answer AS f8_answer
FROM v_analytics_population AS population
LEFT JOIN (
    SELECT answers.biodata_id, answers.answer
    FROM v_analytics_tracer_answers AS answers
    WHERE answers.kode_pertanyaan = 'F8'
) AS f8 ON f8.biodata_id = population.biodata_id
SQL);
    }

    /**
     * Menghapus view status pekerjaan saat migration dibatalkan.
     */
    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_analytics_employment_status');
    }
};
