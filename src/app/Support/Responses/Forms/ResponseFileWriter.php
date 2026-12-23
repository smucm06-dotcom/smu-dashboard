<?php

namespace App\Support\Responses\Forms;

use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\User;
use App\Support\Responses\LatestResponseFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Throwable;
use ZipArchive;

// Writes a reply submitted on the page (Submit response) into the department's response file, the latest one
// uploaded: a new reply becomes a new row at the end, styled like the row above it; a reply already in the
// file has its row updated. Its photos go in Image 1, Image 2, … columns as links, added when needed.
// The written file must pass the same check as an upload, or nothing is changed.
class ResponseFileWriter
{
    protected const DATE_FORMAT = 'dd-mmm-yyyy';

    protected ?string $before = null;

    protected ?string $createdPath = null;

    protected ?InitiativeFile $file = null;

    // The written file as an upload reads it (AppendingResponseImport::check()).
    protected ?array $checked = null;

    // The latest file as it was opened, as an upload reads it; null when there was none.
    protected ?array $opened = null;

    // $reply is the saved reply's row; $imageUrls its photos' links and $documentUrls its evidence PDFs' links, in
    // order. Returns the file written to. Call it inside the reply's transaction; if that fails afterwards, call restore().
    public function write(Initiative $initiative, ResponseForm $form, object $reply, array $imageUrls, User $user, array $documentUrls = []): InitiativeFile
    {
        $import = $form->import();
        $fields = $import->columnDefinitions();
        [$file, $book, $sheet, $headingRow, $columns, $extension, $csv] = $this->open($initiative, $form);

        // [photo number => sheet column number], and the last column with a heading.
        [$imageColumns, $lastHeadingColumn] = $this->imageColumns($sheet, $headingRow);
        $lastRow = $this->lastDataRow($sheet, $headingRow, $columns);
        $row = $this->rowOf($sheet, $headingRow, $lastRow, $columns, $fields, $import->keyDateColumn(), $reply);

        if ($row === null) {
            $row = $lastRow + 1;
            $this->styleLike($sheet, $lastRow > $headingRow ? $lastRow : null, $row, max($lastHeadingColumn, ...array_values($imageColumns ?: [0])));
        }

        // A cell merged across several replies' rows (School Meal's shared observations) is shared only while
        // this reply says the same; otherwise this row gets cells of its own and the others keep the shared one.
        $shared = $csv ? [] : $this->separate($sheet, $row, $columns, $fields, $reply);

        foreach ($columns as $column => $number) {
            if (! isset($shared[$number])) {
                $this->put($sheet, $number, $row, $fields[$column]['kind'], $reply->{$column} ?? null, $csv);
            }
        }

        // Image columns for as many photos as the reply has, added after the last heading when needed.
        foreach (array_values($imageUrls) as $index => $url) {
            $photo = $index + 1;

            if (! isset($imageColumns[$photo])) {
                $imageColumns[$photo] = $lastHeadingColumn = max($lastHeadingColumn, ...array_values($imageColumns ?: [0])) + 1;
                $heading = $sheet->getCell([$imageColumns[$photo], $headingRow]);
                $heading->setValueExplicit('Image '.$photo, DataType::TYPE_STRING);
                $sheet->duplicateStyle($sheet->getStyle([$imageColumns[$photo] - 1, $headingRow]), $heading->getCoordinate());
                $sheet->getColumnDimensionByColumn($imageColumns[$photo])->setWidth(40);
            }

            $cell = $sheet->getCell([$imageColumns[$photo], $row]);
            $cell->setValueExplicit($url, DataType::TYPE_STRING);

            if (! $csv) {
                $cell->getHyperlink()->setUrl($url);
            }
        }

        // Evidence PDF columns for its PDFs, the same way.
        $this->putDocumentLinks($sheet, $headingRow, [$row], $documentUrls, $lastHeadingColumn, $csv);

        $this->growFilters($sheet, $lastRow, $row);

        return $this->save($book, $initiative, $form, $file, $extension, $user);
    }

    // The latest response file, opened, with the sheet, heading row and columns an upload of it reads; a new
    // sheet with the headings when there is none yet. [file or null, book, sheet, heading row,
    // [table column => sheet column number], extension, csv].
    protected function open(Initiative $initiative, ResponseForm $form): array
    {
        $import = $form->import();
        $fields = $import->columnDefinitions();
        // The latest CSV or Excel response file: a PDF letter uploaded after it is not a response sheet.
        $file = LatestResponseFile::of($initiative);

        $disk = Storage::disk('local');
        $extension = $file === null ? 'xlsx' : strtolower(pathinfo($file->stored_path, PATHINFO_EXTENSION));
        $csv = $extension === 'csv';

        if ($file !== null && ! $disk->exists($file->stored_path)) {
            throw new RuntimeException('The latest response file is missing from storage.');
        }

        // [table column => sheet column number].
        $columns = [];

        if ($file === null) {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet();
            $column = 1;

            foreach ($fields as $name => $field) {
                $columns[$name] = $column;
                $sheet->getCell([$column++, 1])->setValueExplicit($field['heading'], DataType::TYPE_STRING);
            }

            $sheet->getStyle([1, 1, $column - 1, 1])->getFont()->setBold(true);
            $headingRow = 1;
        } else {
            // The file is read the way an upload reads it, so the sheet, heading row and columns are the ones the
            // upload uses, including a file's own quirks (such as PSRP Phase 2's swapped headings).
            $checked = $import->check($disk->path($file->stored_path), $extension);
            $layout = $import->layout();
            $this->opened = $checked;

            if (isset($checked['failure']) || $layout === null) {
                throw new RuntimeException('The latest response file does not upload cleanly: '.($checked['failure'] ?? 'no layout'));
            }

            $book = IOFactory::createReader($csv ? 'Csv' : 'Xlsx')->load($disk->path($file->stored_path));
            $sheet = $layout['sheet'] === null ? $book->getSheet(0) : $book->getSheetByName($layout['sheet']);

            if ($sheet === null) {
                throw new RuntimeException('The response sheet was not found in the latest response file.');
            }

            $headingRow = $layout['headingRow'];
            $columns = $layout['columns'];
        }

        return [$file, $book, $sheet, $headingRow, $columns, $extension, $csv];
    }

    // Saves the book over the latest response file (or as the first one), only once it passes the same check
    // as an upload. Returns the file.
    protected function save(Spreadsheet $book, Initiative $initiative, ResponseForm $form, ?InitiativeFile $file, string $extension, User $user): InitiativeFile
    {
        $import = $form->import();
        $csv = $extension === 'csv';
        $disk = Storage::disk('local');

        $base = (string) tempnam(sys_get_temp_dir(), 'response');
        $temp = $base.'.'.$extension;

        try {
            $writer = IOFactory::createWriter($book, $csv ? 'Csv' : 'Xlsx');

            if (! $csv) {
                $writer->setPreCalculateFormulas(false);
            }

            // Each sheet's real size, for compactColumns().
            $sizes = $csv ? [] : array_map(
                fn (Worksheet $sheet) => 'A1:'.$sheet->getHighestDataColumn().max(1, $sheet->getHighestRow()),
                $book->getAllSheets()
            );

            $writer->save($temp);
            $book->disconnectWorksheets();

            if (! $csv) {
                $this->compactColumns($temp, $sizes);
            }

            // The file must still upload cleanly, as the department's next upload will start from it.
            $checked = $import->check($temp, $extension);

            if (isset($checked['failure'])) {
                throw new RuntimeException('The response file would no longer upload: '.$checked['failure'].' '.json_encode(array_slice($checked['problems'] ?? [], 0, 3)));
            }

            $this->checked = $checked;

            if ($file === null) {
                $path = 'initiatives/'.$initiative->id.'/'.InitiativeFile::TYPE_DEPARTMENT_RESPONSE.'/'.Str::random(40).'.xlsx';
                $disk->put($path, (string) file_get_contents($temp));
                $this->createdPath = $path;

                $file = InitiativeFile::create([
                    'initiative_id' => $initiative->id,
                    'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
                    'original_name' => $import->fileName().'.xlsx',
                    'stored_path' => $path,
                    'row_count' => count($checked['rows']),
                    'uploaded_by' => $user->id,
                ]);
            } else {
                $this->before = $disk->get($file->stored_path);
                $this->file = $file;
                $disk->put($file->stored_path, (string) file_get_contents($temp));
                $file->update(['row_count' => count($checked['rows'])]);
            }
        } finally {
            @unlink($temp);
            @unlink($base);
        }

        return $file;
    }

    // A sheet formatted out to Excel's last column (XFD) in one go, as Special Education's is from column H, is
    // saved by the spreadsheet library as 16,384 separate column entries and a size of A1:XFD; reading it back
    // then goes through every one of those columns on every row (35 seconds instead of under one). The written
    // file gets its column formatting back as the blocks Excel had (same widths and styles) and its real size.
    private function compactColumns(string $path, array $sizes): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return;
        }

        foreach (array_values($sizes) as $index => $size) {
            $name = 'xl/worksheets/sheet'.($index + 1).'.xml';
            $xml = $zip->getFromName($name);

            if ($xml === false) {
                continue;
            }

            // Found by position: a pattern over a sheet this size can give up and return nothing.
            $compact = $xml;
            $open = strpos($compact, '<cols>');
            $close = $open === false ? false : strpos($compact, '</cols>', $open);

            if ($open !== false && $close !== false) {
                $inside = substr($compact, $open + 6, $close - $open - 6);
                $compact = substr($compact, 0, $open + 6).$this->joinColumns($inside).substr($compact, $close);
            }

            $at = strpos($compact, '<dimension ref="');
            $end = $at === false ? false : strpos($compact, '"/>', $at + 16);

            if ($at !== false && $end !== false && $end - $at < 40) {
                $compact = substr($compact, 0, $at + 16).$size.substr($compact, $end);
            }

            if ($compact !== $xml && str_contains($compact, '</sheetData>')) {
                $zip->addFromString($name, $compact);
            }
        }

        $zip->close();
    }

    // Side-by-side <col> entries alike in all but their place become one entry over them all.
    private function joinColumns(string $columns): string
    {
        // Anything other than plain column entries is left as it is.
        $found = preg_match_all('#<col ([^>]*?)/>#', $columns, $matches);
        $entries = preg_replace('#\s+#', '', implode('', $matches[0] ?? []));
        $all = preg_replace('#\s+#', '', $columns);

        if (! $found || $entries === null || $all === null || $entries !== $all) {
            return $columns;
        }

        $joined = [];

        foreach ($matches[1] as $attributes) {
            if (preg_match('#\bmin="(\d+)"#', $attributes, $min) !== 1 || preg_match('#\bmax="(\d+)"#', $attributes, $max) !== 1) {
                return $columns;
            }

            $rest = trim((string) preg_replace(['#\b(min|max)="\d+"#', '#\s+#'], ['', ' '], $attributes));
            $last = array_key_last($joined);

            if ($last !== null && $joined[$last]['rest'] === $rest && $joined[$last]['max'] + 1 === (int) $min[1]) {
                $joined[$last]['max'] = (int) $max[1];
            } else {
                $joined[] = ['min' => (int) $min[1], 'max' => (int) $max[1], 'rest' => $rest];
            }
        }

        return implode('', array_map(fn ($column) => '<col min="'.$column['min'].'" max="'.$column['max'].'"'.($column['rest'] === '' ? '' : ' '.$column['rest']).'/>', $joined));
    }

    // The file just written, as an upload reads it.
    public function checked(): array
    {
        return $this->checked ?? throw new RuntimeException('Nothing was written.');
    }

    // Puts the file back as it was, when the reply could not be saved after all.
    public function restore(): void
    {
        try {
            if ($this->createdPath !== null) {
                Storage::disk('local')->delete($this->createdPath);
            }

            if ($this->file !== null && $this->before !== null) {
                Storage::disk('local')->put($this->file->stored_path, $this->before);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function imageColumns(Worksheet $sheet, int $headingRow): array
    {
        $images = [];
        $last = 0;

        // Only the cells that are there: walking every column would create an empty cell in each, up to column XFD
        // in a sheet formatted out that far (Special Education's), and make every row that wide.
        $cells = $sheet->getRowIterator($headingRow, $headingRow)->current()->getCellIterator();
        $cells->setIterateOnlyExistingCells(true);

        foreach ($cells as $cell) {
            $text = $this->normalize((string) $cell->getValue());

            if ($text === '') {
                continue;
            }

            $number = Coordinate::columnIndexFromString($cell->getColumn());
            $last = max($last, $number);

            if (preg_match('/^image (\d+)$/', $text, $match) === 1) {
                $images[(int) $match[1]] = $number;
            }
        }

        return [$images, $last];
    }

    // The evidence PDFs' link columns: [PDF number => sheet column number] for "Evidence PDF 1", "Evidence PDF 2", …
    protected function documentColumns(Worksheet $sheet, int $headingRow): array
    {
        $documents = [];
        $pattern = '/^'.preg_quote(strtolower(ResponseEvidence::HEADING), '/').' (\d+)$/';

        // Only the cells that are there, as in imageColumns().
        $cells = $sheet->getRowIterator($headingRow, $headingRow)->current()->getCellIterator();
        $cells->setIterateOnlyExistingCells(true);

        foreach ($cells as $cell) {
            if (preg_match($pattern, $this->normalize((string) $cell->getValue()), $match) === 1) {
                $documents[(int) $match[1]] = Coordinate::columnIndexFromString($cell->getColumn());
            }
        }

        return $documents;
    }

    // Writes the evidence PDFs' links on the given rows, in Evidence PDF 1, Evidence PDF 2, … columns, adding a
    // column after the last heading when the sheet has none for a PDF yet. Returns the last heading column.
    protected function putDocumentLinks(Worksheet $sheet, int $headingRow, array $rows, array $urls, int $lastHeadingColumn, bool $csv): int
    {
        $documentColumns = $this->documentColumns($sheet, $headingRow);

        foreach (array_values($urls) as $index => $url) {
            $number = $index + 1;

            if (! isset($documentColumns[$number])) {
                $documentColumns[$number] = $lastHeadingColumn = $lastHeadingColumn + 1;
                $heading = $sheet->getCell([$documentColumns[$number], $headingRow]);
                $heading->setValueExplicit(ResponseEvidence::HEADING.' '.$number, DataType::TYPE_STRING);
                $sheet->duplicateStyle($sheet->getStyle([$documentColumns[$number] - 1, $headingRow]), $heading->getCoordinate());
                $sheet->getColumnDimensionByColumn($documentColumns[$number])->setWidth(40);
            }

            foreach ($rows as $row) {
                $cell = $sheet->getCell([$documentColumns[$number], $row]);
                $cell->setValueExplicit($url, DataType::TYPE_STRING);

                if (! $csv) {
                    $cell->getHyperlink()->setUrl($url);
                }
            }
        }

        return $lastHeadingColumn;
    }

    // The last row with anything in the response's columns (Excel often counts empty, formatted rows too).
    protected function lastDataRow(Worksheet $sheet, int $headingRow, array $columns): int
    {
        for ($row = $sheet->getHighestDataRow(); $row > $headingRow; $row--) {
            foreach ($columns as $number) {
                $value = $sheet->getCell([$number, $row])->getValue();

                if ($value !== null && trim((string) $value) !== '') {
                    return $row;
                }
            }
        }

        return $headingRow;
    }

    // The reply's row in the file: the same Sr. and EMIS code, or else the same EMIS code and report date.
    protected function rowOf(Worksheet $sheet, int $headingRow, int $lastRow, array $columns, array $fields, string $dateColumn, object $reply): ?int
    {
        $kinds = [];

        foreach ($fields as $column => $field) {
            $kinds[$field['kind']] ??= $column;
        }

        $srColumn = $kinds['sr'] ?? null;
        $emisColumn = $kinds['emis'];
        $emis = (string) $reply->{$emisColumn};
        $sr = $srColumn !== null && $reply->{$srColumn} !== null ? (int) $reply->{$srColumn} : null;
        $date = $reply->{$dateColumn} !== null ? substr((string) $reply->{$dateColumn}, 0, 10) : null;
        $byDate = null;

        for ($row = $headingRow + 1; $row <= $lastRow; $row++) {
            if ($this->digits($this->valueAt($sheet, $columns[$emisColumn], $row)) !== $emis) {
                continue;
            }

            if ($sr !== null && $this->digits($sheet->getCell([$columns[$srColumn], $row])->getValue()) === (string) $sr) {
                return $row;
            }

            if ($byDate === null && $date !== null && $this->dateOf($this->valueAt($sheet, $columns[$dateColumn], $row)) === $date) {
                $byDate = $row;
            }
        }

        return $byDate;
    }

    // Takes the row out of merged cells holding a different value from the reply's: the rows above and below
    // keep the value, merged among themselves where there are several. Returns [sheet column number => true]
    // for the reply's columns still merged with other rows because the reply says the same; those are left as
    // they are.
    protected function separate(Worksheet $sheet, int $row, array $columns, array $fields, object $reply): array
    {
        $kindOf = [];
        $valueOf = [];

        foreach ($columns as $column => $number) {
            $kindOf[$number] = $fields[$column]['kind'];
            $valueOf[$number] = $reply->{$column} ?? null;
        }

        $shared = [];

        foreach (array_keys($sheet->getMergeCells()) as $range) {
            [[$firstColumn, $firstRow], [$lastColumn, $lastRow]] = Coordinate::rangeBoundaries($range);
            $written = array_filter(array_keys($kindOf), fn ($number) => $number >= $firstColumn && $number <= $lastColumn);

            if ($row < $firstRow || $row > $lastRow || $written === []) {
                continue;
            }

            $anchor = $sheet->getCell([$firstColumn, $firstRow]);
            $value = $anchor->getValue();

            if ($firstRow < $lastRow && $firstColumn === $lastColumn && $this->same($kindOf[$firstColumn], $value, $valueOf[$firstColumn])) {
                $shared[$firstColumn] = true;

                continue;
            }

            $type = $anchor->getDataType();
            $sheet->unmergeCells($range);

            // The rows below get the value in their own first cell (the rows above still have it in theirs).
            if ($row < $lastRow) {
                $sheet->getCell([$firstColumn, $row + 1])->setValueExplicit($value, $type);
            }

            foreach ([[$firstRow, $row - 1], [$row + 1, $lastRow]] as [$from, $to]) {
                if ($from <= $to && ($from < $to || $firstColumn < $lastColumn)) {
                    $sheet->mergeCells([$firstColumn, $from, $lastColumn, $to]);
                }
            }

            // Columns of the range the reply doesn't write keep the value in this row too.
            for ($column = $firstColumn; $column <= $lastColumn; $column++) {
                if (! isset($kindOf[$column])) {
                    $sheet->getCell([$column, $row])->setValueExplicit($value, $type);
                }
            }
        }

        return $shared;
    }

    // Whether a cell's value is the reply's value, as the upload would read it.
    protected function same(string $kind, mixed $cell, mixed $value): bool
    {
        if ($cell instanceof RichText) {
            $cell = $cell->getPlainText();
        }

        $text = $value === null ? '' : trim((string) $value);

        return match ($kind) {
            'date' => $text !== '' && $this->dateOf($cell) === substr($text, 0, 10),
            'sr', 'emis' => $this->digits($cell) === ($this->digits($text) ?? ''),
            default => $this->spaced((string) $cell) === $this->spaced($text),
        };
    }

    protected function spaced(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    // A cell's value, or the value of the merged cell it is part of.
    protected function valueAt(Worksheet $sheet, int $column, int $row): mixed
    {
        $cell = $sheet->getCell([$column, $row]);
        $range = $cell->getMergeRange();

        if ($range !== false && $range !== '') {
            [[$firstColumn, $firstRow]] = Coordinate::rangeBoundaries($range);

            return $sheet->getCell([$firstColumn, $firstRow])->getValue();
        }

        return $cell->getValue();
    }

    protected function put(Worksheet $sheet, int $column, int $row, string $kind, mixed $value, bool $csv): void
    {
        $cell = $sheet->getCell([$column, $row]);
        $text = $value === null ? '' : trim((string) $value);

        if ($text === '') {
            $cell->setValueExplicit(null, DataType::TYPE_NULL);

            return;
        }

        if ($kind === 'date') {
            $date = Carbon::parse(substr($text, 0, 10));

            if ($csv) {
                $cell->setValueExplicit($date->format('d-m-Y'), DataType::TYPE_STRING);

                return;
            }

            $cell->setValueExplicit(ExcelDate::PHPToExcel($date->copy()->startOfDay()), DataType::TYPE_NUMERIC);
            $format = $cell->getStyle()->getNumberFormat();

            if (! ExcelDate::isDateTimeFormatCode((string) $format->getFormatCode())) {
                $format->setFormatCode(self::DATE_FORMAT);
            }

            return;
        }

        // Sr. and EMIS codes as numbers, as the department's file has them (up to 15 digits stay exact).
        if (in_array($kind, ['sr', 'emis'], true) && preg_match('/^\d{1,15}$/', $text) === 1 && ! $csv) {
            $cell->setValueExplicit((int) $text, DataType::TYPE_NUMERIC);

            return;
        }

        $cell->setValueExplicit($text, DataType::TYPE_STRING);
    }

    // A new row looks like the one above it: borders, fonts, wrapping, number and date formats, height.
    protected function styleLike(Worksheet $sheet, ?int $from, int $to, int $lastColumn): void
    {
        if ($from === null) {
            return;
        }

        for ($column = 1; $column <= $lastColumn; $column++) {
            $sheet->duplicateStyle($sheet->getStyle([$column, $from]), Coordinate::stringFromColumnIndex($column).$to);
        }

        $height = $sheet->getRowDimension($from)->getRowHeight();

        if ($height > 0) {
            $sheet->getRowDimension($to)->setRowHeight($height);
        }
    }

    // A filter or table that ended at the last row now takes in the new one.
    protected function growFilters(Worksheet $sheet, int $lastRow, int $row): void
    {
        if ($row <= $lastRow) {
            return;
        }

        $filter = $sheet->getAutoFilter()->getRange();

        if ($filter !== '' && preg_match('/^([A-Z]+)(\d+):([A-Z]+)'.$lastRow.'$/', $filter, $match) === 1) {
            $sheet->setAutoFilter($match[1].$match[2].':'.$match[3].$row);
        }

        foreach ($sheet->getTableCollection() as $table) {
            if (preg_match('/^([A-Z]+)(\d+):([A-Z]+)'.$lastRow.'$/', $table->getRange(), $match) === 1) {
                $table->setRange($match[1].$match[2].':'.$match[3].$row);
            }
        }
    }

    protected function digits(mixed $value): ?string
    {
        if (is_float($value) && floor($value) === $value) {
            return (string) (int) $value;
        }

        $text = trim((string) $value);

        return preg_match('/^\d+$/', $text) === 1 ? ltrim($text, '0') === '' ? '0' : $text : null;
    }

    // A date cell as Y-m-d: an Excel date, or text written day first (12.11.2026, 12-Nov-2026, 12/11/2026).
    protected function dateOf(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return ExcelDate::excelToDateTimeObject($value)->format('Y-m-d');
        }

        $text = trim((string) $value);

        foreach (['d.m.Y', 'd-m-Y', 'd/m/Y', 'd-M-Y', 'd-M-y', 'Y-m-d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $text);

                if ($date !== null && $date->format($format) === $text) {
                    return $date->format('Y-m-d');
                }
            } catch (Throwable) {
                // Not this format.
            }
        }

        return null;
    }

    protected function normalize(string $heading): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($heading)));
    }
}
