<?php

namespace App\Support\Responses\Forms;

use App\Imports\Initiatives\SchoolEducation\AdditionalClassroomResponseImport;
use App\Models\Initiatives\SchoolEducation\AdditionalClassroomSchool;

// Additional Classrooms: the department submits its reply to an SMU visit report on the page, with the
// response file's fields (no school name column; the district comes from the department's list). Schools
// are found in the department's list only: our visit file has no school names, and every visited school is
// on the list.
class AdditionalClassroomsResponseForm extends ResponseForm
{
    protected function importClass(): string
    {
        return AdditionalClassroomResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return AdditionalClassroomSchool::class;
    }
}
