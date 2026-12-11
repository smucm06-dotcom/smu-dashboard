<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// One of our visits to a school with an early childhood (ECCE) classroom.
class EcceVisit extends Model
{
    protected $table = 'early_childhood_care_education';

    protected function casts(): array
    {
        return [
            'visited_at' => 'datetime',
            'students_registered_as_school' => 'integer',
            'students_registered_as_ecce' => 'integer',
            'number_of_students_absent_ecce' => 'integer',
            'total_teachers_in_school' => 'integer',
            'number_of_ecce_teachers_assigned' => 'integer',
            'number_of_ecce_teachers_absent' => 'integer',
            'furniture_available' => 'boolean',
            'total_desks' => 'integer',
            'total_chairs' => 'integer',
            'total_tables' => 'integer',
            'total_air_fans' => 'integer',
            'stationery_available' => 'boolean',
            'facility_ecce_kits' => 'boolean',
            'facility_children_seating_furniture' => 'boolean',
            'facility_charts_posters_materials' => 'boolean',
            'facility_teaching_materials' => 'boolean',
            'facility_clean_drinking_water' => 'boolean',
            'facility_children_toilet' => 'boolean',
            'facility_fans_ventilation' => 'boolean',
            'facility_classroom_cleaning' => 'boolean',
            'lack_of_furniture' => 'boolean',
            'no_teaching_materials' => 'boolean',
            'poor_cleanliness' => 'boolean',
            'lack_of_fans_ventilation' => 'boolean',
            'no_clean_drinking_water' => 'boolean',
            'unusable_dirty_toilet' => 'boolean',
            'low_child_attendance' => 'boolean',
            'teacher_absenteeism' => 'boolean',
            'classroom_closed' => 'boolean',
        ];
    }
}
