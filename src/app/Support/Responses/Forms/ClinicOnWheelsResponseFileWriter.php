<?php

namespace App\Support\Responses\Forms;

use App\Imports\Initiatives\HealthPopulation\ClinicOnWheelsResponseImport;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\User;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Writes a reply submitted on the Clinic on Wheels page into the department's latest response file. The visit's row
// is found by its Visit Timestamp and district, wherever it is in the sheet, and only its Department Response and Action Status
// are written; the rest of the row stays as the department typed it. A visit the latest sheet doesn't have goes at
// the end, looking like the rows above. The reply's PDFs go as links in Evidence PDF 1, Evidence PDF 2, … on its row.
// As with every reply, the written file must pass the same check as an upload, or nothing is changed.
class ClinicOnWheelsResponseFileWriter extends ResponseFileWriter
{
    private const CHANGED = ['department_response', 'action_status'];

    private const TIMESTAMP_FORMAT = 'yyyy-mm-dd hh:mm:ss';

    // Call it inside the reply's transaction; if that fails afterwards, call restore().
    public function writeReply(Initiative $initiative, ClinicOnWheelsResponseForm $form, object $reply, array $documentUrls, User $user): InitiativeFile
    {
        $fields = $form->import()->columnDefinitions();
        [$file, $book, $sheet, $headingRow, $columns, $extension, $csv] = $this->open($initiative, $form);

        [, $lastHeadingColumn] = $this->imageColumns($sheet, $headingRow);
        $lastRow = $this->lastDataRow($sheet, $headingRow, $columns);
        $timestamp = (string) $reply->{ClinicOnWheelsResponseImport::KEY};
        $key = ClinicOnWheelsResponseImport::key($timestamp, $reply->district);

        // The visit's row, as an upload reads the sheet.
        $row = null;
        foreach ($this->opened['rows'] ?? [] as $checked) {
            if (ClinicOnWheelsResponseImport::key($checked['values'][ClinicOnWheelsResponseImport::KEY], $checked['values']['district']) === $key) {
                $row = $checked['row'];
            }
        }

        $end = $lastRow;

        if ($row !== null) {
            foreach (self::CHANGED as $column) {
                if (isset($columns[$column]) && ! $this->same($fields[$column]['kind'], $this->valueAt($sheet, $columns[$column], $row), $reply->{$column} ?? null)) {
                    $this->put($sheet, $columns[$column], $row, $fields[$column]['kind'], $reply->{$column} ?? null, $csv);
                }
            }
        } else {
            $row = $end = $lastRow + 1;
            $this->styleLike($sheet, $lastRow > $headingRow ? $lastRow : null, $row, $lastHeadingColumn);

            foreach ($columns as $column => $number) {
                if ($column === ClinicOnWheelsResponseImport::KEY) {
                    $this->putTimestamp($sheet, $number, $row, substr($timestamp, 0, 19), $csv);
                } else {
                    $this->put($sheet, $number, $row, $fields[$column]['kind'], $reply->{$column} ?? null, $csv);
                }
            }
        }

        // Its evidence PDFs' links, on the same row.
        $this->putDocumentLinks($sheet, $headingRow, [$row], $documentUrls, $lastHeadingColumn, $csv);

        $this->growFilters($sheet, $lastRow, $end);

        return $this->save($book, $initiative, $form, $file, $extension, $user);
    }

    // The visit's Timestamp as the sheet has it: an Excel date and time, to the second.
    private function putTimestamp(Worksheet $sheet, int $column, int $row, string $timestamp, bool $csv): void
    {
        $cell = $sheet->getCell([$column, $row]);

        if ($csv) {
            $cell->setValueExplicit($timestamp, DataType::TYPE_STRING);

            return;
        }

        $cell->setValueExplicit(ExcelDate::PHPToExcel(Carbon::parse($timestamp)), DataType::TYPE_NUMERIC);
        $format = $cell->getStyle()->getNumberFormat();

        if (! ExcelDate::isDateTimeFormatCode((string) $format->getFormatCode())) {
            $format->setFormatCode(self::TIMESTAMP_FORMAT);
        }
    }
}
