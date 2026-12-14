<?php

namespace App\Console\Commands;

use App\Models\Initiative;
use App\Support\CallCenter\CampaignTotals;
use Illuminate\Console\Command;
use Throwable;

// Works out the call center campaigns' totals for the Call Center page (CampaignTotals): once after the
// call_center_campaign_totals table is added, after deploying a change to how a campaign counts its figures, or at
// any time to count again. Uploads and deleted files are counted on their own, in the background.
class RefreshCallCenterTotals extends Command
{
    protected $signature = 'call-center:refresh-totals
        {campaign? : One campaign\'s table name (hed_honhaar_scholarship, say); every campaign when left out}
        {--queue : Leave the counting to the background worker instead of doing it now}';

    protected $description = 'Work out the call center campaigns\' totals shown on the Call Center page';

    public function handle(CampaignTotals $totals): int
    {
        // As much room as the background worker has (compose.yaml: figures), for a campaign that reads every call.
        if ($this->bytes((string) ini_get('memory_limit')) < 1024 * 1024 * 1024) {
            ini_set('memory_limit', '1024M');
        }

        $only = $this->argument('campaign');
        $campaigns = Initiative::callCenter()
            ->when($only !== null, fn ($query) => $query->where('table_name', $only))
            ->orderBy('name')
            ->get();

        if ($campaigns->isEmpty()) {
            $this->error($only === null ? 'There are no call center campaigns.' : "There is no call center campaign \"{$only}\".");

            return self::FAILURE;
        }

        $failed = 0;

        foreach ($campaigns as $campaign) {
            if ($this->option('queue')) {
                CampaignTotals::queueRefresh($campaign->id);
                $this->line("  queued: {$campaign->name}");

                continue;
            }

            $started = microtime(true);

            try {
                $kept = $totals->refresh($campaign);
            } catch (Throwable $e) {
                report($e);
                $failed++;
                $this->error("  failed: {$campaign->name}: {$e->getMessage()}");

                continue;
            }

            $this->line($kept === null
                ? "  skipped: {$campaign->name} (no totals set up)"
                : sprintf(
                    '  counted: %s: %s calls, %s %s%s (%.1f s)',
                    $campaign->name,
                    number_format($kept->calls),
                    number_format($kept->people),
                    $kept->people_label,
                    $kept->complete ? '' : ', still counting in the background',
                    microtime(true) - $started
                ));
        }

        if ($failed > 0) {
            $this->error("{$failed} campaign(s) could not be counted. See the log.");

            return self::FAILURE;
        }

        $this->info($this->option('queue') ? 'Queued.' : 'Done.');

        return self::SUCCESS;
    }

    private function bytes(string $limit): int
    {
        if ($limit === '-1') {
            return PHP_INT_MAX;
        }

        $number = (int) $limit;

        return match (strtolower(substr(trim($limit), -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
