<?php

use App\Http\Controllers\Staff\AttendanceController as StaffAttendanceController;
use App\Http\Controllers\Staff\Auth\AuthenticatedSessionController as StaffAuthenticatedSessionController;
use App\Http\Controllers\Staff\Cbt\DocumentUploadController as StaffCbtDocumentUploadController;
use App\Http\Controllers\Staff\Cbt\QuestionController as StaffCbtQuestionController;
use App\Http\Controllers\Staff\Cbt\TestController as StaffCbtTestController;
use App\Http\Controllers\Staff\ClassNoteController as StaffClassNoteController;
use App\Http\Controllers\Staff\ClassStudentController as StaffClassStudentController;
use App\Http\Controllers\Staff\ClassStudentExistingMatchController as StaffClassStudentExistingMatchController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\Staff\DiaryController as StaffDiaryController;
use App\Http\Controllers\Staff\ExaminationController as StaffExaminationController;
use App\Http\Controllers\Staff\HelpController as StaffHelpController;
use App\Http\Controllers\Staff\IdCardController as StaffIdCardController;
use App\Http\Controllers\Staff\PortalLockedController as StaffPortalLockedController;
use App\Http\Controllers\Staff\ProfileChangeRequestController as StaffProfileChangeRequestController;
use App\Http\Controllers\Staff\ProfileController as StaffProfileController;
use App\Http\Controllers\Staff\ResultBroadcastController as StaffResultBroadcastController;
use App\Http\Controllers\Staff\ResultController as StaffResultController;
use App\Http\Controllers\Staff\ResultDetailsController as StaffResultDetailsController;
use App\Http\Controllers\Staff\ResultTokenController as StaffResultTokenController;
use App\Http\Controllers\Staff\SettingsController as StaffSettingsController;
use App\Http\Controllers\Staff\SignatureController as StaffSignatureController;
use App\Http\Controllers\Staff\TermAttendanceController as StaffTermAttendanceController;
use App\Http\Controllers\Staff\TimetableController as StaffTimetableController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Staff portal
|--------------------------------------------------------------------------
|
| Signed in on the `staff` guard, scoped to one school by slug.
|
*/

// Staff Portal, same school-slug-scoped, readable convention as the Student/Parent Portals above.
// The school is identified by an opaque key, not its slug, see
// routes/student.php for why, and the add_portal_key_to_schools_table
// migration for what the key is. The parameter is still "school" and still
// resolves to a School, so no controller or route() call changed.
Route::prefix('p/{school:portal_key}/staff-portal')->name('staff.')->group(function () {
    Route::middleware(['guest:staff', 'portal_token'])->group(function () {
        Route::get('{token}/login', [StaffAuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('{token}/login', [StaffAuthenticatedSessionController::class, 'store']);
    });

    Route::middleware(['auth:staff', 'staff_active'])->group(function () {
        Route::post('logout', [StaffAuthenticatedSessionController::class, 'destroy'])->name('logout');
        Route::get('locked', [StaffPortalLockedController::class, 'show'])->name('locked');

        Route::middleware('portal_access')->group(function () {
            Route::get('dashboard', [StaffDashboardController::class, 'index'])->name('dashboard');
            Route::get('profile', [StaffProfileController::class, 'show'])->name('profile');
            Route::middleware('plan_feature:timetable')->get('timetable', [StaffTimetableController::class, 'index'])->name('timetable');

            Route::name('settings.')->prefix('settings')->group(function () {
                Route::get('/', [StaffSettingsController::class, 'index'])->name('index');
                Route::put('profile', [StaffSettingsController::class, 'updateProfile'])->name('update-profile');

                // On every plan: a Basic school's results are signed too.
                // The upload form and the drawn signature both end up in the
                // same place; a teacher with a scan already made should not
                // have to redraw it.
                Route::post('signature', [StaffSettingsController::class, 'updateSignature'])->name('update-signature');

                // Drawn on a canvas and posted with fetch(), so the modal can
                // stay open and report back without a page load.
                Route::post('signature/register', [StaffSignatureController::class, 'store'])->name('signature.store');
                Route::delete('signature/register', [StaffSignatureController::class, 'destroy'])->name('signature.destroy');

                // A photograph or scan of a signature on paper: the paper is
                // removed and the signature sent back to preview, nothing is
                // kept until it is saved through signature.store above.
                // Throttled, because each one is image processing.
                Route::post('signature/extract', [StaffSignatureController::class, 'extract'])
                    ->middleware('throttle:20,1,signature-extract')
                    ->name('signature.extract');
            });

            Route::post('profile-change-requests', [StaffProfileChangeRequestController::class, 'store'])->name('profile-change-requests.store');

            // ID cards are premium: Basic reaches the rest of this portal but
            // not this corner of it.
            Route::middleware('plan_feature:id-cards')->name('id-card.')->prefix('id-card')->group(function () {
                Route::get('/', [StaffIdCardController::class, 'show'])->name('show');
                Route::get('/preview', [StaffIdCardController::class, 'preview'])->name('preview');
            });

            // A Class Teacher's own class list: add pupils and edit their
            // details. No delete route, on purpose: deleting a student is for
            // the School Admin only. Every action is checked against the
            // teacher's Class Teacher assignments in StudentPolicy.
            Route::middleware('staff_is_teacher')->name('students.')->prefix('my-class')->group(function () {
                Route::get('/', [StaffClassStudentController::class, 'index'])->name('index');
                Route::post('/', [StaffClassStudentController::class, 'store'])->middleware('throttle:60,1')->name('store');
                Route::put('/{student}', [StaffClassStudentController::class, 'update'])->middleware('throttle:60,1')->name('update');

                // "This pupil may already be registered": the add form's
                // confirmation step. See ClassStudentExistingMatchController.
                Route::get('/existing/{token}', [StaffClassStudentExistingMatchController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('existing.show');
                Route::post('/existing/{token}', [StaffClassStudentExistingMatchController::class, 'confirm'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('existing.confirm');
                // A POST, not a DELETE: nothing in My Class deletes anything.
                Route::post('/existing/{token}/cancel', [StaffClassStudentExistingMatchController::class, 'cancel'])->where('token', '[A-Za-z0-9]{40}')->name('existing.cancel');
            });

            Route::name('help.')->prefix('help')->group(function () {
                Route::get('/', [StaffHelpController::class, 'index'])->name('index');
            });

            // The diary is a Standard and Exclusive feature, and only a
            // teacher keeps one. Gated by plan here as well as in the School
            // Admin panel, because the staff portal is open on every plan,
            // without this a Basic school's teachers would reach it.
            Route::middleware(['staff_is_teacher', 'plan_feature:diary'])->name('diary.')->prefix('diary')->group(function () {
                Route::get('/', [StaffDiaryController::class, 'index'])->name('index');
                Route::post('/', [StaffDiaryController::class, 'store'])->name('store');
            });

            // Class notes: a Word document sent to one or several classes.
            //
            // EVERY MEMBER OF STAFF, ON EVERY PLAN. No staff_is_teacher and no
            // plan_feature here, both deliberately: the staff portal is open
            // on all three plans and this is the school's own teaching work.
            // What Basic lacks is a STUDENT portal for the note to arrive in,
            // which is a fact about that plan rather than a rule about this
            // route, see routes/student.php, where the pupil's side sits
            // behind portal_access and is therefore absent on Basic.
            Route::name('class-notes.')->prefix('class-notes')->group(function () {
                Route::get('/', [StaffClassNoteController::class, 'index'])->name('index');
                Route::post('/', [StaffClassNoteController::class, 'store'])->name('store');
                Route::get('/{note}/document', [StaffClassNoteController::class, 'download'])->name('download');
                Route::delete('/{note}', [StaffClassNoteController::class, 'destroy'])->name('destroy');
            });

            Route::middleware('staff_is_teacher')->name('attendance.')->prefix('attendance')->group(function () {
                Route::get('/', [StaffAttendanceController::class, 'index'])->name('index');
                Route::post('/', [StaffAttendanceController::class, 'store'])->name('store');
                Route::get('/history', [StaffAttendanceController::class, 'history'])->name('history');

                // Term totals typed in as day counts. On every plan; the page
                // itself says when the school has the setting off.
                Route::get('/term', [StaffTermAttendanceController::class, 'index'])->name('term.index');
                Route::post('/term', [StaffTermAttendanceController::class, 'store'])->name('term.store');
                Route::get('/term/export', [StaffTermAttendanceController::class, 'export'])->name('term.export');
            });

            Route::middleware('staff_is_teacher')->name('exams.')->prefix('exams')->group(function () {
                Route::get('/', [StaffExaminationController::class, 'index'])->name('index');

                // The whole class sheet, every subject at once.
                Route::put('/{examination}/scores', [StaffExaminationController::class, 'updateClass'])->name('class-scores.update');

                Route::name('scores.')->prefix('/{examination}/subjects/{subject}')->group(function () {
                    Route::get('/', [StaffExaminationController::class, 'edit'])->name('edit');
                    Route::put('/', [StaffExaminationController::class, 'update'])->name('update');
                });
            });

            Route::middleware('staff_is_teacher')->name('results.')->prefix('results')->group(function () {
                // A Class Teacher may READ their class's cards and write the
                // teacher's remark. That is the whole of it.
                //
                // There is deliberately no print route and no pdf route here.
                // Taking the buttons off the page would have left the URLs
                // answering to anyone who typed them, and a report card is a
                // document the school issues, the teacher who marks it is not
                // the one who hands it out. Removed rather than gated, so
                // there is no endpoint left to reach: /results/{exam}/students/
                // {student}/print and .../pdf now 404 for the staff guard.
                //
                // The School Admin keeps both, on their own routes.
                Route::get('/', [StaffResultController::class, 'index'])->name('index');
                Route::get('/{examination}/students/{student}', [StaffResultController::class, 'show'])->name('show');
                Route::put('/{examination}/students/{student}/remarks', [StaffResultController::class, 'updateRemarks'])->name('remarks');
                // Affective Domain and Psychomotor Skill, 5 to 1, for the card.
                Route::put('/{examination}/students/{student}/ratings', [StaffResultController::class, 'updateRatings'])->middleware('throttle:240,1')->name('ratings');
                // Positions in class on this class's report cards: off by default.
                Route::put('/{examination}/positions', [StaffResultController::class, 'updatePositions'])->name('positions');

                // The teacher's own list of earlier comments: filled as they
                // write, so the only thing to do by hand is take one off.
                Route::post('/saved-remarks', [StaffResultController::class, 'keepRemark'])->name('saved-remarks.store');
                Route::delete('/saved-remarks/{teacherRemark}', [StaffResultController::class, 'forgetRemark'])->name('saved-remarks.destroy');

                // Push to Repository. A Class Teacher publishes for their own
                // class; the Repository itself is the School Admin's, and
                // there is no route to it from here.
                Route::post('/{examination}/students/{student}/push', [StaffResultController::class, 'push'])->name('push');
                Route::post('/{examination}/push', [StaffResultController::class, 'pushClass'])->name('push-class');
            });

            // CBT is premium, for the same reason as ID cards above.
            // Exam tokens for a class teacher's own class, when the School
            // Admin allows it (Exam Tokens > Class teachers).
            Route::middleware(['staff_is_teacher', 'class_teacher_tokens'])->name('tokens.')->prefix('exam-tokens')->group(function () {
                Route::get('/', [StaffResultTokenController::class, 'index'])->name('index');
                Route::post('/{examination}/generate', [StaffResultTokenController::class, 'generate'])->middleware('throttle:30,1')->name('generate');
                Route::get('/{examination}/print', [StaffResultTokenController::class, 'print'])->middleware('throttle:30,1')->name('print');
                Route::post('/token/{pin}/reissue', [StaffResultTokenController::class, 'reissue'])->middleware('throttle:60,1')->name('reissue');
                Route::post('/token/{pin}/reveal', [StaffResultTokenController::class, 'reveal'])->middleware('throttle:60,1')->name('reveal');
                Route::post('/token/{pin}/suspend', [StaffResultTokenController::class, 'suspend'])->name('suspend');
                Route::post('/token/{pin}/revoke', [StaffResultTokenController::class, 'revoke'])->name('revoke');
                Route::delete('/token/{pin}', [StaffResultTokenController::class, 'destroy'])->name('destroy');
                // The ticked pupils' tokens: delete, or delete and generate again.
                Route::post('/{examination}/selected', [StaffResultTokenController::class, 'bulk'])->middleware('throttle:30,1')->name('bulk');

                // Sending to parents: the School Admin's, for this class only.
                Route::name('details.')->prefix('send')->group(function () {
                    Route::post('/preview', [StaffResultDetailsController::class, 'staffPreview'])->name('preview');
                    Route::post('/', [StaffResultDetailsController::class, 'staffSend'])->middleware('throttle:30,1')->name('send');
                    Route::get('/history', [StaffResultDetailsController::class, 'staffHistory'])->name('history');
                    Route::post('/retry', [StaffResultDetailsController::class, 'staffRetry'])->middleware('throttle:30,1')->name('retry');
                    Route::get('/whatsapp', [StaffResultDetailsController::class, 'staffWhatsAppQueue'])->name('whatsapp-queue');
                    Route::post('/whatsapp/{delivery}', [StaffResultDetailsController::class, 'staffSendOnWhatsApp'])->middleware('throttle:120,1')->name('whatsapp');
                    Route::get('/broadcast/{examination}', [StaffResultBroadcastController::class, 'staffShow'])->name('broadcast');
                    Route::get('/broadcast/{examination}/contacts', [StaffResultBroadcastController::class, 'staffContacts'])->middleware('throttle:30,1')->name('contacts');
                });
            });

            Route::middleware(['staff_is_teacher', 'plan_feature:cbt'])->name('cbt.')->prefix('cbt')->group(function () {
                Route::name('tests.')->prefix('tests')->group(function () {
                    Route::get('/', [StaffCbtTestController::class, 'index'])->name('index');
                    Route::post('/', [StaffCbtTestController::class, 'store'])->name('store');
                    Route::get('/{test}', [StaffCbtTestController::class, 'show'])->name('show');
                    Route::put('/{test}', [StaffCbtTestController::class, 'update'])->name('update');
                    Route::delete('/{test}', [StaffCbtTestController::class, 'destroy'])->name('destroy');
                    Route::post('/{test}/status', [StaffCbtTestController::class, 'updateStatus'])->name('status');
                    Route::post('/{test}/duplicate', [StaffCbtTestController::class, 'duplicate'])->name('duplicate');

                    Route::name('questions.')->prefix('/{test}/questions')->group(function () {
                        Route::post('/', [StaffCbtQuestionController::class, 'store'])->name('store');
                        Route::put('/{question}', [StaffCbtQuestionController::class, 'update'])->name('update');
                        Route::put('/{question}/answer', [StaffCbtQuestionController::class, 'answer'])->middleware('throttle:120,1')->name('answer');
                        Route::delete('/{question}', [StaffCbtQuestionController::class, 'destroy'])->name('destroy');
                    });

                    Route::name('uploads.')->prefix('/{test}/uploads')->group(function () {
                        Route::post('/', [StaffCbtDocumentUploadController::class, 'store'])->name('store');
                        Route::get('/{upload}', [StaffCbtDocumentUploadController::class, 'show'])->name('show');
                        Route::get('/{upload}/status', [StaffCbtDocumentUploadController::class, 'status'])->name('status');
                        Route::post('/{upload}/retry', [StaffCbtDocumentUploadController::class, 'retry'])->name('retry');
                        Route::delete('/{upload}', [StaffCbtDocumentUploadController::class, 'destroy'])->name('destroy');
                    });
                });
            });
        });
    });
});
