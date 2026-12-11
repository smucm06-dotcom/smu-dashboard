<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// The department's reply to one point in our report on a school with an ECCE classroom.
class EcceResponse extends Model
{
    protected $table = 'early_childhood_care_education_responses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_sr' => 'integer',
            'reported_at' => 'date',
            'responded_at' => 'date',
        ];
    }
}
