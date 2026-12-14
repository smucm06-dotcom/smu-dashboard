<?php

namespace App\Jobs\CallCenter;

use App\Models\CallCenterUpload;
use App\Models\InitiativeFile;
use App\Support\CallCenter\CampaignTotals;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

// Deletes a call center calls file in the background: a file can hold lakhs of calls, and removing them from a
// table of millions takes minutes, longer than a page can wait. Its calls go a few thousand at a time (with the
// campaign's summary counts, when it keeps them: see deleteCalls()), then the file itself, so a delete that is
// stopped part way leaves everything consistent and can be started again. The page shows its progress with the
// uploads' progress bar (the CallCenterUpload record, phase "deleting"). It runs on the uploads' queue, so it
// never overlaps an upload.
class DeleteCallCenterFile implements ShouldQueue
{
    use Queueable;

    // Calls removed per step.
    private const CHUNK = 5000;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $uploadId)
    {
        $this->onQueue(config('call_center.queue'));
    }

    public function handle(): void
    {
        $task = CallCenterUpload::with('initiative')->find($this->uploadId);

        if ($task === null || $task->status !== CallCenterUpload::STATUS_QUEUED) {
            return;
        }

        $file = InitiativeFile::find($task->initiative_file_id);

        if ($file === null) {
            $this->finish($task, ['deleted' => true, 'removed' => 0]);

            return;
        }

        $table = $task->initiative?->table_name;
        $summary = config("call_center.campaigns.{$table}.summary");
        $summary = $summary !== null && method_exists($summary, 'deleteCalls') ? app($summary) : null;

        $task->update(['status' => CallCenterUpload::STATUS_RUNNING, 'started_at' => now(), 'rows_total' => (int) $file->row_count, 'rows_done' => 0]);

        try {
            $removed = 0;

            do {
                $deleted = $summary !== null
                    ? $summary->deleteCalls($file->id, self::CHUNK)
                    : DB::delete("DELETE FROM `{$table}` WHERE initiative_file_id = ? LIMIT ".self::CHUNK, [$file->id]);
                $removed += $deleted;
                // Also shows the page that the delete is still moving.
                $task->update(['rows_done' => $removed]);
            } while ($deleted > 0);

            // The file record last: its summary rows go with it, and the campaign's totals are worked out again
            // (CallCenterServiceProvider).
            $file->delete();
        } catch (Throwable $e) {
            report($e);
            $this->finish($task, ['failure' => 'Deleting the file stopped part way. The calls removed so far are gone and every figure is still right. Delete the file again to finish.']);

            return;
        }

        if (! Storage::disk('local')->delete($file->stored_path)) {
            Log::warning('Deleted initiative file could not be removed from storage.', ['path' => $file->stored_path]);
        }

        // Deleting cannot be undone, so keep a record of who did it.
        Log::info('Initiative file deleted.', [
            'initiative_id' => $file->initiative_id,
            'type' => $file->type,
            'original_name' => $file->original_name,
            'row_count' => $file->row_count,
            'deleted_by' => $task->uploaded_by,
        ]);

        $this->finish($task, ['deleted' => true, 'removed' => $removed]);
    }

    // The queue gave up on it (it ran too long, say): the page must not wait for it for ever.
    public function failed(?Throwable $e): void
    {
        $task = CallCenterUpload::find($this->uploadId);

        if ($task !== null && ! $task->isFinished()) {
            $this->finish($task, ['failure' => 'Deleting the file stopped part way. The calls removed so far are gone and every figure is still right. Delete the file again to finish.']);
        }
    }

    private function finish(CallCenterUpload $task, array $result): void
    {
        $task->update([
            'status' => isset($result['failure']) ? CallCenterUpload::STATUS_FAILED : CallCenterUpload::STATUS_DONE,
            'result' => $result + ['fileName' => $task->original_name],
            'finished_at' => now(),
        ]);

        // A delete stopped part way keeps the file but not all its calls, so the Call Center page's totals are
        // worked out again. A finished delete removes the file, and the relink that follows does it.
        if (isset($result['failure'])) {
            CampaignTotals::queueRefresh($task->initiative_id);
        }
    }
}
