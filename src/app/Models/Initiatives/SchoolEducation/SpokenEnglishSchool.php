<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// A school on the department's list for the Spoken English Programme.
class SpokenEnglishSchool extends Model
{
    protected $table = 'spoken_english_initiative_pef_schools';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_sr' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }
}
