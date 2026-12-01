<?php

namespace App\Models\Initiatives\IndustriesCommerceInvestment;

use App\Models\InitiativeFile;
use App\Models\Initiatives\HigherEducation\HonhaarCall;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One row of the call center's call files for the CM Punjab Asaan Karobar Card.
class AsaanKarobarCardCall extends Model
{
    protected $table = 'ind_asaan_karobar_card';

    protected $guarded = ['id'];

    protected $casts = [
        'call_date' => 'date',
        'source_sr' => 'integer',
        'approved_amount' => 'integer',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(InitiativeFile::class, 'initiative_file_id');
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

    // Whether the call was found in the department's list, and how.
    public function getListedTextAttribute(): string
    {
        return match ($this->matched_by) {
            'cnic' => 'Yes, by CNIC',
            'phone' => 'Yes, by phone number',
            default => 'No',
        };
    }
}
