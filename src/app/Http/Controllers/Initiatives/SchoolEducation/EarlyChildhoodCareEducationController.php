<?php

namespace App\Http\Controllers\Initiatives\SchoolEducation;

use App\Dashboards\Initiatives\SchoolEducation\EcceDashboard;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Imports\Initiatives\SchoolEducation\EcceVisitImport;
use App\Imports\Initiatives\SchoolEducation\PunjabNewDistricts;
use App\Models\Initiative;
use App\Models\Initiatives\SchoolEducation\EcceSchool;
use App\Models\Initiatives\SchoolEducation\EcceVisit;
use App\Support\InitiativeCards\HasCardFigures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Early Childhood Care and Education (ECCE): the findings design, with the uploads and the records table at the
// end of the page, as on the other initiative pages.
class EarlyChildhoodCareEducationController extends Controller implements HasCardFigures
{
    // Upload, filters and CSV download work the same as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'early_childhood_care_education';

    private const SCHOOLS = 'early_childhood_care_education_schools';

    // Every column of our visit file, in its order. The headings are the visit import's labels, so the CSV
    // download can be uploaded again. The table shows the visit's date; the CSV keeps its time too.
    private const VISIT_COLUMNS = [
        'visited_at' => ['label' => 'Visit date and time', 'type' => 'date'],
        'district_agent' => ['label' => 'District agent', 'type' => 'text'],
        'email' => ['label' => 'Email', 'type' => 'text'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'emis_code' => ['label' => 'EMIS', 'type' => 'code'],
        'school_name' => ['label' => 'School name', 'type' => 'text'],
        // Shown in full; a number format would round them.
        'latitude' => ['label' => 'Latitude', 'type' => 'text'],
        'longitude' => ['label' => 'Longitude', 'type' => 'text'],
        'ecce_classroom_functional' => ['label' => 'ECCE classroom functional', 'type' => 'text'],
        'students_registered_as_school' => ['label' => 'Students registered in the school', 'type' => 'number'],
        'students_registered_as_ecce' => ['label' => 'Students registered in ECCE', 'type' => 'number'],
        'number_of_students_absent_ecce' => ['label' => 'ECCE students absent', 'type' => 'number'],
        'total_teachers_in_school' => ['label' => 'Teachers in the school', 'type' => 'number'],
        'number_of_ecce_teachers_assigned' => ['label' => 'ECCE teachers assigned', 'type' => 'number'],
        'number_of_ecce_teachers_absent' => ['label' => 'ECCE teachers absent', 'type' => 'number'],
        'classroom_cleanliness' => ['label' => 'Classroom cleanliness', 'type' => 'text'],
        'furniture_available' => ['label' => 'Furniture available', 'type' => 'boolean', 'bad' => false],
        'total_desks' => ['label' => 'Desks', 'type' => 'number'],
        'total_chairs' => ['label' => 'Chairs', 'type' => 'number'],
        'total_tables' => ['label' => 'Tables', 'type' => 'number'],
        'total_air_fans' => ['label' => 'Air fans', 'type' => 'number'],
        'stationery_available' => ['label' => 'Stationery available', 'type' => 'boolean', 'bad' => false],
        'facility_ecce_kits' => ['label' => 'Facility: ECCE kits', 'type' => 'boolean', 'bad' => false],
        'facility_children_seating_furniture' => ['label' => 'Facility: children\'s seating furniture', 'type' => 'boolean', 'bad' => false],
        'facility_charts_posters_materials' => ['label' => 'Facility: charts, posters and materials', 'type' => 'boolean', 'bad' => false],
        'facility_teaching_materials' => ['label' => 'Facility: teaching materials', 'type' => 'boolean', 'bad' => false],
        'facility_clean_drinking_water' => ['label' => 'Facility: clean drinking water', 'type' => 'boolean', 'bad' => false],
        'facility_children_toilet' => ['label' => 'Facility: children\'s toilet', 'type' => 'boolean', 'bad' => false],
        'facility_fans_ventilation' => ['label' => 'Facility: fans and ventilation', 'type' => 'boolean', 'bad' => false],
        'facility_classroom_cleaning' => ['label' => 'Facility: classroom cleaning', 'type' => 'boolean', 'bad' => false],
        'facilities_available' => ['label' => 'Facilities available', 'type' => 'text'],
        'lack_of_furniture' => ['label' => 'Issue: lack of furniture', 'type' => 'boolean', 'bad' => true],
        'no_teaching_materials' => ['label' => 'Issue: no teaching materials', 'type' => 'boolean', 'bad' => true],
        'poor_cleanliness' => ['label' => 'Issue: poor cleanliness', 'type' => 'boolean', 'bad' => true],
        'lack_of_fans_ventilation' => ['label' => 'Issue: lack of fans or ventilation', 'type' => 'boolean', 'bad' => true],
        'no_clean_drinking_water' => ['label' => 'Issue: no clean drinking water', 'type' => 'boolean', 'bad' => true],
        'unusable_dirty_toilet' => ['label' => 'Issue: unusable or dirty toilet', 'type' => 'boolean', 'bad' => true],
        'low_child_attendance' => ['label' => 'Issue: low child attendance', 'type' => 'boolean', 'bad' => true],
        'teacher_absenteeism' => ['label' => 'Issue: teacher absenteeism', 'type' => 'boolean', 'bad' => true],
        'classroom_closed' => ['label' => 'Issue: classroom closed', 'type' => 'boolean', 'bad' => true],
    ];

    // Everything recorded for a visit, shown when its row is opened.
    private const VISIT_DETAILS = [
        'school_name' => 'School name',
        'emis_code' => 'EMIS code',
        'district' => 'District',
        'visited_at' => 'Visit date and time',
        'district_agent' => 'District agent',
        'ecce_classroom_functional' => 'ECCE classroom functional',
        'students_registered_as_school' => 'Students registered in the school',
        'students_registered_as_ecce' => 'Students registered in ECCE',
        'number_of_students_absent_ecce' => 'ECCE students absent',
        'total_teachers_in_school' => 'Teachers in the school',
        'number_of_ecce_teachers_assigned' => 'ECCE teachers assigned',
        'number_of_ecce_teachers_absent' => 'ECCE teachers absent',
        'classroom_cleanliness' => 'Classroom cleanliness',
        'furniture_available' => 'Furniture available',
        'total_desks' => 'Desks',
        'total_chairs' => 'Chairs',
        'total_tables' => 'Tables',
        'total_air_fans' => 'Air fans',
        'stationery_available' => 'Stationery available',
        'facilities_available' => 'Facilities available',
        'lack_of_furniture' => 'Lack of furniture',
        'no_teaching_materials' => 'No teaching materials',
        'poor_cleanliness' => 'Poor cleanliness',
        'lack_of_fans_ventilation' => 'Lack of fans or ventilation',
        'no_clean_drinking_water' => 'No clean drinking water',
        'unusable_dirty_toilet' => 'Unusable or dirty toilet',
        'low_child_attendance' => 'Low child attendance',
        'teacher_absenteeism' => 'Teacher absenteeism',
        'classroom_closed' => 'Classroom closed',
        'latitude' => 'Latitude',
        'longitude' => 'Longitude',
    ];

    // Every column of our visit file, under its own headings, in its order and with its formats, for the map's
    // download. Blanks are written as the file writes them: "Null".
    private const FILE_COLUMNS = [
        'visited_at' => ['label' => 'timestamp', 'type' => 'date', 'excel_format' => 'yyyy-mm-dd hh:mm:ss'],
        'district_agent' => ['label' => 'district_agent', 'type' => 'text', 'blank' => 'Null'],
        'email' => ['label' => 'email', 'type' => 'text', 'blank' => 'Null'],
        'district' => ['label' => 'district', 'type' => 'text', 'blank' => 'Null'],
        'emis_code' => ['label' => 'emis_code', 'type' => 'number'],
        'school_name' => ['label' => 'school_name', 'type' => 'text', 'blank' => 'Null'],
        'latitude' => ['label' => 'latitude', 'type' => 'number', 'blank' => 'Null'],
        'longitude' => ['label' => 'longitude', 'type' => 'number', 'blank' => 'Null'],
        'ecce_classroom_functional' => ['label' => 'ecce_classroom_functional', 'type' => 'text', 'blank' => 'Null'],
        'students_registered_as_school' => ['label' => 'students_registered_as_school', 'type' => 'number', 'blank' => 'Null'],
        'students_registered_as_ecce' => ['label' => 'students_registered_as_ecce', 'type' => 'number', 'blank' => 'Null'],
        'number_of_students_absent_ecce' => ['label' => 'number_of_students_absent_ecce', 'type' => 'number', 'blank' => 'Null'],
        'total_teachers_in_school' => ['label' => 'total_teachers_in_school', 'type' => 'number', 'blank' => 'Null'],
        'number_of_ecce_teachers_assigned' => ['label' => 'number_of_ecce_teachers_assigned', 'type' => 'number', 'blank' => 'Null'],
        'number_of_ecce_teachers_absent' => ['label' => 'number_of_ecce_teachers_absent', 'type' => 'number', 'blank' => 'Null'],
        'classroom_cleanliness' => ['label' => 'classroom_cleanliness', 'type' => 'text', 'blank' => 'Null'],
        'furniture_available' => ['label' => 'furniture_available', 'type' => 'boolean', 'blank' => 'Null'],
        'total_desks' => ['label' => 'total_desks', 'type' => 'number', 'blank' => 'Null'],
        'total_chairs' => ['label' => 'total_chairs', 'type' => 'number', 'blank' => 'Null'],
        'total_tables' => ['label' => 'total_tables', 'type' => 'number', 'blank' => 'Null'],
        'total_air_fans' => ['label' => 'total_air_fans', 'type' => 'number', 'blank' => 'Null'],
        'stationery_available' => ['label' => 'stationery_available', 'type' => 'boolean', 'blank' => 'Null'],
        'facility_ecce_kits' => ['label' => 'facility_ecce_kits', 'type' => 'boolean', 'blank' => 'Null'],
        'facility_children_seating_furniture' => ['label' => 'facility_children_seating_furniture', 'type' => 'boolean', 'blank' => 'Null'],
        'facility_charts_posters_materials' => ['label' => 'facility_charts_posters_materials', 'type' => 'boolean', 'blank' => 'Null'],
        'facility_teaching_materials' => ['label' => 'facility_teaching_materials', 'type' => 'boolean', 'blank' => 'Null'],
        'facility_clean_drinking_water' => ['label' => 'facility_clean_drinking_water', 'type' => 'boolean', 'blank' => 'Null'],
        'facility_children_toilet' => ['label' => 'facility_children_toilet', 'type' => 'boolean', 'blank' => 'Null'],
        'facility_fans_ventilation' => ['label' => 'facility_fans_ventilation', 'type' => 'boolean', 'blank' => 'Null'],
        'facility_classroom_cleaning' => ['label' => 'facility_classroom_cleaning', 'type' => 'boolean', 'blank' => 'Null'],
        'facilities_available' => ['label' => 'facilities_available', 'type' => 'text', 'blank' => 'Null'],
        'lack_of_furniture' => ['label' => 'lack_of_furniture', 'type' => 'boolean', 'blank' => 'Null'],
        'no_teaching_materials' => ['label' => 'no_teaching_materials', 'type' => 'boolean', 'blank' => 'Null'],
        'poor_cleanliness' => ['label' => 'poor_cleanliness', 'type' => 'boolean', 'blank' => 'Null'],
        'lack_of_fans_ventilation' => ['label' => 'lack_of_fans_ventilation', 'type' => 'boolean', 'blank' => 'Null'],
        'no_clean_drinking_water' => ['label' => 'no_clean_drinking_water', 'type' => 'boolean', 'blank' => 'Null'],
        'unusable_dirty_toilet' => ['label' => 'unusable_dirty_toilet', 'type' => 'boolean', 'blank' => 'Null'],
        'low_child_attendance' => ['label' => 'low_child_attendance', 'type' => 'boolean', 'blank' => 'Null'],
        'teacher_absenteeism' => ['label' => 'teacher_absenteeism', 'type' => 'boolean', 'blank' => 'Null'],
        'classroom_closed' => ['label' => 'classroom_closed', 'type' => 'boolean', 'blank' => 'Null'],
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
            'totals' => ['visits' => EcceVisit::count()],
            'dataChecks' => $this->dataCheckCounts($filters),
            'records' => $this->visitRecords($filters, $table)
                ->paginate($table['per_page'])
                ->withQueryString()
                ->fragment('psrp-records'),
            'districtRows' => null,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route(
                'initiatives.ecce.export',
                ['initiative' => $initiative] + $request->except(['page', 'per_page'])
            ),
            'hasDistrictTab' => false,
            'searchHint' => 'EMIS, school or district',
            'detailFields' => self::VISIT_DETAILS,
            'detailDateFormat' => 'j M Y, g:i A',
            'nameColumn' => 'school_name',
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('initiatives.school_education.psrp_shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        // The controller is called with the request and initiative only, so the dashboard is made here.
        return response()
            ->view('initiatives.school_education.early_childhood_care_education.show', $records + [
                'topbar' => $this->topbar($initiative, app(EcceDashboard::class)),
                'files' => $initiative->filesByType(),
            ])
            ->header('Vary', self::RECORDS_HEADER);
    }

    // Everything the page's figures, map and tables are worked out from.
    public function data(Request $request, Initiative $initiative, EcceDashboard $dashboard)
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
            'ecce-visits-'.now()->format('Y-m-d').'.csv'
        );
    }

    // The schools on the map for the chosen finding, status or response, as rows of our visit file.
    public function mapDownload(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        // The visit file has no Sr column; its rows are in timestamp order.
        return $this->downloadMapSchools($request, EcceVisit::class, self::FILE_COLUMNS, 'ecce', 'visited_at');
    }

    public function import(Request $request, Initiative $initiative, EcceVisitImport $import)
    {
        $this->ensureThisInitiative($initiative);

        return $this->uploadVisits($request, $initiative, $import);
    }

    // The card on the department's page shows this page's banner figures, counted the same way.
    public function cardFigures(Initiative $initiative): array
    {
        return $this->topbar($initiative, app(EcceDashboard::class))['stats'];
    }

    public function cardFiguresVersion(): string
    {
        return app(EcceDashboard::class)->version();
    }

    // The design's five cards, with the line under each. They show all of Punjab here, and the page's script
    // keeps them in step with its filters.
    private function topbar(Initiative $initiative, EcceDashboard $dashboard): array
    {
        $cards = $dashboard->headline($dashboard->data());

        $labels = [
            'total' => 'Total schools',
            'visited' => 'Visited by SMU',
            'issues' => 'Issues found',
            'replied' => 'Department responses',
            'twice' => 'Visited twice',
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
            // The design's opening paragraph, in two lines.
            'description' => 'Government schools have a separate early childhood (ECCE) classroom for children before class one. '
                .'SMU field teams visit the schools on the department\'s list and check whether the room is working, what it has, its cleanliness and attendance; '
                .'the issues found go to the department, which responds with the action taken.',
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

    // Visits worth double-checking before their figures are relied on, as the design lists them.
    private function dataChecks(): array
    {
        $visits = self::TABLE;
        $schools = self::SCHOOLS;

        return [
            'not_in_list' => [
                'label' => 'Not in the department file',
                'rule' => "{$schools}.id IS NULL",
            ],
            'same_day' => [
                'label' => 'Same school again the same day',
                'rule' => "EXISTS (SELECT 1 FROM {$visits} AS earlier WHERE earlier.emis_code = {$visits}.emis_code"
                    ." AND DATE(earlier.visited_at) = DATE({$visits}.visited_at)"
                    ." AND (earlier.visited_at < {$visits}.visited_at OR (earlier.visited_at = {$visits}.visited_at AND earlier.id < {$visits}.id)))",
            ],
            'district_differs' => [
                'label' => 'District differs from the department file',
                // A school in a tehsil that is now a district (Kot Addu) is right under either name.
                'rule' => "{$schools}.id IS NOT NULL AND {$visits}.district IS NOT NULL AND {$visits}.district <> {$schools}.district AND {$visits}.district <> {$this->listDistrict()}",
            ],
            'students_absent_above' => [
                'label' => 'ECCE students absent above registered',
                'rule' => 'number_of_students_absent_ecce > students_registered_as_ecce',
            ],
            'teachers_absent_above' => [
                'label' => 'ECCE teachers absent above assigned',
                'rule' => 'number_of_ecce_teachers_absent > number_of_ecce_teachers_assigned',
            ],
            'checklist_blank' => [
                'label' => 'Facility checklist left blank',
                'rule' => 'facilities_available IS NULL',
            ],
            'functional_and_closed' => [
                'label' => 'Functional, yet found closed',
                'rule' => "ecce_classroom_functional = 'Yes' AND classroom_closed = 1",
            ],
        ];
    }

    // A listed school's district on the page, as SQL: the district made from its tehsil (Kot Addu, Taunsa), or
    // the department file's own. The tehsils are the list's own values, quoted.
    private function listDistrict(): string
    {
        $tehsils = PunjabNewDistricts::forTehsils(EcceSchool::query()->whereNotNull('tehsil')->distinct()->pluck('tehsil'));

        if ($tehsils === []) {
            return self::SCHOOLS.'.district';
        }

        $pdo = DB::connection()->getPdo();
        $cases = '';
        foreach ($tehsils as $tehsil => $district) {
            $cases .= ' WHEN '.$pdo->quote($tehsil).' THEN '.$pdo->quote($district);
        }

        return 'CASE '.self::SCHOOLS.'.tehsil'.$cases.' ELSE '.self::SCHOOLS.'.district END';
    }

    // Our visits, joined to the department's list to tell which schools are on it. A district is chosen as the
    // findings show it: the school's district in the department file (or the one made from its tehsil), and the
    // visit's own district for a school not in that file.
    private function visits(array $filters): Builder
    {
        return EcceVisit::query()
            ->leftJoin(self::SCHOOLS, self::SCHOOLS.'.emis_code', '=', self::TABLE.'.emis_code')
            ->select(self::TABLE.'.*')
            ->when($filters['district'] !== '', fn ($query) => $query->whereRaw(
                'COALESCE('.$this->listDistrict().', '.self::TABLE.'.district) = ?',
                [$filters['district']]
            ))
            ->when($filters['from'] !== '', fn ($query) => $query->where('visited_at', '>=', $filters['from'].' 00:00:00'))
            ->when($filters['to'] !== '', fn ($query) => $query->where('visited_at', '<=', $filters['to'].' 23:59:59'));
    }

    private function dataCheckCounts(array $filters): array
    {
        $checks = $this->dataChecks();
        $totals = collect($checks)
            ->map(fn ($check, $key) => "SUM(({$check['rule']})) AS {$key}")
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
