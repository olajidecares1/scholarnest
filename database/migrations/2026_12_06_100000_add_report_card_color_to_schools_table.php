<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The colour a school chose for its report cards: the bars, the headings and
 * the table lines. Stored as #rrggbb whatever the school typed (a name,
 * rgb() or rgba()). Empty means the standard navy. See
 * App\Support\ReportCardColor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->string('report_card_color', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('report_card_color');
        });
    }
};
