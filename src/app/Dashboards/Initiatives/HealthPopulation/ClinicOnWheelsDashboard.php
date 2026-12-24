<?php

namespace App\Dashboards\Initiatives\HealthPopulation;

use App\Imports\Initiatives\HealthPopulation\ClinicOnWheelsResponseImport;
use App\Imports\Initiatives\HealthPopulation\ClinicOnWheelsVisitImport;
use App\Models\Initiatives\HealthPopulation\ClinicOnWheelsResponse;
use App\Models\Initiatives\HealthPopulation\ClinicOnWheelsVisit;
use App\Support\Responses\Forms\ResponseEvidence;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

// Joins our visits and the department's responses for the Clinic on Wheels page, with the design's own rules:
// - A clinic is one vehicle in one district. Its key is the number read from the vehicle as the form has it typed
//   (ClinicOnWheelsVehicle); a visit with no usable number counts in the figures but can't be followed up.
// - A visit's problems come from the form's answers, not from written notes. A clinic not found anywhere counts
//   only that, with its schedule, awareness and staff answers.
// - A response is matched to its visit by the visit form's Timestamp and its district, and read for its status and topics.
// Columns kept but never shown (contacts, staff names, remarks, extra media) are not read here at all.
//
// Made for a table that keeps growing: the page downloads a few small numbers per visit (payload()), which is all its
// figures, filters and map need, and asks for a visit's place, observation, response and photos only when they are
// shown (details(), places()). Rows are read a few thousand at a time, and the result is kept until a file changes.
class ClinicOnWheelsDashboard
{
    // Change this when the shape of the data or a rule changes, so browsers and the cache don't keep the old copy.
    private const DATA_VERSION = 1;

    private const CACHE = 'clinic-on-wheels-dashboard:';

    // Rows read from the database at a time.
    private const CHUNK = 2000;

    // The most visits whose details can be asked for at once, and the most places a search lists.
    public const MAX_DETAILS = 100;

    public const MAX_PLACES = 15;

    // The design's problems, in its order: [id, label]. A visit's problems are sent as the sum of 2^position.
    public const CHECKS = [
        ['nf', 'Clinic not found at any location'],
        ['loc', 'Parked away from its scheduled place'],
        ['sch', 'Not working to its schedule'],
        ['aw', 'No announcements, residents unaware'],
        ['doc', 'Doctor absent'],
        ['stf', 'Other staff absent (LHV, dispenser, vaccinator...)'],
        ['med', 'Some listed medicines not available'],
        ['strp', 'Test strips not available (sugar, HB, hepatitis)'],
        ['eq', 'Some equipment not available'],
        ['tab', 'No tablet for EMR'],
        ['emr', 'Service data not entered in EMR'],
        ['pis', 'Patients reported a problem'],
        ['pat', 'Not all patients asked were satisfied'],
    ];

    // What still counts when the clinic was not found anywhere.
    private const COUNTED_WHEN_NOT_FOUND = ['nf', 'sch', 'aw', 'doc', 'stf'];

    // What the department's answered responses talk about, in the design's order: [id, label, wording that marks it].
    // Whole words are looked for, so "HR" is not found in "through". A response can have several topics.
    private const TOPICS = [
        ['med', 'Medicines or strips provided, or awaited from stock', '/\bmedici|\bstrips?\b|\bsyrup|\bsyp\b|\bcondoms?\b|\bdexa|\bORS\b|\bcap\b|\d ?mg\b|\blotion\b/i'],
        ['disc', 'Explanation, warning or pay cut for staff', '/\bexpla(?:nation|ination)|\bwarn(?:ing|ed)|\bsalar(?:y|ies)\b|personal hearing|show[- ]cause|\bdeduct/i'],
        ['doc', 'No doctor posted; health technician or other staff sent', '/\bno doctor|health technician|\bHT\b|\bHR\b|shortage of (?:\w+ )?(?:doctors?|staff|MOs?)\b|\breplacements?\b|\bdeputed\b/i'],
        ['emr', 'EMR, tablet, internet or biometric problem explained', '/\bEMR\b|\bbiom[ea]tri|\binternet\b|\bandroid\b|\bdashboard\b|\btablets? (?:was|were|are|is)\b/i'],
        ['loc', 'Camp moved: orders, weather, flood or microplan', '/\bcamp ?sites?\b|\bsites?\b|\b(?:re)?locat|\bmicro ?plan|(?<!in )\bplace\b|\bflood|\brain|\bcampaign|\bkit station|\bshift(?:ed|ing)\b/i'],
        ['aw', 'Announcements and awareness arranged', '/\bannounc|\bLHWs?\b|\bawar(?:e|eness|ness)\b|\bmosque|\bcommunity\b/i'],
        ['equip', 'Equipment provided or under repair', '/\bequip|\bmachines?\b|\bdevices?\b|\bHB meter|ha?emoglobin|\bstethoscope|\bapparatus\b/i'],
        ['staff', 'Staff absence explained (leave, duty elsewhere)', '/\bduty\b|\bduties\b|\battendance\b|\bvaccinator|\bleaves?\b|\bpresent\b|\babsen(?:t|ce)\b|\blate\b|\btraining\b|\bmeeting\b/i'],
        ['instr', 'Staff told to correct it (instructions issued)', '/\bdirect(?:ed|ion|ions|ive|ives|ing)\b|\bensur|\binstruct|\bbriefed|\bconveyed/i'],
        ['deny', 'Says the camp did run, or the vehicle or place is not theirs', '/\bgeo[- ]?tag|\bGPS\b|was functional|\bsunday\b|public holiday|not assigned|does not (?:belong|exist)/i'],
        ['other', 'Driver pay, logins, timings and other points', '/\blog-?ins?\b|\bdrivers?\b|\bBAS\b|working hours?\b/i'],
        ['pat', 'Patient records or complaints explained', '/\bpatients?\b|(?<!in )(?<!in-)\bcharg(?:e|es|ed|ing)\b|\bfamil(?:y|ies)\b/i'],
    ];

    // The patients' problems the form lists, in the page's words: [the form's opening words, shown as]. Each once.
    private const PATIENT_ISSUES = [
        ['fees', 'Asked to pay for tests or medicines'],
        ['payment needed', 'Asked to pay for tests or medicines'],
        ['doctor unavailable', 'Doctor not there'],
        ['prescribed medicines', 'Had to buy medicines outside'],
        ['patients mistreated', 'Patients mistreated'],
        ['money demanded', 'Staff asked for money'],
    ];

    // Phone and identity card numbers in the written notes are never shown, also when a digit is missing or extra.
    // Dates and vehicle numbers stay.
    private const PERSONAL_NUMBER = '/(?<!\d)(?:(?:\+?92[\s-]?|0)3\d(?:[\s-]{0,2}\d){7,10}|\d{4,5}[\s-]\d{5,9}(?:-\d)?|\+?\d{9,})(?!\d)/';

    // The answers that mean a problem, as the visit form writes them (compared without case).
    private const NOT_FOUND = 'not available at any location';

    private const AWAY = 'located at undesignated place';

    private const UNAWARE = ['no announcements; residents unaware', 'residents faced difficulty in reaching the location'];

    // See columnsOf().
    private array $columns = [];

    // Changes whenever any of the sources change. Read from indexes, so it stays quick on a large table.
    public function version(): string
    {
        $parts = [self::DATA_VERSION];

        foreach ([ClinicOnWheelsVisit::class, ClinicOnWheelsResponse::class] as $model) {
            $parts[] = json_encode($model::query()->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last, MAX(updated_at) AS changed')->first());
        }

        return md5(implode('|', $parts));
    }

    // Everything the page works its figures, filters and map out from, as gzipped JSON.
    public function payload(): string
    {
        return base64_decode($this->kept('payload'));
    }

    // The design's five banner cards for all of Punjab and every visit: [value, line under it]. The page's script
    // works out the same from the same data, so nothing jumps when it loads.
    public function headline(): array
    {
        return $this->kept('headline');
    }

    // The two are kept apart, so showing the banner or the department's card doesn't read the whole payload.
    private function kept(string $part): mixed
    {
        $key = self::CACHE.$this->version();
        $kept = Cache::get($key.':'.$part);

        if ($kept !== null) {
            return $kept;
        }

        // After an upload, the first visitor works it out and anyone else opening the page then waits for it.
        $lock = Cache::lock($key.':building', 120);

        try {
            $lock->block(60);
        } catch (LockTimeoutException) {
            return $this->parts()[$part];
        }

        try {
            $kept = Cache::get($key.':'.$part);

            if ($kept === null) {
                $parts = $this->parts();
                Cache::putMany(array_combine(array_map(fn ($name) => $key.':'.$name, array_keys($parts)), $parts), now()->addDays(7));
                $kept = $parts[$part];
            }

            return $kept;
        } finally {
            $lock->release();
        }
    }

    private function parts(): array
    {
        $data = $this->data();

        return [
            'headline' => $this->cards($data),
            // As text, so any cache can hold it.
            'payload' => base64_encode(gzencode(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), 6)),
        ];
    }

    // The payload:
    // - meta: the problems, topics and item names, and what the figures need to know about the whole file;
    // - d: the districts [name, latitude, longitude of the headquarters or null];
    // - u: the clinics [district, key, vehicle as written]; a key of '' holds a district's visits with no number;
    // - v: the visits by clinic, then date, one list per value: id, u (clinic), dt (days after meta.day0), f (problems),
    //   mm and st (medicines and strips missing), pa and ps (patients asked and satisfied; -1 if not written),
    //   s (response status, one letter each: F full, P partial, N none, I no issue to answer, - no report), th (topics).
    public function data(): array
    {
        $medicines = array_values(ClinicOnWheelsVisitImport::items('med'));
        $strips = array_values(ClinicOnWheelsVisitImport::items('strip'));
        $replies = $this->replies();
        $byDistrict = [];
        $day0 = null;

        foreach ($this->visitRows() as $row) {
            $visit = $this->visit($row);
            $day0 = $day0 === null ? $visit['dt'] : min($day0, $visit['dt']);
            $visit['r'] = $replies[ClinicOnWheelsResponseImport::key($visit['ts'], $row->district)] ?? null;
            $byDistrict[trim((string) $row->district)][ClinicOnWheelsVehicle::key($visit['veh']) ?? ''][] = $visit;
        }

        ksort($byDistrict, SORT_STRING);

        $start = $day0 === null ? 0 : strtotime($day0.' UTC');
        $districts = [];
        $units = [];
        $list = ['id' => [], 'u' => [], 'dt' => [], 'f' => [], 'mm' => [], 'st' => [], 'pa' => [], 'ps' => [], 's' => '', 'th' => []];
        $reportedFrom = null;
        $answeredTo = null;

        foreach ($byDistrict as $district => $clinics) {
            $point = FieldHospitalDistricts::headquarters((string) $district);
            $districts[] = [(string) $district, $point[0] ?? null, $point[1] ?? null];
            // Keys such as "003" and "Hazro COW-3" in the same order each time.
            ksort($clinics, SORT_STRING);

            foreach ($clinics as $key => $visits) {
                usort($visits, fn ($a, $b) => [$a['dt'], $a['ts'], $a['id']] <=> [$b['dt'], $b['ts'], $b['id']]);
                $units[] = [count($districts) - 1, (string) $key, $key === '' ? '' : ClinicOnWheelsVehicle::label(array_column($visits, 'veh'))];

                foreach ($visits as $visit) {
                    $list['id'][] = $visit['id'];
                    $list['u'][] = count($units) - 1;
                    $list['dt'][] = intdiv(strtotime($visit['dt'].' UTC') - $start, 86400);

                    foreach (['f', 'mm', 'st', 'pa', 'ps'] as $value) {
                        $list[$value][] = $visit[$value];
                    }

                    [$status, $topics] = $visit['r'] ?? ['-', 0];
                    $list['s'] .= $status;
                    $list['th'][] = $topics;

                    if ($status !== '-') {
                        $reportedFrom = $reportedFrom === null ? $visit['dt'] : min($reportedFrom, $visit['dt']);
                    }

                    if ($status === 'F' || $status === 'P') {
                        $answeredTo = $answeredTo === null ? $visit['dt'] : max($answeredTo, $visit['dt']);
                    }
                }
            }
        }

        return [
            'meta' => [
                'chk' => self::CHECKS,
                'themes' => array_map(fn ($topic) => [$topic[0], $topic[1]], self::TOPICS),
                'MN' => $medicines,
                'SN' => $strips,
                'day0' => $day0,
                // The first visit with a report row, and the latest visit with an answered one.
                'rfirst' => $reportedFrom,
                'lastAns' => $answeredTo,
                'districts' => FieldHospitalDistricts::count(),
                'details' => self::MAX_DETAILS,
            ],
            'd' => $districts,
            'u' => $units,
            'v' => $list,
        ];
    }

    // What the page shows of these visits when one is opened, by visit id: the place and vehicle as written, who was
    // absent, the equipment missing, what patients said, the rating, the photo links, and SMU's observation with the
    // department's response and its evidence PDFs.
    public function details(array $ids): array
    {
        $equipment = ClinicOnWheelsVisitImport::items('eq');
        $rows = ClinicOnWheelsVisit::query()->toBase()
            ->whereIntegerInRaw('id', array_slice($ids, 0, self::MAX_DETAILS))
            ->get([
                'id', 'form_timestamp', 'district', 'cow_location', 'vehicle_number', 'location_on_schedule', 'absent_staff',
                'patient_reported_issues', 'overall_rating', 'image_links', ...array_keys($equipment),
            ]);
        $replies = ClinicOnWheelsResponse::query()->toBase()
            ->whereIn('visit_timestamp', $rows->pluck('form_timestamp'))
            ->get(['id', 'visit_timestamp', 'district', 'observations', 'department_response', 'action_status'])
            ->keyBy(fn ($reply) => ClinicOnWheelsResponseImport::key($reply->visit_timestamp, $reply->district));
        $pdfs = ResponseEvidence::of((new ClinicOnWheelsResponse)->getTable())
            ->whereIn('response_id', $replies->pluck('id'))
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'response_id'])
            ->groupBy('response_id');
        $details = [];

        foreach ($rows as $row) {
            $reply = $replies[ClinicOnWheelsResponseImport::key($row->form_timestamp, $row->district)] ?? null;
            $answered = $reply !== null && in_array(self::status($reply->action_status), ['F', 'P'], true);

            $details[$row->id] = [
                'loc' => self::oneLine($row->cow_location),
                'veh' => self::written($row->vehicle_number) ?? '',
                'ab' => self::absent($row->absent_staff),
                'eq' => array_values(array_intersect_key($equipment, array_filter($equipment, fn ($column) => self::is($row->{$column}, 'Not available'), ARRAY_FILTER_USE_KEY))),
                'pi' => self::patientIssues($row->patient_reported_issues),
                'rt' => self::written($row->overall_rating) ?? '',
                'ph' => self::photos($row->image_links),
                'o' => $reply === null ? '' : self::masked(self::oneLine($reply->observations)),
                'x' => $answered ? self::masked(self::points(self::written($reply->department_response) ?? '')) : '',
                'pd' => $reply === null ? [] : ($pdfs[$reply->id] ?? collect())->pluck('id')->all(),
            ];
        }

        return $details;
    }

    // The visits whose place has these words, latest first, for the map's search.
    public function places(string $words): array
    {
        $words = addcslashes($words, '\\%_');

        return ClinicOnWheelsVisit::query()->toBase()
            ->where('cow_location', 'like', "%{$words}%")
            ->orderByDesc('visited_at')
            ->orderByDesc('id')
            ->limit(self::MAX_PLACES)
            ->get(['id', 'cow_location'])
            ->map(fn ($row) => ['id' => $row->id, 'loc' => self::oneLine($row->cow_location)])
            ->all();
    }

    private function visitRows(): iterable
    {
        return ClinicOnWheelsVisit::query()->toBase()
            ->select([
                'id', 'form_timestamp', 'visited_at', 'district', 'vehicle_number', 'operating_on_schedule',
                'location_on_schedule', 'residents_aware', 'absent_staff', 'tablets_for_emr', 'data_in_emr',
                'patient_reported_issues', 'patients_asked', 'patients_satisfied',
                ...$this->columnsOf('med'),
                ...$this->columnsOf('strip'),
                ...$this->columnsOf('eq'),
            ])
            ->lazyById(self::CHUNK);
    }

    // The columns of the medicines ("med"), test strips ("strip") or equipment ("eq"), in the file's order.
    private function columnsOf(string $kind): array
    {
        return $this->columns[$kind] ??= array_keys(ClinicOnWheelsVisitImport::items($kind));
    }

    // One visit's problems and numbers.
    private function visit(object $row): array
    {
        $missing = fn (string $kind) => array_keys(array_filter($this->columnsOf($kind), fn ($column) => self::is($row->{$column}, 'Not available')));

        $medicines = $missing('med');
        $strips = $missing('strip');
        $absent = self::absent($row->absent_staff);
        $asked = $row->patients_asked === null ? null : (int) $row->patients_asked;
        $satisfied = $asked === null ? null : min((int) $row->patients_satisfied, $asked);
        $notFound = self::is($row->location_on_schedule, self::NOT_FOUND);

        $found = [
            'nf' => $notFound,
            'loc' => self::is($row->location_on_schedule, self::AWAY),
            'sch' => self::is($row->operating_on_schedule, 'No'),
            'aw' => in_array(mb_strtolower(trim((string) $row->residents_aware)), self::UNAWARE, true),
            'doc' => in_array('Doctor', $absent, true),
            'stf' => array_diff($absent, ['Doctor']) !== [],
            'med' => $medicines !== [],
            'strp' => $strips !== [],
            'eq' => $missing('eq') !== [],
            'tab' => self::is($row->tablets_for_emr, 'No'),
            'emr' => self::is($row->data_in_emr, 'No'),
            'pis' => self::patientIssues($row->patient_reported_issues) !== [],
            'pat' => $asked !== null && $satisfied < $asked,
        ];

        if ($notFound) {
            $found = array_intersect_key($found, array_flip(self::COUNTED_WHEN_NOT_FOUND));
        }

        return [
            'id' => (int) $row->id,
            'ts' => substr((string) $row->form_timestamp, 0, 19),
            'dt' => substr((string) $row->visited_at, 0, 10),
            'veh' => self::written($row->vehicle_number) ?? '',
            'f' => self::bits(array_keys(array_filter(array_column(self::CHECKS, 0), fn ($id) => $found[$id] ?? false))),
            'mm' => self::bits($medicines),
            'st' => self::bits($strips),
            'pa' => $asked ?? -1,
            'ps' => $satisfied ?? -1,
        ];
    }

    // The department's responses by the visit's Timestamp and district: [status, topics as the sum of 2^position].
    private function replies(): array
    {
        $replies = [];

        foreach (ClinicOnWheelsResponse::query()->toBase()
            ->select(['id', 'visit_timestamp', 'district', 'action_status', 'department_response'])
            ->lazyById(self::CHUNK) as $row) {
            $status = self::status($row->action_status);
            $topics = 0;

            if ($status === 'F' || $status === 'P') {
                $text = self::oneLine($row->department_response);
                $topics = self::bits(array_keys(array_filter(self::TOPICS, fn ($topic) => preg_match($topic[2], $text) === 1)));
            }

            $replies[ClinicOnWheelsResponseImport::key($row->visit_timestamp, $row->district)] = [$status, $topics];
        }

        return $replies;
    }

    private function cards(array $data): array
    {
        $list = $data['v'];
        $visits = count($list['id']);
        $issues = count(array_filter($list['f']));
        $answered = substr_count($list['s'], 'F') + substr_count($list['s'], 'P');
        $reported = $answered + substr_count($list['s'], 'N');

        $clinics = array_filter($data['u'], fn ($unit) => $unit[1] !== '');
        $districts = count(array_unique(array_column($clinics, 0)));
        // How many visits each clinic with more than one had.
        $again = array_values(array_filter(array_intersect_key(array_count_values($list['u']), $clinics), fn ($count) => $count > 1));
        $twice = count($again);

        $day = fn (int $days) => strtotime($data['meta']['day0'].' UTC') + $days * 86400;

        return [
            'total' => [count($clinics), 'Vehicles seen by SMU in '.number_format($districts).' of Punjab\'s '.$data['meta']['districts'].' districts'],
            'visited' => [$visits, $visits ? $this->range($day(min($list['dt'])), $day(max($list['dt']))) : ''],
            'issues' => [$issues, $visits ? $this->percent($issues, $visits).'% of visits found at least one problem' : ''],
            'replied' => [$answered, 'Of '.$this->plural($reported, 'report', 'reports').' with issues sent to the department'],
            'twice' => [$twice, $twice ? ($twice === 1 ? 'Clinic' : 'Clinics').' SMU went back to (same vehicle); usually '.$this->plural($this->median($again), 'visit', 'visits').' each' : 'Visited only once so far'],
        ];
    }

    // The status the response sheet marks: F full action, P partial, I no issue to answer, N nothing yet.
    public static function status(?string $action): string
    {
        $action = mb_strtolower(trim((string) $action));

        return match (true) {
            str_starts_with($action, 'full') => 'F',
            str_starts_with($action, 'partial') => 'P',
            str_starts_with($action, 'no issue') => 'I',
            default => 'N',
        };
    }

    // A value as written, or null when the cell is empty or says "Null", the files' word for an empty cell.
    public static function written(?string $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' || strcasecmp($text, 'null') === 0 ? null : $text;
    }

    public static function masked(string $text): string
    {
        return (string) preg_replace(self::PERSONAL_NUMBER, '[number removed]', $text);
    }

    // The staff marked absent; the form's "None" and "All staff available" are nobody.
    private static function absent(?string $cell): array
    {
        $names = array_map('trim', explode(';', self::written($cell) ?? ''));

        return array_values(array_filter($names, fn ($name) => $name !== '' && ! self::is($name, 'None') && ! self::is($name, 'All staff available')));
    }

    private static function patientIssues(?string $cell): array
    {
        $issues = [];

        foreach (explode(';', mb_strtolower((string) $cell)) as $said) {
            foreach (self::PATIENT_ISSUES as [$start, $shown]) {
                if (str_starts_with(trim($said), $start)) {
                    $issues[$shown] = $shown;
                }
            }
        }

        sort($issues);

        return $issues;
    }

    // The visit's photo links: Drive files by their id (the page shows them small), other links as written.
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

    private static function is(?string $value, string $answer): bool
    {
        return strcasecmp(trim((string) $value), $answer) === 0;
    }

    // A written note with its spacing evened out; blank for "Null".
    private static function oneLine(?string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', self::written($value) ?? ''));
    }

    // A response keeps a line break only where a point starts ("2.", "•"); the others only wrap a sentence.
    private static function points(string $text): string
    {
        $text = (string) preg_replace('/\s*\R\s*(?!\d{1,2}[.)]|•)/u', ' ', $text);

        return trim((string) preg_replace(['/[^\S\n]*\R\s*/u', '/[^\S\n]{2,}/u'], ["\n", ' '], $text));
    }

    private static function bits(array $positions): int
    {
        return array_sum(array_map(fn ($position) => 1 << $position, $positions));
    }

    // "Apr 2025 to Nov 2026", or one month.
    private function range(int $from, int $to): string
    {
        [$from, $to] = [gmdate('M Y', $from), gmdate('M Y', $to)];

        return $from === $to ? $from : $from.' to '.$to;
    }

    private function median(array $values): int
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 ? $values[$middle] : (int) round(($values[$middle - 1] + $values[$middle]) / 2);
    }

    private function percent(int $part, int $whole): string
    {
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
