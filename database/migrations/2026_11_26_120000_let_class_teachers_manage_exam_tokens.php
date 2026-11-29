<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class teachers managing their own class's exam tokens, when the School
 * Admin allows it (schools.class_teacher_tokens, off until they do).
 *
 * A token or a message a class teacher made is theirs on the record: the
 * School Admin columns (generated_by, sent_by, users) become optional, and a
 * staff column sits beside each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->boolean('class_teacher_tokens')->default(false);
        });

        Schema::table('result_checking_pins', function (Blueprint $table) {
            $table->unsignedBigInteger('generated_by')->nullable()->change();
            $table->foreignId('generated_by_staff_id')->nullable()->after('generated_by')->constrained('staff')->nullOnDelete();
        });

        Schema::table('result_detail_deliveries', function (Blueprint $table) {
            $table->foreignId('sent_by_staff_id')->nullable()->after('sent_by')->constrained('staff')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('result_detail_deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sent_by_staff_id');
        });

        Schema::table('result_checking_pins', function (Blueprint $table) {
            $table->dropConstrainedForeignId('generated_by_staff_id');
        });

        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('class_teacher_tokens');
        });
    }
};
