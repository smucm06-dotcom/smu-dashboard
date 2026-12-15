<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// One of our visits to a Nawaz Sharif School of Eminence campus, in Round 1 or Round 2.
class NsseVisit extends Model
{
    protected $table = 'nawaz_sharif_school_eminence';

    protected function casts(): array
    {
        return [
            'visited_at' => 'date',
            'source_sr' => 'integer',
            'round' => 'integer',
            'total_enrolled_students' => 'integer',
            'students_present_on_visit_day' => 'integer',
            'total_teachers' => 'integer',
            'teachers_present_during_visit' => 'integer',
            'total_non_teaching_staff' => 'integer',
            'non_teaching_staff_present_during_visit' => 'integer',
            'total_classrooms' => 'integer',
            'functional_classrooms' => 'integer',
            'total_washrooms' => 'integer',
            'functional_washrooms' => 'integer',
            'total_science_labs' => 'integer',
            'total_it_labs' => 'integer',
            'total_steam_labs' => 'integer',
        ];
    }
}
