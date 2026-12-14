<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One call center campaign's totals for the Call Center page (see the call_center_campaign_totals table and
// App\Support\CallCenter\CampaignTotals).
class CallCenterCampaignTotal extends Model
{
    protected $fillable = [
        'initiative_id',
        'calls',
        'people',
        'people_label',
        'last_call_on',
        'card_stats',
        'source',
        'complete',
        'refreshed_at',
    ];

    protected $casts = [
        'calls' => 'integer',
        'people' => 'integer',
        'last_call_on' => 'date',
        'card_stats' => 'array',
        'complete' => 'boolean',
        'refreshed_at' => 'datetime',
    ];

    public function initiative(): BelongsTo
    {
        return $this->belongsTo(Initiative::class);
    }
}
