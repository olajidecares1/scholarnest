<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\SchoolAdmin\ResultDetailsController as SchoolAdminResultDetailsController;
use App\Http\Controllers\Staff\Concerns\ScopesToClassTeacher;
use App\Models\Examination;
use App\Models\ResultDetailDelivery;
use App\Models\School;
use App\Models\Staff;
use App\Models\User;
use App\Support\ResultDetailsRoutes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sending result details to parents, by a class teacher, for their own
 * class: the School Admin's sending (same confirmation, sending history,
 * Send on WhatsApp and retries), limited to the classes this teacher is
 * Class Teacher of. Only when the School Admin allows it (the
 * class_teacher_tokens middleware).
 */
class ResultDetailsController extends SchoolAdminResultDetailsController
{
    use ScopesToClassTeacher;

    public function staffPreview(Request $request, School $school): View|RedirectResponse
    {
        return $this->preview($request);
    }

    public function staffSend(Request $request, School $school): RedirectResponse
    {
        return $this->send($request);
    }

    public function staffHistory(Request $request, School $school): View
    {
        return $this->history($request);
    }

    public function staffRetry(Request $request, School $school): RedirectResponse
    {
        return $this->retry($request);
    }

    public function staffWhatsAppQueue(Request $request, School $school): View
    {
        return $this->whatsAppQueue($request);
    }

    public function staffSendOnWhatsApp(Request $request, School $school, ResultDetailDelivery $delivery): RedirectResponse
    {
        return $this->sendOnWhatsApp($request, $delivery);
    }

    // -------------------------------------------------------------------------

    protected function school(Request $request): School
    {
        return $this->teacherSchool($request);
    }

    protected function actor(Request $request): User|Staff
    {
        return $this->teacher($request);
    }

    protected function actorName(Request $request): ?string
    {
        return $this->teacherLabel($request);
    }

    protected function routes(Request $request): ResultDetailsRoutes
    {
        return ResultDetailsRoutes::staff($this->teacherSchool($request));
    }

    protected function scopeDeliveries(Builder $query, Request $request): Builder
    {
        return $query->whereHas('examination', fn ($exam) => $exam->whereIn('class_name', $this->teacherClasses($request)));
    }

    protected function scopeTokens(Builder $query, Request $request): Builder
    {
        return $query->whereHas('examination', fn ($exam) => $exam->whereIn('class_name', $this->teacherClasses($request)));
    }

    protected function allowsExamination(Examination $examination, Request $request): bool
    {
        return $this->ownsExamination($request, $examination);
    }

    protected function authorizeDelivery(ResultDetailDelivery $delivery, Request $request): void
    {
        $this->authorizeMessage($request, $delivery);
    }
}
