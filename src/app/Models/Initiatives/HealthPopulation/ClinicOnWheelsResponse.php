<?php

namespace App\Models\Initiatives\HealthPopulation;

use Illuminate\Database\Eloquent\Model;

// The department's reply to one of our Clinic on Wheels visits, matched to it by the visit form's Timestamp.
class ClinicOnWheelsResponse extends Model
{
    protected $table = 'hep_clinic_on_wheels_responses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'visit_timestamp' => 'datetime',
        ];
    }
}
