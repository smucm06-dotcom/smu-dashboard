<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Models\Initiatives\SchoolEducation\SpokenEnglishVisit;
use InvalidArgumentException;

// Our visit file for the Spoken English Programme (Sheet1; its "Code Lookup" sheet is only the file's own lookup).
// Reading, checking and saving work as for the other visit files: every row is checked first, and one bad row means
// nothing is saved. Every column is kept as written; the Visit Date may be blank. A school listed more than once keeps
// every row: rows of the same school code are numbered 1, 2, … (entry), in the order of their values, so a re-uploaded
// file updates the same rows. The page counts each school once.
class SpokenEnglishVisitImport extends PsrpVisitImport
{
    // Each column's label is also its heading in the records table's CSV download, so that file can be uploaded
    // again. The visit file's own headings are listed with it.
    private const COLUMNS = [
        'source_sr' => ['label' => 'Sr.', 'type' => 'integer', 'headings' => ['sr', 'sr no', 's no', 'serial no']],
        'district' => ['label' => 'District', 'type' => 'spoken_english_district', 'max' => 100, 'headings' => ['district name']],
        'tehsil' => ['label' => 'Tehsil', 'type' => 'text', 'max' => 100, 'headings' => ['tehsil name']],
        'school_name' => ['label' => 'School Name', 'type' => 'text', 'max' => 255, 'headings' => ['name of school']],
        'training_organization' => ['label' => 'Training Organization', 'type' => 'text', 'max' => 255, 'headings' => ['training organisation', 'organization', 'organisation']],
        'school_code' => ['label' => 'Code', 'type' => 'code', 'required' => true, 'max' => 30, 'headings' => ['school code']],
        'training_sessions_completed' => ['label' => 'Total Training Sessions Completed', 'type' => 'integer', 'headings' => ['training sessions completed', 'sessions completed']],
        'registered_students' => ['label' => 'Registered Students', 'type' => 'integer', 'headings' => ['registerd students']],
        'present_students' => ['label' => 'Present Students', 'type' => 'integer', 'headings' => []],
        // Its heading reads the same as Present Students without the "%" sign: see findHeader().
        'present_students_share' => ['label' => '% Present Students', 'type' => 'spoken_english_share', 'max' => 50, 'headings' => ['present students share', 'percent present students']],
        'average_score' => ['label' => 'Average Score obtained', 'type' => 'spoken_english_score', 'max' => 50, 'headings' => ['average score']],
        'latitude' => ['label' => 'Latitude', 'type' => 'decimal', 'limit' => 90, 'blanks' => self::NO_LOCATION_VALUES, 'headings' => ['lat']],
        'longitude' => ['label' => 'Longitude', 'type' => 'decimal', 'limit' => 180, 'blanks' => self::NO_LOCATION_VALUES, 'headings' => ['long', 'lng', 'lon']],
        'visited_at' => ['label' => 'Visit Date', 'type' => 'date', 'headings' => ['date of visit']],
    ];

    // Without these, a sheet is not the visit file (the "Code Lookup" sheet has a school code too).
    private const NEEDED = ['school_code', 'registered_students', 'present_students', 'average_score'];

    // The largest figure the table keeps in the share and score columns.
    private const MAX_FIGURE = 999999;

    protected function columns(): array
    {
        return self::COLUMNS;
    }

    protected function model(): string
    {
        return SpokenEnglishVisit::class;
    }

    protected function keyColumns(): array
    {
        return ['school_code', 'entry'];
    }

    protected function repeatColumn(): ?string
    {
        return 'entry';
    }

    // A school's rows are numbered by visit date (undated after dated), so a later visit added to the file becomes the
    // school's next row and leaves the earlier ones as they were; then by their values. Sr is only the row's place in
    // the file: a row added in between doesn't renumber the others. Rows alike in both keep their order in the file.
    protected function repeatOrder(array $record): string
    {
        $date = $record['visited_at'] ?? null;
        unset($record['source_sr']);

        return ($date === null ? '1' : '0'.$date)."\x1F".implode("\x1F", $record);
    }

    protected function headingsNotFoundMessage(): string
    {
        return 'The column headings could not be found. The file needs the Code, Registerd Students, Present Students and Average Score obtained columns.';
    }

    // "% Present Students" is the share present; "Present Students" without the "%" is the count. Both read the same
    // once punctuation is left out, as headings are compared, so the "%" heading is told apart here.
    protected function findHeader(array $rows): ?array
    {
        $header = parent::findHeader($rows);

        if ($header === null) {
            return null;
        }

        $columns = $header['columns'];
        $ignored = $header['ignored'];
        $headings = $rows[$header['number']] ?? [];

        // Both headings are taken back, then each given its column by the "%" sign.
        foreach ($headings as $index => $heading) {
            if (is_string($heading) && $this->plain($heading) === 'present students') {
                if (isset($columns[$index])) {
                    unset($columns[$index]);
                } else {
                    $ignored = $this->without($ignored, $heading);
                }
            }
        }

        foreach ($headings as $index => $heading) {
            if (! is_string($heading) || $this->plain($heading) !== 'present students') {
                continue;
            }

            $column = $this->isShareHeading($heading) ? 'present_students_share' : 'present_students';

            // A second column with the same heading is left out, as with any other heading.
            if (in_array($column, $columns, true)) {
                $ignored[] = $heading;
            } else {
                $columns[$index] = $column;
            }
        }

        if (array_diff(self::NEEDED, $columns) !== []) {
            return null;
        }

        ksort($columns);

        return ['number' => $header['number'], 'columns' => $columns, 'ignored' => array_values($ignored)];
    }

    protected function parse(mixed $value, array $column, ?string $dateOrder): ?string
    {
        // The records table's CSV download puts an apostrophe before text starting with = + - or @, so
        // spreadsheets don't run it as a formula. Uploading that file again gives the text back as it was.
        if ($column['type'] === 'text' && is_string($value) && preg_match('/^\'[=+\-@]/', $value) === 1) {
            $value = substr($value, 1);
        }

        $parsed = parent::parse($value, $column, $dateOrder);

        if ($parsed === null) {
            return null;
        }

        return match ($column['type']) {
            'spoken_english_district' => SpokenEnglishNames::district($parsed),
            // A share written as a percentage (39.24%) is the same as the fraction (0.3924).
            'spoken_english_share' => $this->figure(str_ends_with(trim($parsed), '%') ? rtrim(trim($parsed), '% ') : $parsed, str_ends_with(trim($parsed), '%') ? 100 : 1),
            'spoken_english_score' => $this->figure($parsed, 1),
            default => $parsed,
        };
    }

    // A figure as the table keeps it, to 8 places, so a re-uploaded file compares equal.
    private function figure(string $text, int $divideBy): string
    {
        $number = str_replace(',', '', trim($text));

        if (! is_numeric($number) || (float) $number < 0 || (float) $number / $divideBy > self::MAX_FIGURE) {
            throw new InvalidArgumentException('Must be a number, 0 or more, such as 7.5.');
        }

        return number_format((float) $number / $divideBy, 8, '.', '');
    }

    private function isShareHeading(string $heading): bool
    {
        return str_contains($heading, '%') && $this->plain($heading) === 'present students';
    }

    private function plain(string $heading): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($heading)));
    }

    // The ignored headings, without one of this heading.
    private function without(array $ignored, string $heading): array
    {
        $at = array_search($heading, $ignored, true);

        if ($at !== false) {
            unset($ignored[$at]);
        }

        return $ignored;
    }

    // The labels, for the records table: its columns and CSV headings are the same, so that file can be uploaded again.
    public static function labels(): array
    {
        return array_map(fn ($column) => $column['label'], self::COLUMNS);
    }
}
