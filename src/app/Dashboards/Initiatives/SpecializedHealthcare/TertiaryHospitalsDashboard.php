<?php

namespace App\Dashboards\Initiatives\SpecializedHealthcare;

use App\Jobs\CallCenter\CountTertiaryHospitalPatients;
use App\Models\InitiativeFile;
use App\Models\Initiatives\SpecializedHealthcare\TertiaryHospitalCall;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Tertiary Hospitals Patient Feedback: the totals for the Call Center menu and the page. Every row counts as a
// call made; a phone number called more than once is one patient.
//
// The calls table grows by lakhs of rows every month, so the page never counts it while someone waits. Each call
// file is counted once when it is uploaded, into the summary tables (TertiaryHospitalsSummary), and the page adds
// those up: a few thousand rows, quick for any filter however many years of calls are kept. Only "patients" (each
// phone once) cannot be added up that way; it is counted in the background (CountTertiaryHospitalPatients) and the
// page shows a loader for it until it is ready.
class TertiaryHospitalsDashboard
{
    // The answers to these questions should be written exactly Yes or No.
    private const YES_NO_COLUMNS = ['doctor_behavior_good', 'satisfied_with_service'];

    // Shown for calls with no DISTRICT, and the filter that picks them.
    public const NO_DISTRICT = 'District not given';

    // The patients counted for all dates the last time, for the Call Center menu card while a new count runs.
    private const LATEST_PEOPLE = 'tertiary-hospitals-people-latest';

    // For the Call Center menu card (calls, people). The files have no call date (DATE is the patient's visit).
    public function summary(): array
    {
        $totals = $this->totals();

        return [
            'calls' => $totals['calls'],
            'people' => $totals['people'] ?? (int) Cache::get(self::LATEST_PEOPLE, 0),
            'peopleLabel' => 'patients',
            'lastCall' => null,
        ];
    }

    // Called by the background worker once a file is saved or removed: counts the patients for all dates, so the
    // page has every figure ready, and clears the figures kept for earlier sets of files.
    public function warm(): void
    {
        $this->countPeople('', '');
        $this->data();
        $this->forgetOldFigures();
    }

    // Called just before a call file is deleted (see CallCenterServiceProvider). After a background delete its
    // calls are already gone, so there is nothing left to take away.
    public function forgetFile(InitiativeFile $file): void
    {
        app(TertiaryHospitalsSummary::class)->forgetFile($file->id);
    }

    // The background delete's step (DeleteCallCenterFile): up to $limit of the file's calls, with their patients.
    public function deleteCalls(int $fileId, int $limit): int
    {
        return app(TertiaryHospitalsSummary::class)->deleteCalls($fileId, $limit);
    }

    // The page's figures for all of Punjab and each district, for the visits between the chosen dates (Y-m-d,
    // either may be empty). 'pending' is true while the patients are still being counted for these dates: the
    // rest is complete, and the page asks again for the patients.
    public function data(string $from = '', string $to = ''): array
    {
        $data = Cache::remember(
            'tertiary-hospitals-data-'.$this->version().'-'.$from.'-'.$to,
            now()->addMonth(),
            fn () => $this->build($from, $to)
        );

        $people = $this->people($from, $to);
        $data['meta']['pending'] = $people === null;

        foreach ($people ?? [] as $key => $counts) {
            if (isset($data['agg'][$key])) {
                $data['agg'][$key]['ncalls'] = $counts;
                $data['agg'][$key]['people'] = array_sum($counts);
            }
        }

        return $data;
    }

    // Patients (each phone number once) by how many times they were called (1, 2, 3, 4, 5 or more), for all of
    // Punjab ('ALL') and each district, or null while they are being counted in the background.
    public function people(string $from = '', string $to = ''): ?array
    {
        $people = Cache::get($this->peopleKey($from, $to));

        if ($people === null) {
            CountTertiaryHospitalPatients::dispatch($from, $to);
        }

        return $people;
    }

    // Counts the patients for the dates and keeps the result (the background job). For all dates it reads the
    // patients table, one row per patient; for a date range it has to read the calls between the dates.
    public function countPeople(string $from, string $to): array
    {
        $key = $this->peopleKey($from, $to);

        if (($kept = Cache::get($key)) !== null) {
            return $kept;
        }

        $dated = $from !== '' || $to !== '';
        $people = [];
        $add = function ($rows) use (&$people) {
            foreach ($rows as $row) {
                $key = $row->district === 'ALL' ? 'ALL' : ($row->district === '' ? self::NO_DISTRICT : $row->district);
                $people[$key] ??= [0, 0, 0, 0, 0];
                $people[$key][(int) $row->times - 1] += (int) $row->n;
            }
        };

        // MySQL's scratch space is raised for these queries only, or the counting spills to disk.
        DB::statement('SET SESSION tmp_table_size = 536870912, max_heap_table_size = 536870912');
        try {
            if (! $dated) {
                $patients = TertiaryHospitalsSummary::PATIENTS;
                $add(DB::select("SELECT district, LEAST(calls, 5) AS times, COUNT(*) AS n FROM {$patients} GROUP BY district, times"));
                $add(DB::select("SELECT 'ALL' AS district, LEAST(c, 5) AS times, COUNT(*) AS n FROM (SELECT SUM(calls) AS c FROM {$patients} GROUP BY phone) AS p GROUP BY times"));
            } else {
                // The phone index (phone, district, visit_on) is read in phone order, so each patient is counted
                // as it goes by, whatever the dates.
                $table = $this->table();
                $perPhone = fn (bool $byDistrict) => DB::query()
                    ->fromSub(
                        $this->filtered(DB::table(DB::raw("`{$table}` FORCE INDEX (shcme_thf_phone_index)")), ['from' => $from, 'to' => $to])
                            ->whereNotNull('phone')
                            ->selectRaw(($byDistrict ? "COALESCE(district, '')" : "'ALL'").' AS district, COUNT(*) AS c')
                            ->groupByRaw($byDistrict ? 'phone, district' : 'phone'),
                        'p'
                    )
                    ->selectRaw('district, LEAST(c, 5) AS times, COUNT(*) AS n')
                    ->groupBy('district', 'times')
                    ->get();
                $add($perPhone(true));
                $add($perPhone(false));
            }
        } finally {
            DB::statement('SET SESSION tmp_table_size = DEFAULT, max_heap_table_size = DEFAULT');
        }

        $people['ALL'] ??= [0, 0, 0, 0, 0];
        Cache::put($key, $people, now()->addMonth());

        if (! $dated) {
            Cache::forever(self::LATEST_PEOPLE, array_sum($people['ALL']));
        }

        return $people;
    }

    private function peopleKey(string $from, string $to): string
    {
        return 'tertiary-hospitals-people-'.$this->version().'-'.$from.'-'.$to;
    }

    // The daily totals between the chosen dates. A date chosen leaves out the calls whose DATE is not a day.
    private function daily(string $table, string $from, string $to): Builder
    {
        return DB::table($table)
            ->when($from !== '', fn ($query) => $query->where('visit_on', '>=', $from))
            ->when($to !== '', fn ($query) => $query->where('visit_on', '<=', $to));
    }

    private function build(string $from, string $to): array
    {
        $results = array_keys(TertiaryHospitalCall::RESULTS);
        $fields = array_merge(
            ['calls'],
            array_map(fn ($key) => 'out_'.$key, $results),
            ['out_none', 'fb', 'sat_yes', 'sat_no', 'sat_all', 'doc_yes', 'doc_no', 'doc_all', 'med_yes', 'med_all']
        );
        $daily = TertiaryHospitalsSummary::DAILY;
        $answers = TertiaryHospitalsSummary::ANSWERS;

        // Each hospital in each district, the months of the visits, the Remarks choices and the free medicines
        // answers, added up for the chosen dates.
        $hospitals = $this->daily($daily, $from, $to)
            ->selectRaw('district, hospital_name AS hospital, '.implode(', ', array_map(fn ($field) => "SUM({$field}) AS {$field}", $fields)))
            ->groupBy('district', 'hospital_name')
            ->get();

        $months = $this->daily($daily, $from, $to)
            ->whereNotNull('visit_on')
            ->selectRaw("district, DATE_FORMAT(visit_on, '%Y-%m') AS month, SUM(calls) AS n")
            ->groupBy('district', 'month')
            ->get();

        $remarks = $this->daily($answers, $from, $to)
            ->where('question', 'remarks')
            ->selectRaw('district, hospital_name AS hospital, MIN(answer) AS label, SUM(n) AS n')
            ->groupByRaw('district, hospital_name, LOWER(answer)')
            ->get();

        $medicines = $this->daily($answers, $from, $to)
            ->where('question', 'medicines')
            ->selectRaw('district, MIN(answer) AS label, SUM(n) AS n')
            ->groupByRaw('district, LOWER(answer)')
            ->get();

        $range = DB::table($daily)
            ->selectRaw('MIN(visit_on) AS first, MAX(visit_on) AS last, COALESCE(SUM(CASE WHEN visit_on IS NULL THEN calls END), 0) AS undated')
            ->first();

        // The issue choices, most reported first, each shown with the spelling its first row has.
        $issueTotals = [];
        foreach ($remarks as $row) {
            $key = mb_strtolower($row->label);
            $issueTotals[$key] ??= ['label' => $row->label, 'n' => 0];
            $issueTotals[$key]['n'] += (int) $row->n;
        }
        uasort($issueTotals, fn ($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['label'], $b['label']));
        $issueIndex = array_flip(array_keys($issueTotals));

        $medicineTotals = [];
        foreach ($medicines as $row) {
            $key = mb_strtolower($row->label);
            $medicineTotals[$key] ??= ['label' => $row->label, 'n' => 0];
            $medicineTotals[$key]['n'] += (int) $row->n;
        }
        uasort($medicineTotals, fn ($a, $b) => $b['n'] <=> $a['n']);
        $medicineIndex = array_flip(array_keys($medicineTotals));

        // Each hospital once, by its name, whatever DISTRICT its calls give (a file may leave DISTRICT blank). It is
        // listed under the district most of its calls give.
        $hospitalName = fn (object $row) => $row->hospital === '' ? 'Hospital not given' : $row->hospital;
        $hospitalDistricts = [];
        foreach ($hospitals as $row) {
            $hospitalDistricts[mb_strtolower($hospitalName($row))][$row->district === '' ? self::NO_DISTRICT : $row->district] = (int) $row->calls + ($row->district === '' ? 0 : PHP_INT_MAX / 4);
        }
        $hospitalNames = [];
        $hospitalIndex = [];
        foreach ($hospitals->map($hospitalName)->unique(fn ($name) => mb_strtolower($name))->sort()->values() as $i => $name) {
            $districts = $hospitalDistricts[mb_strtolower($name)];
            arsort($districts);
            $hospitalNames[] = [$name, array_key_first($districts)];
            $hospitalIndex[mb_strtolower($name)] = $i;
        }

        $district = fn (string $name) => $name === '' ? self::NO_DISTRICT : $name;
        $agg = [];
        $group = function (string $key) use (&$agg, $results, $issueTotals, $medicineTotals) {
            $agg[$key] ??= [
                'calls' => 0, 'fb' => 0, 'people' => 0,
                'out' => array_fill_keys(array_merge($results, ['none']), 0),
                'sat' => [0, 0, 0], 'doc' => [0, 0, 0],
                'med' => array_fill(0, count($medicineTotals), 0),
                'cat' => array_fill(0, count($issueTotals), 0),
                'ncalls' => [0, 0, 0, 0, 0],
                'months' => [],
                'hosp' => [],
            ];
        };

        foreach ($hospitals as $row) {
            $name = $district($row->district);
            $h = $hospitalIndex[mb_strtolower($hospitalName($row))];
            $line = [
                'h' => $h, 'calls' => (int) $row->calls, 'con' => (int) $row->out_connected, 'fb' => (int) $row->fb,
                'sat' => [(int) $row->sat_yes, (int) $row->sat_no, (int) $row->sat_all],
                'doc' => [(int) $row->doc_yes, (int) $row->doc_no, (int) $row->doc_all],
                'med' => [(int) $row->med_yes, (int) $row->med_all],
                'cat' => array_fill(0, count($issueTotals), 0),
            ];

            foreach (['ALL', $name] as $key) {
                $group($key);
                $g = &$agg[$key];
                $g['calls'] += $line['calls'];
                $g['fb'] += $line['fb'];
                foreach (array_merge($results, ['none']) as $result) {
                    $g['out'][$result] += (int) $row->{'out_'.$result};
                }
                foreach ([0, 1, 2] as $i) {
                    $g['sat'][$i] += $line['sat'][$i];
                    $g['doc'][$i] += $line['doc'][$i];
                }
                unset($g);
            }

            // The same hospital may come with its district written in different capitals in different files.
            if (isset($agg[$name]['hosp'][$h])) {
                $kept = &$agg[$name]['hosp'][$h];
                foreach (['calls', 'con', 'fb'] as $k) {
                    $kept[$k] += $line[$k];
                }
                foreach (['sat', 'doc', 'med'] as $k) {
                    foreach ($line[$k] as $j => $n) {
                        $kept[$k][$j] += $n;
                    }
                }
                unset($kept);
            } else {
                $agg[$name]['hosp'][$h] = $line;
            }
        }

        foreach ($remarks as $row) {
            $name = $district($row->district);
            $i = $issueIndex[mb_strtolower($row->label)];
            $h = $hospitalIndex[mb_strtolower($hospitalName($row))] ?? null;
            $agg['ALL']['cat'][$i] += (int) $row->n;
            if (isset($agg[$name])) {
                $agg[$name]['cat'][$i] += (int) $row->n;
                if ($h !== null && isset($agg[$name]['hosp'][$h])) {
                    $agg[$name]['hosp'][$h]['cat'][$i] += (int) $row->n;
                }
            }
        }

        foreach ($medicines as $row) {
            $i = $medicineIndex[mb_strtolower($row->label)];
            $agg['ALL']['med'][$i] += (int) $row->n;
            if (isset($agg[$district($row->district)])) {
                $agg[$district($row->district)]['med'][$i] += (int) $row->n;
            }
        }

        foreach ($months as $row) {
            foreach (['ALL', $district($row->district)] as $key) {
                if (isset($agg[$key])) {
                    $agg[$key]['months'][$row->month] = ($agg[$key]['months'][$row->month] ?? 0) + (int) $row->n;
                }
            }
        }

        // Each hospital row as a short list, so the page gets little to read; ALL has every hospital.
        foreach ($agg as $key => &$g) {
            if ($key !== 'ALL') {
                ksort($g['months']);
                $g['hosp'] = array_values(array_map(fn ($line) => [$line['h'], $line['calls'], $line['con'], $line['fb'], $line['sat'], $line['doc'], $line['med'], $line['cat']], $g['hosp']));
            }
        }
        unset($g);

        $group('ALL');
        ksort($agg['ALL']['months']);
        // All of Punjab: each hospital once, its calls in every district added together.
        $all = [];
        foreach (array_diff(array_keys($agg), ['ALL']) as $key) {
            foreach ($agg[$key]['hosp'] as $line) {
                if (! isset($all[$line[0]])) {
                    $all[$line[0]] = $line;

                    continue;
                }
                $sum = &$all[$line[0]];
                foreach ([1, 2, 3] as $i) {
                    $sum[$i] += $line[$i];
                }
                foreach ([4, 5, 6, 7] as $i) {
                    foreach ($line[$i] as $j => $n) {
                        $sum[$i][$j] += $n;
                    }
                }
                unset($sum);
            }
        }
        ksort($all);
        $agg['ALL']['hosp'] = array_values($all);

        $districts = array_values(array_diff(array_keys($agg), ['ALL']));
        sort($districts);

        return [
            'meta' => [
                'results' => array_merge(array_map(null, $results, array_values(TertiaryHospitalCall::RESULTS)), [['none', 'No call status']]),
                'issues' => array_values(array_column($issueTotals, 'label')),
                'medicines' => array_values(array_column($medicineTotals, 'label')),
                'hospitals' => $hospitalNames,
                'dated' => ['first' => $range->first, 'last' => $range->last, 'undated' => (int) $range->undated],
                'few' => 30,
            ],
            'dists' => $districts,
            'agg' => $agg,
        ];
    }

    // Calls made, patients (each phone number once; null while they are being counted), calls that reached the
    // patient, and hospitals, for all of Punjab and all dates.
    public function totals(): array
    {
        $row = DB::table(TertiaryHospitalsSummary::DAILY)
            ->selectRaw('COALESCE(SUM(calls), 0) AS calls, COALESCE(SUM(out_connected), 0) AS connected, COUNT(DISTINCT hospital_name) AS hospitals')
            ->first();
        $people = $this->people();

        return [
            'calls' => (int) $row->calls,
            'people' => $people === null ? null : array_sum($people['ALL']),
            'connected' => (int) $row->connected,
            'hospitals' => (int) $row->hospitals,
        ];
    }

    // Calls worth a second look in the records table, as SQL with its bindings.
    public function dataChecks(): array
    {
        // HEX compares the answer exactly, so "YES" is listed too.
        $yesNo = implode(' OR ', array_map(fn ($column) => "({$column} IS NOT NULL AND HEX({$column}) NOT IN (HEX(?), HEX(?)))", self::YES_NO_COLUMNS));

        return [
            'other_status' => [
                'label' => 'CALL STATUS not recognised',
                'rule' => 'call_result = ?',
                'bindings' => ['other'],
            ],
            'no_status' => [
                'label' => 'No CALL STATUS',
                'rule' => 'call_status IS NULL',
                'bindings' => [],
            ],
            'other_answer' => [
                'label' => 'Answer not written exactly Yes or No',
                'rule' => $yesNo,
                'bindings' => array_merge(...array_fill(0, count(self::YES_NO_COLUMNS), ['Yes', 'No'])),
            ],
            'no_phone' => [
                'label' => 'No PHONE',
                'rule' => 'phone IS NULL',
                'bindings' => [],
            ],
        ];
    }

    // How many calls each data check finds, and how many calls there are in all ('all'), for the page's
    // filters (district and visit dates), from the daily totals.
    public function checkCounts(array $filters = []): array
    {
        $filters = $this->cleanFilters($filters);

        $row = $this->daily(TertiaryHospitalsSummary::DAILY, $filters['from'], $filters['to'])
            ->when($filters['district'] !== '', fn ($query) => $query->where('district', $filters['district'] === self::NO_DISTRICT ? '' : $filters['district']))
            ->selectRaw('COALESCE(SUM(calls), 0) AS `all`, COALESCE(SUM(out_other), 0) AS other_status, COALESCE(SUM(chk_no_status), 0) AS no_status,
                COALESCE(SUM(chk_other_answer), 0) AS other_answer, COALESCE(SUM(chk_no_phone), 0) AS no_phone')
            ->first();

        return array_map('intval', (array) $row);
    }

    // The page's filters on a query of the calls: the hospital's district, and the patient's visit between two
    // dates. A date chosen leaves out the calls whose DATE is not a day.
    public function filtered($query, array $filters)
    {
        $filters = $this->cleanFilters($filters);

        return $query
            ->when($filters['district'] === self::NO_DISTRICT, fn ($query) => $query->whereNull('district'))
            ->when($filters['district'] !== '' && $filters['district'] !== self::NO_DISTRICT, fn ($query) => $query->where('district', $filters['district']))
            ->when($filters['from'] !== '', fn ($query) => $query->where('visit_on', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->where('visit_on', '<=', $filters['to']));
    }

    private function cleanFilters(array $filters): array
    {
        return ['district' => (string) ($filters['district'] ?? ''), 'from' => (string) ($filters['from'] ?? ''), 'to' => (string) ($filters['to'] ?? '')];
    }

    // Calls are only added or removed with a call file, so the call files say when the totals change. Quick, so
    // it can be asked on every page visit.
    public function version(): string
    {
        $files = DB::table('initiative_files')
            ->join('initiatives', 'initiatives.id', '=', 'initiative_files.initiative_id')
            ->where('initiatives.table_name', $this->table())
            ->where('initiative_files.type', InitiativeFile::TYPE_OUR_VISITS)
            ->selectRaw('COUNT(*) AS n, MAX(initiative_files.id) AS last, SUM(initiative_files.row_count) AS rows_saved')
            ->first();

        // The first number changes when the figures are worked out differently, so earlier ones are not used.
        return md5(json_encode([5, $files]));
    }

    // The figures kept for earlier sets of call files are never asked for again.
    private function forgetOldFigures(): void
    {
        if (config('cache.default') !== 'database') {
            return;
        }

        $prefix = config('cache.prefix').'tertiary-hospitals-';
        DB::table(config('cache.stores.database.table', 'cache'))
            ->where('key', 'like', $prefix.'%')
            ->where('key', 'not like', '%'.$this->version().'%')
            ->where('key', '<>', config('cache.prefix').self::LATEST_PEOPLE)
            ->delete();
    }

    private function table(): string
    {
        return (new TertiaryHospitalCall)->getTable();
    }
}
