<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\Responses\AppendingResponseImport;
use App\Models\Initiatives\SchoolEducation\SchoolMealResponse;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

// The department's School Meal response file, one row per school named in our letters. The department
// keeps adding to the same file: each upload adds its new replies and updates changed ones
// (AppendingResponseImport). One observation, letter date, response or response date can be a merged cell
// covering several schools' rows. Excel keeps a merged cell's value in its first row only, so each row it
// covers is given that value. Which cells are merged is read from the Excel file itself.
class SchoolMealResponseImport extends AppendingResponseImport
{
    // [sheet row => the row its merged observation cell starts on], for the rows of this upload.
    private array $blocks = [];

    // The rows of this upload, so each gets its block (or none).
    private array $rowNumbers = [];

    public function fileName(): string
    {
        return 'School Meal department response';
    }

    protected function model(): string
    {
        return SchoolMealResponse::class;
    }

    // The department's headings, in their order in the file.
    protected function columns(): array
    {
        return [
            'source_sr' => ['heading' => 'Sr. No.', 'kind' => 'sr'],
            'district' => ['heading' => 'District', 'kind' => 'district'],
            'emis_code' => ['heading' => 'EMIS', 'kind' => 'emis'],
            'smu_observation' => ['heading' => 'SMU Observation', 'kind' => 'text'],
            'letter_date' => ['heading' => 'SMU letter data', 'kind' => 'date'],
            'response' => ['heading' => 'Response', 'kind' => 'response'],
            'responded_at' => ['heading' => 'Department Response date', 'kind' => 'date', 'after' => 'letter_date'],
        ];
    }

    protected function dateColumn(): string
    {
        return 'letter_date';
    }

    protected function district(string $text): string
    {
        return PsrpPhase1Districts::normalize($text) ?? $text;
    }

    protected function prepareRows(array $rows, array $headingColumns, string $path, string $extension, ?string $sheet): array
    {
        $ranges = $extension === 'xlsx' ? $this->mergedRanges($path, $sheet) : [];
        $firstRow = $rows === [] ? 0 : min(array_keys($rows));

        // Merges in the title or heading rows are not the replies'.
        $ranges = array_values(array_filter($ranges, fn ($range) => $this->bounds($range) !== null && $this->bounds($range)[1] >= $firstRow));

        $this->blocks = $this->observationBlocks($ranges, array_search('smu_observation', $headingColumns, true));
        $rows = $this->withMergedCellsFilled($rows, $ranges);
        $this->rowNumbers = array_keys($rows);

        return $rows;
    }

    // Schools sharing one merged observation share one block, and the page says so.
    protected function extraValues(): array
    {
        $extra = [];

        foreach ($this->rowNumbers as $number) {
            $extra[$number] = ['observation_block' => $this->blocks[$number] ?? null];
        }

        return $extra;
    }

    // A block is where the reply sits in the file, not what it says.
    protected function layoutColumns(): array
    {
        return ['source_sr', 'observation_block'];
    }

    // [first column, first row, last column, last row] of a range such as "D5:D7"; columns count from 0.
    private function bounds(string $range): ?array
    {
        if (preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $range, $parts) !== 1) {
            return null;
        }

        return [$this->columnIndex($parts[1]), (int) $parts[2], $this->columnIndex($parts[3]), (int) $parts[4]];
    }

    // Gives every cell a merged range covers the value in the range's first cell.
    private function withMergedCellsFilled(array $rows, array $ranges): array
    {
        foreach ($ranges as $range) {
            [$firstColumn, $firstRow, $lastColumn, $lastRow] = $this->bounds($range);
            $value = $rows[$firstRow][$firstColumn] ?? null;

            for ($line = $firstRow; $line <= $lastRow; $line++) {
                for ($column = $firstColumn; $column <= $lastColumn; $column++) {
                    if ($line !== $firstRow || $column !== $firstColumn) {
                        $rows[$line][$column] = $value;
                    }
                }
            }
        }

        ksort($rows);

        return $rows;
    }

    // [sheet row => the row its merged observation cell starts on], for the rows one merged observation covers.
    private function observationBlocks(array $ranges, int|false $column): array
    {
        $blocks = [];

        foreach ($ranges as $range) {
            [$firstColumn, $firstRow, $lastColumn, $lastRow] = $this->bounds($range);

            if ($column !== false && $firstRow < $lastRow && $firstColumn <= $column && $column <= $lastColumn) {
                for ($line = $firstRow; $line <= $lastRow; $line++) {
                    $blocks[$line] = $firstRow;
                }
            }
        }

        return $blocks;
    }

    // The merged ranges ("D5:D7") of the sheet the rows came from. The reader names that sheet only
    // when the file has more than one, otherwise it is the sheet holding rows.
    private function mergedRanges(string $path, ?string $sheetName): array
    {
        $reader = new XlsxReader(new XlsxOptions(SHOULD_LOAD_MERGE_CELLS: true));

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheetName !== null ? $sheet->getName() === $sheetName : $this->hasRows($sheet)) {
                    return $sheet->getMergeCells();
                }
            }
        } catch (Throwable $e) {
            // The rows were already read, so the file is readable; without the merges they stay as written.
            report($e);
        } finally {
            $reader->close();
        }

        return [];
    }

    private function hasRows(object $sheet): bool
    {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->cells as $cell) {
                if ($cell->getValue() !== null && $cell->getValue() !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    // "A" is column 0, "Z" 25, "AA" 26.
    private function columnIndex(string $letters): int
    {
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }
}
