<?php

namespace App\Models\Initiatives\HousingUrbanDevelopment;

use Illuminate\Database\Eloquent\Model;

// A row of the department's list of Apni Chhat Apna Ghar loan beneficiaries.
class ApniChhatApnaGharBeneficiary extends Model
{
    protected $table = 'hudphe_apni_chhat_apna_ghar_beneficiaries';

    protected $guarded = ['id'];

    protected $casts = [
        'list_date' => 'date',
        'source_sr' => 'integer',
    ];
}
