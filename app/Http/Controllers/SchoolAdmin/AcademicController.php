<?php

namespace App\Http\Controllers\SchoolAdmin;

use App\Enums\ClassStream;
use App\Enums\CumulativeAverageBasis;
use App\Enums\ExamTerm;
use App\Http\Controllers\Concerns\AuthorizesSchoolOwnership;
use App\Http\Controllers\Controller;
use App\Models\AcademicLevel;
use App\Models\AcademicTerm;
use App\Models\GradeBand;
use App\Models\School;
use App\Models\SchoolClass;
use App\Services\ClassArms;
use App\Services\ClassRenamer;
use App\Services\DefaultAcademicStructure;
use App\Services\DefaultClassSubjects;
use App\Support\AcademicSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class AcademicController extends Controller
{
    use AuthorizesSchoolOwnership;

    public function index(Request $request): View
    {
        $school = $request->user()->school;

        DefaultAcademicStructure::seedFor($school);

        return view('school-admin.academics.index', [
            'website' => $school->website,
            'levels' => $school->academicLevels()->with('classes')->get(),
            'terms' => AcademicTerm::where('school_id', $school->id)->orderByDesc('session')->orderBy('term')->get(),
            'gradeBands' => $school->gradeBands,

            // Once a school has its own scale, that scale is the only one its
            // pupils are graded on, so anything it leaves uncovered has to be
            // visible here rather than discovered on a report card.
            'gradeCoverageGaps' => GradeBand::coverageGaps($school),
            'sessionOptions' => AcademicSession::options(),
            'termOptions' => ExamTerm::cases(),
            'cumulativeSchool' => $school,
            'cumulativeBasisOptions' => CumulativeAverageBasis::cases(),
            'armNames' => ClassArms::labelsFor($school),
            'ownArmNames' => $school->default_arm_names ?? [],
        ]);
    }

    public function storeTerm(Request $request): RedirectResponse
    {
        $school = $request->user()->school;

        $validated = $request->validate([
            'session' => ['required', Rule::in(AcademicSession::options())],
            'term' => ['required', Rule::enum(ExamTerm::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            // The days the school actually opened. Optional: left empty, the
            // weekdays between the two dates are used. Checked against what
            // the term can hold, a term of 60 weekdays cannot have 70 school
            // days, but Saturdays are allowed for, hence calendar days.
            'school_days' => ['nullable', 'integer', 'min:1', 'max:366'],
        ]);

        $calendarDays = Carbon::parse($validated['starts_on'])->diffInDays(Carbon::parse($validated['ends_on'])) + 1;

        if (($validated['school_days'] ?? null) && $validated['school_days'] > $calendarDays) {
            return back()->withInput()->withErrors(['school_days' => "A term of {$calendarDays} calendar days cannot have {$validated['school_days']} school days."]);
        }

        AcademicTerm::updateOrCreate(
            ['school_id' => $school->id, 'session' => $validated['session'], 'term' => $validated['term']],
            ['starts_on' => $validated['starts_on'], 'ends_on' => $validated['ends_on'], 'school_days' => $validated['school_days'] ?? null],
        );

        return back()->with('status', 'Term dates saved.');
    }

    public function destroyTerm(AcademicTerm $term): RedirectResponse
    {
        $this->authorizeSchoolOwnership($term);

        $term->delete();

        return back()->with('status', 'Term dates removed.');
    }

    /**
     * Turn cumulative session results on or off for this school.
     *
     * Only the two settings change. No mark, grade, position or published
     * card is touched, so switching it either way leaves every term result
     * exactly as it was; the session figures are worked out when a card is
     * shown, from the term results that already exist.
     */
    public function updateCumulativeResults(Request $request): RedirectResponse
    {
        $school = $request->user()->school;

        $validated = $request->validate([
            'cumulative_results_enabled' => ['nullable', 'boolean'],
            'cumulative_average_basis' => ['required', Rule::enum(CumulativeAverageBasis::class)],
        ]);

        $school->update([
            'cumulative_results_enabled' => $request->boolean('cumulative_results_enabled'),
            'cumulative_average_basis' => $validated['cumulative_average_basis'],
        ]);

        return back()->with('status', $school->usesCumulativeResults()
            ? 'Cumulative session results are on. Third Term report cards now show the full session.'
            : 'Cumulative session results are off. Report cards show each term on its own.');
    }

    public function storeGradeBand(Request $request): RedirectResponse
    {
        $school = $request->user()->school;
        $validated = $request->validate($this->gradeBandRules());

        if ($clash = $this->overlapError($school, $validated)) {
            return back()->withErrors(['min_percent' => $clash])->withInput();
        }

        $school->gradeBands()->create([
            ...$validated,
            'position' => $school->gradeBands()->count(),
        ]);

        return back()->with('status', "Grade \"{$validated['letter']}\" added.");
    }

    public function updateGradeBand(Request $request, GradeBand $gradeBand): RedirectResponse
    {
        $this->authorizeGradeBand($gradeBand);

        $validated = $request->validate($this->gradeBandRules());

        if ($clash = $this->overlapError($gradeBand->school, $validated, $gradeBand->id)) {
            return back()->withErrors(['min_percent' => $clash])->withInput();
        }

        $gradeBand->update($validated);

        return back()->with('status', "Grade \"{$gradeBand->letter}\" updated.");
    }

    /**
     * Refuse a band that covers percentages another band already claims.
     *
     * Two bands over the same mark make the grade depend on which sorts first,
     * so a pupil on 65% could be a B or a C depending on the order rows happen
     * to come back in. Caught here rather than left to surface as an
     * inexplicable grade on a report card.
     *
     * @param  array<string, mixed>  $validated
     */
    private function overlapError(School $school, array $validated, ?int $ignoreId = null): ?string
    {
        $clashes = GradeBand::overlapsFor(
            $school,
            (int) $validated['min_percent'],
            (int) $validated['max_percent'],
            $ignoreId,
        );

        if ($clashes === []) {
            return null;
        }

        return sprintf(
            '%d to %d%% overlaps %s. Grade ranges cannot cover the same percentage twice.',
            $validated['min_percent'],
            $validated['max_percent'],
            implode(' and ', $clashes),
        );
    }

    public function destroyGradeBand(GradeBand $gradeBand): RedirectResponse
    {
        $this->authorizeGradeBand($gradeBand);

        $letter = $gradeBand->letter;
        $gradeBand->delete();

        return back()->with('status', "Grade \"{$letter}\" removed.");
    }

    /**
     * @return array<string, mixed>
     */
    private function gradeBandRules(): array
    {
        return [
            'min_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'max_percent' => ['required', 'integer', 'min:0', 'max:100', 'gte:min_percent'],
            'letter' => ['required', 'string', 'max:3'],
            'description' => ['nullable', 'string', 'max:100'],
        ];
    }

    private function authorizeGradeBand(GradeBand $gradeBand): void
    {
        $this->authorizeSchoolOwnership($gradeBand);
    }

    public function storeLevel(Request $request): RedirectResponse
    {
        $school = $request->user()->school;
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:10'],
        ]);

        $school->academicLevels()->create([
            ...$validated,
            'sort_order' => $school->academicLevels()->count(),
        ]);

        return back()->with('status', "\"{$validated['name']}\" level added successfully.");
    }

    public function updateLevel(Request $request, AcademicLevel $level): RedirectResponse
    {
        $this->authorizeLevel($level);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:10'],
        ]);
        $level->update($validated);

        return back()->with('status', "\"{$level->name}\" updated successfully.");
    }

    public function destroyLevel(AcademicLevel $level): RedirectResponse
    {
        $this->authorizeLevel($level);

        $name = $level->name;
        $level->delete();

        return back()->with('status', "\"{$name}\" and its classes were removed.");
    }

    public function storeClass(Request $request, AcademicLevel $level): RedirectResponse
    {
        $this->authorizeLevel($level);

        $validated = $request->validate($this->classRules());

        $class = $level->classes()->create([
            ...$validated,
            'school_id' => $level->school_id,
            'sort_order' => $level->classes()->count(),
        ]);

        // A new class starts with its default subjects.
        DefaultClassSubjects::ensureForClass($class);

        return back()->with('status', "\"{$validated['name']}\" added successfully.");
    }

    public function updateClass(Request $request, SchoolClass $class): RedirectResponse
    {
        $this->authorizeClass($class);

        // An arm is renamed by its arm name: "A" to "Gold" makes "JSS 1 Gold".
        if ($class->isArm()) {
            $validated = $request->validate([
                'arm' => ['required', 'string', 'max:30', 'regex:/^[\pL\pN][\pL\pN \'&().-]*$/u'],
            ], ['arm.regex' => 'Use letters and numbers for the arm\'s name, e.g. B or Gold.']);

            try {
                $arm = ClassArms::rename($class, $validated['arm']);
            } catch (InvalidArgumentException $e) {
                return back()->withErrors(['arm' => $e->getMessage()]);
            }

            return back()->with('status', "Renamed to \"{$arm->name}\". Its students, teachers, subjects and results moved with it.");
        }

        $validated = $request->validate($this->classRules());
        $name = trim($validated['name']);

        if ($name !== $class->name && ClassRenamer::nameInUse($class->school, $name, $class->name)) {
            return back()->withErrors(['name' => "There is already a class called {$name}."]);
        }

        // The class's students, teachers, subjects, scores and attendance
        // move to the new name with it.
        ClassRenamer::rename($class->school, $class->name, $name);
        $class->refresh()->update(['stream' => $validated['stream'] ?? null]);

        return back()->with('status', "\"{$class->name}\" updated successfully.");
    }

    /**
     * Split a class into arms (JSS 1A, 1B, 1C, 1D), or every class in its
     * level at once. The class becomes arm A, keeping everything it had.
     */
    public function storeArms(Request $request, SchoolClass $class): RedirectResponse
    {
        $this->authorizeClass($class);

        $request->validate([
            'names' => ['required', 'array', 'min:2', 'max:'.ClassArms::MAX_ARMS],
            'names.*' => ['required', 'string', 'max:30'],
            'whole_level' => ['nullable', 'boolean'],
            'remember' => ['nullable', 'boolean'],
        ], [
            'names.min' => 'A class needs at least 2 arms.',
            'names.*.required' => 'Give every arm a name, e.g. A or Gold.',
        ]);

        try {
            $labels = ClassArms::cleanLabels($request->input('names'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['arms' => $e->getMessage()]);
        }

        $classes = $request->boolean('whole_level')
            ? $class->academicLevel->classes()->whereNull('arm_of')->get()
            : collect([$class]);

        $split = [];

        try {
            DB::transaction(function () use ($classes, $labels, &$split) {
                foreach ($classes as $each) {
                    if (! $each->isArm()) {
                        ClassArms::split($each, $labels);
                        $split[] = $each->arm_of;
                    }
                }
            });
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['arms' => $e->getMessage()]);
        }

        if ($request->boolean('remember')) {
            $class->school->update(['default_arm_names' => $labels]);
        }

        return back()->with('status', sprintf(
            '%s now %s arms %s. Its students, teacher and subjects are in arm %s: move students to their arms from the Students list.',
            implode(', ', $split),
            count($split) === 1 ? 'has' : 'each have',
            implode(', ', $labels),
            $labels[0],
        ));
    }

    /**
     * The school's own arm names (Gold, Diamond, Silver), offered every time
     * it splits a class or adds an arm. Empty goes back to A, B, C, D.
     */
    public function updateArmNames(Request $request): RedirectResponse
    {
        $school = $request->user()->school;
        $request->validate(['arm_names' => ['nullable', 'string', 'max:400']]);

        $names = collect(preg_split('/[,\n]+/', (string) $request->input('arm_names')))
            ->map(fn ($name) => trim($name))
            ->filter()
            ->values()
            ->all();

        if ($names === []) {
            $school->update(['default_arm_names' => null]);

            return back()->with('status', 'New arms will be named A, B, C, D.');
        }

        try {
            $names = ClassArms::cleanLabels($names);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['arm_names' => $e->getMessage()]);
        }

        $school->update(['default_arm_names' => $names]);

        return back()->with('status', 'New arms will be named '.implode(', ', $names).'.');
    }

    /** One more arm for a class that already has arms. */
    public function storeArm(SchoolClass $class): RedirectResponse
    {
        $this->authorizeClass($class);

        try {
            $arm = ClassArms::add($class);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['arms' => $e->getMessage()]);
        }

        return back()->with('status', "\"{$arm->name}\" added, with the same subjects as the other arms.");
    }

    /**
     * @return array<string, mixed>
     */
    private function classRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'stream' => ['nullable', Rule::enum(ClassStream::class)],
        ];
    }

    public function destroyClass(SchoolClass $class): RedirectResponse
    {
        $this->authorizeClass($class);

        // Its students would be left in a class that no longer exists.
        $students = $class->school->students()->where('class_name', $class->name)->count();

        if ($students > 0) {
            return back()->withErrors(['class' => sprintf(
                '%s still has %d %s. Move %s to another class from the Students list first.',
                $class->name,
                $students,
                $students === 1 ? 'student' : 'students',
                $students === 1 ? 'them' : 'them all',
            )]);
        }

        $name = $class->name;
        $class->delete();

        return back()->with('status', "\"{$name}\" removed successfully.");
    }

    private function authorizeLevel(AcademicLevel $level): void
    {
        $this->authorizeSchoolOwnership($level);
    }

    private function authorizeClass(SchoolClass $class): void
    {
        $this->authorizeSchoolOwnership($class);
    }
}
