<?php

namespace App\Support\Responses\Forms;

use App\Imports\Responses\AppendingResponseImport;
use App\Models\DepartmentResponseImage;
use App\Models\Initiative;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

// A department's reply submitted on the initiative's page (the Submit response button), instead of in the
// response file. It has the response file's own fields, under the file's own headings, and is saved the same
// way as a row of that file (the initiative's AppendingResponseImport): matched by EMIS code and the SMU
// report date, so submitting again for the same report updates the reply rather than adding a second one.
// The school is picked from the page's school list, which fills in its district and name. Photos can be
// attached (DepartmentResponseImage).
//
// Each initiative that takes replies this way has a small form naming its response import and its school list,
// listed in config/response_forms.php.
abstract class ResponseForm
{
    public const MAX_IMAGES = 10;

    public const MAX_IMAGE_KB = 5120;

    public const IMAGE_TYPES = ['jpg', 'jpeg', 'png'];

    // Report dates before this are typing mistakes, as in the master files' date rule.
    public const FIRST_DATE = '2024-01-01';

    // The initiative's response import (an AppendingResponseImport): the fields, their headings and kinds,
    // the reply table and how replies are matched all come from it.
    abstract protected function importClass(): string;

    // The page's school list: a model with emis_code, school_name and district.
    abstract protected function schoolModel(): string;

    // A table of visits with the same three columns, for visited schools missing from the list. Optional.
    protected function visitModel(): ?string
    {
        return null;
    }

    // The school list's columns the form reads. A page whose district is worked out from more than the
    // list's district column (School Meal's tehsils) adds what it needs, and reads it in districtOf().
    protected function listColumns(): array
    {
        return [$this->codeSelect(), $this->schoolNameSelect(), 'district'];
    }

    // The school list's and reply table's column holding the school's code (NSSE: school_code).
    protected function codeColumn(): string
    {
        return 'emis_code';
    }

    // What a school's code looks like: EMIS codes are digits only (NSSE: ATK-ATK-NSSE-0002-01).
    public function codePattern(): string
    {
        return '/^\d{1,20}$/';
    }

    // What the form calls a school's code: on its own ("EMIS 123") and in a sentence ("name or EMIS code").
    public function codeLabel(): string
    {
        return 'EMIS';
    }

    public function codeWords(): string
    {
        return 'EMIS code';
    }

    // The code column, read as emis_code.
    protected function codeSelect(): string
    {
        return $this->codeColumn() === 'emis_code' ? 'emis_code' : $this->codeColumn().' as emis_code';
    }

    // The school list's and visits' column holding the school's name (Special Education: institution_name).
    protected function schoolNameColumn(): string
    {
        return 'school_name';
    }

    private function schoolNameSelect(): string
    {
        return $this->schoolNameColumn() === 'school_name' ? 'school_name' : $this->schoolNameColumn().' as school_name';
    }

    // A school's district as the page and its response file write it.
    protected function districtOf(object $row): string
    {
        return (string) ($row->district ?? '');
    }

    // Whether the reply table keeps values worked out from the file's layout (School Meal's shared,
    // merged observations). If so, after the reply is written into the file, the replies are brought up to
    // date with the file the way an upload of it would.
    protected function syncsWithFile(): bool
    {
        return false;
    }

    public static function for(Initiative $initiative): ?self
    {
        $class = config('response_forms.'.$initiative->table_name);

        return is_string($class) && is_subclass_of($class, self::class) ? app($class) : null;
    }

    // Whether the page of this response import takes replies on the page.
    public static function acceptsImport(string $importClass): bool
    {
        foreach (config('response_forms', []) as $class) {
            if (is_string($class) && is_subclass_of($class, self::class) && app($class)->importClass() === $importClass) {
                return true;
            }
        }

        return false;
    }

    public function import(): AppendingResponseImport
    {
        return app($this->importClass());
    }

    // The fields, in the response file's order: [column => ['heading' => ..., 'kind' => ..., 'after' => ...]].
    // Sr is left out: the page numbers a new reply itself, after the last one.
    public function fields(): array
    {
        return array_filter($this->import()->columnDefinitions(), fn (array $field) => $field['kind'] !== 'sr');
    }

    public function replyTable(): string
    {
        $model = $this->import()->replyModel();

        return (new $model)->getTable();
    }

    // Schools whose EMIS code starts with the term, or whose name contains it: [['e' =>, 'n' =>, 'd' =>], …].
    public function searchSchools(string $term, int $limit = 15): array
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
        $found = [];

        foreach (array_filter([$this->schoolModel(), $this->visitModel()]) as $model) {
            $rows = $model::query()->toBase()
                ->where(fn ($query) => $query->where($this->codeColumn(), 'like', $like.'%')->orWhere($this->schoolNameColumn(), 'like', '%'.$like.'%'))
                ->orderBy($this->codeColumn())
                ->limit($limit)
                ->get($model === $this->schoolModel() ? $this->listColumns() : [$this->codeSelect(), $this->schoolNameSelect(), 'district']);

            foreach ($rows as $row) {
                $found[$row->emis_code] ??= $this->school($row);
            }

            if (count($found) >= $limit) {
                break;
            }
        }

        // An exact EMIS code first, then the rest by code.
        uksort($found, fn ($a, $b) => [(string) $a !== $term, (string) $a] <=> [(string) $b !== $term, (string) $b]);

        return array_slice(array_values($found), 0, $limit);
    }

    // The school with this EMIS code, from the list or else its latest visit, or null if the page has neither.
    public function findSchool(string $emis): ?array
    {
        $row = $this->schoolModel()::query()->toBase()->where($this->codeColumn(), $emis)->first($this->listColumns());

        if ($row === null && ($visits = $this->visitModel()) !== null) {
            $row = $visits::query()->toBase()->where($this->codeColumn(), $emis)->orderByDesc('id')->first([$this->codeSelect(), $this->schoolNameSelect(), 'district']);
        }

        return $row === null ? null : $this->school($row);
    }

    // How many photos the reply to this school's report already has, so the form can't go past MAX_IMAGES.
    public function imageCount(string $emis, ?string $reportDate): int
    {
        $reply = $reportDate === null ? null : $this->savedReply($emis, $reportDate);

        return $reply === null ? 0 : DepartmentResponseImage::query()
            ->where('response_table', $this->replyTable())
            ->where('response_id', $reply->id)
            ->count();
    }

    // Saves the reply with its photos, adding it or updating the one already saved for the same school and
    // SMU report, all or nothing. $values: the checked fields by column (dates as Y-m-d). Returns
    // ['added' => bool, 'school' => [...], 'images' => count].
    public function save(Initiative $initiative, array $values, array $images, User $user): array
    {
        $import = $this->import();
        $model = $import->replyModel();
        $dateColumn = $import->keyDateColumn();
        $school = $this->findSchool((string) $values['emis_code']) ?? throw new RuntimeException('Unknown school.');
        $row = [];

        foreach ($this->fields() as $column => $field) {
            $row[$column] = match ($field['kind']) {
                'emis' => $school['e'],
                'district' => $school['d'],
                'name' => $school['n'],
                default => $values[$column] ?? null,
            };
        }

        $row['submitted_by'] = $user->id;
        $stored = [];
        $writer = new ResponseFileWriter;
        $file = null;

        // The same lock as a response file upload (ResponseFileUpload), so the two can't add the same reply.
        $lock = Cache::lock('initiative-responses:'.$initiative->id, 120);

        try {
            $lock->block(30);
        } catch (LockTimeoutException) {
            throw new RuntimeException('busy');
        }

        try {
            $added = DB::transaction(function () use ($initiative, $model, $dateColumn, $import, $row, $images, $user, $writer, &$stored, &$file) {
                $table = $model::query()->toBase();
                $now = now();
                $reply = $this->savedReply($row['emis_code'], $row[$dateColumn]);

                if ($reply === null) {
                    $srColumn = $this->columnOfKind($import->columnDefinitions(), 'sr');
                    $extra = $srColumn === null ? [] : [$srColumn => ((int) (clone $table)->max($srColumn)) + 1];
                    $id = (clone $table)->insertGetId($row + $extra + ['created_at' => $now, 'updated_at' => $now]);
                } else {
                    $id = $reply->id;
                    (clone $table)->where('id', $id)->update($row + ['updated_at' => $now]);
                }

                $position = (int) DepartmentResponseImage::query()
                    ->where('response_table', $this->replyTable())
                    ->where('response_id', $id)
                    ->max('position');

                foreach ($images as $image) {
                    $path = ResponseImageFile::store($image, DepartmentResponseImage::FOLDER.'/'.$initiative->id);
                    $stored[] = $path;

                    DepartmentResponseImage::create([
                        'initiative_id' => $initiative->id,
                        'response_table' => $this->replyTable(),
                        'response_id' => $id,
                        'stored_path' => $path,
                        'original_name' => mb_substr($image->getClientOriginalName(), 0, 255),
                        'size' => Storage::disk('local')->size($path),
                        'position' => ++$position,
                        'uploaded_by' => $user->id,
                    ]);
                }

                // The reply also goes into the department's latest response file, with links to all its photos.
                $urls = DepartmentResponseImage::query()
                    ->where('response_table', $this->replyTable())
                    ->where('response_id', $id)
                    ->orderBy('position')
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn ($imageId) => route('initiatives.responses.image', [$initiative, $imageId]))
                    ->all();

                $file = $writer->write($initiative, $this, (clone $table)->where('id', $id)->first(), $urls, $user);
                (clone $table)->where('id', $id)->update(['initiative_file_id' => $file->id]);

                if ($this->syncsWithFile()) {
                    $import->append($writer->checked(), $file);
                }

                return $reply === null;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored);
            $writer->restore();

            throw $e;
        } finally {
            $lock->release();
        }

        return ['added' => $added, 'school' => $school, 'images' => count($images), 'file' => $file->original_name];
    }

    // The reply saved for this school's report, or one saved before its date was filled in, as an uploaded
    // response file matches them (AppendingResponseImport).
    private function savedReply(string $emis, string $reportDate): ?object
    {
        $import = $this->import();
        $table = $import->replyModel()::query()->toBase()->where('emis_code', $emis)->orderBy('id');
        $dateColumn = $import->keyDateColumn();

        return (clone $table)->whereDate($dateColumn, $reportDate)->first(['id'])
            ?? (clone $table)->whereNull($dateColumn)->first(['id']);
    }

    private function columnOfKind(array $columns, string $kind): ?string
    {
        foreach ($columns as $column => $field) {
            if ($field['kind'] === $kind) {
                return $column;
            }
        }

        return null;
    }

    private function school(object $row): array
    {
        return [
            'e' => (string) $row->emis_code,
            'n' => (string) ($row->school_name ?? ''),
            'd' => $this->districtOf($row),
        ];
    }
}
