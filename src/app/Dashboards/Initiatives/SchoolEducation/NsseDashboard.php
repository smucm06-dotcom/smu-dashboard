<?php

namespace App\Dashboards\Initiatives\SchoolEducation;

use App\Imports\Initiatives\SchoolEducation\NsseResponseImport;
use App\Imports\Initiatives\SchoolEducation\PsrpPhase1Districts;
use App\Models\DepartmentResponseImage;
use App\Models\Initiatives\SchoolEducation\NsseResponse;
use App\Models\Initiatives\SchoolEducation\NsseSchool;
use App\Models\Initiatives\SchoolEducation\NsseVisit;
use App\Support\Responses\Forms\ResponseEvidence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Joins the department's list of campuses, our visits and the department's response, one entry per campus, in the
// shape the NSSE design reads, with the design's own rules:
// - A visit is the department's campus with the same address (NsseCampuses). All visits with the same SMU school
//   id are the same campus; a campus SMU visited that is not on the list is shown apart, at the field team's GPS.
// - A campus is visited once per round. Its findings come from its latest round.
// - The department's response is matched to its campus when it is uploaded (school_code); a report on no campus
//   on file still counts, without a pin.
// The page's script works out every figure from this, so changing a filter needs no new download. The result is
// kept until a file changes.
class NsseDashboard
{
    // Change this when the shape of the data changes, so browsers and the cache don't keep the old copy.
    private const DATA_VERSION = 1;

    // The design's issue checks, as the page's script has them: [visit key, kind]. A visit has an issue when the
    // answer is "No" (no), the room is dirty or dilapidated (bad), or the lab is missing or not fully working (lab).
    // "Fully functional" is an issue unless the answer is "Yes".
    private const CHECKS = [
        'nofn' => ['fn', 'fn'], 'sal' => ['sal', 'no'], 'q16' => ['q16', 'no'], 'bio' => ['bio', 'no'], 'ai' => ['ai', 'no'],
        'lms' => ['lms', 'no'], 'trk' => ['trk', 'no'], 'crc' => ['crc', 'bad'], 'smart' => ['smart', 'no'], 'net' => ['net', 'no'],
        'furn' => ['furn', 'no'], 'aid' => ['aid', 'no'], 'cctv' => ['cctv', 'no'], 'wall' => ['wall', 'no'], 'wrc' => ['wrc', 'bad'],
        'water' => ['water', 'no'], 'sci' => ['sci', 'lab'], 'it' => ['it', 'lab'], 'steam' => ['steam', 'lab'], 'lib' => ['lib', 'no'],
        'elec' => ['elec', 'no'], 'pow' => ['pow', 'no'], 'play' => ['play', 'no'], 'sports' => ['sports', 'no'], 'ptm' => ['ptm', 'no'],
    ];

    // The visit file's Yes/No columns, and the design's name for each.
    private const YES_NO = [
        'sal' => 'teachers_receiving_salaries_on_time', 'q16' => 'all_teachers_16_year_educated',
        'bio' => 'biometric_system_available', 'ai' => 'ai_based_attendance_system_available',
        'lms' => 'lms_digital_system_functional', 'trk' => 'student_performance_tracked',
        'ac' => 'air_conditioned_classrooms_available', 'smart' => 'smart_classrooms_available',
        'net' => 'internet_connectivity_available', 'furn' => 'student_furniture_adequate',
        'aid' => 'first_aid_kit_available', 'cctv' => 'cctv_cameras_installed', 'wall' => 'boundary_wall_complete',
        'water' => 'clean_drinking_water_available', 'lib' => 'digital_library_available',
        'elec' => 'electricity_available', 'pow' => 'alternative_power_source_available',
        'play' => 'playground_available', 'sports' => 'sports_equipment_available', 'ptm' => 'ptm_meetings_conducted_regularly',
    ];

    // The department's operator categories, in the design's words. Another category is shown without its number.
    private const CATEGORIES = [
        'individual' => 'Individual',
        'young e group' => 'Young entrepreneurs group',
        'educational chain' => 'Educational chain',
        'ed tech firm' => 'Ed-tech firm',
        'ngos csos' => 'NGO / civil society',
    ];

    // Changes whenever any of the sources change.
    public function version(): string
    {
        $parts = [self::DATA_VERSION];

        foreach ([NsseSchool::class, NsseVisit::class, NsseResponse::class] as $model) {
            $parts[] = json_encode($model::query()->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last, MAX(updated_at) AS changed')->first());
        }

        // Photos submitted with replies (Submit response).
        $parts[] = json_encode($this->images()->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last')->first());
        // Evidence PDFs submitted with replies.
        $parts[] = json_encode(ResponseEvidence::of((new NsseResponse)->getTable())->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last')->first());

        return md5(implode('|', $parts));
    }

    public function data(): array
    {
        return Cache::remember('nsse-dashboard:'.$this->version(), now()->addDay(), fn () => $this->build());
    }

    // The design's five banner cards for all of Punjab and every visit: [value, line under it]. The page's script
    // works out the same from the same data, so nothing jumps when it loads.
    public function headline(array $data): array
    {
        $listed = 0;
        $visited = 0;
        $visitedExtra = 0;
        $visits = 0;
        $issues = 0;
        $twice = 0;
        $lags = [];
        $responded = 0;
        $districts = [];

        foreach ($data['schools'] as $school) {
            // A campus that is not on the department's list is not one of its total schools.
            if (! $school['x']) {
                $listed++;
                $districts[$school['d']] = true;
            }

            $lag = $this->firstLag($school['r']);

            if ($school['r'] !== []) {
                $responded++;

                if ($lag !== null) {
                    $lags[] = $lag;
                }
            }

            if ($school['v'] === []) {
                continue;
            }

            $school['x'] ? $visitedExtra++ : $visited++;
            $visits += count($school['v']);
            $twice += count($school['v']) > 1 ? 1 : 0;
            $issues += $this->issuesOf(end($school['v'])) === [] ? 0 : 1;
        }

        foreach ($this->reportsOf($data['extra']) as $report) {
            $responded++;

            if (($lag = $this->firstLag($report)) !== null) {
                $lags[] = $lag;
            }
        }

        $lag = $this->median($lags);
        $rounds = count($data['meta']['rounds']);

        return [
            'total' => [$listed, $listed === 0 ? 'No department file yet' : 'Functional schools in the department file, in '.$this->plural(count($districts), 'district', 'districts')],
            'visited' => [$visited, ($listed ? $this->percent($visited, $listed).'% of total schools; ' : '')
                .$this->plural($visits, 'visit', 'visits').' in '.self::roundsText($rounds)
                .($visitedExtra ? ', plus '.$this->plural($visitedExtra, 'campus', 'campuses').' not in the list' : '')],
            'issues' => [$issues, $visited + $visitedExtra
                ? 'Schools with at least one issue at the latest visit, '.$this->percent($issues, $visited + $visitedExtra).'% of visited' : ''],
            'replied' => [$responded, $responded
                ? 'Schools SMU reported to the department'.($lag === null ? '' : '; it usually responded within '.$this->plural($lag, 'day', 'days'))
                : 'None in this selection'],
            'twice' => [$twice, $twice ? ($rounds > 2 ? 'Schools SMU saw in more than one round' : 'Schools SMU saw in Round 1 and again in Round 2') : 'No school visited in both rounds here'],
        ];
    }

    // "two rounds", as the page's script words it.
    public static function roundsText(int $rounds): string
    {
        $words = [0 => 'no rounds', 1 => 'one round', 2 => 'two rounds', 3 => 'three rounds', 4 => 'four rounds', 5 => 'five rounds'];

        return $words[$rounds] ?? $rounds.' rounds';
    }

    // The issue checks a visit fails, as the page's script counts them.
    public function issuesOf(array $visit): array
    {
        $found = [];

        foreach (self::CHECKS as $id => [$key, $kind]) {
            $value = $visit[$key] ?? null;

            $failed = match ($kind) {
                'fn' => $value !== 1,
                'no' => $value === 0,
                'bad' => $value === 'D' || $value === 'X',
                'lab' => ($value['a'] ?? null) === 0 || ($value['f'] ?? null) === 0,
            };

            if ($failed) {
                $found[] = $id;
            }
        }

        return $found;
    }

    private function build(): array
    {
        $schools = [];
        $byCode = [];
        $byAddress = [];

        foreach (NsseSchool::query()->toBase()->orderBy('id')->get() as $row) {
            $byCode[$row->school_code] = count($schools);

            if ($row->address_key !== null) {
                $byAddress[$row->address_key][] = count($schools);
            }

            $schools[] = [
                'k' => $row->school_code,
                'd' => $row->district ?? 'Not recorded',
                'dv' => $row->division,
                'th' => PsrpPhase1Districts::normalize($row->tehsil) ?? '',
                'cp' => self::campus($row->allocated_campus),
                'cat' => self::category($row->category),
                'ad' => self::oneLine($row->campus_address),
                'la' => $row->latitude === null ? null : round((float) $row->latitude, 6),
                'lo' => $row->longitude === null ? null : round((float) $row->longitude, 6),
                'pin' => $row->pin_location === null ? null : trim($row->pin_location, " \u{00A0}\t\n\r"),
                'v' => [],
                'r' => [],
                'x' => 0,
            ];
        }

        // The visits of each SMU school id, in round order.
        $visitsOf = [];
        $rounds = [];
        $photos = 0;

        foreach (NsseVisit::query()->toBase()->orderBy('round')->orderBy('visited_at')->orderBy('id')->get() as $row) {
            $visit = $this->visit($row);
            $visitsOf[$row->school_id][] = ['visit' => $visit, 'row' => $row];
            $rounds[$visit['rd']][] = $visit['dt'];
            $photos += count($visit['ph']);
        }

        foreach ($visitsOf as $schoolId => $entries) {
            $index = $this->campusOf($entries, $byAddress, $schools);

            // A campus SMU visited that is not on the department's list: at the field team's latest GPS reading.
            if ($index === null) {
                $latest = end($entries)['row'];
                $located = array_values(array_filter(array_reverse($entries), fn ($entry) => $entry['visit']['la'] !== null));

                $byCode[$schoolId] = count($schools);
                $schools[] = [
                    'k' => $schoolId,
                    'd' => PsrpPhase1Districts::normalize($latest->district) ?? 'Not recorded',
                    'dv' => $latest->division,
                    'th' => PsrpPhase1Districts::normalize($latest->tehsil) ?? '',
                    'cp' => null,
                    'cat' => null,
                    'ad' => self::oneLine($latest->site),
                    'la' => $located[0]['visit']['la'] ?? null,
                    'lo' => $located[0]['visit']['lo'] ?? null,
                    'pin' => null,
                    'v' => [],
                    'r' => [],
                    'x' => 1,
                ];
                $index = $byCode[$schoolId];
            } else {
                // The department's code also finds the campus by SMU's school id (a report on it names either).
                $byCode[$schoolId] ??= $index;
            }

            foreach ($entries as $entry) {
                // One visit per round: a second one in the same round (not possible from one upload) replaces it.
                $schools[$index]['v'] = array_values(array_filter($schools[$index]['v'], fn ($v) => $v['rd'] !== $entry['visit']['rd']));
                $schools[$index]['v'][] = $entry['visit'];
            }

            usort($schools[$index]['v'], fn ($a, $b) => [$a['rd'], $a['dt']] <=> [$b['rd'], $b['dt']]);
        }

        $extra = [];
        $reports = [];
        $respMax = '';

        foreach ($this->responses() as $response) {
            if ($response['rd'] !== null) {
                $reports[$response['rd']] = true;
            }

            if ($response['dd'] !== null && $response['dd'] > $respMax) {
                $respMax = $response['dd'];
            }

            $index = $response['e'] === null ? null : ($byCode[$response['e']] ?? null);

            // A report on no campus on file has no pin, but still counts.
            if ($index === null) {
                $extra[] = $response;

                continue;
            }

            unset($response['n']);
            $schools[$index]['r'][] = $response;
        }

        ksort($reports);
        ksort($rounds);

        $keys = [];
        $ranges = [];

        foreach ($rounds as $round => $dates) {
            sort($dates);
            $ranges[$round] = [$dates[0], end($dates)];
            $keys[] = (int) str_replace('-', '', $dates[0]);
            $keys[] = (int) str_replace('-', '', end($dates));
        }

        return [
            'schools' => $schools,
            'extra' => $extra,
            'meta' => [
                'rounds' => array_keys($ranges),
                // [round => [first visit date, last visit date]].
                'ranges' => (object) $ranges,
                'minKey' => $keys === [] ? 0 : min($keys),
                'maxKey' => $keys === [] ? 0 : max($keys),
                'photos' => $photos,
                'reports' => array_keys($reports),
                'respMax' => $respMax,
                'topics' => NsseClassifier::topicLabels(),
            ],
        ];
    }

    // The department's campus the visits of one SMU school id are at: the first visit whose address is a listed
    // campus's, preferring one in the same district. Null when none is.
    private function campusOf(array $entries, array $byAddress, array $schools): ?int
    {
        foreach ($entries as $entry) {
            $candidates = $byAddress[$entry['row']->site_key ?? ''] ?? [];

            if ($candidates === []) {
                continue;
            }

            $district = PsrpPhase1Districts::normalize($entry['row']->district);

            foreach ($candidates as $index) {
                if ($schools[$index]['d'] === $district) {
                    return $index;
                }
            }

            return $candidates[0];
        }

        return null;
    }

    // One visit in the design's shape.
    private function visit(object $row): array
    {
        $int = fn ($value) => $value === null ? null : (int) $value;
        $lab = fn (string $name) => [
            'a' => self::yesNo($row->{$name.'_lab_available'}),
            'f' => self::yesNo($row->{$name.'_lab_fully_functional'}),
            'n' => $int($row->{'total_'.$name.'_labs'}),
            'c' => self::condition($row->{$name.'_lab_condition'}),
        ];

        $visit = [
            'id' => (int) $row->id,
            'sid' => $row->school_id,
            'rd' => (int) $row->round,
            'dt' => substr((string) $row->visited_at, 0, 10),
            'ty' => self::schoolType($row->school_type),
            'b' => self::building($row->school_building_status),
            'fn' => match (mb_strtolower(trim((string) $row->school_fully_functional))) {
                'yes' => 1,
                'partially', 'partial' => 2,
                'no' => 0,
                default => null,
            },
            'en' => $int($row->total_enrolled_students),
            'sp' => $int($row->students_present_on_visit_day),
            'tt' => $int($row->total_teachers),
            'tp' => $int($row->teachers_present_during_visit),
            'nt' => $int($row->total_non_teaching_staff),
            'ntp' => $int($row->non_teaching_staff_present_during_visit),
            'cr' => $int($row->total_classrooms),
            'crf' => $int($row->functional_classrooms),
            'crc' => self::condition($row->classroom_condition),
            'wr' => $int($row->total_washrooms),
            'wrf' => $int($row->functional_washrooms),
            'wrc' => self::condition($row->washroom_condition),
            'sci' => $lab('science'),
            'it' => $lab('it'),
            'steam' => $lab('steam'),
            'libc' => self::condition($row->digital_library_condition),
            'pp' => self::written($row->parent_participation_level),
            'la' => $row->latitude === null ? null : round((float) $row->latitude, 6),
            'lo' => $row->longitude === null ? null : round((float) $row->longitude, 6),
            'ph' => self::photos($row->image_links),
        ];

        foreach (self::YES_NO as $key => $column) {
            $visit[$key] = self::yesNo($row->{$column});
        }

        return $visit;
    }

    // Each point SMU raised, with the department's response, in the file's order.
    private function responses(): array
    {
        $import = app(NsseResponseImport::class);

        // Photos submitted with a report on the page belong to the report: its campus and SMU report date.
        $imagesOf = $this->images()->whereNotNull('report_key')->orderBy('position')->orderBy('id')->toBase()->get(['id', 'report_key'])
            ->groupBy('report_key')->map(fn ($images) => $images->pluck('id')->all())->all();
        $pdfsOf = ResponseEvidence::idsBy((new NsseResponse)->getTable(), 'report_key');

        $responses = [];

        foreach (NsseResponse::query()->toBase()->orderBy('id')->get() as $row) {
            $reported = $row->reported_at === null ? null : Carbon::parse($row->reported_at)->toDateString();
            $issue = self::written($row->issue);
            $reply = self::written($row->response);
            $type = NsseClassifier::type($issue, $reply);

            $responses[] = [
                'e' => $row->school_code,
                'n' => $row->site_name ?? 'Not recorded',
                'd' => $row->district ?? 'Not recorded',
                'sr' => $row->source_sr === null ? null : (int) $row->source_sr,
                'rd' => $reported,
                'dd' => $row->responded_at === null ? null : Carbon::parse($row->responded_at)->toDateString(),
                'i' => $issue,
                'x' => $reply,
                't' => $type,
                'c' => NsseClassifier::topic($issue, $type),
                // Photos submitted with the report's reply, by id (see initiatives.responses.image).
                'im' => $imagesOf[$import->keyOfReport(
                    ['source_sr' => $row->source_sr, 'district' => $row->district, 'site_name' => $row->site_name],
                    $reported
                )] ?? [],
                // Evidence PDFs submitted with it, by id (see initiatives.responses.evidence).
                'pd' => $pdfsOf[$import->keyOfReport(
                    ['source_sr' => $row->source_sr, 'district' => $row->district, 'site_name' => $row->site_name],
                    $reported
                )] ?? [],
            ];
        }

        return $responses;
    }

    // Reports on no campus on file, each as its points: a report is a site, its district and its report date.
    private function reportsOf(array $responses): array
    {
        $reports = [];

        foreach ($responses as $response) {
            $reports[mb_strtolower($response['d'].'|'.$response['n'])][] = $response;
        }

        return array_values($reports);
    }

    // Days from SMU's report to the department's response, for a campus's first report.
    private function firstLag(array $responses): ?int
    {
        $first = $responses[0] ?? null;

        return $first !== null && $first['rd'] !== null && $first['dd'] !== null ? $this->days($first['rd'], $first['dd']) : null;
    }

    // Photos submitted with NSSE replies.
    private function images()
    {
        return DepartmentResponseImage::query()->where('response_table', (new NsseResponse)->getTable());
    }

    // "Girls" or "Boys", as the department allocates the campus.
    private static function campus(?string $value): ?string
    {
        $text = mb_strtolower(trim((string) $value));

        return match (true) {
            str_contains($text, 'girl') => 'Girls',
            str_contains($text, 'boy') => 'Boys',
            $text === '' => null,
            default => trim((string) $value),
        };
    }

    private static function category(?string $value): ?string
    {
        $text = trim((string) preg_replace('/^\s*\d+[\s.)-]*/', '', (string) $value));
        $key = trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($text)));

        return $text === '' ? null : (self::CATEGORIES[$key] ?? $text);
    }

    // G, B or Both, as the design codes the campus type seen; anything else as written.
    private static function schoolType(?string $value): ?string
    {
        $text = mb_strtolower(trim((string) $value));

        return match (true) {
            $text === '' || $text === 'null' => null,
            str_contains($text, 'both') || str_contains($text, 'co-ed') || str_contains($text, 'coed') => 'Both',
            str_contains($text, 'girl') => 'G',
            str_contains($text, 'boy') => 'B',
            default => trim((string) $value),
        };
    }

    // "Rented", "Licensee-owned": the building status without the word "Building".
    private static function building(?string $value): ?string
    {
        $text = self::written($value);

        if ($text === null) {
            return null;
        }

        $text = trim((string) preg_replace('/\s*building\s*$/i', '', $text));

        return $text === '' ? null : mb_strtoupper(mb_substr($text, 0, 1)).mb_strtolower(mb_substr($text, 1));
    }

    private static function yesNo(?string $value): ?int
    {
        return match (mb_strtolower(trim((string) $value))) {
            'yes' => 1,
            'no' => 0,
            default => null,
        };
    }

    // C (clean), D (dirty) or X (dilapidated).
    private static function condition(?string $value): ?string
    {
        return match (mb_strtolower(trim((string) $value))) {
            'clean' => 'C',
            'dirty' => 'D',
            'dilapidated' => 'X',
            default => null,
        };
    }

    // The photos in the visit's links, separated by commas: the file id of a Google Drive link, so the page can
    // show the photo small and open it, or else the link as written (as on the Saaf Pani page).
    private static function photos(?string $cell): array
    {
        $photos = [];

        foreach (preg_split('/[\s,]+/', (string) $cell, -1, PREG_SPLIT_NO_EMPTY) as $link) {
            if (preg_match('~^https?://(?:drive|docs)\.google\.com/.*?(?:[?&]id=|/d/)([\w-]+)~i', $link, $m)) {
                $photos[] = $m[1];
            } elseif (preg_match('~^https?://~i', $link)) {
                $photos[] = $link;
            }
        }

        return $photos;
    }

    // Text on one line: the department writes some addresses over several.
    private static function oneLine(?string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }

    // A value as written, or null when the cell is empty or says "Null", the files' word for an empty cell.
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
