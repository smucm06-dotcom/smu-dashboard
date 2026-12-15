<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\InitiativeFileImport;
use App\Imports\ReadsHeadedSheet;
use App\Imports\SpreadsheetReader;
use App\Models\InitiativeFile;
use App\Models\Initiatives\SchoolEducation\NsseSchool;
use RuntimeException;

// The department's list of functional Nawaz Sharif Schools of Eminence (sheet "Phase 1"). Every column is kept.
// District names are saved in one spelling (D.G. Khan as Dera Ghazi Khan), so filters match the visits. The map
// location is read from "GIS Coordinates" ("latitude, longitude"), and only kept when it is inside Punjab.
class NsseSchoolListImport implements InitiativeFileImport
{
    use ReadsHeadedSheet;

    private const MAX_ROWS = 100000;

    private const COLUMNS = [
        'source_sr' => ['sr', 'sr no', 's no', 'sno', 'serial no'],
        'school_code' => ['school code', 'code'],
        'school_name' => ['school name applicant name', 'school name', 'name of school'],
        'allocated_campus' => ['allocated campus', 'campus'],
        'division' => ['division'],
        'district' => ['district', 'district name'],
        'tehsil' => ['tehsil', 'tehsil name'],
        'category' => ['category'],
        'focal_person_name' => ['applicant name name of focal person', 'name of focal person', 'focal person'],
        'focal_person_contact' => ['school focal person contac no', 'school focal person contact no', 'focal person contact no', 'contact no'],
        'campus_address' => ['campus address', 'address'],
        'gis_coordinates' => ['gis coordinates', 'coordinates'],
        'pin_location' => ['pin location', 'google maps pin', 'location'],
    ];

    public function __construct(private SpreadsheetReader $reader) {}

    public function prepare(string $path, string $extension): array
    {
        $sheet = $this->readHeadedSheet($this->reader, $path, $extension, self::COLUMNS, ['school_code', 'campus_address'], self::MAX_ROWS);

        $rows = [];

        foreach ($sheet['rows'] as $row) {
            $code = $this->schoolCode($row['school_code'] ?? null);

            // A row with no usable code, such as a title or total line, is not a campus.
            // A code listed twice is the same campus, kept once.
            if ($code === null || isset($rows[$code])) {
                continue;
            }

            $district = PsrpPhase1Districts::normalize($this->cleanText($row['district'] ?? null, 100));
            $address = $this->cleanText($row['campus_address'] ?? null, 65535);
            $coordinates = $this->cleanText($row['gis_coordinates'] ?? null, 100);
            [$latitude, $longitude] = $this->location($coordinates);

            $rows[$code] = [
                'school_code' => $code,
                'source_sr' => $this->wholeNumber($row['source_sr'] ?? null),
                'school_name' => $this->cleanText($row['school_name'] ?? null, 255),
                'allocated_campus' => $this->cleanText($row['allocated_campus'] ?? null, 50),
                'division' => $this->cleanText($row['division'] ?? null, 100),
                'district' => $district === null ? null : mb_substr($district, 0, 100),
                'tehsil' => $this->cleanText($row['tehsil'] ?? null, 100),
                'category' => $this->cleanText($row['category'] ?? null, 100),
                'focal_person_name' => $this->cleanText($row['focal_person_name'] ?? null, 255),
                'focal_person_contact' => $this->cleanText($row['focal_person_contact'] ?? null, 100),
                'campus_address' => $address,
                'address_key' => NsseCampuses::addressKey($address),
                'gis_coordinates' => $coordinates,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'pin_location' => $this->cleanText($row['pin_location'] ?? null, 500),
            ];
        }

        if ($rows === []) {
            throw new RuntimeException('No campuses with a school code were found in this file.');
        }

        return ['rows' => array_values($rows), 'sheet' => $sheet['sheet']];
    }

    // The new list replaces the old one. A failed upload never reaches this point.
    public function save(array $prepared, InitiativeFile $file): void
    {
        NsseSchool::query()->delete();

        $now = now();

        foreach (array_chunk($prepared['rows'], 500) as $chunk) {
            NsseSchool::query()->insert(array_map(
                fn ($row) => $row + ['initiative_file_id' => $file->id, 'created_at' => $now, 'updated_at' => $now],
                $chunk
            ));
        }
    }

    // A school code such as ATK-ATK-NSSE-0002-01: letters, digits and dashes.
    private function schoolCode(mixed $value): ?string
    {
        $code = trim((string) (is_scalar($value) ? $value : ''));

        return preg_match('/^[0-9A-Za-z-]{1,50}$/D', $code) === 1 ? $code : null;
    }

    // [latitude, longitude] from "33.82020826708473, 72.3777243657075", each kept only inside Punjab.
    private function location(?string $coordinates): array
    {
        if ($coordinates === null || preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*[,;]\s*(-?\d+(?:\.\d+)?)\s*$/', $coordinates, $parts) !== 1) {
            return [null, null];
        }

        $latitude = PsrpPhase1Districts::coordinate($parts[1], 27.7, 34.1);
        $longitude = PsrpPhase1Districts::coordinate($parts[2], 69.3, 75.5);

        return $latitude === null || $longitude === null ? [null, null] : [$latitude, $longitude];
    }

    private function wholeNumber(mixed $value): ?int
    {
        return is_numeric($value) && (float) $value >= 0 && (float) $value <= 4294967295 ? (int) $value : null;
    }

    private function missingHeadingsMessage(): string
    {
        return 'The column headings could not be found. The file needs the "School Code" and "Campus Address" columns.';
    }
}
