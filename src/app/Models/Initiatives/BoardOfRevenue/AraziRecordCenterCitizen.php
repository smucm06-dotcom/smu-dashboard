<?php

namespace App\Models\Initiatives\BoardOfRevenue;

use Illuminate\Database\Eloquent\Model;

// A row of the department's list of citizens who used the Board of Revenue Arazi Record Centers.
class AraziRecordCenterCitizen extends Model
{
    protected $table = 'bor_arazi_record_centers_citizens';

    protected $guarded = ['id'];
}
