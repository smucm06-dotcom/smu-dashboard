<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// A school on the department's sheet of schools needing a boundary wall or washrooms.
class MissingFacilitySchool extends Model
{
    protected $table = 'missing_facilities_schools';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }
}
