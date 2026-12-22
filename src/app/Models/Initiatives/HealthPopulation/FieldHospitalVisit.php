<?php

namespace App\Models\Initiatives\HealthPopulation;

use Illuminate\Database\Eloquent\Model;

// One of our visits to a district's field hospital (Health & Population), one visit form.
class FieldHospitalVisit extends Model
{
    protected $table = 'hep_field_hospitals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'form_timestamp' => 'datetime',
            'visited_at' => 'date',
            'patients_asked' => 'integer',
            'patients_satisfied' => 'integer',
        ];
    }
}
