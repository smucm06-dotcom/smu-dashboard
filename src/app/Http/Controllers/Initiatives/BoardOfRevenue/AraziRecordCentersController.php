<?php

namespace App\Http\Controllers\Initiatives\BoardOfRevenue;

use App\Dashboards\Initiatives\BoardOfRevenue\AraziRecordCentersDashboard;
use App\Http\Controllers\CallCenter\CallCenterUploadController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Models\CallCenterUpload;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Initiatives\BoardOfRevenue\AraziRecordCenterCall;
use App\Support\InitiativeCards\HasCardFigures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;

// Board of Revenue Arazi Record Centers, a call center campaign: the "BOR Arazi Record Centers Call Center
// Feedback" design, worked out on the server from the uploads (AraziRecordCentersDashboard), with the four
// uploads and every call below it in place of the design's "About the data".
class AraziRecordCentersController extends Controller implements HasCardFigures
{
    // Filters, CSV download and the figures' download work as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'bor_arazi_record_centers';

    // Every column of our calls file, in its order, under its own headings, then whether the citizen was found in
    // the department's list. CNIC and phone numbers are shown partly hidden. "Name of Person Demanded Bribe" is
    // kept but never shown (the user, 2 Dec 2026). "sort" names the column a shown value sorts by.
    private const RECORD_COLUMNS = [
        'source_sr' => ['label' => 'Compiled Sr. No', 'type' => 'number'],
        'name' => ['label' => 'Beneficiary Name', 'type' => 'text'],
        'cnic_shown' => ['label' => 'CNIC', 'type' => 'text', 'sort' => 'cnic'],
        'phone_shown' => ['label' => 'Contact No', 'type' => 'text', 'sort' => 'phone'],
        'contact_valid' => ['label' => 'Contact Valid?', 'type' => 'text'],
        'district' => ['label' => 'District', 'type' => 'text'],
        'division' => ['label' => 'Division', 'type' => 'text'],
        'tehsil' => ['label' => 'Tehsil', 'type' => 'text'],
        'mauza' => ['label' => 'Mauza', 'type' => 'text'],
        'service_center' => ['label' => 'Service Center', 'type' => 'text'],
        'service_date' => ['label' => 'Service Date', 'type' => 'date', 'csv_format' => 'Y-m-d'],
        'service_type' => ['label' => 'Service Type', 'type' => 'text'],
        'call_status' => ['label' => 'Call Status', 'type' => 'text'],
        'call_status_grouped' => ['label' => 'Call Status (grouped)', 'type' => 'text'],
        'visited' => ['label' => 'Visited Arazi Center / Patwari?', 'type' => 'text'],
        'staff_ok' => ['label' => 'Staff Behaviour OK?', 'type' => 'text'],
        'documents_received' => ['label' => 'Required Documents/Certificate Received?', 'type' => 'text'],
        'bribe' => ['label' => 'Bribe Demanded/Paid?', 'type' => 'text'],
        'satisfied' => ['label' => 'Satisfied with Service?', 'type' => 'text'],
        'remarks' => ['label' => 'Remarks / Issue (cleaned)', 'type' => 'text'],
        'listed_text' => ['label' => "In the department's list", 'type' => 'text', 'sort' => 'citizen_id'],
    ];

    // Everything shown for a call when its row is opened.
    private const RECORD_DETAILS = [
        'source_sr' => 'Compiled Sr. No',
        'name' => 'Beneficiary Name',
        'cnic_shown' => 'CNIC',
        'phone_shown' => 'Contact No',
        'contact_valid' => 'Contact Valid?',
        'district' => 'District',
        'division' => 'Division',
        'tehsil' => 'Tehsil',
        'mauza' => 'Mauza',
        'service_center' => 'Service Center',
        'service_date' => 'Service Date',
        'service_type' => 'Service Type',
        'call_status' => 'Call Status',
        'call_status_grouped' => 'Call Status (grouped)',
        'visited' => 'Visited Arazi Center / Patwari?',
        'staff_ok' => 'Staff Behaviour OK?',
        'documents_received' => 'Required Documents/Certificate Received?',
        'bribe' => 'Bribe Demanded/Paid?',
        'satisfied' => 'Satisfied with Service?',
        'remarks' => 'Remarks / Issue (cleaned)',
        'listed_text' => "In the department's list",
        'list_mauza' => "Mauza in the department's list",
        'file_name' => 'Uploaded in file',
    ];

    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    // Sent by the page when only the records table needs refreshing.
    private const RECORDS_HEADER = 'X-Psrp-Records';

    public function __construct(private AraziRecordCentersDashboard $dashboard)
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
            'totals' => ['visits' => AraziRecordCenterCall::count()],
            'dataChecks' => $this->dataCheckCounts($filters),
            'records' => $this->callRecords($filters, $table)
                ->paginate($table['per_page'])
                ->withQueryString()
                ->fragment('psrp-records'),
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route('initiatives.arazi-record-centers.export', ['initiative' => $initiative] + $request->except(['page', 'per_page'])),
            'searchHint' => 'Name, CNIC, phone, district, tehsil, mauza or remarks',
            'detailFields' => self::RECORD_DETAILS,
            'recordFields' => ['title' => 'name', 'sr' => 'source_sr', 'district' => 'district', 'date' => 'service_date'],
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('call_center.shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        return response()
            ->view('initiatives.board_of_revenue.arazi_record_centers.show', $records + [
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
            public function __construct(private AraziRecordCentersDashboard $dashboard, private string $from, private string $to)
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
            'arazi-record-centers-calls-'.now()->format('Y-m-d').'.csv'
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

    // The design's cards (without "Calls connected", the user, 2 Dec 2026) and the reports sent, numbered by
    // the page's styles, with the design's lines under them. They show all of Punjab here, and the page's script
    // keeps the first three in step with its filters.
    private function topbar(Initiative $initiative): array
    {
        $data = $this->dashboard->data();
        $g = $data['agg']['ALL'];
        $months = $data['meta']['months'];
        $span = $data['meta']['span_months'];
        $rate = $g['fb'] ? ($g['fb'] - $g['iss']) / $g['fb'] * 100 : null;
        $month = static fn (string $m) => date('M Y', strtotime($m.'-01'));

        return [
            'title' => $initiative->name,
            // The design's opening paragraph, in short.
            'description' => 'The SMU call center asks citizens who went to an Arazi Record Center or a patwari whether they got their land record documents, '
                .'how the staff treated them and whether a bribe was asked for. The problems found are sent to the Board of Revenue for action.',
            'stats' => [
                [
                    'label' => 'Calls dialed',
                    'value' => $g['calls'],
                    'info' => $months === [] ? 'Including repeat calls' : $month($months[0]).' to '.$month(end($months)).', including repeat calls',
                    'extra' => new HtmlString('<b>'.number_format($span ? round($g['calls'] / $span) : 0).'</b> calls a month on average, over the '.$span.' months since calls started'),
                    'id' => 'c-calls',
                ],
                [
                    'label' => 'Citizens who gave feedback',
                    'value' => $g['fb'],
                    'info' => 'Each citizen counted once. The rest had not gone to the center or could not be reached',
                    'id' => 'c-fb',
                ],
                [
                    'label' => 'Satisfaction rate',
                    'value' => $rate,
                    'display' => $rate === null ? '—' : number_format($rate, 1).'%',
                    'info' => 'Citizens who gave feedback and reported no issue. Everyone who reported an issue counts as not satisfied',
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
        $statuses = array_keys(AraziRecordCentersDashboard::STATUS_CODES);
        $unknown = $this->remarksWithNewLabels();
        $answers = [];
        $answerBindings = [];

        foreach (AraziRecordCentersDashboard::QUESTIONS as [$column, $labels]) {
            if ($column === 'visited') {
                continue;
            }
            $answers[] = "({$column} IS NOT NULL AND {$column} NOT IN (".implode(',', array_fill(0, count($labels), '?')).'))';
            array_push($answerBindings, ...$labels);
        }

        return [
            'not_listed' => [
                'label' => "Not in the department's list",
                'rule' => 'citizen_id IS NULL',
                'bindings' => [],
            ],
            'no_cnic' => [
                'label' => 'No CNIC',
                'rule' => 'citizen_key IS NULL',
                'bindings' => [],
            ],
            'no_mauza' => [
                'label' => "No Mauza in the call file or the department's list",
                'rule' => "(mauza IS NULL OR TRIM(mauza) = '') AND NOT EXISTS (SELECT 1 FROM bor_arazi_record_centers_citizens l WHERE l.id = citizen_id AND l.mauza IS NOT NULL AND TRIM(l.mauza) <> '')",
                'bindings' => [],
            ],
            'other_visited' => [
                'label' => 'Visited answer not Yes, No or Not applied',
                'rule' => 'visited IS NOT NULL AND visited NOT IN (?, ?, ?)',
                'bindings' => ['Yes', 'No', 'Not applied'],
            ],
            'other_answer' => [
                'label' => 'Another answer not one of those counted',
                'rule' => implode(' OR ', $answers),
                'bindings' => $answerBindings,
            ],
            'other_remark' => [
                'label' => 'Remarks label not in the design (counted under "Other issue")',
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
                'label' => 'No Service Date',
                'rule' => 'service_date IS NULL',
                'bindings' => [],
            ],
        ];
    }

    // The Remarks written in the call files that hold a label the design does not list.
    private function remarksWithNewLabels(): array
    {
        return AraziRecordCenterCall::query()
            ->whereNotNull('remarks')
            ->distinct()
            ->pluck('remarks')
            ->filter(fn ($remarks) => array_filter(AraziRecordCentersDashboard::split($remarks), [AraziRecordCentersDashboard::class, 'isNewLabel']) !== [])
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

    // The page's filters: the call's District and its Service Date (the files have no call date). A date chosen
    // leaves out undated calls.
    private function calls(array $filters): Builder
    {
        return AraziRecordCenterCall::query()
            ->when($filters['district'] !== '', function ($query) use ($filters) {
                $filters['district'] === AraziRecordCentersDashboard::NO_DISTRICT
                    ? $query->where(fn ($q) => $q->whereNull('district')->orWhereRaw("TRIM(district) = ''"))
                    : $query->whereRaw('TRIM(district) = ?', [$filters['district']]);
            })
            ->when($filters['from'] !== '', fn ($query) => $query->where('service_date', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn ($query) => $query->where('service_date', '<=', $filters['to']));
    }

    private function callRecords(array $filters, array $table): Builder
    {
        $search = addcslashes($table['search'], '\\%_');
        $check = $table['check'] === '' ? null : $this->dataChecks()[$table['check']];
        $sort = self::RECORD_COLUMNS[$table['sort']]['sort'] ?? $table['sort'];

        return $this->calls($filters)
            ->with(['file:id,original_name', 'citizen:id,mauza'])
            ->when($table['search'] !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    foreach (['name', 'cnic', 'phone', 'district', 'tehsil', 'mauza', 'service_center', 'service_type', 'remarks'] as $column) {
                        $query->orWhere($column, 'like', "%{$search}%");
                    }
                });
            })
            ->when($check !== null, fn ($query) => $query->whereRaw('('.$check['rule'].')', $check['bindings']))
            ->orderBy($sort, $table['dir'])
            ->orderBy('id');
    }
}
