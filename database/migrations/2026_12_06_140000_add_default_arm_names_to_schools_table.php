<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The names a school gives its arms (Gold, Diamond, Silver... rather than A,
 * B, C, D), offered whenever it splits a class or adds an arm. Empty means
 * A, B, C, D. See App\Services\ClassArms.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->json('default_arm_names')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('default_arm_names');
        });
    }
};
