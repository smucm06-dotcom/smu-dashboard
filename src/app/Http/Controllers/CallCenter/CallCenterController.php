<?php

namespace App\Http\Controllers\CallCenter;

use App\Http\Controllers\Controller;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Support\CallCenter\CampaignTotals;
use App\Support\InitiativeCards\InitiativeCardFigures;
use Illuminate\Http\Request;

// The Call Center menu: a card for each call center campaign the user can open (config/call_center.php).
class CallCenterController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $campaigns = Initiative::callCenter()
            ->where('is_active', true)
            ->visibleTo($user)
            ->with('department:id,name')
            ->orderBy('name')
            ->get();

        // Someone given no campaign has nothing here; someone given one goes straight to it.
        if (! $user->isAdmin()) {
            abort_if($campaigns->isEmpty(), 403);

            if ($campaigns->count() === 1) {
                return redirect()->route('initiatives.show', $campaigns->first());
            }
        }

        // Each campaign's totals and banner figures are worked out in the background and kept (CampaignTotals), so
        // this page reads a few small tables however many campaigns and calls there are.
        $totals = app(CampaignTotals::class)->forCampaigns($campaigns);
        $looks = app(InitiativeCardFigures::class);

        $cards = $campaigns->map(function (Initiative $campaign) use ($totals, $looks) {
            $summary = $totals[$campaign->id] ?? null;
            $counted = ($summary['ready'] ?? false) && $summary['calls'] > 0;

            return [
                'initiative' => $campaign,
                'summary' => $summary,
                // The campaign page's first four banner figures, as the page counts them.
                'figures' => $counted && $summary['stats'] !== [] ? $looks->campaignFigures($summary['stats']) : null,
            ];
        });
        $kept = fn (string $figure) => $cards->sum(fn ($card) => ($card['summary']['ready'] ?? false) ? $card['summary'][$figure] : 0);

        $topbar = [
            'title' => 'Call Center',
            'description' => 'The call center phones the people that government programmes serve and asks how the programme worked for them. Each campaign below has its own page.',
            // Numbered 1 to 4 by this page's styles, like the Departments page.
            'stats' => [
                ['label' => 'Campaigns', 'value' => $campaigns->count()],
                ['label' => 'Calls made', 'value' => $kept('calls'), 'info' => 'across all campaigns'],
                ['label' => 'People called', 'value' => $kept('people'), 'info' => 'each counted once'],
                [
                    'label' => 'Call files uploaded',
                    'value' => InitiativeFile::where('type', InitiativeFile::TYPE_OUR_VISITS)
                        ->whereIn('initiative_id', $campaigns->pluck('id'))
                        ->count(),
                ],
            ],
        ];

        return view('call_center.index', compact('cards', 'topbar'));
    }
}
