<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\Responses\AppendingReportResponseImport;
use App\Models\Initiatives\SchoolEducation\EcceResponse;

// The department's ECCE response file: one report per school and SMU report date (its smu_visit_date column,
// which is the date of our report), one row per point raised, each with the department's response. Unlike
// Special Education, the report's Sr, district and EMIS code are written again on every row of the report. The
// department keeps adding to the same file: each upload adds the new reports and replaces the changed ones
// (AppendingReportResponseImport); every file is kept.
class EcceResponseImport extends AppendingReportResponseImport
{
    public function fileName(): string
    {
        return 'ECCE department response';
    }

    protected function model(): string
    {
        return EcceResponse::class;
    }

    // The department's headings, in their order in the file.
    protected function columns(): array
    {
        return [
            'source_sr' => ['heading' => 'sr_no', 'kind' => 'sr'],
            'district' => ['heading' => 'district', 'kind' => 'district'],
            'emis_code' => ['heading' => 'emis_code', 'kind' => 'emis'],
            'reported_at' => ['heading' => 'smu_visit_date', 'kind' => 'date'],
            'issue' => ['heading' => 'analysis_report_remarks', 'kind' => 'text'],
            'responded_at' => ['heading' => 'department_response_date', 'kind' => 'date', 'after' => 'reported_at'],
            'response' => ['heading' => 'department_response', 'kind' => 'response'],
        ];
    }

    protected function dateColumn(): string
    {
        return 'reported_at';
    }

    protected function reportColumns(): array
    {
        return ['source_sr', 'district', 'emis_code'];
    }

    // The file names each school by its EMIS code.
    protected function nameColumn(): string
    {
        return 'emis_code';
    }

    protected function itemColumns(): array
    {
        return ['issue', 'response'];
    }

    protected function replyDateColumn(): string
    {
        return 'responded_at';
    }

    // Two reports on the same school, one after the other, differ by their SMU report date.
    protected function groupColumns(): array
    {
        return [...$this->reportColumns(), 'reported_at'];
    }

    public function repeatsReportColumns(): bool
    {
        return true;
    }

    // A report is the school's EMIS code and the SMU report date, whatever district is written with it.
    protected function keyHasDistrict(): bool
    {
        return false;
    }

    public function matchedBy(): string
    {
        return 'emis_code and smu_visit_date';
    }

    public function countNote(): ?string
    {
        return 'Counted by school report: a school\'s points and replies from one SMU report count as one.';
    }
}
