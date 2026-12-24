<?php

namespace App\Models\Initiatives\HealthPopulation;

use Illuminate\Database\Eloquent\Model;

// One of our visits to a Clinic on Wheels (Health & Population), one visit form.
class ClinicOnWheelsVisit extends Model
{
    protected $table = 'hep_clinic_on_wheels';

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
