<?php

namespace App\Support\Responses\Forms;

use App\Imports\Initiatives\SchoolEducation\SpokenEnglishResponseImport;
use App\Models\DepartmentResponseImage;
use App\Models\Initiative;
use App\Models\Initiatives\SchoolEducation\SpokenEnglishResponse;
use App\Models\Initiatives\SchoolEducation\SpokenEnglishSchool;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

// Spoken English: the department submits its reply to an SMU report on a school on the page, in the same window as
// ECCE's: the school, which of our reports (its date), then each finding of the report with the department's
// response, one reply date and the photos. The response sheet has one row per finding with its own record_id, and a
// report's findings need not be next to each other in it, so a report here is the school's findings with the same
// SMU report date, and each is written into its own row (SpokenEnglishResponseFileWriter). A finding the department
// adds gets the next record_id and goes at the end of the sheet.
class SpokenEnglishResponseForm extends ReportResponseForm
{
    // Used only when no record_id in the saved replies ends in a number: the department's sheet numbers its
    // findings SE-001, SE-002, …
    private const FIRST_RECORD = ['SE-', 3];

    protected function importClass(): string
    {
        return SpokenEnglishResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return SpokenEnglishSchool::class;
    }

    protected function codeColumn(): string
    {
        return 'school_code';
    }

    public function codePattern(): string
    {
        return '/^[0-9A-Za-z-]{1,30}$/';
    }

    public function codeLabel(): string
    {
        return 'School code';
    }

    public function codeWords(): string
    {
        return 'school code';
    }

    public function placeWord(): string
    {
        return 'school';
    }

    public function searchLabel(): string
    {
        return 'School name or school code';
    }

    public function findingImport(): SpokenEnglishResponseImport
    {
        $import = $this->import();

        if (! $import instanceof SpokenEnglishResponseImport) {
            throw new RuntimeException('The Spoken English form needs the Spoken English response import.');
        }

        return $import;
    }

    // The saved reports on this school, latest first: its findings with the same SMU report date, in the order they
    // were saved. A finding is on the school when its saved school code is the school's.
    public function reportsOf(array $school): array
    {
        $groups = [];

        foreach (SpokenEnglishResponse::query()->toBase()->where('school_code', $school['e'])->orderBy('id')->get() as $row) {
            $groups[$row->smu_visit_date === null ? '' : substr((string) $row->smu_visit_date, 0, 10)][] = $row;
        }

        $reports = [];

        foreach ($groups as $date => $rows) {
            $date = $date === '' ? null : (string) $date;
            $key = $this->keyOf($school['e'], $date);
            $replied = null;

            foreach ($rows as $row) {
                $replied ??= $row->department_response_date === null ? null : substr((string) $row->department_response_date, 0, 10);
            }

            $reports[] = [
                'key' => $key,
                'sr' => $rows[0]->source_sr === null ? null : (int) $rows[0]->source_sr,
                'name' => (string) $rows[0]->school_name,
                'district' => (string) $rows[0]->district,
                'date' => $date,
                'replied' => $replied,
                'items' => array_map(fn ($row) => [
                    'issue' => (string) ($row->smu_finding ?? $row->finding_category ?? ''),
                    'response' => (string) $row->department_response,
                ], $rows),
                'photos' => $this->imagesOfReport($key),
                'records' => array_map(fn ($row) => (array) $row, $rows),
                'values' => [],
            ];
        }

        usort($reports, fn ($a, $b) => [$b['date'], $b['sr']] <=> [$a['date'], $a['sr']]);

        return $reports;
    }

    public function newReportKey(array $school, string $date): string
    {
        return $this->keyOf($school['e'], $date);
    }

    // A report on a school: its school code and the SMU report date (also how the page finds its photos).
    public static function keyOf(string $code, ?string $date): string
    {
        return 'school:'.$code.'|'.($date ?? '');
    }

    public function imagesOfReport(string $key): int
    {
        return $this->images($key)->count();
    }

    // Saves the report with its photos: each finding written into the latest response file, then the saved replies
    // brought up to date with the file the way an upload of it does, all or nothing. $values: emis_code (the school
    // code), report (a saved report's key, or "new"), smu_visit_date (new reports), department_response_date, and
    // items: [['issue' => … (added findings only), 'response' => …], …], the saved report's findings first, in order.
    public function saveReport(Initiative $initiative, array $values, array $images, User $user): array
    {
        $import = $this->findingImport();
        $school = $this->findSchool((string) $values['emis_code']) ?? throw new RuntimeException('Unknown school.');
        $saved = null;

        if (($values['report'] ?? 'new') !== 'new') {
            foreach ($this->reportsOf($school) as $report) {
                if ($report['key'] === $values['report']) {
                    $saved = $report;
                }
            }

            $saved ?? throw new RuntimeException('Unknown report.');
        }

        $date = $saved['date'] ?? $values['smu_visit_date'];
        $replyDate = $values['department_response_date'];
        $key = $saved['key'] ?? $this->newReportKey($school, $date);
        $columns = array_keys($import->columnDefinitions());
        $table = (new SpokenEnglishResponse)->getTable();
        $stored = [];
        $writer = new SpokenEnglishResponseFileWriter;
        $file = null;
        $items = array_values($values['items']);

        $lock = Cache::lock('initiative-responses:'.$initiative->id, 120);

        try {
            $lock->block(30);
        } catch (LockTimeoutException) {
            throw new RuntimeException('busy');
        }

        try {
            DB::transaction(function () use ($initiative, $import, $school, $saved, $date, $replyDate, $key, $columns, $table, $items, $images, $user, $writer, &$stored, &$file) {
                $findings = [];
                $added = [];

                // The report's findings as saved, with the department's response and the reply date.
                foreach ($items as $index => $item) {
                    if (isset($saved['records'][$index])) {
                        $finding = array_intersect_key($saved['records'][$index], array_flip($columns));
                        $finding['department_response'] = $item['response'];
                        $finding['department_response_date'] = $replyDate;
                        $findings[] = $finding;
                    } else {
                        $added[] = $item;
                    }
                }

                // Findings the department adds: the next record_ids, each its own next Sr (the sheet numbers each
                // finding), and the school's details as the sheet already writes them, or as the department's list
                // has them.
                $known = SpokenEnglishResponse::query()->toBase()->where('school_code', $school['e'])->orderByDesc('id')->first(['school_name', 'district', 'pef_school_code', 'tehsil']);
                $sr = (int) SpokenEnglishResponse::query()->max('source_sr');

                foreach ($this->nextRecordIds(count($added)) as $index => $recordId) {
                    $findings[] = [
                        'record_id' => $recordId,
                        'source_sr' => ++$sr,
                        'school_name' => $known?->school_name ?? $school['n'],
                        'school_code' => $school['e'],
                        'pef_school_code' => $known?->pef_school_code,
                        'district' => $known?->district ?? $school['d'],
                        'tehsil' => $known?->tehsil ?? SpokenEnglishSchool::query()->where('school_code', $school['e'])->value('tehsil'),
                        'finding_category' => null,
                        'smu_finding' => $added[$index]['issue'],
                        'smu_visit_date' => $date,
                        'department_response' => $added[$index]['response'],
                        'department_response_date' => $replyDate,
                        'data_note' => null,
                    ];
                }

                $position = (int) $this->images($key)->max('position');
                $new = [];

                foreach ($images as $image) {
                    $path = ResponseImageFile::store($image, DepartmentResponseImage::FOLDER.'/'.$initiative->id);
                    $stored[] = $path;

                    $new[] = DepartmentResponseImage::create([
                        'initiative_id' => $initiative->id,
                        'response_table' => $table,
                        'response_id' => 0,
                        'report_key' => $key,
                        'stored_path' => $path,
                        'original_name' => mb_substr($image->getClientOriginalName(), 0, 255),
                        'size' => Storage::disk('local')->size($path),
                        'position' => ++$position,
                        'uploaded_by' => $user->id,
                    ])->id;
                }

                // The report's photos: those it already had, then the new ones.
                $urls = $this->images($key)->orderBy('position')->orderBy('id')->pluck('id')
                    ->map(fn ($id) => route('initiatives.responses.image', [$initiative, $id]))
                    ->all();

                $file = $writer->writeFindings($initiative, $this, $findings, ['department_response', 'department_response_date'], $urls, $user);
                $import->append($writer->checked(), $file);

                // The findings as the upload saved them: marked as the department's, and the photos with them.
                $ids = SpokenEnglishResponse::query()->whereIn('record_id', array_column($findings, 'record_id'))->orderBy('id')->pluck('id')->all();
                SpokenEnglishResponse::query()->whereIn('id', $ids)->update(['submitted_by' => $user->id]);
                DepartmentResponseImage::query()->whereIn('id', $new)->update(['response_id' => $ids[0] ?? 0]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored);
            $writer->restore();

            throw $e;
        } finally {
            $lock->release();
        }

        return ['added' => $saved === null, 'school' => $school, 'images' => count($images), 'items' => count($items), 'file' => $file->original_name];
    }

    // The next $count record_ids after the highest saved, written like it (SE-048 is followed by SE-049).
    private function nextRecordIds(int $count): array
    {
        if ($count === 0) {
            return [];
        }

        [$prefix, $width] = self::FIRST_RECORD;
        $highest = 0;
        $byPrefix = [];

        foreach (SpokenEnglishResponse::query()->toBase()->pluck('record_id') as $recordId) {
            if (preg_match('/^(.*?)(\d+)$/', trim((string) $recordId), $parts) === 1) {
                $byPrefix[$parts[1]][] = [(int) $parts[2], strlen($parts[2])];
            }
        }

        if ($byPrefix !== []) {
            // The way most findings are numbered.
            uasort($byPrefix, fn ($a, $b) => count($b) <=> count($a));
            $prefix = (string) array_key_first($byPrefix);
            $numbers = $byPrefix[$prefix];
            $highest = max(array_column($numbers, 0));
            $width = max(array_column($numbers, 1));
        }

        $taken = array_flip(array_map(fn ($id) => mb_strtoupper(trim((string) $id)), SpokenEnglishResponse::query()->toBase()->pluck('record_id')->all()));
        $ids = [];

        for ($number = $highest + 1; count($ids) < $count; $number++) {
            $id = $prefix.str_pad((string) $number, $width, '0', STR_PAD_LEFT);

            if (! isset($taken[mb_strtoupper($id)])) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private function images(string $key)
    {
        return DepartmentResponseImage::query()->where('response_table', (new SpokenEnglishResponse)->getTable())->where('report_key', $key);
    }
}
