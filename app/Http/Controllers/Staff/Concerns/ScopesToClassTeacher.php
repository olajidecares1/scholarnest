<?php

namespace App\Http\Controllers\Staff\Concerns;

use App\Models\Examination;
use App\Models\ResultCheckingPin;
use App\Models\ResultDetailDelivery;
use App\Models\School;
use App\Models\Staff;
use Illuminate\Http\Request;

/**
 * A class teacher manages exam tokens for the classes they are Class Teacher
 * of, in their own school, and nothing else: every examination, token and
 * message they touch is checked against that here. Anything else is a 404,
 * as if it did not exist.
 */
trait ScopesToClassTeacher
{
    protected function teacher(Request $request): Staff
    {
        return $request->user('staff');
    }

    protected function teacherSchool(Request $request): School
    {
        return $this->teacher($request)->school;
    }

    /**
     * @return list<string>
     */
    protected function teacherClasses(Request $request): array
    {
        return $this->teacher($request)->classesAsClassTeacher()->values()->all();
    }

    protected function ownsExamination(Request $request, ?Examination $examination): bool
    {
        return $examination !== null
            && $examination->school_id === $this->teacherSchool($request)->id
            && in_array($examination->class_name, $this->teacherClasses($request), true);
    }

    protected function authorizeExamination(Request $request, ?Examination $examination): void
    {
        abort_unless($this->ownsExamination($request, $examination), 404);
    }

    protected function authorizeToken(Request $request, ResultCheckingPin $pin): void
    {
        abort_unless($pin->school_id === $this->teacherSchool($request)->id, 404);
        $this->authorizeExamination($request, $pin->examination);
        abort_unless($pin->boundStudent?->class_name === $pin->examination->class_name, 404);
    }

    protected function authorizeMessage(Request $request, ResultDetailDelivery $delivery): void
    {
        abort_unless($delivery->school_id === $this->teacherSchool($request)->id, 404);
        $this->authorizeExamination($request, $delivery->examination);
    }

    protected function teacherLabel(Request $request): string
    {
        return $this->teacher($request)->fullName().' (class teacher)';
    }
}
