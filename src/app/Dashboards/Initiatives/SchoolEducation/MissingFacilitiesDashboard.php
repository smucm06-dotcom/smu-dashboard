<?php

namespace App\Dashboards\Initiatives\SchoolEducation;

use App\Models\Initiatives\SchoolEducation\MissingFacilitySchool;
use App\Models\Initiatives\SchoolEducation\MissingFacilityVisit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Joins the department's sheet and our visits, one entry per school, in the shape the Missing Facilities design
// reads, with the design's own rules:
// - A visit is matched to the sheet by EMIS code. A visit to a school not on the sheet is left out of the findings
//   (the records table still lists it).
// - The facility checked is the visit's own; where the form left it blank, the sheet's.
// - The status comes from the stage of work seen: "Work Completed" is completed, "Work not started yet" is not
//   started, any other stage is under construction. With no stage, "work started" decides.
// - The department says work has started: for washrooms, "Yes" to toilet work started; for a wall, a length above 0.
// - A visit is placed at the field team's GPS reading, or at the sheet's location when it has none.
// The page's script works out every figure from this, so changing a filter needs no new download. The result is
// kept until either file changes.
class MissingFacilitiesDashboard
{
    // Change this when the shape of the data changes, so browsers and the cache don't keep the old copy.
    private const DATA_VERSION = 1;

    // The reasons given at the school, grouped as the design groups them. Other reasons stay as written.
    private const REASONS = [
        '/fund/i' => 'Funds not released',
        '/tender|approval/i' => 'Tender or approval delayed',
        '/land|space/i' => 'Land or space problem',
    ];

    // The columns of each facility on the visit form.
    private const FACILITY_COLUMNS = [
        'W' => ['stage' => 'washrooms_construction_stage', 'started' => 'additional_washrooms_construction_started', 'reason' => 'washrooms_not_started_issue', 'date' => 'new_washrooms_construction_date'],
        'B' => ['stage' => 'boundary_wall_construction_stage', 'started' => 'boundary_wall_construction_started', 'reason' => 'boundary_wall_not_started_issue', 'date' => 'boundary_wall_construction_date'],
    ];

    // Changes whenever either file changes what the page shows.
    public function version(): string
    {
        $parts = [self::DATA_VERSION];

        foreach ([MissingFacilitySchool::class, MissingFacilityVisit::class] as $model) {
            $parts[] = json_encode($model::query()->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last, MAX(updated_at) AS changed')->first());
        }

        return md5(implode('|', $parts));
    }

    public function data(): array
    {
        return Cache::remember('missing-facilities-dashboard:'.$this->version(), now()->addDay(), fn () => $this->build());
    }

    // The four banner cards for all of Punjab, counted as the page's script counts them before any filter is
    // chosen: [figure, the line under it].
    public function headline(array $data): array
    {
        $total = array_sum(array_column($data['districts'], 'tot'));
        $wall = array_sum(array_column($data['districts'], 'b'));
        $washrooms = array_sum(array_column($data['districts'], 'w'));

        $visited = 0;
        $withPhotos = 0;
        $photos = 0;
        $dates = [];
        $districts = [];

        foreach ($data['schools'] as $school) {
            $visited++;
            $districts[$school['d']] = true;
            $schoolPhotos = 0;

            foreach ($school['v'] as $visit) {
                $dates[] = $visit['vd'];
                $schoolPhotos += count($visit['ph'] ?? []);
            }

            $photos += $schoolPhotos;
            $withPhotos += $schoolPhotos > 0 ? 1 : 0;
        }

        sort($dates);

        return [
            'total' => [$total, $total === 0 ? 'No department sheet yet'
                : 'In the department\'s sheet, in '.number_format(count($data['districts'])).' districts: '.number_format($wall).' need a boundary wall, '.number_format($washrooms).' need washrooms'],
            'visited' => [$visited, $visited === 0 ? 'No visit in this selection'
                : $this->percent($visited, $total).'% of total schools, in '.number_format(count($districts)).' districts, visited '.$this->day($dates[0]).' to '.$this->day(end($dates))],
            'photos' => [$photos, $visited === 0 ? '' : $this->photosText($withPhotos, $visited)],
            'replied' => [0, 'No department response yet to the issues SMU sent'],
        ];
    }

    // As the page's script words it.
    public function photosText(int $withPhotos, int $visited): string
    {
        return ($withPhotos === $visited ? 'Taken at all '.number_format($visited) : 'Taken at '.number_format($withPhotos).' of '.number_format($visited))
            .' schools visited. Open them from the map';
    }

    private function build(): array
    {
        $districtOf = [];
        $districts = [];
        $schools = [];

        $rows = MissingFacilitySchool::query()->toBase()->orderBy('id')->get();

        foreach ($rows as $row) {
            $districtOf[$row->district ?? 'Not recorded'] = true;
        }

        $names = array_keys($districtOf);
        sort($names, SORT_STRING);
        $index = array_flip($names);

        foreach ($names as $name) {
            $districts[] = ['n' => $name, 'tot' => 0, 'b' => 0, 'w' => 0];
        }

        foreach ($rows as $row) {
            $d = $index[$row->district ?? 'Not recorded'];
            $df = self::facility($row->required_facility);
            $districts[$d]['tot']++;
            $districts[$d]['b'] += str_contains((string) $df, 'B') ? 1 : 0;
            $districts[$d]['w'] += str_contains((string) $df, 'W') ? 1 : 0;

            $schools[$row->emis_code] = [
                'e' => $row->emis_code,
                'n' => $row->school_name ?? 'Not recorded',
                'd' => $d,
                't' => $row->tehsil,
                'la' => $row->latitude === null ? null : (float) $row->latitude,
                'lo' => $row->longitude === null ? null : (float) $row->longitude,
                'df' => $df,
                'lv' => $row->school_level,
                'g' => $row->gender,
                'dwall' => $row->boundary_wall_measurement_work_started === null ? null : (float) $row->boundary_wall_measurement_work_started,
                'dta' => $row->total_approved_toilets === null ? null : (int) $row->total_approved_toilets,
                'dtn' => $row->number_of_toilets_where_work_started === null ? null : (int) $row->number_of_toilets_where_work_started,
                'ts' => $row->toilet_work_started,
                'v' => [],
            ];
        }

        $first = null;
        $last = null;

        foreach (MissingFacilityVisit::query()->toBase()->orderBy('visited_at')->orderBy('id')->cursor() as $row) {
            if (! isset($schools[$row->emis_code])) {
                continue;
            }

            $visit = $this->visit($row, $schools[$row->emis_code]);
            $schools[$row->emis_code]['v'][] = $visit;
            $first ??= $visit['vd'];
            $last = $visit['vd'];
        }

        $visited = [];
        $unvisited = [];

        foreach ($schools as $school) {
            if ($school['v'] !== []) {
                $visited[] = $school;

                continue;
            }

            // In the design's short form: EMIS, name, district, tehsil, location, facility, level, gender and the
            // department's figures.
            $unvisited[] = [$school['e'], $school['n'], $school['d'], $school['t'], $school['la'], $school['lo'], $school['df'],
                $school['lv'], $school['g'], $school['dwall'], $school['dta'], $school['dtn'], $school['ts']];
        }

        return [
            'meta' => ['vFirst' => $first, 'vLast' => $last],
            'districts' => $districts,
            'schools' => $visited,
            'unvisited' => $unvisited,
        ];
    }

    // One visit, with the fields the design reads. Empty fields are left out to keep the download small; the
    // page's script puts them back as null.
    private function visit(object $row, array $school): array
    {
        $own = self::facility($row->required_facility);
        $f = in_array($own, ['W', 'B'], true) ? $own : $this->facilityFromForm($row, $school['df']);
        $columns = self::FACILITY_COLUMNS[$f];

        $stage = self::written($row->{$columns['stage']});
        $started = self::yes($row->{$columns['started']});
        $st = match (true) {
            $stage !== null && preg_match('/^work\s+completed?$/i', $stage) === 1 => 'C',
            $stage !== null && preg_match('/not\s+started/i', $stage) === 1 => 'N',
            $stage !== null => 'P',
            default => $started === 1 ? 'P' : 'N',
        };

        $claim = null;
        if ($f === 'W' && str_contains((string) $school['df'], 'W')) {
            $claim = self::yes($school['ts']);
        } elseif ($f === 'B' && str_contains((string) $school['df'], 'B') && $school['dwall'] !== null) {
            $claim = $school['dwall'] > 0 ? 1 : 0;
        }

        $gps = $row->latitude !== null && $row->longitude !== null;
        $int = fn ($value) => $value === null ? null : (int) $value;

        $visit = [
            'id' => (int) $row->id,
            'vd' => substr((string) $row->visited_at, 0, 10),
            'n' => self::written($row->school_name),
            'la' => $gps ? (float) $row->latitude : $school['la'],
            'lo' => $gps ? (float) $row->longitude : $school['lo'],
            'ls' => $gps ? 'S' : 'D',
            'f' => $f,
            'ff' => $own === $f ? 0 : 1,
            'st' => $st,
            'sg' => $stage,
            'sd' => $started,
            'rs' => self::reason($row->{$columns['reason']}),
            'cd' => $row->{$columns['date']} === null ? null : substr((string) $row->{$columns['date']}, 0, 10),
            'wip' => self::yes($row->work_in_progress),
            'tl' => self::yes($row->work_as_per_timeline),
            'sq' => self::yes($row->construction_standard_satisfactory),
            'ins' => self::written($row->official_visit_frequency),
            'dw' => self::yes($row->clean_drinking_water_available),
            'sc' => self::written($row->school_cleanliness),
            'cc' => self::written($row->classroom_condition),
            'wc' => self::written($row->washrooms_cleanliness),
            'bc' => self::written($row->boundary_wall_condition),
            'en' => $int($row->total_enrolled_students),
            'ep' => $int($row->total_present_students),
            'tc' => $int($row->total_teachers),
            'tp' => $int($row->total_present_teachers),
            'cl' => $int($row->total_classrooms),
            'wr' => $int($row->total_washrooms),
            'wa' => $int($row->total_approved_washrooms),
            'wb' => $int($row->total_constructed_washrooms),
            'wu' => $int($row->total_under_construction_washrooms),
            'bl' => $row->approved_boundary_wall_length === null ? null : (float) $row->approved_boundary_wall_length,
            'fa' => self::written($row->new_washrooms_facilities_available),
            'claim' => $claim,
            'ph' => self::photos($row->image_links),
        ];

        return array_filter($visit, fn ($value) => $value !== null && $value !== []);
    }

    // "School boundary wall" is B, "Additional washrooms" W, both BW; null when neither is named.
    public static function facility(?string $text): ?string
    {
        $wall = preg_match('/wall/i', (string) $text) === 1;
        $washrooms = preg_match('/wash ?room|toilet/i', (string) $text) === 1;

        return match (true) {
            $wall && $washrooms => 'BW',
            $wall => 'B',
            $washrooms => 'W',
            default => null,
        };
    }

    // Where the form left the facility blank: the sheet's, when it lists one. When the sheet lists both (or
    // none), the facility the form has answers for; a wall when it has none.
    private function facilityFromForm(object $row, ?string $listed): string
    {
        if ($listed === 'W' || $listed === 'B') {
            return $listed;
        }

        $answered = fn (string $f) => self::written($row->{self::FACILITY_COLUMNS[$f]['stage']}) !== null
            || self::written($row->{self::FACILITY_COLUMNS[$f]['started']}) !== null;

        return $answered('W') && ! $answered('B') ? 'W' : 'B';
    }

    // "Yes..." is 1, any other answer 0, a blank null.
    private static function yes(?string $value): ?int
    {
        $text = self::written($value);

        return $text === null ? null : (preg_match('/^yes/i', $text) === 1 ? 1 : 0);
    }

    private static function reason(?string $value): ?string
    {
        $text = self::written($value);

        if ($text === null) {
            return null;
        }

        foreach (self::REASONS as $pattern => $reason) {
            if (preg_match($pattern, $text) === 1) {
                return $reason;
            }
        }

        return $text;
    }

    // Text as written, or null when empty or "Null".
    private static function written(?string $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' || strcasecmp($text, 'null') === 0 ? null : $text;
    }

    // The photos in the visit's links, separated by commas: the file id of a Google Drive link, so the page can
    // show the photo small and open it, or else the link as written (as on the Saaf Pani page).
    private static function photos(?string $cell): array
    {
        $photos = [];

        foreach (preg_split('/[\s,;]+/', (string) $cell, -1, PREG_SPLIT_NO_EMPTY) as $link) {
            if (preg_match('~^https?://(?:drive|docs)\.google\.com/.*?(?:[?&]id=|/d/)([\w-]+)~i', $link, $m)) {
                $photos[] = $m[1];
            } elseif (preg_match('~^https?://~i', $link)) {
                $photos[] = $link;
            }
        }

        return $photos;
    }

    private function day(string $date): string
    {
        return Carbon::parse($date)->format('j M Y');
    }

    // As the page's script works it out, so the two always agree.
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
}
