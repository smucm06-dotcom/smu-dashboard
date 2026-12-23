<?php

namespace App\Support\Responses\Forms;

use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Writes a reply submitted on the Spoken English page into the department's latest response file, laid out as the
// department lays it out: one finding per row, found by its record_id wherever it is in the sheet. A finding already
// in the sheet gets its response and response date written into its own row; the rest of the row stays as the
// department typed it. A new finding (or one the latest sheet doesn't have) goes at the end, looking like the rows
// above, with "Null" in its blank cells where the sheet writes blanks so. The report's photos go as links in
// Image 1, Image 2, … on each of its findings' rows. As with every reply, the written file must pass the same check
// as an upload, or nothing is changed.
class SpokenEnglishResponseFileWriter extends ResponseFileWriter
{
    // How many of the sheet's last rows are looked at to see how it writes a blank.
    private const BLANK_SAMPLE_ROWS = 200;

    // $findings: [[column => value], …] every finding of the report written, each with its record_id; $changed:
    // [column, …] the columns to write into a finding already in the sheet. Call it inside the reply's transaction;
    // if that fails afterwards, call restore().
    public function writeFindings(Initiative $initiative, SpokenEnglishResponseForm $form, array $findings, array $changed, array $imageUrls, User $user, array $documentUrls = []): InitiativeFile
    {
        $import = $form->findingImport();
        $fields = $import->columnDefinitions();
        [$file, $book, $sheet, $headingRow, $columns, $extension, $csv] = $this->open($initiative, $form);

        [$imageColumns, $lastHeadingColumn] = $this->imageColumns($sheet, $headingRow);
        $lastRow = $this->lastDataRow($sheet, $headingRow, $columns);
        $lastColumn = max($lastHeadingColumn, ...array_values($imageColumns ?: [0]));
        $blank = $this->blankText($sheet, $headingRow, $lastRow, $columns);

        // The sheet's rows by record_id, as an upload reads them.
        $rowOf = [];
        foreach ($this->opened['rows'] ?? [] as $row) {
            $rowOf[$import->recordKey($row['values']['record_id'])] = $row['row'];
        }

        $rows = [];
        $end = $lastRow;

        foreach ($findings as $finding) {
            $row = $rowOf[$import->recordKey($finding['record_id'])] ?? null;

            if ($row !== null) {
                foreach ($changed as $column) {
                    if (isset($columns[$column]) && ! $this->same($fields[$column]['kind'], $this->valueAt($sheet, $columns[$column], $row), $finding[$column] ?? null)) {
                        $this->put($sheet, $columns[$column], $row, $fields[$column]['kind'], $finding[$column] ?? null, $csv);
                    }
                }

                $rows[] = $row;

                continue;
            }

            $row = ++$end;
            $this->styleLike($sheet, $lastRow > $headingRow ? $lastRow : null, $row, $lastColumn);

            foreach ($columns as $column => $number) {
                $value = $finding[$column] ?? null;

                if ($blank !== null && ($value === null || trim((string) $value) === '')) {
                    $sheet->getCell([$number, $row])->setValueExplicit($blank, DataType::TYPE_STRING);
                } else {
                    $this->put($sheet, $number, $row, $fields[$column]['kind'], $value, $csv);
                }
            }

            $rows[] = $row;
        }

        foreach (array_values($imageUrls) as $index => $url) {
            $photo = $index + 1;

            if (! isset($imageColumns[$photo])) {
                $imageColumns[$photo] = $lastHeadingColumn = max($lastHeadingColumn, ...array_values($imageColumns ?: [0])) + 1;
                $heading = $sheet->getCell([$imageColumns[$photo], $headingRow]);
                $heading->setValueExplicit('Image '.$photo, DataType::TYPE_STRING);
                $sheet->duplicateStyle($sheet->getStyle([$imageColumns[$photo] - 1, $headingRow]), $heading->getCoordinate());
                $sheet->getColumnDimensionByColumn($imageColumns[$photo])->setWidth(40);
            }

            foreach ($rows as $row) {
                $cell = $sheet->getCell([$imageColumns[$photo], $row]);
                $cell->setValueExplicit($url, DataType::TYPE_STRING);

                if (! $csv) {
                    $cell->getHyperlink()->setUrl($url);
                }
            }
        }

        // Its evidence PDFs' links, on each of its findings' rows like the photos.
        $this->putDocumentLinks($sheet, $headingRow, $rows, $documentUrls, $lastHeadingColumn, $csv);

        $this->growFilters($sheet, $lastRow, $end);

        return $this->save($book, $initiative, $form, $file, $extension, $user);
    }

    // "Null" (as written) where the sheet writes a blank so, or null where it leaves blanks empty.
    private function blankText(Worksheet $sheet, int $headingRow, int $lastRow, array $columns): ?string
    {
        for ($row = $lastRow; $row > max($headingRow, $lastRow - self::BLANK_SAMPLE_ROWS); $row--) {
            foreach ($columns as $number) {
                $value = $sheet->getCell([$number, $row])->getValue();

                if (is_string($value) && strcasecmp(trim($value), 'null') === 0) {
                    return trim($value);
                }
            }
        }

        return null;
    }
}
