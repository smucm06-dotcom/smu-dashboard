<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// A school on the department's list of schools with an ECCE classroom.
class EcceSchool extends Model
{
    protected $table = 'early_childhood_care_education_schools';

    protected $guarded = ['id'];

    // The head teacher's name and contact are kept as the file has them, and never shown.
    protected $hidden = ['school_head_name', 'school_head_contact'];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }
}
