<?php

namespace App\Http\Controllers;

use App\Http\Controllers\CallCenter\CallCenterUploadController;
use App\Imports\InitiativeFileImport;
use App\Imports\SpreadsheetReader;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Support\Responses\ResponseFileUpload;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

class InitiativeFileController extends Controller
{
    // Visit files go through each initiative's own import, which also saves their rows.
    private const LABELS = [
        InitiativeFile::TYPE_DEPARTMENT_LIST => 'department list',
        InitiativeFile::TYPE_OUR_REPORT => 'report',
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => 'department response',
    ];

    private const EXTENSIONS = [
        InitiativeFile::TYPE_DEPARTMENT_LIST => 'csv,xlsx',
        InitiativeFile::TYPE_OUR_REPORT => 'pdf',
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => 'pdf,csv,xlsx',
    ];

    private const EXTENSION_MESSAGES = [
        InitiativeFile::TYPE_DEPARTMENT_LIST => 'Only CSV and Excel (.xlsx) files can be uploaded here.',
        InitiativeFile::TYPE_OUR_REPORT => 'Only PDF files can be uploaded here.',
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => 'Only PDF, CSV and Excel (.xlsx) files can be uploaded here.',
    ];

    public function store(Request $request, Initiative $initiative, SpreadsheetReader $reader)
    {
        $type = $request->input('type');

        abort_unless(
            $initiative->is_active && is_string($type) && array_key_exists($type, self::LABELS),
            404
        );

        // Anyone who can open the initiative may add a report PDF; the other files are for admins only.
        Gate::authorize($type === InitiativeFile::TYPE_OUR_REPORT ? 'uploadReport' : 'manage', $initiative);

        $validator = Validator::make($request->all(), $this->rules($type), $this->messages($type));

        if ($validator->fails()) {
            return $this->failed($initiative, $type, $validator->errors()->first());
        }

        $upload = $request->file('file');
        $extension = strtolower($upload->getClientOriginalExtension());

        // A response file that adds to the replies already saved (School Education) is checked and saved its own way.
        if ($type === InitiativeFile::TYPE_DEPARTMENT_RESPONSE && $extension !== 'pdf'
            && ($appending = ResponseFileUpload::importFor($initiative)) !== null) {
            return app(ResponseFileUpload::class)->upload($initiative, $upload, $appending);
        }

        $import = $this->importFor($initiative, $type, $extension);

        // Everything is read and checked first, so a bad file changes nothing.
        try {
            $this->checkPdf($upload, $extension);
            $prepared = $import?->prepare($upload->getRealPath(), $extension);
            $entries = $this->entries($upload, $extension, $type, $prepared, $reader);
        } catch (RuntimeException $e) {
            return $this->failed($initiative, $type, $e->getMessage());
        }

        // A report that is already on this page, the very same file even under another name, is not saved
        // again, so the reports are never counted twice. The page's reports are checked and saved one at a
        // time, so two copies sent together cannot both get in.
        $reportLock = null;

        if ($type === InitiativeFile::TYPE_OUR_REPORT) {
            $reportLock = Cache::lock('initiative-reports:'.$initiative->id, 120);

            try {
                $reportLock->block(30);
            } catch (LockTimeoutException) {
                return $request->expectsJson()
                    ? response()->json(['message' => 'Other reports are still being saved. Wait a moment, then retry.'], 429)
                    : $this->failed($initiative, $type, 'Other reports are still being saved. Wait a moment, then try again.');
            }

            $copy = $this->sameReport($initiative, $upload);

            if ($copy !== null) {
                $reportLock->release();

                $message = 'Already uploaded on '.$copy->created_at->timezone('Asia/Karachi')->format('j M Y')
                    .' as "'.$copy->original_name.'", so it was not saved again.';

                return $request->expectsJson()
                    ? response()->json(['message' => $message, 'duplicate' => true], 409)
                    : $this->failed($initiative, $type, $message);
            }
        }

        $file = null;
        $olderResponses = collect();

        try {
            DB::transaction(function () use ($initiative, $upload, $type, $entries, $import, $prepared, &$file, &$olderResponses) {
                $file = InitiativeFile::storeUpload($initiative, $upload, $type, [
                    'row_count' => $entries['count'],
                ]);

                $import?->save($prepared, $file);

                // A department response file with replies takes the place of the earlier ones,
                // so the page always compares against the latest file only. Their replies go with
                // them. Done in the same transaction, so a failed upload keeps them as they were.
                if ($type === InitiativeFile::TYPE_DEPARTMENT_RESPONSE && $import !== null) {
                    $olderResponses = $this->olderResponseFiles($initiative, $file);
                    $olderResponses->each->delete();
                }
            });
        } catch (Throwable $e) {
            report($e);
            $reportLock?->release();

            if ($file !== null) {
                Storage::disk('local')->delete($file->stored_path);
            }

            return $this->failed($initiative, $type, 'The file could not be saved. Please try again.');
        }

        $reportLock?->release();

        $replaced = match ($type) {
            InitiativeFile::TYPE_DEPARTMENT_LIST => $this->removeOlderLists($initiative, $file),
            InitiativeFile::TYPE_DEPARTMENT_RESPONSE => $olderResponses
                ->each(fn (InitiativeFile $older) => $this->forgetStoredFile($older))
                ->pluck('original_name')
                ->all(),
            default => [],
        };

        // Upload report takes many PDFs at once: the page sends them one by one in the background, each with
        // its own progress bar (x-initiative-files), and each is answered here instead of a new page.
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $this->savedMessage($upload, $type, $entries, $replaced),
                'file' => [
                    'id' => $file->id,
                    'name' => $file->original_name,
                    'downloadUrl' => route('initiatives.files.download', [$initiative, $file]),
                ],
            ], 201);
        }

        return redirect()
            ->to(route('initiatives.show', $initiative).'#initiative-files')
            ->with('initiativeFileSaved', $this->savedMessage($upload, $type, $entries, $replaced));
    }

    public function download(Initiative $initiative, InitiativeFile $file)
    {
        // Department users download only some files (see InitiativePolicy::downloadFile).
        Gate::authorize('downloadFile', [$initiative, $file]);

        abort_unless(Storage::disk('local')->exists($file->stored_path), 404);

        return Storage::disk('local')->download($file->stored_path, $file->original_name);
    }

    public function destroy(Initiative $initiative, InitiativeFile $file)
    {
        abort_unless($initiative->is_active, 404);

        // A call center calls file can hold lakhs of calls: it is deleted in the background, with a progress bar.
        if (($background = CallCenterUploadController::deleteInBackground($initiative, $file)) !== null) {
            return $background;
        }

        try {
            // Replies that a response file added stay on the page when the file goes.
            ResponseFileUpload::keepReplies($initiative, $file);
            $this->remove($file);
        } catch (QueryException $e) {
            report($e);

            return $this->failed($initiative, $file->type, 'The file could not be deleted. Please try again.');
        }

        return redirect()
            ->to(route('initiatives.show', $initiative).'#initiative-files')
            ->with('initiativeFileDeleted', [
                'type' => $file->type,
                'message' => $file->original_name.' was deleted.',
            ]);
    }

    // The page's earliest report that is exactly this file, byte for byte, whatever its name. Sizes are compared
    // first, so a file's contents are read only when an earlier report has exactly its size.
    private function sameReport(Initiative $initiative, UploadedFile $upload): ?InitiativeFile
    {
        $disk = Storage::disk('local');
        $size = $upload->getSize();
        $fingerprint = null;

        $reports = $initiative->files()
            ->where('type', InitiativeFile::TYPE_OUR_REPORT)
            ->oldest('id')
            ->get();

        foreach ($reports as $report) {
            if (! $disk->exists($report->stored_path) || $disk->size($report->stored_path) !== $size) {
                continue;
            }

            $fingerprint ??= hash_file('sha256', $upload->getRealPath());

            if (hash_file('sha256', $disk->path($report->stored_path)) === $fingerprint) {
                return $report;
            }
        }

        return null;
    }

    // PDF files are only stored, so nothing here reads their contents.
    private function importFor(Initiative $initiative, string $type, string $extension): ?InitiativeFileImport
    {
        $class = config("initiative_imports.{$initiative->table_name}.{$type}");

        return $class !== null && $extension !== 'pdf' ? app($class) : null;
    }

    // An initiative keeps one department list. This runs after the new file is saved,
    // so a failed upload never loses the current list. Returns the names removed.
    private function removeOlderLists(Initiative $initiative, InitiativeFile $newest): array
    {
        $older = $initiative->files()
            ->where('type', InitiativeFile::TYPE_DEPARTMENT_LIST)
            ->where('id', '<', $newest->id)
            ->get();

        $removed = [];

        foreach ($older as $file) {
            try {
                $this->remove($file);
                $removed[] = $file->original_name;
            } catch (Throwable $e) {
                // The newest list is already in use, and the next upload tries this again.
                report($e);
            }
        }

        return $removed;
    }

    // Earlier department response files that hold replies (CSV or Excel). The department's PDF
    // letters hold no rows, so they are kept and never replace anything.
    private function olderResponseFiles(Initiative $initiative, InitiativeFile $newest): Collection
    {
        return $initiative->files()
            ->where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)
            ->where('id', '<', $newest->id)
            ->get()
            ->reject(fn (InitiativeFile $file) => strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)) === 'pdf')
            ->values();
    }

    private function remove(InitiativeFile $file): void
    {
        $file->delete();
        $this->forgetStoredFile($file);
    }

    // Removes a deleted file record's stored copy and keeps a record of the deletion.
    private function forgetStoredFile(InitiativeFile $file): void
    {
        // The record goes first: a leftover file is harmless, a record with no file is not.
        if (! Storage::disk('local')->delete($file->stored_path)) {
            Log::warning('Deleted initiative file could not be removed from storage.', ['path' => $file->stored_path]);
        }

        // Deleting cannot be undone, so keep a record of who did it.
        Log::info('Initiative file deleted.', [
            'initiative_id' => $file->initiative_id,
            'type' => $file->type,
            'original_name' => $file->original_name,
            'row_count' => $file->row_count,
            'deleted_by' => auth()->id(),
        ]);
    }

    private function rules(string $type): array
    {
        return [
            'file' => [
                'required',
                'file',
                'extensions:'.self::EXTENSIONS[$type],
                'max:'.($type === InitiativeFile::TYPE_DEPARTMENT_LIST ? 20480 : 102400),
            ],
        ];
    }

    private function messages(string $type): array
    {
        return [
            'file.required' => 'Choose a file to upload.',
            'file.file' => 'The file could not be uploaded. Please try again.',
            'file.uploaded' => 'The file could not be uploaded. Please try again.',
            'file.extensions' => self::EXTENSION_MESSAGES[$type],
            'file.max' => $type === InitiativeFile::TYPE_DEPARTMENT_LIST
                ? 'The file must be 20 MB or smaller.'
                : 'The file must be 100 MB or smaller.',
        ];
    }

    private function checkPdf(UploadedFile $upload, string $extension): void
    {
        if ($extension === 'pdf' && file_get_contents($upload->getRealPath(), false, null, 0, 5) !== '%PDF-') {
            throw new RuntimeException('This file is not a valid PDF.');
        }
    }

    // Files whose rows are saved count those rows. A department list with no import of its
    // own is still counted for Total Schools, and other files are just stored.
    private function entries(UploadedFile $upload, string $extension, string $type, ?array $prepared, SpreadsheetReader $reader): array
    {
        if ($prepared !== null) {
            return ['count' => count($prepared['rows']), 'sheet' => $prepared['sheet']];
        }

        if ($type !== InitiativeFile::TYPE_DEPARTMENT_LIST) {
            return ['count' => null, 'sheet' => null];
        }

        return $reader->countEntries($upload->getRealPath(), $extension)
            ?? throw new RuntimeException('This file has no rows.');
    }

    private function savedMessage(UploadedFile $upload, string $type, array $entries, array $replaced): string
    {
        $message = $upload->getClientOriginalName().' saved as a '.self::LABELS[$type];

        if ($entries['count'] !== null) {
            $message .= ' with '.number_format($entries['count']).' '.($entries['count'] === 1 ? 'entry' : 'entries');
        }

        if ($entries['sheet'] !== null) {
            $message .= ' from sheet "'.$entries['sheet'].'"';
        }

        return $message.'.'.($replaced === [] ? '' : ' It replaced '.implode(', ', $replaced).'.');
    }

    private function failed(Initiative $initiative, string $type, string $message)
    {
        // A file sent in the background gets the reason only; the page shows it beside that file.
        if (request()->expectsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return redirect()
            ->to(route('initiatives.show', $initiative).'#initiative-files')
            ->with('initiativeFileError', ['type' => $type, 'message' => $message]);
    }
}
