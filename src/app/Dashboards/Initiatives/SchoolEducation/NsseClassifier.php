<?php

namespace App\Dashboards\Initiatives\SchoolEducation;

// The NSSE response sheet is free text: what each point SMU raised is about, and what kind of response the
// department gave, come from its wording. Checked against the findings design: all 53 points in the 2026 sheet
// get the same topic and the same kind of response as there. Rules are tried in order; a later sheet's new
// wording falls to the last, catch-all group rather than being lost.
class NsseClassifier
{
    // What a point SMU raised is about, in the design's words. Tried in this order: a point that names several
    // things (a campus type change and its enrolment) is counted under the first.
    public const TOPICS = [
        'type' => ['label' => 'Campus type changed (girls / boys / both)', 'rule' => '/school type changed|current type|initial type|designation (shifted|changed)|campus type|type changed/'],
        'enrol' => ['label' => 'Enrolment fell from round 1', 'rule' => '/enrol/'],
        'staff' => ['label' => 'Staff numbers or salaries', 'rule' => '/teacher|staff|salar/'],
        'wash' => ['label' => 'Fewer washrooms or washrooms dirty', 'rule' => '/washroom|\bwash\b|toilet|latrine/'],
        'other' => ['label' => 'Other (cleanliness, LMS, first aid)', 'rule' => '/additional issues|\blms\b|first aid|cleanliness|biometric|cctv|boundary wall|attendance system/'],
        'class' => ['label' => 'Fewer classrooms or classroom condition', 'rule' => '/classroom/'],
        'labs' => ['label' => 'Labs, library or sports', 'rule' => '/\blabs?\b|library/'],
        'ptm' => ['label' => 'Parent-teacher meetings', 'rule' => '/\bptms?\b|parent/'],
        // Sports and the playground are counted with the labs and library, as the design does.
        'sports' => ['label' => null, 'rule' => '/sport|playground/', 'as' => 'labs'],
    ];

    // A point where SMU found nothing wrong: only improvements or things as they should be. None of these words.
    private const PROBLEM = '/decreas|declin|deteriorat|dropped|reduc|consolidat|shifted|\bchanged|delay|needs?\b|dirty|dilapidated|\blow\b|remained \'no\'|to \'no\'|as \'no\'|not (functional|available|working|clean)|missing|shortage|lack/';

    // The department says nothing needs doing.
    private const NO_ACTION = '/^\W*no (action|further action) (is )?(required|needed)/';

    // The department says it acted, or told the school to.
    private const ACTED = '/sensiti[sz]ed|advised|directed|instructed|warned|show ?cause|(has|have) been (paid|issued|resolved|repaired|fixed|provided|installed|cleaned|released)|will be (verified|provided|repaired|fixed|installed|released)/';

    // The department says SMU's figure or observation was wrong.
    private const DISPUTED = '/no change|did not change|not changed|no decrease|no reduction|not correct|incorrect|mismatch|rectify|correct the record|type error|wrong|was present|were present|is (also )?available|consistent|from the very (1st|first) day|smu team counted/';

    // The topic of a point SMU raised, or null for a positive point (which needs no answer).
    public static function topic(?string $issue, string $type): ?string
    {
        if ($type === 'pos') {
            return null;
        }

        $text = mb_strtolower((string) $issue);

        foreach (self::TOPICS as $topic => $definition) {
            if (preg_match($definition['rule'], $text) === 1) {
                return $definition['as'] ?? $topic;
            }
        }

        return 'other';
    }

    // pos (SMU noted something good), none (no real answer), act (action taken or school directed), disp (says
    // SMU's figure is wrong) or expl (gives a reason or a rule).
    public static function type(?string $issue, ?string $response): string
    {
        $point = mb_strtolower(trim((string) $issue));
        $text = mb_strtolower(trim((string) $response));

        return match (true) {
            preg_match(self::NO_ACTION, $text) === 1, $point !== '' && preg_match(self::PROBLEM, $point) !== 1 => 'pos',
            $text === '', self::simple($point) !== '' && str_contains(self::simple($text), self::simple($point)) => 'none',
            preg_match(self::ACTED, $text) === 1 => 'act',
            preg_match(self::DISPUTED, $text) === 1 => 'disp',
            default => 'expl',
        };
    }

    // [topic => label], for the page, in the design's order.
    public static function topicLabels(): array
    {
        $labels = [];

        foreach (['enrol', 'class', 'wash', 'labs', 'staff', 'type', 'ptm', 'other'] as $topic) {
            $labels[$topic] = self::TOPICS[$topic]['label'];
        }

        return $labels;
    }

    private static function simple(string $text): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', $text);
    }
}
