<?php

namespace App\Http\Controllers\Initiatives\SchoolEducation;

use App\Dashboards\Initiatives\SchoolEducation\NsseDashboard;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Imports\Initiatives\SchoolEducation\NsseVisitImport;
use App\Models\Initiative;
use App\Models\Initiatives\SchoolEducation\NsseSchool;
use App\Models\Initiatives\SchoolEducation\NsseVisit;
use App\Support\InitiativeCards\HasCardFigures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Nawaz Sharif School of Eminence (NSSE): the findings design, with the uploads and the records table at the end of
// the page, as on the other initiative pages.
class NawazSharifSchoolEminenceController extends Controller implements HasCardFigures
{
    // Upload, filters and CSV download work the same as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'nawaz_sharif_school_eminence';

    private const SCHOOLS = 'nawaz_sharif_school_eminence_schools';

    // Every column of our visit file, in its order. The headings are the visit import's labels, so the CSV
    // download can be uploaded again.
    private const VISIT_COLUMNS = [
        'school_id' => ['label' => 'School id', 'type' => 'code'],
        'source_sr' => ['label' => 'Sr', 'type' => 'number'],
        'round' => ['label' => 'Round', 'type' => 'number'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'division' => ['label' => 'Division', 'type' => 'text'],
        'tehsil' => ['label' => 'Tehsil', 'type' => 'text'],
        'site' => ['label' => 'Site', 'type' => 'text'],
        'school_type' => ['label' => 'School type', 'type' => 'text'],
        'school_building_status' => ['label' => 'School building status', 'type' => 'text'],
        'total_enrolled_students' => ['label' => 'Total enrolled students', 'type' => 'number'],
        'school_fully_functional' => ['label' => 'School fully functional', 'type' => 'text'],
        'students_present_on_visit_day' => ['label' => 'Students present on visit day', 'type' => 'number'],
        'total_teachers' => ['label' => 'Total teachers', 'type' => 'number'],
        'teachers_present_during_visit' => ['label' => 'Teachers present during visit', 'type' => 'number'],
        'teachers_receiving_salaries_on_time' => ['label' => 'Teachers receiving salaries on time', 'type' => 'text'],
        'all_teachers_16_year_educated' => ['label' => 'All teachers 16 year educated', 'type' => 'text'],
        'total_non_teaching_staff' => ['label' => 'Total non-teaching staff', 'type' => 'number'],
        'non_teaching_staff_present_during_visit' => ['label' => 'Non-teaching staff present during visit', 'type' => 'number'],
        'biometric_system_available' => ['label' => 'Biometric system available', 'type' => 'text'],
        'ai_based_attendance_system_available' => ['label' => 'AI-based attendance system available', 'type' => 'text'],
        'lms_digital_system_functional' => ['label' => 'LMS / digital system functional', 'type' => 'text'],
        'student_performance_tracked' => ['label' => 'Student performance tracked', 'type' => 'text'],
        'total_classrooms' => ['label' => 'Total classrooms', 'type' => 'number'],
        'functional_classrooms' => ['label' => 'Functional classrooms', 'type' => 'number'],
        'classroom_condition' => ['label' => 'Classroom condition', 'type' => 'text'],
        'air_conditioned_classrooms_available' => ['label' => 'Air-conditioned classrooms available', 'type' => 'text'],
        'smart_classrooms_available' => ['label' => 'Smart classrooms available', 'type' => 'text'],
        'internet_connectivity_available' => ['label' => 'Internet connectivity available', 'type' => 'text'],
        'student_furniture_adequate' => ['label' => 'Student furniture adequate', 'type' => 'text'],
        'first_aid_kit_available' => ['label' => 'First aid kit available', 'type' => 'text'],
        'cctv_cameras_installed' => ['label' => 'CCTV cameras installed', 'type' => 'text'],
        'boundary_wall_complete' => ['label' => 'Boundary wall complete', 'type' => 'text'],
        'total_washrooms' => ['label' => 'Total washrooms', 'type' => 'number'],
        'functional_washrooms' => ['label' => 'Functional washrooms', 'type' => 'number'],
        'washroom_condition' => ['label' => 'Washroom condition', 'type' => 'text'],
        'clean_drinking_water_available' => ['label' => 'Clean drinking water available', 'type' => 'text'],
        'science_lab_available' => ['label' => 'Science lab available', 'type' => 'text'],
        'science_lab_fully_functional' => ['label' => 'Science lab fully functional', 'type' => 'text'],
        'total_science_labs' => ['label' => 'Total science labs', 'type' => 'number'],
        'science_lab_condition' => ['label' => 'Science lab condition', 'type' => 'text'],
        'it_lab_available' => ['label' => 'IT lab available', 'type' => 'text'],
        'it_lab_fully_functional' => ['label' => 'IT lab fully functional', 'type' => 'text'],
        'total_it_labs' => ['label' => 'Total IT labs', 'type' => 'number'],
        'it_lab_condition' => ['label' => 'IT lab condition', 'type' => 'text'],
        'steam_lab_available' => ['label' => 'STEAM lab available', 'type' => 'text'],
        'steam_lab_fully_functional' => ['label' => 'STEAM lab fully functional', 'type' => 'text'],
        'total_steam_labs' => ['label' => 'Total STEAM labs', 'type' => 'number'],
        'steam_lab_condition' => ['label' => 'STEAM lab condition', 'type' => 'text'],
        'digital_library_available' => ['label' => 'Digital library available', 'type' => 'text'],
        'digital_library_condition' => ['label' => 'Digital library condition', 'type' => 'text'],
        'electricity_available' => ['label' => 'Electricity available', 'type' => 'text'],
        'alternative_power_source_available' => ['label' => 'Alternative power source available', 'type' => 'text'],
        'playground_available' => ['label' => 'Playground available', 'type' => 'text'],
        'sports_equipment_available' => ['label' => 'Sports equipment available', 'type' => 'text'],
        'ptm_meetings_conducted_regularly' => ['label' => 'PTM meetings conducted regularly', 'type' => 'text'],
        'parent_participation_level' => ['label' => 'Parent participation level', 'type' => 'text'],
        'latitude' => ['label' => 'Latitude', 'type' => 'text'],
        'longitude' => ['label' => 'Longitude', 'type' => 'text'],
        'image_links' => ['label' => 'Image links', 'type' => 'text'],
        'visited_at' => ['label' => 'Visit date', 'type' => 'date', 'csv_format' => 'Y-m-d'],
    ];

    // Everything recorded for a visit, shown when its row is opened (the photo links are on the map).
    private const VISIT_DETAILS = [
        'school_id' => 'School id',
        'round' => 'Round',
        'district' => 'District',
        'division' => 'Division',
        'tehsil' => 'Tehsil',
        'site' => 'Site',
        'school_type' => 'School type',
        'school_building_status' => 'School building status',
        'total_enrolled_students' => 'Total enrolled students',
        'school_fully_functional' => 'School fully functional',
        'students_present_on_visit_day' => 'Students present on visit day',
        'total_teachers' => 'Total teachers',
        'teachers_present_during_visit' => 'Teachers present during visit',
        'teachers_receiving_salaries_on_time' => 'Teachers receiving salaries on time',
        'all_teachers_16_year_educated' => 'All teachers 16 year educated',
        'total_non_teaching_staff' => 'Total non-teaching staff',
        'non_teaching_staff_present_during_visit' => 'Non-teaching staff present during visit',
        'biometric_system_available' => 'Biometric system available',
        'ai_based_attendance_system_available' => 'AI-based attendance system available',
        'lms_digital_system_functional' => 'LMS / digital system functional',
        'student_performance_tracked' => 'Student performance tracked',
        'total_classrooms' => 'Total classrooms',
        'functional_classrooms' => 'Functional classrooms',
        'classroom_condition' => 'Classroom condition',
        'air_conditioned_classrooms_available' => 'Air-conditioned classrooms available',
        'smart_classrooms_available' => 'Smart classrooms available',
        'internet_connectivity_available' => 'Internet connectivity available',
        'student_furniture_adequate' => 'Student furniture adequate',
        'first_aid_kit_available' => 'First aid kit available',
        'cctv_cameras_installed' => 'CCTV cameras installed',
        'boundary_wall_complete' => 'Boundary wall complete',
        'total_washrooms' => 'Total washrooms',
        'functional_washrooms' => 'Functional washrooms',
        'washroom_condition' => 'Washroom condition',
        'clean_drinking_water_available' => 'Clean drinking water available',
        'science_lab_available' => 'Science lab available',
        'science_lab_fully_functional' => 'Science lab fully functional',
        'total_science_labs' => 'Total science labs',
        'science_lab_condition' => 'Science lab condition',
        'it_lab_available' => 'IT lab available',
        'it_lab_fully_functional' => 'IT lab fully functional',
        'total_it_labs' => 'Total IT labs',
        'it_lab_condition' => 'IT lab condition',
        'steam_lab_available' => 'STEAM lab available',
        'steam_lab_fully_functional' => 'STEAM lab fully functional',
        'total_steam_labs' => 'Total STEAM labs',
        'steam_lab_condition' => 'STEAM lab condition',
        'digital_library_available' => 'Digital library available',
        'digital_library_condition' => 'Digital library condition',
        'electricity_available' => 'Electricity available',
        'alternative_power_source_available' => 'Alternative power source available',
        'playground_available' => 'Playground available',
        'sports_equipment_available' => 'Sports equipment available',
        'ptm_meetings_conducted_regularly' => 'PTM meetings conducted regularly',
        'parent_participation_level' => 'Parent participation level',
        'latitude' => 'Latitude',
        'longitude' => 'Longitude',
        'visited_at' => 'Visit date',
    ];

    // Every column of our visit file, under its own headings, in its order and with its formats, for the map's
    // download. Blanks are written as the file writes them: "Null".
    private const FILE_COLUMNS = [
        'school_id' => ['label' => 'school_id', 'type' => 'text'],
        'source_sr' => ['label' => 'sr_no', 'type' => 'number', 'blank' => 'Null'],
        'round' => ['label' => 'round', 'type' => 'number'],
        'district' => ['label' => 'district', 'type' => 'text', 'blank' => 'Null'],
        'division' => ['label' => 'division', 'type' => 'text', 'blank' => 'Null'],
        'tehsil' => ['label' => 'tehsil', 'type' => 'text', 'blank' => 'Null'],
        'site' => ['label' => 'site', 'type' => 'text', 'blank' => 'Null'],
        'school_type' => ['label' => 'school_type', 'type' => 'text', 'blank' => 'Null'],
        'school_building_status' => ['label' => 'school_building_status', 'type' => 'text', 'blank' => 'Null'],
        'total_enrolled_students' => ['label' => 'total_enrolled_students', 'type' => 'number', 'blank' => 'Null'],
        'school_fully_functional' => ['label' => 'school_fully_functional', 'type' => 'text', 'blank' => 'Null'],
        'students_present_on_visit_day' => ['label' => 'students_present_on_visit_day', 'type' => 'number', 'blank' => 'Null'],
        'total_teachers' => ['label' => 'total_teachers', 'type' => 'number', 'blank' => 'Null'],
        'teachers_present_during_visit' => ['label' => 'teachers_present_during_visit', 'type' => 'number', 'blank' => 'Null'],
        'teachers_receiving_salaries_on_time' => ['label' => 'teachers_receiving_salaries_on_time', 'type' => 'text', 'blank' => 'Null'],
        'all_teachers_16_year_educated' => ['label' => 'all_teachers_16_year_educated', 'type' => 'text', 'blank' => 'Null'],
        'total_non_teaching_staff' => ['label' => 'total_non_teaching_staff', 'type' => 'number', 'blank' => 'Null'],
        'non_teaching_staff_present_during_visit' => ['label' => 'non_teaching_staff_present_during_visit', 'type' => 'number', 'blank' => 'Null'],
        'biometric_system_available' => ['label' => 'biometric_system_available', 'type' => 'text', 'blank' => 'Null'],
        'ai_based_attendance_system_available' => ['label' => 'ai_based_attendance_system_available', 'type' => 'text', 'blank' => 'Null'],
        'lms_digital_system_functional' => ['label' => 'lms_digital_system_functional', 'type' => 'text', 'blank' => 'Null'],
        'student_performance_tracked' => ['label' => 'student_performance_tracked', 'type' => 'text', 'blank' => 'Null'],
        'total_classrooms' => ['label' => 'total_classrooms', 'type' => 'number', 'blank' => 'Null'],
        'functional_classrooms' => ['label' => 'functional_classrooms', 'type' => 'number', 'blank' => 'Null'],
        'classroom_condition' => ['label' => 'classroom_condition', 'type' => 'text', 'blank' => 'Null'],
        'air_conditioned_classrooms_available' => ['label' => 'air_conditioned_classrooms_available', 'type' => 'text', 'blank' => 'Null'],
        'smart_classrooms_available' => ['label' => 'smart_classrooms_available', 'type' => 'text', 'blank' => 'Null'],
        'internet_connectivity_available' => ['label' => 'internet_connectivity_available', 'type' => 'text', 'blank' => 'Null'],
        'student_furniture_adequate' => ['label' => 'student_furniture_adequate', 'type' => 'text', 'blank' => 'Null'],
        'first_aid_kit_available' => ['label' => 'first_aid_kit_available', 'type' => 'text', 'blank' => 'Null'],
        'cctv_cameras_installed' => ['label' => 'cctv_cameras_installed', 'type' => 'text', 'blank' => 'Null'],
        'boundary_wall_complete' => ['label' => 'boundary_wall_complete', 'type' => 'text', 'blank' => 'Null'],
        'total_washrooms' => ['label' => 'total_washrooms', 'type' => 'number', 'blank' => 'Null'],
        'functional_washrooms' => ['label' => 'functional_washrooms', 'type' => 'number', 'blank' => 'Null'],
        'washroom_condition' => ['label' => 'washroom_condition', 'type' => 'text', 'blank' => 'Null'],
        'clean_drinking_water_available' => ['label' => 'clean_drinking_water_available', 'type' => 'text', 'blank' => 'Null'],
        'science_lab_available' => ['label' => 'science_lab_available', 'type' => 'text', 'blank' => 'Null'],
        'science_lab_fully_functional' => ['label' => 'science_lab_fully_functional', 'type' => 'text', 'blank' => 'Null'],
        'total_science_labs' => ['label' => 'total_science_labs', 'type' => 'number', 'blank' => 'Null'],
        'science_lab_condition' => ['label' => 'science_lab_condition', 'type' => 'text', 'blank' => 'Null'],
        'it_lab_available' => ['label' => 'it_lab_available', 'type' => 'text', 'blank' => 'Null'],
        'it_lab_fully_functional' => ['label' => 'it_lab_fully_functional', 'type' => 'text', 'blank' => 'Null'],
        'total_it_labs' => ['label' => 'total_it_labs', 'type' => 'number', 'blank' => 'Null'],
        'it_lab_condition' => ['label' => 'it_lab_condition', 'type' => 'text', 'blank' => 'Null'],
        'steam_lab_available' => ['label' => 'steam_lab_available', 'type' => 'text', 'blank' => 'Null'],
        'steam_lab_fully_functional' => ['label' => 'steam_lab_fully_functional', 'type' => 'text', 'blank' => 'Null'],
        'total_steam_labs' => ['label' => 'total_steam_labs', 'type' => 'number', 'blank' => 'Null'],
        'steam_lab_condition' => ['label' => 'steam_lab_condition', 'type' => 'text', 'blank' => 'Null'],
        'digital_library_available' => ['label' => 'digital_library_available', 'type' => 'text', 'blank' => 'Null'],
        'digital_library_condition' => ['label' => 'digital_library_condition', 'type' => 'text', 'blank' => 'Null'],
        'electricity_available' => ['label' => 'electricity_available', 'type' => 'text', 'blank' => 'Null'],
        'alternative_power_source_available' => ['label' => 'alternative_power_source_available', 'type' => 'text', 'blank' => 'Null'],
        'playground_available' => ['label' => 'playground_available', 'type' => 'text', 'blank' => 'Null'],
        'sports_equipment_available' => ['label' => 'sports_equipment_available', 'type' => 'text', 'blank' => 'Null'],
        'ptm_meetings_conducted_regularly' => ['label' => 'ptm_meetings_conducted_regularly', 'type' => 'text', 'blank' => 'Null'],
        'parent_participation_level' => ['label' => 'parent_participation_level', 'type' => 'text', 'blank' => 'Null'],
        'latitude' => ['label' => 'latitude', 'type' => 'number', 'blank' => 'Null'],
        'longitude' => ['label' => 'longitude', 'type' => 'number', 'blank' => 'Null'],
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
            'totals' => ['visits' => NsseVisit::count()],
            'dataChecks' => $this->dataCheckCounts($filters),
            'records' => $this->visitRecords($filters, $table)
                ->paginate($table['per_page'])
                ->withQueryString()
                ->fragment('psrp-records'),
            'districtRows' => null,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route(
                'initiatives.nsse.export',
                ['initiative' => $initiative] + $request->except(['page', 'per_page'])
            ),
            'hasDistrictTab' => false,
            'searchHint' => 'School id, site or district',
            'detailFields' => self::VISIT_DETAILS,
            'detailDateFormat' => 'j M Y',
            'nameColumn' => 'site',
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('initiatives.school_education.psrp_shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        // The controller is called with the request and initiative only, so the dashboard is made here.
        return response()
            ->view('initiatives.school_education.nawaz_sharif_school_eminence.show', $records + [
                'topbar' => $this->topbar($initiative, app(NsseDashboard::class)),
                'files' => $initiative->filesByType(),
            ])
            ->header('Vary', self::RECORDS_HEADER);
    }

    // Everything the page's figures, map and tables are worked out from.
    public function data(Request $request, Initiative $initiative, NsseDashboard $dashboard)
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
            'nsse-visits-'.now()->format('Y-m-d').'.csv'
        );
    }

    // The campuses on the map for the chosen finding or response, as rows of our visit file (each campus's latest
    // visit in the dates chosen).
    public function mapDownload(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        return $this->downloadMapSchools($request, NsseVisit::class, self::FILE_COLUMNS, 'nsse');
    }

    public function import(Request $request, Initiative $initiative, NsseVisitImport $import)
    {
        $this->ensureThisInitiative($initiative);

        return $this->uploadVisits($request, $initiative, $import);
    }

    // The card on the department's page shows this page's banner figures, counted the same way.
    public function cardFigures(Initiative $initiative): array
    {
        return $this->topbar($initiative, app(NsseDashboard::class))['stats'];
    }

    public function cardFiguresVersion(): string
    {
        return app(NsseDashboard::class)->version();
    }

    // The design's five cards, with the line under each. They show all of Punjab here, and the page's script
    // keeps them in step with its filters.
    private function topbar(Initiative $initiative, NsseDashboard $dashboard): array
    {
        $data = $dashboard->data();
        $cards = $dashboard->headline($data);

        $labels = [
            'total' => 'Total schools',
            'visited' => 'Visited by SMU',
            'issues' => 'Issues found',
            'replied' => 'Department responses',
            'twice' => count($data['meta']['rounds']) > 2 ? 'Visited in more than one round' : 'Visited in both rounds',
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
            'description' => 'Model campuses run by private partners under a licence, with smart classrooms, science, IT and STEAM labs, a digital library and biometric attendance. '
                .'SMU field teams visit each campus on the department\'s list in rounds (Round 1, then Round 2 at the same campus); the issues found go to the department, which responds.',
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

        return [
            'not_in_list' => [
                'label' => 'Campus address not in the department file',
                'rule' => 'listed.address_key IS NULL',
            ],
            'round_order' => [
                'label' => 'Dated before an earlier round\'s visit',
                'rule' => "EXISTS (SELECT 1 FROM {$visits} AS earlier WHERE earlier.school_id = {$visits}.school_id"
                    ." AND earlier.round < {$visits}.round AND earlier.visited_at > {$visits}.visited_at)",
            ],
            'students_present_above' => [
                'label' => 'Students present above enrolled',
                'rule' => 'students_present_on_visit_day > total_enrolled_students',
            ],
            'teachers_present_above' => [
                'label' => 'Teachers present above total',
                'rule' => 'teachers_present_during_visit > total_teachers',
            ],
            'classrooms_above' => [
                'label' => 'Working classrooms above total',
                'rule' => 'functional_classrooms > total_classrooms',
            ],
            'washrooms_above' => [
                'label' => 'Working washrooms above total',
                'rule' => 'functional_washrooms > total_washrooms',
            ],
            'no_gps' => [
                'label' => 'No GPS location',
                'rule' => "{$visits}.latitude IS NULL OR {$visits}.longitude IS NULL",
            ],
            'no_photos' => [
                'label' => 'No photo links',
                'rule' => 'image_links IS NULL',
            ],
        ];
    }

    // Our visits, joined to the department's list by campus address to tell which campuses are on it. A district
    // is chosen as the findings show it: the campus's district in the department file, and the visit's own
    // district for a campus not in that file.
    private function visits(array $filters): Builder
    {
        // One row per address, so a visit is never listed twice.
        $listed = NsseSchool::query()->toBase()
            ->selectRaw('address_key, MIN(district) AS district')
            ->whereNotNull('address_key')
            ->groupBy('address_key');

        return NsseVisit::query()
            ->leftJoinSub($listed, 'listed', 'listed.address_key', '=', self::TABLE.'.site_key')
            ->select(self::TABLE.'.*')
            ->when($filters['district'] !== '', fn ($query) => $query->whereRaw(
                'COALESCE(listed.district, '.self::TABLE.'.district) = ?',
                [$filters['district']]
            ))
            ->when($filters['from'] !== '', fn ($query) => $query->where(self::TABLE.'.visited_at', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->where(self::TABLE.'.visited_at', '<=', $filters['to']));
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
                    $query->where(self::TABLE.'.school_id', 'like', "%{$search}%")
                        ->orWhere(self::TABLE.'.district', 'like', "%{$search}%")
                        ->orWhere(self::TABLE.'.tehsil', 'like', "%{$search}%")
                        ->orWhere(self::TABLE.'.site', 'like', "%{$search}%");
                });
            })
            ->when(
                $table['check'] !== '',
                fn ($query) => $query->whereRaw('('.$this->dataChecks()[$table['check']]['rule'].')')
            )
            ->orderBy(self::TABLE.'.'.$table['sort'], $table['dir'])
            ->orderBy(self::TABLE.'.round')
            ->orderBy(self::TABLE.'.id');
    }
}
