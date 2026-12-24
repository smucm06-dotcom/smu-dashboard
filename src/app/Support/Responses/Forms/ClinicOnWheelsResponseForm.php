<?php

namespace App\Support\Responses\Forms;

use App\Dashboards\Initiatives\HealthPopulation\ClinicOnWheelsDashboard;
use App\Imports\Initiatives\HealthPopulation\ClinicOnWheelsResponseImport;
use App\Models\Initiative;
use App\Models\Initiatives\HealthPopulation\ClinicOnWheelsResponse;
use App\Models\Initiatives\HealthPopulation\ClinicOnWheelsVisit;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

// Clinic on Wheels: the department replies on the page to one of SMU's visit reports already in its response file.
// It picks the district, then the visit (its date and place), sees SMU's observation, and writes its response, picks
// the action status and attaches at least one evidence PDF. The reply is saved on the visit's row (matched by the
// visit form's Timestamp and district) and written into the department's latest response file (ClinicOnWheelsResponseFileWriter).
// Submitting again for the same visit updates the reply; new PDFs are added.
//
// The page has its own window and route for this (ClinicOnWheelsResponseController); the school search of the other
// pages' form does not apply here.
class ClinicOnWheelsResponseForm extends ResponseForm
{
    // The action statuses the department can mark, as its response sheet writes them.
    public const STATUSES = ['Full Action Taken', 'Partial Action Taken'];

    protected function importClass(): string
    {
        return ClinicOnWheelsResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return ClinicOnWheelsVisit::class;
    }

    // The other pages' school search finds nothing here, so their form's route refuses a reply.
    public function searchSchools(string $term, int $limit = 15): array
    {
        return [];
    }

    public function findSchool(string $emis): ?array
    {
        return null;
    }

    public function save(Initiative $initiative, array $values, array $documents, User $user): array
    {
        throw new RuntimeException('Clinic on Wheels replies are submitted with their own form.');
    }

    // The districts with a visit report in the response file, in name order.
    public function districts(): array
    {
        return ClinicOnWheelsResponse::query()->toBase()
            ->distinct()
            ->orderBy('district')
            ->pluck('district')
            ->map(fn ($district) => (string) $district)
            ->all();
    }

    // The district's visit reports in the response file, latest visit first, for the window's list: the visit's
    // Timestamp (its key in the district), date and place, and whether it is answered (F or P), has no issue (I) or waits (N).
    public function reportsOf(string $district): array
    {
        return $this->rows()
            ->where('reply.district', $district)
            ->orderByDesc('visit.visited_at')
            ->orderByDesc('reply.visit_timestamp')
            ->get(['reply.visit_timestamp', 'reply.location_vehicle', 'reply.action_status', 'visit.visited_at', 'visit.cow_location'])
            ->map(fn ($row) => [
                't' => substr((string) $row->visit_timestamp, 0, 19),
                'dt' => $row->visited_at === null ? null : substr((string) $row->visited_at, 0, 10),
                'loc' => ClinicOnWheelsDashboard::written($row->cow_location) ?? ClinicOnWheelsDashboard::written($row->location_vehicle) ?? '',
                's' => ClinicOnWheelsDashboard::status($row->action_status),
            ])
            ->all();
    }

    // One visit report as the window shows it: the place and vehicle, SMU's observation, the action status as the
    // sheet has it, and the reply so far, once there is one. Null if the response file has no row for the visit.
    public function report(string $district, string $timestamp): ?array
    {
        $row = $this->reply($district, $timestamp);

        if ($row === null) {
            return null;
        }

        $answered = in_array(ClinicOnWheelsDashboard::status($row->action_status), ['F', 'P'], true);
        $status = ClinicOnWheelsDashboard::written($row->action_status) ?? '';

        return [
            'lv' => ClinicOnWheelsDashboard::written($row->location_vehicle) ?? '',
            'o' => ClinicOnWheelsDashboard::masked(ClinicOnWheelsDashboard::written($row->observations) ?? ''),
            'now' => $status,
            'x' => $answered ? ClinicOnWheelsDashboard::written($row->department_response) ?? '' : '',
            's' => $answered ? $status : '',
            'pd' => $this->pdfCount((int) $row->id),
        ];
    }

    // The reply saved for this visit report, or null if the response file has no row for it.
    public function reply(string $district, string $timestamp): ?object
    {
        return ClinicOnWheelsResponse::query()->toBase()
            ->where(ClinicOnWheelsResponseImport::KEY, $timestamp)
            ->where('district', $district)
            ->first();
    }

    public function pdfCount(int $replyId): int
    {
        return ResponseEvidence::of($this->replyTable())->where('response_id', $replyId)->count();
    }

    // Saves the reply with its evidence PDFs and writes it into the latest response file, all or nothing. Returns
    // ['reply' => the saved row, 'documents' => count, 'file' => the file's name].
    public function saveReply(Initiative $initiative, string $district, string $timestamp, string $response, string $status, array $documents, User $user): array
    {
        $writer = new ClinicOnWheelsResponseFileWriter;
        $stored = [];
        $file = null;
        $saved = null;

        // The same lock as a response file upload (ResponseFileUpload), so the two can't change the same reply.
        $lock = Cache::lock('initiative-responses:'.$initiative->id, 120);

        try {
            $lock->block(30);
        } catch (LockTimeoutException) {
            throw new RuntimeException('busy');
        }

        try {
            DB::transaction(function () use ($initiative, $district, $timestamp, $response, $status, $documents, $user, $writer, &$stored, &$file, &$saved) {
                $reply = $this->reply($district, $timestamp) ?? throw new RuntimeException('Unknown visit report.');
                $row = ClinicOnWheelsResponse::query()->toBase()->where('id', $reply->id);

                (clone $row)->update([
                    'department_response' => $response,
                    'action_status' => $status,
                    'submitted_by' => $user->id,
                    'updated_at' => now(),
                ]);

                ResponseEvidence::add($initiative, $this->replyTable(), (int) $reply->id, null, $documents, $user, $stored);

                // The reply also goes into the department's latest response file, with links to all its evidence PDFs.
                $documentUrls = ResponseEvidence::urls($initiative, ResponseEvidence::of($this->replyTable())
                    ->where('response_id', $reply->id)->orderBy('position')->orderBy('id')->pluck('id'));

                $saved = (clone $row)->first();
                $file = $writer->writeReply($initiative, $this, $saved, $documentUrls, $user);
                (clone $row)->update(['initiative_file_id' => $file->id]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored);
            $writer->restore();

            throw $e;
        } finally {
            $lock->release();
        }

        return ['reply' => $saved, 'documents' => count($documents), 'file' => $file->original_name];
    }

    // The response file's rows with the visits they answer.
    private function rows()
    {
        return ClinicOnWheelsResponse::query()->toBase()
            ->from((new ClinicOnWheelsResponse)->getTable().' as reply')
            ->leftJoin((new ClinicOnWheelsVisit)->getTable().' as visit', fn ($join) => $join
                ->on('visit.form_timestamp', '=', 'reply.visit_timestamp')
                ->on('visit.district', '=', 'reply.district'));
    }
}
