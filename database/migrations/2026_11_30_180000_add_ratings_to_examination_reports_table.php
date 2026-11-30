<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A pupil's Affective Domain and Psychomotor Skill ratings for the term,
 * 5 to 1, by the class teacher (App\Support\StudentRatings), printed on
 * their report card. Empty for every existing report: cards are unchanged
 * until a teacher rates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examination_reports', function (Blueprint $table) {
            $table->json('ratings')->nullable()->after('principal_remark');
        });
    }

    public function down(): void
    {
        Schema::table('examination_reports', function (Blueprint $table) {
            $table->dropColumn('ratings');
        });
    }
};
