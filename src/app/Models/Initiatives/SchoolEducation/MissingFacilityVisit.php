<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// One of our visits to a school getting a missing boundary wall or washrooms. The construction dates stay as the
// table keeps them (2026-05-12), the way the visit file shows them.
class MissingFacilityVisit extends Model
{
    protected $table = 'missing_facilities';

    protected function casts(): array
    {
        return [
            'visited_at' => 'date',
            'source_sr' => 'integer',
            'total_enrolled_students' => 'integer',
            'total_present_students' => 'integer',
            'total_teachers' => 'integer',
            'total_present_teachers' => 'integer',
            'total_nonteaching_staff' => 'integer',
            'total_present_nonteaching_staff' => 'integer',
            'total_classrooms' => 'integer',
            'total_washrooms' => 'integer',
            'total_approved_washrooms' => 'integer',
            'total_constructed_washrooms' => 'integer',
            'total_under_construction_washrooms' => 'integer',
        ];
    }
}
