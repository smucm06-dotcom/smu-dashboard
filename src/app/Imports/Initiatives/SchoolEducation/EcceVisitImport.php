<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Models\Initiatives\SchoolEducation\EcceVisit;

// Our visit file for the early childhood (ECCE) classrooms. Reading, checking and saving work as for the other
// visit files: every row is checked first, and one bad row means nothing is saved. Every column of the file is
// kept. Visits are matched on EMIS code and timestamp (date and time), so two entries for a school on the same
// day are both kept; the page counts that day once, as the design does.
class EcceVisitImport extends PsrpVisitImport
{
    // The longest free text kept, well above the 32,767 characters an Excel cell can hold.
    private const LONG_TEXT = 65535;

    // Each column's label is also its heading in the records table's CSV download, so that file can be uploaded
    // again. The visit file's own headings are the table's column names (timestamp aside), which always match.
    private const COLUMNS = [
        'visited_at' => ['label' => 'Visit date and time', 'type' => 'datetime', 'required' => true, 'headings' => ['timestamp', 'time stamp', 'visit date', 'visited at']],
        'district_agent' => ['label' => 'District agent', 'type' => 'text', 'max' => 50, 'headings' => ['visited by']],
        'email' => ['label' => 'Email', 'type' => 'text', 'max' => 255, 'headings' => ['email address']],
        'district' => ['label' => 'District', 'type' => 'district', 'max' => 100, 'headings' => ['district name']],
        'emis_code' => ['label' => 'EMIS', 'type' => 'code', 'required' => true, 'max' => 20, 'headings' => ['emis code', 'school emis code', 'emis no']],
        'school_name' => ['label' => 'School name', 'type' => 'text', 'max' => 255, 'headings' => []],
        'latitude' => ['label' => 'Latitude', 'type' => 'decimal', 'limit' => 90, 'blanks' => self::NO_LOCATION_VALUES, 'headings' => ['lat']],
        'longitude' => ['label' => 'Longitude', 'type' => 'decimal', 'limit' => 180, 'blanks' => self::NO_LOCATION_VALUES, 'headings' => ['lng', 'long', 'lon']],
        'ecce_classroom_functional' => ['label' => 'ECCE classroom functional', 'type' => 'text', 'max' => 50, 'headings' => []],
        'students_registered_as_school' => ['label' => 'Students registered in the school', 'type' => 'integer', 'headings' => []],
        'students_registered_as_ecce' => ['label' => 'Students registered in ECCE', 'type' => 'integer', 'headings' => []],
        'number_of_students_absent_ecce' => ['label' => 'ECCE students absent', 'type' => 'integer', 'headings' => []],
        'total_teachers_in_school' => ['label' => 'Teachers in the school', 'type' => 'integer', 'headings' => []],
        'number_of_ecce_teachers_assigned' => ['label' => 'ECCE teachers assigned', 'type' => 'integer', 'headings' => []],
        'number_of_ecce_teachers_absent' => ['label' => 'ECCE teachers absent', 'type' => 'integer', 'headings' => []],
        'classroom_cleanliness' => ['label' => 'Classroom cleanliness', 'type' => 'text', 'max' => 50, 'headings' => []],
        'furniture_available' => ['label' => 'Furniture available', 'type' => 'boolean', 'headings' => []],
        'total_desks' => ['label' => 'Desks', 'type' => 'integer', 'headings' => []],
        'total_chairs' => ['label' => 'Chairs', 'type' => 'integer', 'headings' => []],
        'total_tables' => ['label' => 'Tables', 'type' => 'integer', 'headings' => []],
        'total_air_fans' => ['label' => 'Air fans', 'type' => 'integer', 'headings' => []],
        'stationery_available' => ['label' => 'Stationery available', 'type' => 'boolean', 'headings' => []],
        'facility_ecce_kits' => ['label' => 'Facility: ECCE kits', 'type' => 'boolean', 'headings' => []],
        'facility_children_seating_furniture' => ['label' => 'Facility: children\'s seating furniture', 'type' => 'boolean', 'headings' => []],
        'facility_charts_posters_materials' => ['label' => 'Facility: charts, posters and materials', 'type' => 'boolean', 'headings' => []],
        'facility_teaching_materials' => ['label' => 'Facility: teaching materials', 'type' => 'boolean', 'headings' => []],
        'facility_clean_drinking_water' => ['label' => 'Facility: clean drinking water', 'type' => 'boolean', 'headings' => []],
        'facility_children_toilet' => ['label' => 'Facility: children\'s toilet', 'type' => 'boolean', 'headings' => []],
        'facility_fans_ventilation' => ['label' => 'Facility: fans and ventilation', 'type' => 'boolean', 'headings' => []],
        'facility_classroom_cleaning' => ['label' => 'Facility: classroom cleaning', 'type' => 'boolean', 'headings' => []],
        'facilities_available' => ['label' => 'Facilities available', 'type' => 'text', 'max' => self::LONG_TEXT, 'headings' => []],
        'lack_of_furniture' => ['label' => 'Issue: lack of furniture', 'type' => 'boolean', 'headings' => []],
        'no_teaching_materials' => ['label' => 'Issue: no teaching materials', 'type' => 'boolean', 'headings' => []],
        'poor_cleanliness' => ['label' => 'Issue: poor cleanliness', 'type' => 'boolean', 'headings' => []],
        'lack_of_fans_ventilation' => ['label' => 'Issue: lack of fans or ventilation', 'type' => 'boolean', 'headings' => []],
        'no_clean_drinking_water' => ['label' => 'Issue: no clean drinking water', 'type' => 'boolean', 'headings' => []],
        'unusable_dirty_toilet' => ['label' => 'Issue: unusable or dirty toilet', 'type' => 'boolean', 'headings' => []],
        'low_child_attendance' => ['label' => 'Issue: low child attendance', 'type' => 'boolean', 'headings' => []],
        'teacher_absenteeism' => ['label' => 'Issue: teacher absenteeism', 'type' => 'boolean', 'headings' => []],
        'classroom_closed' => ['label' => 'Issue: classroom closed', 'type' => 'boolean', 'headings' => []],
    ];

    protected function columns(): array
    {
        return self::COLUMNS;
    }

    protected function model(): string
    {
        return EcceVisit::class;
    }

    protected function parse(mixed $value, array $column, ?string $dateOrder): ?string
    {
        // The records table's CSV download puts an apostrophe before text starting with = + - or @ (two emails
        // in the visit file start with @), so spreadsheets don't run it as a formula. Uploading that file again
        // gives the text back as it was.
        if ($column['type'] === 'text' && is_string($value) && preg_match('/^\'[=+\-@]/', $value) === 1) {
            $value = substr($value, 1);
        }

        return parent::parse($value, $column, $dateOrder);
    }

    // The labels, for the records table: its columns and CSV headings are the same, so that file can be uploaded again.
    public static function labels(): array
    {
        return array_map(fn ($column) => $column['label'], self::COLUMNS);
    }
}
