<?php

namespace App\Support\Responses\Forms;

use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ReflectionProperty;
use RuntimeException;

// Writes a report submitted on the page (ReportResponseForm) into the department's latest response file, laid
// out as the department lays out its reports (Special Education): the report's own details (Sr, district,
// institute) once, in cells merged down its rows (or on every row, where the department writes them so: ECCE),
// and one item (an issue and its reply) per row, each with the
// report and reply dates. A report already in the file has its block of rows rewritten in place, with rows
// inserted or removed when the number of items changed, so the reports below move with it; a new report goes
// at the end. Its photos go as links in Image 1, Image 2, … on the report's first row. As with one-row replies,
// the written file must pass the same check as an upload, or nothing is changed.
class ReportResponseFileWriter extends ResponseFileWriter
{
    // The first row of the written report.
    private ?int $startRow = null;

    // $report: the report's own columns ([column => value], Sr null for a new report); $items: [[item column =>
    // value], …]; $dates: [report date column => Y-m-d, reply date column => Y-m-d]; $key: the report's key
    // (AppendingReportResponseImport::keyOfReport) when it is already saved, else null. Call it inside the
    // reply's transaction; if that fails afterwards, call restore().
    public function writeReport(Initiative $initiative, ReportResponseForm $form, array $report, array $items, array $dates, ?string $key, array $imageUrls, User $user, array $documentUrls = []): InitiativeFile
    {
        $import = $form->reportImport();
        $fields = $import->columnDefinitions();
        [$file, $book, $sheet, $headingRow, $columns, $extension, $csv] = $this->open($initiative, $form);

        [$imageColumns, $lastHeadingColumn] = $this->imageColumns($sheet, $headingRow);
        $lastRow = $this->lastDataRow($sheet, $headingRow, $columns);
        $lastColumn = max($lastHeadingColumn, ...array_values($imageColumns ?: [0]));
        $count = count($items);
        $typed = [];

        [$start, $end] = $key === null ? [null, null] : $this->blockOf($key, $sheet, $columns, $lastRow);

        if ($start === null) {
            // A new report: after the last one, looking like the rows above.
            $start = $lastRow + 1;
            $end = $start + $count - 1;

            for ($row = $start; $row <= $end; $row++) {
                $this->styleLike($sheet, $lastRow > $headingRow ? $lastRow : null, $row, $lastColumn);
            }

            $report[$this->columnOfKind($fields, 'sr')] ??= $this->nextSr($sheet, $headingRow, $lastRow, $columns, $fields);
        } else {
            // The cells as the department typed them, kept where the text stays the same (spaces, formatting).
            for ($row = $start; $row <= $end; $row++) {
                foreach ($columns as $column => $number) {
                    $typed[$row - $start][$column] = $sheet->getCell([$number, $row])->getValue();
                }
            }

            $this->unmergeRows($sheet, $start, $end);
            $had = $end - $start + 1;

            $this->overUsedColumns($sheet, $lastColumn, function () use ($sheet, $count, $had, $start, $end) {
                if ($count > $had) {
                    // New rows take the style of the report's last row.
                    $sheet->insertNewRowBefore($end + 1, $count - $had);
                } elseif ($count < $had) {
                    $sheet->removeRow($start + $count, $had - $count);
                }
            });

            $end = $start + $count - 1;
        }

        // The block is written afresh: nothing of the old rows is left in the response, photo or evidence PDF columns.
        $documentColumns = $this->documentColumns($sheet, $headingRow);

        for ($row = $start; $row <= $end; $row++) {
            foreach ([...array_values($columns), ...array_values($imageColumns), ...array_values($documentColumns)] as $number) {
                $sheet->getCell([$number, $row])->setValueExplicit(null, DataType::TYPE_NULL);
            }
        }

        foreach ($items as $index => $item) {
            $row = $start + $index;
            // The report's own details on its first row, or on every row where the department writes them so (ECCE).
            // Dates written once per report (mergedColumnNames()) are on its first row only.
            $rowDates = $index === 0 ? $dates : array_diff_key($dates, array_flip($import->mergedColumnNames()));
            $values = $item + $rowDates + ($index === 0 || $import->repeatsReportColumns() ? $report : []);

            foreach ($columns as $column => $number) {
                if (array_key_exists($column, $values)) {
                    $this->put($sheet, $number, $row, $fields[$column]['kind'], $values[$column], $csv);
                    $was = $typed[$index][$column] ?? null;

                    if ($fields[$column]['kind'] !== 'date' && (is_string($was) || $was instanceof RichText)
                        && trim((string) $was) !== '' && trim((string) $was) === trim((string) $values[$column])) {
                        $was instanceof RichText
                            ? $sheet->getCell([$number, $row])->setValue($was)
                            : $sheet->getCell([$number, $row])->setValueExplicit($was, DataType::TYPE_STRING);
                    }
                }
            }
        }

        // The report's own details are one cell down its rows, as in the department's file.
        if (! $csv && $count > 1 && ! $import->repeatsReportColumns()) {
            foreach ([...$import->reportColumnNames(), ...$import->mergedColumnNames()] as $column) {
                if (isset($columns[$column])) {
                    $sheet->mergeCells([$columns[$column], $start, $columns[$column], $end]);
                }
            }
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

            $cell = $sheet->getCell([$imageColumns[$photo], $start]);
            $cell->setValueExplicit($url, DataType::TYPE_STRING);

            if (! $csv) {
                $cell->getHyperlink()->setUrl($url);
            }
        }

        // Its evidence PDFs' links, also on the report's first row.
        $this->putDocumentLinks($sheet, $headingRow, [$start], $documentUrls, $lastHeadingColumn, $csv);

        $this->growFilters($sheet, $lastRow, max($lastRow, $end));
        $this->startRow = $start;

        $file = $this->save($book, $initiative, $form, $file, $extension, $user);

        if ($this->writtenReport() === null) {
            throw new RuntimeException('The written report was not read back from the response file.');
        }

        return $file;
    }

    // The written report as an upload of the file reads it: ['row', 'values', 'items', 'key', 'extra'].
    public function writtenReport(): ?array
    {
        foreach ($this->checked()['reports'] ?? [] as $report) {
            if ($report['row'] === $this->startRow) {
                return $report;
            }
        }

        return null;
    }

    // [first row, last row] of the report with this key in the latest file, as an upload reads the file; a
    // report runs until the next one starts (blank rows at its end left out). [null, null] if it isn't there.
    private function blockOf(string $key, Worksheet $sheet, array $columns, int $lastRow): array
    {
        $reports = $this->opened['reports'] ?? [];
        usort($reports, fn ($a, $b) => $a['row'] <=> $b['row']);

        foreach ($reports as $index => $report) {
            if (($report['key'] ?? null) !== $key) {
                continue;
            }

            $end = isset($reports[$index + 1]) ? $reports[$index + 1]['row'] - 1 : $lastRow;

            $last = $this->lastFilledRow($sheet, $columns, $report['row'], $end);

            // A cell merged down the report's last, empty-looking rows still belongs to it.
            foreach (array_keys($sheet->getMergeCells()) as $range) {
                [[, $first], [, $through]] = Coordinate::rangeBoundaries($range);

                if ($first >= $report['row'] && $first <= $last && $through > $last && $through <= $end) {
                    $last = $through;
                }
            }

            return [$report['row'], $last];
        }

        return [null, null];
    }

    // The last row from $from to $to with anything in the response's columns.
    private function lastFilledRow(Worksheet $sheet, array $columns, int $from, int $to): int
    {
        for ($row = $to; $row > $from; $row--) {
            foreach ($columns as $number) {
                $value = $sheet->getCell([$number, $row])->getValue();

                if ($value !== null && trim((string) $value) !== '') {
                    return $row;
                }
            }
        }

        return $from;
    }

    // Runs $change (rows inserted or removed) over the columns that hold something only. Some sheets format every
    // column out to Excel's last (XFD) in one go, as Special Education's does from column H; the spreadsheet
    // library then counts all 16,384 columns as in use and walks every one for each row, running out of memory.
    // The empty columns keep their formatting: only the library's count of them is set aside for the change.
    private function overUsedColumns(Worksheet $sheet, int $lastColumn, callable $change): void
    {
        $lastColumn = max($lastColumn, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()));

        if (! property_exists($sheet, 'cachedHighestColumn')) {
            $change();

            return;
        }

        $counted = new ReflectionProperty($sheet, 'cachedHighestColumn');
        $highest = $counted->getValue($sheet);

        if ($highest > $lastColumn) {
            $counted->setValue($sheet, $lastColumn);
        }

        try {
            $change();
        } finally {
            $counted->setValue($sheet, max($highest, $counted->getValue($sheet)));
        }
    }

    // Merged cells over any of these rows are split back into single cells; the value stays in the first one.
    private function unmergeRows(Worksheet $sheet, int $start, int $end): void
    {
        foreach (array_keys($sheet->getMergeCells()) as $range) {
            [[, $first], [, $last]] = Coordinate::rangeBoundaries($range);

            if ($first <= $end && $last >= $start) {
                if ($first < $start || $last > $end) {
                    throw new RuntimeException('Cells merged across the report and its neighbours ('.$range.').');
                }

                $sheet->unmergeCells($range);
            }
        }
    }

    // The next Sr. after the highest in the file.
    private function nextSr(Worksheet $sheet, int $headingRow, int $lastRow, array $columns, array $fields): int
    {
        $column = $columns[$this->columnOfKind($fields, 'sr')] ?? null;
        $highest = 0;

        for ($row = $headingRow + 1; $column !== null && $row <= $lastRow; $row++) {
            $highest = max($highest, (int) ($this->digits($sheet->getCell([$column, $row])->getValue()) ?? 0));
        }

        return $highest + 1;
    }

    private function columnOfKind(array $fields, string $kind): ?string
    {
        foreach ($fields as $column => $field) {
            if ($field['kind'] === $kind) {
                return $column;
            }
        }

        return null;
    }
}
