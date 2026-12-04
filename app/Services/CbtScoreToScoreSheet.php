<?php

namespace App\Services;

use App\Models\CbtTest;
use App\Models\CbtTestAttempt;
use App\Models\Examination;
use App\Models\ExaminationSubject;

/**
 * A CBT result, straight onto the report card.
 *
 * A test for "Mathematics" set for JSS 1 fills in each student's mark for
 * "Mathematics CBT" on JSS 1's score sheet for the current term. A CBT
 * subject is marked out of 60, all of it the CBT, in the examination column
 * (ExaminationSubject::CBT_MAX_SCORE): 80% in the CBT is 48/60, which the
 * report card shows as 80%.
 *
 * It goes to the CBT subject only, never the subject itself, so a CBT can
 * never overwrite a written examination mark. A class with no CBT subject for
 * it (the school has not switched CBT subjects on under Class Subjects, and
 * has not added one) gets nothing written, and the teacher's test page says
 * so. See DefaultClassSubjects for the CBT subjects.
 */
class CbtScoreToScoreSheet
{
    /**
     * The name of the score-sheet subject a test's results go to, from the
     * subjects the class offers, or null when it has no CBT subject for it.
     * Reads only: nothing is created.
     */
    public function destinationName(CbtTest $test): ?string
    {
        $school = $test->school;

        if (! $school) {
            return null;
        }

        $wanted = $this->cbtNameFor($test);

        return $school->offeredSubjectsFor((string) $test->class_name)
            ->first(fn (string $name) => $this->same($name, $wanted));
    }

    /**
     * Put a submitted attempt's score on the score sheet. Returns the subject
     * it went to, or null when there is nowhere for it to go.
     */
    public function record(CbtTestAttempt $attempt): ?ExaminationSubject
    {
        if (! $attempt->isSubmitted() || $attempt->score === null) {
            return null;
        }

        $subject = $this->target($attempt->test);

        if (! $subject) {
            return null;
        }

        $exam = (float) round(((float) $attempt->score) * $subject->examMaxScore() / 100);

        // A CBT subject has no test part (ExaminationSubject::testMaxScore());
        // one marked the old way, out of 100, keeps the teacher's test mark.
        $test = $subject->testMaxScore() > 0
            ? $subject->scores()->where('student_id', $attempt->student_id)->value('test_score')
            : null;

        $subject->scores()->updateOrCreate(
            ['student_id' => $attempt->student_id],
            ['test_score' => $test, 'exam_score' => $exam, 'score' => (float) $test + $exam],
        );

        return $subject;
    }

    /**
     * The CBT subject on the class's examination for the current term,
     * created the way the score page creates it when it does not exist yet.
     */
    private function target(CbtTest $test): ?ExaminationSubject
    {
        $school = $test->school;

        if (! $school || $this->destinationName($test) === null) {
            return null;
        }

        [$session, $term] = ExaminationSubjectSync::currentTerm($school);
        ExaminationSubjectSync::prepareForScoring($school, (string) $test->class_name, $term);

        $examination = Examination::query()
            ->where('school_id', $school->id)
            ->where('class_name', $test->class_name)
            ->where('session', $session)
            ->where('term', $term)
            ->first();

        $wanted = $this->cbtNameFor($test);

        return $examination?->subjects()->get()->first(fn (ExaminationSubject $subject) => $this->same($subject->name, $wanted));
    }

    /** "Mathematics" is "Mathematics CBT"; "Mathematics CBT" stays as it is. */
    private function cbtNameFor(CbtTest $test): string
    {
        $subject = trim((string) $test->subject);

        return DefaultClassSubjects::isCbtName($subject) ? $subject : $subject.DefaultClassSubjects::CBT_SUFFIX;
    }

    /** The same CBT subject, however it is spelt ("Maths CBT", "Mathematics CBT"). */
    private function same(string $name, string $wanted): bool
    {
        if (! DefaultClassSubjects::isCbtName($name)) {
            return false;
        }

        if (DefaultClassSubjects::normalize($name) === DefaultClassSubjects::normalize($wanted)) {
            return true;
        }

        $default = DefaultClassSubjects::defaultNameFor($name);

        return $default !== null && $default === DefaultClassSubjects::defaultNameFor($wanted);
    }
}
