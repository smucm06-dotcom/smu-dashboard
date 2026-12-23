<?php

namespace App\Support\Responses\Forms;

use App\Imports\Responses\AppendingReportResponseImport;
use App\Models\DepartmentResponseImage;
use App\Models\Initiative;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use RuntimeException;
use Throwable;

// A department's reply to a whole SMU report submitted on the page, for a response file whose one report spans
// several rows (an AppendingReportResponseImport, such as Special Education): the institute, the SMU report
// date and the reply date once, then one item per row, an issue and the department's response to it.
//
// For a report already saved (the same institute, district and SMU report date), the form shows its issues as
// they are, locked, and the department writes or corrects the response to each; it may add issues of its own
// below. A new report has its issues typed in. Either way the report is written into the department's latest
// response file (ReportResponseFileWriter) and the saved replies brought up to date with the file the way an
// upload of it does, so the page and the file always say the same. Its photos belong to the report as a whole.
abstract class ReportResponseForm extends ResponseForm
{
    // Most items a report can have on the form.
    public const MAX_ITEMS = 50;

    public function reportImport(): AppendingReportResponseImport
    {
        $import = $this->import();

        if (! $import instanceof AppendingReportResponseImport) {
            throw new LogicException(static::class.' needs a response import that reads reports over several rows.');
        }

        return $import;
    }

    // The issue column and the response column of an item, in the file's order.
    public function itemColumns(): array
    {
        return $this->reportImport()->itemColumnNames();
    }

    public function reportDateColumn(): string
    {
        return $this->reportImport()->keyDateColumn();
    }

    public function replyDateColumn(): string
    {
        return $this->reportImport()->replyDateColumnName();
    }

    public function headingOf(string $column): string
    {
        return $this->reportImport()->columnDefinitions()[$column]['heading'];
    }

    // The saved reports on this institute, latest first: [['key', 'sr', 'name', 'district', 'date', 'replied',
    // 'items' => [['issue' => …, 'response' => …], …], 'photos' => count, 'values' => the report's own
    // columns], …]. A report is on the institute when its saved EMIS code is the institute's, or it has none and
    // its name is the institute's.
    public function reportsOf(array $school): array
    {
        $import = $this->reportImport();
        $model = $import->replyModel();
        $nameColumn = $import->nameColumnName();
        $reportColumns = $import->reportColumnNames();
        [$issueColumn, $responseColumn] = $this->itemColumns();
        $simple = fn (?string $text) => str_replace(' ', '', trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $text))));
        $name = $simple($school['n']);

        $code = $this->codeColumn();
        $candidates = $model::query()->toBase()
            ->where(fn ($query) => $query->where($code, $school['e'])->orWhereNull($code))
            ->orderBy('id')
            ->get();

        $reports = [];

        foreach ($this->groups($candidates, $import->reportGroupColumnNames()) as $rows) {
            $first = $rows[0];

            if ($first->{$code} !== null ? (string) $first->{$code} !== $school['e'] : $simple($first->{$nameColumn}) !== $name || $name === '') {
                continue;
            }

            $values = [];
            foreach ($reportColumns as $column) {
                $values[$column] = $first->{$column};
            }

            $date = $this->firstDate($rows, $this->reportDateColumn());
            $key = $import->keyOfReport($values, $date);

            $reports[$key] = [
                'key' => $key,
                'sr' => $first->source_sr === null ? null : (int) $first->source_sr,
                'name' => (string) $first->{$nameColumn},
                'district' => (string) $first->district,
                'date' => $date,
                'replied' => $this->firstDate($rows, $this->replyDateColumn()),
                'items' => array_map(fn ($row) => ['issue' => (string) $row->{$issueColumn}, 'response' => (string) $row->{$responseColumn}], $rows),
                'photos' => $this->images($key)->count(),
                'pdfs' => $this->documentsOfReport($key),
                'values' => $values,
            ];
        }

        uasort($reports, fn ($a, $b) => [$b['date'], $b['sr']] <=> [$a['date'], $a['sr']]);

        return array_values($reports);
    }

    // The key a new report on this institute would be saved under.
    public function newReportKey(array $school, string $date): string
    {
        $import = $this->reportImport();

        return $import->keyOfReport([
            'district' => $import->savedDistrict($school['d']),
            $import->nameColumnName() => $this->reportName($school),
        ], $date);
    }

    // What a new report on this school writes in the report's name column: the school's name (Special Education's
    // institute), or its EMIS code for a file that names schools by code (ECCE).
    protected function reportName(array $school): string
    {
        return $school['n'];
    }

    // What the form calls the place a report is on (Special Education: an institute; ECCE: a school).
    public function placeWord(): string
    {
        return 'institute';
    }

    // The search box's label: the response file's name heading, or the page's own words where the file names
    // each place by its EMIS code (ECCE).
    public function searchLabel(): string
    {
        $import = $this->reportImport();

        return $import->nameColumnName() === 'emis_code' ? ucfirst($this->placeWord()).' name or '.$this->codeLabel() : $this->headingOf($import->nameColumnName()).' or '.$this->codeLabel();
    }

    public function imagesOfReport(string $key): int
    {
        return $this->images($key)->count();
    }

    // How many evidence PDFs the report with this key already has, so the form can't go past ResponseEvidence::MAX_FILES.
    public function documentsOfReport(string $key): int
    {
        return $this->documents($key)->count();
    }

    // One-row replies only.
    public function save(Initiative $initiative, array $values, array $documents, User $user): array
    {
        throw new LogicException('A report is saved with saveReport().');
    }

    // Saves the report with its evidence PDFs: written into the latest response file, then the saved replies brought up
    // to date with the file, all or nothing. $values: emis_code, report (a saved report's key, or "new"), the report
    // date (new reports), the reply date, and items: [['issue' => … (added items only), 'response' => …], …], the
    // saved report's items first, in order. Returns ['added', 'school', 'documents', 'items', 'file'].
    public function saveReport(Initiative $initiative, array $values, array $documents, User $user): array
    {
        $import = $this->reportImport();
        $school = $this->findSchool((string) $values['emis_code']) ?? throw new RuntimeException('Unknown school.');
        [$issueColumn, $responseColumn] = $this->itemColumns();
        $saved = null;

        if (($values['report'] ?? 'new') !== 'new') {
            foreach ($this->reportsOf($school) as $report) {
                if ($report['key'] === $values['report']) {
                    $saved = $report;
                }
            }

            $saved ?? throw new RuntimeException('Unknown report.');
        }

        // The saved report keeps its own details, as the department wrote them, so it is still the same report.
        $report = $saved['values'] ?? [
            'source_sr' => null,
            'district' => $school['d'],
            $import->nameColumnName() => $this->reportName($school),
        ];
        $date = $saved['date'] ?? $values[$this->reportDateColumn()];
        $items = [];

        foreach (array_values($values['items']) as $index => $item) {
            $items[] = [
                $issueColumn => isset($saved['items'][$index]) ? $saved['items'][$index]['issue'] : $item['issue'],
                $responseColumn => $item['response'],
            ];
        }

        $dates = [$this->reportDateColumn() => $date, $this->replyDateColumn() => $values[$this->replyDateColumn()]];
        $model = $import->replyModel();
        $table = (new $model)->getTable();
        $stored = [];
        $writer = new ReportResponseFileWriter;
        $file = null;

        $lock = Cache::lock('initiative-responses:'.$initiative->id, 120);

        try {
            $lock->block(30);
        } catch (LockTimeoutException) {
            throw new RuntimeException('busy');
        }

        try {
            DB::transaction(function () use ($initiative, $import, $model, $table, $saved, $report, $items, $dates, $documents, $user, $writer, &$stored, &$file) {
                $key = $saved['key'] ?? null;
                // The new PDFs belong to the report; a new report has no key until the file is read back (below).
                $added = ResponseEvidence::add($initiative, $table, 0, $key, $documents, $user, $stored);

                // The report's evidence PDFs: those it already had, then the new ones.
                $documentIds = ResponseEvidence::of($table)
                    ->where(fn ($query) => $query->whereIn('id', $added)
                        ->when($key !== null, fn ($query) => $query->orWhere('report_key', $key)))
                    ->orderBy('position')
                    ->orderBy('id')
                    ->pluck('id')
                    ->all();

                // The photos it was sent with before PDFs replaced them stay linked too.
                $ids = $key === null ? [] : DepartmentResponseImage::query()
                    ->where('response_table', $table)
                    ->where('report_key', $key)
                    ->orderBy('position')
                    ->orderBy('id')
                    ->pluck('id')
                    ->all();
                $urls = array_map(fn ($id) => route('initiatives.responses.image', [$initiative, $id]), $ids);

                $file = $writer->writeReport($initiative, $this, $report, $items, $dates, $key, $urls, $user, ResponseEvidence::urls($initiative, $documentIds));
                $written = $writer->writtenReport();
                $import->append($writer->checked(), $file);

                // The report's rows as the upload saved them: marked as the department's, and its photos with them.
                $rows = $this->rowsOf($written['key'], $file->id);
                $model::query()->whereIn('id', $rows)->update(['submitted_by' => $user->id]);
                DepartmentResponseImage::query()->whereIn('id', $ids)->update(['report_key' => $written['key'], 'response_id' => $rows[0] ?? 0]);
                ResponseEvidence::of($table)->whereIn('id', $documentIds)->update(['report_key' => $written['key'], 'response_id' => $rows[0] ?? 0]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored);
            $writer->restore();

            throw $e;
        } finally {
            $lock->release();
        }

        return ['added' => $saved === null, 'school' => $school, 'documents' => count($documents), 'items' => count($items), 'file' => $file->original_name];
    }

    // The ids of the saved rows of the report with this key, in the given file.
    private function rowsOf(string $key, int $fileId): array
    {
        $import = $this->reportImport();
        $model = $import->replyModel();

        foreach ($this->groups($model::query()->toBase()->where('initiative_file_id', $fileId)->orderBy('id')->get(), $import->reportGroupColumnNames()) as $rows) {
            $values = [];
            foreach ($import->reportColumnNames() as $column) {
                $values[$column] = $rows[0]->{$column};
            }

            if ($import->keyOfReport($values, $this->firstDate($rows, $this->reportDateColumn())) === $key) {
                return array_map(fn ($row) => (int) $row->id, $rows);
            }
        }

        return [];
    }

    // Saved rows in a run, by id, sharing their file and report columns are one report, as the page reads them.
    private function groups(iterable $rows, array $reportColumns): array
    {
        $groups = [];
        $current = null;

        foreach ($rows as $row) {
            $key = implode('|', array_map(fn ($column) => (string) ($row->{$column} ?? ''), ['initiative_file_id', ...$reportColumns]));

            if ($key !== $current) {
                $groups[] = [];
                $current = $key;
            }

            $groups[array_key_last($groups)][] = $row;
        }

        return $groups;
    }

    private function firstDate(array $rows, string $column): ?string
    {
        foreach ($rows as $row) {
            if ($row->{$column} !== null) {
                return substr((string) $row->{$column}, 0, 10);
            }
        }

        return null;
    }

    private function images(string $key)
    {
        $model = $this->reportImport()->replyModel();

        return DepartmentResponseImage::query()->where('response_table', (new $model)->getTable())->where('report_key', $key);
    }

    private function documents(string $key)
    {
        $model = $this->reportImport()->replyModel();

        return ResponseEvidence::of((new $model)->getTable())->where('report_key', $key);
    }
}
