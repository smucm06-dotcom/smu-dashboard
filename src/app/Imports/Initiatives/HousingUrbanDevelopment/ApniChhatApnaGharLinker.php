<?php

namespace App\Imports\Initiatives\HousingUrbanDevelopment;

use App\Imports\CallCenter\UploadProgress;
use App\Models\CallCenterUpload;
use Illuminate\Support\Facades\DB;

// Apni Chhat Apna Ghar: links every call on file to the department's list of loan beneficiaries. It runs after
// every upload and after a calls file or the list is deleted, over all calls, so the answer never depends on the
// order things were uploaded in.
//
// A call is linked to the first row in the list with the same CNIC (its digits). As in the design, the call then
// counts in the list's district, whatever district the call file writes; a call whose CNIC is not in the list
// keeps its own district. Calls of people not in the list are kept and shown in the records, but the page does not
// count their feedback (the design's rule).
class ApniChhatApnaGharLinker
{
    private const CALLS = 'hudphe_apni_chhat_apna_ghar';
    private const LIST = 'hudphe_apni_chhat_apna_ghar_beneficiaries';

    // Rows changed per update statement.
    private const UPDATE_CHUNK = 1000;

    public function link(?UploadProgress $progress = null): array
    {
        $total = DB::table(self::CALLS)->count();
        $progress?->phase(CallCenterUpload::PHASE_LINKING, $total);

        $byCnic = [];
        foreach (DB::table(self::LIST)->orderBy('id')->select(['id', 'cnic', 'district'])->cursor() as $row) {
            $key = self::key($row->cnic);
            if ($key !== null && ! isset($byCnic[$key])) {
                $district = trim((string) $row->district);
                $byCnic[$key] = [$row->id, $district === '' ? null : $district];
            }
        }

        $changes = [];
        $counts = ['counted' => 0, 'notListed' => 0, 'cnic' => 0];
        $done = 0;

        $calls = DB::table(self::CALLS)
            ->orderBy('id')
            ->select(['id', 'cnic', 'district', 'beneficiary_key', 'beneficiary_id', 'counted_district'])
            ->lazyById(5000);

        foreach ($calls as $call) {
            $key = self::key($call->cnic);
            [$listed, $listDistrict] = $key === null ? [null, null] : ($byCnic[$key] ?? [null, null]);
            $own = trim((string) $call->district);
            $district = $listDistrict ?? ($own === '' ? null : $own);

            $counts['counted']++;
            $counts[$listed === null ? 'notListed' : 'cnic']++;

            if (! self::same($call->beneficiary_id, $listed) || $call->beneficiary_key !== $key || $call->counted_district !== $district) {
                $changes[$call->id] = ['beneficiary_id' => $listed, 'beneficiary_key' => $key, 'counted_district' => $district];
            }

            if (count($changes) === self::UPDATE_CHUNK) {
                $this->save($changes);
                $changes = [];
            }

            $progress?->advance(++$done);
        }

        $this->save($changes);
        $progress?->advance($done, true);

        return $counts;
    }

    // Writes the changed rows in a few statements, not one per row.
    private function save(array $changes): void
    {
        if ($changes === []) {
            return;
        }

        foreach (array_chunk($changes, self::UPDATE_CHUNK, true) as $chunk) {
            $sets = [];
            $bindings = [];

            foreach (['beneficiary_id', 'beneficiary_key', 'counted_district'] as $column) {
                $cases = '';
                foreach ($chunk as $id => $values) {
                    $cases .= ' WHEN ? THEN ?';
                    $bindings[] = $id;
                    $bindings[] = $values[$column];
                }
                $sets[] = "{$column} = CASE id{$cases} END";
            }

            $ids = array_keys($chunk);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));

            DB::update('UPDATE '.self::CALLS.' SET '.implode(', ', $sets)." WHERE id IN ({$placeholders})", array_merge($bindings, $ids));
        }
    }

    // Ids may come back from the database as numbers or as text.
    private static function same(mixed $a, mixed $b): bool
    {
        return $a === null || $b === null ? $a === $b : (string) $a === (string) $b;
    }

    // A beneficiary is one CNIC: its digits, or null when the CNIC is blank.
    public static function key(?string $cnic): ?string
    {
        $digits = $cnic === null ? '' : (string) preg_replace('/\D/', '', $cnic);

        return $digits === '' ? null : substr($digits, 0, 20);
    }
}
