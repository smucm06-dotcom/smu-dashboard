<?php

namespace App\Imports;

use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

// Reads the same rows as SpreadsheetReader, in half the time, for the files that grow large. The usual reader goes
// through every sheet once to find the largest and then reads it again; this one tells the data sheet by its first
// rows, and reads only that. When that doesn't settle it (no sheet, or more than one, looks like the data), it leaves
// the choice to the usual reader.
class LargeSpreadsheetReader extends SpreadsheetReader
{
    private const FIRST_ROWS = 10;

    public function readSheet(string $path, string $extension, int $maxRows, ?callable $isWanted = null): array
    {
        $sheet = $extension === 'xlsx' && $isWanted !== null ? $this->onlyWantedSheet($path, $isWanted) : null;

        if ($sheet === null) {
            return parent::readSheet($path, $extension, $maxRows, $isWanted);
        }

        return ['rows' => $this->rowsOf($path, $extension, $maxRows, $sheet['index']), 'sheet' => $sheet['name']];
    }

    // The one visible sheet whose first rows are what the caller looks for: its index, and its name when the file
    // has other sheets too.
    private function onlyWantedSheet(string $path, callable $isWanted): ?array
    {
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
        $wanted = [];
        $sheets = 0;

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                $first = [];

                foreach ($sheet->getRowIterator() as $number => $row) {
                    $values = array_map($this->cellValue(...), $row->cells);

                    if (array_filter($values, fn ($value) => $value !== null && $value !== '') !== []) {
                        $first[$number] = $values;
                    }

                    if (count($first) === self::FIRST_ROWS) {
                        break;
                    }
                }

                $sheets += $first === [] ? 0 : 1;

                if ($sheet->isVisible() && $first !== [] && $isWanted($first)) {
                    $wanted[] = ['index' => $sheet->getIndex(), 'name' => $sheet->getName()];
                }
            }
        } catch (Throwable) {
            return null; // The usual reader says what is wrong with the file.
        } finally {
            $reader->close();
        }

        return count($wanted) === 1 ? ['index' => $wanted[0]['index'], 'name' => $sheets > 1 ? $wanted[0]['name'] : null] : null;
    }
}
