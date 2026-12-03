<?php

namespace App\Models\Initiatives\BoardOfRevenue;

use App\Models\InitiativeFile;
use App\Models\Initiatives\HigherEducation\HonhaarCall;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One row of the call center's call files for the Board of Revenue Arazi Record Centers.
class AraziRecordCenterCall extends Model
{
    protected $table = 'bor_arazi_record_centers';

    protected $guarded = ['id'];

    // "Name of Person Demanded Bribe" is kept as uploaded but never shown (the user, 2 Dec 2026).
    protected $hidden = ['bribe_person'];

    protected $casts = [
        'service_date' => 'date',
        'source_sr' => 'integer',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(InitiativeFile::class, 'initiative_file_id');
    }

    // The citizen's first row in the department's list (same CNIC).
    public function citizen(): BelongsTo
    {
        return $this->belongsTo(AraziRecordCenterCitizen::class, 'citizen_id');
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

    // Whether the citizen was found in the department's list.
    public function getListedTextAttribute(): string
    {
        return $this->citizen_id === null ? 'No' : 'Yes, by CNIC';
    }

    // The mauza in the department's list, which fills in a call's missing one.
    public function getListMauzaAttribute(): ?string
    {
        if ($this->citizen_id === null) {
            return null;
        }

        return $this->relationLoaded('citizen') ? $this->citizen?->mauza : $this->citizen()->value('mauza');
    }
}
