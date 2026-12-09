<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\Responses\AppendingResponseImport;
use App\Models\Initiatives\SchoolEducation\PsrpPhase1Response;

// The department's PSRP Phase 1 response file, one row per school report. The department keeps adding to
// the same file: each upload adds its new replies and updates changed ones (AppendingResponseImport).
class PsrpPhase1ResponseImport extends AppendingResponseImport
{
    public function fileName(): string
    {
        return 'PSRP Phase 1 department response';
    }

    protected function model(): string
    {
        return PsrpPhase1Response::class;
    }

    // The department's headings, in their order in the file.
    protected function columns(): array
    {
        return [
            'source_sr' => ['heading' => 'Sr.', 'kind' => 'sr'],
            'emis_code' => ['heading' => 'EMIS', 'kind' => 'emis'],
            'district' => ['heading' => 'District', 'kind' => 'district'],
            'school_name' => ['heading' => 'School Name', 'kind' => 'name'],
            'audit_report_date' => ['heading' => 'SMU Audit Report Date', 'kind' => 'date'],
            'responded_at' => ['heading' => 'PEF Response Date', 'kind' => 'date', 'after' => 'audit_report_date'],
            'sent_remarks' => ['heading' => 'Remarks of SMU', 'kind' => 'text'],
            'response' => ['heading' => 'Response of PEF', 'kind' => 'response'],
        ];
    }

    protected function dateColumn(): string
    {
        return 'audit_report_date';
    }

    // The table's response column can't be empty; a school with no reply yet is kept and not counted.
    protected function blankResponse(): ?string
    {
        return '';
    }
}
