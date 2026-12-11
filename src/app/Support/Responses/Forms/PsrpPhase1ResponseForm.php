<?php

namespace App\Support\Responses\Forms;

use App\Imports\Initiatives\SchoolEducation\PsrpPhase1ResponseImport;
use App\Models\Initiatives\SchoolEducation\PsrpPhase1;
use App\Models\Initiatives\SchoolEducation\PsrpPhase1School;

// PSRP Phase 1: PEF submits its reply to an SMU audit report on the page, with the response file's fields.
class PsrpPhase1ResponseForm extends ResponseForm
{
    protected function importClass(): string
    {
        return PsrpPhase1ResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return PsrpPhase1School::class;
    }

    protected function visitModel(): ?string
    {
        return PsrpPhase1::class;
    }
}
