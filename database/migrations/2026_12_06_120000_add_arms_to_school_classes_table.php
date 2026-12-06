<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class arms: JSS 1A, JSS 1B, JSS 1C... Each arm is a class of its own (its
 * own students, class teacher, subjects, results, attendance), remembered as
 * an arm of the class it was split from, so they show together and a renamed
 * arm ("JSS 1 Gold") is still JSS 1. See App\Services\ClassArms.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->string('arm_of', 50)->nullable()->after('name');
            $table->string('arm', 30)->nullable()->after('arm_of');
        });
    }

    public function down(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->dropColumn(['arm_of', 'arm']);
        });
    }
};
