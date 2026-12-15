<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\Responses\AppendingReportResponseImport;
use App\Models\Initiatives\SchoolEducation\NsseResponse;

// The department's Nawaz Sharif School of Eminence response file (sheet "NSSE"): one report per campus and SMU
// report date, one row per point SMU raised, each with the department's response. The report's Sr.No., district,
// site name and both dates are written once, in cells merged down its rows. The department keeps adding to the
// same file: each upload adds the new reports and replaces the changed ones (AppendingReportResponseImport); every
// file is kept. The file has no school code, so the campus is found from the site name and district (NsseCampuses).
class NsseResponseImport extends AppendingReportResponseImport
{
    // Every campus a report can be on, read once per upload.
    private ?array $campuses = null;

    public function fileName(): string
    {
        return 'NSSE department response';
    }

    protected function model(): string
    {
        return NsseResponse::class;
    }

    // The department's headings, in their order in the file.
    protected function columns(): array
    {
        return [
            'source_sr' => ['heading' => 'Sr.No.', 'kind' => 'sr'],
            'district' => ['heading' => 'District', 'kind' => 'district'],
            'site_name' => ['heading' => 'Site Name', 'kind' => 'name'],
            'issue' => ['heading' => 'SMU Analysis', 'kind' => 'text'],
            'reported_at' => ['heading' => 'SMU Report Date', 'kind' => 'date'],
            'response' => ['heading' => 'Department Response', 'kind' => 'response'],
            'responded_at' => ['heading' => 'Department Response Date', 'kind' => 'date', 'after' => 'reported_at'],
        ];
    }

    protected function dateColumn(): string
    {
        return 'reported_at';
    }

    protected function reportColumns(): array
    {
        return ['source_sr', 'district', 'site_name'];
    }

    protected function nameColumn(): string
    {
        return 'site_name';
    }

    protected function itemColumns(): array
    {
        return ['issue', 'response'];
    }

    protected function replyDateColumn(): string
    {
        return 'responded_at';
    }

    // Two reports on the same campus one after the other, with the same Sr, stay apart by their report date.
    protected function groupColumns(): array
    {
        return [...$this->reportColumns(), 'reported_at'];
    }

    // Both dates are written once per report, merged down its rows like the report's own details.
    public function mergedColumnNames(): array
    {
        return ['reported_at', 'responded_at'];
    }

    public function countNote(): ?string
    {
        return 'Counted by campus report: a campus\'s points and replies from one SMU report count as one.';
    }

    // District names in the one spelling the page uses (D.G. Khan as Dera Ghazi Khan).
    protected function district(string $text): string
    {
        return PsrpPhase1Districts::normalize($text) ?? $text;
    }

    // The reply date sits in a cell merged down the report's rows, so only its first row has it: the rows below,
    // up to the next report, take it from there.
    protected function prepareRows(array $rows, array $headingColumns, string $path, string $extension, ?string $sheet): array
    {
        $indexOf = array_flip($headingColumns);
        $replyIndex = $indexOf[$this->replyDateColumn()] ?? null;

        if ($replyIndex === null) {
            return $rows;
        }

        $reportIndexes = array_values(array_filter(array_map(fn ($column) => $indexOf[$column] ?? null, $this->reportColumns()), fn ($index) => $index !== null));
        $replyDate = null;

        foreach ($rows as $number => $cells) {
            $startsReport = array_filter($reportIndexes, fn ($index) => ! $this->isBlank($cells[$index] ?? null)) !== [];

            // An empty row stays empty.
            if (array_filter($cells, fn ($value) => ! $this->isBlank($value)) === []) {
                continue;
            }

            if ($startsReport) {
                $replyDate = $cells[$replyIndex] ?? null;
            } elseif ($this->isBlank($cells[$replyIndex] ?? null)) {
                $rows[$number][$replyIndex] = $replyDate;
            } else {
                $replyDate = $cells[$replyIndex];
            }
        }

        return $rows;
    }

    // The campus the report is on: the department's school code, or SMU's school id for a campus SMU visited that
    // is not on the department's list.
    protected function reportExtra(array $reportValues): array
    {
        // Asked with no report only for the column's name.
        if ($reportValues === []) {
            return ['school_code' => null];
        }

        $this->campuses ??= NsseCampuses::all();

        return ['school_code' => NsseCampuses::match($reportValues['site_name'] ?? null, $reportValues['district'] ?? null, $this->campuses)];
    }
}
