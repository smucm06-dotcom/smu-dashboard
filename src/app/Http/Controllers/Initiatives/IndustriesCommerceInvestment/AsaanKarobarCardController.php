<?php

namespace App\Http\Controllers\Initiatives\IndustriesCommerceInvestment;

use App\Dashboards\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardDashboard;
use App\Http\Controllers\CallCenter\CallCenterUploadController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Models\CallCenterUpload;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardCall;
use App\Support\InitiativeCards\HasCardFigures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;

// CM Punjab Asaan Karobar Card, a call center campaign: the "Asaan Karobar Card Call Center Feedback" design,
// worked out on the server from the uploads (AsaanKarobarCardDashboard), with the four uploads and every call
// below it in place of the design's "About the data".
class AsaanKarobarCardController extends Controller implements HasCardFigures
{
    // Filters, CSV download and the figures' download work as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'ind_asaan_karobar_card';

    // Every column of our calls file, in its order, under its own headings, then whether the call was found in
    // the department's list. CNIC and phone numbers are shown partly hidden. "sort" names the column a shown
    // value sorts by.
    private const RECORD_COLUMNS = [
        'source_sr' => ['label' => 'Sr. No', 'type' => 'number'],
        'call_date' => ['label' => 'Date', 'type' => 'date', 'csv_format' => 'Y-m-d'],
        'name' => ['label' => 'Name', 'type' => 'text'],
        'cnic_shown' => ['label' => 'CNIC', 'type' => 'text', 'sort' => 'cnic'],
        'phone_shown' => ['label' => 'Phone', 'type' => 'text', 'sort' => 'phone'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'approved_amount' => ['label' => 'Approved Amount', 'type' => 'number'],
        'call_status' => ['label' => 'Call Status', 'type' => 'text'],
        'loan_received' => ['label' => 'Loan Received?', 'type' => 'text'],
        'business_type' => ['label' => 'Type of Business', 'type' => 'text'],
        'business_name' => ['label' => 'Business Name', 'type' => 'text'],
        'benefited' => ['label' => 'Benefited from the Scheme?', 'type' => 'text'],
        'satisfied' => ['label' => 'Satisfied with the Programme?', 'type' => 'text'],
        'remarks' => ['label' => 'Remarks', 'type' => 'text'],
        'listed_text' => ['label' => "In the department's list", 'type' => 'text', 'sort' => 'matched_by'],
    ];

    // Everything kept for a call, shown when its row is opened.
    private const RECORD_DETAILS = [
        'source_sr' => 'Sr. No',
        'call_date' => 'Date',
        'name' => 'Name',
        'cnic_shown' => 'CNIC',
        'phone_shown' => 'Phone',
        'district' => 'District',
        'approved_amount' => 'Approved Amount',
        'call_status' => 'Call Status',
        'loan_received' => 'Loan Received?',
        'business_type' => 'Type of Business',
        'business_name' => 'Business Name',
        'benefited' => 'Benefited from the Scheme?',
        'satisfied' => 'Satisfied with the Programme?',
        'remarks' => 'Remarks',
        'listed_text' => "In the department's list",
        'home_district' => 'District on this page',
        'file_name' => 'Uploaded in file',
    ];

    // The questions answered Yes or No.
    private const YES_NO_COLUMNS = ['benefited', 'satisfied'];

    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    // Sent by the page when only the records table needs refreshing.
    private const RECORDS_HEADER = 'X-Psrp-Records';

    public function __construct(private AsaanKarobarCardDashboard $dashboard)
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
            'totals' => ['visits' => AsaanKarobarCardCall::count()],
            'dataChecks' => $this->dataCheckCounts($filters),
            'records' => $this->callRecords($filters, $table)
                ->paginate($table['per_page'])
                ->withQueryString()
                ->fragment('psrp-records'),
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route('initiatives.asaan-karobar-card.export', ['initiative' => $initiative] + $request->except(['page', 'per_page'])),
            'searchHint' => 'Name, CNIC, phone, business or district',
            'detailFields' => self::RECORD_DETAILS,
            'recordFields' => ['title' => 'name', 'sr' => 'source_sr', 'district' => 'home_district', 'date' => 'call_date'],
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('call_center.shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        return response()
            ->view('initiatives.industries_commerce_investment.asaan_karobar_card.show', $records + [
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
            public function __construct(private AsaanKarobarCardDashboard $dashboard, private string $from, private string $to)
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
            'asaan-karobar-card-calls-'.now()->format('Y-m-d').'.csv'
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

    // The design's four cards and the reports sent, numbered 1 to 5 by the page's styles, with the design's lines
    // under them. They show all of Punjab here, and the page's script keeps the first four in step with its
    // filters.
    private function topbar(Initiative $initiative): array
    {
        $data = $this->dashboard->data();
        $g = $data['agg']['ALL'];
        $rate = $g['fb'] ? ($g['fb'] - $g['iss']) / $g['fb'] * 100 : null;
        $percent = static fn (int $part, int $whole) => $whole ? round($part / $whole * 100).'%' : '–';

        return [
            'title' => $initiative->name,
            // The design's opening paragraph, in short.
            'description' => 'The Asaan Karobar Card gives small business owners an interest-free loan on a card, paid in installments. '
                .'The call center asked card holders whether the loan reached them, whether it helped their business, and what problems they face.',
            'stats' => [
                [
                    'label' => "Beneficiaries in the department's list",
                    'value' => $g['dep'],
                    'info' => 'Unique CNICs. Approved loans total Rs '.number_format($data['meta']['dep_amt_total'] / 1e9, 1).' billion',
                    'id' => 'c-dep',
                ],
                [
                    'label' => 'Beneficiaries called',
                    'value' => $g['students'],
                    'info' => $percent($g['students'], $g['dep']).' of the list. Each beneficiary counted once',
                    'extra' => new HtmlString('<b>'.number_format($g['calls']).'</b> calls made in all, <b>'.($g['students'] ? number_format($g['calls'] / $g['students'], 1) : '–').'</b> per beneficiary &middot; <b>'.number_format(max($g['dep'] - $g['students'], 0)).'</b> in the list not called yet'),
                    'id' => 'c-stu',
                ],
                [
                    'label' => 'Beneficiaries reached',
                    'value' => $g['fb'],
                    'info' => $percent($g['fb'], $g['students']).' of those called. The rest did not pick up, had the phone off, or the number was wrong',
                    'extra' => new HtmlString('<b>'.number_format($g['multi_conn']).'</b> reached two or more times; their latest call is counted'),
                    'id' => 'c-fb',
                ],
                [
                    'label' => 'Satisfaction rate',
                    'value' => $rate,
                    'display' => $rate === null ? '—' : number_format($rate, 1).'%',
                    'info' => 'Beneficiaries reached who reported no issue. Everyone who reported an issue counts as not satisfied',
                    'id' => 'c-sat',
                ],
                [
                    'label' => 'Reports Sent to Department',
                    'value' => InitiativeFile::where('initiative_id', $initiative->id)->where('type', InitiativeFile::TYPE_OUR_REPORT)->count(),
                    'id' => 'c-reports',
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
        $yesNo = implode(' OR ', array_map(fn ($column) => "({$column} IS NOT NULL AND {$column} NOT IN (?, ?))", self::YES_NO_COLUMNS));
        $statuses = ['connected', 'not connected', 'powered off', 'concerned person not available', 'wrong number'];
        $unknown = $this->remarksWithNewLabels();

        return [
            'not_listed' => [
                'label' => "Not in the department's list",
                'rule' => 'beneficiary_id IS NULL',
                'bindings' => [],
            ],
            'by_phone' => [
                'label' => "Found in the list by phone number, not CNIC",
                'rule' => 'matched_by = ?',
                'bindings' => ['phone'],
            ],
            'loan_other' => [
                'label' => 'Loan Received? not Yes, No or In process',
                'rule' => 'loan_received IS NOT NULL AND loan_received NOT IN (?, ?, ?)',
                'bindings' => ['Yes', 'No', 'In process'],
            ],
            'other_answer' => [
                'label' => 'Answer not Yes or No',
                'rule' => $yesNo,
                'bindings' => array_merge(...array_fill(0, count(self::YES_NO_COLUMNS), ['Yes', 'No'])),
            ],
            'other_remark' => [
                'label' => 'Remarks label not in the design (counted under "other")',
                'rule' => $unknown === [] ? '1 = 0' : 'remarks IN ('.implode(',', array_fill(0, count($unknown), '?')).')',
                'bindings' => $unknown,
            ],
            'other_status' => [
                'label' => 'Call Status not recognised',
                'rule' => 'call_status IS NOT NULL AND LOWER(TRIM(call_status)) NOT IN ('.implode(',', array_fill(0, count($statuses), '?')).')',
                'bindings' => $statuses,
            ],
            'no_status' => [
                'label' => 'No Call Status',
                'rule' => 'call_status IS NULL',
                'bindings' => [],
            ],
            'no_date' => [
                'label' => 'No Date',
                'rule' => 'call_date IS NULL',
                'bindings' => [],
            ],
        ];
    }

    // The Remarks written in the call files that hold a label the design does not list.
    private function remarksWithNewLabels(): array
    {
        $known = array_flip(array_merge(array_keys(AsaanKarobarCardDashboard::ISSUE_LABELS), AsaanKarobarCardDashboard::NOT_ISSUES));

        return AsaanKarobarCardCall::query()
            ->whereNotNull('remarks')
            ->distinct()
            ->pluck('remarks')
            ->filter(fn ($remarks) => array_diff_key(array_flip(AsaanKarobarCardDashboard::split($remarks)), $known) !== [])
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

    // The page's filters: the district a call counts in, and its date. A date chosen leaves out undated calls.
    private function calls(array $filters): Builder
    {
        return AsaanKarobarCardCall::query()
            ->when($filters['district'] !== '', function ($query) use ($filters) {
                $filters['district'] === AsaanKarobarCardDashboard::NO_DISTRICT
                    ? $query->where(fn ($q) => $q->whereNull('home_district')->orWhere('home_district', ''))
                    : $query->where('home_district', $filters['district']);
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
                    foreach (['name', 'cnic', 'phone', 'business_name', 'business_type', 'home_district', 'district', 'remarks'] as $column) {
                        $query->orWhere($column, 'like', "%{$search}%");
                    }
                });
            })
            ->when($check !== null, fn ($query) => $query->whereRaw('('.$check['rule'].')', $check['bindings']))
            ->orderBy($sort, $table['dir'])
            ->orderBy('id');
    }
}
