<?php

namespace App\Imports\Initiatives\BoardOfRevenue;

use App\Imports\CallCenter\UploadProgress;
use App\Models\CallCenterUpload;
use Illuminate\Support\Facades\DB;

// Board of Revenue Arazi Record Centers: links every call on file to the department's list. It runs after every
// upload and after a calls file or the list is deleted, over all calls, so the answer never depends on the order
// things were uploaded in. Every call counts on the page, whether or not it was found in the list.
//
// A call is linked to the first row in the list with the same CNIC (its digits). A call with no CNIC is not
// linked. The list row's mauza fills in a call whose mauza is blank; nothing else is taken from the list.
class AraziRecordCenterLinker
{
    private const CALLS = 'bor_arazi_record_centers';
    private const LIST = 'bor_arazi_record_centers_citizens';

    // Rows changed per update statement.
    private const UPDATE_CHUNK = 1000;

    public function link(?UploadProgress $progress = null): array
    {
        $total = DB::table(self::CALLS)->count();
        $progress?->phase(CallCenterUpload::PHASE_LINKING, $total);

        $byCnic = [];
        foreach (DB::table(self::LIST)->orderBy('id')->select(['id', 'cnic'])->cursor() as $row) {
            $key = self::key($row->cnic);
            if ($key !== null) {
                $byCnic[$key] ??= $row->id;
            }
        }

        $changes = [];
        $counts = ['counted' => 0, 'notListed' => 0, 'cnic' => 0];
        $done = 0;

        $calls = DB::table(self::CALLS)
            ->orderBy('id')
            ->select(['id', 'cnic', 'citizen_key', 'citizen_id'])
            ->lazyById(5000);

        foreach ($calls as $call) {
            $key = self::key($call->cnic);
            $citizen = $key === null ? null : ($byCnic[$key] ?? null);

            $counts['counted']++;
            $counts[$citizen === null ? 'notListed' : 'cnic']++;

            if (! self::same($call->citizen_id, $citizen) || $call->citizen_key !== $key) {
                $changes[$call->id] = ['citizen_id' => $citizen, 'citizen_key' => $key];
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

            foreach (['citizen_id', 'citizen_key'] as $column) {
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

    // A citizen is one CNIC: its digits, or null when the CNIC is blank.
    public static function key(?string $cnic): ?string
    {
        $digits = $cnic === null ? '' : (string) preg_replace('/\D/', '', $cnic);

        return $digits === '' ? null : substr($digits, 0, 20);
    }
}
