<?php

namespace App\Dashboards\Initiatives\SpecializedHealthcare;

use App\Models\InitiativeFile;
use App\Models\Initiatives\SpecializedHealthcare\TertiaryHospitalCall;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Tertiary Hospitals Patient Feedback: the totals worked out from the call files, for the Call Center menu and
// the page. Every row counts as a call made; a phone number called more than once is one person. The calls table
// holds a million rows and more, so the totals are worked out once for each set of call files, and straight
// after an upload (warm), not while someone waits for the page.
class TertiaryHospitalsDashboard
{
    // The answers to these questions should be written exactly Yes or No.
    private const YES_NO_COLUMNS = ['doctor_behavior_good', 'satisfied_with_service'];

    // For the Call Center menu card (calls, people). The files have no call date (DATE is the patient's visit).
    public function summary(): array
    {
        $totals = $this->totals();

        return [
            'calls' => $totals['calls'],
            'people' => $totals['people'],
            'peopleLabel' => 'patients',
            'lastCall' => null,
        ];
    }

    // Called by the upload job once a file is saved or removed, so the next page visit is quick.
    public function warm(): void
    {
        $this->totals();
        $this->checkCounts();
    }

    // Calls made, people called (each phone number once), calls that reached the patient, and hospitals.
    public function totals(): array
    {
        return Cache::remember('tertiary-hospitals-totals-'.$this->version(), now()->addMonth(), function () {
            $row = DB::table($this->table())
                ->selectRaw('COUNT(*) AS calls, COUNT(DISTINCT phone) AS people, SUM(CASE WHEN call_result = ? THEN 1 ELSE 0 END) AS connected, COUNT(DISTINCT hospital_name) AS hospitals', ['connected'])
                ->first();

            return [
                'calls' => (int) $row->calls,
                'people' => (int) $row->people,
                'connected' => (int) $row->connected,
                'hospitals' => (int) $row->hospitals,
            ];
        });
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

    // How many calls each data check finds.
    public function checkCounts(): array
    {
        return Cache::remember('tertiary-hospitals-checks-'.$this->version(), now()->addMonth(), function () {
            $checks = $this->dataChecks();
            $sums = [];
            $bindings = [];

            foreach ($checks as $key => $check) {
                $sums[] = "SUM(CASE WHEN ({$check['rule']}) THEN 1 ELSE 0 END) AS {$key}";
                array_push($bindings, ...$check['bindings']);
            }

            $counts = DB::table($this->table())->selectRaw(implode(', ', $sums), $bindings)->first();

            return array_map(fn ($key) => (int) ($counts->{$key} ?? 0), array_combine(array_keys($checks), array_keys($checks)));
        });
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

        return md5(json_encode([2, $files]));
    }

    private function table(): string
    {
        return (new TertiaryHospitalCall)->getTable();
    }
}
