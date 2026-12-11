<?php

namespace App\Support\Responses\Forms;

use App\Imports\Initiatives\SchoolEducation\PsrpPhase2ResponseImport;
use App\Models\Initiatives\SchoolEducation\PsrpPhase2;
use App\Models\Initiatives\SchoolEducation\PsrpPhase2School;

// PSRP Phase 2: PSPR-PEF submits its reply to an SMU visit on the page, with the response file's fields
// (no school name column; the district comes from the department's list).
class PsrpPhase2ResponseForm extends ResponseForm
{
    protected function importClass(): string
    {
        return PsrpPhase2ResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return PsrpPhase2School::class;
    }

    protected function visitModel(): ?string
    {
        return PsrpPhase2::class;
    }
}
