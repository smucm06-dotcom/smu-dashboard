<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// The department's reply to one finding in our report on a school of the Spoken English Programme.
class SpokenEnglishResponse extends Model
{
    protected $table = 'spoken_english_initiative_pef_responses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_sr' => 'integer',
            'smu_visit_date' => 'date',
            'department_response_date' => 'date',
        ];
    }
}
