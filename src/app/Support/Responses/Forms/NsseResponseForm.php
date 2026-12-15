<?php

namespace App\Support\Responses\Forms;

use App\Imports\Initiatives\SchoolEducation\NsseResponseImport;
use App\Models\Initiatives\SchoolEducation\NsseSchool;

// Nawaz Sharif School of Eminence: the department submits its reply to an SMU report on a campus on the page, as
// its response sheet has it: the campus's Sr, district and site name once, then each point SMU raised with the
// department's response on its own row, and both dates once, in cells merged down the report's rows. A campus is
// found by its address or its school code (ATK-ATK-NSSE-0002-01); a new report names it by its campus address.
class NsseResponseForm extends ReportResponseForm
{
    protected function importClass(): string
    {
        return NsseResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return NsseSchool::class;
    }

    protected function schoolNameColumn(): string
    {
        return 'campus_address';
    }

    protected function codeColumn(): string
    {
        return 'school_code';
    }

    public function codePattern(): string
    {
        return '/^[0-9A-Za-z-]{1,50}$/';
    }

    public function codeLabel(): string
    {
        return 'School code';
    }

    public function codeWords(): string
    {
        return 'school code';
    }

    public function placeWord(): string
    {
        return 'campus';
    }
}
