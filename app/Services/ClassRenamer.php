<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\School;
use Illuminate\Support\Facades\DB;

/**
 * Renames one of a school's classes everywhere the school's records name it.
 *
 * Classes are kept by name throughout the app: a student is "in JSS 1A"
 * because their class_name says so, and so are the class teacher, the
 * subjects, the examinations and their scores, attendance, the timetable,
 * fees, notes and notices. Renaming only the class itself left all of those
 * behind under the old name. Every one of them moves with it, in one
 * transaction, for this school only.
 *
 * Published results in the Result Repository keep the name they were
 * published under: that is the class the pupil was in when the result was
 * issued.
 */
final class ClassRenamer
{
    /** Tables with a school_id and a class_name naming one of its classes. */
    private const TABLES = [
        'students',
        'teacher_assignments',
        'subject_offerings',
        'examinations',
        'attendance_records',
        'attendance_summaries',
        'assignments',
        'cbt_tests',
        'cbt_exam_body_class_grants',
        'fee_structures',
        'school_notices',
        'teacher_diary_entries',
        'timetable_entries',
    ];

    public static function rename(School $school, string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }

        DB::transaction(function () use ($school, $from, $to) {
            $school->schoolClasses()->where('name', $from)->update(['name' => $to]);

            foreach (self::TABLES as $table) {
                DB::table($table)->where('school_id', $school->id)->where('class_name', $from)->update(['class_name' => $to]);
            }

            // A class note's classes have no school_id of their own.
            DB::table('class_note_classes')
                ->where('class_name', $from)
                ->whereIn('class_note_id', DB::table('class_notes')->where('school_id', $school->id)->select('id'))
                ->update(['class_name' => $to]);

            // Arms remember the class they were split from by its name.
            $school->schoolClasses()->where('arm_of', $from)->update(['arm_of' => $to]);
        });

        AuditLog::record('academics.class_renamed', "Renamed class \"{$from}\" to \"{$to}\".", $school);
    }

    /** Whether the school already uses this name for a class or for students. */
    public static function nameInUse(School $school, string $name, ?string $except = null): bool
    {
        $taken = fn ($query) => $query->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
            ->when($except !== null, fn ($q) => $q->where('name', '!=', $except));

        return $school->schoolClasses()->where($taken)->exists()
            || $school->students()
                ->whereRaw('LOWER(TRIM(class_name)) = ?', [mb_strtolower(trim($name))])
                ->when($except !== null, fn ($q) => $q->where('class_name', '!=', $except))
                ->exists();
    }
}
