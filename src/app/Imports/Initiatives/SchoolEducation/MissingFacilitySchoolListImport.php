<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\InitiativeFileImport;
use App\Imports\ReadsHeadedSheet;
use App\Imports\SpreadsheetReader;
use App\Models\InitiativeFile;
use App\Models\Initiatives\SchoolEducation\MissingFacilitySchool;
use RuntimeException;

// The department's sheet of schools needing a boundary wall or washrooms. Every column is kept. District names
// are saved in one spelling (D.G. KHAN as Dera Ghazi Khan), so filters match the visits. "Null" is a blank.
class MissingFacilitySchoolListImport implements InitiativeFileImport
{
    use ReadsHeadedSheet;

    private const MAX_ROWS = 100000;

    private const COLUMNS = [
        'source_sr' => ['sr no', 'sr', 's no', 'sno', 'serial no'],
        'emis_code' => ['emis code', 'emis', 'emis no', 'school emis code'],
        'school_name' => ['school name', 'name of school', 'name'],
        'school_level' => ['school level', 'level'],
        'gender' => ['gender'],
        'district' => ['district', 'district name'],
        'tehsil' => ['tehsil', 'tehsil name'],
        'latitude' => ['latitude', 'lat'],
        'longitude' => ['longitude', 'long', 'lng', 'lon'],
        'required_facility' => ['required facility', 'facility'],
        'boundary_wall_measurement_work_started' => ['boundary wall measurement work started'],
        'total_approved_toilets' => ['total approved toilets', 'approved toilets'],
        'toilet_work_started' => ['toilet work started'],
        'number_of_toilets_where_work_started' => ['number of toilets where work started'],
    ];

    public function __construct(private SpreadsheetReader $reader) {}

    public function prepare(string $path, string $extension): array
    {
        $sheet = $this->readHeadedSheet($this->reader, $path, $extension, self::COLUMNS, ['emis_code'], self::MAX_ROWS);

        $rows = [];

        foreach ($sheet['rows'] as $row) {
            $emis = $this->emisCode($row['emis_code'] ?? null);

            // A row with no usable code, such as a title or total line, is not a school.
            // A code listed twice is the same school, kept once.
            if ($emis === null || isset($rows[$emis])) {
                continue;
            }

            $district = PsrpPhase1Districts::normalize($this->written($row['district'] ?? null, 100));

            $rows[$emis] = [
                'emis_code' => $emis,
                'source_sr' => $this->wholeNumber($row['source_sr'] ?? null),
                'school_name' => $this->written($row['school_name'] ?? null, 255),
                'school_level' => $this->written($row['school_level'] ?? null, 50),
                'gender' => $this->written($row['gender'] ?? null, 50),
                'district' => $district === null ? null : mb_substr($district, 0, 100),
                'tehsil' => $this->written($row['tehsil'] ?? null, 100),
                'latitude' => PsrpPhase1Districts::coordinate($row['latitude'] ?? null, 27.7, 34.1),
                'longitude' => PsrpPhase1Districts::coordinate($row['longitude'] ?? null, 69.3, 75.5),
                'required_facility' => $this->written($row['required_facility'] ?? null, 100),
                'boundary_wall_measurement_work_started' => $this->measure($row['boundary_wall_measurement_work_started'] ?? null),
                'total_approved_toilets' => $this->wholeNumber($row['total_approved_toilets'] ?? null),
                'toilet_work_started' => $this->written($row['toilet_work_started'] ?? null, 50),
                'number_of_toilets_where_work_started' => $this->wholeNumber($row['number_of_toilets_where_work_started'] ?? null),
            ];
        }

        if ($rows === []) {
            throw new RuntimeException('No schools with an EMIS code were found in this file.');
        }

        return ['rows' => array_values($rows), 'sheet' => $sheet['sheet']];
    }

    // The new sheet replaces the old one. A failed upload never reaches this point.
    public function save(array $prepared, InitiativeFile $file): void
    {
        MissingFacilitySchool::query()->delete();

        $now = now();

        foreach (array_chunk($prepared['rows'], 500) as $chunk) {
            MissingFacilitySchool::query()->insert(array_map(
                fn ($row) => $row + ['initiative_file_id' => $file->id, 'created_at' => $now, 'updated_at' => $now],
                $chunk
            ));
        }
    }

    // Text as written, or null when the cell is empty or says "Null", the sheet's word for "does not apply".
    private function written(mixed $value, int $max): ?string
    {
        $text = $this->cleanText($value, $max);

        return $text === null || strcasecmp($text, 'null') === 0 ? null : $text;
    }

    private function wholeNumber(mixed $value): ?int
    {
        return is_numeric($value) && (float) $value >= 0 && (float) $value <= 4294967295 ? (int) $value : null;
    }

    // A length (the wall where work started), which may have a fraction such as 42.5.
    private function measure(mixed $value): ?string
    {
        return is_numeric($value) && (float) $value >= 0 && (float) $value < 1e10 ? number_format((float) $value, 2, '.', '') : null;
    }

    private function missingHeadingsMessage(): string
    {
        return 'The column headings could not be found. The file needs an EMIS column, such as "emis_code".';
    }
}
