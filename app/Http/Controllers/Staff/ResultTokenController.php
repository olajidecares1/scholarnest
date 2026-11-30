<?php

namespace App\Http\Controllers\Staff;

use App\Enums\ExamTerm;
use App\Enums\ResultCheckingPinStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\Concerns\ScopesToClassTeacher;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ResultCheckingPin;
use App\Models\School;
use App\Models\Student;
use App\Services\ResultDetails\ResultDetailsSender;
use App\Services\ResultTokenIssuer;
use App\Support\AcademicSession;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exam tokens, in the staff portal, for a class teacher's own class.
 *
 * Only when the School Admin allows it (Exam Tokens > Class teachers; the
 * class_teacher_tokens middleware), and only for the classes this teacher
 * is Class Teacher of. The same tokens as the School Admin's, made by the
 * same issuer under the same rules (bound to one pupil and one result,
 * nobody holding two live ones); each records the teacher who made it.
 */
class ResultTokenController extends Controller
{
    use ScopesToClassTeacher;

    /** Pupils per A4 page of the class's token list. */
    private const ROWS_PER_PAGE = 20;

    public function __construct(
        private readonly ResultTokenIssuer $issuer,
        private readonly ResultDetailsSender $sender,
    ) {}

    public function index(Request $request, School $school): View
    {
        $school = $this->teacherSchool($request);
        $classes = collect($this->teacherClasses($request));
        $requested = $request->string('class')->toString();
        $className = $requested !== '' && $classes->contains($requested) ? $requested : $classes->first();

        $terms = ExamTerm::cases();
        $session = $request->filled('session') ? $request->string('session')->toString() : $school->currentSession();
        $term = ExamTerm::tryFrom($request->string('term')->toString()) ?? $terms[0];

        $examination = $className
            ? $school->examinations()->where('class_name', $className)->where('session', $session)->where('term', $term)->first()
            : null;

        $rows = $examination ? $this->rows($school, $examination) : collect();

        return view('staff.tokens.index', [
            'school' => $school,
            'classes' => $classes,
            'className' => $className,
            'sessionOptions' => AcademicSession::options(),
            'termOptions' => $terms,
            'selectedSession' => $session,
            'selectedTerm' => $term,
            'examination' => $examination,
            'rows' => $rows,
            'counts' => [
                'pupils' => $rows->count(),
                'usable' => $rows->where('usable', true)->count(),
                'none' => $rows->whereNull('pin')->count(),
                'unusable' => $rows->filter(fn ($r) => $r['pin'] !== null && ! $r['usable'])->count(),
            ],
            'issuedTokens' => session('issued_tokens', []),
            'resultLinkUrl' => $school->resultLinkUrl(),
            'resultLinkLive' => $school->resultLinkIsLive(),
        ]);
    }

    /**
     * Generate tokens: for the ticked pupils, or every pupil in the class
     * without one they can use. A pupil who already holds a working token is
     * skipped, so pressing twice never leaves a parent with two.
     */
    public function generate(Request $request, School $school, Examination $examination): RedirectResponse
    {
        $this->authorizeExamination($request, $examination);
        $school = $this->teacherSchool($request);

        $validated = $request->validate([
            'students' => ['nullable', 'array', 'max:500'],
            'students.*' => ['uuid'],
        ]);

        $students = $this->classStudents($school, $examination)
            ->when(filled($validated['students'] ?? null), fn (Collection $list) => $list->whereIn('uuid', $validated['students']));

        $holding = $this->latestTokens($school, $examination)
            // A working token, or a paused one (put back, it works again).
            ->filter(fn (ResultCheckingPin $pin) => $pin->status === ResultCheckingPinStatus::Suspended || $pin->accessRefusalReason() === null)
            ->keys()
            ->all();

        $issued = $students->reject(fn (Student $s) => in_array($s->id, $holding, true))
            ->values()
            ->map(fn (Student $student) => [
                ...$this->issuer->issue($school, $student, $examination, $this->teacher($request)),
                'student' => $student,
            ]);

        if ($issued->isEmpty()) {
            return back()->with('status', 'Every chosen pupil already has a working token for this result. Use Reissue to replace one.');
        }

        AuditLog::record(
            'result-token.issued',
            "Generated {$issued->count()} exam token(s) for {$examination->class_name}, {$examination->term->label()} {$examination->session}.",
            $examination,
            $this->teacherLabel($request),
        );

        return back()
            ->with('status', "Generated {$issued->count()} ".Str::plural('token', $issued->count()).'. They are shown below once: print them or send them to parents.')
            ->with('issued_tokens', $issued->map(fn (array $row) => $this->shown($row['student'], $examination, $row['plain']))->all());
    }

    public function reissue(Request $request, School $school, ResultCheckingPin $pin): RedirectResponse
    {
        $this->authorizeToken($request, $pin);

        $fresh = $this->issuer->reissue($pin, $this->teacher($request));

        AuditLog::record('result-token.reissued', "Reissued the exam token for {$pin->boundStudent?->fullName()}.", $fresh['token'], $this->teacherLabel($request));

        return back()
            ->with('status', 'A new token was made and the old one stopped working.')
            ->with('issued_tokens', [$this->shown($pin->boundStudent, $pin->examination, $fresh['plain'])]);
    }

    public function reveal(Request $request, School $school, ResultCheckingPin $pin): RedirectResponse
    {
        $this->authorizeToken($request, $pin);

        AuditLog::record('result-token.revealed', "Displayed the exam token for {$pin->boundStudent?->fullName()}.", $pin, $this->teacherLabel($request));

        return back()->with('issued_tokens', [$this->shown($pin->boundStudent, $pin->examination, (string) $pin->plainToken())]);
    }

    /** Pause a token, or put a paused one back. */
    public function suspend(Request $request, School $school, ResultCheckingPin $pin): RedirectResponse
    {
        $this->authorizeToken($request, $pin);

        if ($pin->status === ResultCheckingPinStatus::Suspended) {
            $pin->update(['status' => ResultCheckingPinStatus::Active]);
            AuditLog::record('result-token.unsuspended', "Restored the exam token for {$pin->boundStudent?->fullName()}.", $pin, $this->teacherLabel($request));

            return back()->with('status', 'That token works again.');
        }

        abort_unless($pin->status === ResultCheckingPinStatus::Active, 422, 'Only a working token can be paused.');

        $pin->update(['status' => ResultCheckingPinStatus::Suspended]);
        AuditLog::record('result-token.suspended', "Suspended the exam token for {$pin->boundStudent?->fullName()}.", $pin, $this->teacherLabel($request));

        return back()->with('status', 'That token is paused. You can put it back at any time.');
    }

    public function revoke(Request $request, School $school, ResultCheckingPin $pin): RedirectResponse
    {
        $this->authorizeToken($request, $pin);

        $pin->update(['status' => ResultCheckingPinStatus::Revoked]);
        AuditLog::record('result-token.revoked', "Revoked the exam token for {$pin->boundStudent?->fullName()}.", $pin, $this->teacherLabel($request));

        return back()->with('status', 'That token was revoked and can no longer be used.');
    }

    /** Delete one pupil's token, so a new one can be generated for them. */
    public function destroy(Request $request, School $school, ResultCheckingPin $pin): RedirectResponse
    {
        $this->authorizeToken($request, $pin);
        $name = (string) $pin->boundStudent?->fullName();

        $this->deleteFor($request, $pin->examination, collect([$pin->boundStudent]));

        return back()->with('status', "{$name}'s token was deleted. Tap the key beside them, or Generate missing tokens, to make a new one.");
    }

    /**
     * The ticked pupils' tokens for this result: deleted, or deleted and
     * generated again in one go (regenerate). Every token they hold for it
     * goes, so each is left with none, or with exactly one new one.
     */
    public function bulk(Request $request, School $school, Examination $examination): RedirectResponse
    {
        $this->authorizeExamination($request, $examination);
        $school = $this->teacherSchool($request);

        $validated = $request->validate([
            'action' => ['required', 'in:delete,regenerate'],
            'students' => ['required', 'array', 'min:1', 'max:500'],
            'students.*' => ['uuid'],
        ], [
            'students.required' => 'Tick at least one pupil first.',
        ]);

        $students = $this->classStudents($school, $examination)->whereIn('uuid', $validated['students'])->values();

        if ($students->isEmpty()) {
            return back()->withErrors(['students' => 'None of the ticked pupils are in this class.']);
        }

        $deleted = $this->deleteFor($request, $examination, $students);

        if ($validated['action'] === 'delete') {
            return back()->with('status', $deleted === 0
                ? 'None of the ticked pupils had a token to delete.'
                : "Deleted {$deleted} ".Str::plural('token', $deleted).'. Generate new ones when you are ready.');
        }

        $issued = $students->map(fn (Student $student) => [
            ...$this->issuer->issue($school, $student, $examination, $this->teacher($request)),
            'student' => $student,
        ]);

        AuditLog::record(
            'result-token.issued',
            "Regenerated {$issued->count()} exam token(s) for {$examination->class_name}, {$examination->term->label()} {$examination->session}.",
            $examination,
            $this->teacherLabel($request),
        );

        return back()
            ->with('status', "New tokens made for {$issued->count()} ".Str::plural('pupil', $issued->count()).'; their old ones no longer work. They are shown below once.')
            ->with('issued_tokens', $issued->map(fn (array $row) => $this->shown($row['student'], $examination, $row['plain']))->all());
    }

    /**
     * Token slips to print or download: the ticked pupils' working tokens,
     * or every working token in the class. The School Admin's slips.
     */
    public function print(Request $request, School $school, Examination $examination): Response|RedirectResponse
    {
        $this->authorizeExamination($request, $examination);
        $school = $this->teacherSchool($request);

        $validated = $request->validate([
            'students' => ['nullable', 'array', 'max:500'],
            'students.*' => ['uuid'],
            'download' => ['nullable', 'boolean'],
        ]);

        $chosen = $validated['students'] ?? [];
        $tokens = $this->latestTokens($school, $examination)
            ->filter(fn (ResultCheckingPin $pin) => $pin->accessRefusalReason() === null)
            ->filter(fn (ResultCheckingPin $pin) => $chosen === [] || in_array($pin->boundStudent?->uuid, $chosen, true))
            // A to Z, numbers in number order: Pupil 2 before Pupil 10.
            ->sortBy(fn (ResultCheckingPin $pin) => (string) $pin->boundStudent?->fullName(), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        if ($tokens->isEmpty()) {
            return back()->withErrors(['print' => 'There are no working tokens to print for that choice. Generate them first.']);
        }

        AuditLog::record(
            'result-token.printed',
            "Printed {$tokens->count()} exam token(s) for {$examination->class_name}, {$examination->term->label()} {$examination->session}.",
            $examination,
            $this->teacherLabel($request),
        );

        $pdf = Pdf::loadView('school-admin.result-pins.pdf.tokens', [
            'school' => $school,
            'session' => $examination->session,
            'term' => $examination->term,
            'pages' => $tokens->chunk(self::ROWS_PER_PAGE)->values(),
            'total' => $tokens->count(),
            'resultLinkUrl' => $school->resultLinkUrl(),
            'classLabel' => $examination->class_name,
        ])->setPaper('a4', 'portrait');

        $filename = 'exam-tokens-'.Str::slug($examination->class_name).'-'.str($examination->session)->replace('/', '-').'-'.$examination->term->value.'.pdf';
        $response = $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);

        // Tokens on paper are credentials: never cached.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    // -------------------------------------------------------------------------

    /**
     * Delete every token these pupils hold for this result. Messages already
     * sent stay in the sending history (they just lose the link to the
     * token), and so do the records of who opened which result.
     *
     * @param  Collection<int, ?Student>  $students
     */
    private function deleteFor(Request $request, Examination $examination, Collection $students): int
    {
        $ids = $students->filter()->pluck('id')->all();

        $pins = ResultCheckingPin::query()
            ->forSchool($this->teacherSchool($request))
            ->where('examination_id', $examination->id)
            ->whereIn('bound_student_id', $ids)
            ->with('boundStudent')
            ->get();

        if ($pins->isEmpty()) {
            return 0;
        }

        AuditLog::record(
            'result-token.deleted',
            sprintf(
                'Deleted %d exam token(s) for %s, %s %s: %s.',
                $pins->count(),
                $examination->class_name,
                $examination->term->label(),
                $examination->session,
                $pins->map(fn ($pin) => $pin->boundStudent?->fullName())->filter()->unique()->implode(', '),
            ),
            $examination,
            $this->teacherLabel($request),
        );

        ResultCheckingPin::query()->whereIn('id', $pins->pluck('id'))->delete();

        return $pins->count();
    }

    /**
     * The class, A to Z, each pupil with their latest token for the result.
     *
     * @return Collection<int, array{student: Student, pin: ?ResultCheckingPin, usable: bool, reason: ?string}>
     */
    private function rows(School $school, Examination $examination): Collection
    {
        $tokens = $this->latestTokens($school, $examination);

        return $this->classStudents($school, $examination)->map(function (Student $student) use ($tokens) {
            $pin = $tokens->get($student->id);
            $refusal = $pin?->accessRefusalReason();

            return [
                'student' => $student,
                'pin' => $pin,
                'usable' => $pin !== null && $refusal === null,
                'reason' => $pin !== null && $refusal !== null ? $this->sender->describe($refusal) : null,
            ];
        })->values();
    }

    /** @return Collection<int, Student> */
    private function classStudents(School $school, Examination $examination): Collection
    {
        return $school->students()
            ->where('is_active', true)
            ->where('class_name', $examination->class_name)
            ->alphabetical()
            ->get();
    }

    /**
     * Each pupil's newest token for this result, keyed by pupil: a reissued
     * token replaces the one before it.
     *
     * @return Collection<int, ResultCheckingPin>
     */
    private function latestTokens(School $school, Examination $examination): Collection
    {
        return ResultCheckingPin::query()
            ->forSchool($school)
            ->where('examination_id', $examination->id)
            ->whereNotNull('bound_student_id')
            ->with(['boundStudent', 'examination'])
            ->latest('id')
            ->get()
            ->unique('bound_student_id')
            ->keyBy('bound_student_id');
    }

    /**
     * A token as shown once on the page.
     *
     * @return array<string, ?string>
     */
    private function shown(?Student $student, ?Examination $examination, string $plain): array
    {
        return [
            'student' => $student?->fullName(),
            'admission_number' => $student?->admission_number,
            'class' => $examination?->class_name,
            'term' => $examination?->term?->label(),
            'session' => $examination?->session,
            'token' => $plain,
        ];
    }
}
