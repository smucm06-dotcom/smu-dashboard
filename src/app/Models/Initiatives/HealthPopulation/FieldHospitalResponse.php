<?php

namespace App\Models\Initiatives\HealthPopulation;

use Illuminate\Database\Eloquent\Model;

// The department's reply to one of our field hospital visits, matched to it by the visit form's Timestamp.
class FieldHospitalResponse extends Model
{
    protected $table = 'hep_field_hospitals_responses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'visit_timestamp' => 'datetime',
        ];
    }
}
