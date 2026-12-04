<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CBT subjects are marked out of 60, all of it the CBT: those created on
 * score sheets before that (at 100, split 40/60) are put at 60, so a CBT of
 * 48/60 reads 80% and an A on the report card, not 48% and a D.
 *
 * Left alone: any whose marks do not fit (a test mark entered, or an exam
 * mark over 60), which a school was marking its own way.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('examination_subjects')
            ->whereRaw("LOWER(name) LIKE '% cbt'")
            ->where('max_score', 100)
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('examination_scores')
                ->whereColumn('examination_scores.examination_subject_id', 'examination_subjects.id')
                ->where(fn ($marks) => $marks->whereNotNull('test_score')->orWhere('exam_score', '>', 60)))
            ->update(['max_score' => 60]);
    }

    public function down(): void
    {
        // Nothing to undo: 60 is what a CBT subject is.
    }
};
