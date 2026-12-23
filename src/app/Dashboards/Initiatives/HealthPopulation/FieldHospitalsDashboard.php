<?php

namespace App\Dashboards\Initiatives\HealthPopulation;

use App\Imports\Initiatives\HealthPopulation\FieldHospitalVisitImport;
use App\Models\DepartmentResponseImage;
use App\Models\Initiatives\HealthPopulation\FieldHospitalResponse;
use App\Models\Initiatives\HealthPopulation\FieldHospitalVisit;
use App\Support\Responses\Forms\ResponseEvidence;
use Illuminate\Support\Facades\Cache;

// Joins our visits and the department's responses, one entry per district's field hospital, in the shape the Field
// Hospitals design reads, with the design's own rules:
// - Each district has one field hospital; every visit in a district is a visit to it. Its pin is at the district
//   headquarters (FieldHospitalDistricts), because the hospital moves.
// - A visit's problems come from the form's answers, not from written notes. A hospital not found anywhere counts
//   only that (and its schedule, awareness and staff answers). For a Small Field Hospital the X-ray machine, X-ray
//   room and electrolyte analyzer are not counted. Staff absence does not count when only the vaccinator was absent.
// - A response is matched to its visit by the visit form's Timestamp, and read for its status and topics.
// Columns kept but never shown (contacts, staff names, remarks, extra media) are not read here at all.
// The page's script works out every figure from this, so changing a filter needs no new download. The result is
// kept until a file changes.
class FieldHospitalsDashboard
{
    // Change this when the shape of the data changes, so browsers and the cache don't keep the old copy.
    private const DATA_VERSION = 1;

    // The design's problems, in its order: [id, label].
    public const CHECKS = [
        ['nf', 'Hospital not found at any location'],
        ['loc', 'Parked away from its scheduled place'],
        ['sch', 'Not working to its schedule'],
        ['aw', 'No announcements, residents unaware'],
        ['stf', 'Staff absent (doctor, LHV, dispenser or other)'],
        ['med', 'Some listed medicines not available'],
        ['eq', 'Some equipment not available'],
        ['lab', 'Not all 11 lab tests available'],
        ['tab', 'No tablets for EMR'],
        ['emr', 'Patient data not entered in EMR'],
        ['fake', 'Suspected fake entries in EMR'],
        ['cln', 'Unclean or dilapidated area'],
        ['pat', 'Not all patients satisfied'],
    ];

    // What the department's answered responses talk about, in the design's order: [id, label, wording that marks it].
    // Read from the response with its spacing evened out; a response can have several.
    private const TOPICS = [
        ['med', 'Medicines: stock delayed or not issued by MSD', '/\bmedicines?\b|\bMSD\b/i'],
        ['small', 'Small hospital: no X-ray / electrolyte unit by design', '/by default|not exists in the small field hospital|is small field hospital while there is no/i'],
        ['xray', 'X-ray machine broken, parts awaited from abroad', '/(?<!house an )x[- ]?ray machines?/i'],
        ['tests', 'Test kits awaited from health programmes', '/testing devices|\bRDTs?\b|rapid test|test(?:ing)? kits|cholest/i'],
        ['equip', 'Autoclave or analyzer: not needed or under repair', '/autoclave|chemistry analy[sz]er|electrolyte analy[sz]er was|\bCBC machine/i'],
        ['staff', 'Staff absence explained', '/vaccinator|attendance|reliever|\bLHV (?:was|were) present|\bhelper\b|emergency/i'],
        ['emr', 'EMR and patient records explained', '/\bEMR\b|electronic medical record|patient data|\bregistered\b|contact no|mobile number/i'],
        ['loc', 'Location, timing or flood duty explained', '/flood|deploy|location|start[- ]?time|parked|focal person|announcement/i'],
        ['clean', 'Cleanliness explained', '/unclean|untidy|\bfloor\b|shuffling/i'],
    ];

    // Phone numbers in the written notes are never shown.
    private const PHONE = '/(?<!\d)(?:\+?92[\s-]?|0)3\d(?:[\s-]{0,2}\d){7,10}(?!\d)/';

    // The answers that mean a problem, as the visit form writes them (compared without case).
    private const NOT_FOUND = 'not available at any location';

    private const AWAY = 'located at undesignated place';

    private const UNAWARE = ['no announcements; residents unaware', 'residents found location hard to reach'];

    // Not on a Small Field Hospital, as the department says.
    private const SMALL_EQUIPMENT = ['eq_x_ray_machine', 'eq_electrolyte_analyzer'];

    private const SMALL_ROOMS = ['clean_x_ray_room'];

    // Vehicle numbers that are not a vehicle's number ("Applied For Registration", "No number alloted").
    private const NO_NUMBER = '/regist|allot|no number|not allot/i';

    // Changes whenever any of the sources change.
    public function version(): string
    {
        $parts = [self::DATA_VERSION];

        foreach ([FieldHospitalVisit::class, FieldHospitalResponse::class] as $model) {
            $parts[] = json_encode($model::query()->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last, MAX(updated_at) AS changed')->first());
        }

        // Photos submitted with replies (Submit response).
        $parts[] = json_encode($this->images()->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last')->first());
        // Evidence PDFs submitted with replies.
        $parts[] = json_encode(ResponseEvidence::of((new FieldHospitalResponse)->getTable())->toBase()->selectRaw('COUNT(*) AS n, MAX(id) AS last')->first());

        return md5(implode('|', $parts));
    }

    public function data(): array
    {
        return Cache::remember('field-hospitals-dashboard:'.$this->version(), now()->addDay(), fn () => $this->build());
    }

    // The design's five banner cards for all of Punjab and every visit: [value, line under it]. The page's script
    // works out the same from the same data, so nothing jumps when it loads.
    public function headline(array $data): array
    {
        $visits = 0;
        $issues = 0;
        $reported = 0;
        $answered = 0;
        $twice = 0;
        $counts = [];
        $first = null;
        $last = null;

        foreach ($data['hosp'] as $hospital) {
            $visits += count($hospital['v']);

            if (count($hospital['v']) > 1) {
                $twice++;
                $counts[] = count($hospital['v']);
            }

            foreach ($hospital['v'] as $visit) {
                $issues += $visit['f'] === [] ? 0 : 1;
                $first = $first === null || $visit['dt'] < $first ? $visit['dt'] : $first;
                $last = $last === null || $visit['dt'] > $last ? $visit['dt'] : $last;

                if ($visit['r'] !== null && $visit['r']['s'] !== 'I') {
                    $reported++;
                    $answered += in_array($visit['r']['s'], ['F', 'P'], true) ? 1 : 0;
                }
            }
        }

        $hospitals = count($data['hosp']);
        $usual = $this->median($counts);

        return [
            'total' => [$hospitals, 'One per district, in '.number_format($hospitals).' of Punjab\'s '.$data['meta']['districts'].' districts'],
            'visited' => [$visits, $visits ? $this->range($first, $last) : ''],
            'issues' => [$issues, $visits ? $this->percent($issues, $visits).'% of visits found at least one problem' : ''],
            'replied' => [$answered, 'Of '.$this->plural($reported, 'report', 'reports').' with issues sent to the department'],
            'twice' => [$twice, $twice ? ($twice === 1 ? 'Hospital' : 'Hospitals').' SMU went back to; usually '.$this->plural((int) $usual, 'visit', 'visits').' each' : 'Visited only once so far'],
        ];
    }

    private function build(): array
    {
        $medicines = FieldHospitalVisitImport::items('Medicine');
        $equipment = FieldHospitalVisitImport::items('Equipment');
        $rooms = FieldHospitalVisitImport::items('Cleanliness');
        $replies = $this->replies();

        $columns = [
            'id', 'form_timestamp', 'visited_at', 'district', 'uc_and_location', 'vehicle_number', 'hospital_type',
            'operating_on_schedule', 'at_designated_location', 'optimal_location_awareness', 'staff_on_duty', 'absent_staff',
            'lab_tests_available', 'tablets_for_emr', 'data_in_emr', 'patient_satisfaction', 'patients_asked',
            'patients_satisfied', 'fake_emr_entries', 'overall_rating', 'image_links',
            ...array_keys($medicines), ...array_keys($equipment), ...array_keys($rooms),
        ];

        // Each district's visits, in date order (then the form's Timestamp).
        $byDistrict = [];

        foreach (FieldHospitalVisit::query()->toBase()->orderBy('visited_at')->orderBy('form_timestamp')->orderBy('id')->cursor() as $row) {
            $byDistrict[trim((string) $row->district)][] = $row;
        }

        $hospitals = [];
        $answeredFrom = null;
        $answeredTo = null;

        foreach ($byDistrict as $district => $rows) {
            $type = $this->hospitalType($rows);
            $visits = [];

            foreach ($rows as $row) {
                $visit = $this->visit($row, $type, $medicines, $equipment, $rooms);
                $visit['r'] = $replies[substr((string) $row->form_timestamp, 0, 19)] ?? null;

                if ($visit['r'] !== null) {
                    $answeredFrom = $answeredFrom === null || $visit['dt'] < $answeredFrom ? $visit['dt'] : $answeredFrom;

                    if (in_array($visit['r']['s'], ['F', 'P'], true)) {
                        $answeredTo = $answeredTo === null || $visit['dt'] > $answeredTo ? $visit['dt'] : $answeredTo;
                    }
                }

                $visits[] = $visit;
            }

            $point = FieldHospitalDistricts::headquarters($district);

            $hospitals[] = [
                'k' => $district,
                'd' => $district,
                'ty' => $type,
                'veh' => $this->vehicle($rows),
                'la' => $point[0] ?? null,
                'lo' => $point[1] ?? null,
                'v' => $visits,
            ];
        }

        usort($hospitals, fn ($a, $b) => strcmp($a['d'], $b['d']));

        return [
            'hosp' => $hospitals,
            'meta' => [
                'chk' => self::CHECKS,
                'themes' => array_map(fn ($topic) => [$topic[0], $topic[1]], self::TOPICS),
                // The first visit with a report row, and the latest visit with an answered one.
                'rfirst' => $answeredFrom,
                'lastAns' => $answeredTo,
                'nMed' => count($medicines),
                'districts' => FieldHospitalDistricts::count(),
            ],
        ];
    }

    // One visit, in the design's short names.
    private function visit(object $row, string $hospitalType, array $medicines, array $equipment, array $rooms): array
    {
        $is = fn (?string $value, string $answer) => strcasecmp(trim((string) $value), $answer) === 0;
        $small = $hospitalType === 'S';

        $missing = [];
        foreach ($medicines as $column => $name) {
            if ($is($row->{$column}, 'Not available')) {
                $missing[] = $name;
            }
        }

        $noEquipment = [];
        foreach ($equipment as $column => $name) {
            if ($is($row->{$column}, 'Not available') && ! ($small && in_array($column, self::SMALL_EQUIPMENT, true))) {
                $noEquipment[] = $name;
            }
        }

        $unclean = [];
        foreach ($rooms as $column => $name) {
            if (($is($row->{$column}, 'Unclean') || $is($row->{$column}, 'Dilapidated')) && ! ($small && in_array($column, self::SMALL_ROOMS, true))) {
                $unclean[] = $name;
            }
        }

        $staffOff = $is($row->staff_on_duty, 'No');
        $absent = self::written($row->absent_staff);
        $onlyVaccinator = $staffOff && $is($absent, 'Vaccinator');
        $notFound = $is($row->at_designated_location, self::NOT_FOUND);

        $found = [
            'nf' => $notFound,
            'loc' => $is($row->at_designated_location, self::AWAY),
            'sch' => $is($row->operating_on_schedule, 'No'),
            'aw' => in_array(mb_strtolower(trim((string) $row->optimal_location_awareness)), self::UNAWARE, true),
            'stf' => $staffOff && ! $onlyVaccinator,
            'med' => $missing !== [],
            'eq' => $noEquipment !== [],
            'lab' => $is($row->lab_tests_available, 'No'),
            'tab' => $is($row->tablets_for_emr, 'No'),
            'emr' => $is($row->data_in_emr, 'No'),
            'fake' => self::written($row->fake_emr_entries) !== null,
            'cln' => $unclean !== [],
            'pat' => $is($row->patient_satisfaction, 'Not all satisfied'),
        ];

        // A hospital not found anywhere counts only that, with its schedule, awareness and staff answers.
        if ($notFound) {
            $found = array_intersect_key($found, array_flip(['nf', 'sch', 'aw', 'stf']));
        }

        $asked = (int) ($row->patients_asked ?? 0);

        return [
            'id' => (int) $row->id,
            'dt' => substr((string) $row->visited_at, 0, 10),
            'loc' => trim((string) $row->uc_and_location),
            'veh' => self::written($row->vehicle_number) ?? '',
            'ty' => self::type($row->hospital_type),
            'f' => array_keys(array_filter($found)),
            'vac' => $onlyVaccinator ? 1 : 0,
            'ab' => $staffOff && $absent !== null && ! $is($absent, 'None') ? $absent : '',
            'mm' => $missing,
            'eq' => $noEquipment,
            'cl' => $unclean,
            'pa' => $asked,
            'ps' => min((int) ($row->patients_satisfied ?? 0), $asked),
            'rt' => self::written($row->overall_rating) ?? '',
            'ph' => self::photos($row->image_links),
        ];
    }

    // The hospital's type: the one its visits name most, or on a tie the latest visit's.
    private function hospitalType(array $rows): string
    {
        $counts = [];

        foreach ($rows as $row) {
            $type = self::type($row->hospital_type);

            if ($type !== '') {
                $counts[$type] = ($counts[$type] ?? 0) + 1;
            }
        }

        if ($counts === []) {
            return '';
        }

        $most = max($counts);
        $latest = '';

        foreach ($rows as $row) {
            $type = self::type($row->hospital_type);

            if (($counts[$type] ?? 0) === $most) {
                $latest = $type;
            }
        }

        return $latest;
    }

    // The hospital's vehicle: the number its visits name most, or on a tie the first named; none if no visit names one.
    private function vehicle(array $rows): string
    {
        $counts = [];

        foreach ($rows as $row) {
            $number = self::written($row->vehicle_number);

            if ($number !== null && preg_match(self::NO_NUMBER, $number) !== 1) {
                $counts[$number] = ($counts[$number] ?? 0) + 1;
            }
        }

        if ($counts === []) {
            return '';
        }

        // Counts keep the order the numbers were first named in, so the first highest is the first named.
        return (string) array_search(max($counts), $counts, true);
    }

    // The department's responses by the visit's Timestamp: status (F fully actioned, P partly, N no response, I no
    // issue to answer), SMU's observation, the medicines not available, the response itself where it was answered,
    // its topics, whether it speaks of a penalty, and the photos sent with it on the page.
    private function replies(): array
    {
        $photos = [];
        foreach ($this->images()->orderBy('position')->orderBy('id')->get(['id', 'response_id']) as $image) {
            $photos[$image->response_id][] = $image->id;
        }
        // And the evidence PDFs sent with it.
        $pdfs = ResponseEvidence::idsBy((new FieldHospitalResponse)->getTable(), 'response_id');

        $replies = [];

        foreach (FieldHospitalResponse::query()->toBase()->orderBy('id')->cursor() as $row) {
            $status = $this->status($row->action_status, $row->observations);
            $answered = in_array($status, ['F', 'P'], true);
            $response = $answered ? self::paragraph((string) self::written($row->department_response)) : '';
            $even = trim((string) preg_replace('/\s+/u', ' ', $response));

            $replies[substr((string) $row->visit_timestamp, 0, 19)] = [
                's' => $status,
                'o' => self::masked(self::paragraph(self::written($row->observations) ?? '')),
                'm' => self::written($row->unavailable_medicines) ?? '',
                'x' => self::masked($response),
                'th' => $answered ? array_values(array_map(fn ($topic) => $topic[0], array_filter(self::TOPICS, fn ($topic) => preg_match($topic[2], $even) === 1))) : [],
                'pen' => $answered && preg_match('/penalt/i', $response) === 1 ? 1 : 0,
                'im' => $photos[$row->id] ?? [],
                'pd' => $pdfs[$row->id] ?? [],
            ];
        }

        return $replies;
    }

    // As the response sheet marks it; a report whose observation says there was no issue needs no answer.
    private function status(?string $action, ?string $observation): string
    {
        $action = mb_strtolower(trim((string) $action));

        return match (true) {
            str_starts_with($action, 'fully') => 'F',
            str_starts_with($action, 'partial') => 'P',
            str_starts_with($action, 'no issue'), preg_match('/^\s*no issues?\b/i', (string) $observation) === 1 => 'I',
            default => 'N',
        };
    }

    private function images()
    {
        return DepartmentResponseImage::query()->where('response_table', (new FieldHospitalResponse)->getTable());
    }

    // L for a Large Field Hospital, S for a Small one.
    private static function type(?string $value): string
    {
        $value = mb_strtolower((string) $value);

        return match (true) {
            str_contains($value, 'small') => 'S',
            str_contains($value, 'large') => 'L',
            default => '',
        };
    }

    // As the design shows a written note: a new line only where a point starts ("•"); the file's other line
    // breaks, which wrap a sentence, become spaces.
    private static function paragraph(string $text): string
    {
        $text = (string) preg_replace('/[^\S\n]*\n(?![^\S\n]*•)[^\S\n]*/u', ' ', str_replace(["\r\n", "\r"], "\n", $text));

        return trim((string) preg_replace('/ {2,}/', ' ', $text));
    }

    private static function masked(string $text): string
    {
        return (string) preg_replace(self::PHONE, '[number removed]', $text);
    }

    // The visit's photo links: Drive files by their id (the page shows them small), other links as written.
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

    // A value as written, or null when the cell is empty or says "Null", the files' word for an empty cell.
    private static function written(?string $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' || strcasecmp($text, 'null') === 0 ? null : $text;
    }

    // "Apr 2025 to Nov 2026", or one month.
    private function range(string $from, string $to): string
    {
        $month = fn (string $date) => date('M Y', strtotime($date));

        return $month($from) === $month($to) ? $month($from) : $month($from).' to '.$month($to);
    }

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
