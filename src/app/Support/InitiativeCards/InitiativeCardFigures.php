<?php

namespace App\Support\InitiativeCards;

use App\Models\Initiative;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

// The figures on the cards that open an initiative's page, worked out by that page itself, so a card
// always shows what the page's banner shows before any filter is chosen. They are kept until the page's
// data or its uploaded files change.
// - On a department's page: the four banner cards every initiative has (total, visited, reports or issues
//   found, responses), with the page's own labels.
// - On the Call Center page: a campaign's first four banner cards, which differ from campaign to campaign. They
//   are worked out in the background and kept with the campaign's totals (App\Support\CallCenter\CampaignTotals),
//   so the page never counts calls.
class InitiativeCardFigures
{
    // Initiative cards: the banner cards shown, in this order, with their icon and colour.
    public const FIGURES = [
        'c-total' => ['icon' => null, 'tone' => 'blue'],
        'c-visited' => ['icon' => 'map-pin-check', 'tone' => 'green'],
        'c-reports' => ['icon' => 'send', 'tone' => 'amber'],
        // In place of reports sent, on a page whose banner counts the schools with issues instead (ECCE).
        'c-issues' => ['icon' => 'triangle-alert', 'tone' => 'amber'],
        // In place of reports sent, on a page whose banner counts the photos from the visits (Missing Facilities).
        'c-photos' => ['icon' => 'camera', 'tone' => 'amber'],
        'c-replied' => ['icon' => 'message-square-reply', 'tone' => 'red'],
    ];

    // Each initiative's first figure counts its own things (schools, plants, offices, cities), so it
    // has its own icon. An initiative not named here gets the list icon.
    private const TOTAL_ICONS = [
        'public_school_reorganization_phase_1' => 'school',
        'public_school_reorganization_phase_2' => 'school',
        'additional_classrooms' => 'school',
        'punjab_schools_meal_program' => 'school',
        'special_education_institutes' => 'school',
        'early_childhood_care_education' => 'school',
        'missing_facilities' => 'school',
        'nawaz_sharif_school_eminence' => 'school',
        'spoken_english_initiative_pef' => 'school',
        'punjab_saaf_pani_authority' => 'droplets',
        'lgcd_uc_mc_office_service_delivery' => 'landmark',
        'lgcd_punjab_development_program' => 'building-2',
        'hep_field_hospitals' => 'hospital',
        'hep_clinic_on_wheels' => 'ambulance',
    ];

    // Campaign cards: how many banner cards, and each kind's icon and colour by what it counts. A kind
    // not named here gets the default look.
    private const CAMPAIGN_FIGURES = 4;

    private const CAMPAIGN_LOOKS = [
        'c-dep' => ['icon' => 'clipboard-list', 'tone' => 'blue'],
        'c-ppl' => ['icon' => 'user-check', 'tone' => 'green'],
        'c-stu' => ['icon' => 'user-check', 'tone' => 'green'],
        'c-people' => ['icon' => 'user-check', 'tone' => 'green'],
        'c-calls' => ['icon' => 'phone-outgoing', 'tone' => 'green'],
        'c-fb' => ['icon' => 'message-circle', 'tone' => 'green'],
        'c-connected' => ['icon' => 'phone-call', 'tone' => 'green'],
        'c-rep' => ['icon' => 'repeat', 'tone' => 'amber'],
        'c-sat' => ['icon' => 'smile', 'tone' => 'teal', 'bar' => true],
        'c-reports' => ['icon' => 'send', 'tone' => 'amber'],
    ];

    private const CAMPAIGN_DEFAULT_LOOK = ['icon' => 'circle-dot', 'tone' => 'blue'];

    // Initiative id => its figures, for the initiatives whose page shows banner figures.
    public function forInitiatives(Collection $initiatives): array
    {
        return $this->forEach($initiatives, fn (Initiative $initiative, array $stats) => $this->initiativeFigures($initiative, $stats));
    }

    // A campaign's first banner figures as its page counts them, to be kept for its card on the Call Center page
    // (App\Support\CallCenter\CampaignTotals works them out in the background). null when its page has none.
    public function campaignStats(Initiative $campaign): ?array
    {
        $controller = config("initiatives.{$campaign->table_name}");

        if ($controller === null || ! is_subclass_of($controller, HasCardFigures::class)) {
            return null;
        }

        return array_map(
            fn (array $stat) => array_intersect_key($stat, array_flip(['id', 'label', 'value', 'display'])),
            array_slice(array_values(app($controller)->cardFigures($campaign)), 0, self::CAMPAIGN_FIGURES)
        );
    }

    private function forEach(Collection $initiatives, callable $pick): array
    {
        $figures = [];

        foreach ($initiatives as $initiative) {
            if (($found = $this->figures($initiative, $pick)) !== null) {
                $figures[$initiative->id] = $found;
            }
        }

        return $figures;
    }

    private function figures(Initiative $initiative, callable $pick): ?array
    {
        $controller = config("initiatives.{$initiative->table_name}");

        if ($controller === null || ! is_subclass_of($controller, HasCardFigures::class)) {
            return null;
        }

        $page = app($controller);

        // Uploaded report PDFs are counted on some pages, and are not part of the data's version.
        $files = $initiative->files()->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last, MAX(updated_at) AS changed')->first();
        $key = 'initiative-card:'.$initiative->id.':'.md5(implode('|', [$page->cardFiguresVersion(), $files->n, $files->last, $files->changed]));

        return Cache::remember($key, now()->addDays(30), fn () => $pick($initiative, $page->cardFigures($initiative)));
    }

    private function initiativeFigures(Initiative $initiative, array $stats): array
    {
        $byId = collect($stats)->keyBy('id');
        $figures = [];

        foreach (self::FIGURES as $id => $look) {
            if ($byId->has($id)) {
                $figures[] = $this->figure($byId[$id], ['icon' => $look['icon'] ?? self::TOTAL_ICONS[$initiative->table_name] ?? 'list'] + $look);
            }
        }

        return $figures;
    }

    // A campaign card's figures, from its kept banner figures (campaignStats()).
    public function campaignFigures(array $stats): array
    {
        return array_map(
            fn (array $stat) => $this->figure($stat, self::CAMPAIGN_LOOKS[$stat['id'] ?? ''] ?? self::CAMPAIGN_DEFAULT_LOOK),
            array_slice(array_values($stats), 0, self::CAMPAIGN_FIGURES)
        );
    }

    // A banner card as the card shows it: the page's own text for it when it has one (a rate such as
    // "85.7%"), otherwise the number with thousands separators. A rate can have a bar, filled to its value.
    private function figure(array $stat, array $look): array
    {
        $value = $stat['value'];

        return [
            'label' => $stat['label'],
            'value' => isset($stat['display']) ? (string) $stat['display'] : (is_numeric($value) ? number_format((float) $value) : (string) ($value ?? '—')),
            'icon' => $look['icon'],
            'tone' => $look['tone'],
            'bar' => ! empty($look['bar']) && is_numeric($value) ? max(0, min(100, round((float) $value, 1))) : null,
        ];
    }
}
