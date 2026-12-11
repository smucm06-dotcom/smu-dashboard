<?php

namespace App\Support\Responses\Forms;

use App\Imports\Initiatives\SpecialEducation\SpecialEducationResponseImport;
use App\Models\Initiatives\SpecialEducation\SpecialEducationInstitute;
use App\Models\Initiatives\SpecialEducation\SpecialEducationVisit;

// Special Education: the department submits its reply to an SMU report on an institute on the page, as its
// response sheet has it: the institute once, then each issue with the department's response on its own row.
class SpecialEducationResponseForm extends ReportResponseForm
{
    protected function importClass(): string
    {
        return SpecialEducationResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return SpecialEducationInstitute::class;
    }

    protected function visitModel(): ?string
    {
        return SpecialEducationVisit::class;
    }

    protected function schoolNameColumn(): string
    {
        return 'institution_name';
    }
}
