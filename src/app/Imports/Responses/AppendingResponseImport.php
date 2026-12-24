<?php

namespace App\Imports\Responses;

use App\Imports\SpreadsheetReader;
use App\Models\InitiativeFile;
use App\Support\Responses\Forms\ResponseForm;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

// A department response file that the department keeps adding to. Each upload is checked in full first:
// its headings must be exactly the department's, and every row must be usable. Only then are its new
// replies added and its changed ones updated; replies already saved and no longer in the file are kept.
// A reply is matched by its EMIS code and the date of the SMU report it answers (dateColumn()).
// Each initiative says which headings its file has and where they are saved.
abstract class AppendingResponseImport
{
    private const MAX_ROWS = 100000;

    // Problems listed on the page. The count of all of them is shown too.
    private const MAX_LISTED_PROBLEMS = 500;

    // The heading row is looked for in the first rows, below any title.
    private const HEADING_SEARCH_ROWS = 10;

    // Written in a cell that has no value: nothing, or dashes of any length.
    private const BLANK_PATTERN = '/^[\s\p{Pd}]*$/u';

    // Dates after today whose day and month were read the wrong way round, put right: [row, column, from, to].
    // Listed in the upload's result box.
    protected array $swappedDates = [];

    // See layout().
    private ?array $layout = null;

    // The swap made by the last date() call, for the row that asked for it.
    private ?array $lastSwap = null;

    public function __construct(protected SpreadsheetReader $reader)
    {
    }

    // The model of the table the replies are saved in.
    abstract protected function model(): string;

    // The file's headings, exactly as the department writes them, in their order in the file:
    // [table column => ['heading' => ..., 'kind' => sr|emis|district|name|date|text|response]].
    abstract protected function columns(): array;

    // The column holding the date of the SMU report the reply answers. With the EMIS code it tells replies apart.
    abstract protected function dateColumn(): string;

    // The page's name for this file, used in messages ("PSRP Phase 1 department response").
    abstract public function fileName(): string;

    // What a blank reply is saved as: an empty text on tables whose response column can't be empty.
    protected function blankResponse(): ?string
    {
        return null;
    }

    // Columns that only say where the reply sits in the file, such as Sr. They are kept up to date
    // with the latest file, but a change in them alone doesn't count as an updated reply.
    protected function layoutColumns(): array
    {
        return ['source_sr'];
    }

    // For a file whose cells need work before reading, such as merged cells: the rows, changed.
    protected function prepareRows(array $rows, array $headingColumns, string $path, string $extension, ?string $sheet): array
    {
        return $rows;
    }

    // For a file whose department wrote two headings the wrong way round: the columns, put right.
    protected function adjustColumns(array $columnOfIndex, array $rows): array
    {
        return $columnOfIndex;
    }

    // More values a row saves that are not in the file, worked out by prepareRows (School Meal's
    // observation_block). [row number => [column => value]].
    protected function extraValues(): array
    {
        return [];
    }

    // A district as it is saved. Pages that already tidied district names (School Meal, Additional
    // Classrooms) keep doing so, so their saved replies and filters stay the same.
    protected function district(string $text): string
    {
        return $text;
    }

    // How replies are matched, for the upload window: "EMIS and SMU Visit Date".
    public function matchedBy(): string
    {
        return $this->columns()['emis_code']['heading'].' and '.$this->columns()[$this->dateColumn()]['heading'];
    }

    // What the result box's Added, Updated and Already up to date count, when it isn't one row each.
    public function countNote(): ?string
    {
        return null;
    }

    // For the reply form on the page (ResponseForm), which saves replies the same way as this file.
    public function columnDefinitions(): array
    {
        return $this->columns();
    }

    public function keyDateColumn(): string
    {
        return $this->dateColumn();
    }

    public function replyModel(): string
    {
        return $this->model();
    }

    // "Image 1", "Image 2", … (photos) and "Evidence PDF 1", "Evidence PDF 2", … (evidence PDFs) are the links in the
    // file downloaded from the page (ResponseForm), not the department's own columns. Where the page takes replies,
    // they are skipped, so that file can be uploaded.
    protected function isImageHeading(string $heading): bool
    {
        return preg_match('/^(image|evidence pdf) \d+$/', $this->normalize($heading)) === 1 && ResponseForm::acceptsImport(static::class);
    }

    // The headings, as the department writes them, for the upload window and messages.
    public function headings(): array
    {
        return array_values(array_map(fn ($column) => $column['heading'], $this->columns()));
    }

    // Where the last file checked keeps its replies, as this import reads it: the sheet (null when the file has
    // only one), the heading row, and [table column => sheet column number, 1 for A]. Used to write a reply
    // submitted on the page into the file (Forms\ResponseFileWriter).
    public function layout(): ?array
    {
        return $this->layout;
    }

    // Reads and checks the whole file. Returns ['rows' => [...], 'sheet' => ...] when every heading and row
    // is right, or ['failure' => ..., 'problems' => [...]] saying what is wrong. Nothing is saved here.
    public function check(string $path, string $extension): array
    {
        $this->swappedDates = [];
        $this->layout = null;

        try {
            $sheet = $this->reader->readSheet(
                $path,
                $extension,
                self::MAX_ROWS,
                fn (array $firstRows) => $this->headingRow($firstRows) !== null
            );
        } catch (RuntimeException $e) {
            return ['failure' => $e->getMessage()];
        }

        if ($sheet['rows'] === []) {
            return ['failure' => 'This file has no rows.'];
        }

        $headingRow = $this->headingRow($sheet['rows']);

        if ($headingRow === null) {
            return [
                'failure' => 'The headings of the '.$this->fileName().' file were not found in its first '
                    .self::HEADING_SEARCH_ROWS.' rows. It must have these headings: '.implode(', ', $this->headings()).'.',
                'ignoredColumns' => $this->likelyHeadings($sheet['rows']),
            ];
        }

        // Any heading missing, changed or added stops the upload here, before the rows are read.
        [$columnOfIndex, $headingProblems] = $this->checkHeadings($sheet['rows'][$headingRow], $headingRow);

        if ($headingProblems !== []) {
            return $this->failed(
                'The headings do not match the '.$this->fileName().' file. Put back the headings as they were, then upload it again.',
                $headingProblems,
                1
            );
        }

        $dataRows = array_filter($sheet['rows'], fn ($number) => $number > $headingRow, ARRAY_FILTER_USE_KEY);
        $dataRows = $this->prepareRows($dataRows, $columnOfIndex, $path, $extension, $sheet['sheet']);
        $columnOfIndex = $this->adjustColumns($columnOfIndex, $dataRows);
        $this->layout = [
            'sheet' => $sheet['sheet'],
            'headingRow' => $headingRow,
            'columns' => array_map(fn ($index) => $index + 1, array_flip($columnOfIndex)),
        ];

        return $this->checkRows($dataRows, $columnOfIndex, $sheet['rows'][$headingRow])
            + ['sheet' => $sheet['sheet'], 'swappedDates' => $this->swappedDates];
    }

    // Inside a transaction, after the file itself is kept: adds the new replies and updates the changed ones.
    // Every reply in the file is then marked as coming from this file, the department's latest.
    public function append(array $checked, InitiativeFile $file): array
    {
        $model = $this->model();
        $columns = array_keys($this->columns());
        $layout = array_merge($this->layoutColumns(), array_keys(reset($checked['rows'])['extra'] ?? []));
        $content = array_values(array_diff($columns, $layout));
        $now = now();

        [$saved, $savedWithoutDate] = $this->savedReplies($columns);
        $claimed = [];
        $inserts = [];
        $updates = [];
        $added = 0;
        $updated = 0;

        foreach ($checked['rows'] as $row) {
            $values = $row['values'] + $row['extra'];
            $key = $this->keyOf($values);
            $match = $saved[$key] ?? null;

            // A reply saved before its date was filled in is the same reply once the date is there.
            if ($match === null && $values[$this->dateColumn()] !== null) {
                $match = $savedWithoutDate[$values['emis_code']] ?? null;
            }

            if ($match !== null && isset($claimed[$match['id']])) {
                $match = null;
            }

            if ($match === null) {
                $added++;
                $inserts[] = $values + ['initiative_file_id' => $file->id, 'created_at' => $now, 'updated_at' => $now];

                continue;
            }

            $claimed[$match['id']] = true;
            $contentChanged = $this->only($match['values'], $content) !== $this->only($values, $content);

            if ($contentChanged) {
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

        $updateColumns = [...$columns, ...array_keys(reset($checked['rows'])['extra'] ?? []), 'initiative_file_id', 'updated_at'];

        foreach (array_chunk($updates, 500) as $chunk) {
            $model::query()->upsert($chunk, ['id'], array_values(array_unique($updateColumns)));
        }

        return [
            'added' => $added,
            'updated' => $updated,
            'unchanged' => count($checked['rows']) - $added - $updated,
        ];
    }

    // Before a response file is deleted: its replies stay on the page, belonging to no file.
    public function keepRepliesOf(InitiativeFile $file): void
    {
        $this->model()::query()->where('initiative_file_id', $file->id)->update(['initiative_file_id' => null]);
    }

    // The row holding the most of the file's headings, if it holds at least two of them.
    private function headingRow(array $rows): ?int
    {
        $wanted = array_flip(array_map(fn ($heading) => $this->normalize($heading), $this->headings()));
        $best = null;
        $bestCount = 1;

        foreach (array_slice($rows, 0, self::HEADING_SEARCH_ROWS, true) as $number => $values) {
            $count = count(array_filter($values, fn ($value) => is_string($value) && isset($wanted[$this->normalize($value)])));

            if ($count > $bestCount) {
                $best = $number;
                $bestCount = $count;
            }
        }

        return $best;
    }

    // The headings the file seems to have instead: its fullest row among the first rows, as a title fills
    // only a cell or two.
    private function likelyHeadings(array $rows): array
    {
        $best = [];

        foreach (array_slice($rows, 0, self::HEADING_SEARCH_ROWS, true) as $values) {
            $texts = array_values(array_filter(array_map(fn ($value) => trim($this->displayValue($value)), $values), fn ($text) => $text !== ''));

            if (count($texts) > count($best)) {
                $best = $texts;
            }
        }

        return $best;
    }

    // [file column index => table column], and a problem for each heading missing, unknown or repeated.
    private function checkHeadings(array $values, int $row): array
    {
        $columnOfHeading = [];

        foreach ($this->columns() as $column => $definition) {
            $columnOfHeading[$this->normalize($definition['heading'])] = $column;
        }

        $columnOfIndex = [];
        $problems = [];

        foreach ($values as $index => $value) {
            $text = $this->displayValue($value);

            if (trim($text) === '') {
                continue;
            }

            $column = $columnOfHeading[$this->normalize($text)] ?? null;
            $cell = 'Column '.$this->columnLetter($index);

            if ($column === null && $this->isImageHeading($text)) {
                continue;
            }

            if ($column === null) {
                $problems[] = $this->problem($row, $cell, $text, 'This heading is not in the '.$this->fileName()
                    .' file. If it is a renamed heading, change it back; if it is a new column, remove it.');
            } elseif (in_array($column, $columnOfIndex, true)) {
                $problems[] = $this->problem($row, $cell, $text, 'This heading appears twice. Keep only one of these columns.');
            } else {
                $columnOfIndex[$index] = $column;
            }
        }

        foreach ($this->columns() as $column => $definition) {
            if (! in_array($column, $columnOfIndex, true)) {
                $problems[] = $this->problem($row, $definition['heading'], '', 'This heading is missing. It may have been renamed or deleted.');
            }
        }

        return [$columnOfIndex, $problems];
    }

    // One row is one reply. A file whose reply spans several rows reads them its own way
    // (AppendingReportResponseImport).
    protected function checkRows(array $dataRows, array $columnOfIndex, array $headingValues): array
    {
        $extra = $this->extraValues();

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

            // A blank line, or one with only its Sr filled in, is not a reply.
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
                $key = $this->keyOf($values);

                if (isset($rowOfKey[$key])) {
                    $rowProblems[] = $this->problem($number, $headingOf['emis_code'], $raw['emis_code'],
                        'The same school with the same '.$this->columns()[$this->dateColumn()]['heading']
                        .' is already on row '.$rowOfKey[$key].'. Keep only one of these rows.');
                } else {
                    $rowOfKey[$key] = $number;
                    $rows[] = ['row' => $number, 'values' => $values, 'extra' => $extra[$number] ?? $this->noExtra($extra)];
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

    // The extra values' columns with nothing in them, for a row the file gives none.
    private function noExtra(array $extra): array
    {
        $first = reset($extra);

        return $first === false ? [] : array_fill_keys(array_keys($first), null);
    }

    protected function isBlankRow(array $raw): bool
    {
        foreach ($raw as $column => $value) {
            if ($column !== 'source_sr' && ! $this->isBlank($value)) {
                return false;
            }
        }

        return true;
    }

    // A cell's value as it is saved. $values are the row's values read so far: a date column that
    // follows another ('after') can't be earlier than it once its day and month are swapped.
    protected function value(mixed $value, array $definition, array $values = []): mixed
    {
        $blank = $this->isBlank($value);
        $this->lastSwap = null;

        return match ($definition['kind']) {
            'sr' => $blank ? null : $this->wholeNumber($value),
            'emis' => $blank ? throw new RuntimeException('The EMIS code is empty.') : $this->emis($value),
            'district' => $blank ? throw new RuntimeException('The district is empty.') : $this->text($this->district($this->text($value)), 100),
            'name' => $blank ? null : $this->text($value, 255),
            'date' => $blank ? null : $this->date($value, isset($definition['after']) ? ($values[$definition['after']] ?? null) : null),
            'text' => $blank ? null : $this->text($value),
            'response' => $blank ? $this->blankResponse() : $this->text($value),
        };
    }

    protected function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && preg_match(self::BLANK_PATTERN, $value) === 1);
    }

    protected function wholeNumber(mixed $value): int
    {
        $text = is_float($value) && floor($value) === $value ? (string) (int) $value : trim((string) $this->displayValue($value));

        if (preg_match('/^\d{1,9}$/D', $text) !== 1) {
            throw new RuntimeException('Sr must be a whole number, such as 12.');
        }

        return (int) $text;
    }

    protected function emis(mixed $value): string
    {
        $code = is_float($value) && floor($value) === $value ? (string) (int) $value : trim($this->displayValue($value));

        if (preg_match('/^\d{1,20}$/D', $code) !== 1) {
            throw new RuntimeException('The EMIS code must be digits only (up to 20), such as 35210123.');
        }

        return $code;
    }

    protected function text(mixed $value, ?int $max = null): string
    {
        $text = trim($this->displayValue($value));

        if ($max !== null && mb_strlen($text) > $max) {
            throw new RuntimeException("This must be {$max} characters or fewer.");
        }

        return $text;
    }

    // Records the day-month swap the last value() made, if any, for the result box.
    protected function noteSwap(int $row, string $column): void
    {
        if ($this->lastSwap !== null) {
            $this->swappedDates[] = ['row' => $row, 'column' => $column] + $this->lastSwap;
            $this->lastSwap = null;
        }
    }

    // An Excel date, or a date written as day, month and year (21-10-2026, 21/10/2026, 21.10.2026),
    // or as year-month-day. A date after today can't be right in a reply file. When reading it with its
    // day and month swapped gives a possible date (not after today, and not before $notBefore, the report
    // it answers), that is what was meant, as with the visit files: 11-12-2026 is read as 12-11-2026.
    protected function date(mixed $value, ?string $notBefore = null): string
    {
        $date = null;
        $text = is_string($value) ? trim($value) : null;

        if ($value instanceof DateTimeInterface) {
            $date = Carbon::instance($value);
        } elseif ($text !== null && preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $text, $parts) === 1) {
            $date = checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3]) ? Carbon::create((int) $parts[3], (int) $parts[2], (int) $parts[1]) : null;
        } elseif ($text !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T][\d:.]+)?$/', $text, $parts) === 1) {
            $date = checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? Carbon::create((int) $parts[1], (int) $parts[2], (int) $parts[3]) : null;
        }

        if ($date === null) {
            throw new RuntimeException('This is not a date. Write it as day-month-year, such as 21-10-2026.');
        }

        $today = now()->toDateString();

        if ($date->toDateString() <= $today) {
            return $date->toDateString();
        }

        $swapped = $date->day <= 12 && $date->day !== $date->month ? Carbon::create($date->year, $date->day, $date->month) : null;

        if ($swapped === null || $swapped->toDateString() > $today || ($notBefore !== null && $swapped->toDateString() < $notBefore)) {
            throw new RuntimeException('This date is in the future, and swapping its day and month does not give a possible date either. Check the day, month and year.');
        }

        $this->lastSwap = ['from' => $date->format('d-m-Y'), 'to' => $swapped->format('d-m-Y')];

        return $swapped->toDateString();
    }

    // The replies already saved, in the same shape as checked rows: [key => reply], and the replies
    // saved with no date, by EMIS code.
    private function savedReplies(array $columns): array
    {
        $saved = [];
        $withoutDate = [];

        $rows = $this->model()::query()->toBase()->orderBy('id')
            ->get(['id', 'created_at', ...$columns]);

        foreach ($rows as $row) {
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

            $reply = ['id' => $row->id, 'created_at' => $row->created_at, 'values' => $values];
            $saved[$this->keyOf($values)] ??= $reply;

            if ($values[$this->dateColumn()] === null) {
                $withoutDate[$values['emis_code']] ??= $reply;
            }
        }

        return [$saved, $withoutDate];
    }

    private function keyOf(array $values): string
    {
        return ($values['emis_code'] ?? '').'|'.($values[$this->dateColumn()] ?? '');
    }

    private function only(array $values, array $columns): array
    {
        return array_intersect_key($values, array_flip($columns));
    }

    protected function failed(string $message, array $problems, int $badRows): array
    {
        return [
            'failure' => $message,
            'badRows' => $badRows,
            'problemCount' => count($problems),
            'problems' => array_slice($problems, 0, self::MAX_LISTED_PROBLEMS),
        ];
    }

    protected function problem(int $row, string $column, mixed $value, string $message): array
    {
        return [
            'row' => $row,
            'column' => $column,
            'value' => Str::limit($this->displayValue($value), 60),
            'message' => $message,
        ];
    }

    protected function displayValue(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            $value instanceof DateTimeInterface => $value->format('d-m-Y'),
            $value instanceof DateInterval => $value->format('%H:%I:%S'),
            is_float($value) && floor($value) === $value => (string) (int) $value,
            default => (string) $value,
        };
    }

    // Headings are compared without case, spaces or punctuation: "Sr. No." is "sr no".
    protected function normalize(string $heading): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($heading)));
    }

    // 0 is A, 25 is Z, 26 is AA.
    private function columnLetter(int $index): string
    {
        $letters = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $letters = chr(65 + ($index - 1) % 26).$letters;
        }

        return $letters;
    }
}
