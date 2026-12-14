<?php

namespace App\Support\CallCenter;

use App\Jobs\CallCenter\RefreshCampaignTotals;
use App\Models\CallCenterCampaignTotal;
use App\Models\Initiative;
use App\Support\InitiativeCards\InitiativeCardFigures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

// The call center campaigns' totals on the Call Center page: calls, people called, the latest call and the card's
// banner figures. Counting them means reading every call, which takes seconds per campaign and grows with every
// call and every campaign, so they are worked out in the background and kept (call_center_campaign_totals):
// - after an upload, after a deleted file is relinked, and after Tertiary's patients are counted (the jobs queue
//   a refresh);
// - when the page finds the campaign's files changed since (a report PDF added, say), or the totals not finished,
//   or older than call_center.totals_refresh_hours: it shows the kept totals and queues a refresh;
// - by `php artisan call-center:refresh-totals`, after deploying a change to how a campaign counts.
// The page itself never counts calls, so it reads the same few small tables however many campaigns there are.
class CampaignTotals
{
    // Raise it when what is kept changes (its meaning, or the figures picked for the cards), so every campaign's
    // totals are worked out again.
    public const VERSION = 1;

    public function __construct(private InitiativeCardFigures $cards) {}

    // Campaign id => its kept totals, for the Call Center page. null for a campaign with no totals set up
    // (config/call_center.php 'summary'); 'ready' false while its totals are worked out for the first time;
    // 'updating' true while newer ones are being worked out.
    public function forCampaigns(Collection $campaigns): array
    {
        $counted = $campaigns->filter(fn (Initiative $campaign) => $this->summaryClass($campaign) !== null);
        $ids = $counted->pluck('id')->all();
        $rows = $ids === [] ? collect() : CallCenterCampaignTotal::whereIn('initiative_id', $ids)->get()->keyBy('initiative_id');
        $sources = $this->sources($ids);
        $staleBefore = now()->subHours(max(1, (int) config('call_center.totals_refresh_hours', 24)));
        $totals = [];

        foreach ($campaigns as $campaign) {
            if (! in_array($campaign->id, $ids, true)) {
                $totals[$campaign->id] = null;

                continue;
            }

            $row = $rows->get($campaign->id);
            $outdated = $row === null || $row->source !== $sources[$campaign->id] || ! $row->complete;

            if ($outdated || $row->refreshed_at->lt($staleBefore)) {
                self::queueRefresh($campaign->id);
            }

            $totals[$campaign->id] = $row === null ? ['ready' => false, 'updating' => true] : [
                'ready' => true,
                'updating' => $outdated,
                'calls' => $row->calls,
                'people' => $row->people,
                'peopleLabel' => $row->people_label,
                'lastCall' => $row->last_call_on?->format('Y-m-d'),
                'stats' => $row->card_stats ?? [],
            ];
        }

        return $totals;
    }

    // Works out one campaign's totals as its page counts them and keeps them. null when the campaign has none.
    public function refresh(Initiative $campaign): ?CallCenterCampaignTotal
    {
        $summaryClass = $this->summaryClass($campaign);

        if ($summaryClass === null) {
            return null;
        }

        // Taken before counting: if a file changes meanwhile, the kept totals no longer match it and are worked
        // out again.
        $source = $this->sources([$campaign->id])[$campaign->id];

        $dashboard = app($summaryClass);
        $summary = $dashboard->summary();
        $stats = $this->cards->campaignStats($campaign);
        $complete = ! (method_exists($dashboard, 'stillCounting') && $dashboard->stillCounting());

        return CallCenterCampaignTotal::updateOrCreate(
            ['initiative_id' => $campaign->id],
            [
                'calls' => (int) $summary['calls'],
                'people' => (int) $summary['people'],
                'people_label' => (string) ($summary['peopleLabel'] ?? 'people'),
                'last_call_on' => $summary['lastCall'] ?? null,
                'card_stats' => $stats,
                'source' => $source,
                'complete' => $complete,
                'refreshed_at' => now(),
            ]
        );
    }

    // Campaign id => a fingerprint of everything uploaded to it (calls files, lists, reports, responses): any
    // upload, replaced list or deleted file changes it. One small query for all the campaigns.
    public function sources(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $files = DB::table('initiative_files')
            ->whereIn('initiative_id', $ids)
            ->groupBy('initiative_id')
            ->selectRaw('initiative_id, COUNT(*) AS n, MAX(id) AS last, MAX(updated_at) AS changed, COALESCE(SUM(row_count), 0) AS saved')
            ->get()
            ->keyBy('initiative_id');

        $sources = [];

        foreach ($ids as $id) {
            $file = $files->get($id);
            $sources[$id] = md5(json_encode([
                self::VERSION,
                (int) ($file->n ?? 0),
                (int) ($file->last ?? 0),
                (string) ($file->changed ?? ''),
                (int) ($file->saved ?? 0),
            ]));
        }

        return $sources;
    }

    // Queues a refresh of the campaign's totals. A refresh already waiting for it is not queued twice. Never
    // stops the caller (an upload that has finished, say): a refresh that cannot be queued is reported, and the
    // page queues it again on its next visit.
    public static function queueRefresh(int $campaignId): void
    {
        try {
            RefreshCampaignTotals::dispatch($campaignId);
        } catch (Throwable $e) {
            report($e);
        }
    }

    // The same, for the campaign whose totals come from this dashboard (config/call_center.php 'summary').
    public static function queueRefreshForSummary(string $summaryClass): void
    {
        foreach (config('call_center.campaigns', []) as $table => $campaign) {
            if (($campaign['summary'] ?? null) === $summaryClass && ($id = Initiative::where('table_name', $table)->value('id')) !== null) {
                self::queueRefresh((int) $id);
            }
        }
    }

    private function summaryClass(Initiative $campaign): ?string
    {
        return config("call_center.campaigns.{$campaign->table_name}.summary");
    }
}
