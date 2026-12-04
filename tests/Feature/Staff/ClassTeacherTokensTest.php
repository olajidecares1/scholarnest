<?php

use App\Enums\PlanKey;
use App\Enums\ResultCheckingPinStatus;
use App\Enums\ResultDeliveryStatus;
use App\Enums\StaffRole;
use App\Enums\SubscriptionStatus;
use App\Enums\TeacherAssignmentType;
use App\Enums\UserRole;
use App\Models\Examination;
use App\Models\Plan;
use App\Models\ResultCheckingPin;
use App\Models\ResultDetailDelivery;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\ResultTokenIssuer;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

/*
 * Class teachers managing exam tokens for their own class, in the staff
 * portal, once the School Admin allows it.
 */

beforeEach(function () {
    Notification::fake();
    config(['services.whatsapp.token' => null]);

    $this->school = School::factory()->create(['result_link_enabled' => true]);
    $plan = Plan::firstOrCreate(['key' => PlanKey::Standard], Plan::factory()->make(['key' => PlanKey::Standard])->toArray());
    Subscription::factory()->create(['school_id' => $this->school->id, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::Active]);
    $this->admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $this->school->id]);

    $this->teacher = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher, 'first_name' => 'Grace', 'last_name' => 'Bello']);
    TeacherAssignment::factory()->create(['school_id' => $this->school->id, 'staff_id' => $this->teacher->id, 'class_name' => 'JSS 1', 'type' => TeacherAssignmentType::ClassTeacher]);

    $this->exam = Examination::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1', 'session' => $this->school->currentSession(), 'term' => 'first']);
    $this->ada = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1', 'is_active' => true, 'first_name' => 'Ada', 'last_name' => 'Obi', 'admission_number' => 'AKN/001', 'guardian_phone' => '08031234567', 'guardian_email' => 'ada.parent@example.com']);
    $this->ben = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 1', 'is_active' => true, 'first_name' => 'Ben', 'last_name' => 'Eze', 'admission_number' => 'AKN/002', 'guardian_phone' => '08051112222']);

    // Another class, another teacher: never the first teacher's.
    $this->otherExam = Examination::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 2', 'session' => $this->school->currentSession(), 'term' => 'first']);
    $this->cara = Student::factory()->create(['school_id' => $this->school->id, 'class_name' => 'JSS 2', 'is_active' => true, 'first_name' => 'Cara', 'last_name' => 'Uche', 'admission_number' => 'AKN/003']);
});

function allowClassTeachers(object $test): void
{
    $test->actingAs($test->admin)->post(route('result-pins.class-teachers.toggle'))->assertRedirect();
    expect($test->school->fresh()->class_teacher_tokens)->toBeTrue();
}

test('off until the School Admin allows it: the class teacher finds the page, which says what to ask for, and nothing works', function () {
    // Found from the menu and from Report Cards.
    $this->actingAs($this->teacher, 'staff')->get(route('staff.dashboard', $this->school))->assertSee(route('staff.tokens.index', $this->school), false);
    $this->actingAs($this->teacher, 'staff')->get(route('staff.results.index', $this->school))->assertSee('Exam Tokens for JSS 1');

    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.index', $this->school))
        ->assertOk()
        ->assertSee('Not switched on yet')
        ->assertSee('Allow class teachers')
        ->assertDontSee('Generate missing tokens');

    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$this->school, $this->exam]))->assertForbidden();
    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.print', [$this->school, $this->exam]))->assertForbidden();
    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.details.history', $this->school))->assertForbidden();
    expect(ResultCheckingPin::count())->toBe(0);

    // A teacher who is not a class teacher sees no link at all.
    $subjectOnly = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher]);
    $this->actingAs($subjectOnly, 'staff')->get(route('staff.dashboard', $this->school))->assertDontSee(route('staff.tokens.index', $this->school), false);

    $this->actingAs($this->admin)->get(route('result-pins.index'))->assertSee('Allow class teachers');
});

test('once allowed, a class teacher generates tokens for their class, shown once, recorded as theirs', function () {
    allowClassTeachers($this);

    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.index', $this->school))
        ->assertOk()
        ->assertSee('Ada Obi')->assertSee('Ben Eze')->assertDontSee('Cara Uche')
        ->assertSee('Generate missing tokens');

    $response = $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$this->school, $this->exam]));
    $response->assertRedirect()->assertSessionHas('issued_tokens', fn ($tokens) => count($tokens) === 2);

    $pin = ResultCheckingPin::where('bound_student_id', $this->ada->id)->sole();
    expect($pin->generated_by)->toBeNull()
        ->and($pin->generated_by_staff_id)->toBe($this->teacher->id)
        ->and($pin->examination_id)->toBe($this->exam->id);

    // Again: nobody gets a second working token.
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$this->school, $this->exam]));
    expect(ResultCheckingPin::where('bound_student_id', $this->ada->id)->count())->toBe(1);

    $this->actingAs($this->admin)->get(route('result-pins.index'))->assertSee('Allowed');
});

test('a class teacher can reissue, show, pause, put back and revoke their own pupils\' tokens', function () {
    allowClassTeachers($this);
    $pin = app(ResultTokenIssuer::class)->issue($this->school, $this->ada, $this->exam, $this->admin)['token'];

    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.reveal', [$this->school, $pin]))
        ->assertSessionHas('issued_tokens', fn ($t) => $t[0]['token'] === $pin->plainToken());

    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.suspend', [$this->school, $pin]));
    expect($pin->fresh()->status)->toBe(ResultCheckingPinStatus::Suspended);
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.suspend', [$this->school, $pin]));
    expect($pin->fresh()->status)->toBe(ResultCheckingPinStatus::Active);

    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.reissue', [$this->school, $pin]));
    expect($pin->fresh()->status)->toBe(ResultCheckingPinStatus::Revoked);
    $fresh = ResultCheckingPin::where('bound_student_id', $this->ada->id)->latest('id')->first();
    expect($fresh->generated_by_staff_id)->toBe($this->teacher->id);

    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.revoke', [$this->school, $fresh]));
    expect($fresh->fresh()->status)->toBe(ResultCheckingPinStatus::Revoked);
});

test('a class teacher can never touch another class\'s tokens or messages', function () {
    allowClassTeachers($this);
    $theirs = app(ResultTokenIssuer::class)->issue($this->school, $this->cara, $this->otherExam, $this->admin)['token'];

    foreach (['reveal', 'reissue', 'suspend', 'revoke'] as $action) {
        $this->actingAs($this->teacher, 'staff')->post(route("staff.tokens.{$action}", [$this->school, $theirs]))->assertNotFound();
    }

    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$this->school, $this->otherExam]))->assertNotFound();
    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.print', [$this->school, $this->otherExam]))->assertNotFound();
    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.details.broadcast', [$this->school, $this->otherExam]))->assertNotFound();
    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.details.contacts', [$this->school, $this->otherExam]))->assertNotFound();
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.details.send', $this->school), ['channel' => 'email', 'examination' => $this->otherExam->uuid, 'all' => '1'])->assertForbidden();

    // A School Admin's message to that class's parents: not in this teacher's history.
    $this->actingAs($this->admin)->post(route('result-pins.details.send'), ['channel' => 'whatsapp', 'examination' => $this->otherExam->uuid, 'students' => [$this->cara->uuid]]);
    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.details.history', $this->school))->assertOk()->assertDontSee('Cara Uche');

    $delivery = ResultDetailDelivery::where('student_id', $this->cara->id)->first();
    if ($delivery) {
        $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.details.whatsapp', [$this->school, $delivery]))->assertNotFound();
    }

    // Another teacher, with the setting on but no class: refused.
    $subjectOnly = Staff::factory()->create(['school_id' => $this->school->id, 'role' => StaffRole::Teacher]);
    $this->actingAs($subjectOnly, 'staff')->get(route('staff.tokens.index', $this->school))->assertForbidden();
});

test('a class teacher sends their class\'s details to parents, in the staff portal, recorded as theirs', function () {
    allowClassTeachers($this);
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$this->school, $this->exam]));

    // The confirmation, in the staff portal.
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.details.preview', $this->school), ['channel' => 'both', 'examination' => $this->exam->uuid, 'all' => '1'])
        ->assertOk()
        ->assertSee(route('staff.tokens.details.send', $this->school), false)
        ->assertDontSee(route('result-pins.details.send'), false);

    // WhatsApp only, without automatic sending: straight to Send on WhatsApp.
    $response = $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.details.send', $this->school), ['channel' => 'whatsapp', 'examination' => $this->exam->uuid, 'all' => '1']);
    $batch = ResultDetailDelivery::where('student_id', $this->ada->id)->value('batch');
    $response->assertRedirect(route('staff.tokens.details.whatsapp-queue', [$this->school, 'batch' => $batch]));

    $row = ResultDetailDelivery::where('student_id', $this->ada->id)->sole();
    expect($row->sent_by)->toBeNull()
        ->and($row->sent_by_staff_id)->toBe($this->teacher->id)
        ->and($row->status)->toBe(ResultDeliveryStatus::ToSend);

    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.details.whatsapp-queue', [$this->school, 'batch' => $batch]))
        ->assertOk()->assertSee('Open WhatsApp')
        ->assertSee(str_replace('/', '\/', route('staff.tokens.details.whatsapp', [$this->school, $row])), false);

    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.details.whatsapp', [$this->school, $row]))->assertRedirect();
    expect($row->fresh()->status)->toBe(ResultDeliveryStatus::Sent);

    // The history: in the staff portal, naming the teacher; the School Admin sees it too.
    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.details.history', $this->school))
        ->assertOk()->assertSee('Ada Obi')->assertSee('Grace Bello (class teacher)')
        ->assertDontSee(route('result-pins.index'), false);
    $this->actingAs($this->admin)->get(route('result-pins.details.history'))->assertSee('Grace Bello (class teacher)');

    // And the broadcast page.
    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.details.broadcast', [$this->school, $this->exam]))
        ->assertOk()->assertSee('Send to 2 parents on WhatsApp')
        ->assertSee('Or announce it on your WhatsApp broadcast list')
        ->assertSee(route('staff.tokens.details.contacts', [$this->school, $this->exam]), false);

    // The class's parents as a contact file, for the broadcast list.
    $file = $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.details.contacts', [$this->school, $this->exam]))->assertOk()->getContent();
    expect(substr_count($file, 'BEGIN:VCARD'))->toBe(2)->and($file)->toContain('+2348031234567');
});

test('a class teacher downloads their class\'s tokens as an A4 PDF, or opens it to print', function () {
    allowClassTeachers($this);
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$this->school, $this->exam]));

    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.index', $this->school))
        ->assertSee('Download tokens (PDF, A4)');

    $download = $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.print', [$this->school, $this->exam, 'download' => 1]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename=exam-tokens-jss-1-'.str_replace('/', '-', $this->exam->session).'-first.pdf');

    // A4 portrait: 595 x 842 points.
    expect($download->getContent())->toContain('/MediaBox [0.000 0.000 595.280 841.890]');

    // Opened to print, rather than saved.
    expect($this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.print', [$this->school, $this->exam]))->headers->get('Content-Disposition'))->toStartWith('inline');
});

test('switched off again, the teacher is refused; their tokens keep working', function () {
    allowClassTeachers($this);
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$this->school, $this->exam]));

    $this->actingAs($this->admin)->post(route('result-pins.class-teachers.toggle'));
    expect($this->school->fresh()->class_teacher_tokens)->toBeFalse();

    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.index', $this->school))->assertSee('Not switched on yet')->assertDontSee('Generate missing tokens');
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$this->school, $this->exam]))->assertForbidden();
    expect(ResultCheckingPin::where('bound_student_id', $this->ada->id)->sole()->accessRefusalReason())->toBeNull();
});

test('it works for every school, each School Admin switching it on for their own school only, on any plan', function () {
    foreach ([PlanKey::Basic, PlanKey::Standard, PlanKey::Exclusive] as $key) {
        $school = School::factory()->create(['result_link_enabled' => true]);
        $plan = Plan::where('key', $key)->first() ?? Plan::factory()->create(['key' => $key]);
        Subscription::factory()->create(['school_id' => $school->id, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::Active]);
        $admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $school->id]);
        $teacher = Staff::factory()->create(['school_id' => $school->id, 'role' => StaffRole::Teacher]);
        TeacherAssignment::factory()->create(['school_id' => $school->id, 'staff_id' => $teacher->id, 'class_name' => 'Primary 1', 'type' => TeacherAssignmentType::ClassTeacher]);
        $exam = Examination::factory()->create(['school_id' => $school->id, 'class_name' => 'Primary 1', 'session' => $school->currentSession(), 'term' => 'first']);
        $pupil = Student::factory()->create(['school_id' => $school->id, 'class_name' => 'Primary 1', 'is_active' => true]);

        // Off at first, for every school.
        $this->actingAs($teacher, 'staff')->get(route('staff.tokens.index', $school))->assertOk()->assertSee('Not switched on yet');

        // This school's School Admin switches it on: only this school changes.
        $this->actingAs($admin)->post(route('result-pins.class-teachers.toggle'));
        expect($school->fresh()->class_teacher_tokens)->toBeTrue();

        $this->actingAs($teacher, 'staff')->post(route('staff.tokens.generate', [$school, $exam]))->assertRedirect();
        expect(ResultCheckingPin::where('bound_student_id', $pupil->id)->exists())->toBeTrue();

        // Another school's teacher is never let into this school's tokens.
        $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$school, $exam]))->assertNotFound();
    }

    // The first school was never switched on by anyone: still off.
    expect($this->school->fresh()->class_teacher_tokens)->toBeFalse();
});

test('a class teacher deletes one pupil\'s token, then generates a new one for them', function () {
    allowClassTeachers($this);
    $pin = app(ResultTokenIssuer::class)->issue($this->school, $this->ada, $this->exam, $this->admin)['token'];

    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.index', $this->school))->assertSee('Delete token');

    $this->actingAs($this->teacher, 'staff')->delete(route('staff.tokens.destroy', [$this->school, $pin]))
        ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, "Ada Obi's token was deleted"));
    expect(ResultCheckingPin::where('bound_student_id', $this->ada->id)->exists())->toBeFalse();

    $this->actingAs($this->teacher, 'staff')->get(route('staff.tokens.index', $this->school))->assertSee('No token yet');

    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.generate', [$this->school, $this->exam]), ['students' => [$this->ada->uuid]])
        ->assertSessionHas('issued_tokens', fn ($t) => count($t) === 1 && $t[0]['student'] === 'Ada Obi');
    expect(ResultCheckingPin::where('bound_student_id', $this->ada->id)->sole()->accessRefusalReason())->toBeNull();
});

test('a class teacher deletes the ticked pupils\' tokens, or regenerates them in one go', function () {
    allowClassTeachers($this);
    $issuer = app(ResultTokenIssuer::class);
    $adaOld = $issuer->issue($this->school, $this->ada, $this->exam, $this->admin)['plain'];
    $benOld = $issuer->issue($this->school, $this->ben, $this->exam, $this->admin)['plain'];

    // Regenerate Ada only: a new token, the old one gone; Ben untouched.
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.bulk', [$this->school, $this->exam]), ['action' => 'regenerate', 'students' => [$this->ada->uuid]])
        ->assertSessionHas('issued_tokens', fn ($t) => count($t) === 1 && $t[0]['token'] !== $adaOld);
    expect(ResultCheckingPin::where('bound_student_id', $this->ada->id)->count())->toBe(1)
        ->and(ResultCheckingPin::where('bound_student_id', $this->ada->id)->sole()->plainToken())->not->toBe($adaOld)
        ->and(ResultCheckingPin::where('bound_student_id', $this->ben->id)->sole()->plainToken())->toBe($benOld);

    // Delete both.
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.bulk', [$this->school, $this->exam]), ['action' => 'delete', 'students' => [$this->ada->uuid, $this->ben->uuid]])
        ->assertSessionHas('status', 'Deleted 2 tokens. Generate new ones when you are ready.');
    expect(ResultCheckingPin::where('examination_id', $this->exam->id)->count())->toBe(0);
});

test('a class teacher cannot delete another class\'s tokens', function () {
    allowClassTeachers($this);
    $theirs = app(ResultTokenIssuer::class)->issue($this->school, $this->cara, $this->otherExam, $this->admin)['token'];

    $this->actingAs($this->teacher, 'staff')->delete(route('staff.tokens.destroy', [$this->school, $theirs]))->assertNotFound();
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.bulk', [$this->school, $this->otherExam]), ['action' => 'delete', 'students' => [$this->cara->uuid]])->assertNotFound();

    // Cara ticked on the teacher's own class: not in it, nothing happens.
    $this->actingAs($this->teacher, 'staff')->post(route('staff.tokens.bulk', [$this->school, $this->exam]), ['action' => 'delete', 'students' => [$this->cara->uuid]])
        ->assertSessionHasErrors('students');

    expect($theirs->fresh())->not->toBeNull();
});

test('the labelled token slips work for every school: any plan, with or without a logo, long names and admission numbers', function () {
    Storage::fake('public');

    // A see-through PNG logo: the kind that once broke PDFs on the live server.
    $image = imagecreatetruecolor(120, 120);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledellipse($image, 60, 60, 90, 90, imagecolorallocatealpha($image, 200, 30, 30, 20));
    ob_start();
    imagepng($image);
    Storage::disk('public')->put('schools/crest.png', ob_get_clean());

    $schools = [
        [PlanKey::Basic, 'Debfun Schools', null, 'Debfun-2026/2027-PRY-253'],
        [PlanKey::Standard, 'Triple Glory International Nursery, Primary and Secondary Academy', 'schools/crest.png', 'TGA/2026/2027/SS3/SCIENCE/0001'],
        [PlanKey::Exclusive, 'Riverside College', 'schools/crest.png', 'RC-001'],
    ];

    $made = [];

    foreach ($schools as [$key, $name, $logo, $admission]) {
        $school = School::factory()->create(['name' => $name, 'logo_path' => $logo, 'result_link_enabled' => true]);
        $plan = Plan::where('key', $key)->first() ?? Plan::factory()->create(['key' => $key]);
        Subscription::factory()->create(['school_id' => $school->id, 'plan_id' => $plan->id, 'status' => SubscriptionStatus::Active]);
        $admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $school->id]);
        $teacher = Staff::factory()->create(['school_id' => $school->id, 'role' => StaffRole::Teacher]);
        TeacherAssignment::factory()->create(['school_id' => $school->id, 'staff_id' => $teacher->id, 'class_name' => 'Primary 2', 'type' => TeacherAssignmentType::ClassTeacher]);
        $exam = Examination::factory()->create(['school_id' => $school->id, 'class_name' => 'Primary 2', 'session' => $school->currentSession(), 'term' => 'first']);
        $pupil = Student::factory()->create(['school_id' => $school->id, 'class_name' => 'Primary 2', 'is_active' => true, 'first_name' => 'Pupil', 'last_name' => "of {$name}", 'admission_number' => $admission]);

        $this->actingAs($admin)->post(route('result-pins.class-teachers.toggle'));
        $this->actingAs($teacher, 'staff')->post(route('staff.tokens.generate', [$school, $exam]));

        $pdf = $this->actingAs($teacher, 'staff')->get(route('staff.tokens.print', [$school, $exam, 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->getContent();

        $made[] = [$school, $pupil, ResultCheckingPin::where('bound_student_id', $pupil->id)->sole()->plainToken(), $pdf];
    }

    foreach ($made as $i => [$school, $pupil, $token, $pdf]) {
        $text = implode("\n", array_map(fn ($page) => $page->getText(), (new Parser)->parseContent($pdf)->getPages()));
        $flat = preg_replace('/\s+/', '', $text);

        // Its own school, pupil, labels, token and result link.
        expect($flat)->toContain(preg_replace('/\s+/', '', strtoupper($school->name)))
            ->toContain(preg_replace('/\s+/', '', $pupil->admission_number))
            ->toContain($token)
            ->toContain(preg_replace('/\s+/', '', $school->resultLinkUrl()))
            ->and(strtoupper($text))->toContain('ADMISSION NO.')->toContain('EXAM TOKEN')->toContain('CLASS');

        // Never another school's pupils or tokens.
        foreach ($made as $j => [$other, $otherPupil, $otherToken]) {
            if ($i !== $j) {
                expect($flat)->not->toContain($otherToken)
                    ->not->toContain(preg_replace('/\s+/', '', $otherPupil->admission_number));
            }
        }
    }
});
