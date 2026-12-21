<?php

namespace App\Http\Controllers\Initiatives\SchoolEducation;

use App\Dashboards\Initiatives\SchoolEducation\SpokenEnglishDashboard;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Imports\Initiatives\SchoolEducation\SpokenEnglishVisitImport;
use App\Models\Initiative;
use App\Models\Initiatives\SchoolEducation\SpokenEnglishSchool;
use App\Models\Initiatives\SchoolEducation\SpokenEnglishVisit;
use App\Support\InitiativeCards\HasCardFigures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Spoken English Initiative – PEF Schools: the findings design, with the uploads and the records table at the end of
// the page, as on the other initiative pages. The page filters by district and by visit date.
class SpokenEnglishController extends Controller implements HasCardFigures
{
    // Upload, filters and CSV download work the same as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'spoken_english_initiative_pef';

    private const SCHOOLS = 'spoken_english_initiative_pef_schools';

    // Every column of our visit file, in its order. The headings are the visit import's labels, so the CSV
    // download can be uploaded again. A column shown differently from how it is kept names the kept column to sort
    // by, and what the CSV writes.
    private const VISIT_COLUMNS = [
        'source_sr' => ['label' => 'Sr.', 'type' => 'number'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'tehsil' => ['label' => 'Tehsil', 'type' => 'text'],
        'school_name' => ['label' => 'School Name', 'type' => 'text'],
        'training_organization' => ['label' => 'Training Organization', 'type' => 'text'],
        'school_code' => ['label' => 'Code', 'type' => 'code'],
        'training_sessions_completed' => ['label' => 'Total Training Sessions Completed', 'type' => 'number'],
        'registered_students' => ['label' => 'Registered Students', 'type' => 'number'],
        'present_students' => ['label' => 'Present Students', 'type' => 'number'],
        'present_students_percent' => ['label' => '% Present Students', 'type' => 'percent', 'sort' => 'present_students_share', 'csv' => 'present_students_share_csv'],
        'average_score_text' => ['label' => 'Average Score obtained', 'type' => 'text', 'sort' => 'average_score'],
        'latitude' => ['label' => 'Latitude', 'type' => 'text'],
        'longitude' => ['label' => 'Longitude', 'type' => 'text'],
        'visited_at' => ['label' => 'Visit Date', 'type' => 'date', 'csv_format' => 'Y-m-d'],
    ];

    // Everything recorded for a visit, shown when its row is opened.
    private const VISIT_DETAILS = [
        'source_sr' => 'Sr.',
        'school_code' => 'Code',
        'district' => 'District',
        'tehsil' => 'Tehsil',
        'school_name' => 'School Name',
        'training_organization' => 'Training Organization',
        'training_sessions_completed' => 'Total Training Sessions Completed',
        'registered_students' => 'Registered Students',
        'present_students' => 'Present Students',
        'present_students_percent_text' => '% Present Students',
        'average_score_text' => 'Average Score obtained',
        'latitude' => 'Latitude',
        'longitude' => 'Longitude',
        'visited_at' => 'Visit Date',
    ];

    // Every column of our visit file, under its own headings, in its order and with its formats, for the map's
    // download. A blank location is written as the file writes it: "Not Found".
    private const FILE_COLUMNS = [
        'source_sr' => ['label' => 'Sr.', 'type' => 'number'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'tehsil' => ['label' => 'Tehsil', 'type' => 'text'],
        'school_name' => ['label' => 'School Name', 'type' => 'text'],
        'training_organization' => ['label' => 'Training Organization', 'type' => 'text'],
        'school_code' => ['label' => 'Code', 'type' => 'number'],
        'training_sessions_completed' => ['label' => 'Total Training Sessions Completed', 'type' => 'number'],
        'registered_students' => ['label' => 'Registerd Students', 'type' => 'number'],
        'present_students' => ['label' => 'Present Students', 'type' => 'number'],
        'present_students_percent' => ['label' => '% Present Students', 'type' => 'percent'],
        'average_score' => ['label' => 'Average Score obtained', 'type' => 'number'],
        'latitude' => ['label' => 'Lat', 'type' => 'number', 'blank' => 'Not Found'],
        'longitude' => ['label' => 'Long', 'type' => 'number', 'blank' => 'Not Found'],
        'visited_at' => ['label' => 'Visit Date', 'type' => 'date', 'excel_format' => 'yyyy-mm-dd'],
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
            'totals' => ['visits' => SpokenEnglishVisit::count()],
            'dataChecks' => $this->dataCheckCounts($filters),
            'records' => $this->visitRecords($filters, $table)
                ->paginate($table['per_page'])
                ->withQueryString()
                ->fragment('psrp-records'),
            'districtRows' => null,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route(
                'initiatives.spoken-english.export',
                ['initiative' => $initiative] + $request->except(['page', 'per_page'])
            ),
            'hasDistrictTab' => false,
            'searchHint' => 'Code, school, tehsil or district',
            'detailFields' => self::VISIT_DETAILS,
            'detailDateFormat' => 'j M Y',
            'untitledVisit' => static fn ($visit) => 'Code '.$visit->school_code,
            'visitLabel' => static fn ($row) => 'Code '.$row->school_code,
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('initiatives.school_education.psrp_shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        // The controller is called with the request and initiative only, so the dashboard is made here.
        return response()
            ->view('initiatives.school_education.spoken_english.show', $records + [
                'topbar' => $this->topbar($initiative, app(SpokenEnglishDashboard::class)),
                'files' => $initiative->filesByType(),
            ])
            ->header('Vary', self::RECORDS_HEADER);
    }

    // Everything the page's figures, map and tables are worked out from.
    public function data(Request $request, Initiative $initiative, SpokenEnglishDashboard $dashboard)
    {
        $this->ensureThisInitiative($initiative);

        return $this->dashboardData($request, $dashboard);
    }

    public function export(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $table = $this->tableOptions($request);
        $columns = [];

        // The CSV keeps each column as the visit file writes it, so it can be uploaded again.
        foreach ($table['columns'] as $key => $column) {
            $columns[$column['csv'] ?? $column['sort'] ?? $key] = $column;
        }

        return $this->downloadCsv(
            $this->visitRecords($this->filters($request), $table)->cursor(),
            $columns,
            'spoken-english-visits-'.now()->format('Y-m-d').'.csv'
        );
    }

    // The schools on the map for the chosen issue or response, as rows of our visit file (the row the page uses
    // for each school).
    public function mapDownload(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        return $this->downloadMapSchools($request, SpokenEnglishVisit::class, self::FILE_COLUMNS, 'spoken-english');
    }

    public function import(Request $request, Initiative $initiative, SpokenEnglishVisitImport $import)
    {
        $this->ensureThisInitiative($initiative);

        return $this->uploadVisits($request, $initiative, $import);
    }

    // The card on the department's page shows this page's banner figures, counted the same way.
    public function cardFigures(Initiative $initiative): array
    {
        return $this->topbar($initiative, app(SpokenEnglishDashboard::class))['stats'];
    }

    public function cardFiguresVersion(): string
    {
        return app(SpokenEnglishDashboard::class)->version();
    }

    // The design's five cards, with the line under each. They show all of Punjab here, and the page's script
    // keeps them in step with the district and dates chosen.
    private function topbar(Initiative $initiative, SpokenEnglishDashboard $dashboard): array
    {
        $cards = $dashboard->headline($dashboard->data());

        $labels = [
            'total' => 'Total schools',
            'visited' => 'Visited by SMU',
            'att' => 'Students present',
            'issues' => 'Schools with an issue',
            'replied' => 'Department responses',
        ];

        $stats = [];
        foreach ($labels as $key => $label) {
            [$value, $info] = $cards[$key];
            $stats[] = ['label' => $label, 'value' => is_int($value) ? $value : null, 'info' => $info, 'id' => 'c-'.$key]
                // A share, shown as written.
                + (is_int($value) ? [] : ['display' => $value]);
        }

        return [
            'title' => $initiative->name,
            // The design's opening paragraph, in two lines.
            'description' => 'Two private training firms teach spoken English to students of Punjab Education Foundation partner schools. '
                .'SMU field teams count the students present against those registered and note their average English score; the issues found go to the department, which responds.',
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

    // Visits worth double-checking before their figures are relied on, from the design's own checks.
    private function dataChecks(): array
    {
        $visits = self::TABLE;
        $sameSchool = "SELECT 1 FROM {$visits} AS other WHERE other.school_code = {$visits}.school_code AND other.id <> {$visits}.id";
        $figures = ['training_sessions_completed', 'registered_students', 'present_students', 'average_score'];
        $differs = implode(' OR ', array_map(
            fn ($column) => "COALESCE(other.{$column}, -1) <> COALESCE({$visits}.{$column}, -1)",
            $figures
        ));

        return [
            'not_in_list' => [
                'label' => 'School code not in the department sheet',
                'rule' => 'listed.school_code IS NULL',
            ],
            'repeated' => [
                'label' => 'School listed more than once',
                'rule' => "EXISTS ({$sameSchool})",
            ],
            'repeated_differs' => [
                'label' => 'Listed more than once, with different figures',
                'rule' => "EXISTS ({$sameSchool} AND ({$differs}))",
            ],
            'present_above' => [
                'label' => 'Students present above registered',
                'rule' => 'present_students > registered_students',
            ],
            'share_differs' => [
                'label' => '% present differs from present ÷ registered',
                'rule' => 'registered_students > 0 AND present_students IS NOT NULL AND present_students_share IS NOT NULL'
                    .' AND ABS(present_students_share - present_students * 1.0 / registered_students) > 0.005',
            ],
            'score_above' => [
                'label' => 'Average score above 10',
                'rule' => 'average_score > 10',
            ],
            'no_gps' => [
                'label' => 'No map location',
                'rule' => "{$visits}.latitude IS NULL OR {$visits}.longitude IS NULL",
            ],
        ];
    }

    // Our visits, joined to the department's list by school code to tell which schools are on it. A district is
    // chosen as the findings show it: the school's district in the department sheet, and the visit's own district
    // for a school not in that sheet. A visit with no date is left out once dates are chosen, as on the findings.
    private function visits(array $filters): Builder
    {
        return SpokenEnglishVisit::query()
            ->leftJoin(self::SCHOOLS.' AS listed', 'listed.school_code', '=', self::TABLE.'.school_code')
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
        $sort = self::VISIT_COLUMNS[$table['sort']]['sort'] ?? $table['sort'];

        return $this->visits($filters)
            ->when($table['search'] !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where(self::TABLE.'.school_code', 'like', "%{$search}%")
                        ->orWhere(self::TABLE.'.school_name', 'like', "%{$search}%")
                        ->orWhere(self::TABLE.'.district', 'like', "%{$search}%")
                        ->orWhere(self::TABLE.'.tehsil', 'like', "%{$search}%");
                });
            })
            ->when(
                $table['check'] !== '',
                fn ($query) => $query->whereRaw('('.$this->dataChecks()[$table['check']]['rule'].')')
            )
            ->orderBy(self::TABLE.'.'.$sort, $table['dir'])
            ->orderBy(self::TABLE.'.entry')
            ->orderBy(self::TABLE.'.id');
    }
}
