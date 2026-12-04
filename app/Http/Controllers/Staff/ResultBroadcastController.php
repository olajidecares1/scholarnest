<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\SchoolAdmin\ResultBroadcastController as SchoolAdminResultBroadcastController;
use App\Http\Controllers\Staff\Concerns\ScopesToClassTeacher;
use App\Models\Examination;
use App\Models\School;
use App\Support\ResultDetailsRoutes;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The WhatsApp broadcast for a class teacher's own class: the School
 * Admin's page, in the staff portal.
 */
class ResultBroadcastController extends SchoolAdminResultBroadcastController
{
    use ScopesToClassTeacher;

    public function staffShow(Request $request, School $school, Examination $examination): View
    {
        $this->authorizeExamination($request, $examination);

        return $this->page($request, $this->teacherSchool($request), $examination, ResultDetailsRoutes::staff($this->teacherSchool($request)));
    }

    /** The class's parents as a contact file, see the School Admin's. */
    public function staffContacts(Request $request, School $school, Examination $examination): Response
    {
        $this->authorizeExamination($request, $examination);

        return $this->contactFile($request, $this->teacherSchool($request), $examination);
    }
}
