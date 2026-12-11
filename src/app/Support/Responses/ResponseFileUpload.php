<?php

namespace App\Support\Responses;

use App\Imports\Responses\AppendingResponseImport;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

// A department response file (CSV or Excel) for an initiative whose response import adds to the replies
// already saved (AppendingResponseImport, listed in config/initiative_imports.php). Every upload is kept.
// The file is checked in full first; if anything is wrong nothing is saved, and the page lists each problem
// in the same result box as a visit upload (psrp_shared/import-result).
class ResponseFileUpload
{
    // The initiative's response import, if it adds to the saved replies rather than replacing them.
    public static function importFor(Initiative $initiative): ?AppendingResponseImport
    {
        $class = config("initiative_imports.{$initiative->table_name}.".InitiativeFile::TYPE_DEPARTMENT_RESPONSE);

        return is_string($class) && is_subclass_of($class, AppendingResponseImport::class) ? app($class) : null;
    }

    // Before a response file is deleted: the replies it brought stay on the page. Throws if they can't be
    // kept, so the file is not deleted either.
    public static function keepReplies(Initiative $initiative, InitiativeFile $file): void
    {
        if ($file->type === InitiativeFile::TYPE_DEPARTMENT_RESPONSE) {
            self::importFor($initiative)?->keepRepliesOf($file);
        }
    }

    public function upload(Initiative $initiative, UploadedFile $upload, AppendingResponseImport $import): RedirectResponse
    {
        $name = $upload->getClientOriginalName();

        try {
            $checked = $import->check($upload->getRealPath(), strtolower($upload->getClientOriginalExtension()));
        } catch (Throwable $e) {
            report($e);
            $checked = ['failure' => 'This file could not be read. Check that it is the department\'s Excel or CSV file and that it opens in Excel.'];
        }

        if (isset($checked['failure'])) {
            return $this->result($initiative, $checked + ['fileName' => $name]);
        }

        // Two uploads at once must not both add the same new replies.
        $lock = Cache::lock('initiative-responses:'.$initiative->id, 120);

        try {
            $lock->block(30);
        } catch (LockTimeoutException) {
            return $this->result($initiative, [
                'fileName' => $name,
                'failure' => 'Another response file is still being saved. Wait a moment, then upload this one again.',
            ]);
        }

        $file = null;

        try {
            // The file and its replies are saved together: if either fails, nothing changes.
            $counts = DB::transaction(function () use ($initiative, $upload, $import, $checked, &$file) {
                $file = InitiativeFile::storeUpload($initiative, $upload, InitiativeFile::TYPE_DEPARTMENT_RESPONSE, [
                    'row_count' => count($checked['rows']),
                ]);

                return $import->append($checked, $file);
            });
        } catch (Throwable $e) {
            report($e);

            if ($file !== null) {
                Storage::disk('local')->delete($file->stored_path);
            }

            return $this->result($initiative, [
                'fileName' => $name,
                'failure' => 'The file could not be saved, so nothing was changed. Please try again.',
            ]);
        } finally {
            $lock->release();
        }

        return $this->result($initiative, $counts + [
            'fileName' => $name,
            'ignoredColumns' => [],
            'missingColumns' => [],
            'swappedDates' => $checked['swappedDates'] ?? [],
            'countNote' => $import->countNote(),
        ]);
    }

    private function result(Initiative $initiative, array $result): RedirectResponse
    {
        return redirect()
            ->to(route('initiatives.show', $initiative).'#psrp-import-result')
            ->with('psrpImport', $result);
    }
}
