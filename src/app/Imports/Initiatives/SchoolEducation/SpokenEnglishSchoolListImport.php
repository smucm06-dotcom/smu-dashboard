<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\InitiativeFileImport;
use App\Imports\ReadsHeadedSheet;
use App\Imports\SpreadsheetReader;
use App\Models\InitiativeFile;
use App\Models\Initiatives\SchoolEducation\SpokenEnglishSchool;
use RuntimeException;

// The department's list of the schools in the Spoken English Programme. Every column is kept, as written, except the
// district, saved in one spelling (SpokenEnglishNames) so the page's districts and filter match. A map location is
// kept only when both numbers are inside Punjab.
class SpokenEnglishSchoolListImport implements InitiativeFileImport
{
    use ReadsHeadedSheet;

    private const MAX_ROWS = 100000;

    private const COLUMNS = [
        'source_sr' => ['sr no', 'sr', 's no', 'sno', 'serial no'],
        'division' => ['division'],
        'district' => ['district', 'district name'],
        'tehsil' => ['tehsil', 'tehsil name'],
        'organization' => ['organization', 'organisation', 'training organization', 'training organisation', 'firm'],
        'school_code' => ['school code', 'code'],
        'school_name' => ['school name', 'name of school'],
        'latitude' => ['latitude', 'lat'],
        'longitude' => ['longitude', 'long', 'lng', 'lon'],
    ];

    public function __construct(private SpreadsheetReader $reader) {}

    public function prepare(string $path, string $extension): array
    {
        $sheet = $this->readHeadedSheet($this->reader, $path, $extension, self::COLUMNS, ['school_code', 'school_name'], self::MAX_ROWS);

        $rows = [];

        foreach ($sheet['rows'] as $row) {
            $code = $this->schoolCode($row['school_code'] ?? null);

            // A row with no usable code, such as a title or total line, is not a school.
            // A code listed twice is the same school, kept once.
            if ($code === null || isset($rows[$code])) {
                continue;
            }

            $latitude = $this->coordinate($row['latitude'] ?? null, 27.7, 34.1);
            $longitude = $this->coordinate($row['longitude'] ?? null, 69.3, 75.5);
            $located = $latitude !== null && $longitude !== null;

            $rows[$code] = [
                'school_code' => $code,
                'source_sr' => $this->wholeNumber($row['source_sr'] ?? null),
                'division' => $this->cleanText($row['division'] ?? null, 100),
                'district' => SpokenEnglishNames::district($this->cleanText($row['district'] ?? null, 100)),
                'tehsil' => $this->cleanText($row['tehsil'] ?? null, 100),
                'organization' => $this->cleanText($row['organization'] ?? null, 255),
                'school_name' => $this->cleanText($row['school_name'] ?? null, 255),
                'latitude' => $located ? $latitude : null,
                'longitude' => $located ? $longitude : null,
            ];
        }

        if ($rows === []) {
            throw new RuntimeException('No schools with a school code were found in this file.');
        }

        return ['rows' => array_values($rows), 'sheet' => $sheet['sheet']];
    }

    // The new list replaces the old one. A failed upload never reaches this point.
    public function save(array $prepared, InitiativeFile $file): void
    {
        SpokenEnglishSchool::query()->delete();

        $now = now();

        foreach (array_chunk($prepared['rows'], 500) as $chunk) {
            SpokenEnglishSchool::query()->insert(array_map(
                fn ($row) => $row + ['initiative_file_id' => $file->id, 'created_at' => $now, 'updated_at' => $now],
                $chunk
            ));
        }
    }

    // A school code such as 77: letters, digits and dashes. Excel may hold it as a number.
    private function schoolCode(mixed $value): ?string
    {
        $code = is_float($value) && floor($value) === $value ? (string) (int) $value : trim((string) (is_scalar($value) ? $value : ''));

        return preg_match('/^[0-9A-Za-z-]{1,30}$/D', $code) === 1 ? $code : null;
    }

    // A coordinate to 7 places (as saved), or null when it is missing or outside these bounds.
    private function coordinate(mixed $value, float $min, float $max): ?string
    {
        if (! is_numeric($value) || (float) $value < $min || (float) $value > $max) {
            return null;
        }

        return number_format((float) $value, 7, '.', '');
    }

    private function wholeNumber(mixed $value): ?int
    {
        return is_numeric($value) && (float) $value >= 0 && (float) $value <= 4294967295 ? (int) $value : null;
    }

    private function missingHeadingsMessage(): string
    {
        return 'The column headings could not be found. The file needs the "School Code" and "School Name" columns.';
    }
}
