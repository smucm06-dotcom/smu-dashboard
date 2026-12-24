<?php

namespace App\Http\Controllers\Initiatives\HealthPopulation;

use App\Dashboards\Initiatives\HealthPopulation\ClinicOnWheelsDashboard;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Imports\Initiatives\HealthPopulation\ClinicOnWheelsVisitImport;
use App\Models\Initiative;
use App\Models\Initiatives\HealthPopulation\ClinicOnWheelsVisit;
use App\Support\InitiativeCards\HasCardFigures;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

// Clinic on Wheels (Health & Population): the findings design, with the uploads and the records table at the end of
// the page, as on the other initiative pages.
class ClinicOnWheelsController extends Controller implements HasCardFigures
{
    // Upload, filters and CSV download work the same as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'hep_clinic_on_wheels';

    // Kept in the database but never shown on the page, in a visit's details or in any download: the columns the
    // visit file marks as not used.
    public const HIDDEN = [
        'district_agent',
        'absent_staff_names',
        'satisfied_patients_contacts',
        'unsatisfied_patients_contacts',
        'wrong_emr_entries',
        'additional_remarks',
        'staff_biometric_images',
        'emr_record_images',
        'negative_media_files',
        'positive_media_files',
        'respondent_email',
    ];

    private const DATES = [
        'form_timestamp' => ['type' => 'date', 'excel_format' => 'yyyy-mm-dd hh:mm:ss'],
        'visited_at' => ['type' => 'date', 'csv_format' => 'Y-m-d', 'excel_format' => 'yyyy-mm-dd'],
    ];

    private const NUMBERS = ['patients_asked', 'patients_satisfied'];

    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    // Rows read at a time for a download, so its size doesn't matter.
    private const DOWNLOAD_CHUNK = 500;

    // Sent by the page when only the records table needs refreshing.
    private const RECORDS_HEADER = 'X-Psrp-Records';

    public function show(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $filters = $this->filters($request);
        $table = $this->tableOptions($request);

        $records = [
            'initiative' => $initiative,
            'filters' => $filters,
            'table' => $table,
            'totals' => ['visits' => ClinicOnWheelsVisit::count()],
            'dataChecks' => [],
            'records' => $this->visitRecords($filters, $table)
                ->select(['id', ...array_keys($table['columns'])])
                ->paginate($table['per_page'])
                ->withQueryString()
                ->fragment('psrp-records'),
            'districtRows' => null,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route(
                'initiatives.clinic-on-wheels.export',
                ['initiative' => $initiative] + $request->except(['page', 'per_page'])
            ),
            'hasDistrictTab' => false,
            'searchHint' => 'District, place or vehicle number',
            // Everything shown for a visit when its row is opened (the photo links are on the map).
            'detailFields' => Arr::except(Arr::map($table['columns'], fn ($column) => $column['label']), 'image_links'),
            'detailDateFormat' => 'j M Y',
            'nameColumn' => 'cow_location',
            'untitledVisit' => static fn ($visit) => 'Clinic on Wheels, '.$visit->district,
            'visitLabel' => static fn ($row) => trim(($row->cow_location ?: 'Visit').', '.$row->district, ', '),
            'tableLabel' => 'Clinic on Wheels visits table',
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('initiatives.school_education.psrp_shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        return response()
            ->view('initiatives.health_population.clinic_on_wheels.show', $records + [
                'topbar' => $this->topbar($initiative),
                'files' => $initiative->filesByType(),
            ])
            ->header('Vary', self::RECORDS_HEADER);
    }

    // What the page's figures, filters and map are worked out from. The browser keeps a copy until the data changes.
    public function data(Request $request, Initiative $initiative, ClinicOnWheelsDashboard $dashboard)
    {
        $this->ensureThisInitiative($initiative);

        $headers = [
            'ETag' => '"'.$dashboard->version().'"',
            'Cache-Control' => 'private, no-cache',
            'Vary' => 'Accept-Encoding',
        ];

        if (in_array($headers['ETag'], $request->getETags(), true)) {
            return response('', 304, $headers);
        }

        $json = $dashboard->payload();
        $headers['Content-Type'] = 'application/json';

        if (str_contains((string) $request->header('Accept-Encoding'), 'gzip')) {
            $headers['Content-Encoding'] = 'gzip';
        } else {
            $json = gzdecode($json);
        }

        return response($json, 200, $headers);
    }

    // The place, observation, response and photos of the visits being shown (?ids=1,2,3).
    public function details(Request $request, Initiative $initiative, ClinicOnWheelsDashboard $dashboard): JsonResponse
    {
        $this->ensureThisInitiative($initiative);

        $ids = array_map('intval', array_filter(explode(',', $this->text($request, 'ids')), 'ctype_digit'));

        return response()->json((object) $dashboard->details($ids));
    }

    // The visits whose place has the words searched for on the map (?q=).
    public function places(Request $request, Initiative $initiative, ClinicOnWheelsDashboard $dashboard): JsonResponse
    {
        $this->ensureThisInitiative($initiative);

        $words = mb_substr($this->text($request, 'q'), 0, 100);

        return response()->json(mb_strlen($words) < 2 ? [] : $dashboard->places($words));
    }

    public function export(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $table = $this->tableOptions($request);

        return $this->downloadCsv(
            $this->inChunks($this->visitRecords($this->filters($request), $table), array_keys($table['columns'])),
            $table['columns'],
            'clinic-on-wheels-visits-'.now()->format('Y-m-d').'.csv'
        );
    }

    // The visits of the clinics on the map with the chosen problem or response, as rows of our visit file, with
    // blanks written as the file writes them: "Null".
    public function mapDownload(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        [$sent, $name] = array_map(fn ($value) => is_string($value) ? $value : '', [$request->input('ids'), $request->input('file_name')]);
        $ids = array_map('intval', array_filter(explode(',', $sent), 'ctype_digit'));

        abort_if($ids === [], 404);

        $columns = array_map(fn ($column) => $column + ($column['type'] === 'date' ? [] : ['blank' => 'Null']), self::columns());

        return $this->downloadExcel(
            $this->inChunks(ClinicOnWheelsVisit::query()->whereIntegerInRaw('id', $ids)->orderBy('form_timestamp'), array_keys($columns)),
            $columns,
            'clinic-on-wheels-'.(Str::limit(Str::slug($name), 60, '') ?: 'visits').'-'.now()->format('Y-m-d').'.xlsx'
        );
    }

    public function import(Request $request, Initiative $initiative, ClinicOnWheelsVisitImport $import)
    {
        $this->ensureThisInitiative($initiative);

        return $this->uploadVisits($request, $initiative, $import);
    }

    // The card on the department's page shows this page's banner figures, counted the same way.
    public function cardFigures(Initiative $initiative): array
    {
        return $this->topbar($initiative)['stats'];
    }

    public function cardFiguresVersion(): string
    {
        return app(ClinicOnWheelsDashboard::class)->version();
    }

    // The design's five cards, with the line under each. They show all of Punjab here, and the page's script
    // keeps them in step with its filters.
    private function topbar(Initiative $initiative): array
    {
        $cards = app(ClinicOnWheelsDashboard::class)->headline();

        $labels = [
            'total' => 'Clinics visited',
            // Named as on the other pages, so the department page's card shows it too.
            'visited' => 'SMU visits',
            'issues' => 'Visits with a problem',
            'replied' => 'Department responses',
            'twice' => 'Followed up',
        ];

        $stats = [];
        foreach ($labels as $key => $label) {
            [$value, $info] = $cards[$key];
            $stats[] = ['label' => $label, 'value' => $value, 'info' => $info, 'id' => 'c-'.$key]
                // The design marks this card as the Impact one.
                + ($key === 'twice' ? ['tag' => 'Impact'] : []);
        }

        return [
            'title' => $initiative->name,
            // The design's opening paragraph, shortened to two or three lines.
            'description' => 'A vehicle with a doctor, medicines and test strips that holds a camp in a different union council each day and records every patient electronically (EMR). '
                .'SMU field teams visit each clinic, told apart by its vehicle number, again and again; the problems they find go to the department, which responds.',
            'stats' => $stats,
        ];
    }

    private function ensureThisInitiative(Initiative $initiative): void
    {
        abort_unless($initiative->is_active && $initiative->table_name === self::TABLE, 404);
    }

    // The shown columns of our visit file, under its own headings and in its order, for the records table and the
    // downloads, so a downloaded file can be uploaded again (the hidden columns, not in it, are left as they are).
    private static function columns(): array
    {
        $columns = [];

        foreach (Arr::except(ClinicOnWheelsVisitImport::labels(), self::HIDDEN) as $column => $label) {
            $columns[$column] = ['label' => $label] + (self::DATES[$column] ?? ['type' => in_array($column, self::NUMBERS, true) ? 'number' : 'text']);
        }

        return $columns;
    }

    private function tableOptions(Request $request): array
    {
        $columns = self::columns();
        $sort = $this->text($request, 'sort');
        $perPage = (int) $this->text($request, 'per_page');

        return [
            'tab' => 'visits',
            'columns' => $columns,
            'sort' => array_key_exists($sort, $columns) ? $sort : 'form_timestamp',
            'dir' => $this->text($request, 'dir') === 'desc' ? 'desc' : 'asc',
            'search' => mb_substr($this->text($request, 'search'), 0, 100),
            'check' => '',
            'per_page' => in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 25,
        ];
    }

    // Our visits in the district and dates chosen that match the search, in the order chosen.
    private function visitRecords(array $filters, array $table): Builder
    {
        $search = addcslashes($table['search'], '\\%_');

        return ClinicOnWheelsVisit::query()
            ->when($filters['district'] !== '', fn ($query) => $query->where('district', $filters['district']))
            ->when($filters['from'] !== '', fn ($query) => $query->where('visited_at', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->where('visited_at', '<=', $filters['to']))
            ->when($table['search'] !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('district', 'like', "%{$search}%")
                        ->orWhere('cow_location', 'like', "%{$search}%")
                        ->orWhere('vehicle_number', 'like', "%{$search}%");
                });
            })
            ->orderBy($table['sort'], $table['dir'])
            ->when($table['sort'] !== 'form_timestamp', fn ($query) => $query->orderBy('form_timestamp'));
    }

    // A query's rows in its own order, read a few hundred at a time: first only their ids, then each part in full.
    private function inChunks(Builder $query, array $columns): Generator
    {
        foreach (array_chunk($query->toBase()->pluck('id')->all(), self::DOWNLOAD_CHUNK) as $ids) {
            $rows = ClinicOnWheelsVisit::query()->select(['id', ...$columns])->whereIntegerInRaw('id', $ids)->get()->keyBy('id');

            foreach ($ids as $id) {
                if (isset($rows[$id])) {
                    yield $rows[$id];
                }
            }
        }
    }
}
