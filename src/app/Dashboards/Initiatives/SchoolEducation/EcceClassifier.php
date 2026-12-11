<?php

namespace App\Dashboards\Initiatives\SchoolEducation;

// The ECCE response file is free text: what each point SMU raised is about, and what kind of response the
// department gave, come from its wording. Checked against the findings design: all 452 points in the 2026
// file get the same topics, the same response type and the same "action on staff" flag as there.
class EcceClassifier
{
    // What a point SMU raised is about, in the design's order. One point often names several; a point naming
    // none of them is "other".
    public const TOPICS = [
        'furn' => ['label' => 'Furniture', 'rule' => '/furn|fumiture|seating|\bchairs?\b|\bdesks?\b|benches|\btables?\b/'],
        'teach' => ['label' => 'Teaching materials and kits', 'rule' => '/mat(e)?rial|\bkits?\b|charts?\b|posters?|books?\b|stationer/'],
        'clean' => ['label' => 'Classroom cleanliness', 'rule' => '/clean(li|e)ness|clanliness|cleaning|hygien|dirty (class|room)|dust|garbage/'],
        'fans' => ['label' => 'Fans and ventilation', 'rule' => '/\bfans?\b|ventilat/'],
        'water' => ['label' => 'Clean drinking water', 'rule' => '/water|\bwate\b/'],
        'toilet' => ['label' => 'Toilets', 'rule' => '/toilet|washroom|latrine|sanitation/'],
        'attend' => ['label' => 'Low child attendance', 'rule' => '/attendance|enrol|present physically|absent students|students? (were )?absent/'],
        'teacher' => ['label' => 'Teacher absence', 'rule' => '/teacher|teachet|irrespons|absentee\b|\bstaff/'],
        'locked' => ['label' => 'Classroom found closed', 'rule' => '/locked|losked|loked|closed|\block\b/'],
        'build' => ['label' => 'Unsafe building or too few rooms', 'rule' => '/building|classrooms|classromms|class ?room is|electric|wiring|unsafe|dangerous|additional class|roof|\bwalls?\b/'],
        'other' => ['label' => 'Other', 'rule' => null],
    ];

    // Explanation letters, warnings, show-cause notices and probes: action on staff, counted as "acted".
    private const STAFF_ACTION = '/explana|explanti|show ?cause|warn|probe/';

    // Checked in this order. A response matching none says there is no problem, or gives a reason.
    // No action stated: an outsourced school, or a reply that does not answer the point.
    private const OTHER = '/under the supervision of pef|^outsourced school|no longer under the dea|does not belong|meal stock|functioning under .*ngo|school details are as follows|not taken over by the licensee|classrooms were found open|reason no 1/';

    // Work pending or promised: repairs, funds, furniture or posts awaited.
    private const PLAN = '/will be (arranged|provided|installed|addressed|improved)|shall be installed|upcoming|under process|under[ -]construction|construction scheme|being rationali[sz]ed|being white ?washed|awaiting|availability of fund|e-transfer|coming summer|required chairs will|repairing is|wire has repeatedly/';

    // Says no problem: already in order, or a reason given (on leave, illness, an activity).
    private const NO_PROBLEM = '/already (been )?clean|absent due to illness|been already|wrong observation|record is properly maintained|furniture was complete/';

    // Says fixed or acted.
    private const FIXED = '/functionali[sz]ed|being repaired|has been|have been|has ben|\bnow\b|ensured|assured|improved|provided|cleaned|arranged|installed|removed|resolved|managed|\bdone\b|rectified|gathered|called all|nominated|hired|placed|moved|restored|purchased|increased|updated|displayed|confirmed that school|directions has been|directed|sensiti[sz]ed|warned|explana|explanti|show ?cause|probe/';

    // The topics one point raises, in the order above.
    public static function topics(?string $issue): array
    {
        $text = mb_strtolower((string) $issue);
        $found = [];

        foreach (self::TOPICS as $topic => $definition) {
            if ($definition['rule'] !== null && preg_match($definition['rule'], $text) === 1) {
                $found[] = $topic;
            }
        }

        return $found ?: ['other'];
    }

    // fixed, plan, disp (says no problem, or gives a reason) or other (no action stated).
    public static function type(?string $response): string
    {
        $text = mb_strtolower(trim((string) $response));

        return match (true) {
            preg_match(self::OTHER, $text) === 1 => 'other',
            preg_match(self::PLAN, $text) === 1 => 'plan',
            preg_match(self::STAFF_ACTION, $text) === 1 => 'fixed',
            preg_match(self::NO_PROBLEM, $text) === 1 => 'disp',
            preg_match(self::FIXED, $text) === 1 => 'fixed',
            default => 'disp',
        };
    }

    // Whether the response names action on staff (an explanation letter, a warning, a show-cause notice).
    public static function staffAction(?string $response): bool
    {
        return preg_match(self::STAFF_ACTION, mb_strtolower((string) $response)) === 1;
    }

    // [topic => label], for the page.
    public static function topicLabels(): array
    {
        return array_map(fn ($topic) => $topic['label'], self::TOPICS);
    }
}
