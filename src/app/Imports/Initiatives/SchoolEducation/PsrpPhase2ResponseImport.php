<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\Responses\AppendingResponseImport;
use App\Models\Initiatives\SchoolEducation\PsrpPhase2Response;
use DateTimeInterface;

// The department's PSRP Phase 2 response file, one row per school report. The department keeps adding to
// the same file: each upload adds its new replies and updates changed ones (AppendingResponseImport).
class PsrpPhase2ResponseImport extends AppendingResponseImport
{
    public function fileName(): string
    {
        return 'PSRP Phase 2 department response';
    }

    protected function model(): string
    {
        return PsrpPhase2Response::class;
    }

    // The department's headings, in their order in the file.
    protected function columns(): array
    {
        return [
            'source_sr' => ['heading' => 'Sr', 'kind' => 'sr'],
            'emis_code' => ['heading' => 'EMIS Code', 'kind' => 'emis'],
            'district' => ['heading' => 'District', 'kind' => 'district'],
            'visit_date' => ['heading' => 'SMU Visit Date', 'kind' => 'date'],
            'sent_remarks' => ['heading' => 'Analysis Report Remarks', 'kind' => 'text'],
            'response' => ['heading' => 'PSPR-PEF Response', 'kind' => 'response'],
            'responded_at' => ['heading' => 'PSPR-PEF Response Date', 'kind' => 'date', 'after' => 'visit_date'],
        ];
    }

    protected function dateColumn(): string
    {
        return 'visit_date';
    }

    protected function blankResponse(): ?string
    {
        return '';
    }

    // The department's file has the "PSPR-PEF Response" and "PSPR-PEF Response Date" headings swapped: the
    // dates sit under "Response". Whichever of the two columns holds more dates is read as the date.
    protected function adjustColumns(array $columnOfIndex, array $rows): array
    {
        $responseIndex = array_search('response', $columnOfIndex, true);
        $dateIndex = array_search('responded_at', $columnOfIndex, true);

        $dates = fn (int $index) => count(array_filter($rows, fn ($cells) => $this->looksLikeDate($cells[$index] ?? null)));

        if ($dates($responseIndex) > $dates($dateIndex)) {
            $columnOfIndex[$responseIndex] = 'responded_at';
            $columnOfIndex[$dateIndex] = 'response';
        }

        return $columnOfIndex;
    }

    private function looksLikeDate(mixed $value): bool
    {
        return $value instanceof DateTimeInterface
            || (is_string($value) && preg_match('#^\d{1,2}[/.-]\d{1,2}[/.-]\d{4}$|^\d{4}-\d{2}-\d{2}#', trim($value)) === 1);
    }
}
