<?php

namespace App\Services;

use App\Models\Examination;
use App\Models\ExaminationSubject;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * Is this report card finished enough to publish?
 *
 * A card goes out with the subjects that have been marked: schools asked to
 * push without every subject recorded (a subject the class does not take, or
 * one whose marks come later; pushing again adds it). What is still refused is
 * a card with no marks at all, and a mark that is only half there (a test
 * with no exam, or the other way round), which is a figure nobody can check.
 *
 * The answer is a LIST of what is missing rather than a yes or no, because
 * "this result is incomplete" is not something a teacher can act on. "No score
 * recorded for Mathematics and Civic Education" is.
 *
 * Remarks are not required. A class-teacher comment is expected on a Nigerian
 * report card and its absence is worth mentioning, but it is prose rather than
 * a mark: blocking a whole class's results on one unwritten sentence would
 * push schools into typing a full stop to get past it, which is worse than an
 * empty remark honestly shown.
 */
class ResultCompleteness
{
    /**
     * Everything standing between this result and the repository.
     *
     * @return list<string> Empty when the result may be published.
     */
    public function blockers(Examination $examination, Student $student): array
    {
        $subjects = $this->subjectsWithScoresFor($examination, $student);

        if ($subjects->isEmpty()) {
            return ['This examination has no subjects yet, so there is no result to publish.'];
        }

        // Every subject need not be marked: a school may push what it has
        // (a subject the class does not take, or one still to come), and the
        // card shows the subjects that have a mark. A pupil with no mark at
        // all has no card to show.
        if ($subjects->every(fn (ExaminationSubject $subject) => $subject->scores->isEmpty())) {
            return ['No marks have been recorded for this pupil yet.'];
        }

        $blockers = [];

        // A total with no test or exam mark behind it is a figure nobody can
        // check. The score-entry grid always writes both, so this catches
        // rows that predate it or were written some other way.
        $incomplete = $subjects->filter(function (ExaminationSubject $subject) {
            $score = $subject->scores->first();

            // A CBT subject's mark comes from the CBT itself, into the
            // examination column only (CbtScoreToScoreSheet): no test mark
            // is needed beside it.
            if ($score !== null && DefaultClassSubjects::isCbtName($subject->name)) {
                return $score->exam_score === null;
            }

            return $score !== null && ($score->test_score === null || $score->exam_score === null);
        });

        if ($incomplete->isNotEmpty()) {
            $blockers[] = 'Both the test and examination marks are needed for '
                .$this->listOf($incomplete->pluck('name')).'.';
        }

        return $blockers;
    }

    public function isComplete(Examination $examination, Student $student): bool
    {
        return $this->blockers($examination, $student) === [];
    }

    /**
     * Worth saying, but not worth refusing over.
     *
     * @return list<string>
     */
    public function advisories(Examination $examination, Student $student): array
    {
        $report = $examination->reports()
            ->where('student_id', $student->id)
            ->first();

        $advisories = [];

        if (blank($report?->teacher_remark)) {
            $advisories[] = 'There is no class teacher remark on this result.';
        }

        if (blank($report?->principal_remark)) {
            $advisories[] = 'There is no principal remark on this result.';
        }

        return $advisories;
    }

    /**
     * @return Collection<int, ExaminationSubject>
     */
    private function subjectsWithScoresFor(Examination $examination, Student $student): Collection
    {
        return $examination->subjects()
            ->with(['scores' => fn ($query) => $query->where('student_id', $student->id)])
            ->get();
    }

    /**
     * "Mathematics", or "Mathematics and English", or "Mathematics, English
     * and Civic Education", a sentence rather than a comma-separated dump.
     *
     * @param  Collection<int, string>  $names
     */
    private function listOf(Collection $names): string
    {
        $names = $names->values();

        if ($names->count() === 1) {
            return $names->first();
        }

        return $names->slice(0, -1)->implode(', ').' and '.$names->last();
    }
}
