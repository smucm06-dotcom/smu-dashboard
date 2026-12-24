<?php

namespace App\Imports\Initiatives\HealthPopulation;

use App\Imports\Responses\AppendingResponseImport;
use App\Imports\SpreadsheetReader;
use App\Models\InitiativeFile;
use App\Models\Initiatives\HealthPopulation\FieldHospitalResponse;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use RuntimeException;

// The department's response file for the field hospitals: one row per SMU visit, with SMU's observations, the
// medicines not available, and the department's response and action status. A reply is matched to its visit by the
// visit form's Timestamp (Visit Timestamp), to the second, so it tells every visit apart on its own. Every file is
// kept: an upload adds the new replies and updates the changed ones (AppendingResponseImport); "Null" is a blank.
class FieldHospitalResponseImport extends AppendingResponseImport
{
    public const KEY = 'visit_timestamp';

    // The department writes its responses as points on separate lines, which the page shows as written.
    public function __construct(SpreadsheetReader $reader)
    {
        parent::__construct($reader->keepingLineBreaks());
    }

    public function fileName(): string
    {
        return 'Field Hospitals department response';
    }

    protected function model(): string
    {
        return FieldHospitalResponse::class;
    }

    protected function columns(): array
    {
        return [
            'visit_timestamp' => ['heading' => 'Visit Timestamp', 'kind' => 'timestamp'],
            'district' => ['heading' => 'District', 'kind' => 'district'],
            'location_vehicle' => ['heading' => 'Location | Vehicle Number', 'kind' => 'text'],
            'observations' => ['heading' => 'On-Ground Observations', 'kind' => 'text'],
            'unavailable_medicines' => ['heading' => 'Unavailable Medicines', 'kind' => 'text'],
            'department_response' => ['heading' => 'Department Response', 'kind' => 'response'],
            'action_status' => ['heading' => 'Action Status', 'kind' => 'text'],
        ];
    }

    protected function dateColumn(): string
    {
        return self::KEY;
    }

    // The file has no Sr. column.
    protected function layoutColumns(): array
    {
        return [];
    }

    public function matchedBy(): string
    {
        return 'Visit Timestamp';
    }

    // "Null" is how the department's file writes an empty cell.
    protected function isBlank(mixed $value): bool
    {
        return parent::isBlank($value) || (is_string($value) && strcasecmp(trim($value), 'null') === 0);
    }

    protected function value(mixed $value, array $definition, array $values = []): mixed
    {
        if ($definition['kind'] === 'timestamp') {
            return $this->isBlank($value)
                ? throw new RuntimeException('The Visit Timestamp is empty. Copy it from the visit file.')
                : self::timestamp($value);
        }

        return parent::value($value, $definition, $values);
    }

    // A visit form's Timestamp as saved: to the second, as the visit file's upload saves it (FieldHospitalVisitImport).
    // An Excel date and time, or text written year first (2025-07-02 10:15:30, as the page's downloads write it).
    public static function timestamp(mixed $value): string
    {
        $date = null;

        if ($value instanceof DateTimeInterface) {
            $date = Carbon::instance($value);
        } elseif ((is_int($value) || is_float($value)) && $value >= 1 && $value < 100000) {
            $date = Carbon::create(1899, 12, 30)->addSeconds((int) round($value * 86400));
        } elseif (is_string($value) && preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})[ T](\d{1,2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?$/', trim($value), $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) && (int) $parts[4] < 24) {
            $date = Carbon::create((int) $parts[1], (int) $parts[2], (int) $parts[3], (int) $parts[4], (int) $parts[5], (int) ($parts[6] ?? 0));
        }

        if ($date === null || $date->year < 2000 || $date->greaterThan(now()->addDay())) {
            throw new RuntimeException('This is not the visit\'s Timestamp. Copy it from the visit file, as a date and time such as 2025-07-02 10:15:30.');
        }

        return $date->format('Y-m-d H:i:s');
    }

    // What tells a reply apart from the others.
    protected function rowKey(array $values): string
    {
        return $values[self::KEY];
    }

    // One row is one reply, told apart by its Visit Timestamp.
    protected function checkRows(array $dataRows, array $columnOfIndex, array $headingValues): array
    {
        $headingOf = [];
        foreach ($columnOfIndex as $index => $column) {
            $headingOf[$column] = trim($this->displayValue($headingValues[$index] ?? null));
        }

        $rows = [];
        $rowOfKey = [];
        $problems = [];
        $badRows = 0;

        foreach ($dataRows as $number => $cells) {
            $raw = [];
            foreach ($columnOfIndex as $index => $column) {
                $raw[$column] = $cells[$index] ?? null;
            }

            if ($this->isBlankRow($raw)) {
                continue;
            }

            $values = [];
            $rowProblems = [];

            foreach ($this->columns() as $column => $definition) {
                try {
                    $values[$column] = $this->value($raw[$column] ?? null, $definition, $values);
                } catch (RuntimeException $e) {
                    $rowProblems[] = $this->problem($number, $headingOf[$column], $raw[$column] ?? null, $e->getMessage());
                }
            }

            if ($rowProblems === []) {
                $key = $this->rowKey($values);

                if (isset($rowOfKey[$key])) {
                    $rowProblems[] = $this->problem($number, $headingOf[self::KEY], $raw[self::KEY],
                        'The same visit ('.$this->matchedBy().') is already on row '.$rowOfKey[$key].'. Keep only one of these rows.');
                } else {
                    $rowOfKey[$key] = $number;
                    $rows[] = ['row' => $number, 'values' => $values, 'extra' => []];
                }
            }

            if ($rowProblems !== []) {
                $badRows++;
                array_push($problems, ...$rowProblems);
            }
        }

        if ($badRows > 0) {
            return $this->failed(
                ($badRows === 1 ? '1 row in this file has a problem.' : number_format($badRows).' rows in this file have problems.')
                    .' Correct the file and upload it again.',
                $problems,
                $badRows
            );
        }

        if ($rows === []) {
            return ['failure' => 'This file has its headings but no replies under them.'];
        }

        return ['rows' => $rows];
    }

    // Adds the new replies and updates the changed ones, by Visit Timestamp. Every reply in the file is then marked
    // as coming from this file, the department's latest. Replies no longer in the file are kept.
    public function append(array $checked, InitiativeFile $file): array
    {
        $columns = array_keys($this->columns());
        $now = now();

        $saved = [];
        foreach (FieldHospitalResponse::query()->toBase()->orderBy('id')->get(['id', 'created_at', ...$columns]) as $row) {
            $values = [];
            foreach ($columns as $column) {
                $values[$column] = $row->{$column} === null ? null : (string) $row->{$column};
            }

            $saved[substr((string) $row->{self::KEY}, 0, 19)] ??= ['id' => $row->id, 'created_at' => $row->created_at, 'values' => $values];
        }

        $inserts = [];
        $updates = [];
        $added = 0;
        $updated = 0;

        foreach ($checked['rows'] as $row) {
            $values = $row['values'];
            $match = $saved[$values[self::KEY]] ?? null;

            if ($match === null) {
                $added++;
                $inserts[] = $values + ['initiative_file_id' => $file->id, 'created_at' => $now, 'updated_at' => $now];

                continue;
            }

            if (array_diff_key($match['values'], [self::KEY => true]) !== array_diff_key($values, [self::KEY => true])) {
                $updated++;
            }

            $updates[] = ['id' => $match['id']] + $values + [
                'initiative_file_id' => $file->id,
                'created_at' => $match['created_at'],
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($inserts, 500) as $chunk) {
            FieldHospitalResponse::query()->insert($chunk);
        }

        foreach (array_chunk($updates, 500) as $chunk) {
            FieldHospitalResponse::query()->upsert($chunk, ['id'], [...$columns, 'initiative_file_id', 'updated_at']);
        }

        return [
            'added' => $added,
            'updated' => $updated,
            'unchanged' => count($checked['rows']) - $added - $updated,
        ];
    }
}
