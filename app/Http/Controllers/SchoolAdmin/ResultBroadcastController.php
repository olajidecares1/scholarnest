<?php

namespace App\Http\Controllers\SchoolAdmin;

use App\Enums\ResultDeliveryChannel;
use App\Http\Controllers\Controller;
use App\Models\Examination;
use App\Models\School;
use App\Models\Student;
use App\Notifications\ResultDetailsNotification;
use App\Services\ExaminationResultCalculator;
use App\Services\ResultDetails\GuardianContacts;
use App\Services\ResultDetails\ResultDetailsSender;
use App\Services\WhatsApp\WhatsAppGateway;
use App\Support\ResultDetailsRoutes;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * WhatsApp broadcast of result details: the whole class, or the pupils
 * ticked on Results, each parent sent THEIR OWN child's details on WhatsApp
 * (name, admission number, token, and a link that opens the result
 * directly). No portal.
 *
 * This page is the summary before the one action. The send itself is
 * ResultDetailsController::send (channel WhatsApp), which takes each
 * parent's number from the pupil's own record, and
 * sends every message on its own: automatically when WhatsApp sending is
 * switched on, otherwise one tap per parent from the school's phone.
 *
 * Tokens are the School Admin's to generate, under Exam Tokens: a pupil
 * without one they can use is listed here and left out, never given one.
 */
class ResultBroadcastController extends Controller
{
    public function __construct(
        protected readonly GuardianContacts $contacts,
        protected readonly WhatsAppGateway $whatsApp,
        protected readonly ResultDetailsSender $sender,
    ) {}

    public function show(Request $request, string $examination): View
    {
        $school = $request->user()->school;

        return $this->page($request, $school, Examination::query()->where('school_id', $school->id)->where('uuid', $examination)->firstOrFail(), ResultDetailsRoutes::admin());
    }

    /**
     * The page, for the School Admin or (Staff\ResultBroadcastController) a
     * class teacher, whose caller has already checked the class is theirs.
     */
    protected function page(Request $request, School $school, Examination $exam, ResultDetailsRoutes $rt): View
    {
        $validated = $request->validate([
            'students' => ['nullable', 'array', 'max:500'],
            'students.*' => ['uuid'],
        ]);

        abort_unless($exam->school_id === $school->id, 404);

        $chosen = $validated['students'] ?? [];
        $students = $chosen === []
            ? ExaminationResultCalculator::rosterFor($exam)
            : $school->students()->where('class_name', $exam->class_name)->whereIn('uuid', $chosen)->orderBy('first_name')->get();

        // Only tokens the School Admin generated: nothing is made here.
        $tokens = $this->sender->tokensForResult($school, $exam, $students);
        $withToken = $tokens['ready']->pluck('bound_student_id')->all();

        $numbers = $students->mapWithKeys(fn (Student $student) => [
            $student->id => collect($this->contacts->forChannel($student, ResultDeliveryChannel::WhatsApp)),
        ]);

        $reachable = $students->filter(fn (Student $s) => $numbers[$s->id]->isNotEmpty() && in_array($s->id, $withToken, true));

        return view('school-admin.result-details.broadcast', [
            'school' => $school,
            'examination' => $exam,
            'students' => $students,
            'chosen' => $chosen,
            'reachable' => $reachable->count(),
            'messages' => $reachable->sum(fn (Student $s) => $numbers[$s->id]->count()),
            'missing' => $students->filter(fn (Student $s) => $numbers[$s->id]->isEmpty())->values(),
            'noToken' => $tokens['unusable'],
            'automatic' => $this->whatsApp->forSchool($school)->isConfigured(),
            'resultLinkLive' => $school->resultLinkIsLive(),
            'sample' => $this->sample($school, $exam, $reachable->first() ?? $students->first()),
            'rt' => $rt,

            // One announcement for a broadcast list the school keeps in its
            // own WhatsApp: the same words for every parent, so nothing
            // private (no token, no result), and the parents' numbers as a
            // contact file to make the list with. See contacts().
            'announcement' => $this->announcement($school, $exam),
            'broadcastName' => mb_substr($exam->class_name.' Parents', 0, 25),
            'contactCount' => $this->phoneBook($students, $numbers)->count(),
        ]);
    }

    public function contacts(Request $request, string $examination): Response
    {
        $school = $request->user()->school;

        return $this->contactFile($request, $school, Examination::query()->where('school_id', $school->id)->where('uuid', $examination)->firstOrFail());
    }

    /**
     * The parents' WhatsApp numbers as a contact file (.vcf): opened on a
     * phone, it saves them all at once, ready to add to a broadcast list.
     * WhatsApp only delivers a broadcast to people who have the school's
     * number saved too, and to numbers the school has saved.
     *
     * One contact per number: a parent of two pupils in the class is one
     * contact, named with both children.
     */
    protected function contactFile(Request $request, School $school, Examination $exam): Response
    {
        $validated = $request->validate([
            'students' => ['nullable', 'array', 'max:500'],
            'students.*' => ['uuid'],
        ]);

        abort_unless($exam->school_id === $school->id, 404);

        $chosen = $validated['students'] ?? [];
        $students = $chosen === []
            ? ExaminationResultCalculator::rosterFor($exam)
            : $school->students()->where('class_name', $exam->class_name)->whereIn('uuid', $chosen)->orderBy('first_name')->get();

        $numbers = $students->mapWithKeys(fn (Student $student) => [
            $student->id => collect($this->contacts->forChannel($student, ResultDeliveryChannel::WhatsApp)),
        ]);

        $escape = fn (string $value) => str_replace(['\\', ',', ';', "\n", "\r"], ['\\\\', '\\,', '\\;', ' ', ''], $value);

        $cards = $this->phoneBook($students, $numbers)->map(function (array $entry) use ($exam, $school, $escape) {
            $children = implode(' & ', $entry['children']);
            $name = "{$entry['name']} ({$children}, {$exam->class_name})";

            return implode("\r\n", [
                'BEGIN:VCARD',
                'VERSION:3.0',
                'FN:'.$escape($name),
                'N:;'.$escape($name).';;;',
                'TEL;TYPE=CELL:+'.$entry['digits'],
                'ORG:'.$escape($school->name),
                'NOTE:'.$escape("Parent/guardian of {$children}, {$exam->class_name}"),
                'END:VCARD',
            ]);
        });

        $filename = str($exam->class_name.' parents')->slug()->append('.vcf')->toString();

        return response($cards->implode("\r\n")."\r\n", 200, [
            'Content-Type' => 'text/vcard; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Each parent number once, with the parent's name and their children.
     *
     * @param  Collection<int, Student>  $students
     * @param  Collection<int, Collection<int, array{address: string, name: string}>>  $numbers
     * @return Collection<string, array{digits: string, name: string, children: list<string>}>
     */
    protected function phoneBook(Collection $students, Collection $numbers): Collection
    {
        $book = [];

        foreach ($students as $student) {
            foreach ($numbers[$student->id] ?? [] as $contact) {
                $digits = (string) preg_replace('/\D+/', '', (string) $contact['address']);

                if ($digits === '') {
                    continue;
                }

                $book[$digits] ??= ['digits' => $digits, 'name' => trim((string) ($contact['name'] ?? '')) ?: 'Parent', 'children' => []];
                $book[$digits]['children'][] = $student->first_name;
            }
        }

        return collect($book);
    }

    /**
     * The announcement for a broadcast list: the same for every parent, so
     * it names no child and carries no token.
     */
    protected function announcement(School $school, Examination $exam): string
    {
        return implode("\n", [
            'Dear Parent/Guardian,',
            '',
            "The {$exam->term->label()} {$exam->session} results for {$exam->class_name} at {$school->name} are now out.",
            '',
            "Check your child's result here: ".$school->resultLinkUrl(),
            '',
            "Use the exam token the school sent you for your child. Please keep it private: it opens your child's result.",
            '',
            'Thank you.',
            $school->name,
        ]);
    }

    /** What one parent receives, with the token hidden. */
    private function sample(School $school, Examination $exam, ?Student $student): ?string
    {
        if ($student === null) {
            return null;
        }

        $contact = $this->contacts->forChannel($student, ResultDeliveryChannel::WhatsApp)[0] ?? null;

        return (new ResultDetailsNotification(
            $student,
            $exam,
            '••••••••••••',
            $school->resultLinkUrl().'#…',
            (string) ($contact['name'] ?? 'Parent/Guardian'),
            $school->verifiedWhatsApp(),
        ))->forWhatsApp()['text'];
    }
}
