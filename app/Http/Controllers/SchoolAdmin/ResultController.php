<?php

namespace App\Http\Controllers\SchoolAdmin;

use App\Enums\ExamTerm;
use App\Http\Controllers\Concerns\AuthorizesSchoolOwnership;
use App\Http\Controllers\Concerns\PushesResultsToRepository;
use App\Http\Controllers\Controller;
use App\Models\Examination;
use App\Models\ExaminationReport;
use App\Models\PrincipalRemark;
use App\Models\Student;
use App\Models\TeacherRemark;
use App\Notifications\ResultAvailableNotification;
use App\Services\ClassReportCards;
use App\Services\ClassReportCardsFailed;
use App\Services\ExaminationResultCalculator;
use App\Services\ReportCardData;
use App\Services\ResultArchive;
use App\Services\ResultRepository;
use App\Services\SessionResultCalculator;
use App\Support\DownloadName;
use App\Support\StudentRatings;
use App\Support\SuggestedTeacherRemarks;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ResultController extends Controller
{
    use AuthorizesSchoolOwnership, PushesResultsToRepository;

    public function index(Request $request): View
    {
        $school = $request->user()->school;

        $archive = app(ResultArchive::class);

        // Every session the school has results in, and for the chosen one,
        // every class its examinations were held under, so a term from years
        // ago, or a class since renamed, can be opened again.
        $session = $request->filled('session') ? $request->string('session')->toString() : $school->currentSession();
        $classOptions = $archive->classes($school, $session);
        $defaultClass = array_key_exists('Primary 1', $classOptions) ? 'Primary 1' : array_key_first($classOptions);

        $termOptions = ExamTerm::cases();

        $class = $request->filled('class') ? $request->string('class')->toString() : $defaultClass;
        $term = $request->filled('term')
            ? (ExamTerm::tryFrom($request->string('term')->toString()) ?? $termOptions[0])
            : $termOptions[0];

        $examination = $class
            ? $school->examinations()->where('class_name', $class)->where('session', $session)->where('term', $term)->first()
            : null;

        // A to Z by name, like every other list of students; each row still
        // carries its class position.
        $students = $examination
            ? Student::sortAlphabetically(
                ExaminationResultCalculator::summariesFor($examination)->map(fn ($summary) => [
                    ...$summary,
                    'status' => ExaminationResultCalculator::statusFor($examination, $summary['subjectsGraded'], $summary['subjectsMissing']),
                ]),
                fn ($row) => $row['student'],
            )
            : collect();

        // Which of these have been pushed, and which have been corrected
        // since. Two queries for the page rather than one per row, see
        // ResultRepository::stateFor().
        $repository = $examination
            ? app(ResultRepository::class)->stateFor($examination)
            : ['published' => collect(), 'staleStudentIds' => []];

        // Each pupil's Class Teacher's comment and behaviour and skills
        // ratings, which the School Admin can write here too, as the class
        // teacher does on their Report Cards page.
        $reports = $examination
            ? ExaminationReport::query()->where('examination_id', $examination->id)->get(['student_id', 'teacher_remark', 'ratings'])->keyBy('student_id')
            : collect();

        // The admin's own list of comments to pick from, started from the
        // comments already on this class's cards.
        $admin = $request->user();

        if ($class) {
            TeacherRemark::learnFromClasses($admin, collect([$class]));
        }

        return view('school-admin.results.index', [
            'remarks' => $reports->map(fn ($report) => $report->teacher_remark),
            'ratings' => $reports->map(fn ($report) => StudentRatings::clean($report->ratings)),
            'savedRemarks' => TeacherRemark::listFor($admin),
            'suggestedRemarks' => SuggestedTeacherRemarks::forPicker(),
            'classOptions' => $classOptions,
            'sessionOptions' => $archive->sessions($school),
            'termOptions' => $termOptions,
            'selectedClass' => $class,
            'selectedSession' => $session,
            'selectedTerm' => $term,
            'examination' => $examination,
            'students' => $students,
            'publishedResults' => $repository['published'],
            'staleStudentIds' => $repository['staleStudentIds'],
        ]);
    }

    /**
     * Session Results: every student in a class with their First, Second and
     * Third Term averages added into one session result, ranked.
     *
     * Read only. Worked out from the term results as they stand; nothing is
     * stored, so a corrected First Term mark shows here straight away.
     */
    public function session(Request $request, SessionResultCalculator $calculator): View
    {
        $school = $request->user()->school;

        $archive = app(ResultArchive::class);
        $sessionOptions = $archive->sessions($school);
        $session = $request->filled('session') && in_array($request->string('session')->toString(), $sessionOptions, true)
            ? $request->string('session')->toString()
            : $school->currentSession();
        $classOptions = $archive->classes($school, $session);
        $class = $request->filled('class') && array_key_exists($request->string('class')->toString(), $classOptions)
            ? $request->string('class')->toString()
            : array_key_first($classOptions);

        // First Term alone, First + Second, or the whole session. Every
        // earlier term's saved results are pulled in automatically.
        $upTo = ExamTerm::tryFrom($request->string('up_to')->toString()) ?? ExamTerm::Third;

        return view('school-admin.results.session', [
            'enabled' => $school->usesCumulativeResults(),
            'basis' => $school->cumulative_average_basis,
            'classOptions' => $classOptions,
            'sessionOptions' => $sessionOptions,
            'selectedClass' => $class,
            'selectedSession' => $session,
            'termOptions' => array_values(array_filter(ExamTerm::cases(), fn (ExamTerm $term) => array_search($term, ExamTerm::cases(), true) <= array_search($upTo, ExamTerm::cases(), true))),
            'allTerms' => ExamTerm::cases(),
            'upTo' => $upTo,
            // A to Z by name, like every other list of students; each row
            // still carries its session position.
            'rows' => $school->usesCumulativeResults() && $class
                ? Student::sortAlphabetically($calculator->forClass($school, $class, $session, $upTo), fn ($row) => $row['student'])
                : collect(),
        ]);
    }

    public function show(Request $request, Examination $examination, Student $student): JsonResponse
    {
        $this->authorizeResult($examination, $student);

        $data = [
            ...ReportCardData::for($examination, $student),
            'canEditTeacherRemark' => true,
            'canEditPrincipalRemark' => true,

            // The Principal's saved remarks, so they can drop one in rather
            // than retype it for the four hundredth time. Scoped to the acting
            // school from the session, there is nothing in the request that
            // could ask for another school's library.
            'principalRemarkLibrary' => PrincipalRemark::query()
                ->where('school_id', $request->user()->school_id)
                ->latest('updated_at')
                ->get(),
        ];

        return response()->json([
            'card_number' => $student->admission_number,
            'details_html' => view('school-admin.results._details', $data)->render(),
            'report_card_html' => view('school-admin.results._report-card', $data)->render(),
            'has_scores' => $data['subjects']->contains(fn ($subject) => $subject->scores->isNotEmpty()),
            'teacher_remark' => $data['report']->teacher_remark,
            'principal_remark' => $data['report']->principal_remark,
            'guardian_count' => $student->guardians()->count(),
            'last_sent_at' => $data['report']->last_sent_at?->format('M j, Y g:ia'),
        ]);
    }

    public function updateRemarks(Request $request, Examination $examination, Student $student): RedirectResponse|JsonResponse
    {
        $this->authorizeResult($examination, $student);

        $validated = $request->validate([
            'teacher_remark' => ['nullable', 'string', 'max:1000'],
            'principal_remark' => ['nullable', 'string', 'max:1000'],
            'save_principal_remark' => ['nullable', 'boolean'],
        ]);

        $report = ExaminationReport::firstOrCreateFor($examination, $student);
        $previousTeacherRemark = $report->teacher_remark;

        // As the class teacher's box saves it: trimmed, and empty is none.
        if (array_key_exists('teacher_remark', $validated)) {
            $validated['teacher_remark'] = trim((string) $validated['teacher_remark']) ?: null;
        }

        $principalRemark = $validated['principal_remark'] ?? null;
        $principalRemarkChanged = array_key_exists('principal_remark', $validated)
            && (string) $principalRemark !== (string) $report->principal_remark;

        $report->update([
            ...collect($validated)->except('save_principal_remark')->all(),

            // Attribution, recorded only when the sentence actually moved. A
            // school with two administrators otherwise has no record of which
            // of them wrote what is on a child's card.
            ...$principalRemarkChanged ? [
                'principal_remark_by' => $request->user()->id,
                'principal_remark_at' => now(),
            ] : [],
        ]);

        // The remark is COPIED onto the report, never referenced. Adding it to
        // the library is a separate, opt-in act, and editing the library entry
        // afterwards does not rewrite cards already carrying the sentence.
        if ($request->boolean('save_principal_remark') && filled($principalRemark)) {
            PrincipalRemark::saveFor($request->user()->school, $principalRemark, $request->user());
        }

        // The admin's comment list keeps itself, as a class teacher's does.
        if (array_key_exists('teacher_remark', $validated)) {
            TeacherRemark::replace($request->user(), $previousTeacherRemark, $validated['teacher_remark']);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'Remarks saved.',
                'teacher_remark' => $report->teacher_remark,
                'saved_remarks' => TeacherRemark::listFor($request->user()),
                'needs_repush' => in_array($student->id, app(ResultRepository::class)->stateFor($examination)['staleStudentIds'], true),
            ]);
        }

        return back()->with('status', 'Remarks saved.');
    }

    /**
     * A pupil's Affective Domain and Psychomotor Skill ratings, 5 to 1, from
     * the Results page: the same panel and rules as the class teacher's.
     */
    public function updateRatings(Request $request, Examination $examination, Student $student): JsonResponse
    {
        $this->authorizeResult($examination, $student);

        $validated = $request->validate(StudentRatings::rules(), ['ratings.*.between' => 'A rating is from 1 to 5.']);

        $ratings = StudentRatings::apply(ExaminationReport::firstOrCreateFor($examination, $student), $validated['ratings']);

        return response()->json([
            'ratings' => $ratings,
            'rated' => count($ratings),
            'needs_repush' => in_array($student->id, app(ResultRepository::class)->stateFor($examination)['staleStudentIds'], true),
        ]);
    }

    /**
     * Positions in class on this class's report cards, this term: off by
     * default (some schools do not want them), on when the School Admin chooses.
     * Cards already in the Repository then need pushing again to match.
     */
    public function updatePositions(Request $request, Examination $examination): RedirectResponse
    {
        $this->authorizeSchoolOwnership($examination);

        $validated = $request->validate(['show_positions' => ['required', 'boolean']]);
        $examination->update(['show_positions' => (bool) $validated['show_positions']]);

        return back()->with('status', $examination->show_positions
            ? 'Positions are now shown on '.$examination->class_name.'\'s report cards. Push cards already in the Repository again so they show them too.'
            : 'Positions are now hidden on '.$examination->class_name.'\'s report cards.');
    }

    /** Save: put a comment on the admin's own list for good. */
    public function keepRemark(Request $request): JsonResponse
    {
        $validated = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        TeacherRemark::keep($request->user(), $validated['body']);

        return response()->json(['saved_remarks' => TeacherRemark::listFor($request->user())]);
    }

    /** Take a comment off the admin's own list. Cards that have it keep it. */
    public function forgetRemark(Request $request, TeacherRemark $teacherRemark): JsonResponse
    {
        abort_unless($teacherRemark->belongsToOwner($request->user()), 404);

        $teacherRemark->delete();

        return response()->json(['saved_remarks' => TeacherRemark::listFor($request->user())]);
    }

    public function send(Request $request, Examination $examination, Student $student): RedirectResponse|JsonResponse
    {
        $this->authorizeResult($examination, $student);

        $validated = $request->validate([
            'recipients' => ['required', 'array', 'min:1'],
            'recipients.*' => ['in:student,guardians'],
        ]);

        $recipients = $validated['recipients'];
        $guardiansNotified = 0;

        if (in_array('student', $recipients, true)) {
            $student->notify(new ResultAvailableNotification($examination, $student));
        }

        if (in_array('guardians', $recipients, true)) {
            $guardians = $student->guardians;
            $guardians->each(fn ($guardian) => $guardian->notify(new ResultAvailableNotification($examination, $student)));
            $guardiansNotified = $guardians->count();
        }

        $report = ExaminationReport::firstOrCreateFor($examination, $student);
        $report->update(['last_sent_at' => now(), 'last_sent_by' => $request->user()->id]);

        $message = in_array('guardians', $recipients, true) && $guardiansNotified === 0
            ? "{$student->fullName()}'s result was sent, but no parent/guardian is linked to this student yet."
            : "{$student->fullName()}'s result was sent successfully.";

        if ($request->wantsJson()) {
            return response()->json(['status' => $message]);
        }

        return back()->with('status', $message);
    }

    public function print(Examination $examination, Student $student): View
    {
        $this->authorizeResult($examination, $student);

        return view('school-admin.results.print', ReportCardData::for($examination, $student));
    }

    public function pdf(Examination $examination, Student $student): Response
    {
        $this->authorizeResult($examination, $student);

        $pdf = Pdf::loadView('school-admin.results.pdf.report-card', ReportCardData::for($examination, $student))
            ->setPaper('a4');

        return $pdf->download(DownloadName::pdf('report-card', $student->admission_number));
    }

    /**
     * Every report card in a class as one PDF, a card to a page, for the
     * School Admin to save or print on whatever device they are on.
     *
     * The whole class, or just the pupils ticked on the Results page
     * (students[] of uuids). Only pupils with results in this examination
     * are included either way.
     */
    public function classPdf(Request $request, Examination $examination, ClassReportCards $cards): Response|RedirectResponse
    {
        $this->authorizeSchoolOwnership($examination);

        $students = $cards->studentsFor($examination);

        $picked = collect($request->input('students', []))->filter(fn ($uuid) => is_string($uuid))->values();

        if ($picked->isNotEmpty()) {
            $students = $students->filter(fn (Student $student) => $picked->contains($student->uuid))->values();
        }

        abort_if($students->isEmpty(), 404);

        // A whole class is laid out as one document. Pictures are already cut
        // down to card size (App\Support\PdfImage), which is what keeps this
        // modest; the extra headroom is for a large class, on this request only.
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $term = $examination->term?->label() ?? '';
        $name = DownloadName::pdf('report-cards', trim("{$examination->class_name} {$term} {$examination->session}"));

        try {
            $file = $cards->download($examination, $students);
        } catch (ClassReportCardsFailed $e) {
            // Whose card could not be made, and why, so it can be looked at.
            report($e);

            return back()->withErrors(['download' => 'These report cards could not be made: '
                .collect($e->failures)->map(fn ($f) => "{$f['name']} ({$f['reason']})")->join('; ')
                .'. Untick them to download the rest, and open one on its own to see it.']);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['download' => "The report cards for {$examination->class_name} could not be put together just now ("
                .Str::limit($e->getMessage(), 140).'). Try again, or tick fewer pupils and download them in two goes.']);
        }

        if ($file['type'] === 'zip') {
            // The cards could not be joined into one file, so each is its own
            // PDF, together in a zip. On a phone it opens in the Files app.
            $name = substr($name, 0, -4).'.zip';
        }

        return response($file['bytes'], 200, [
            'Content-Type' => $file['type'] === 'zip' ? 'application/zip' : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /**
     * Push to Repository: publish one pupil's finished card.
     */
    public function push(Request $request, Examination $examination, Student $student): JsonResponse|RedirectResponse
    {
        $this->authorizeResult($examination, $student);

        return $this->pushResultToRepository(
            $request,
            $examination,
            $student,
            $request->user(),
            $request->user()->name,
        );
    }

    /**
     * The same, for every pupil in the class whose card is ready.
     */
    public function pushClass(Request $request, Examination $examination): JsonResponse|RedirectResponse
    {
        $this->authorizeSchoolOwnership($examination);

        return $this->pushClassToRepository(
            $request,
            $examination,
            $request->user(),
            $request->user()->name,
        );
    }

    private function authorizeResult(Examination $examination, Student $student): void
    {
        $this->authorizeSchoolOwnership($examination);
        abort_unless($student->school_id === $examination->school_id, 403);
    }
}
