<?php

namespace App\Models\Initiatives\SchoolEducation;

use Illuminate\Database\Eloquent\Model;

// The department's reply to one point in our report on a Nawaz Sharif School of Eminence campus.
class NsseResponse extends Model
{
    protected $table = 'nawaz_sharif_school_eminence_responses';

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
