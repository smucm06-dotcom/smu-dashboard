<?php

namespace App\Http\Controllers\Initiatives\HousingUrbanDevelopment;

use App\Dashboards\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharDashboard;
use App\Http\Controllers\CallCenter\CallCenterUploadController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Models\CallCenterUpload;
use App\Models\Initiative;
use App\Models\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharCall;
use App\Support\InitiativeCards\HasCardFigures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

// Apni Chhat Apna Ghar, a call center campaign: the "Apni Chhat Apna Ghar Call Center Feedback" design, worked out
// on the server from the uploads (ApniChhatApnaGharDashboard), with the four uploads and every call below it in
// place of the design's "About the data".
class ApniChhatApnaGharController extends Controller implements HasCardFigures
{
    // Filters, CSV download and the figures' download work as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'hudphe_apni_chhat_apna_ghar';

    // Every column kept from our calls file, in its order, under its own headings, then whether the beneficiary
    // was found in the department's list and the district the call counts in. CNIC and phone numbers are shown
    // partly hidden. "Details of Person Who Demanded Bribe" is kept but never shown (the design does not show it).
    // "sort" names the column a shown value sorts by.
    private const RECORD_COLUMNS = [
        'source_sr' => ['label' => 'Sr. No', 'type' => 'number'],
        'call_date' => ['label' => 'Call Date', 'type' => 'date', 'csv_format' => 'Y-m-d'],
        'application_number' => ['label' => 'Application Number', 'type' => 'text'],
        'name' => ['label' => 'Beneficiary Name', 'type' => 'text'],
        'cnic_shown' => ['label' => 'CNIC', 'type' => 'text', 'sort' => 'cnic'],
        'phone_shown' => ['label' => 'Phone', 'type' => 'text', 'sort' => 'phone'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'loan_approved' => ['label' => 'Loan Approved', 'type' => 'number'],
        'loan_disbursed' => ['label' => 'Loan Disbursed', 'type' => 'number'],
        'tranche_status' => ['label' => 'Tranche Status', 'type' => 'text'],
        'mfi' => ['label' => 'MFI', 'type' => 'text'],
        'second_tranche_date' => ['label' => 'Second Tranche Date', 'type' => 'date', 'csv_format' => 'Y-m-d'],
        'loan_category' => ['label' => 'Loan Category', 'type' => 'text'],
        'call_status' => ['label' => 'Call Status', 'type' => 'text'],
        'survey_form' => ['label' => 'Survey Form', 'type' => 'text'],
        'installment_received' => ['label' => 'Installment Received?', 'type' => 'text'],
        'house_completed' => ['label' => 'House Completed?', 'type' => 'text'],
        'satisfied_programme' => ['label' => 'Satisfied with Programme?', 'type' => 'text'],
        'first_installment_received' => ['label' => '1st Installment Received?', 'type' => 'text'],
        'construction_started' => ['label' => 'House Construction Started?', 'type' => 'text'],
        'construction_stage' => ['label' => 'Construction Stage', 'type' => 'text'],
        'second_installment_received' => ['label' => '2nd Installment Received?', 'type' => 'text'],
        'bop_staff_cooperative' => ['label' => 'BOP Branch Staff Cooperative?', 'type' => 'text'],
        'mfi_team_cooperative' => ['label' => 'MFI / Institution Team Cooperative?', 'type' => 'text'],
        'faced_delay' => ['label' => 'Faced Delay / Difficulty / Bribe Demand?', 'type' => 'text'],
        'satisfied_overall' => ['label' => 'Satisfied with Loan Process Overall?', 'type' => 'text'],
        'remarks' => ['label' => 'Remarks', 'type' => 'text'],
        'any_other_issue' => ['label' => 'Any Other Issue', 'type' => 'text'],
        'same_call_again' => ['label' => 'Same Call on Another Date?', 'type' => 'text'],
        'listed_text' => ['label' => "In the department's list", 'type' => 'text', 'sort' => 'beneficiary_id'],
        'counted_district' => ['label' => 'District counted in', 'type' => 'text'],
    ];

    // Everything shown for a call when its row is opened.
    private const RECORD_DETAILS = [
        'source_sr' => 'Sr. No',
        'call_date' => 'Call Date',
        'application_number' => 'Application Number',
        'name' => 'Beneficiary Name',
        'cnic_shown' => 'CNIC',
        'phone_shown' => 'Phone',
        'district' => 'District',
        'loan_approved' => 'Loan Approved',
        'loan_disbursed' => 'Loan Disbursed',
        'tranche_status' => 'Tranche Status',
        'mfi' => 'MFI',
        'second_tranche_date' => 'Second Tranche Date',
        'loan_category' => 'Loan Category',
        'call_status' => 'Call Status',
        'survey_form' => 'Survey Form',
        'installment_received' => 'Installment Received?',
        'house_completed' => 'House Completed?',
        'satisfied_programme' => 'Satisfied with Programme?',
        'first_installment_received' => '1st Installment Received?',
        'construction_started' => 'House Construction Started?',
        'construction_stage' => 'Construction Stage',
        'second_installment_received' => '2nd Installment Received?',
        'bop_staff_cooperative' => 'BOP Branch Staff Cooperative?',
        'mfi_team_cooperative' => 'MFI / Institution Team Cooperative?',
        'faced_delay' => 'Faced Delay / Difficulty / Bribe Demand?',
        'satisfied_overall' => 'Satisfied with Loan Process Overall?',
        'remarks' => 'Remarks',
        'any_other_issue' => 'Any Other Issue',
        'same_call_again' => 'Same Call on Another Date?',
        'listed_text' => "In the department's list",
        'counted_district' => 'District counted in',
        'file_name' => 'Uploaded in file',
    ];

    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    // Sent by the page when only the records table needs refreshing.
    private const RECORDS_HEADER = 'X-Psrp-Records';

    public function __construct(private ApniChhatApnaGharDashboard $dashboard)
    {
    }

    public function show(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $filters = $this->filters($request);
        $table = $this->tableOptions($request);

        $records = [
            'initiative' => $initiative,
            'filters' => $filters,
            'table' => $table,
            'totals' => ['visits' => ApniChhatApnaGharCall::count()],
            'dataChecks' => $this->dataCheckCounts($filters),
            'records' => $this->callRecords($filters, $table)
                ->paginate($table['per_page'])
                ->withQueryString()
                ->fragment('psrp-records'),
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route('initiatives.apni-chhat-apna-ghar.export', ['initiative' => $initiative] + $request->except(['page', 'per_page'])),
            'searchHint' => 'Name, CNIC, phone, application number, district, MFI or remarks',
            'detailFields' => self::RECORD_DETAILS,
            'recordFields' => ['title' => 'name', 'sr' => 'source_sr', 'district' => 'counted_district', 'date' => 'call_date'],
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('call_center.shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        return response()
            ->view('initiatives.housing_urban_development.apni_chhat_apna_ghar.show', $records + [
                'topbar' => $this->topbar($initiative),
                'files' => $initiative->filesByType(),
                'uploads' => $this->uploads($request, $initiative),
            ])
            ->header('Vary', self::RECORDS_HEADER);
    }

    // The design's figures for all of Punjab and each district, for the chosen dates.
    public function data(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $filters = $this->filters($request);
        $dashboard = $this->dashboard;

        return $this->dashboardData($request, new class($dashboard, $filters['from'], $filters['to'])
        {
            public function __construct(private ApniChhatApnaGharDashboard $dashboard, private string $from, private string $to)
            {
            }

            public function data(): array
            {
                return $this->dashboard->data($this->from, $this->to);
            }

            public function version(): string
            {
                return $this->dashboard->version().'-'.$this->from.'-'.$this->to;
            }
        });
    }

    public function export(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $table = $this->tableOptions($request);

        return $this->downloadCsv(
            $this->callRecords($this->filters($request), $table)->cursor(),
            $table['columns'],
            'apni-chhat-apna-ghar-calls-'.now()->format('Y-m-d').'.csv'
        );
    }

    // The card on the Call Center page shows this page's banner figures, counted the same way.
    public function cardFigures(Initiative $initiative): array
    {
        return $this->topbar($initiative)['stats'];
    }

    public function cardFiguresVersion(): string
    {
        return $this->dashboard->version();
    }

    // The design's four cards, with their lines, numbered by the page's styles (the user, 4 Dec 2026: "the cards
    // will stay exactly the same along with sub text"). They show all of Punjab here, and the page's script keeps
    // them in step with its filters.
    private function topbar(Initiative $initiative): array
    {
        $data = $this->dashboard->data();
        $g = $data['agg']['ALL'];
        $calls = array_sum(array_column($g['sets'], 'calls'));
        $month = static fn (?string $date) => $date === null ? '' : date('M Y', strtotime($date));
        $share = static fn (int $a, int $b) => $b ? round($a / $b * 100).'%' : '–';

        return [
            'title' => $initiative->name,
            // The design's opening paragraph, in short (the user, 4 Dec 2026).
            'description' => 'The SMU call center calls people who got an interest-free housing loan about their installments, construction and bank / MFI staff. '
                .'Problems go to the department, and people are called again later.',
            'stats' => [
                [
                    'label' => 'Beneficiaries in the department list',
                    'value' => $g['dep'],
                    'info' => "Loan beneficiaries in the department's file",
                    'id' => 'c-dep',
                ],
                [
                    'label' => 'Beneficiaries called',
                    'value' => $g['people'],
                    'info' => 'Unique beneficiaries (one CNIC each). '.$share($g['called_dep'], $g['dep']).' of the department list',
                    'id' => 'c-ppl',
                ],
                [
                    'label' => 'Calls made',
                    'value' => $calls,
                    'info' => $data['meta']['first'] === null ? 'In three rounds of questions' : $month($data['meta']['first']).' to '.$month($data['meta']['last']).', in three rounds of questions',
                    'id' => 'c-calls',
                ],
                [
                    'label' => 'Repeat calls',
                    'value' => $calls - $g['people'],
                    'info' => 'Calls to someone already called before. '.number_format($g['rep']).' beneficiaries ('.$share($g['rep'], $g['people']).') were called more than once',
                    'id' => 'c-rep',
                ],
            ],
        ];
    }

    // The background uploads still being read, and the latest result not yet shown to whoever uploaded it.
    private function uploads(Request $request, Initiative $initiative): array
    {
        $running = CallCenterUpload::where('initiative_id', $initiative->id)
            ->unfinished()
            ->latest('id')
            ->first();

        $result = CallCenterUpload::where('initiative_id', $initiative->id)
            ->where('uploaded_by', $request->user()->id)
            ->whereIn('status', [CallCenterUpload::STATUS_DONE, CallCenterUpload::STATUS_FAILED])
            ->whereNull('result_seen_at')
            ->latest('id')
            ->first();

        $result?->update(['result_seen_at' => now()]);

        return [
            'running' => $running === null || $running->hasStalled() ? null : CallCenterUploadController::status($running),
            'result' => $result,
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
            'columns' => self::RECORD_COLUMNS,
            'sort' => array_key_exists($sort, self::RECORD_COLUMNS) ? $sort : 'source_sr',
            'dir' => $this->text($request, 'dir') === 'desc' ? 'desc' : 'asc',
            'search' => mb_substr($this->text($request, 'search'), 0, 100),
            'check' => array_key_exists($check, $this->dataChecks()) ? $check : '',
            'per_page' => in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 25,
        ];
    }

    // Calls worth a second look, as SQL with their bindings.
    private function dataChecks(): array
    {
        $unknown = $this->remarksNotInDesign();
        $notCounted = $this->remarksMatching(fn ($text) => in_array(ApniChhatApnaGharDashboard::normal($text), ApniChhatApnaGharDashboard::NOT_COUNTED, true));
        $forms = $this->formsNotKnown();

        return [
            'not_listed' => [
                'label' => "Not in the department's list (not counted)",
                'rule' => 'beneficiary_id IS NULL',
                'bindings' => [],
            ],
            'other_district' => [
                'label' => "District differs from the department's list",
                'rule' => "beneficiary_id IS NOT NULL AND COALESCE(TRIM(district), '') <> COALESCE(counted_district, '')",
                'bindings' => [],
            ],
            'not_connected' => [
                'label' => 'Call did not connect',
                'rule' => "LOWER(TRIM(COALESCE(call_status, ''))) <> 'connected'",
                'bindings' => [],
            ],
            'not_taken' => [
                'label' => 'Did not apply, cancelled or did not want the loan (not counted)',
                'rule' => $notCounted === [] ? '1 = 0' : 'remarks IN ('.implode(',', array_fill(0, count($notCounted), '?')).')',
                'bindings' => $notCounted,
            ],
            'other_remark' => [
                'label' => 'Remarks not in the design (counted under "Other issue")',
                'rule' => $unknown === [] ? '1 = 0' : 'remarks IN ('.implode(',', array_fill(0, count($unknown), '?')).')',
                'bindings' => $unknown,
            ],
            'other_form' => [
                'label' => 'Survey Form not one of the three question sets (not counted)',
                'rule' => $forms === [] ? 'survey_form IS NULL' : '(survey_form IS NULL OR survey_form IN ('.implode(',', array_fill(0, count($forms), '?')).'))',
                'bindings' => $forms,
            ],
        ];
    }

    // The Remarks written in the call files that the design does not read.
    private function remarksNotInDesign(): array
    {
        return $this->remarksMatching(fn ($text) => ! ApniChhatApnaGharDashboard::knownRemark($text));
    }

    private function remarksMatching(callable $test): array
    {
        return ApniChhatApnaGharCall::query()
            ->whereNotNull('remarks')
            ->distinct()
            ->pluck('remarks')
            ->filter($test)
            ->values()
            ->all();
    }

    // The Survey Forms that name none of the three question sets.
    private function formsNotKnown(): array
    {
        return ApniChhatApnaGharCall::query()
            ->whereNotNull('survey_form')
            ->distinct()
            ->pluck('survey_form')
            ->filter(fn ($form) => ApniChhatApnaGharDashboard::round($form) < 0)
            ->values()
            ->all();
    }

    private function dataCheckCounts(array $filters): array
    {
        $checks = $this->dataChecks();
        $totals = [];
        $bindings = [];

        foreach ($checks as $key => $check) {
            $totals[] = "SUM(CASE WHEN ({$check['rule']}) THEN 1 ELSE 0 END) AS {$key}";
            array_push($bindings, ...$check['bindings']);
        }

        $counts = $this->calls($filters)->toBase()->selectRaw(implode(', ', $totals), $bindings)->first();

        return collect($checks)
            ->map(fn ($check, $key) => ['label' => $check['label'], 'count' => (int) ($counts->{$key} ?? 0)])
            ->all();
    }

    // The page's filters: the district the call counts in (the department's list's, as on the figures) and the
    // Call Date.
    private function calls(array $filters): Builder
    {
        return ApniChhatApnaGharCall::query()
            ->when($filters['district'] !== '', function ($query) use ($filters) {
                $filters['district'] === ApniChhatApnaGharDashboard::NO_DISTRICT
                    ? $query->whereNull('counted_district')
                    : $query->where('counted_district', $filters['district']);
            })
            ->when($filters['from'] !== '', fn ($query) => $query->where('call_date', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->where('call_date', '<=', $filters['to']));
    }

    private function callRecords(array $filters, array $table): Builder
    {
        $search = addcslashes($table['search'], '\\%_');
        $check = $table['check'] === '' ? null : $this->dataChecks()[$table['check']];
        $sort = self::RECORD_COLUMNS[$table['sort']]['sort'] ?? $table['sort'];

        return $this->calls($filters)
            ->with(['file:id,original_name'])
            ->when($table['search'] !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    foreach (['name', 'cnic', 'phone', 'application_number', 'district', 'mfi', 'remarks'] as $column) {
                        $query->orWhere($column, 'like', "%{$search}%");
                    }
                });
            })
            ->when($check !== null, fn ($query) => $query->whereRaw('('.$check['rule'].')', $check['bindings']))
            ->orderBy($sort, $table['dir'])
            ->orderBy('id');
    }
}
