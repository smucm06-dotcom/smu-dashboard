<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\Responses\AppendingResponseImport;
use App\Models\Initiatives\SchoolEducation\AdditionalClassroomResponse;

// The department's Additional Classrooms response file, one row per school report, its points numbered
// inside the cells. The department keeps adding to the same file: each upload adds its new replies and
// updates changed ones (AppendingResponseImport).
class AdditionalClassroomResponseImport extends AppendingResponseImport
{
    public function fileName(): string
    {
        return 'Additional Classrooms department response';
    }

    protected function model(): string
    {
        return AdditionalClassroomResponse::class;
    }

    // The department's headings, in their order in the file.
    protected function columns(): array
    {
        return [
            'source_sr' => ['heading' => 'SR', 'kind' => 'sr'],
            'emis_code' => ['heading' => 'EMIS Code', 'kind' => 'emis'],
            'district' => ['heading' => 'District', 'kind' => 'district'],
            'visit_date' => ['heading' => 'SMU Visit Date', 'kind' => 'date'],
            'responded_at' => ['heading' => 'Department Response Date', 'kind' => 'date', 'after' => 'visit_date'],
            'sent_remarks' => ['heading' => 'Analysis Report Remark', 'kind' => 'text'],
            'response' => ['heading' => 'Department Response', 'kind' => 'response'],
        ];
    }

    protected function dateColumn(): string
    {
        return 'visit_date';
    }

    protected function district(string $text): string
    {
        return PsrpPhase1Districts::normalize($text) ?? $text;
    }
}
