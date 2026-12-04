<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A school that runs CBT for every subject: JSS 1 to SS 3 then take a CBT
 * subject beside each of their subjects ("Mathematics CBT" after
 * "Mathematics"). Off by default; the School Admin switches it on under
 * Class Subjects. See App\Services\DefaultClassSubjects.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->boolean('cbt_subjects')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('cbt_subjects');
        });
    }
};
