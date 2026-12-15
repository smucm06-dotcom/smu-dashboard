<?php

namespace App\Imports\Responses;

use App\Models\InitiativeFile;
use RuntimeException;

// A department response file whose one report spans several rows: the report's own details (such as Sr,
// district and name) are written once, on its first row or in cells merged down its rows, and each row
// under it is one item, such as an issue and its reply (Special Education). The department keeps adding
// to the same file, so each upload adds the new reports and replaces the ones whose rows changed; the
// others are left as they are. A report is matched by its name, district and report date (dateColumn()).
// Each initiative says which of its columns belong to the report and which to each item.
abstract class AppendingReportResponseImport extends AppendingResponseImport
{
    // The columns written once per report. A new report starts on any row with one of them filled in.
    abstract protected function reportColumns(): array;

    // The report column naming what was reported on (an institute). With the district and report date
    // it tells reports apart; a report with no name is matched by its Sr instead.
    abstract protected function nameColumn(): string;

    // The columns of one item, such as an issue and its reply. A row with none of them filled in only
    // gives its reply date to the items above it.
    abstract protected function itemColumns(): array;

    // The column of each item's reply date.
    abstract protected function replyDateColumn(): string;

    // Values saved with every row of a report that are worked out rather than read, such as an EMIS code
    // found from the name: [column => value].
    protected function reportExtra(array $reportValues): array
    {
        return [];
    }

    // The saved columns that tell one report's rows from the next report's, as rows are read back in order.
    // A file that writes its report details on every row (ECCE) adds the report date, so two reports on the
    // same school one after the other stay apart.
    protected function groupColumns(): array
    {
        return $this->reportColumns();
    }

    // Whether the district is part of what tells reports apart. A file that names each school by its EMIS code
    // (ECCE) matches a report on the code and report date alone, so a district written differently later on is
    // still the same report.
    protected function keyHasDistrict(): bool
    {
        return true;
    }

    public function reportGroupColumnNames(): array
    {
        return $this->groupColumns();
    }

    // Whether the department writes the report's own details (Sr, district, name) again on every row of the
    // report rather than once (Special Education, in cells merged down the rows). A report submitted on the page
    // is written the same way (ReportResponseFileWriter). Such a file's import also reads a row with the same
    // details as the row above as the same report (see prepareRows()).
    public function repeatsReportColumns(): bool
    {
        return false;
    }

    // Item columns the department also writes once per report, in cells merged down its rows, such as both dates
    // (NSSE). A report submitted on the page writes them the same way (ReportResponseFileWriter).
    public function mergedColumnNames(): array
    {
        return [];
    }

    // In a file that writes the report's details on every row, a row whose details and report date are the same as
    // the row above's goes on with that report: its details are read as if written once, on the report's first row.
    protected function prepareRows(array $rows, array $headingColumns, string $path, string $extension, ?string $sheet): array
    {
        if (! $this->repeatsReportColumns()) {
            return $rows;
        }

        $indexOf = array_flip($headingColumns);
        $compared = [...$this->reportColumns(), $this->dateColumn()];
        $above = null;

        foreach ($rows as $number => $cells) {
            if (array_filter($cells, fn ($value) => ! $this->isBlank($value)) === []) {
                continue;
            }

            $details = implode("\x1F", array_map(
                fn ($column) => isset($indexOf[$column]) ? mb_strtolower(trim($this->displayValue($cells[$indexOf[$column]] ?? null))) : '',
                $compared
            ));

            if ($details === $above) {
                foreach ($this->reportColumns() as $column) {
                    if (isset($indexOf[$column])) {
                        $rows[$number][$indexOf[$column]] = null;
                    }
                }
            }

            $above = $details;
        }

        return $rows;
    }

    // For a report submitted on the page (ReportResponseForm): the report's columns, its items' columns, the
    // column naming it, the items' reply date column, a district as saved, and the key a report is matched by.
    public function reportColumnNames(): array
    {
        return $this->reportColumns();
    }

    public function itemColumnNames(): array
    {
        return $this->itemColumns();
    }

    public function nameColumnName(): string
    {
        return $this->nameColumn();
    }

    public function replyDateColumnName(): string
    {
        return $this->replyDateColumn();
    }

    public function savedDistrict(string $text): string
    {
        return $this->district($text);
    }

    // $values: the report's columns as saved (district tidied).
    public function keyOfReport(array $values, ?string $date): string
    {
        return $this->reportKey($values, $date);
    }

    public function matchedBy(): string
    {
        $columns = $this->columns();

        return $columns[$this->nameColumn()]['heading'].', '.$columns['district']['heading'].' and '.$columns[$this->dateColumn()]['heading'];
    }

    public function countNote(): ?string
    {
        return 'Counted by report: a report\'s rows (its issues and replies) count as one.';
    }

    protected function checkRows(array $dataRows, array $columnOfIndex, array $headingValues): array
    {
        $columns = $this->columns();
        $dateColumn = $this->dateColumn();
        $replyDateColumn = $this->replyDateColumn();

        $headingOf = [];
        foreach ($columnOfIndex as $index => $column) {
            $headingOf[$column] = trim($this->displayValue($headingValues[$index] ?? null));
        }

        $reports = [];
        $current = null;
        $problems = [];
        $badRows = [];

        // Reports with a row that already has a problem: a missing date or name there follows from it.
        $badReports = [];

        $read = function (int $number, string $column, mixed $value, array $values = []) use ($columns, $headingOf, &$problems, &$badRows, &$badReports, &$current) {
            try {
                $result = $this->value($value, $columns[$column], $values);
                $this->noteSwap($number, $headingOf[$column]);

                return [$result, true];
            } catch (RuntimeException $e) {
                $problems[] = $this->problem($number, $headingOf[$column], $value, $e->getMessage());
                $badRows[$number] = true;

                if ($current !== null) {
                    $badReports[$current] = true;
                }

                return [null, false];
            }
        };

        foreach ($dataRows as $number => $cells) {
            $raw = [];
            foreach ($columnOfIndex as $index => $column) {
                $raw[$column] = $cells[$index] ?? null;
            }

            if (array_filter($raw, fn ($value) => ! $this->isBlank($value)) === []) {
                continue;
            }

            if (array_filter($this->reportColumns(), fn ($column) => ! $this->isBlank($raw[$column] ?? null)) !== []) {
                // A problem in the new report's own details is the new report's, not the one above.
                $current = null;
                $values = [];
                foreach ($this->reportColumns() as $column) {
                    [$values[$column]] = $read($number, $column, $raw[$column] ?? null);
                }

                $reports[] = ['row' => $number, 'values' => $values, 'date' => null, 'items' => []];
                $current = array_key_last($reports);
            } elseif ($current === null) {
                $first = array_key_first(array_filter($raw, fn ($value) => ! $this->isBlank($value)));
                $problems[] = $this->problem($number, $headingOf[$first], $raw[$first], 'This row is above the first report: there is no '
                    .implode(', ', array_map(fn ($column) => $columns[$column]['heading'], $this->reportColumns())).' on it or above it.');
                $badRows[$number] = true;

                continue;
            }

            $report = &$reports[$current];

            // A report date written lower down than the report's first row belongs to the items above it too.
            if (! $this->isBlank($raw[$dateColumn] ?? null)) {
                [$date, $ok] = $read($number, $dateColumn, $raw[$dateColumn]);

                if ($ok) {
                    $report['date'] = $date;
                    foreach ($report['items'] as &$item) {
                        $item[$dateColumn] ??= $date;
                    }
                    unset($item);
                }
            }

            [$repliedAt] = $read($number, $replyDateColumn, $raw[$replyDateColumn] ?? null, [$dateColumn => $report['date']]);

            $item = [];
            foreach ($this->itemColumns() as $column) {
                [$item[$column]] = $read($number, $column, $raw[$column] ?? null);
            }

            // A row with only a reply date gives it to the items above that have none.
            if (array_filter($this->itemColumns(), fn ($column) => ! $this->isBlank($raw[$column] ?? null)) === []) {
                foreach ($report['items'] as &$above) {
                    $above[$replyDateColumn] ??= $repliedAt;
                }
                unset($above, $report);

                continue;
            }

            $report['items'][] = $item + [$dateColumn => $report['date'], $replyDateColumn => $repliedAt];
            unset($report);
        }

        foreach ($reports as $index => $report) {
            if (isset($badRows[$report['row']])) {
                $badReports[$index] = true;
            }
        }

        $rowOfKey = [];

        foreach ($reports as $index => $report) {
            if (isset($badReports[$index])) {
                continue;
            }

            $problem = match (true) {
                $report['items'] === [] => [$this->itemColumns()[0], 'This report has no issues or replies under it.'],
                $report['items'][0][$dateColumn] === null => [$dateColumn, 'This report has no '.$columns[$dateColumn]['heading'].'.'],
                default => null,
            };

            if ($problem === null && ! isset($badRows[$report['row']])) {
                $key = $this->reportKey($report['values'], $report['items'][0][$dateColumn]);

                if (isset($rowOfKey[$key])) {
                    $problem = [$this->nameColumn(), 'The same '.strtolower($columns[$this->nameColumn()]['heading'])
                        .($this->keyHasDistrict() ? ', district and ' : ' and ')
                        .$columns[$dateColumn]['heading'].' are already on row '.$rowOfKey[$key].'. Keep only one of these reports.'];
                } else {
                    $rowOfKey[$key] = $report['row'];
                    $reports[$index]['key'] = $key;
                }
            }

            if ($problem !== null) {
                $problems[] = $this->problem($report['row'], $columns[$problem[0]]['heading'], $report['values'][$problem[0]] ?? '', $problem[1]);
                $badRows[$report['row']] = true;
            }
        }

        if ($badRows !== []) {
            usort($problems, fn ($a, $b) => $a['row'] <=> $b['row']);

            return $this->failed(
                (count($badRows) === 1 ? '1 row in this file has a problem.' : number_format(count($badRows)).' rows in this file have problems.')
                    .' Correct the file and upload it again.',
                $problems,
                count($badRows)
            );
        }

        if ($reports === []) {
            return ['failure' => 'This file has its headings but no reports under them.'];
        }

        $rows = [];
        foreach ($reports as $index => $report) {
            $reports[$index]['extra'] = $this->reportExtra($report['values']);
            foreach ($report['items'] as $item) {
                $rows[] = $item;
            }
        }

        return ['rows' => $rows, 'reports' => $reports];
    }

    // Inside a transaction, after the file itself is kept: adds the new reports, replaces the rows of the
    // changed ones, and marks the unchanged ones as coming from this file, the department's latest.
    public function append(array $checked, InitiativeFile $file): array
    {
        $model = $this->model();
        $now = now();
        [$saved, $savedBySr] = $this->savedReports();
        $claimed = [];
        $inserts = [];
        $remove = [];
        $keep = [];
        $added = 0;
        $updated = 0;

        foreach ($checked['reports'] as $report) {
            $match = $saved[$report['key']] ?? null;

            // A report saved before its name was written in is the same report once the name is there.
            if ($match === null) {
                $match = $savedBySr[$this->reportKey(array_merge($report['values'], [$this->nameColumn() => null]), $report['items'][0][$this->dateColumn()])] ?? null;
            }

            if ($match !== null && isset($claimed[$match['key']])) {
                $match = null;
            }

            $rows = array_map(fn ($item) => $report['values'] + $report['extra'] + $item, $report['items']);

            if ($match !== null) {
                $claimed[$match['key']] = true;

                if ($match['content'] === $this->content($rows)) {
                    $keep[] = [$match['ids'], $report['values']['source_sr'] ?? null];

                    continue;
                }

                $updated++;
                array_push($remove, ...$match['ids']);
            } else {
                $added++;
            }

            foreach ($rows as $row) {
                $inserts[] = $row + ['initiative_file_id' => $file->id, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        foreach (array_chunk($remove, 1000) as $ids) {
            $model::query()->whereIn('id', $ids)->delete();
        }

        foreach ($keep as [$ids, $sr]) {
            $model::query()->whereIn('id', $ids)->update(['initiative_file_id' => $file->id, 'source_sr' => $sr, 'updated_at' => $now]);
        }

        // Each report's rows go in together and in order, so they stay one report on the page.
        foreach (array_chunk($inserts, 500) as $chunk) {
            $model::query()->insert($chunk);
        }

        return [
            'added' => $added,
            'updated' => $updated,
            'unchanged' => count($checked['reports']) - $added - $updated,
        ];
    }

    // The saved reports: a report's rows are the ones in a row, by id, sharing its file, Sr, district and
    // name, as the page reads them. [key => report], and the reports saved with no name, by their Sr key.
    private function savedReports(): array
    {
        $columns = [...array_keys($this->columns()), ...array_keys($this->reportExtra([]))];
        $groupColumns = ['initiative_file_id', ...$this->groupColumns()];
        $groups = [];
        $groupKey = null;

        foreach ($this->model()::query()->toBase()->orderBy('id')->get(['id', 'initiative_file_id', ...array_unique($columns)]) as $row) {
            $key = implode('|', array_map(fn ($column) => $row->{$column} ?? '', $groupColumns));

            if ($key !== $groupKey || $groups === []) {
                $groups[] = [];
                $groupKey = $key;
            }

            $values = [];
            foreach (array_unique($columns) as $column) {
                $value = $row->{$column};
                $values[$column] = match (true) {
                    $value === null => null,
                    ($this->columns()[$column]['kind'] ?? null) === 'sr' => (int) $value,
                    ($this->columns()[$column]['kind'] ?? null) === 'date' => substr((string) $value, 0, 10),
                    default => (string) $value,
                };
            }

            $groups[array_key_last($groups)][] = ['id' => $row->id] + $values;
        }

        $saved = [];
        $bySr = [];

        foreach ($groups as $rows) {
            $reportValues = array_intersect_key($rows[0], array_flip($this->reportColumns()));
            $key = $this->reportKey($reportValues, $rows[0][$this->dateColumn()]);
            $report = ['key' => $key, 'ids' => array_column($rows, 'id'), 'content' => $this->content($rows)];
            $saved[$key] ??= $report;

            if ($reportValues[$this->nameColumn()] === null) {
                $bySr[$key] ??= $report;
            }
        }

        return [$saved, $bySr];
    }

    // What a report says, row by row, leaving out where it sits in the file (its Sr).
    private function content(array $rows): string
    {
        $columns = array_values(array_diff([...array_keys($this->columns()), ...array_keys($this->reportExtra([]))], $this->layoutColumns()));
        sort($columns);

        return json_encode(array_map(fn ($row) => array_map(fn ($column) => $row[$column] ?? null, $columns), $rows));
    }

    private function reportKey(array $values, ?string $date): string
    {
        $name = $values[$this->nameColumn()] ?? null;

        return ($this->keyHasDistrict() ? $this->normalize((string) ($values['district'] ?? '')) : '').'|'.$date.'|'
            .($name === null ? 'sr:'.($values['source_sr'] ?? '') : $this->normalize($name));
    }
}
