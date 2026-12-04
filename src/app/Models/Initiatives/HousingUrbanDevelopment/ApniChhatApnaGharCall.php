<?php

namespace App\Models\Initiatives\HousingUrbanDevelopment;

use App\Models\InitiativeFile;
use App\Models\Initiatives\HigherEducation\HonhaarCall;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One row of the call center's call files for Apni Chhat Apna Ghar.
class ApniChhatApnaGharCall extends Model
{
    protected $table = 'hudphe_apni_chhat_apna_ghar';

    protected $guarded = ['id'];

    // "Details of Person Who Demanded Bribe" is kept as uploaded but never shown: the design does not show it
    // (the user, 4 Dec 2026).
    protected $hidden = ['bribe_details'];

    protected $casts = [
        'call_date' => 'date',
        'second_tranche_date' => 'date',
        'source_sr' => 'integer',
        'loan_approved' => 'integer',
        'loan_disbursed' => 'integer',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(InitiativeFile::class, 'initiative_file_id');
    }

    // The beneficiary's first row in the department's list (same CNIC).
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(ApniChhatApnaGharBeneficiary::class, 'beneficiary_id');
    }

    // Shown partly hidden on screen and in downloads; the full numbers are kept for matching calls to the list.
    public function getCnicShownAttribute(): ?string
    {
        return HonhaarCall::hide($this->cnic, 5, 1);
    }

    public function getPhoneShownAttribute(): ?string
    {
        return HonhaarCall::hide($this->phone, 4, 2);
    }

    public function getFileNameAttribute(): ?string
    {
        return $this->relationLoaded('file') ? $this->file?->original_name : $this->file()->value('original_name');
    }

    // Whether the beneficiary was found in the department's list.
    public function getListedTextAttribute(): string
    {
        return $this->beneficiary_id === null ? 'No' : 'Yes, by CNIC';
    }
}
