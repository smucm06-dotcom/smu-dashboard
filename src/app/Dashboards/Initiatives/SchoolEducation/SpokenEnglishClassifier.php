<?php

namespace App\Dashboards\Initiatives\SchoolEducation;

// The Spoken English response sheet is free text: what each issue SMU raised is about comes from its category, and
// the kind of response the department gave comes from its wording. Checked against the findings design: all 48
// rows of the 2026 sheet get the same topic and the same kind of response as there. Rules are tried in order; new
// wording that fits none of them goes to "Other response" rather than being lost.
class SpokenEnglishClassifier
{
    // What an issue is about, in the design's words, tried in this order against the sheet's finding category (and,
    // for an issue the department added without one, against the finding itself).
    public const TOPICS = [
        'att' => ['label' => 'Low attendance', 'rule' => '/attendance|\bpresent\b/'],
        'score' => ['label' => 'Low English score', 'rule' => '/linguistic|proficiency|\bscor(e|es|ing)\b|band/'],
        'sess' => ['label' => 'Few training sessions held', 'rule' => '/training completion|\bsessions?\b/'],
        'rep' => ['label' => 'School could not report training figures', 'rule' => '/reporting|unaware/'],
        'susp' => ['label' => 'Training not running on the visit day', 'rule' => '/suspen/'],
    ];

    // An issue whose category fits none of the above, and that has no category of its own to show.
    public const OTHER_TOPIC = 'Other issue';

    // The kinds of response, in the design's order: [short name, label, line under it, colour, badge].
    public const KINDS = [
        'act' => ['Directed', 'Firm or school directed', 'Firm told to improve scores, school told to ensure attendance. No result reported yet.', 'r-dir', 'b-info'],
        'disp' => ['Says SMU is wrong', 'Says SMU\'s count was wrong', 'School gives its own count, or says the monitor counted one group only', 'r-disp', 'b-warn'],
        'expl' => ['Reason given', 'Gives a reason', 'Winter vacation, transport, trainer\'s roster, SSC exams', 'r-plan', 'b-mute'],
        'fig' => ['Own figure only', 'Only quotes its own dashboard figure', 'Gives the sessions held from its own dashboard, no action', 'r-nota', 'b-crit'],
        // Wording that fits none of the four (the user's choice): shown only when there is such a response.
        'other' => ['Other response', 'Other response', 'Wording that fits none of the groups above', 'r-other', 'b-mute'],
    ];

    // Quotes the sessions held from its own dashboard ("on average 32 sessions have been completed").
    private const OWN_FIGURE = '/dashboard/';

    private const SESSIONS_HELD = '/\bsessions?\s+(have|has)\s+be{1,2}n\s+(completed|delivered|conducted|held)/';

    // Gives its own count ("155 students out of 196", "44 participants") or says the monitor counted one group only.
    private const OWN_COUNT = '/\b\d+\s+(students?|participants?)\b|\bout of\s+\d+|\b(marked|counted)\b[^.]{0,80}\b(only|one group)\b/';

    // Gives a reason for what SMU saw.
    private const REASON = '/\bdue to\b|vacation|holiday|transport|roster|examination|\bexams?\b|not available/';

    // Says the firm or the school was told to act, or warned.
    private const DIRECTED = '/\bdirect(ed|s|ion|ions)?\b|\bconveyed\b|\binstruct(ed|ion|ions)?\b|\bensure\b|\badvised\b|\basked to\b|show[- ]?cause|\bwarn(ed|ing)?\b|\bpenalt(y|ies)\b/';

    // The topic key of an issue: one of TOPICS, or the category as typed when it fits none ("x:" and the category).
    public static function topic(?string $category, ?string $finding): string
    {
        foreach ([$category, $category === null ? $finding : null] as $text) {
            $text = mb_strtolower(trim((string) $text));

            if ($text === '') {
                continue;
            }

            foreach (self::TOPICS as $topic => $definition) {
                if (preg_match($definition['rule'], $text) === 1) {
                    return $topic;
                }
            }
        }

        $category = trim((string) $category);

        return $category === '' ? 'other' : 'x:'.$category;
    }

    // act, disp, expl, fig or other: the kind of response the department gave.
    public static function kind(?string $response): string
    {
        $text = mb_strtolower(trim((string) $response));

        return match (true) {
            $text === '' => 'other',
            preg_match(self::OWN_FIGURE, $text) === 1 && preg_match(self::SESSIONS_HELD, $text) === 1 => 'fig',
            preg_match(self::OWN_COUNT, $text) === 1 => 'disp',
            preg_match(self::REASON, $text) === 1 => 'expl',
            preg_match(self::DIRECTED, $text) === 1 => 'act',
            default => 'other',
        };
    }

    // [topic => label] for the topics in use, the design's first, in its order, then the others as typed.
    public static function topicLabels(array $used): array
    {
        $labels = [];

        foreach (self::TOPICS as $topic => $definition) {
            $labels[$topic] = $definition['label'];
        }

        foreach ($used as $topic) {
            if (! isset($labels[$topic])) {
                $labels[$topic] = $topic === 'other' ? self::OTHER_TOPIC : mb_substr($topic, 2);
            }
        }

        return $labels;
    }
}
