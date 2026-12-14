<?php

namespace App\Jobs\CallCenter;

use App\Models\Initiative;
use App\Support\CallCenter\CampaignTotals;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Works out one call center campaign's totals for the Call Center page in the background (CampaignTotals). It runs
// on the figures queue, so it never waits behind a big upload. One waits per campaign at a time, however often it
// is asked for; once it starts, a new request is queued again, so a change made while it counts is never missed.
class RefreshCampaignTotals implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    // Counting a campaign whose page reads every call can take minutes at millions of calls.
    public int $timeout = 1800;

    // A failed count is reported; the page asks for it again on its next visit.
    public int $tries = 1;

    // A request left behind by a stopped worker does not block new ones for longer than this.
    public int $uniqueFor = 1800;

    public function __construct(public int $initiativeId)
    {
        $this->onQueue(config('call_center.figures_queue', 'figures'));
    }

    public function uniqueId(): string
    {
        return (string) $this->initiativeId;
    }

    public function handle(CampaignTotals $totals): void
    {
        $campaign = Initiative::find($this->initiativeId);

        if ($campaign === null) {
            return;
        }

        $kept = $totals->refresh($campaign);

        // A file changed while it counted (another upload finished, say): count again, so the kept totals end up
        // matching the campaign's files.
        if ($kept !== null && $kept->source !== $totals->sources([$campaign->id])[$campaign->id]) {
            CampaignTotals::queueRefresh($campaign->id);
        }
    }
}
