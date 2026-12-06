<?php

namespace App\Http\Controllers\SchoolAdmin;

use App\Enums\Gender;
use App\Enums\RegistrationSource;
use App\Http\Controllers\Concerns\AuthorizesSchoolOwnership;
use App\Http\Controllers\Concerns\SetsPortalCredentials;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\IdentifierChange;
use App\Models\School;
use App\Models\Student;
use App\Rules\UploadedImage;
use App\Services\Attendance\TermAttendance;
use App\Services\IdentifierGenerator;
use App\Services\StudentImport\ExistingStudentMatcher;
use App\Services\StudentImport\StudentMatchCandidates;
use App\Services\StudentLicenceAllocation;
use App\Services\Uploads\UploadStorage;
use App\Support\DuplicateStudentNotice;
use App\Support\Uploads\ImageProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class StudentController extends Controller
{
    use AuthorizesSchoolOwnership;
    use SetsPortalCredentials;

    public function __construct(
        private readonly UploadStorage $uploads,
        private readonly IdentifierGenerator $identifiers,
        private readonly StudentLicenceAllocation $licences,
    ) {}

    public function index(Request $request): View
    {
        $school = $request->user()->school;

        $students = $school->students()
            ->when($request->filled('search'), function ($query) use ($request, $school) {
                $search = $request->string('search');
                $query->where(function ($query) use ($search, $school) {
                    $query->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('admission_number', 'like', "%{$search}%")
                        // A number the student had before the school regenerated it.
                        ->orWhereIn('id', IdentifierChange::holdersMatching($school->id, IdentifierGenerator::ADMISSION, (string) $search));
                });
            })
            ->when($request->filled('class'), fn ($query) => $query->where('class_name', $request->string('class')))
            ->alphabetical()
            ->paginate(in_array((int) $request->query('per_page'), [15, 50, 100], true) ? (int) $request->query('per_page') : 15)
            ->withQueryString();

        $academicLevels = $school->academicLevels()->with('classes')->get();

        return view('school-admin.students.index', [
            'school' => $school,
            'students' => $students,
            'academicLevels' => $academicLevels,
            'classNames' => $school->configuredClassNames(),
            'totalCount' => $school->students()->count(),
            'activeCount' => $school->students()->where('is_active', true)->count(),
            'capacity' => $this->licences->summary($school),
            'nextAdmissionSequence' => $this->identifiers->peekAdmissionSequence($school),
            'levelCodesByClassName' => $academicLevels->flatMap(
                fn ($level) => $level->classes->mapWithKeys(fn ($class) => [$class->name => $level->code ?: 'GEN'])
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $school = $request->user()->school;
        $auto = (bool) $school->auto_generate_admission_numbers;
        $rules = $this->rules($school->id, null, $auto);

        // An admission number that is already taken is checked below, not
        // here: when it belongs to this same child, the admin is offered the
        // existing record rather than told the number is taken.
        $rules['admission_number'] = [$auto ? 'nullable' : 'required', 'string', 'max:50'];

        $validated = $request->validate($rules);

        // MAYBE ALREADY REGISTERED. A child with this name (or this name and
        // the same date of birth, guardian phone or class) is already on the
        // school's records. Nothing is saved yet: the School Admin is shown
        // the existing record(s) and confirms whether this is the same child,
        // whose record is then updated (e.g. moved to the right class,
        // admission number kept), or a different child with the same name.
        $finder = StudentMatchCandidates::forSchool($school);
        $typedNumber = $auto ? null : ($validated['admission_number'] ?? null);
        $candidates = $finder->find($validated, $typedNumber);

        // An admission number held by a child with a different name is a
        // mistake, never a reason to touch that child's record.
        $holder = $finder->holderOfAdmissionNumber($typedNumber);

        if ($holder !== null && ! collect($candidates)->contains('student_id', $holder)) {
            return back()->withErrors(['admission_number' => 'The admission number has already been taken.'])->withInput();
        }

        if ($candidates !== []) {
            $token = Str::random(40);

            Cache::put(StudentExistingMatchController::cacheKey($request, $token), [
                'school_id' => $school->id,
                'data' => Arr::except($validated, 'photo'),
                'photo_path' => $this->storePhoto($request),
                'candidates' => $candidates,
            ], now()->addMinutes(StudentExistingMatchController::TTL_MINUTES));

            return redirect()->route('students.existing.show', ['token' => $token]);
        }

        // The capacity check and the insert happen together, under a lock. A
        // check followed by a separate create would let two simultaneous
        // submissions, a double-click is enough, both pass and both insert.
        $student = $this->licences->withCapacity($school, function () use ($school, $request, $validated) {
            // Two admins registering the same child at the same moment queue
            // here, so the second one sees the first one's record below.
            School::whereKey($school->id)->lockForUpdate()->first();

            // DUPLICATES ARE REFUSED BEFORE ANYTHING IS SAVED. The same check
            // the bulk upload makes, so both ways of registering agree on
            // what "already registered" means. No record is created, no
            // photograph stored and no admission number used up.
            $duplicate = ExistingStudentMatcher::forSchool($school, $validated['class_name'] ?? null)
                ->find($validated);

            if ($duplicate !== null) {
                return DuplicateStudentNotice::for(Student::findOrFail($duplicate['student_id']), $duplicate['reason']);
            }

            if ($school->auto_generate_admission_numbers) {
                $validated['admission_number'] = $this->identifiers->nextAdmissionNumber($school, $validated['class_name'] ?? null);
            }

            return $school->students()->create([
                ...Arr::except($validated, 'photo'),
                'photo_path' => $this->storePhoto($request),
                'registration_source' => RegistrationSource::Single,
            ]);
        });

        if ($student === null) {
            return back()->withErrors([
                'admission_number' => $this->licences->limitReachedMessage($school),
            ])->withInput();
        }

        if (is_array($student)) {
            // The notice is the whole message: who is already registered,
            // their admission number and every detail on the record.
            return back()->with('duplicate_students', [$student]);
        }

        $this->applyCredentialFields($request, $student, 'admission_number', 'Admission Number');

        return $request->filled('login_password')
            ? redirect()->route('students.show', $student)->with('status', "{$student->fullName()} was added successfully.")
            : back()->with('status', "{$student->fullName()} was added successfully.");
    }

    public function show(Student $student): View
    {
        $this->authorizeStudent($student);

        return view('school-admin.students.show', [
            'credentialShare' => $this->credentialShareLink($student, 'Admission Number', (string) $student->admission_number),
            'student' => $student,
            'termTotals' => app(TermAttendance::class)->totalsForStudent($student),

            // The page asks whether this plan has student portal accounts at
            // all before it offers to create login details for one.
            'school' => $student->school,
        ]);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStudent($student);
        $autoGenerate = $student->school->auto_generate_admission_numbers;

        $validated = $request->validate($this->rules($student->school_id, $student->id, $autoGenerate));

        if ($autoGenerate) {
            // The admission number is locked once auto-generation is on,
            // any value submitted for it (the field is disabled in the
            // form, but never trust client input for this) is ignored.
            unset($validated['admission_number']);
        }

        $previousPhoto = $student->photo_path;
        $newPhoto = $this->storePhoto($request);

        // The admission number is the student's permanent identity and the
        // model keeps it as it is through any ordinary edit, a change of
        // class included. The one change it accepts is this: a School Admin,
        // at a school that numbers by hand, correcting the number itself.
        // The old number is kept on record, so receipts and report cards
        // printed under it stay traceable (and it still signs them in).
        $oldNumber = (string) $student->admission_number;
        $newNumber = isset($validated['admission_number']) ? trim((string) $validated['admission_number']) : $oldNumber;
        $correcting = ! $autoGenerate && $newNumber !== '' && $newNumber !== $oldNumber;

        if ($correcting) {
            $validated['admission_number'] = $newNumber;
        } else {
            unset($validated['admission_number']);
        }

        $save = fn () => $student->update([
            ...Arr::except($validated, 'photo'),
            'photo_path' => $newPhoto ?: $student->photo_path,
        ]);

        if ($correcting) {
            Student::correctingAdmissionNumber($save);

            IdentifierChange::create([
                'school_id' => $student->school_id,
                'type' => IdentifierGenerator::ADMISSION,
                'holder_id' => $student->id,
                'old_value' => $oldNumber,
                'new_value' => $newNumber,
                'batch' => (string) Str::uuid(),
                'changed_by' => $request->user()->id,
            ]);

            AuditLog::record(
                'student.admission-number-corrected',
                "Admission number of {$student->fullName()} corrected from {$oldNumber} to {$newNumber}.",
                $student,
            );
        } else {
            $save();
        }

        // The replaced photograph is removed once nothing points at it.
        if ($newPhoto && $previousPhoto && $previousPhoto !== $newPhoto) {
            $this->uploads->delete('local', $previousPhoto);
        }

        $this->applyCredentialFields($request, $student, 'admission_number', 'Admission Number');

        return $request->filled('login_password')
            ? redirect()->route('students.show', $student)->with('status', "{$student->fullName()} was updated successfully.")
            : back()->with('status', "{$student->fullName()} was updated successfully.");
    }

    public function destroy(Student $student): RedirectResponse
    {
        $this->authorizeStudent($student);

        // Deleting is a School Admin's decision alone. See StudentPolicy:
        // a Class Teacher may add and rename, never delete.
        Gate::authorize('delete', $student);

        if ($student->photo_path) {
            Storage::disk('local')->delete($student->photo_path);
        }

        $name = $student->fullName();
        $number = $student->admission_number;
        $student->delete();

        // The admission number is free again: the next student registered
        // is given its sequence, see IdentifierGenerator::nextAdmissionNumber().
        return back()->with('status', $student->school->auto_generate_admission_numbers
            ? "{$name} was removed successfully. Admission number {$number} is free and its number will be given to the next student you register."
            : "{$name} was removed successfully.");
    }

    /**
     * Delete several students/pupils at once: the ones ticked on the list.
     *
     * Each is deleted as a model, not with one mass query, so everything a
     * single deletion does happens for every one of them: the photograph is
     * removed and the admission number is released for reuse. All or nothing,
     * in one transaction: a failure part way leaves every record as it was.
     *
     * Only this school's students are touched. An id from anywhere else is
     * ignored rather than trusted.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $school = $request->user()->school;

        $validated = $request->validate([
            'students' => ['required', 'array', 'min:1', 'max:500'],
            'students.*' => ['required', 'string', 'uuid'],
        ], [
            'students.required' => 'Select at least one student/pupil to delete.',
            'students.max' => 'You can delete up to 500 students/pupils at a time.',
        ]);

        $students = $school->students()->whereIn('uuid', array_unique($validated['students']))->get();

        if ($students->isEmpty()) {
            return back()->withErrors(['students' => 'None of the selected students/pupils could be found. They may already have been deleted.']);
        }

        $students->each(fn (Student $student) => Gate::authorize('delete', $student));

        $photos = $students->pluck('photo_path')->filter()->all();

        DB::transaction(function () use ($students) {
            foreach ($students as $student) {
                $student->delete();
            }
        });

        // Files go once the records are gone for certain.
        foreach ($photos as $photo) {
            Storage::disk('local')->delete($photo);
        }

        $count = $students->count();

        AuditLog::record(
            'students.bulk_deleted',
            sprintf('Deleted %d student(s)/pupil(s): %s.', $count, $students->map(fn (Student $s) => $s->fullName().' ('.$s->admission_number.')')->implode(', ')),
            $school,
        );

        return redirect()->route('students.index', $request->only('search', 'class', 'per_page'))->with('status', sprintf(
            '%s %s deleted.%s',
            number_format($count),
            $count === 1 ? 'student/pupil was' : 'students/pupils were',
            $school->auto_generate_admission_numbers ? ' Their admission numbers are free and will be given to the next students you register.' : '',
        ));
    }

    /**
     * Move the ticked students to another class, as a school does when it
     * splits a class into arms (JSS 1 into JSS 1A, 1B, 1C, 1D) or at the start
     * of a session.
     */
    public function bulkMove(Request $request): RedirectResponse
    {
        $school = $request->user()->school;

        $validated = $request->validate([
            'students' => ['required', 'array', 'min:1', 'max:500'],
            'students.*' => ['required', 'string', 'uuid'],
            'class_name' => ['required', 'string', 'max:50', Rule::in($school->configuredClassNames())],
        ], [
            'students.required' => 'Select at least one student/pupil to move.',
            'class_name.required' => 'Choose the class to move them to.',
            'class_name.in' => 'Choose one of your classes.',
        ]);

        $students = $school->students()->whereIn('uuid', array_unique($validated['students']))->get();

        if ($students->isEmpty()) {
            return back()->withErrors(['students' => 'None of the selected students/pupils could be found.']);
        }

        $students->each(fn (Student $student) => Gate::authorize('update', $student));

        $moving = $students->where('class_name', '!=', $validated['class_name']);

        DB::transaction(function () use ($moving, $validated) {
            foreach ($moving as $student) {
                $student->update(['class_name' => $validated['class_name']]);
            }
        });

        AuditLog::record(
            'students.bulk_moved',
            sprintf('Moved %d student(s)/pupil(s) to %s: %s.', $moving->count(), $validated['class_name'], $moving->map(fn (Student $s) => $s->fullName())->implode(', ')),
            $school,
        );

        return redirect()->route('students.index', $request->only('search', 'class', 'per_page'))->with('status', sprintf(
            '%s %s moved to %s.',
            number_format($moving->count()),
            $moving->count() === 1 ? 'student/pupil was' : 'students/pupils were',
            $validated['class_name'],
        ));
    }

    public function toggleActive(Student $student): RedirectResponse
    {
        $this->authorizeStudent($student);

        // Deactivating always works, it releases a licence.
        if ($student->is_active) {
            $student->update(['is_active' => false]);

            return back()->with('status', "{$student->fullName()} was deactivated.");
        }

        // Reactivating consumes a licence, so it must pass the same check as
        // creating one. Without this, a school at its limit could deactivate a
        // student, admit a new one, then reactivate the first, ending up over
        // its allocation with every individual step looking legitimate.
        $reactivated = $this->licences->withCapacity(
            $student->school,
            function () use ($student): bool {
                $student->update(['is_active' => true]);

                return true;
            },
        );

        if ($reactivated === null) {
            return back()->withErrors([
                'student' => $this->licences->limitReachedMessage($student->school),
            ]);
        }

        return back()->with('status', "{$student->fullName()} is now active.");
    }

    public function updatePassword(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStudent($student);

        $validated = $request->validate([
            'password' => ['required', 'string', Password::defaults(), $this->identityRuleFor($student)],
        ]);

        $student->update(['password' => Hash::make($validated['password']), 'must_change_password' => false]);

        AuditLog::record('password.reset', "Portal password reset for student {$student->fullName()}.", $student);

        return back()->with('status', "Portal password set for {$student->fullName()}.");
    }

    /**
     * Parents and guardians this pupil could be linked to.
     *
     * The reverse of the guardian page's search, so the relationship can be
     * made from whichever side the School Admin happens to be looking at. Same
     * scoping rule: the school_id decides, everything else narrows.
     */
    public function guardianCandidates(Request $request, Student $student): JsonResponse
    {
        $this->authorizeStudent($student);

        $search = trim($request->string('q')->toString());

        $guardians = Guardian::query()
            ->where('school_id', $student->school_id)
            ->whereNotIn('id', $student->guardians()->pluck('guardians.id'))
            ->when($search !== '', fn ($query) => $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('guardian_number', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->limit(25)
            ->get();

        return response()->json([
            'guardians' => $guardians->map(fn (Guardian $guardian) => [
                'uuid' => $guardian->uuid,
                'name' => $guardian->name,
                'email' => $guardian->email,
                'guardian_number' => $guardian->guardian_number,
                'children' => $guardian->students()->count(),
            ])->all(),
        ]);
    }

    /**
     * Link a parent or guardian who already has an account.
     *
     * Separate from storeGuardian(), which creates one from a typed name and
     * email. Both are wanted: a school registering a new parent needs the
     * form, and a school linking a second child to a parent already on the
     * system needs to find them rather than retype an email and hope it
     * matches exactly.
     */
    public function linkGuardian(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStudent($student);

        $validated = $request->validate([
            'guardian' => ['required', 'string'],
            'relationship' => ['nullable', 'string', 'max:50'],
        ]);

        // The uuid arrives in a request and could be any guardian's. It is
        // resolved WITHIN this pupil's school, so one from another school does
        // not resolve at all rather than resolving and then being refused.
        $guardian = Guardian::where('uuid', $validated['guardian'])
            ->where('school_id', $student->school_id)
            ->firstOrFail();

        $guardian->students()->syncWithoutDetaching([
            $student->id => ['relationship' => $validated['relationship'] ?? null],
        ]);

        return back()->with('status', "{$guardian->name} was linked as a guardian for {$student->fullName()}.");
    }

    public function storeGuardian(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStudent($student);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'relationship' => ['nullable', 'string', 'max:50'],
        ]);

        $guardian = Guardian::firstOrCreate(
            ['school_id' => $student->school_id, 'email' => $validated['email']],
            ['name' => $validated['name'], 'phone' => $validated['phone'] ?? null],
        );

        $guardian->students()->syncWithoutDetaching([
            $student->id => ['relationship' => $validated['relationship'] ?? null],
        ]);

        return back()->with('status', "{$guardian->name} was linked as a guardian for {$student->fullName()}.");
    }

    public function updateGuardianPassword(Request $request, Guardian $guardian): RedirectResponse
    {
        $this->authorizeSchoolOwnership($guardian);

        $validated = $request->validate([
            'password' => ['required', 'string', Password::defaults(), $this->identityRuleFor($guardian)],
        ]);

        $guardian->update(['password' => Hash::make($validated['password']), 'must_change_password' => false]);

        AuditLog::record('password.reset', "Portal password reset for guardian {$guardian->name}.", $guardian);

        return back()->with('status', "Portal password set for {$guardian->name}.");
    }

    public function destroyGuardian(Student $student, Guardian $guardian): RedirectResponse
    {
        $this->authorizeStudent($student);
        $this->authorizeSchoolOwnership($guardian);

        $guardian->students()->detach($student->id);

        return back()->with('status', "{$guardian->name} was unlinked from {$student->fullName()}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(int $schoolId, ?int $ignoreId = null, bool $autoGenerateAdmissionNumber = false): array
    {
        return [
            'admission_number' => [
                $autoGenerateAdmissionNumber ? 'nullable' : 'required', 'string', 'max:50',
                Rule::unique('students', 'admission_number')->where('school_id', $schoolId)->ignore($ignoreId),
            ],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'class_name' => ['nullable', 'string', 'max:50'],
            'house' => ['nullable', 'string', 'max:100'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'guardian_email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'admission_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photo' => UploadedImage::rules(ImageProfile::Portrait),
        ];
    }

    private function storePhoto(Request $request): ?string
    {
        if (! $request->hasFile('photo')) {
            return null;
        }

        return $this->uploads->storeImage($request->file('photo'), 'local', 'students', ImageProfile::Portrait, 'photo')->path;
    }

    private function authorizeStudent(Student $student): void
    {
        $this->authorizeSchoolOwnership($student);
    }

    /**
     * Issue this account its login details: the username it signs in with,
     * and the password to go with it.
     *
     * The School Admin is the authority on both. Users may edit their own
     * contact details, but never their login identifier and never their
     * password, see the portal profile controllers.
     */
    public function updateCredentials(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStudent($student);

        $status = $this->saveCredentials(
            $request,
            $student,
            'admission_number',
            $student->fullName(),
            'Admission Number',
        );

        return back()->with('status', $status);
    }
}
