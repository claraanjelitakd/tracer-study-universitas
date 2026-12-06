<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menghapus sembilan database view analitik legacy yang sudah digantikan oleh v_analytics_tracer_answers.
 */
return new class extends Migration
{
    /**
     * Menjalankan penghapusan seluruh view analitik legacy.
     */
    public function up(): void
    {
        $views = [
            'v_analytics_learning_methods',
            'v_analytics_job_search_start',
            'v_analytics_job_search_methods',
            'v_analytics_application_pipeline',
            'v_analytics_job_search_activity',
            'v_analytics_workplace_type',
            'v_analytics_further_study',
            'v_analytics_mismatch_reasons',
            'v_analytics_competency_gap',
        ];

        foreach ($views as $view) {
            DB::statement("DROP VIEW IF EXISTS {$view}");
        }
    }

    public function down(): void
    {
        // Views were replaced by v_analytics_tracer_answers; no restore needed.
    }
};
