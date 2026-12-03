<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether report cards show each pupil's position in class: per class, per
 * term (an examination). Off for every class, existing ones included: some
 * schools did not want positions on their cards at all. The Class Teacher
 * (or the School Admin) turns it on for a class that wants them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examinations', function (Blueprint $table) {
            $table->boolean('show_positions')->default(false)->after('exam_date');
        });
    }

    public function down(): void
    {
        Schema::table('examinations', function (Blueprint $table) {
            $table->dropColumn('show_positions');
        });
    }
};
