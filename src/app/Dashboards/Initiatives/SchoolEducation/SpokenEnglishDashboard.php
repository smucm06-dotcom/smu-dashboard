<?php

namespace App\Dashboards\Initiatives\SchoolEducation;

use App\Imports\Initiatives\SchoolEducation\SpokenEnglishNames;
use App\Models\DepartmentResponseImage;
use App\Models\Initiatives\SchoolEducation\SpokenEnglishResponse;
use App\Models\Initiatives\SchoolEducation\SpokenEnglishSchool;
use App\Models\Initiatives\SchoolEducation\SpokenEnglishVisit;
use App\Support\Responses\Forms\SpokenEnglishResponseForm;
use App\Support\Responses\Forms\ResponseEvidence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Joins the department's list of schools, our visits and the department's response, one entry per school, in the
// shape the Spoken English design reads, with the design's own rules:
// - A visit is the listed school with the same school code. Where the visit file lists a school more than once,
//   the row lowest in the file (highest Sr) is used (the user's choice); with dates chosen, the lowest of its rows
//   made in those dates. A visit with no date counts only while no dates are chosen.
// - The department's response is matched to its school by school code. A row with no code, or a code not on the
//   list, still counts, listed by its school name without a pin.
// - A school's pin is "probably in the wrong place" when it is more than 90 km from the middle of its district's
//   other schools.
// The page's script works out every figure from this, so changing a filter needs no new download. The result is
// kept until a file changes.
class SpokenEnglishDashboard
{
    // Change this when the shape of the data changes, so browsers and the cache don't keep the old copy.
    private const DATA_VERSION = 2;

    // The design's issue rules: fewer than 75% of registered students present, and an average score below 7.5.
    public const ATTENDANCE_LOW = 0.75;

    public const SCORE_LOW = 7.5;

    // A pin further than this from the middle of its district's schools.
    private const FAR_PIN_KM = 90;

    // The two training firms, in the design's words, found by name. Another firm is shown as typed.
    private const FIRMS = [
        'P' => ['rule' => '/premier/', 'label' => 'Premier DLC & Beaconhouse National University (joint venture)'],
        'B' => ['rule' => '/berlitz/', 'label' => 'Berlitz International Pakistan & Whinstone (joint venture)'],
    ];

    // Changes whenever any of the sources change.
    public function version(): string
    {
        $parts = [self::DATA_VERSION];

        foreach ([SpokenEnglishSchool::class, SpokenEnglishVisit::class, SpokenEnglishResponse::class] as $model) {
            $parts[] = json_encode($model::query()->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last, MAX(updated_at) AS changed')->first());
        }

        // Photos submitted with replies (Submit response).
        $parts[] = json_encode($this->images()->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last')->first());
        // Evidence PDFs submitted with replies.
        $parts[] = json_encode(ResponseEvidence::of((new SpokenEnglishResponse)->getTable())->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last')->first());

        return md5(implode('|', $parts));
    }

    public function data(): array
    {
        return Cache::remember('spoken-english-dashboard:'.$this->version(), now()->addDay(), fn () => $this->build());
    }

    // The design's five banner cards for all of Punjab: [value, line under it] (the students present card also
    // has the figure as shown). The page's script works out the same from the same data, so nothing jumps when it
    // loads.
    public function headline(array $data): array
    {
        $listed = 0;
        $visited = 0;
        $registered = 0;
        $present = 0;
        $issues = 0;
        $responded = 0;
        $lags = [];
        $districts = [];

        foreach (array_merge($data['schools'], $data['nomatch']) as $school) {
            if ($school['r'] === []) {
                continue;
            }

            $responded++;
            $first = $school['r'][0];

            if ($first['rd'] !== null && $first['dd'] !== null) {
                $lags[] = $this->days($first['rd'], $first['dd']);
            }
        }

        foreach ($data['schools'] as $school) {
            if (empty($school['x'])) {
                $listed++;
                $districts[$school['d']] = true;
            }

            if ($school['v'] === null) {
                continue;
            }

            $visited++;
            $registered += $school['v']['rg'] ?? 0;
            $present += $school['v']['pr'] ?? 0;
            $issues += $this->issuesOf($school['v']) === [] ? 0 : 1;
        }

        $lag = $this->median($lags);

        return [
            'total' => [$listed, $data['meta']['hasList'] ? 'Schools in the department sheet, in '.$this->plural(count($districts), 'district', 'districts') : 'No department sheet yet'],
            'visited' => [$visited, $this->percent($visited, $listed).'% of total schools'],
            'att' => [$registered ? $this->percent($present, $registered).'%' : '–', $visited
                ? number_format($present).' of '.number_format($registered).' registered students were present on the visit day'
                : 'No school visited in this selection'],
            'issues' => [$issues, $visited ? $this->percent($issues, $visited).'% of visited schools had low attendance or a low English score' : ''],
            'replied' => [$responded, $responded
                ? 'Schools SMU reported to the department'.($lag === null ? '' : '; it usually responded within '.$this->plural($lag, 'day', 'days'))
                : 'None in this selection'],
        ];
    }

    // The design's issues at a visit: att (low attendance) and sc (low English score), as the page's script finds them.
    public function issuesOf(array $visit): array
    {
        $issues = [];

        if (($visit['rg'] ?? 0) > 0 && $visit['pr'] !== null && $visit['pr'] / $visit['rg'] < self::ATTENDANCE_LOW) {
            $issues[] = 'att';
        }

        if ($visit['sc'] !== null && $visit['sc'] < self::SCORE_LOW) {
            $issues[] = 'sc';
        }

        return $issues;
    }

    private function build(): array
    {
        $schools = [];
        $byCode = [];
        $firms = [];

        foreach (SpokenEnglishSchool::query()->toBase()->orderBy('source_sr')->orderBy('id')->get() as $row) {
            $byCode[self::code($row->school_code)] = count($schools);
            $schools[] = $this->school(
                $row->school_code,
                $row->school_name,
                $row->district,
                $row->tehsil,
                $row->division,
                $this->firm($row->organization, $firms),
                $row->latitude,
                $row->longitude
            );
        }

        $hasList = $schools !== [];
        $this->markFarPins($schools);

        // Each school's visits (av), its row lowest in the file (highest Sr) first; that one is its visit (v) while no
        // dates are chosen.
        foreach (SpokenEnglishVisit::query()->toBase()->orderByRaw('source_sr IS NULL')->orderByDesc('source_sr')->orderByDesc('id')->get() as $row) {
            $code = self::code($row->school_code);

            // A school SMU visited that is not on the department's list: shown from the visit file.
            if (! isset($byCode[$code])) {
                $byCode[$code] = count($schools);
                $schools[] = $this->school(
                    $row->school_code,
                    $row->school_name,
                    $row->district,
                    $row->tehsil,
                    null,
                    $this->firm($row->training_organization, $firms),
                    $row->latitude,
                    $row->longitude
                ) + ['x' => 1];
            }

            $visit = [
                // The row the map's download gives for the school.
                'id' => (int) $row->id,
                // The visit date (YYYY-MM-DD), or null where the file has none.
                'dt' => self::date($row->visited_at),
                'ss' => self::whole($row->training_sessions_completed),
                'rg' => self::whole($row->registered_students),
                'pr' => self::whole($row->present_students),
                // Rounded to two places, as the design shows and judges it.
                'sc' => $row->average_score === null ? null : round((float) $row->average_score, 2),
            ];

            $schools[$byCode[$code]]['av'][] = $visit;
            $schools[$byCode[$code]]['v'] ??= $visit;
        }

        // The department's response, issue by issue, in the sheet's order.
        $imagesOf = $this->images()->whereNotNull('report_key')->orderBy('position')->orderBy('id')->toBase()->get(['id', 'report_key'])
            ->groupBy('report_key')->map(fn ($images) => $images->pluck('id')->all())->all();
        $pdfsOf = ResponseEvidence::idsBy((new SpokenEnglishResponse)->getTable(), 'report_key');
        $nomatch = [];
        $topics = [];
        $reports = [];

        foreach (SpokenEnglishResponse::query()->toBase()->orderBy('id')->get() as $row) {
            $reported = self::date($row->smu_visit_date);
            $finding = self::written($row->smu_finding);
            $category = self::written($row->finding_category);
            $topic = SpokenEnglishClassifier::topic($category, $finding);
            $topics[$topic] = true;

            if ($reported !== null) {
                $reports[$reported] = true;
            }

            $code = $row->school_code === null ? null : self::code($row->school_code);
            $index = $code === null ? null : ($byCode[$code] ?? null);
            $reply = self::written($row->department_response);

            $entry = [
                'c' => $topic,
                // The finding as SMU worded it, or its category where it has no wording of its own.
                'i' => $finding ?? $category,
                'x' => $reply,
                't' => SpokenEnglishClassifier::kind($reply),
                'rd' => $reported,
                'dd' => self::date($row->department_response_date),
                // Photos submitted with the report's reply, by id (see initiatives.responses.image).
                'im' => $index === null ? [] : ($imagesOf[SpokenEnglishResponseForm::keyOf((string) $schools[$index]['k'], $reported)] ?? []),
                // Evidence PDFs submitted with it, by id (see initiatives.responses.evidence).
                'pd' => $index === null ? [] : ($pdfsOf[SpokenEnglishResponseForm::keyOf((string) $schools[$index]['k'], $reported)] ?? []),
            ];

            if ($index !== null) {
                $schools[$index]['r'][] = $entry;

                continue;
            }

            // Not on the list: one entry per school name and district.
            $name = SpokenEnglishNames::title(self::written($row->school_name) ?? 'Name not given');
            $district = self::written($row->district);
            $key = mb_strtolower($name.'|'.$district);
            $nomatch[$key] ??= ['n' => $name, 'd' => $district, 'r' => []];
            $nomatch[$key]['r'][] = $entry;
        }

        ksort($reports);
        $topicLabels = SpokenEnglishClassifier::topicLabels(array_keys($topics));

        // A school's issues, as the design lists them: by SMU report date, then in the order of the topics (the
        // sheet's order where both are the same). The first is the school's first report.
        $order = array_flip(array_keys($topicLabels));
        $sort = fn (array $a, array $b) => [$a['rd'] === null, $a['rd'], $order[$a['c']]] <=> [$b['rd'] === null, $b['rd'], $order[$b['c']]];

        foreach ($schools as &$school) {
            usort($school['r'], $sort);
        }

        unset($school);

        foreach ($nomatch as &$unit) {
            usort($unit['r'], $sort);
        }

        unset($unit);

        return [
            'meta' => [
                'topics' => $topicLabels,
                'firms' => $firms,
                'kinds' => SpokenEnglishClassifier::KINDS,
                'attLow' => self::ATTENDANCE_LOW,
                'scoreLow' => self::SCORE_LOW,
                'reports' => array_keys($reports),
                'hasList' => $hasList,
            ],
            'schools' => $schools,
            'nomatch' => array_values($nomatch),
        ];
    }

    private function school(?string $code, ?string $name, ?string $district, ?string $tehsil, ?string $division, ?string $firm, $latitude, $longitude): array
    {
        $located = $latitude !== null && $longitude !== null;

        return [
            'k' => (string) $code,
            'n' => SpokenEnglishNames::title(self::written($name) ?? 'Name not given'),
            'd' => self::written($district),
            'th' => self::written($tehsil) === null ? null : SpokenEnglishNames::title($tehsil),
            'dv' => self::written($division) === null ? null : SpokenEnglishNames::title($division),
            'fm' => $firm,
            'la' => $located ? round((float) $latitude, 5) : null,
            'lo' => $located ? round((float) $longitude, 5) : null,
            'v' => null,
            'av' => [],
            'r' => [],
        ];
    }

    // The firm's key: P or B for the design's two, or the name as typed; its label is added to $firms.
    private function firm(?string $name, array &$firms): ?string
    {
        $name = self::written($name);

        if ($name === null) {
            return null;
        }

        foreach (self::FIRMS as $key => $firm) {
            if (preg_match($firm['rule'], mb_strtolower($name)) === 1) {
                $firms[$key] ??= $firm['label'];
                uksort($firms, fn ($a, $b) => $this->firmOrder($a) <=> $this->firmOrder($b));

                return $key;
            }
        }

        $firms['x:'.$name] ??= $name;

        return 'x:'.$name;
    }

    private function firmOrder(string $key): array
    {
        $known = array_search($key, array_keys(self::FIRMS), true);

        return $known === false ? [1, $key] : [0, $known];
    }

    // Marks a pin far from its district's other schools: further than FAR_PIN_KM from the middle (the median
    // latitude and the median longitude) of all the district's schools with a location.
    private function markFarPins(array &$schools): void
    {
        $byDistrict = [];

        foreach ($schools as $index => $school) {
            if ($school['la'] !== null && $school['d'] !== null) {
                $byDistrict[$school['d']][] = $index;
            }
        }

        foreach ($byDistrict as $indexes) {
            $middle = [
                $this->medianOf(array_map(fn ($i) => $schools[$i]['la'], $indexes)),
                $this->medianOf(array_map(fn ($i) => $schools[$i]['lo'], $indexes)),
            ];

            foreach ($indexes as $index) {
                if ($this->kilometres($schools[$index]['la'], $schools[$index]['lo'], $middle[0], $middle[1]) > self::FAR_PIN_KM) {
                    $schools[$index]['farpin'] = 1;
                }
            }
        }
    }

    private function kilometres(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function medianOf(array $values): float
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    // Photos submitted with Spoken English replies.
    private function images()
    {
        return DepartmentResponseImage::query()->where('response_table', (new SpokenEnglishResponse)->getTable());
    }

    private static function code(?string $code): string
    {
        return mb_strtoupper(trim((string) $code));
    }

    private static function whole($value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private static function date($value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toDateString();
    }

    private static function written(?string $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' || strcasecmp($text, 'null') === 0 ? null : $text;
    }

    private function days(string $from, string $to): int
    {
        return (int) round((strtotime($to) - strtotime($from)) / 86400);
    }

    // As the page's script works it out, so the two always agree.
    private function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 ? $values[$middle] : (int) round(($values[$middle - 1] + $values[$middle]) / 2);
    }

    private function percent(int $part, int $whole): string
    {
        if ($whole === 0) {
            return '0';
        }

        $percent = $part / $whole * 100;

        return match (true) {
            $percent > 0 && $percent < 0.5 => '<1',
            $percent > 99.5 && $percent < 100 => '>99',
            default => (string) round($percent),
        };
    }

    private function plural(int $count, string $one, string $many): string
    {
        return number_format($count).' '.($count === 1 ? $one : $many);
    }
}
