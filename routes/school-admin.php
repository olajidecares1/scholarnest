<?php

use App\Http\Controllers\SchoolAdmin\AcademicController;
use App\Http\Controllers\SchoolAdmin\AssignmentController;
use App\Http\Controllers\SchoolAdmin\AttendanceController;
use App\Http\Controllers\SchoolAdmin\CbtPracticeController;
use App\Http\Controllers\SchoolAdmin\CbtTestController as CbtTestOversightController;
use App\Http\Controllers\SchoolAdmin\CheckInController as SchoolCheckInController;
use App\Http\Controllers\SchoolAdmin\ClassSubjectController;
use App\Http\Controllers\SchoolAdmin\CoCurricularController;
use App\Http\Controllers\SchoolAdmin\CommunicationController as SchoolCommunicationController;
use App\Http\Controllers\SchoolAdmin\CustomDomainController;
use App\Http\Controllers\SchoolAdmin\DashboardController as SchoolAdminDashboardController;
use App\Http\Controllers\SchoolAdmin\DiaryController;
use App\Http\Controllers\SchoolAdmin\EventController;
use App\Http\Controllers\SchoolAdmin\ExaminationController;
use App\Http\Controllers\SchoolAdmin\FacilityController;
use App\Http\Controllers\SchoolAdmin\FinanceController;
use App\Http\Controllers\SchoolAdmin\GuardianController;
use App\Http\Controllers\SchoolAdmin\HostelController;
use App\Http\Controllers\SchoolAdmin\IdCardController;
use App\Http\Controllers\SchoolAdmin\IdCardTemplateController;
use App\Http\Controllers\SchoolAdmin\IdentifierRegenerationController;
use App\Http\Controllers\SchoolAdmin\InboxController;
use App\Http\Controllers\SchoolAdmin\IssuedIdCardController;
use App\Http\Controllers\SchoolAdmin\JobApplicationController;
use App\Http\Controllers\SchoolAdmin\JobPostingController;
use App\Http\Controllers\SchoolAdmin\LibraryController;
use App\Http\Controllers\SchoolAdmin\MisconductReportController;
use App\Http\Controllers\SchoolAdmin\NewsController;
use App\Http\Controllers\SchoolAdmin\NoticeController;
use App\Http\Controllers\SchoolAdmin\PrincipalRemarkController;
use App\Http\Controllers\SchoolAdmin\ProfileChangeRequestController;
use App\Http\Controllers\SchoolAdmin\ResultArchiveController;
use App\Http\Controllers\SchoolAdmin\ResultBroadcastController;
use App\Http\Controllers\SchoolAdmin\ResultCheckingPinController;
use App\Http\Controllers\SchoolAdmin\ResultController;
use App\Http\Controllers\SchoolAdmin\ResultDetailsController;
use App\Http\Controllers\SchoolAdmin\ResultRepositoryController;
use App\Http\Controllers\SchoolAdmin\ResultTokenBulkController;
use App\Http\Controllers\SchoolAdmin\SchoolReportController;
use App\Http\Controllers\SchoolAdmin\SearchController as SchoolSearchController;
use App\Http\Controllers\SchoolAdmin\SettingsController as SchoolSettingsController;
use App\Http\Controllers\SchoolAdmin\SignatureController as SchoolAdminSignatureController;
use App\Http\Controllers\SchoolAdmin\StaffController;
use App\Http\Controllers\SchoolAdmin\StaffImportController;
use App\Http\Controllers\SchoolAdmin\StudentController;
use App\Http\Controllers\SchoolAdmin\StudentExistingMatchController;
use App\Http\Controllers\SchoolAdmin\StudentImportController;
use App\Http\Controllers\SchoolAdmin\SubscriptionTopUpController;
use App\Http\Controllers\SchoolAdmin\TeacherAssignmentController;
use App\Http\Controllers\SchoolAdmin\TemplatePreviewController;
use App\Http\Controllers\SchoolAdmin\TermAttendanceController as SchoolTermAttendanceController;
use App\Http\Controllers\SchoolAdmin\TestimonialController;
use App\Http\Controllers\SchoolAdmin\TimetableController;
use App\Http\Controllers\SchoolAdmin\TransportController;
use App\Http\Controllers\SchoolAdmin\WebsiteController;
use App\Http\Controllers\SchoolAdmin\WhatsAppBusinessController;
use App\Support\SecureRoute as R;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| School Admin
|--------------------------------------------------------------------------
|
| Grouped from routes/authenticated.php behind ['auth', 'auth.session',
| 'school_admin', 'school_activated'] and the 'school-admin.' name prefix.
| Nothing in here restates that, the group is where it belongs.
|
*/

Route::get(R::uri('communications.index'), [SchoolCommunicationController::class, 'index'])->name('communications.index');

Route::name('subscription-top-up.')->group(function () {
    Route::get(R::uri('subscription-top-up.create'), [SubscriptionTopUpController::class, 'create'])->name('create');
    Route::post(R::uri('subscription-top-up.create'), [SubscriptionTopUpController::class, 'store'])->name('store');
});

Route::name('students.')->group(function () {
    Route::get(R::uri('students.index'), [StudentController::class, 'index'])->name('index');
    Route::post(R::uri('students.index'), [StudentController::class, 'store'])->name('store');

    // Bulk upload: optional, alongside Add Student. Upload a class list,
    // review what was read, then confirm. See StudentImportController.
    Route::get(R::uri('students.import'), [StudentImportController::class, 'create'])->name('import.create');
    Route::post(R::uri('students.import'), [StudentImportController::class, 'preview'])->name('import.preview');
    Route::get(R::uri('students.import.template'), [StudentImportController::class, 'template'])->name('import.template');
    Route::get(R::uri('students.import.review').'/{token}', [StudentImportController::class, 'review'])->where('token', '[A-Za-z0-9]{40}')->name('import.review');
    Route::post(R::uri('students.import.review').'/{token}', [StudentImportController::class, 'store'])->where('token', '[A-Za-z0-9]{40}')->name('import.store');
    Route::delete(R::uri('students.import.review').'/{token}', [StudentImportController::class, 'cancel'])->where('token', '[A-Za-z0-9]{40}')->name('import.cancel');

    // "This child may already be registered": the Add Student form's
    // confirmation step. See StudentExistingMatchController.
    Route::get(R::uri('students.existing').'/{token}', [StudentExistingMatchController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('existing.show');
    Route::post(R::uri('students.existing').'/{token}', [StudentExistingMatchController::class, 'confirm'])->where('token', '[A-Za-z0-9]{40}')->name('existing.confirm');
    Route::delete(R::uri('students.existing').'/{token}', [StudentExistingMatchController::class, 'cancel'])->where('token', '[A-Za-z0-9]{40}')->name('existing.cancel');

    Route::get(R::uri('students.show').'/{student}', [StudentController::class, 'show'])->name('show');
    Route::put(R::uri('students.update').'/{student}', [StudentController::class, 'update'])->name('update');
    Route::delete(R::uri('students.destroy').'/{student}', [StudentController::class, 'destroy'])->name('destroy');
    Route::delete(R::uri('students.bulk-destroy'), [StudentController::class, 'bulkDestroy'])->name('bulk-destroy');
    Route::put(R::uri('students.bulk-move'), [StudentController::class, 'bulkMove'])->name('bulk-move');
    Route::post(R::uri('students.toggle-active').'/{student}', [StudentController::class, 'toggleActive'])->name('toggle-active');
    Route::put(R::uri('students.update-password').'/{student}', [StudentController::class, 'updatePassword'])->name('update-password');

    // Login details: the username the student signs in with, and the
    // password. Both set by the School Admin, who is the authority on
    // each.
    Route::put(R::uri('students.credentials').'/{student}/credentials', [StudentController::class, 'updateCredentials'])->name('credentials');
    Route::post(R::uri('students.guardians.store').'/{student}/guardians', [StudentController::class, 'storeGuardian'])->name('guardians.store');

    // Linking a parent who already has an account, found by searching rather
    // than by retyping their email and hoping it matches. The candidates
    // endpoint is school-scoped; see the controller.
    Route::get(R::uri('students.guardian-candidates').'/{student}/guardian-candidates', [StudentController::class, 'guardianCandidates'])->name('guardian-candidates');
    Route::post(R::uri('students.guardians.link').'/{student}/guardians/link', [StudentController::class, 'linkGuardian'])->name('guardians.link');
    Route::put(R::uri('students.guardians.update-password').'/guardians/{guardian}', [StudentController::class, 'updateGuardianPassword'])->name('guardians.update-password');
    Route::delete(R::uri('students.guardians.destroy').'/{student}/guardians/{guardian}', [StudentController::class, 'destroyGuardian'])->name('guardians.destroy');
});

Route::middleware('plan_feature:guardians')->name('guardians.')->group(function () {
    Route::get(R::uri('guardians.index'), [GuardianController::class, 'index'])->name('index');
    Route::post(R::uri('guardians.index'), [GuardianController::class, 'store'])->name('store');
    Route::get(R::uri('guardians.show').'/{guardian}', [GuardianController::class, 'show'])->name('show');
    Route::put(R::uri('guardians.update').'/{guardian}', [GuardianController::class, 'update'])->name('update');
    Route::delete(R::uri('guardians.destroy').'/{guardian}', [GuardianController::class, 'destroy'])->name('destroy');
    Route::post(R::uri('guardians.toggle-active').'/{guardian}', [GuardianController::class, 'toggleActive'])->name('toggle-active');
    Route::put(R::uri('guardians.update-password').'/{guardian}/password', [GuardianController::class, 'updatePassword'])->name('update-password');
    Route::put(R::uri('guardians.credentials').'/{guardian}/credentials', [GuardianController::class, 'updateCredentials'])->name('credentials');
    // Class, then search, then select, the picker on the guardian's page.
    Route::get(R::uri('guardians.link-candidates').'/{guardian}/link-candidates', [GuardianController::class, 'linkCandidates'])->name('link-candidates');
    Route::post(R::uri('guardians.children.store').'/{guardian}/children', [GuardianController::class, 'linkStudent'])->name('children.store');
    Route::delete(R::uri('guardians.children.destroy').'/{guardian}/children/{student}', [GuardianController::class, 'unlinkStudent'])->name('children.destroy');
});

Route::middleware('plan_feature:timetable')->name('timetable.')->group(function () {
    Route::get(R::uri('timetable.index'), [TimetableController::class, 'index'])->name('index');
    Route::post(R::uri('timetable.index'), [TimetableController::class, 'store'])->name('store');
    Route::put(R::uri('timetable.update').'/{timetableEntry}', [TimetableController::class, 'update'])->name('update');
    Route::delete(R::uri('timetable.destroy').'/{timetableEntry}', [TimetableController::class, 'destroy'])->name('destroy');
});

Route::name('notices.')->group(function () {
    Route::get(R::uri('notices.index'), [NoticeController::class, 'index'])->name('index');
    Route::post(R::uri('notices.index'), [NoticeController::class, 'store'])->name('store');
});

Route::middleware('plan_feature:co-curricular')->name('co-curricular.')->group(function () {
    Route::get(R::uri('co-curricular.index'), [CoCurricularController::class, 'index'])->name('index');
    Route::post(R::uri('co-curricular.index'), [CoCurricularController::class, 'store'])->name('store');
    Route::put(R::uri('co-curricular.update').'/{activity}', [CoCurricularController::class, 'update'])->name('update');
    Route::delete(R::uri('co-curricular.destroy').'/{activity}', [CoCurricularController::class, 'destroy'])->name('destroy');
});

Route::name('staff.')->group(function () {
    Route::get(R::uri('staff.index'), [StaffController::class, 'index'])->name('index');
    Route::post(R::uri('staff.index'), [StaffController::class, 'store'])->name('store');

    // Bulk registration: upload a staff list, review and correct it, then
    // confirm. Accounts, roles, class teachers, passwords and WhatsApp
    // messages follow automatically. See StaffImportController.
    Route::get(R::uri('staff.import'), [StaffImportController::class, 'create'])->name('import.create');
    Route::post(R::uri('staff.import'), [StaffImportController::class, 'preview'])->name('import.preview');
    Route::get(R::uri('staff.import.template'), [StaffImportController::class, 'template'])->name('import.template');
    Route::get(R::uri('staff.import.review').'/{token}', [StaffImportController::class, 'review'])->where('token', '[A-Za-z0-9]{40}')->name('import.review');
    Route::post(R::uri('staff.import.review').'/{token}', [StaffImportController::class, 'store'])->where('token', '[A-Za-z0-9]{40}')->name('import.store');
    Route::delete(R::uri('staff.import.review').'/{token}', [StaffImportController::class, 'cancel'])->where('token', '[A-Za-z0-9]{40}')->name('import.cancel');
    Route::put(R::uri('staff.import.review').'/{token}/rows/{line}', [StaffImportController::class, 'updateRow'])->where(['token' => '[A-Za-z0-9]{40}', 'line' => '[0-9]+'])->name('import.rows.update');
    Route::delete(R::uri('staff.import.review').'/{token}/rows/{line}', [StaffImportController::class, 'removeRow'])->where(['token' => '[A-Za-z0-9]{40}', 'line' => '[0-9]+'])->name('import.rows.destroy');
    Route::get(R::uri('staff.import.summary').'/{token}', [StaffImportController::class, 'summary'])->where('token', '[A-Za-z0-9]{40}')->name('import.summary');
    Route::get(R::uri('staff.show').'/{member}', [StaffController::class, 'show'])->name('show');
    Route::put(R::uri('staff.update').'/{member}', [StaffController::class, 'update'])->name('update');
    Route::delete(R::uri('staff.destroy').'/{member}', [StaffController::class, 'destroy'])->name('destroy');
    Route::post(R::uri('staff.toggle-active').'/{member}', [StaffController::class, 'toggleActive'])->name('toggle-active');
    Route::put(R::uri('staff.update-password').'/{member}', [StaffController::class, 'updatePassword'])->name('update-password');
    Route::put(R::uri('staff.credentials').'/{member}/credentials', [StaffController::class, 'updateCredentials'])->name('credentials');
});

Route::name('profile-change-requests.')->group(function () {
    Route::get(R::uri('profile-change-requests.index'), [ProfileChangeRequestController::class, 'index'])->name('index');
    Route::post(R::uri('profile-change-requests.approve').'/{changeRequest}', [ProfileChangeRequestController::class, 'approve'])->name('approve');
    Route::post(R::uri('profile-change-requests.reject').'/{changeRequest}', [ProfileChangeRequestController::class, 'reject'])->name('reject');
});

Route::name('teacher-assignments.')->group(function () {
    Route::get(R::uri('teacher-assignments.index'), [TeacherAssignmentController::class, 'index'])->name('index');
    Route::post(R::uri('teacher-assignments.store'), [TeacherAssignmentController::class, 'store'])->name('store');
    Route::delete(R::uri('teacher-assignments.destroy').'/{assignment}', [TeacherAssignmentController::class, 'destroy'])->name('destroy');
});

Route::name('class-subjects.')->group(function () {
    Route::get(R::uri('class-subjects.index'), [ClassSubjectController::class, 'index'])->name('index');
    Route::post(R::uri('class-subjects.store'), [ClassSubjectController::class, 'store'])->name('store');
    // CBT subjects for JSS 1 to SS 3, on or off for the whole school.
    Route::put(R::uri('class-subjects.cbt'), [ClassSubjectController::class, 'cbt'])->name('cbt');
});

Route::name('academics.')->group(function () {
    Route::get(R::uri('academics.index'), [AcademicController::class, 'index'])->name('index');

    Route::name('levels.')->group(function () {
        Route::post(R::uri('academics.levels.store'), [AcademicController::class, 'storeLevel'])->name('store');
        Route::put(R::uri('academics.levels.update').'/{level}', [AcademicController::class, 'updateLevel'])->name('update');
        Route::delete(R::uri('academics.levels.destroy').'/{level}', [AcademicController::class, 'destroyLevel'])->name('destroy');
    });

    Route::name('classes.')->group(function () {
        Route::post(R::uri('academics.classes.store').'/{level}', [AcademicController::class, 'storeClass'])->name('store');
        Route::put(R::uri('academics.classes.update').'/{class}', [AcademicController::class, 'updateClass'])->name('update');
        Route::delete(R::uri('academics.classes.destroy').'/{class}', [AcademicController::class, 'destroyClass'])->name('destroy');
        // Arms: split a class into JSS 1A, 1B, 1C, 1D, and add another arm.
        Route::post(R::uri('academics.classes.arms').'/{class}', [AcademicController::class, 'storeArms'])->name('arms');
        Route::post(R::uri('academics.classes.add-arm').'/{class}', [AcademicController::class, 'storeArm'])->name('add-arm');
        Route::put(R::uri('academics.classes.arm-names'), [AcademicController::class, 'updateArmNames'])->name('arm-names');
    });

    Route::name('terms.')->group(function () {
        Route::post(R::uri('academics.terms.store'), [AcademicController::class, 'storeTerm'])->name('store');
        Route::delete(R::uri('academics.terms.destroy').'/{term}', [AcademicController::class, 'destroyTerm'])->name('destroy');
    });

    // Cumulative session results, on every plan: deliberately outside any
    // plan_feature middleware.
    Route::put(R::uri('academics.cumulative-results.update'), [AcademicController::class, 'updateCumulativeResults'])->name('cumulative-results.update');

    Route::name('grade-bands.')->group(function () {
        Route::post(R::uri('academics.grade-bands.store'), [AcademicController::class, 'storeGradeBand'])->name('store');
        Route::put(R::uri('academics.grade-bands.update').'/{gradeBand}', [AcademicController::class, 'updateGradeBand'])->name('update');
        Route::delete(R::uri('academics.grade-bands.destroy').'/{gradeBand}', [AcademicController::class, 'destroyGradeBand'])->name('destroy');
    });
});

Route::middleware('plan_feature:cbt')->group(function () {
    Route::name('cbt-practice.')->group(function () {
        Route::get(R::uri('cbt-practice.index'), [CbtPracticeController::class, 'index'])->name('index');
        Route::get(R::uri('cbt-practice.show').'/{examBody}', [CbtPracticeController::class, 'show'])->name('show');
        Route::post(R::uri('cbt-practice.grants.store').'/{examBody}/grants', [CbtPracticeController::class, 'storeGrant'])->name('grants.store');
        Route::delete(R::uri('cbt-practice.grants.destroy').'/grants/{grant}', [CbtPracticeController::class, 'destroyGrant'])->name('grants.destroy');
    });

    Route::name('cbt-tests.')->group(function () {
        Route::get(R::uri('cbt-tests.index'), [CbtTestOversightController::class, 'index'])->name('index');
        Route::get(R::uri('cbt-tests.show').'/{test}', [CbtTestOversightController::class, 'show'])->name('show');
        Route::put(R::uri('cbt-tests.update').'/{test}', [CbtTestOversightController::class, 'update'])->name('update');
        Route::post(R::uri('cbt-tests.status').'/{test}/status', [CbtTestOversightController::class, 'updateStatus'])->name('status');
    });
});

Route::name('attendance.')->group(function () {
    Route::get(R::uri('attendance.index'), [AttendanceController::class, 'index'])->name('index');
    Route::post(R::uri('attendance.index'), [AttendanceController::class, 'store'])->name('store');
    Route::get(R::uri('attendance.history'), [AttendanceController::class, 'history'])->name('history');

    // QR check-in: the setting, the poster, and the staff register the poster
    // fills in. Under attendance because that is what it is, a second way of
    // taking the same register, not a separate module.
    Route::name('check-in.')->group(function () {
        Route::get(R::uri('attendance.check-in'), [SchoolCheckInController::class, 'edit'])->name('edit');
        Route::put(R::uri('attendance.check-in'), [SchoolCheckInController::class, 'update'])->name('update');
        Route::post(R::uri('attendance.check-in.rotate'), [SchoolCheckInController::class, 'rotate'])->name('rotate');
        Route::get(R::uri('attendance.check-in.poster'), [SchoolCheckInController::class, 'poster'])->name('poster');
    });

    Route::get(R::uri('attendance.staff'), [SchoolCheckInController::class, 'staff'])->name('staff');

    // Manual term attendance: day counts per pupil per term, a third way of
    // recording the same thing beside the daily register and QR check-in.
    // Optional per school and on every plan, so deliberately outside any
    // plan_feature middleware.
    Route::name('term.')->group(function () {
        Route::get(R::uri('attendance.term'), [SchoolTermAttendanceController::class, 'index'])->name('index');
        Route::post(R::uri('attendance.term'), [SchoolTermAttendanceController::class, 'store'])->name('store');
        Route::get(R::uri('attendance.term.export'), [SchoolTermAttendanceController::class, 'export'])->name('export');
        Route::put(R::uri('attendance.term.settings'), [SchoolTermAttendanceController::class, 'updateSettings'])->name('settings');
    });
});
Route::name('examinations.')->group(function () {
    Route::get(R::uri('examinations.index'), [ExaminationController::class, 'index'])->name('index');
    Route::post(R::uri('examinations.index'), [ExaminationController::class, 'store'])->name('store');
    Route::get(R::uri('examinations.show').'/{examination}', [ExaminationController::class, 'show'])->name('show');
    Route::put(R::uri('examinations.update').'/{examination}', [ExaminationController::class, 'update'])->name('update');
    Route::delete(R::uri('examinations.destroy').'/{examination}', [ExaminationController::class, 'destroy'])->name('destroy');

    Route::name('subjects.')->group(function () {
        Route::post(R::uri('examinations.subjects.store').'/{examination}', [ExaminationController::class, 'storeSubject'])->name('store');
        Route::delete(R::uri('examinations.subjects.destroy').'/{subject}', [ExaminationController::class, 'destroySubject'])->name('destroy');
    });

    Route::get(R::uri('examinations.score-entry'), [ExaminationController::class, 'scoreEntry'])->name('score-entry');
    Route::post(R::uri('examinations.score-entry'), [ExaminationController::class, 'storeExaminationForEntry'])->name('score-entry.create');
    Route::get(R::uri('examinations.scores').'/{subject}', [ExaminationController::class, 'scores'])->name('scores');
    Route::post(R::uri('examinations.scores.store').'/{subject}', [ExaminationController::class, 'storeScores'])->name('scores.store');

    Route::name('report-cards.')->group(function () {
        Route::get(R::uri('examinations.report-cards').'/{examination}', [ExaminationController::class, 'reportCards'])->name('index');
        Route::get(R::uri('examinations.report-cards.show').'/{examination}/{student}', [ExaminationController::class, 'reportCard'])->name('show');
    });
});
Route::name('results.')->group(function () {
    Route::get(R::uri('results.index'), [ResultController::class, 'index'])->name('index');

    // The report card template as it will be generated, the real template,
    // rendered from specimen data. See SchoolAdminTemplatePreviewController.
    Route::get(R::uri('results.index').'/template', [TemplatePreviewController::class, 'reportCard'])->name('template-preview');
    // The school's own report card colour, set beside that preview.
    Route::put(R::uri('results.index').'/template/colour', [TemplatePreviewController::class, 'saveReportCardColor'])->name('report-card-color');
    // Cumulative session results for a class. Every plan; the page itself
    // says when the school has the setting off.
    Route::get(R::uri('results.session'), [ResultController::class, 'session'])->name('session');

    // Every saved result, by session, term and class; and one student's
    // whole record, found by admission number. Read only.
    Route::get(R::uri('results.archive'), [ResultArchiveController::class, 'index'])->name('archive');
    Route::get(R::uri('results.student'), [ResultArchiveController::class, 'student'])->name('student');
    Route::get(R::uri('results.show').'/{examination}/{student}', [ResultController::class, 'show'])->name('show');
    Route::put(R::uri('results.remarks').'/{examination}/{student}', [ResultController::class, 'updateRemarks'])->name('remarks');
    // Behaviour and skills ratings, and the admin's own list of Class
    // Teacher's comments to pick from: as on a class teacher's Report Cards.
    Route::put(R::uri('results.ratings').'/{examination}/{student}', [ResultController::class, 'updateRatings'])->middleware('throttle:240,1')->name('ratings');
    // Positions in class on a class's report cards: off by default.
    Route::put(R::uri('results.positions').'/{examination}', [ResultController::class, 'updatePositions'])->name('positions');
    Route::post(R::uri('results.saved-remarks'), [ResultController::class, 'keepRemark'])->name('saved-remarks.store');
    Route::delete(R::uri('results.saved-remarks').'/{teacherRemark}', [ResultController::class, 'forgetRemark'])->name('saved-remarks.destroy');

    // The Principal's library of reusable remarks. School Admin is the
    // Principal, so these are theirs; every route is scoped to their own
    // school inside the controller, never by anything in the request.
    Route::name('remark-library.')->group(function () {
        Route::get(R::uri('remark-library.index'), [PrincipalRemarkController::class, 'index'])->name('index');
        Route::get(R::uri('remark-library.list'), [PrincipalRemarkController::class, 'list'])->name('list');
        Route::post(R::uri('remark-library.store'), [PrincipalRemarkController::class, 'store'])->name('store');
        Route::put(R::uri('remark-library.store').'/{principalRemark}', [PrincipalRemarkController::class, 'update'])->name('update');
        Route::delete(R::uri('remark-library.store').'/{principalRemark}', [PrincipalRemarkController::class, 'destroy'])->name('destroy');
    });
    Route::post(R::uri('results.send').'/{examination}/{student}', [ResultController::class, 'send'])->name('send');
    Route::get(R::uri('results.print').'/{examination}/{student}', [ResultController::class, 'print'])->name('print');
    Route::get(R::uri('results.pdf').'/{examination}/{student}', [ResultController::class, 'pdf'])->name('pdf');

    // A whole class's report cards, or the ticked pupils', as one PDF.
    Route::get(R::uri('results.class-pdf').'/{examination}', [ResultController::class, 'classPdf'])->name('class-pdf');

    // Push to Repository. The same action a Class Teacher has on their own
    // class, from the page where the School Admin is already looking at the
    // finished card.
    Route::post(R::uri('results.push').'/{examination}/{student}', [ResultController::class, 'push'])->name('push');
    Route::post(R::uri('results.push-class').'/{examination}', [ResultController::class, 'pushClass'])->name('push-class');
});

/*
 * The Result Repository.
 *
 * Inside the School Admin group and nowhere else, which is the whole access
 * rule: teachers push into the repository from their own results page and have
 * no route to this one, and pupils and parents reach published cards only
 * through the result-checking link.
 */
Route::name('result-repository.')->group(function () {
    Route::get(R::uri('result-repository.index'), [ResultRepositoryController::class, 'index'])->name('index');
    Route::get(R::uri('result-repository.show').'/{result}', [ResultRepositoryController::class, 'show'])->name('show');
});
// Result tokens. Available on every plan, see
// EnsureSchoolHasResultPinAccess, because a token is how a result
// reaches a parent safely, not a feature a school upgrades to.
Route::middleware('result_pin_access')->name('result-pins.')->group(function () {
    Route::get(R::uri('result-pins.index'), [ResultCheckingPinController::class, 'index'])->name('index');

    // Issuing binds the token to its student and examination, so there
    // is no separate "assign" step any more: an unbound token never
    // exists in the first place.
    Route::post(R::uri('result-pins.store'), [ResultCheckingPinController::class, 'store'])->name('store');
    Route::post(R::uri('result-pins.store-bulk'), [ResultCheckingPinController::class, 'storeBulk'])->name('store-bulk');

    // Result details (result link, token, admission number) to parents and
    // guardians by email, WhatsApp or both: a confirmation for more than one
    // student, the send itself, the sending history and retrying failures.
    Route::post(R::uri('result-pins.details.preview'), [ResultDetailsController::class, 'preview'])->name('details.preview');
    Route::post(R::uri('result-pins.details.send'), [ResultDetailsController::class, 'send'])->middleware('throttle:30,1')->name('details.send');
    Route::get(R::uri('result-pins.details.history'), [ResultDetailsController::class, 'history'])->name('details.history');
    Route::post(R::uri('result-pins.details.retry'), [ResultDetailsController::class, 'retry'])->middleware('throttle:30,1')->name('details.retry');
    // WhatsApp broadcast: the summary before the one action (details.send),
    // each parent sent their own child's details.
    Route::get(R::uri('result-pins.details.broadcast').'/{examination}', [ResultBroadcastController::class, 'show'])->name('details.broadcast');
    Route::get(R::uri('result-pins.details.contacts').'/{examination}', [ResultBroadcastController::class, 'contacts'])->middleware('throttle:30,1')->name('details.contacts');
    Route::get(R::uri('result-pins.details.whatsapp-queue'), [ResultDetailsController::class, 'whatsAppQueue'])->name('details.whatsapp-queue');
    Route::post(R::uri('result-pins.details.whatsapp').'/{delivery}', [ResultDetailsController::class, 'sendOnWhatsApp'])->middleware('throttle:120,1')->name('details.whatsapp');

    // Bulk exam tokens for hand-picked students across several classes:
    // choose, review, generate as one batch, then print it on A4. Printing
    // is a POST because it puts tokens on paper, which is audited.
    Route::get(R::uri('result-pins.bulk.create'), [ResultTokenBulkController::class, 'create'])->name('bulk.create');
    Route::post(R::uri('result-pins.bulk.review'), [ResultTokenBulkController::class, 'review'])->name('bulk.review');
    Route::post(R::uri('result-pins.bulk.store'), [ResultTokenBulkController::class, 'store'])->name('bulk.store');
    Route::get(R::uri('result-pins.batches.show').'/{batch}', [ResultTokenBulkController::class, 'show'])->name('batches.show');
    Route::post(R::uri('result-pins.print'), [ResultTokenBulkController::class, 'print'])
        ->middleware('throttle:30,1')
        ->name('print');

    Route::post(R::uri('result-pins.reissue').'/{pin}', [ResultCheckingPinController::class, 'reissue'])->name('reissue');
    Route::post(R::uri('result-pins.reveal').'/{pin}', [ResultCheckingPinController::class, 'reveal'])->name('reveal');
    Route::post(R::uri('result-pins.revoke').'/{pin}', [ResultCheckingPinController::class, 'revoke'])->name('revoke');
    Route::post(R::uri('result-pins.suspend').'/{pin}', [ResultCheckingPinController::class, 'toggleSuspension'])->name('suspend');

    // Deleting issued tokens: one at a time from its row, the ticked ones
    // together, or every token in a category (class, result, session, term,
    // status, student). Each is audited before anything is removed.
    Route::delete(R::uri('result-pins.destroy').'/{pin}', [ResultCheckingPinController::class, 'destroy'])->name('destroy');
    Route::delete(R::uri('result-pins.bulk-destroy'), [ResultCheckingPinController::class, 'bulkDestroy'])
        ->middleware('throttle:30,1')
        ->name('bulk-destroy');
    Route::delete(R::uri('result-pins.destroy-matching'), [ResultCheckingPinController::class, 'destroyMatching'])
        ->middleware('throttle:30,1')
        ->name('destroy-matching');

    // The school's own result-checking address, which the School Admin
    // hands to parents. Regenerating retires the old one for good.
    Route::post(R::uri('result-pins.link-regenerate'), [ResultCheckingPinController::class, 'regenerateLink'])->name('link.regenerate');
    Route::post(R::uri('result-pins.link-toggle'), [ResultCheckingPinController::class, 'toggleLink'])->name('link.toggle');
    // Class teachers managing their own class's tokens: off until switched on here.
    Route::post(R::uri('result-pins.class-teachers'), [ResultCheckingPinController::class, 'toggleClassTeachers'])->name('class-teachers.toggle');

    // Releasing a withheld result is the school's decision, taken per
    // student and per term, and recorded as a decision rather than
    // applied as a setting.
    Route::post(R::uri('result-pins.fee-release').'/{student}', [ResultCheckingPinController::class, 'toggleFeeRelease'])->name('fee-release');
});
// The route prefix is "diary", which is the PlanFeature's own value,
// so the sidebar, the module card and this gate all reach the same
// answer without anyone keeping a second list.
Route::middleware('plan_feature:diary')->name('diary.')->group(function () {
    Route::get(R::uri('diary.index'), [DiaryController::class, 'index'])->name('index');
    Route::post(R::uri('diary.seen').'/{entry}', [DiaryController::class, 'markSeen'])->name('seen');
});

Route::middleware('plan_feature:assignments')->name('assignments.')->group(function () {
    Route::get(R::uri('assignments.index'), [AssignmentController::class, 'index'])->name('index');
    Route::post(R::uri('assignments.index'), [AssignmentController::class, 'store'])->name('store');
    Route::get(R::uri('assignments.show').'/{assignment}', [AssignmentController::class, 'show'])->name('show');
    Route::put(R::uri('assignments.update').'/{assignment}', [AssignmentController::class, 'update'])->name('update');
    Route::delete(R::uri('assignments.destroy').'/{assignment}', [AssignmentController::class, 'destroy'])->name('destroy');
    Route::post(R::uri('assignments.submissions.store').'/{assignment}', [AssignmentController::class, 'storeSubmissions'])->name('submissions.store');
});
Route::middleware('plan_feature:events')->name('events.')->group(function () {
    Route::get(R::uri('events.index'), [EventController::class, 'index'])->name('index');
    Route::post(R::uri('events.index'), [EventController::class, 'store'])->name('store');
    Route::put(R::uri('events.update').'/{event}', [EventController::class, 'update'])->name('update');
    Route::delete(R::uri('events.destroy').'/{event}', [EventController::class, 'destroy'])->name('destroy');
});
Route::middleware('plan_feature:library')->name('library.')->group(function () {
    Route::get(R::uri('library.index'), [LibraryController::class, 'index'])->name('index');
    Route::post(R::uri('library.index'), [LibraryController::class, 'store'])->name('store');
    Route::put(R::uri('library.update').'/{book}', [LibraryController::class, 'update'])->name('update');
    Route::delete(R::uri('library.destroy').'/{book}', [LibraryController::class, 'destroy'])->name('destroy');

    Route::name('loans.')->group(function () {
        Route::get(R::uri('library.loans.index'), [LibraryController::class, 'loans'])->name('index');
        Route::post(R::uri('library.loans.store'), [LibraryController::class, 'storeLoan'])->name('store');
        Route::post(R::uri('library.loans.return').'/{loan}', [LibraryController::class, 'returnLoan'])->name('return');
    });
});

Route::middleware('plan_feature:transport')->name('transport.')->group(function () {
    Route::get(R::uri('transport.index'), [TransportController::class, 'index'])->name('index');
    Route::post(R::uri('transport.index'), [TransportController::class, 'store'])->name('store');
    Route::put(R::uri('transport.update').'/{vehicle}', [TransportController::class, 'update'])->name('update');
    Route::delete(R::uri('transport.destroy').'/{vehicle}', [TransportController::class, 'destroy'])->name('destroy');

    Route::name('routes.')->group(function () {
        Route::get(R::uri('transport.routes.index'), [TransportController::class, 'routes'])->name('index');
        Route::post(R::uri('transport.routes.store'), [TransportController::class, 'storeRoute'])->name('store');
        Route::put(R::uri('transport.routes.update').'/{route}', [TransportController::class, 'updateRoute'])->name('update');
        Route::delete(R::uri('transport.routes.destroy').'/{route}', [TransportController::class, 'destroyRoute'])->name('destroy');
        Route::get(R::uri('transport.routes.students').'/{route}', [TransportController::class, 'students'])->name('students');
        Route::post(R::uri('transport.routes.students.store').'/{route}', [TransportController::class, 'storeAssignment'])->name('students.store');
        Route::delete(R::uri('transport.assignments.destroy').'/{assignment}', [TransportController::class, 'destroyAssignment'])->name('assignments.destroy');
    });
});

Route::middleware('plan_feature:hostels')->name('hostels.')->group(function () {
    Route::get(R::uri('hostels.index'), [HostelController::class, 'index'])->name('index');
    Route::post(R::uri('hostels.index'), [HostelController::class, 'store'])->name('store');
    Route::put(R::uri('hostels.update').'/{hostel}', [HostelController::class, 'update'])->name('update');
    Route::delete(R::uri('hostels.destroy').'/{hostel}', [HostelController::class, 'destroy'])->name('destroy');

    Route::get(R::uri('hostels.rooms').'/{hostel}', [HostelController::class, 'rooms'])->name('rooms');
    Route::post(R::uri('hostels.rooms.store').'/{hostel}', [HostelController::class, 'storeRoom'])->name('rooms.store');
    Route::put(R::uri('hostels.rooms.update').'/{room}', [HostelController::class, 'updateRoom'])->name('rooms.update');
    Route::delete(R::uri('hostels.rooms.destroy').'/{room}', [HostelController::class, 'destroyRoom'])->name('rooms.destroy');

    Route::get(R::uri('hostels.students').'/{room}', [HostelController::class, 'students'])->name('students');
    Route::post(R::uri('hostels.students.store').'/{room}', [HostelController::class, 'storeAllocation'])->name('students.store');
    Route::delete(R::uri('hostels.allocations.destroy').'/{allocation}', [HostelController::class, 'destroyAllocation'])->name('allocations.destroy');
});

Route::middleware('plan_feature:finance')->name('finance.')->group(function () {
    Route::get(R::uri('finance.index'), [FinanceController::class, 'index'])->name('index');
    Route::post(R::uri('finance.index'), [FinanceController::class, 'storeStructure'])->name('store');
    Route::delete(R::uri('finance.destroy').'/{structure}', [FinanceController::class, 'destroyStructure'])->name('destroy');
    Route::post(R::uri('finance.generate').'/{structure}', [FinanceController::class, 'generateInvoices'])->name('generate');

    Route::name('invoices.')->group(function () {
        Route::get(R::uri('finance.invoices.index'), [FinanceController::class, 'invoices'])->name('index');
        Route::post(R::uri('finance.invoices.store'), [FinanceController::class, 'storeInvoice'])->name('store');
        Route::delete(R::uri('finance.invoices.destroy').'/{invoice}', [FinanceController::class, 'destroyInvoice'])->name('destroy');
        Route::post(R::uri('finance.invoices.payments.store').'/{invoice}', [FinanceController::class, 'storePayment'])->name('payments.store');
    });
});
Route::middleware('plan_feature:website')->name('website.')->group(function () {
    Route::get(R::uri('website.index'), [WebsiteController::class, 'edit'])->name('index');
    Route::put(R::uri('website.blocks.update').'/{page}', [WebsiteController::class, 'updateBlocks'])->name('blocks.update');
    Route::put(R::uri('website.update-brand-color'), [WebsiteController::class, 'updateBrandColor'])->name('update-brand-color');
    Route::put(R::uri('website.update-header-hero-fields'), [WebsiteController::class, 'updateHeaderHeroFields'])->name('update-header-hero-fields');
    Route::put(R::uri('website.update-about-fields'), [WebsiteController::class, 'updateAboutFields'])->name('update-about-fields');

    // Card backgrounds. TWO endpoints, not three: Latest News and Upcoming
    // Events share one card and one background, so they share one setting.
    Route::post(R::uri('website.news-events-card-background'), [WebsiteController::class, 'updateNewsEventsCardBackground'])->name('news-events-card-background');
    Route::post(R::uri('website.academics-card-background'), [WebsiteController::class, 'updateAcademicsCardBackground'])->name('academics-card-background');
    Route::post(R::uri('website.about-card-background'), [WebsiteController::class, 'updateAboutCardBackground'])->name('about-card-background');
    Route::put(R::uri('website.update-typography'), [WebsiteController::class, 'updateTypography'])->name('update-typography');
    Route::put(R::uri('website.update-contact-fields'), [WebsiteController::class, 'updateContactFields'])->name('update-contact-fields');
    Route::post(R::uri('website.publish'), [WebsiteController::class, 'togglePublish'])->name('publish');
    Route::post(R::uri('website.gallery.store'), [WebsiteController::class, 'storeGalleryImage'])->name('gallery.store');
    Route::delete(R::uri('website.gallery.destroy').'/{image}', [WebsiteController::class, 'destroyGalleryImage'])->name('gallery.destroy');

    Route::name('hero-slides.')->group(function () {
        Route::post(R::uri('website.hero-slides.store'), [WebsiteController::class, 'storeHeroSlide'])->name('store');
        Route::delete(R::uri('website.hero-slides.destroy').'/{slide}', [WebsiteController::class, 'destroyHeroSlide'])->name('destroy');
        Route::post(R::uri('website.hero-slides.move').'/{slide}', [WebsiteController::class, 'moveHeroSlide'])->name('move');
    });

    Route::name('nav-links.')->group(function () {
        Route::post(R::uri('website.nav-links.store'), [WebsiteController::class, 'storeNavLink'])->name('store');
        Route::put(R::uri('website.nav-links.update').'/{navLink}', [WebsiteController::class, 'updateNavLink'])->name('update');
        Route::delete(R::uri('website.nav-links.destroy').'/{navLink}', [WebsiteController::class, 'destroyNavLink'])->name('destroy');
        Route::post(R::uri('website.nav-links.move').'/{navLink}', [WebsiteController::class, 'moveNavLink'])->name('move');
    });
});
Route::middleware('plan_feature:news')->name('news.')->group(function () {
    Route::get(R::uri('news.index'), [NewsController::class, 'index'])->name('index');
    Route::post(R::uri('news.index'), [NewsController::class, 'store'])->name('store');
    Route::put(R::uri('news.update').'/{post}', [NewsController::class, 'update'])->name('update');
    Route::delete(R::uri('news.destroy').'/{post}', [NewsController::class, 'destroy'])->name('destroy');
});
// The Job Portal and recruitment. Standard and Exclusive alike, PlanFeature::Careers.
// Every route here is named careers.*, so the plan gate and the sidebar agree.
Route::middleware('plan_feature:careers')->name('careers.')->group(function () {
    Route::get(R::uri('careers.index'), [JobPostingController::class, 'index'])->name('index');
    Route::get(R::uri('careers.create'), [JobPostingController::class, 'create'])->name('create');
    Route::post(R::uri('careers.index'), [JobPostingController::class, 'store'])->name('store');
    Route::get(R::uri('careers.show').'/{job}', [JobPostingController::class, 'show'])->name('show');
    Route::get(R::uri('careers.edit').'/{job}', [JobPostingController::class, 'edit'])->name('edit');
    Route::put(R::uri('careers.update').'/{job}', [JobPostingController::class, 'update'])->name('update');
    Route::get(R::uri('careers.preview').'/{job}', [JobPostingController::class, 'preview'])->name('preview');
    Route::get(R::uri('careers.share-image').'/{job}', [JobPostingController::class, 'shareImage'])->name('share-image');
    Route::post(R::uri('careers.publish').'/{job}', [JobPostingController::class, 'publish'])->name('publish');
    Route::post(R::uri('careers.unpublish').'/{job}', [JobPostingController::class, 'unpublish'])->name('unpublish');
    Route::post(R::uri('careers.close').'/{job}', [JobPostingController::class, 'close'])->name('close');
    Route::post(R::uri('careers.reopen').'/{job}', [JobPostingController::class, 'reopen'])->name('reopen');
    Route::post(R::uri('careers.extend').'/{job}', [JobPostingController::class, 'extendDeadline'])->name('extend');
    Route::post(R::uri('careers.archive').'/{job}', [JobPostingController::class, 'archive'])->name('archive');
    Route::delete(R::uri('careers.destroy').'/{job}', [JobPostingController::class, 'destroy'])->name('destroy');

    Route::name('applications.')->group(function () {
        Route::get(R::uri('careers.applications.index'), [JobApplicationController::class, 'index'])->name('index');
        Route::get(R::uri('careers.applications.show').'/{application}', [JobApplicationController::class, 'show'])->name('show');
        Route::put(R::uri('careers.applications.status').'/{application}', [JobApplicationController::class, 'updateStatus'])->name('status');
        Route::post(R::uri('careers.applications.interview').'/{application}', [JobApplicationController::class, 'inviteToInterview'])->name('interview');
        Route::get(R::uri('careers.applications.cv').'/{application}', [JobApplicationController::class, 'downloadCv'])->name('cv');
        Route::get(R::uri('careers.applications.document').'/{document}', [JobApplicationController::class, 'downloadDocument'])->name('document');
    });
});
Route::middleware('plan_feature:testimonials')->name('testimonials.')->group(function () {
    Route::get(R::uri('testimonials.index'), [TestimonialController::class, 'index'])->name('index');
    Route::post(R::uri('testimonials.index'), [TestimonialController::class, 'store'])->name('store');
    Route::put(R::uri('testimonials.update').'/{testimonial}', [TestimonialController::class, 'update'])->name('update');
    Route::delete(R::uri('testimonials.destroy').'/{testimonial}', [TestimonialController::class, 'destroy'])->name('destroy');
});
Route::middleware('plan_feature:facilities')->name('facilities.')->group(function () {
    Route::get(R::uri('facilities.index'), [FacilityController::class, 'index'])->name('index');
    Route::post(R::uri('facilities.index'), [FacilityController::class, 'store'])->name('store');
    Route::put(R::uri('facilities.update').'/{facility}', [FacilityController::class, 'update'])->name('update');
    Route::delete(R::uri('facilities.destroy').'/{facility}', [FacilityController::class, 'destroy'])->name('destroy');
});

Route::middleware('plan_feature:id-cards')->name('id-cards.')->group(function () {
    Route::get(R::uri('id-cards.index'), [IdCardController::class, 'index'])->name('index');

    // The ID card template as it will be generated.
    Route::get(R::uri('id-cards.index').'/template', [TemplatePreviewController::class, 'idCard'])->name('template-preview');
    Route::get(R::uri('id-cards.preview').'/{type}/{record}', [IdCardController::class, 'preview'])->name('preview');
    Route::post(R::uri('id-cards.generate'), [IdCardController::class, 'generate'])->name('generate');
    Route::post(R::uri('id-cards.print'), [IdCardController::class, 'print'])->name('print');
    Route::post(R::uri('id-cards.pdf'), [IdCardController::class, 'pdf'])->name('pdf');

    Route::name('templates.')->group(function () {
        Route::get(R::uri('id-cards.templates.index'), [IdCardTemplateController::class, 'index'])->name('index');
        // The specimen card beside the editor, re-rendered as colours change.
        Route::get(R::uri('id-cards.templates.index').'/sample', [IdCardTemplateController::class, 'sample'])->name('sample');
        Route::post(R::uri('id-cards.templates.index'), [IdCardTemplateController::class, 'store'])->name('store');
        Route::put(R::uri('id-cards.templates.update').'/{template}', [IdCardTemplateController::class, 'update'])->name('update');
        Route::delete(R::uri('id-cards.templates.destroy').'/{template}', [IdCardTemplateController::class, 'destroy'])->name('destroy');
    });

    Route::name('issued.')->group(function () {
        Route::get(R::uri('id-cards.issued.index'), [IssuedIdCardController::class, 'index'])->name('index');
        Route::post(R::uri('id-cards.issued.revoke').'/{card}', [IssuedIdCardController::class, 'revoke'])->name('revoke');
    });
});

Route::middleware('plan_feature:custom-domain')->name('custom-domain.')->group(function () {
    Route::get(R::uri('custom-domain.index'), [CustomDomainController::class, 'index'])->name('index');
    Route::post(R::uri('custom-domain.index'), [CustomDomainController::class, 'store'])->name('store');
    Route::get(R::uri('custom-domain.status').'/{domain}', [CustomDomainController::class, 'status'])->name('status');
    Route::post(R::uri('custom-domain.verify').'/{domain}', [CustomDomainController::class, 'verify'])->name('verify');
    Route::put(R::uri('custom-domain.update').'/{domain}', [CustomDomainController::class, 'update'])->name('update');
    Route::post(R::uri('custom-domain.set-primary').'/{domain}', [CustomDomainController::class, 'setPrimary'])->name('set-primary');
    Route::post(R::uri('custom-domain.toggle-redirect').'/{domain}', [CustomDomainController::class, 'toggleRedirect'])->name('toggle-redirect');
    Route::delete(R::uri('custom-domain.destroy').'/{domain}', [CustomDomainController::class, 'destroy'])->name('destroy');
});

// Conduct reports sent in by the public. Reviewed by the school they were
// sent to and nobody else, see the controller.
// Messages and conduct reports arrive in one inbox, because that is where
// an administrator looks for either.
Route::name('inbox.')->group(function () {
    Route::get(R::uri('inbox.index'), [InboxController::class, 'index'])->name('index');

    // The listing shows what each thing is about; the body lives here. Both
    // are scoped to the signed-in administrator's own school in the
    // controller, the uuid in the address is an identifier, never a
    // permission.
    Route::get(R::uri('inbox.message').'/{contactMessage}', [InboxController::class, 'showMessage'])->name('message');
    Route::get(R::uri('inbox.report').'/{misconductReport}', [InboxController::class, 'showReport'])->name('report');

    Route::put(R::uri('inbox.read-message').'/{contactMessage}', [InboxController::class, 'readMessage'])->name('read-message');
});

Route::name('misconduct-reports.')->group(function () {
    Route::put(R::uri('misconduct-reports.index').'/{misconductReport}', [MisconductReportController::class, 'update'])->name('update');
    Route::get(R::uri('misconduct-reports.attachment').'/{attachment}', [MisconductReportController::class, 'download'])->name('attachment');
});

Route::get(R::uri('settings.index'), [SchoolSettingsController::class, 'edit'])->name('settings.index');

// Settings > WhatsApp Business: the school's own registered WhatsApp number,
// from which result details go to its parents automatically.
Route::get(R::uri('settings.whatsapp'), [WhatsAppBusinessController::class, 'show'])->name('settings.whatsapp');
Route::put(R::uri('settings.whatsapp'), [WhatsAppBusinessController::class, 'update'])->middleware('throttle:20,1')->name('settings.whatsapp.update');
Route::post(R::uri('settings.whatsapp.test'), [WhatsAppBusinessController::class, 'test'])->middleware('throttle:10,1')->name('settings.whatsapp.test');
Route::delete(R::uri('settings.whatsapp'), [WhatsAppBusinessController::class, 'destroy'])->name('settings.whatsapp.destroy');
// The school's WhatsApp number, ordinary or Business, verified by a code.
Route::post(R::uri('settings.whatsapp.number.code'), [WhatsAppBusinessController::class, 'sendNumberCode'])->middleware('throttle:6,1')->name('settings.whatsapp.number.code');
Route::post(R::uri('settings.whatsapp.number.verify'), [WhatsAppBusinessController::class, 'verifyNumber'])->middleware('throttle:15,1')->name('settings.whatsapp.number.verify');
Route::delete(R::uri('settings.whatsapp.number.code'), [WhatsAppBusinessController::class, 'cancelNumberCode'])->name('settings.whatsapp.number.cancel');
Route::put(R::uri('settings.update'), [SchoolSettingsController::class, 'update'])->name('settings.update');

// Regenerating admission numbers and Staff IDs after the School Code is set
// or changed. Asks first, says how many will change; see
// IdentifierRegenerationController.
Route::get(R::uri('settings.identifiers'), [IdentifierRegenerationController::class, 'show'])->name('settings.identifiers');
Route::post(R::uri('settings.identifiers'), [IdentifierRegenerationController::class, 'update'])->name('settings.identifiers.regenerate');

// The School Admin's own signature, drawn on a canvas and posted with fetch().
// On every plan: a Basic school's results are signed too.
Route::post(R::uri('signature.store'), [SchoolAdminSignatureController::class, 'store'])->name('signature.store');
Route::delete(R::uri('signature.store'), [SchoolAdminSignatureController::class, 'destroy'])->name('signature.destroy');

// Or from a photograph or scan of it on paper: the paper is removed and the
// signature sent back to preview; it is kept only through signature.store.
Route::post(R::uri('signature.extract'), [SchoolAdminSignatureController::class, 'extract'])
    ->middleware('throttle:20,1,signature-extract')
    ->name('signature.extract');

Route::get(R::uri('reports.summary'), [SchoolReportController::class, 'summary'])->name('reports.summary');
Route::get(R::uri('overview.index'), [SchoolAdminDashboardController::class, 'overview'])->name('overview.index');

Route::get(R::uri('search.query'), [SchoolSearchController::class, 'search'])->name('search.query');
