<?php

use App\Models\School;
use App\Services\DefaultClassSubjects;
use Illuminate\Database\Migrations\Migration;

/**
 * Reception, KG 1, KG 2 and Crèche (the reception group in
 * config/subjects.php) take two more default subjects: Art/Craft and
 * Affective/Psychological Development.
 *
 * Brings every school already on the platform in line, exactly as
 * `php artisan subjects:backfill-defaults` would: the two subjects are
 * added to those classes (a class already offering one under another
 * spelling, such as "Arts and Crafts", keeps its own). Nothing a school
 * added itself is removed, and no score is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! School::query()->exists()) {
            return;
        }

        DefaultClassSubjects::backfillAll();
    }

    public function down(): void
    {
        // The lists live in config; editing them back and running
        // subjects:backfill-defaults restores the earlier subjects.
    }
};
