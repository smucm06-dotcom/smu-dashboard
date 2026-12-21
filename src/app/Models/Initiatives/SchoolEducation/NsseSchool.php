<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// A campus on the department's list of functional Nawaz Sharif Schools of Eminence.
class NsseSchool extends Model
{
    protected $table = 'nawaz_sharif_school_eminence_schools';

    protected $guarded = ['id'];

    // The focal person's name and contact are kept as the file has them, and never shown.
    protected $hidden = ['focal_person_name', 'focal_person_contact'];

    protected function casts(): array
    {
        return [
            'source_sr' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }
}
