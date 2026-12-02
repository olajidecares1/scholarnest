<?php

use App\Models\School;
use App\Services\DefaultClassSubjects;
use Illuminate\Database\Migrations\Migration;

/**
 * More default subjects for senior secondary classes (config/subjects.php):
 *
 *   SS Science     Livestock Farming, Marketing, Data Processing, Yoruba,
 *                  Igbo, Hausa
 *   SS Art         Marketing, Data Processing, Yoruba, Igbo, Hausa
 *   SS Commercial  Marketing, Yoruba, Igbo, Hausa
 *
 * Brings every school already on the platform in line, exactly as
 * `php artisan subjects:backfill-defaults` would: the subjects are added to
 * their SS Science, Art and Commercial classes (a class already offering
 * one under another spelling, such as "Animal Husbandry" or "Yoruba
 * Language", keeps its own). Nothing a school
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
