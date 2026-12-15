<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Models\Initiatives\SchoolEducation\NsseVisit;
use InvalidArgumentException;

// Our visit file for the Nawaz Sharif Schools of Eminence (sheet nsse_visits). Reading, checking and saving work as
// for the other visit files: every row is checked first, and one bad row means nothing is saved. Every column of the
// file is kept, answers as written. A visit is matched on SMU's school id and the round, one visit per campus per
// round, so a re-uploaded visit updates its row even when its date was corrected.
class NsseVisitImport extends PsrpVisitImport
{
    // The longest free text kept, well above the 32,767 characters an Excel cell can hold.
    private const LONG_TEXT = 65535;

    // Each column's label is also its heading in the records table's CSV download, so that file can be uploaded
    // again. The visit file's own headings are the table's column names (sr_no and visit_date aside).
    private const COLUMNS = [
        'school_id' => ['label' => 'School id', 'type' => 'code', 'required' => true, 'max' => 30, 'headings' => []],
        'source_sr' => ['label' => 'Sr', 'type' => 'integer', 'headings' => ['sr_no', 'sr no', 'sr']],
        'round' => ['label' => 'Round', 'type' => 'integer', 'required' => true, 'headings' => []],
        'district' => ['label' => 'District', 'type' => 'district', 'max' => 100, 'headings' => []],
        'division' => ['label' => 'Division', 'type' => 'text', 'max' => 100, 'headings' => []],
        'tehsil' => ['label' => 'Tehsil', 'type' => 'text', 'max' => 100, 'headings' => []],
        'site' => ['label' => 'Site', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'school_type' => ['label' => 'School type', 'type' => 'text', 'max' => 50, 'headings' => []],
        'school_building_status' => ['label' => 'School building status', 'type' => 'text', 'max' => 100, 'headings' => []],
        'total_enrolled_students' => ['label' => 'Total enrolled students', 'type' => 'integer', 'headings' => []],
        'school_fully_functional' => ['label' => 'School fully functional', 'type' => 'text', 'max' => 50, 'headings' => []],
        'students_present_on_visit_day' => ['label' => 'Students present on visit day', 'type' => 'integer', 'headings' => []],
        'total_teachers' => ['label' => 'Total teachers', 'type' => 'integer', 'headings' => []],
        'teachers_present_during_visit' => ['label' => 'Teachers present during visit', 'type' => 'integer', 'headings' => []],
        'teachers_receiving_salaries_on_time' => ['label' => 'Teachers receiving salaries on time', 'type' => 'text', 'max' => 50, 'headings' => []],
        'all_teachers_16_year_educated' => ['label' => 'All teachers 16 year educated', 'type' => 'text', 'max' => 50, 'headings' => []],
        'total_non_teaching_staff' => ['label' => 'Total non-teaching staff', 'type' => 'integer', 'headings' => []],
        'non_teaching_staff_present_during_visit' => ['label' => 'Non-teaching staff present during visit', 'type' => 'integer', 'headings' => []],
        'biometric_system_available' => ['label' => 'Biometric system available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'ai_based_attendance_system_available' => ['label' => 'AI-based attendance system available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'lms_digital_system_functional' => ['label' => 'LMS / digital system functional', 'type' => 'text', 'max' => 50, 'headings' => []],
        'student_performance_tracked' => ['label' => 'Student performance tracked', 'type' => 'text', 'max' => 50, 'headings' => []],
        'total_classrooms' => ['label' => 'Total classrooms', 'type' => 'integer', 'headings' => []],
        'functional_classrooms' => ['label' => 'Functional classrooms', 'type' => 'integer', 'headings' => []],
        'classroom_condition' => ['label' => 'Classroom condition', 'type' => 'text', 'max' => 50, 'headings' => []],
        'air_conditioned_classrooms_available' => ['label' => 'Air-conditioned classrooms available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'smart_classrooms_available' => ['label' => 'Smart classrooms available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'internet_connectivity_available' => ['label' => 'Internet connectivity available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'student_furniture_adequate' => ['label' => 'Student furniture adequate', 'type' => 'text', 'max' => 50, 'headings' => []],
        'first_aid_kit_available' => ['label' => 'First aid kit available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'cctv_cameras_installed' => ['label' => 'CCTV cameras installed', 'type' => 'text', 'max' => 50, 'headings' => []],
        'boundary_wall_complete' => ['label' => 'Boundary wall complete', 'type' => 'text', 'max' => 50, 'headings' => []],
        'total_washrooms' => ['label' => 'Total washrooms', 'type' => 'integer', 'headings' => []],
        'functional_washrooms' => ['label' => 'Functional washrooms', 'type' => 'integer', 'headings' => []],
        'washroom_condition' => ['label' => 'Washroom condition', 'type' => 'text', 'max' => 50, 'headings' => []],
        'clean_drinking_water_available' => ['label' => 'Clean drinking water available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'science_lab_available' => ['label' => 'Science lab available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'science_lab_fully_functional' => ['label' => 'Science lab fully functional', 'type' => 'text', 'max' => 50, 'headings' => []],
        'total_science_labs' => ['label' => 'Total science labs', 'type' => 'integer', 'headings' => []],
        'science_lab_condition' => ['label' => 'Science lab condition', 'type' => 'text', 'max' => 50, 'headings' => []],
        'it_lab_available' => ['label' => 'IT lab available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'it_lab_fully_functional' => ['label' => 'IT lab fully functional', 'type' => 'text', 'max' => 50, 'headings' => []],
        'total_it_labs' => ['label' => 'Total IT labs', 'type' => 'integer', 'headings' => []],
        'it_lab_condition' => ['label' => 'IT lab condition', 'type' => 'text', 'max' => 50, 'headings' => []],
        'steam_lab_available' => ['label' => 'STEAM lab available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'steam_lab_fully_functional' => ['label' => 'STEAM lab fully functional', 'type' => 'text', 'max' => 50, 'headings' => []],
        'total_steam_labs' => ['label' => 'Total STEAM labs', 'type' => 'integer', 'headings' => []],
        'steam_lab_condition' => ['label' => 'STEAM lab condition', 'type' => 'text', 'max' => 50, 'headings' => []],
        'digital_library_available' => ['label' => 'Digital library available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'digital_library_condition' => ['label' => 'Digital library condition', 'type' => 'text', 'max' => 50, 'headings' => []],
        'electricity_available' => ['label' => 'Electricity available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'alternative_power_source_available' => ['label' => 'Alternative power source available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'playground_available' => ['label' => 'Playground available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'sports_equipment_available' => ['label' => 'Sports equipment available', 'type' => 'text', 'max' => 50, 'headings' => []],
        'ptm_meetings_conducted_regularly' => ['label' => 'PTM meetings conducted regularly', 'type' => 'text', 'max' => 50, 'headings' => []],
        'parent_participation_level' => ['label' => 'Parent participation level', 'type' => 'text', 'max' => 50, 'headings' => []],
        'latitude' => ['label' => 'Latitude', 'type' => 'decimal', 'limit' => 90, 'blanks' => self::NO_LOCATION_VALUES, 'headings' => ['lat']],
        'longitude' => ['label' => 'Longitude', 'type' => 'decimal', 'limit' => 180, 'blanks' => self::NO_LOCATION_VALUES, 'headings' => ['lng', 'long', 'lon']],
        'image_links' => ['label' => 'Image links', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'visited_at' => ['label' => 'Visit date', 'type' => 'date', 'required' => true, 'headings' => ['visit_date']],
    ];

    protected function columns(): array
    {
        return self::COLUMNS;
    }

    protected function model(): string
    {
        return NsseVisit::class;
    }

    protected function keyColumns(): array
    {
        return ['school_id', 'round'];
    }

    protected function repeatedKeyMessage(int $row): string
    {
        return "Same school id and round as row {$row}.";
    }

    protected function headingsNotFoundMessage(): string
    {
        return 'The column headings could not be found. The file needs the school_id, round and visit_date columns.';
    }

    // The visit date is not part of the key, but every visit needs one, so its column must be there too.
    protected function findHeader(array $rows): ?array
    {
        $header = parent::findHeader($rows);

        return $header !== null && in_array('visited_at', $header['columns'], true) ? $header : null;
    }

    protected function parse(mixed $value, array $column, ?string $dateOrder): ?string
    {
        // The records table's CSV download puts an apostrophe before text starting with = + - or @, so
        // spreadsheets don't run it as a formula. Uploading that file again gives the text back as it was.
        if ($column['type'] === 'text' && is_string($value) && preg_match('/^\'[=+\-@]/', $value) === 1) {
            $value = substr($value, 1);
        }

        $parsed = parent::parse($value, $column, $dateOrder);

        if ($column['label'] === 'Round' && (int) $parsed < 1) {
            throw new InvalidArgumentException('The round must be 1 or more.');
        }

        return $parsed;
    }

    // The address in the form it is matched to the department's list by.
    protected function withExtraSheets(array $records, array $columns, string $path, string $extension): array
    {
        if (! in_array('site', $columns, true)) {
            return [$records, $columns];
        }

        foreach ($records as $key => $record) {
            $records[$key]['site_key'] = NsseCampuses::addressKey($record['site'] ?? null);
        }

        return [$records, [...$columns, 'site_key']];
    }

    // The labels, for the records table: its columns and CSV headings are the same, so that file can be uploaded again.
    public static function labels(): array
    {
        return array_map(fn ($column) => $column['label'], self::COLUMNS);
    }
}
