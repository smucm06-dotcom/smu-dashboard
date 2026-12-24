<?php

namespace App\Imports\Initiatives\HealthPopulation;

use App\Imports\LargeSpreadsheetReader;
use App\Models\InitiativeFile;
use App\Models\Initiatives\HealthPopulation\ClinicOnWheelsResponse;

// The department's response file for the Clinics on Wheels: one row per SMU visit, with SMU's observations, the
// medicines not available, and the department's response and action status. It is read and checked exactly like the
// Field Hospitals file, except that a reply is matched to its visit by the visit form's Timestamp and the district:
// two districts' teams can send a form in the same second. Every file is kept, and "Null" is a blank.
class ClinicOnWheelsResponseImport extends FieldHospitalResponseImport
{
    // Replies compared and saved at a time, so a file with many thousands of them needs no more memory.
    private const CHUNK = 500;

    public function __construct(LargeSpreadsheetReader $reader)
    {
        parent::__construct($reader);
    }

    public function fileName(): string
    {
        return 'Clinic on Wheels department response';
    }

    protected function model(): string
    {
        return ClinicOnWheelsResponse::class;
    }

    protected function columns(): array
    {
        return array_replace(parent::columns(), [
            'location_vehicle' => ['heading' => 'COW Location | Vehicle Number', 'kind' => 'text'],
        ]);
    }

    public function matchedBy(): string
    {
        return 'Visit Timestamp and District';
    }

    protected function rowKey(array $values): string
    {
        return self::key($values[self::KEY], $values['district']);
    }

    // The same for a visit and its reply, however the district's capitals are typed.
    public static function key(string $timestamp, string $district): string
    {
        return substr($timestamp, 0, 19).'|'.mb_strtolower(trim($district));
    }

    // Adds the new replies and updates the changed ones, by Visit Timestamp and district. Every reply in the file is then marked
    // as coming from this file, the department's latest. Replies no longer in the file are kept.
    public function append(array $checked, InitiativeFile $file): array
    {
        $columns = array_keys($this->columns());
        $now = now();
        $added = 0;
        $updated = 0;

        foreach (array_chunk($checked['rows'], self::CHUNK) as $rows) {
            $saved = [];

            foreach (ClinicOnWheelsResponse::query()->toBase()
                ->whereIn(self::KEY, array_map(fn ($row) => $row['values'][self::KEY], $rows))
                ->get(['id', 'created_at', ...$columns]) as $row) {
                $saved[self::key($row->{self::KEY}, $row->district)] = $row;
            }

            $inserts = [];
            $updates = [];

            foreach ($rows as $row) {
                $values = $row['values'];
                $match = $saved[$this->rowKey($values)] ?? null;

                if ($match === null) {
                    $added++;
                    $inserts[] = $values + ['initiative_file_id' => $file->id, 'created_at' => $now, 'updated_at' => $now];

                    continue;
                }

                foreach ($columns as $column) {
                    if ($column !== self::KEY && ($match->{$column} === null ? null : (string) $match->{$column}) !== $values[$column]) {
                        $updated++;

                        break;
                    }
                }

                $updates[] = ['id' => $match->id] + $values + [
                    'initiative_file_id' => $file->id,
                    'created_at' => $match->created_at,
                    'updated_at' => $now,
                ];
            }

            if ($inserts !== []) {
                ClinicOnWheelsResponse::query()->insert($inserts);
            }

            if ($updates !== []) {
                ClinicOnWheelsResponse::query()->upsert($updates, ['id'], [...$columns, 'initiative_file_id', 'updated_at']);
            }
        }

        return [
            'added' => $added,
            'updated' => $updated,
            'unchanged' => count($checked['rows']) - $added - $updated,
        ];
    }
}
