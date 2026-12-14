<?php

namespace App\Http\Controllers\Initiatives\SchoolEducation;

use App\Dashboards\Initiatives\SchoolEducation\MissingFacilitiesDashboard;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Imports\Initiatives\SchoolEducation\MissingFacilityVisitImport;
use App\Models\Initiative;
use App\Models\Initiatives\SchoolEducation\MissingFacilityVisit;
use App\Support\InitiativeCards\HasCardFigures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Provision of Missing Facilities to Government Schools: the findings design, with the uploads and the records
// table at the end of the page, as on the other initiative pages. There is no department response file yet, so the
// page has the visit and department sheet uploads only.
class MissingFacilitiesController extends Controller implements HasCardFigures
{
    // Upload, filters and CSV download work the same as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'missing_facilities';

    private const SCHOOLS = 'missing_facilities_schools';

    // Every column of our visit file, in its order. The headings are the visit import's labels, so the CSV
    // download can be uploaded again.
    private const VISIT_COLUMNS = [
        'source_sr' => ['label' => 'Sr', 'type' => 'number'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'emis_code' => ['label' => 'EMIS', 'type' => 'code'],
        'school_name' => ['label' => 'School name', 'type' => 'text'],
        // Shown in full; a number format would round them.
        'latitude' => ['label' => 'Latitude', 'type' => 'text'],
        'longitude' => ['label' => 'Longitude', 'type' => 'text'],
        'total_enrolled_students' => ['label' => 'Students enrolled', 'type' => 'number'],
        'total_present_students' => ['label' => 'Students present', 'type' => 'number'],
        'total_teachers' => ['label' => 'Teachers', 'type' => 'number'],
        'total_present_teachers' => ['label' => 'Teachers present', 'type' => 'number'],
        'total_nonteaching_staff' => ['label' => 'Non-teaching staff', 'type' => 'number'],
        'total_present_nonteaching_staff' => ['label' => 'Non-teaching staff present', 'type' => 'number'],
        'total_classrooms' => ['label' => 'Classrooms', 'type' => 'number'],
        'classroom_condition' => ['label' => 'Classroom condition', 'type' => 'text'],
        'total_washrooms' => ['label' => 'Washrooms', 'type' => 'number'],
        'required_facility' => ['label' => 'Facility checked', 'type' => 'text'],
        'total_approved_washrooms' => ['label' => 'Washrooms approved', 'type' => 'number'],
        'total_constructed_washrooms' => ['label' => 'Washrooms constructed', 'type' => 'number'],
        'total_under_construction_washrooms' => ['label' => 'Washrooms under construction', 'type' => 'number'],
        'additional_washrooms_construction_started' => ['label' => 'Washroom work started', 'type' => 'text'],
        'washrooms_not_started_issue' => ['label' => 'Why washroom work not started', 'type' => 'text'],
        // As the visit file shows them: 2026-05-12.
        'new_washrooms_construction_date' => ['label' => 'Washroom work start date', 'type' => 'text'],
        'washrooms_construction_stage' => ['label' => 'Washroom stage of work', 'type' => 'text'],
        'new_washrooms_facilities_available' => ['label' => 'Facilities in new washrooms', 'type' => 'text'],
        'washrooms_cleanliness' => ['label' => 'Washroom cleanliness', 'type' => 'text'],
        'approved_boundary_wall_length' => ['label' => 'Approved wall length', 'type' => 'number'],
        'boundary_wall_construction_started' => ['label' => 'Wall work started', 'type' => 'text'],
        'boundary_wall_not_started_issue' => ['label' => 'Why wall work not started', 'type' => 'text'],
        'boundary_wall_construction_date' => ['label' => 'Wall work start date', 'type' => 'text'],
        'boundary_wall_construction_stage' => ['label' => 'Wall stage of work', 'type' => 'text'],
        'boundary_wall_condition' => ['label' => 'Boundary wall condition', 'type' => 'text'],
        'work_in_progress' => ['label' => 'Work in progress', 'type' => 'text'],
        'official_visit_frequency' => ['label' => 'Official inspections', 'type' => 'text'],
        'work_as_per_timeline' => ['label' => 'Work as per timeline', 'type' => 'text'],
        'school_cleanliness' => ['label' => 'School cleanliness', 'type' => 'text'],
        'clean_drinking_water_available' => ['label' => 'Clean drinking water', 'type' => 'text'],
        'construction_standard_satisfactory' => ['label' => 'Construction up to standard', 'type' => 'text'],
        'image_links' => ['label' => 'Photo links', 'type' => 'text'],
        'visited_at' => ['label' => 'Visit date', 'type' => 'date', 'csv_format' => 'Y-m-d'],
    ];

    // Everything recorded for a visit, shown when its row is opened.
    private const VISIT_DETAILS = [
        'school_name' => 'School name',
        'emis_code' => 'EMIS code',
        'district' => 'District',
        'visited_at' => 'Visit date',
        'source_sr' => 'Sr in the visit file',
        'required_facility' => 'Facility checked',
        'total_enrolled_students' => 'Students enrolled',
        'total_present_students' => 'Students present',
        'total_teachers' => 'Teachers',
        'total_present_teachers' => 'Teachers present',
        'total_nonteaching_staff' => 'Non-teaching staff',
        'total_present_nonteaching_staff' => 'Non-teaching staff present',
        'total_classrooms' => 'Classrooms',
        'classroom_condition' => 'Classroom condition',
        'total_washrooms' => 'Washrooms',
        'total_approved_washrooms' => 'Washrooms approved',
        'total_constructed_washrooms' => 'Washrooms constructed',
        'total_under_construction_washrooms' => 'Washrooms under construction',
        'additional_washrooms_construction_started' => 'Washroom work started',
        'washrooms_not_started_issue' => 'Why washroom work not started',
        'new_washrooms_construction_date' => 'Washroom work start date',
        'washrooms_construction_stage' => 'Washroom stage of work',
        'new_washrooms_facilities_available' => 'Facilities in new washrooms',
        'washrooms_cleanliness' => 'Washroom cleanliness',
        'approved_boundary_wall_length' => 'Approved wall length',
        'boundary_wall_construction_started' => 'Wall work started',
        'boundary_wall_not_started_issue' => 'Why wall work not started',
        'boundary_wall_construction_date' => 'Wall work start date',
        'boundary_wall_construction_stage' => 'Wall stage of work',
        'boundary_wall_condition' => 'Boundary wall condition',
        'work_in_progress' => 'Work in progress',
        'official_visit_frequency' => 'Official inspections',
        'work_as_per_timeline' => 'Work as per timeline',
        'school_cleanliness' => 'School cleanliness',
        'clean_drinking_water_available' => 'Clean drinking water',
        'construction_standard_satisfactory' => 'Construction up to standard',
        'image_links' => 'Photo links',
        'latitude' => 'Latitude',
        'longitude' => 'Longitude',
    ];

    // Every column of our visit file, under its own headings, in its order and with its formats, for the map's
    // download. Blanks are written as the file writes them: "Null".
    private const FILE_COLUMNS = [
        'source_sr' => ['label' => 'sr_no', 'type' => 'number', 'blank' => 'Null'],
        'district' => ['label' => 'district', 'type' => 'text', 'blank' => 'Null'],
        'emis_code' => ['label' => 'emis_code', 'type' => 'number'],
        'school_name' => ['label' => 'school_name', 'type' => 'text', 'blank' => 'Null'],
        'latitude' => ['label' => 'latitude', 'type' => 'number', 'blank' => 'Null'],
        'longitude' => ['label' => 'longitude', 'type' => 'number', 'blank' => 'Null'],
        'total_enrolled_students' => ['label' => 'total_enrolled_students', 'type' => 'number', 'blank' => 'Null'],
        'total_present_students' => ['label' => 'total_present_students', 'type' => 'number', 'blank' => 'Null'],
        'total_teachers' => ['label' => 'total_teachers', 'type' => 'number', 'blank' => 'Null'],
        'total_present_teachers' => ['label' => 'total_present_teachers', 'type' => 'number', 'blank' => 'Null'],
        'total_nonteaching_staff' => ['label' => 'total_nonteaching_staff', 'type' => 'number', 'blank' => 'Null'],
        'total_present_nonteaching_staff' => ['label' => 'total_present_nonteaching_staff', 'type' => 'number', 'blank' => 'Null'],
        'total_classrooms' => ['label' => 'total_classrooms', 'type' => 'number', 'blank' => 'Null'],
        'classroom_condition' => ['label' => 'classroom_condition', 'type' => 'text', 'blank' => 'Null'],
        'total_washrooms' => ['label' => 'total_washrooms', 'type' => 'number', 'blank' => 'Null'],
        'required_facility' => ['label' => 'required_facility', 'type' => 'text', 'blank' => 'Null'],
        'total_approved_washrooms' => ['label' => 'total_approved_washrooms', 'type' => 'number', 'blank' => 'Null'],
        'total_constructed_washrooms' => ['label' => 'total_constructed_washrooms', 'type' => 'number', 'blank' => 'Null'],
        'total_under_construction_washrooms' => ['label' => 'total_under_construction_washrooms', 'type' => 'number', 'blank' => 'Null'],
        'additional_washrooms_construction_started' => ['label' => 'additional_washrooms_construction_started', 'type' => 'text', 'blank' => 'Null'],
        'washrooms_not_started_issue' => ['label' => 'washrooms_not_started_issue', 'type' => 'text', 'blank' => 'Null'],
        'new_washrooms_construction_date' => ['label' => 'new_washrooms_construction_date', 'type' => 'date', 'excel_format' => 'yyyy-mm-dd', 'blank' => 'Null'],
        'washrooms_construction_stage' => ['label' => 'washrooms_construction_stage', 'type' => 'text', 'blank' => 'Null'],
        'new_washrooms_facilities_available' => ['label' => 'new_washrooms_facilities_available', 'type' => 'text', 'blank' => 'Null'],
        'washrooms_cleanliness' => ['label' => 'washrooms_cleanliness', 'type' => 'text', 'blank' => 'Null'],
        'approved_boundary_wall_length' => ['label' => 'approved_boundary_wall_length', 'type' => 'number', 'blank' => 'Null'],
        'boundary_wall_construction_started' => ['label' => 'boundary_wall_construction_started', 'type' => 'text', 'blank' => 'Null'],
        'boundary_wall_not_started_issue' => ['label' => 'boundary_wall_not_started_issue', 'type' => 'text', 'blank' => 'Null'],
        'boundary_wall_construction_date' => ['label' => 'boundary_wall_construction_date', 'type' => 'date', 'excel_format' => 'yyyy-mm-dd', 'blank' => 'Null'],
        'boundary_wall_construction_stage' => ['label' => 'boundary_wall_construction_stage', 'type' => 'text', 'blank' => 'Null'],
        'boundary_wall_condition' => ['label' => 'boundary_wall_condition', 'type' => 'text', 'blank' => 'Null'],
        'work_in_progress' => ['label' => 'work_in_progress', 'type' => 'text', 'blank' => 'Null'],
        'official_visit_frequency' => ['label' => 'official_visit_frequency', 'type' => 'text', 'blank' => 'Null'],
        'work_as_per_timeline' => ['label' => 'work_as_per_timeline', 'type' => 'text', 'blank' => 'Null'],
        'school_cleanliness' => ['label' => 'school_cleanliness', 'type' => 'text', 'blank' => 'Null'],
        'clean_drinking_water_available' => ['label' => 'clean_drinking_water_available', 'type' => 'text', 'blank' => 'Null'],
        'construction_standard_satisfactory' => ['label' => 'construction_standard_satisfactory', 'type' => 'text', 'blank' => 'Null'],
        'image_links' => ['label' => 'image_links', 'type' => 'text', 'blank' => 'Null'],
        'visited_at' => ['label' => 'visit_date', 'type' => 'date', 'excel_format' => 'yyyy-mm-dd'],
    ];

    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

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
            'totals' => ['visits' => MissingFacilityVisit::count()],
            'dataChecks' => $this->dataCheckCounts($filters),
            'records' => $this->visitRecords($filters, $table)
                ->paginate($table['per_page'])
                ->withQueryString()
                ->fragment('psrp-records'),
            'districtRows' => null,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route(
                'initiatives.missing-facilities.export',
                ['initiative' => $initiative] + $request->except(['page', 'per_page'])
            ),
            'hasDistrictTab' => false,
            'searchHint' => 'EMIS, school or district',
            'detailFields' => self::VISIT_DETAILS,
            'detailDateFormat' => 'j M Y',
            'nameColumn' => 'school_name',
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('initiatives.school_education.psrp_shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        // The controller is called with the request and initiative only, so the dashboard is made here.
        return response()
            ->view('initiatives.school_education.missing_facilities.show', $records + [
                'topbar' => $this->topbar($initiative, app(MissingFacilitiesDashboard::class)),
                'files' => $initiative->filesByType(),
            ])
            ->header('Vary', self::RECORDS_HEADER);
    }

    // Everything the page's figures, map and tables are worked out from.
    public function data(Request $request, Initiative $initiative, MissingFacilitiesDashboard $dashboard)
    {
        $this->ensureThisInitiative($initiative);

        return $this->dashboardData($request, $dashboard);
    }

    public function export(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $table = $this->tableOptions($request);

        return $this->downloadCsv(
            $this->visitRecords($this->filters($request), $table)->cursor(),
            $table['columns'],
            'missing-facilities-visits-'.now()->format('Y-m-d').'.csv'
        );
    }

    // The schools on the map for the chosen finding or stage, as rows of our visit file.
    public function mapDownload(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        return $this->downloadMapSchools($request, MissingFacilityVisit::class, self::FILE_COLUMNS, 'missing-facilities');
    }

    public function import(Request $request, Initiative $initiative, MissingFacilityVisitImport $import)
    {
        $this->ensureThisInitiative($initiative);

        return $this->uploadVisits($request, $initiative, $import);
    }

    // The card on the department's page shows this page's banner figures, counted the same way.
    public function cardFigures(Initiative $initiative): array
    {
        return $this->topbar($initiative, app(MissingFacilitiesDashboard::class))['stats'];
    }

    public function cardFiguresVersion(): string
    {
        return app(MissingFacilitiesDashboard::class)->version();
    }

    // The design's four cards, with the line under each. They show all of Punjab here, and the page's script
    // keeps them in step with its filters.
    private function topbar(Initiative $initiative, MissingFacilitiesDashboard $dashboard): array
    {
        $cards = $dashboard->headline($dashboard->data());

        $labels = [
            'total' => 'Total schools',
            'visited' => 'Visited by SMU',
            'photos' => 'Photos from the visits',
            'replied' => 'Department response',
        ];

        $stats = [];
        foreach ($labels as $key => $label) {
            [$value, $info] = $cards[$key];
            $stats[] = ['label' => $label, 'value' => $value, 'info' => $info, 'id' => 'c-'.$key];
        }

        return [
            'title' => $initiative->name,
            // The design's opening paragraph.
            'description' => 'Government schools that had no boundary wall, or too few washrooms, are given the missing facility. '
                .'The department\'s sheet lists each school, the facility it needs and how much work the department says has started. '
                .'SMU field teams visited these schools to check the work on the ground: how far construction has got, whether labourers were at work, '
                .'whether the work is on time and of a good standard. Every visit has photos.',
            'stats' => $stats,
        ];
    }

    private function ensureThisInitiative(Initiative $initiative): void
    {
        abort_unless($initiative->is_active && $initiative->table_name === self::TABLE, 404);
    }

    private function tableOptions(Request $request): array
    {
        $sort = $this->text($request, 'sort');
        $check = $this->text($request, 'check');
        $perPage = (int) $this->text($request, 'per_page');

        return [
            'tab' => 'visits',
            'columns' => self::VISIT_COLUMNS,
            'sort' => array_key_exists($sort, self::VISIT_COLUMNS) ? $sort : array_key_first(self::VISIT_COLUMNS),
            'dir' => $this->text($request, 'dir') === 'desc' ? 'desc' : 'asc',
            'search' => mb_substr($this->text($request, 'search'), 0, 100),
            'check' => array_key_exists($check, $this->dataChecks()) ? $check : '',
            'per_page' => in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 25,
        ];
    }

    // Visits worth double-checking before their figures are relied on: the checks the design's "About the data"
    // lists, and work start dates later than the visit.
    private function dataChecks(): array
    {
        $visits = self::TABLE;
        $schools = self::SCHOOLS;
        // The facility checked, as the page takes it (MissingFacilitiesDashboard::visit): the form's; where the form
        // names neither, the sheet's; where the sheet lists both or none, the one the form has answers for, else
        // the wall.
        $only = fn (string $column, string $is, string $not) => "({$column} LIKE '%{$is}%' AND {$column} NOT LIKE '%{$not}%')";
        $washroomAnswers = "({$visits}.washrooms_construction_stage IS NOT NULL OR {$visits}.additional_washrooms_construction_started IS NOT NULL)";
        $wallAnswers = "({$visits}.boundary_wall_construction_stage IS NOT NULL OR {$visits}.boundary_wall_construction_started IS NOT NULL)";
        $washrooms = '('.$only("{$visits}.required_facility", 'washroom', 'wall')
            .' OR (NOT '.$only("COALESCE({$visits}.required_facility, '')", 'wall', 'washroom')
            .' AND ('.$only("{$schools}.required_facility", 'washroom', 'wall')
            .' OR (NOT '.$only("COALESCE({$schools}.required_facility, '')", 'wall', 'washroom')." AND {$washroomAnswers} AND NOT {$wallAnswers}))))";
        $stage = "CASE WHEN {$washrooms} THEN {$visits}.washrooms_construction_stage ELSE {$visits}.boundary_wall_construction_stage END";
        $started = "CASE WHEN {$washrooms} THEN {$visits}.additional_washrooms_construction_started ELSE {$visits}.boundary_wall_construction_started END";

        return [
            'not_in_list' => [
                'label' => 'Not in the department\'s sheet',
                'rule' => "{$schools}.id IS NULL",
            ],
            'district_differs' => [
                'label' => 'District differs from the department\'s sheet',
                'rule' => "{$schools}.id IS NOT NULL AND {$visits}.district IS NOT NULL AND {$schools}.district IS NOT NULL AND {$visits}.district <> {$schools}.district",
            ],
            'no_facility' => [
                'label' => 'No facility marked (taken from the sheet)',
                'rule' => "{$visits}.required_facility IS NULL",
            ],
            'started_not_started_stage' => [
                'label' => 'Marked started, stage "not started"',
                'rule' => "{$started} LIKE 'Yes%' AND {$stage} LIKE '%not started%'",
            ],
            'not_started_later_stage' => [
                'label' => 'Marked not started, with a later stage',
                'rule' => "{$started} LIKE 'No%' AND {$stage} IS NOT NULL AND {$stage} NOT LIKE '%not started%'",
            ],
            'no_stage' => [
                'label' => 'No stage of work recorded',
                'rule' => "{$stage} IS NULL",
            ],
            'both_listed' => [
                'label' => 'Sheet lists both facilities, one checked',
                'rule' => "{$schools}.required_facility LIKE '%wall%' AND {$schools}.required_facility LIKE '%washroom%'",
            ],
            'not_listed' => [
                'label' => 'Facility checked is not on the sheet',
                'rule' => "{$schools}.required_facility IS NOT NULL AND (({$visits}.required_facility LIKE '%washroom%' AND {$schools}.required_facility NOT LIKE '%washroom%')"
                    ." OR ({$visits}.required_facility LIKE '%wall%' AND {$schools}.required_facility NOT LIKE '%wall%'))",
            ],
            'washrooms_differ' => [
                'label' => 'Washrooms approved differs from the sheet',
                'rule' => "{$visits}.total_approved_washrooms IS NOT NULL AND {$schools}.total_approved_toilets IS NOT NULL AND {$visits}.total_approved_washrooms <> {$schools}.total_approved_toilets",
            ],
            'no_gps' => [
                'label' => 'No GPS reading (placed at the sheet\'s location)',
                'rule' => "{$visits}.latitude IS NULL OR {$visits}.longitude IS NULL",
            ],
            'start_after_visit' => [
                'label' => 'Work start date after the visit',
                'rule' => "{$visits}.new_washrooms_construction_date > {$visits}.visited_at OR {$visits}.boundary_wall_construction_date > {$visits}.visited_at",
            ],
        ];
    }

    // Our visits, joined to the department's sheet to tell which schools are on it. A district is chosen as the
    // findings show it: the school's district on the sheet, and the visit's own district for a school not on it.
    private function visits(array $filters): Builder
    {
        return MissingFacilityVisit::query()
            ->leftJoin(self::SCHOOLS, self::SCHOOLS.'.emis_code', '=', self::TABLE.'.emis_code')
            ->select(self::TABLE.'.*')
            ->when($filters['district'] !== '', fn ($query) => $query->whereRaw(
                'COALESCE('.self::SCHOOLS.'.district, '.self::TABLE.'.district) = ?',
                [$filters['district']]
            ))
            ->when($filters['from'] !== '', fn ($query) => $query->where(self::TABLE.'.visited_at', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->where(self::TABLE.'.visited_at', '<=', $filters['to']));
    }

    private function dataCheckCounts(array $filters): array
    {
        $checks = $this->dataChecks();
        $totals = collect($checks)
            ->map(fn ($check, $key) => "SUM(CASE WHEN ({$check['rule']}) THEN 1 ELSE 0 END) AS {$key}")
            ->implode(', ');

        // Only the counts, in place of the visit columns.
        $counts = $this->visits($filters)->toBase()->select(DB::raw($totals))->first();

        return collect($checks)
            ->map(fn ($check, $key) => ['label' => $check['label'], 'count' => (int) $counts->{$key}])
            ->all();
    }

    private function visitRecords(array $filters, array $table): Builder
    {
        $search = addcslashes($table['search'], '\\%_');

        return $this->visits($filters)
            ->when($table['search'] !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where(self::TABLE.'.emis_code', 'like', "%{$search}%")
                        ->orWhere(self::TABLE.'.district', 'like', "%{$search}%")
                        ->orWhere(self::TABLE.'.school_name', 'like', "%{$search}%");
                });
            })
            ->when(
                $table['check'] !== '',
                fn ($query) => $query->whereRaw('('.$this->dataChecks()[$table['check']]['rule'].')')
            )
            ->orderBy(self::TABLE.'.'.$table['sort'], $table['dir'])
            ->orderBy(self::TABLE.'.id');
    }
}
