<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A School Admin writes the Class Teacher's comment from the Results page
 * too, so they get their own list of comments to pick from: a list belongs
 * to a staff member (staff_id) or to a School Admin (user_id), never both.
 * Existing lists, all staff, are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_remarks', function (Blueprint $table) {
            $table->foreignId('staff_id')->nullable()->change();
            $table->foreignId('user_id')->nullable()->after('staff_id')->constrained()->cascadeOnDelete();
            $table->unique(['user_id', 'body_hash']);
        });
    }

    public function down(): void
    {
        Schema::table('teacher_remarks', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'body_hash']);
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
