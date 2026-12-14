<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Models\Initiatives\SchoolEducation\MissingFacilityVisit;
use InvalidArgumentException;

// Our visit file for the schools getting a missing boundary wall or washrooms. Reading, checking and saving work
// as for the other visit files: every row is checked first, and one bad row means nothing is saved. Every column
// of the file is kept, and visits are matched on EMIS code and visit date. Blanks are "Null" in the file.
class MissingFacilityVisitImport extends PsrpVisitImport
{
    // The longest free text kept, well above the 32,767 characters an Excel cell can hold.
    private const LONG_TEXT = 65535;

    // Each column's label is also its heading in the records table's CSV download, so that file can be uploaded
    // again. The visit file's own headings are the table's column names (sr_no and visit_date aside).
    private const COLUMNS = [
        'source_sr' => ['label' => 'Sr', 'type' => 'integer', 'headings' => ['sr no', 's no', 'sno', 'serial no']],
        'district' => ['label' => 'District', 'type' => 'district', 'max' => 100, 'headings' => ['district name']],
        'emis_code' => ['label' => 'EMIS', 'type' => 'code', 'required' => true, 'max' => 20, 'headings' => ['emis code', 'school emis code', 'emis no']],
        'school_name' => ['label' => 'School name', 'type' => 'text', 'max' => 255, 'headings' => []],
        'latitude' => ['label' => 'Latitude', 'type' => 'decimal', 'limit' => 90, 'blanks' => self::NO_LOCATION_VALUES, 'headings' => ['lat']],
        'longitude' => ['label' => 'Longitude', 'type' => 'decimal', 'limit' => 180, 'blanks' => self::NO_LOCATION_VALUES, 'headings' => ['lng', 'long', 'lon']],
        'total_enrolled_students' => ['label' => 'Students enrolled', 'type' => 'integer', 'headings' => []],
        'total_present_students' => ['label' => 'Students present', 'type' => 'integer', 'headings' => []],
        'total_teachers' => ['label' => 'Teachers', 'type' => 'integer', 'headings' => []],
        'total_present_teachers' => ['label' => 'Teachers present', 'type' => 'integer', 'headings' => []],
        'total_nonteaching_staff' => ['label' => 'Non-teaching staff', 'type' => 'integer', 'headings' => []],
        'total_present_nonteaching_staff' => ['label' => 'Non-teaching staff present', 'type' => 'integer', 'headings' => []],
        'total_classrooms' => ['label' => 'Classrooms', 'type' => 'integer', 'headings' => []],
        'classroom_condition' => ['label' => 'Classroom condition', 'type' => 'text', 'max' => 100, 'headings' => []],
        'total_washrooms' => ['label' => 'Washrooms', 'type' => 'integer', 'headings' => []],
        'required_facility' => ['label' => 'Facility checked', 'type' => 'text', 'max' => 100, 'headings' => []],
        'total_approved_washrooms' => ['label' => 'Washrooms approved', 'type' => 'integer', 'headings' => []],
        'total_constructed_washrooms' => ['label' => 'Washrooms constructed', 'type' => 'integer', 'headings' => []],
        'total_under_construction_washrooms' => ['label' => 'Washrooms under construction', 'type' => 'integer', 'headings' => []],
        'additional_washrooms_construction_started' => ['label' => 'Washroom work started', 'type' => 'text', 'max' => 50, 'headings' => []],
        'washrooms_not_started_issue' => ['label' => 'Why washroom work not started', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'new_washrooms_construction_date' => ['label' => 'Washroom work start date', 'type' => 'date', 'headings' => []],
        'washrooms_construction_stage' => ['label' => 'Washroom stage of work', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'new_washrooms_facilities_available' => ['label' => 'Facilities in new washrooms', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'washrooms_cleanliness' => ['label' => 'Washroom cleanliness', 'type' => 'text', 'max' => 100, 'headings' => []],
        'approved_boundary_wall_length' => ['label' => 'Approved wall length', 'type' => 'measure', 'headings' => []],
        'boundary_wall_construction_started' => ['label' => 'Wall work started', 'type' => 'text', 'max' => 50, 'headings' => []],
        'boundary_wall_not_started_issue' => ['label' => 'Why wall work not started', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'boundary_wall_construction_date' => ['label' => 'Wall work start date', 'type' => 'date', 'headings' => []],
        'boundary_wall_construction_stage' => ['label' => 'Wall stage of work', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'boundary_wall_condition' => ['label' => 'Boundary wall condition', 'type' => 'text', 'max' => 100, 'headings' => []],
        'work_in_progress' => ['label' => 'Work in progress', 'type' => 'text', 'max' => 100, 'headings' => []],
        'official_visit_frequency' => ['label' => 'Official inspections', 'type' => 'text', 'max' => 100, 'headings' => []],
        'work_as_per_timeline' => ['label' => 'Work as per timeline', 'type' => 'text', 'max' => 50, 'headings' => []],
        'school_cleanliness' => ['label' => 'School cleanliness', 'type' => 'text', 'max' => 100, 'headings' => []],
        'clean_drinking_water_available' => ['label' => 'Clean drinking water', 'type' => 'text', 'max' => 50, 'headings' => []],
        'construction_standard_satisfactory' => ['label' => 'Construction up to standard', 'type' => 'text', 'max' => 50, 'headings' => []],
        'image_links' => ['label' => 'Photo links', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => ['images', 'image link']],
        'visited_at' => ['label' => 'Visit date', 'type' => 'date', 'required' => true, 'headings' => ['visited at', 'date']],
    ];

    protected function columns(): array
    {
        return self::COLUMNS;
    }

    protected function model(): string
    {
        return MissingFacilityVisit::class;
    }

    protected function parse(mixed $value, array $column, ?string $dateOrder): ?string
    {
        // The records table's CSV download puts an apostrophe before text starting with = + - or @, so
        // spreadsheets don't run it as a formula. Uploading that file again gives the text back as it was.
        if ($column['type'] === 'text' && is_string($value) && preg_match('/^\'[=+\-@]/', $value) === 1) {
            $value = substr($value, 1);
        }

        // A length, such as the approved wall length: 0 or more, with at most two decimals, as the table keeps it.
        if ($column['type'] === 'measure') {
            $text = parent::parse($value, ['type' => 'text', 'max' => 50] + $column, $dateOrder);
            $number = $text === null ? null : str_replace(',', '', $text);

            if ($number === null) {
                return null;
            }

            if (! is_numeric($number) || (float) $number < 0 || (float) $number >= 1e10 || preg_match('/\.\d{3,}$/', $number) === 1) {
                throw new InvalidArgumentException('Must be a number, 0 or more, with at most two decimals.');
            }

            return number_format((float) $number, 2, '.', '');
        }

        return parent::parse($value, $column, $dateOrder);
    }

    // The labels, for the records table: its columns and CSV headings are the same, so that file can be uploaded again.
    public static function labels(): array
    {
        return array_map(fn ($column) => $column['label'], self::COLUMNS);
    }
}
