<?php

namespace App\Support\Responses\Forms;

use App\Imports\Initiatives\HealthPopulation\FieldHospitalResponseImport;
use App\Models\DepartmentResponseImage;
use App\Models\Initiative;
use App\Models\Initiatives\HealthPopulation\FieldHospitalResponse;
use App\Models\Initiatives\HealthPopulation\FieldHospitalVisit;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

// Field Hospitals: the department replies on the page to one of SMU's visit reports already in its response file.
// It picks the district, then the visit (its date and place), sees SMU's observation and the medicines not
// available, and writes its response, picks the action status and attaches at least one photo. The reply is saved
// on the visit's row (matched by the visit form's Timestamp) and written into the department's latest response file
// (FieldHospitalResponseFileWriter). Submitting again for the same visit updates the reply; new photos are added.
//
// The page has its own window and route for this (FieldHospitalsResponseController); the school search of the
// other pages' form does not apply here.
class FieldHospitalsResponseForm extends ResponseForm
{
    // The action statuses the department can mark, as its response sheet writes them.
    public const STATUSES = ['Fully Actioned', 'Partially Actioned'];

    // Phone numbers in SMU's observation are not shown on the page.
    private const PHONE = '/(?<!\d)(?:\+?92[\s-]?|0)3\d(?:[\s-]{0,2}\d){7,10}(?!\d)/';

    protected function importClass(): string
    {
        return FieldHospitalResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return FieldHospitalVisit::class;
    }

    public function import(): FieldHospitalResponseImport
    {
        $import = parent::import();

        if (! $import instanceof FieldHospitalResponseImport) {
            throw new RuntimeException('The Field Hospitals form needs the Field Hospitals response import.');
        }

        return $import;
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

    public function save(Initiative $initiative, array $values, array $images, User $user): array
    {
        throw new RuntimeException('Field Hospitals replies are submitted with their own form.');
    }

    // The districts with a visit report in the response file, in name order.
    public function districts(): array
    {
        return FieldHospitalResponse::query()->toBase()
            ->whereNotNull('district')
            ->distinct()
            ->orderBy('district')
            ->pluck('district')
            ->map(fn ($district) => (string) $district)
            ->all();
    }

    // The district's visit reports in the response file, latest visit first: the visit's Timestamp (its key), date
    // and place, SMU's observation, the medicines not available, and the department's reply so far.
    public function reportsOf(string $district): array
    {
        $rows = FieldHospitalResponse::query()->toBase()
            ->leftJoin('hep_field_hospitals as visit', 'visit.form_timestamp', '=', 'hep_field_hospitals_responses.visit_timestamp')
            ->where('hep_field_hospitals_responses.district', $district)
            ->orderByDesc('visit.visited_at')
            ->orderByDesc('hep_field_hospitals_responses.visit_timestamp')
            ->get([
                'hep_field_hospitals_responses.id',
                'hep_field_hospitals_responses.visit_timestamp',
                'hep_field_hospitals_responses.location_vehicle',
                'hep_field_hospitals_responses.observations',
                'hep_field_hospitals_responses.unavailable_medicines',
                'hep_field_hospitals_responses.department_response',
                'hep_field_hospitals_responses.action_status',
                'visit.visited_at',
                'visit.uc_and_location',
            ]);

        $photos = DepartmentResponseImage::query()->toBase()
            ->where('response_table', (new FieldHospitalResponse)->getTable())
            ->whereIn('response_id', $rows->pluck('id'))
            ->selectRaw('response_id, COUNT(*) AS n')
            ->groupBy('response_id')
            ->pluck('n', 'response_id');

        return $rows->map(function ($row) use ($photos) {
            $status = self::shown($row->action_status) ?? '';
            // A reply counts once it is marked fully or partly actioned; the sheet writes "No Response" in both
            // columns until then.
            $answered = preg_match('/^\s*(fully|partial)/i', $status) === 1;

            return [
                't' => substr((string) $row->visit_timestamp, 0, 19),
                'dt' => $row->visited_at === null ? null : substr((string) $row->visited_at, 0, 10),
                'loc' => self::shown($row->uc_and_location) ?? self::shown($row->location_vehicle) ?? '',
                'lv' => self::shown($row->location_vehicle) ?? '',
                'o' => (string) preg_replace(self::PHONE, '[number removed]', self::shown($row->observations) ?? ''),
                'm' => self::shown($row->unavailable_medicines) ?? '',
                // The action status as the sheet has it now, and the reply so far once there is one.
                'now' => $status,
                'x' => $answered ? self::shown($row->department_response) ?? '' : '',
                's' => $answered ? $status : '',
                'ph' => (int) ($photos[$row->id] ?? 0),
            ];
        })->all();
    }

    // The reply saved for this visit report, or null if the response file has no row for it.
    public function reply(string $timestamp): ?object
    {
        return FieldHospitalResponse::query()->toBase()->where(FieldHospitalResponseImport::KEY, $timestamp)->orderBy('id')->first();
    }

    public function photoCount(int $replyId): int
    {
        return DepartmentResponseImage::query()
            ->where('response_table', $this->replyTable())
            ->where('response_id', $replyId)
            ->count();
    }

    // Saves the reply with its photos and writes it into the latest response file, all or nothing. Returns
    // ['reply' => the saved row, 'images' => count, 'file' => the file's name].
    public function saveReply(Initiative $initiative, string $timestamp, string $response, string $status, array $images, User $user): array
    {
        $writer = new FieldHospitalResponseFileWriter;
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
            DB::transaction(function () use ($initiative, $timestamp, $response, $status, $images, $user, $writer, &$stored, &$file, &$saved) {
                $table = FieldHospitalResponse::query()->toBase();
                $reply = $this->reply($timestamp) ?? throw new RuntimeException('Unknown visit report.');

                (clone $table)->where('id', $reply->id)->update([
                    'department_response' => $response,
                    'action_status' => $status,
                    'submitted_by' => $user->id,
                    'updated_at' => now(),
                ]);

                $position = (int) DepartmentResponseImage::query()
                    ->where('response_table', $this->replyTable())
                    ->where('response_id', $reply->id)
                    ->max('position');

                foreach ($images as $image) {
                    $path = ResponseImageFile::store($image, DepartmentResponseImage::FOLDER.'/'.$initiative->id);
                    $stored[] = $path;

                    DepartmentResponseImage::create([
                        'initiative_id' => $initiative->id,
                        'response_table' => $this->replyTable(),
                        'response_id' => $reply->id,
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
                    ->where('response_id', $reply->id)
                    ->orderBy('position')
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn ($imageId) => route('initiatives.responses.image', [$initiative, $imageId]))
                    ->all();

                $saved = (clone $table)->where('id', $reply->id)->first();
                $file = $writer->writeReply($initiative, $this, $saved, $urls, $user);
                (clone $table)->where('id', $reply->id)->update(['initiative_file_id' => $file->id]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored);
            $writer->restore();

            throw $e;
        } finally {
            $lock->release();
        }

        return ['reply' => $saved, 'images' => count($images), 'file' => $file->original_name];
    }

    // A value as written, or null when the cell is empty or says "Null", the files' word for an empty cell.
    private static function shown(?string $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' || strcasecmp($text, 'null') === 0 ? null : $text;
    }
}
