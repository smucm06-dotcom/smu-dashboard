<?php

namespace App\Imports\Initiatives\SchoolEducation;

use App\Imports\Responses\AppendingReportResponseImport;
use App\Models\InitiativeFile;
use App\Models\Initiatives\SchoolEducation\SpokenEnglishResponse;
use RuntimeException;

// The department's Spoken English response file: one row per finding of our reports, each with its own record_id
// (SE-001), the school, the finding, the date of our report and the department's response. "Null" is written for a
// blank. A row is matched by its record_id, so each upload adds the new findings and updates the changed ones; the
// others are left as they are, and every file is kept.
//
// The findings of one report on a school (its school code and SMU report date) need not be next to each other in
// the file, so rows are read one by one rather than in blocks. It is a report import only so the page's Submit
// response window can answer a whole report at once (SpokenEnglishResponseForm), as on the ECCE page.
class SpokenEnglishResponseImport extends AppendingReportResponseImport
{
    public function fileName(): string
    {
        return 'Spoken English department response';
    }

    protected function model(): string
    {
        return SpokenEnglishResponse::class;
    }

    // The department's headings, in their order in the file.
    protected function columns(): array
    {
        return [
            'record_id' => ['heading' => 'record_id', 'kind' => 'record'],
            'source_sr' => ['heading' => 'sr_no', 'kind' => 'sr'],
            'school_name' => ['heading' => 'school_name', 'kind' => 'name'],
            'school_code' => ['heading' => 'school_code', 'kind' => 'emis'],
            'pef_school_code' => ['heading' => 'pef_school_code', 'kind' => 'code'],
            'district' => ['heading' => 'district', 'kind' => 'district'],
            'tehsil' => ['heading' => 'tehsil', 'kind' => 'place'],
            'finding_category' => ['heading' => 'finding_category', 'kind' => 'label'],
            'smu_finding' => ['heading' => 'smu_finding', 'kind' => 'text'],
            'smu_visit_date' => ['heading' => 'smu_visit_date', 'kind' => 'date'],
            'department_response' => ['heading' => 'department_response', 'kind' => 'response'],
            'department_response_date' => ['heading' => 'department_response_date', 'kind' => 'date', 'after' => 'smu_visit_date'],
            'data_note' => ['heading' => 'data_note', 'kind' => 'text'],
        ];
    }

    protected function dateColumn(): string
    {
        return 'smu_visit_date';
    }

    // The school's details, written on every row.
    protected function reportColumns(): array
    {
        return ['source_sr', 'school_name', 'school_code', 'pef_school_code', 'district', 'tehsil'];
    }

    protected function nameColumn(): string
    {
        return 'school_name';
    }

    protected function itemColumns(): array
    {
        return ['smu_finding', 'department_response'];
    }

    protected function replyDateColumn(): string
    {
        return 'department_response_date';
    }

    public function repeatsReportColumns(): bool
    {
        return true;
    }

    public function matchedBy(): string
    {
        return 'record_id';
    }

    // One row is one finding, counted as one.
    public function countNote(): ?string
    {
        return null;
    }

    // Each row is read as it is: two findings on the same school next to each other are still two rows.
    protected function prepareRows(array $rows, array $headingColumns, string $path, string $extension, ?string $sheet): array
    {
        return $rows;
    }

    protected function district(string $text): string
    {
        return SpokenEnglishNames::district($text) ?? $text;
    }

    // "Null", as the department writes a blank, is a blank.
    protected function isBlank(mixed $value): bool
    {
        return parent::isBlank($value) || (is_string($value) && strcasecmp(trim($value), 'null') === 0);
    }

    // A line with only its record_id or Sr filled in, numbered ahead, is not a finding yet.
    protected function isBlankRow(array $raw): bool
    {
        foreach ($raw as $column => $value) {
            if (! in_array($column, ['record_id', 'source_sr'], true) && ! $this->isBlank($value)) {
                return false;
            }
        }

        return true;
    }

    protected function value(mixed $value, array $definition, array $values = []): mixed
    {
        $blank = $this->isBlank($value);

        return match ($definition['kind']) {
            'record' => $blank ? throw new RuntimeException('The record_id is empty. Each finding needs its own, such as SE-001.') : $this->text($value, 30),
            // The school on the department's list, blank where the sheet couldn't name it.
            'emis' => $blank ? null : $this->schoolCode($value),
            'code' => $blank ? null : $this->text($value, 100),
            'district' => $blank ? null : $this->text($this->district($this->text($value)), 100),
            'place' => $blank ? null : $this->text($value, 100),
            'label' => $blank ? null : $this->text($value, 255),
            default => parent::value($value, $definition, $values),
        };
    }

    private function schoolCode(mixed $value): string
    {
        $code = is_float($value) && floor($value) === $value ? (string) (int) $value : trim($this->displayValue($value));

        if (preg_match('/^[0-9A-Za-z-]{1,30}$/D', $code) !== 1) {
            throw new RuntimeException('The school_code must be the school code on the department\'s list, such as 77 (letters, digits and dashes only).');
        }

        return $code;
    }

    // A record_id as it is matched: without case or spaces around it.
    public function recordKey(?string $recordId): string
    {
        return mb_strtoupper(trim((string) $recordId));
    }

    // One row is one finding; its record_id is used once in the file.
    protected function checkRows(array $dataRows, array $columnOfIndex, array $headingValues): array
    {
        // A problem names the heading the user sees above the cell.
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
                    $this->noteSwap($number, $headingOf[$column]);
                } catch (RuntimeException $e) {
                    $rowProblems[] = $this->problem($number, $headingOf[$column], $raw[$column] ?? null, $e->getMessage());
                }
            }

            if ($rowProblems === []) {
                $key = $this->recordKey($values['record_id']);

                if (isset($rowOfKey[$key])) {
                    $rowProblems[] = $this->problem($number, $headingOf['record_id'], $raw['record_id'],
                        'This record_id is already on row '.$rowOfKey[$key].'. Each finding needs its own record_id.');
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
            return ['failure' => 'This file has its headings but no findings under them.'];
        }

        return ['rows' => $rows];
    }

    // Inside a transaction, after the file itself is kept: adds the new findings and updates the changed ones, by
    // record_id. Every finding in the file is then marked as coming from this file, the department's latest.
    public function append(array $checked, InitiativeFile $file): array
    {
        $model = $this->model();
        $columns = array_keys($this->columns());
        $content = array_values(array_diff($columns, $this->layoutColumns()));
        $now = now();
        $saved = [];

        foreach ($model::query()->toBase()->orderBy('id')->get(['id', 'created_at', ...$columns]) as $row) {
            $values = [];
            foreach ($columns as $column) {
                $value = $row->{$column};
                $values[$column] = match (true) {
                    $value === null => null,
                    $this->columns()[$column]['kind'] === 'sr' => (int) $value,
                    $this->columns()[$column]['kind'] === 'date' => substr((string) $value, 0, 10),
                    default => (string) $value,
                };
            }

            $saved[$this->recordKey($values['record_id'])] ??= ['id' => $row->id, 'created_at' => $row->created_at, 'values' => $values];
        }

        $inserts = [];
        $updates = [];
        $added = 0;
        $updated = 0;

        foreach ($checked['rows'] as $row) {
            $values = $row['values'];
            $match = $saved[$this->recordKey($values['record_id'])] ?? null;

            if ($match === null) {
                $added++;
                $inserts[] = $values + ['initiative_file_id' => $file->id, 'created_at' => $now, 'updated_at' => $now];

                continue;
            }

            if (array_intersect_key($match['values'], array_flip($content)) !== array_intersect_key($values, array_flip($content))) {
                $updated++;
            }

            $updates[] = ['id' => $match['id']] + $values + [
                'initiative_file_id' => $file->id,
                'created_at' => $match['created_at'],
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($inserts, 500) as $chunk) {
            $model::query()->insert($chunk);
        }

        foreach (array_chunk($updates, 500) as $chunk) {
            $model::query()->upsert($chunk, ['id'], [...$columns, 'initiative_file_id', 'updated_at']);
        }

        return [
            'added' => $added,
            'updated' => $updated,
            'unchanged' => count($checked['rows']) - $added - $updated,
        ];
    }
}
