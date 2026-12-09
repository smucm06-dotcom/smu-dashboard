<?php

namespace App\Imports\Initiatives\SpecialEducation;

use App\Imports\Responses\AppendingReportResponseImport;
use App\Models\Initiatives\SpecialEducation\SpecialEducationResponse;

// The department's Special Education response file: one report per institute visit, one row per issue.
// Each institute's Sr.No., district and name are written once, in cells merged down its rows. The
// department keeps adding to the same file: each upload adds the new reports and replaces the changed
// ones (AppendingReportResponseImport). The file has no EMIS code, so it is found from the institute's
// name on the department list or the visits, as before; an institute with no name keeps none.
class SpecialEducationResponseImport extends AppendingReportResponseImport
{
    // [simplified name => [EMIS code => district]], read once per upload.
    private ?array $codes = null;

    public function fileName(): string
    {
        return 'Special Education department response';
    }

    protected function model(): string
    {
        return SpecialEducationResponse::class;
    }

    // The department's headings, in their order in the file.
    protected function columns(): array
    {
        return [
            'source_sr' => ['heading' => 'Sr.No.', 'kind' => 'sr'],
            'district' => ['heading' => 'District', 'kind' => 'district'],
            'institution_name' => ['heading' => 'Institute Name', 'kind' => 'name'],
            'issue' => ['heading' => 'Overall Key Issues', 'kind' => 'text'],
            'response' => ['heading' => 'Department Response', 'kind' => 'response'],
            'reported_at' => ['heading' => 'SMU Report Date', 'kind' => 'date'],
            'responded_at' => ['heading' => 'Department Response Date', 'kind' => 'date', 'after' => 'reported_at'],
        ];
    }

    protected function dateColumn(): string
    {
        return 'reported_at';
    }

    protected function reportColumns(): array
    {
        return ['source_sr', 'district', 'institution_name'];
    }

    protected function nameColumn(): string
    {
        return 'institution_name';
    }

    protected function itemColumns(): array
    {
        return ['issue', 'response'];
    }

    protected function replyDateColumn(): string
    {
        return 'responded_at';
    }

    public function countNote(): ?string
    {
        return 'Counted by institute report: an institute\'s issues and replies from one SMU report count as one.';
    }

    // District names are tidied as before, so saved replies and the page's filters stay the same.
    protected function district(string $text): string
    {
        return SpecialEducationDistricts::normalize($text) ?? $text;
    }

    protected function reportExtra(array $reportValues): array
    {
        $name = $reportValues['institution_name'] ?? null;

        if ($name === null) {
            return ['emis_code' => null];
        }

        $this->codes ??= SpecialEducationResponse::codesByName();

        return ['emis_code' => SpecialEducationResponse::codeFor($this->codes, $name, $reportValues['district'] ?? null)];
    }
}
