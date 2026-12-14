<?php

namespace App\Jobs\CallCenter;

use App\Dashboards\Initiatives\SpecializedHealthcare\TertiaryHospitalsDashboard;
use App\Support\CallCenter\CampaignTotals;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Tertiary Hospitals Patient Feedback: counts the patients (each phone number once) for a set of visit dates in
// the background, so the page never waits on it and never times out. The page shows a loader for the patients
// meanwhile and asks again. One count per set of dates runs at a time, however many people open the page.
class CountTertiaryHospitalPatients implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    // A count left unfinished (the worker was stopped) may be asked for again after this.
    public int $uniqueFor = 1800;

    public function __construct(public string $from = '', public string $to = '')
    {
        $this->onQueue(config('call_center.figures_queue', 'figures'));
    }

    public function uniqueId(): string
    {
        return 'tertiary-hospitals-people-'.$this->from.'-'.$this->to;
    }

    public function handle(TertiaryHospitalsDashboard $dashboard): void
    {
        $dashboard->countPeople($this->from, $this->to);

        // The patients for all dates are on the Call Center page's card too.
        if ($this->from === '' && $this->to === '') {
            CampaignTotals::queueRefreshForSummary(TertiaryHospitalsDashboard::class);
        }
    }
}
