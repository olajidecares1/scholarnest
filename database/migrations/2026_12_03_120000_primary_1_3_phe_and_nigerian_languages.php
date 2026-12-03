<?php

use App\Models\School;
use App\Services\DefaultClassSubjects;
use Illuminate\Database\Migrations\Migration;

/**
 * Primary 1, 2 and 3 now have a default list of their own (primary_1_3 in
 * config/subjects.php): the Primary list with PHE, and Yoruba, Igbo and
 * Hausa as separate subjects in place of the combined "Yoruba / Igbo".
 * Applied to every school's existing Primary 1–3 classes. A subject with
 * scores already entered is never removed from an examination, and a
 * school's own subjects are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A fresh database has no schools to bring in line, and its subject
        // catalogue is seeded later with the rest of the reference data.
        if (! School::query()->exists()) {
            return;
        }

        DefaultClassSubjects::backfillAll();
    }

    public function down(): void
    {
        // Nothing to undo: the lists live in config.
    }
};
