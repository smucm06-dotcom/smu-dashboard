<?php

namespace App\Support\Responses\Forms;

use App\Models\DepartmentResponseDocument;
use App\Models\Initiative;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

// The evidence a department attaches to a reply it submits on the page (Submit response): PDFs, which can hold
// photos, statements or explanations. At least one with every submission, up to MAX_FILES per reply (or per
// report) in all. Each is kept as it was sent and linked from the response file in Evidence PDF 1, Evidence
// PDF 2, … columns. Photos sent before PDFs replaced them (DepartmentResponseImage) are kept and still shown.
final class ResponseEvidence
{
    public const FIELD = 'evidence';

    public const MAX_FILES = 5;

    public const MAX_KB = 10240;

    public const TYPES = ['pdf'];

    // The heading of the response file's link columns, followed by the PDF's number.
    public const HEADING = 'Evidence PDF';

    // The form's validation rules for the PDFs sent with one submission.
    public static function rules(): array
    {
        return [
            self::FIELD => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES],
            self::FIELD.'.*' => ['file', 'extensions:pdf', 'mimes:pdf', 'max:'.self::MAX_KB, function (string $attribute, mixed $value, \Closure $fail) {
                // Named .pdf is not enough: the file itself must be a PDF.
                if ($value instanceof UploadedFile && $value->isValid() && ! self::isPdf($value)) {
                    $fail('Evidence must be PDF files.');
                }
            }],
        ];
    }

    // Whether the file starts like a PDF: "%PDF-" (a few bytes before it are allowed by the format).
    public static function isPdf(UploadedFile $file): bool
    {
        $handle = @fopen($file->getRealPath(), 'rb');

        if ($handle === false) {
            return false;
        }

        $start = (string) fread($handle, 1024);
        fclose($handle);

        return str_contains($start, '%PDF-');
    }

    public static function messages(): array
    {
        $mb = self::MAX_KB / 1024;

        return [
            self::FIELD.'.required' => 'Attach at least one PDF as evidence.',
            self::FIELD.'.min' => 'Attach at least one PDF as evidence.',
            self::FIELD.'.max' => 'Attach at most '.self::MAX_FILES.' PDFs.',
            self::FIELD.'.*.max' => 'Each PDF must be '.$mb.' MB or smaller.',
            self::FIELD.'.*.extensions' => 'Evidence must be PDF files.',
            self::FIELD.'.*.mimes' => 'Evidence must be PDF files.',
            self::FIELD.'.*.file' => 'A PDF could not be uploaded. Choose it again.',
            self::FIELD.'.*.uploaded' => 'A PDF could not be uploaded. Each must be '.$mb.' MB or smaller.',
        ];
    }

    // The message when a reply that already has $already PDFs would go past MAX_FILES; null when it doesn't.
    // $what: "reply" or "report".
    public static function tooMany(int $already, int $adding, string $what = 'reply'): ?string
    {
        if ($already + $adding <= self::MAX_FILES) {
            return null;
        }

        return 'This '.$what.' already has '.$already.' PDF'.($already === 1 ? '' : 's').'. A '.$what.' can have at most '
            .self::MAX_FILES.', so attach at most '.max(0, self::MAX_FILES - $already).' more.';
    }

    // ", with 2 PDFs" for the saved message.
    public static function withCount(int $count): string
    {
        return $count === 0 ? '' : ', with '.$count.' PDF'.($count === 1 ? '' : 's');
    }

    // The PDFs of one reply table.
    public static function of(string $table): Builder
    {
        return DepartmentResponseDocument::query()->where('response_table', $table);
    }

    // [reply id or report key => [PDF id, …]], in order, for the page. $by: 'response_id' or 'report_key'.
    public static function idsBy(string $table, string $by): array
    {
        return self::of($table)
            ->when($by === 'report_key', fn ($query) => $query->whereNotNull('report_key'))
            ->orderBy('position')
            ->orderBy('id')
            ->toBase()
            ->get(['id', $by])
            ->groupBy($by)
            ->map(fn ($documents) => $documents->pluck('id')->all())
            ->all();
    }

    // Keeps the PDFs and adds their rows after the reply's (or report's) last one. Their stored paths are added to
    // $stored, so they can be removed if saving fails afterwards. Returns the new rows' ids.
    public static function add(Initiative $initiative, string $table, int $responseId, ?string $reportKey, array $files, User $user, array &$stored): array
    {
        // A new report (no key yet, no reply row yet) starts at 1.
        $position = $reportKey === null && $responseId === 0 ? 0 : (int) self::of($table)
            ->when($reportKey === null, fn ($query) => $query->where('response_id', $responseId))
            ->when($reportKey !== null, fn ($query) => $query->where('report_key', $reportKey))
            ->max('position');
        $ids = [];

        foreach ($files as $file) {
            $path = self::store($file, DepartmentResponseDocument::FOLDER.'/'.$initiative->id);
            $stored[] = $path;

            $ids[] = DepartmentResponseDocument::create([
                'initiative_id' => $initiative->id,
                'response_table' => $table,
                'response_id' => $responseId,
                'report_key' => $reportKey,
                'stored_path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'size' => Storage::disk('local')->size($path),
                'position' => ++$position,
                'uploaded_by' => $user->id,
            ])->id;
        }

        return $ids;
    }

    // The links written into the response file, in the order given.
    public static function urls(Initiative $initiative, iterable $ids): array
    {
        $urls = [];

        foreach ($ids as $id) {
            $urls[] = route('initiatives.responses.evidence', [$initiative, $id]);
        }

        return $urls;
    }

    // Keeps the PDF as it was sent. Returns the stored path.
    private static function store(UploadedFile $file, string $folder): string
    {
        // Checked by the form already (rules()); checked again so nothing else is ever kept as evidence.
        if (! self::isPdf($file)) {
            throw new RuntimeException('This file is not a PDF.');
        }

        $path = $folder.'/'.Str::uuid().'.pdf';
        $source = fopen($file->getRealPath(), 'rb');

        if ($source === false || ! Storage::disk('local')->writeStream($path, $source)) {
            throw new RuntimeException('The PDF could not be saved.');
        }

        if (is_resource($source)) {
            fclose($source);
        }

        return $path;
    }
}
