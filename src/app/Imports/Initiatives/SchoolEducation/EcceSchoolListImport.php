<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\InitiativeFileImport;
use App\Imports\ReadsHeadedSheet;
use App\Imports\SpreadsheetReader;
use App\Models\InitiativeFile;
use App\Models\Initiatives\SchoolEducation\EcceSchool;
use RuntimeException;

// The department's list of schools with an early childhood (ECCE) classroom. Every column is kept. District
// names are saved in one spelling (D.G. KHAN as Dera Ghazi Khan), so filters match the visits; the school head's
// name and contact are kept as written and never shown.
class EcceSchoolListImport implements InitiativeFileImport
{
    use ReadsHeadedSheet;

    private const MAX_ROWS = 100000;

    private const COLUMNS = [
        'emis_code' => ['emis code', 'emis', 'emis no', 'school emis code'],
        'school_name' => ['school name', 'name of school', 'name'],
        'district' => ['district', 'district name'],
        'tehsil' => ['tehsil', 'tehsil name'],
        'phase' => ['phase'],
        'outsource_status' => ['outsource status', 'outsourced status'],
        'latitude' => ['latitude', 'lat'],
        'longitude' => ['longitude', 'long', 'lng', 'lon'],
        'school_head_name' => ['school head name', 'head name', 'head teacher name'],
        'school_head_contact' => ['school head contact', 'head contact', 'contact', 'contact no'],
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

            $district = PsrpPhase1Districts::normalize($row['district'] ?? null);
            $tehsil = $this->cleanText($row['tehsil'] ?? null, 100);

            $rows[$emis] = [
                'emis_code' => $emis,
                'school_name' => $this->cleanText($row['school_name'] ?? null, 255),
                'district' => $district === null ? null : mb_substr($district, 0, 100),
                // Tehsils come in capitals (KOT ADU), shown as Kot Adu.
                'tehsil' => $tehsil === null ? null : PsrpPhase1Districts::title($tehsil),
                'phase' => $this->cleanText($row['phase'] ?? null, 50),
                'outsource_status' => $this->cleanText($row['outsource_status'] ?? null, 50),
                // "-" means the school has no location.
                'latitude' => PsrpPhase1Districts::coordinate($row['latitude'] ?? null, 27.7, 34.1),
                'longitude' => PsrpPhase1Districts::coordinate($row['longitude'] ?? null, 69.3, 75.5),
                'school_head_name' => $this->cleanText($row['school_head_name'] ?? null, 255),
                'school_head_contact' => $this->cleanText($row['school_head_contact'] ?? null, 100),
            ];
        }

        if ($rows === []) {
            throw new RuntimeException('No schools with an EMIS code were found in this file.');
        }

        return ['rows' => array_values($rows), 'sheet' => $sheet['sheet']];
    }

    // The new list replaces the old one. A failed upload never reaches this point.
    public function save(array $prepared, InitiativeFile $file): void
    {
        EcceSchool::query()->delete();

        $now = now();

        foreach (array_chunk($prepared['rows'], 500) as $chunk) {
            EcceSchool::query()->insert(array_map(
                fn ($row) => $row + ['initiative_file_id' => $file->id, 'created_at' => $now, 'updated_at' => $now],
                $chunk
            ));
        }
    }

    private function missingHeadingsMessage(): string
    {
        return 'The column headings could not be found. The file needs an EMIS column, such as "EMIS Code".';
    }
}
