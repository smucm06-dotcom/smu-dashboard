<?php

namespace App\Imports\Initiatives\IndustriesCommerceInvestment;

use App\Imports\CallCenter\UploadProgress;
use App\Models\CallCenterUpload;
use Illuminate\Support\Facades\DB;

// CM Punjab Asaan Karobar Card: links every call on file to the department's list. It runs after every upload
// and after a calls file or the list is deleted, over all calls, so the answer never depends on the order
// things were uploaded in. Every call counts on the page, whether or not it was found in the list.
//
// 1. The card holder called: the list is searched by CNIC, else by phone number. The list writes phone numbers
//    without their first 0 (3001234567) and the call files with it (03001234567), so the last ten digits are
//    compared. A phone number that two or more CNICs in the list share is not used. When a CNIC is in the list
//    more than once, its first row is used.
// 2. The district it counts in: the card holder's district in the list (none when the list leaves it blank),
//    else the District in the calls file.
class AsaanKarobarCardLinker
{
    private const CALLS = 'ind_asaan_karobar_card';
    private const LIST = 'ind_asaan_karobar_card_beneficiaries';

    // Rows changed per update statement.
    private const UPDATE_CHUNK = 1000;

    public function link(?UploadProgress $progress = null): array
    {
        $total = DB::table(self::CALLS)->count();
        $progress?->phase(CallCenterUpload::PHASE_LINKING, $total);

        [$byCnic, $byPhone, $districts] = $this->beneficiaries();

        $changes = [];
        $counts = ['counted' => 0, 'notListed' => 0, 'cnic' => 0, 'phone' => 0];
        $done = 0;

        $calls = DB::table(self::CALLS)
            ->orderBy('id')
            ->select(['id', 'cnic', 'phone', 'district', 'beneficiary_id', 'matched_by', 'home_district'])
            ->lazyById(5000);

        foreach ($calls as $call) {
            $cnic = self::digits($call->cnic);
            $phone = self::phone($call->phone);

            [$beneficiary, $how] = match (true) {
                $cnic !== '' && isset($byCnic[$cnic]) => [$byCnic[$cnic], 'cnic'],
                $phone !== '' && isset($byPhone[$phone]) => [$byPhone[$phone], 'phone'],
                default => [null, null],
            };

            $district = $beneficiary !== null ? $districts[$beneficiary] : $call->district;

            $counts['counted']++;
            $counts[$how ?? 'notListed']++;

            if (! self::same($call->beneficiary_id, $beneficiary) || $call->matched_by !== $how || $call->home_district !== $district) {
                $changes[$call->id] = ['beneficiary_id' => $beneficiary, 'matched_by' => $how, 'home_district' => $district];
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

    // Each CNIC's first row, each phone number's row where only one CNIC has it, and each row's district.
    private function beneficiaries(): array
    {
        $byCnic = [];
        $phones = [];
        $districts = [];

        foreach (DB::table(self::LIST)->orderBy('id')->select(['id', 'cnic', 'phone', 'district'])->cursor() as $row) {
            $cnic = self::digits($row->cnic);
            $phone = self::phone($row->phone);
            $district = $row->district === null ? null : trim($row->district);

            $districts[$row->id] = $district === '' ? null : $district;

            if ($cnic !== '') {
                $byCnic[$cnic] ??= $row->id;
            }

            if ($phone !== '') {
                $phones[$phone][$cnic !== '' ? $cnic : 'row'.$row->id] ??= $row->id;
            }
        }

        // A phone number points to the first row of its CNIC, as a CNIC does.
        $byPhone = [];
        foreach ($phones as $phone => $rows) {
            if (count($rows) === 1) {
                $byPhone[$phone] = $byCnic[array_key_first($rows)] ?? reset($rows);
            }
        }

        return [$byCnic, $byPhone, $districts];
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

            foreach (['beneficiary_id', 'matched_by', 'home_district'] as $column) {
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

    public static function digits(?string $value): string
    {
        return $value === null ? '' : (string) preg_replace('/\D/', '', $value);
    }

    // The last ten digits: 03001234567 and 3001234567 are the same number.
    public static function phone(?string $value): string
    {
        $digits = self::digits($value);

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }
}
