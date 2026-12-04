<?php

namespace App\Http\Controllers;

use App\Enums\ResultTokenAccessOutcome;
use App\Http\Requests\IdentifyStudentRequest;
use App\Http\Requests\VerifyResultPinRequest;
use App\Models\ResultCheckingPinUsage;
use App\Models\School;
use App\Models\SecurityEvent;
use App\Models\Student;
use App\Services\IdentifierGenerator;
use App\Services\PublishedResultData;
use App\Services\ReportCardData;
use App\Services\ResultAccessPolicy;
use App\Services\ResultCheckIdentity;
use App\Services\ResultRepository;
use App\Services\ResultTokenVerifier;
use App\Services\Security\SecurityMonitor;
use App\Support\DownloadName;
use App\Support\PreviousIdentifier;
use App\Support\ResultCheckRoutes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Redeeming a result token.
 *
 * Deliberately independent of the front-facing school website, because it must
 * work identically on all three plans, Basic schools have no website and no
 * portal at all, and a result token is not a plan feature.
 *
 * Nothing on this path takes a student, a result, a term or a session from the
 * request. The only input is the token, and everything shown is read from what
 * that token is bound to. There is no id in a URL for anyone to increment.
 */
class CheckResultController extends Controller
{
    public function __construct(
        private readonly ResultTokenVerifier $verifier,
        private readonly ResultAccessPolicy $access,
        private readonly ResultCheckIdentity $identity,
        private readonly ResultRepository $repository,
        private readonly PublishedResultData $publishedData,
    ) {}

    public function create(Request $request, School $school): View
    {
        $this->assertResultLinkIsLive($school);

        // Coming back to step one abandons whoever was identified, so a shared
        // computer does not offer the last family's child to the next.
        $this->identity->forget($request, $school);

        return view('check-result.show', ['school' => $school]);
    }

    /**
     * Step one: name the pupil from their School ID / Admission Number.
     *
     * Answering this confirms that a given admission number belongs to a named
     * child, before any token has been shown, so it is rate limited on
     * successes as well as failures. See {@see IdentifyStudentRequest}.
     */
    public function identify(IdentifyStudentRequest $request, School $school): RedirectResponse
    {
        $this->assertResultLinkIsLive($school);

        $request->ensureIsNotRateLimited($school);

        $student = Student::where('school_id', $school->id)
            ->where('is_active', true)
            // Case and stray spaces do not matter: "tga - 2026/2027 - jur - 005"
            // finds TGA-2026/2027-JUR-005. Admission numbers never hold a space.
            ->whereRaw("LOWER(REPLACE(admission_number, ' ', '')) = ?", [mb_strtolower(preg_replace('/\s+/u', '', $request->string('admission_number')->toString()))])
            ->first();

        // A number the school has since regenerated still finds the pupil.
        if ($student === null) {
            $previous = PreviousIdentifier::holder($school, IdentifierGenerator::ADMISSION, $request->string('admission_number')->toString());
            $student = $previous instanceof Student && $previous->is_active ? $previous : null;
        }

        if ($student === null) {
            $request->recordFailure($school);

            // Deliberately not "no pupil has that admission number". The reply
            // to a wrong number and the reply to a number belonging to a
            // deactivated pupil are the same sentence.
            throw ValidationException::withMessages([
                'admission_number' => 'We could not find that School ID or Admission Number at this school. Check it and try again.',
            ]);
        }

        $request->clearFailures($school);
        $request->recordLookup($school);

        $this->identity->remember($request, $school, $student);

        return redirect()->to(ResultCheckRoutes::url('confirm', $school));
    }

    /**
     * Step two: confirm who was found, then ask for the token.
     *
     * The pupil comes from the session, never the address, so there is no id
     * here for anyone to change.
     */
    public function confirm(Request $request, School $school): View|RedirectResponse
    {
        $this->assertResultLinkIsLive($school);

        $student = $this->identity->resolve($request, $school);

        if ($student === null) {
            return redirect()->to(ResultCheckRoutes::url('show', $school));
        }

        return view('check-result.confirm', [
            'school' => $school,
            'student' => $student,
        ]);
    }

    public function verify(VerifyResultPinRequest $request, School $school): RedirectResponse
    {
        $this->assertResultLinkIsLive($school);

        // The token is only ever checked against the pupil already identified.
        // Losing the session means starting again rather than falling back to
        // a token-only check, which would reopen the flow this replaced.
        $student = $this->identity->resolve($request, $school);

        if ($student === null) {
            return redirect()->to(ResultCheckRoutes::url('show', $school))->withErrors(['admission_number' => 'Please enter the School ID or Admission Number again.']);
        }

        try {
            $request->ensureIsNotRateLimited($school);
        } catch (ValidationException $exception) {
            // Logged as well, because a burst of attempts hitting the limiter
            // is precisely the pattern a school would want to see.
            $this->verifier->logRateLimited($school, $request);

            throw $exception;
        }

        // $forStudent is what makes another child's token useless here: the
        // verifier refuses a token bound to anyone but this pupil, and refuses
        // it before counting the use, so a mistyped token costs nothing.
        $usage = $this->verifier->verify(
            $school,
            $request->string('code')->toString(),
            $request,
            forStudent: $student,
        );

        if ($usage === null) {
            $request->hit($school);

            // A wrong PIN, for the Security page; a great many from one
            // address is someone guessing, and the address is blocked.
            if ($this->verifier->lastOutcome !== ResultTokenAccessOutcome::ResultUnavailable) {
                $monitor = app(SecurityMonitor::class);
                $limit = config('security.limits.result_pin');
                $monitor->record($request, 'pin.failed', SecurityEvent::LOW, "Wrong result PIN for {$student->fullName()}", schoolId: $school->id);

                if ($monitor->strike($request, 'result-pin', $limit['attempts'], $limit['minutes'], $limit['block_minutes'], 'Result PIN guessing')) {
                    $monitor->record($request, 'pin.guessing', SecurityEvent::HIGH, "{$limit['attempts']} wrong result PINs in {$limit['minutes']} minutes from one address", schoolId: $school->id);
                }
            }

            // One message for every kind of failure, with ONE exception.
            //
            // Saying which check failed would let someone learn that a token
            // is real but revoked, or that it belongs to another child, and
            // each of those is a fact worth keeping to ourselves.
            //
            // A result that has not been published yet is not such a fact. To
            // reach this line with that outcome, the person has already named
            // the pupil and holds that pupil's own live token, so they are
            // told what is actually wrong. "Invalid Result Token" here sent
            // parents back to a school that could see the token was fine, and
            // left both of them stuck.
            throw ValidationException::withMessages([
                'code' => $this->verifier->lastOutcome === ResultTokenAccessOutcome::ResultUnavailable
                    ? ResultTokenVerifier::RESULT_PENDING_MESSAGE
                    : ResultTokenVerifier::GENERIC_FAILURE_MESSAGE,
            ]);
        }

        $request->clearLimiter($school);

        return redirect()->to(ResultCheckRoutes::url('result', $school, ['usage' => $usage]));
    }

    /**
     * The result itself.
     *
     * Reached only by redirect after a successful verification. The usage is
     * bound by its uuid, so the address cannot be walked from one result to the
     * next, and it is re-checked against this school on every request rather
     * than trusted because it was valid a moment ago.
     */
    public function result(Request $request, School $school, ResultCheckingPinUsage $usage): View
    {
        $this->assertResultLinkIsLive($school);

        // The identification has done its job. Dropping it here means a shared
        // or public computer does not leave the next visitor one step from
        // this child's result.
        $this->identity->forget($request, $school);

        // The school comes from the address; the token's school comes from the
        // token. They must be the same school, and this is the check that says
        // so, editing the address to another school's link cannot reach this
        // result, because the usage behind it still belongs where it did.
        abort_unless($usage->pin?->school_id === $school->id, 404);

        // The token that authorised this view may have been revoked or
        // suspended since, by the school, or by the Super Admin looking into
        // something. Re-checking here means the result page closes with it,
        // rather than staying open to whoever still holds the link.
        $token = $usage->pin;

        abort_if(
            $token->status->allowsAccess() === false && $token->status->value !== 'exhausted',
            404,
        );

        // The same shared engine every other portal renders from, School
        // Admin, Teacher, Student and Guardian all call ReportCardData::for().
        //
        // This page used to hand-roll its own subject list and average, which
        // meant a token-delivered result was quietly a different document from
        // the one the school saw: no attendance, no position, no remarks, and
        // its own idea of what the average was. A parent comparing the two
        // would have been right to ask which was correct.
        // Fees. A valid token proves the holder is entitled to THIS student's
        // result; it does not decide whether the school is ready to hand it
        // over. Checked here rather than at redemption so that a balance
        // settled after the token was used opens the result on the next visit,
        // and one raised afterwards closes it again.
        //
        // The reason is stated plainly, unlike the token errors, which are
        // deliberately vague. Different audience: a vague token error protects
        // against someone guessing at tokens, whereas whoever reaches this
        // point has already proved their claim to this particular result. The
        // balance is the one thing they can act on.
        if ($lockMessage = $this->access->lockMessage($usage->student, $usage->examination)) {
            return view('check-result.locked', [
                'school' => $school,
                'student' => $usage->student,
                'examination' => $usage->examination,
                'message' => $lockMessage,
            ]);
        }

        // Published, or not yet. A valid token for a result the school has not
        // released is not an error and must not read like one, the family did
        // nothing wrong, and the token is not spent by being told to wait.
        if ($this->publishedCardIsMissing($school, $usage)) {
            return view('check-result.pending', [
                'school' => $school,
                'student' => $usage->student,
                'examination' => $usage->examination,
            ]);
        }

        return view('check-result.result', [
            ...$this->cardFor($school, $usage),
            'usage' => $usage,
        ]);
    }

    /**
     * The report card this token opens.
     *
     * On a Basic school it comes out of the Result Repository, the card the
     * school pushed and approved, and nowhere else. A result the school has
     * not published yet is not shown half-finished; the page says it is not
     * ready, which is the truth and is something a parent can act on.
     *
     * Every other plan reads the marks live, exactly as before. See
     * School::resultsComeFromRepository().
     *
     * The 404 is a backstop. result() checks first and shows the page that
     * explains the wait; nothing should reach this abort from there.
     *
     * @return array<string, mixed>
     */
    private function cardFor(School $school, ResultCheckingPinUsage $usage): array
    {
        if (! $school->resultsComeFromRepository()) {
            return ReportCardData::for($usage->examination, $usage->student);
        }

        $published = $this->repository->find($school, $usage->student, $usage->examination);

        abort_if($published === null, 404);

        return $this->publishedData->rehydrate($published);
    }

    /**
     * Whether there is a published card to hand over at all.
     *
     * Separated from cardFor() so the page that explains the wait can be shown
     * instead of a 404, a parent holding a valid token has done nothing wrong
     * and should be told the school has not released this result yet.
     */
    private function publishedCardIsMissing(School $school, ResultCheckingPinUsage $usage): bool
    {
        return $school->resultsComeFromRepository()
            && $this->repository->find($school, $usage->student, $usage->examination) === null;
    }

    /**
     * The same report card as a file.
     *
     * Guarded exactly as the result page is, and for the same reason: this is a
     * second address that hands over a child's marks, so it re-runs every check
     * rather than assuming whoever reached it came through the page. The fee
     * hold applies here too, a result that cannot be read cannot be saved
     * either.
     */
    public function download(Request $request, School $school, ResultCheckingPinUsage $usage): Response
    {
        $this->assertResultLinkIsLive($school);
        $this->assertUsageIsStillGood($school, $usage);

        abort_if($this->access->isLocked($usage->student, $usage->examination), 404);

        // Nothing to save until the school has published it. A 404 here rather
        // than the pending page, because this address returns a file, there
        // is no page to explain anything on.
        abort_if($this->publishedCardIsMissing($school, $usage), 404);

        $pdf = Pdf::loadView(
            'school-admin.results.pdf.report-card',
            $this->cardFor($school, $usage),
        )->setPaper('a4');

        return $pdf->download(DownloadName::pdf('result', $usage->student->admission_number));
    }

    /**
     * The checks that stand between a usage uuid and a child's marks.
     *
     * The school on the address and the school on the token must agree, and the
     * token must still be one that grants access, it may have been revoked or
     * suspended since it was redeemed.
     */
    private function assertUsageIsStillGood(School $school, ResultCheckingPinUsage $usage): void
    {
        abort_unless($usage->pin?->school_id === $school->id, 404);

        $token = $usage->pin;

        abort_if(
            $token->status->allowsAccess() === false && $token->status->value !== 'exhausted',
            404,
        );
    }

    /**
     * Refuse a school's own result address once the school has switched it off.
     *
     * 404 rather than a message, because a revoked link should look like no
     * link. Only reachable through the school-result routes: the older
     * /schools/{slug}/check-result path is not the address a school hands out
     * and is not something it can revoke.
     */
    private function assertResultLinkIsLive(School $school): void
    {
        if (request()->routeIs('school-result.*')) {
            abort_unless($school->resultLinkIsLive(), 404);
        }
    }
}
