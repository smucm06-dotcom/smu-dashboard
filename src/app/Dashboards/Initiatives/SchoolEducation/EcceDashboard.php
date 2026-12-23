<?php

namespace App\Dashboards\Initiatives\SchoolEducation;

use App\Imports\Initiatives\SchoolEducation\EcceResponseImport;
use App\Imports\Initiatives\SchoolEducation\PunjabNewDistricts;
use App\Models\DepartmentResponseImage;
use App\Models\Initiatives\SchoolEducation\EcceResponse;
use App\Models\Initiatives\SchoolEducation\EcceSchool;
use App\Models\Initiatives\SchoolEducation\EcceVisit;
use App\Support\Responses\Forms\ResponseEvidence;
use Illuminate\Support\Carbon;

// Joins the department file, our visits and the department's response, one entry per school, in the shape the
// ECCE design reads. As in the design: a visit to a school that is not in the department file is left out of the
// findings, two entries for a school on the same day count as one visit, and a school of a tehsil that is now a
// district (Kot Adu, Taunsa) is under that district.
class EcceDashboard
{
    // Change this when the shape of the data changes, so browsers don't keep the old copy.
    private const DATA_VERSION = 1;

    // The visit file's issue columns, and the design's name for each.
    private const ISSUES = [
        'lack_of_furniture' => 'furn',
        'no_teaching_materials' => 'teach',
        'poor_cleanliness' => 'clean',
        'lack_of_fans_ventilation' => 'fans',
        'no_clean_drinking_water' => 'water',
        'unusable_dirty_toilet' => 'toilet',
        'low_child_attendance' => 'attend',
        'teacher_absenteeism' => 'teacher',
        'classroom_closed' => 'locked',
    ];

    // The visit file's facility checklist, and the design's name for each item.
    private const FACILITIES = [
        'facility_ecce_kits' => 'kits',
        'facility_children_seating_furniture' => 'seat',
        'facility_charts_posters_materials' => 'charts',
        'facility_teaching_materials' => 'tmat',
        'facility_clean_drinking_water' => 'water',
        'facility_children_toilet' => 'toilet',
        'facility_fans_ventilation' => 'fans',
        'facility_classroom_cleaning' => 'cleaning',
    ];

    // Changes whenever any of the sources change.
    public function version(): string
    {
        $parts = [self::DATA_VERSION];

        foreach ([EcceSchool::class, EcceVisit::class, EcceResponse::class] as $model) {
            $table = $model::query()->toBase();
            $parts[] = (clone $table)->count();
            $parts[] = (clone $table)->max('updated_at');
        }

        // Photos submitted with replies (Submit response).
        $images = $this->images()->toBase();
        $parts[] = (clone $images)->count();
        $parts[] = (clone $images)->max('id');
        // Evidence PDFs submitted with replies.
        $documents = ResponseEvidence::of((new EcceResponse)->getTable())->toBase();
        $parts[] = (clone $documents)->count();
        $parts[] = (clone $documents)->max('id');

        return md5(implode('|', $parts));
    }

    public function data(): array
    {
        $schools = [];
        $byCode = [];
        $tehsils = PunjabNewDistricts::forTehsils(EcceSchool::query()->toBase()->whereNotNull('tehsil')->distinct()->pluck('tehsil'));

        foreach (EcceSchool::query()->toBase()->orderBy('id')->get() as $row) {
            $byCode[$row->emis_code] = count($schools);
            $schools[] = [
                'k' => $row->emis_code,
                'n' => $row->school_name ?? 'Not recorded',
                'd' => self::districtOf($row->district, $row->tehsil, $tehsils) ?? 'Not recorded',
                'th' => $row->tehsil ?? '',
                'la' => $row->latitude === null ? null : round((float) $row->latitude, 6),
                'lo' => $row->longitude === null ? null : round((float) $row->longitude, 6),
                'o' => preg_match('/outsourc/i', (string) $row->outsource_status) === 1 ? 1 : 0,
                'v' => [],
                'r' => [],
            ];
        }

        $keys = [];

        foreach (EcceVisit::query()->toBase()->orderBy('visited_at')->orderBy('id')->get() as $row) {
            $index = $byCode[$row->emis_code] ?? null;

            // A visit to a school that is not in the department file is left out of the findings. The records
            // table below still lists it.
            if ($index === null) {
                continue;
            }

            $visit = $this->visit($row);
            $visits = &$schools[$index]['v'];

            // Two entries for the same school on the same day are one visit: the later one is kept.
            if ($visits !== [] && $visits[array_key_last($visits)]['dt'] === $visit['dt']) {
                $visits[array_key_last($visits)] = $visit;
            } else {
                $visits[] = $visit;
                $keys[] = (int) str_replace('-', '', $visit['dt']);
            }

            unset($visits);
        }

        $extra = [];
        $reports = [];
        $respMax = '';

        foreach ($this->responses() as $response) {
            $reports[$response['rd']] = true;

            if ($response['dd'] !== null && $response['dd'] > $respMax) {
                $respMax = $response['dd'];
            }

            $index = $byCode[$response['e']] ?? null;

            // A response on a school that is not in the department file has no pin, but still counts.
            if ($index === null) {
                $extra[] = $response + ['n' => 'EMIS '.$response['e']];

                continue;
            }

            // The visit the report followed (the latest one on or before the report date), and the first visit
            // after the department's response, if SMU has been back since.
            $dates = array_column($schools[$index]['v'], 'dt');
            $response['tv'] = $this->lastOnOrBefore($dates, $response['rd']);
            $response['fu'] = $response['dd'] === null ? null : $this->firstAfter($dates, $response['dd']);

            $schools[$index]['r'][] = $response;
        }

        ksort($reports);

        return [
            'schools' => $schools,
            'extra' => $extra,
            'meta' => [
                'minKey' => $keys === [] ? 0 : min($keys),
                'maxKey' => $keys === [] ? 0 : max($keys),
                'respMax' => $respMax,
                'reports' => array_values(array_filter(array_keys($reports))),
                'topics' => EcceClassifier::topicLabels(),
            ],
        ];
    }

    // The design's five banner cards for all of Punjab and every visit: [value, line under it]. The page's
    // script works out the same from the same data, so nothing jumps when it loads.
    public function headline(array $data): array
    {
        $schools = $data['schools'];
        $districts = count(array_unique(array_column($schools, 'd')));
        $visited = 0;
        $visits = 0;
        $issues = 0;
        $twice = 0;
        $dates = [];
        $responded = [];
        $points = 0;
        $lags = [];

        foreach ($schools as $school) {
            foreach ($school['r'] as $response) {
                $points++;
                $responded[$school['k']] = true;
                $lags[] = $this->lag($response);
            }

            if ($school['v'] === []) {
                continue;
            }

            $visited++;
            $visits += count($school['v']);
            $twice += count($school['v']) > 1 ? 1 : 0;
            $issues += end($school['v'])['iss'] === [] ? 0 : 1;

            foreach ($school['v'] as $visit) {
                $dates[$visit['dt']] = true;
            }
        }

        foreach ($data['extra'] as $response) {
            $points++;
            $responded['extra:'.$response['e']] = true;
            $lags[] = $this->lag($response);
        }

        ksort($dates);
        $lag = $this->median(array_values(array_filter($lags, fn ($days) => $days !== null)));

        return [
            'total' => [count($schools), count($schools) === 0 ? 'No department file yet' : 'Department file, in '.$this->plural($districts, 'district', 'districts')],
            'visited' => [$visited, $visited === 0 ? 'None yet'
                : $this->percent($visited, count($schools)).'% of total schools, '.$this->plural($visits, 'visit', 'visits').' '.$this->dateText(array_keys($dates))],
            'issues' => [$issues, $visited === 0 ? '' : 'Schools with at least one issue at the latest visit, '.$this->percent($issues, $visited).'% of visited'],
            'replied' => [count($responded), $points === 0 ? 'None in this selection'
                : 'Schools, on '.$this->plural($points, 'point', 'points').' SMU raised'.($lag === null ? '' : '; usually within '.$this->plural($lag, 'day', 'days'))],
            'twice' => [$twice, $twice === 0 ? 'No school visited twice here yet' : 'Schools SMU went back to, to see what changed on the ground'],
        ];
    }

    // A school's district on the page: the district made from its tehsil (Kot Addu, Taunsa), or the list's own.
    public static function districtOf(?string $district, ?string $tehsil, array $tehsils): ?string
    {
        return ($tehsil !== null ? ($tehsils[$tehsil] ?? null) : null) ?? $district;
    }

    private function visit(object $row): array
    {
        $int = fn ($value) => $value === null ? null : (int) $value;
        $functional = mb_strtolower(trim((string) $row->ecce_classroom_functional));
        $fn = match (true) {
            $functional === 'yes' => 1,
            $functional === 'no' => 0,
            str_contains($functional, 'closed') => 2,
            default => null,
        };

        $issues = [];
        foreach (self::ISSUES as $column => $issue) {
            if ((int) $row->{$column} === 1) {
                $issues[] = $issue;
            }
        }
        if ($fn === 0) {
            $issues[] = 'nofn';
        }
        if ($fn === 2) {
            $issues[] = 'schclosed';
        }

        // Where the checklist was left blank, the room is not counted as missing everything.
        $facilities = null;
        if ($row->facilities_available !== null) {
            $facilities = [];
            foreach (self::FACILITIES as $column => $facility) {
                if ((int) $row->{$column} === 1) {
                    $facilities[] = $facility;
                }
            }
        }

        return [
            'id' => (int) $row->id,
            'dt' => substr((string) $row->visited_at, 0, 10),
            'ag' => preg_match('/\bdfp\b|focal/i', (string) $row->district_agent) === 1 ? 'dfp' : 'fa',
            'fn' => $fn,
            'se' => $int($row->students_registered_as_school),
            're' => $int($row->students_registered_as_ecce),
            'ab' => $int($row->number_of_students_absent_ecce),
            'tt' => $int($row->total_teachers_in_school),
            'ta' => $int($row->number_of_ecce_teachers_assigned),
            'tb' => $int($row->number_of_ecce_teachers_absent),
            'cl' => match (mb_strtolower(trim((string) $row->classroom_cleanliness))) {
                'good' => 'G',
                'average' => 'A',
                'poor' => 'P',
                default => null,
            },
            'fu' => $int($row->furniture_available),
            'sta' => $int($row->stationery_available),
            'fac' => $facilities,
            'iss' => $issues,
        ];
    }

    // Each point SMU raised, with the department's response, in the file's order.
    private function responses(): array
    {
        $import = app(EcceResponseImport::class);

        // Photos submitted with a report on the page belong to the report: its school and SMU report date.
        $imagesOf = $this->images()->whereNotNull('report_key')->orderBy('position')->orderBy('id')->toBase()->get(['id', 'report_key'])
            ->groupBy('report_key')->map(fn ($images) => $images->pluck('id')->all())->all();
        $pdfsOf = ResponseEvidence::idsBy((new EcceResponse)->getTable(), 'report_key');

        $responses = [];

        foreach (EcceResponse::query()->toBase()->orderBy('id')->get() as $row) {
            $reported = $row->reported_at === null ? null : Carbon::parse($row->reported_at)->toDateString();
            $issue = self::written($row->issue);
            $reply = self::written($row->response);

            $responses[] = [
                'e' => (string) $row->emis_code,
                'd' => $row->district ?? 'Not recorded',
                'sr' => $row->source_sr === null ? null : (int) $row->source_sr,
                'rd' => $reported,
                'dd' => $row->responded_at === null ? null : Carbon::parse($row->responded_at)->toDateString(),
                'i' => $issue,
                'c' => EcceClassifier::topics($issue),
                // A point with no response yet has no action stated.
                't' => $reply === null ? 'other' : EcceClassifier::type($reply),
                'sa' => EcceClassifier::staffAction($reply) ? 1 : 0,
                'x' => $reply,
                // Photos submitted with the report's reply, by id (see initiatives.responses.image).
                'im' => $imagesOf[$import->keyOfReport(
                    ['source_sr' => $row->source_sr, 'district' => $row->district, 'emis_code' => $row->emis_code],
                    $reported
                )] ?? [],
                // Evidence PDFs submitted with it, by id (see initiatives.responses.evidence).
                'pd' => $pdfsOf[$import->keyOfReport(
                    ['source_sr' => $row->source_sr, 'district' => $row->district, 'emis_code' => $row->emis_code],
                    $reported
                )] ?? [],
            ];
        }

        return $responses;
    }

    // A remark or response as written, or null when the cell is empty or says "Null", the files' word for an
    // empty cell (the saved value stays as typed).
    private static function written(?string $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' || strcasecmp($text, 'null') === 0 ? null : $text;
    }

    // Photos submitted with ECCE replies.
    private function images()
    {
        return DepartmentResponseImage::query()->where('response_table', (new EcceResponse)->getTable());
    }

    private function lag(array $response): ?int
    {
        return $response['rd'] !== null && $response['dd'] !== null ? $this->days($response['rd'], $response['dd']) : null;
    }

    private function lastOnOrBefore(array $dates, ?string $date): ?string
    {
        $found = null;

        foreach ($dates as $visit) {
            if ($date !== null && $visit <= $date) {
                $found = $visit;
            }
        }

        return $found;
    }

    private function firstAfter(array $dates, string $date): ?string
    {
        foreach ($dates as $visit) {
            if ($visit > $date) {
                return $visit;
            }
        }

        return null;
    }

    // "in Oct 2026", or "from Sep 2025 to Dec 2026", as the design writes it.
    private function dateText(array $dates): string
    {
        if ($dates === []) {
            return '';
        }

        $first = Carbon::parse($dates[0])->format('M Y');
        $last = Carbon::parse(end($dates))->format('M Y');

        return $first === $last ? 'in '.$first : 'from '.$first.' to '.$last;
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
