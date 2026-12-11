<?php

namespace App\Http\Controllers\Initiatives\SpecializedHealthcare;

use App\Dashboards\Initiatives\SpecializedHealthcare\TertiaryHospitalsDashboard;
use App\Http\Controllers\CallCenter\CallCenterUploadController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\Concerns\ManagesPsrpVisits;
use App\Models\CallCenterUpload;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Initiatives\SpecializedHealthcare\TertiaryHospitalCall;
use App\Support\InitiativeCards\HasCardFigures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

// Tertiary Hospitals Patient Feedback, a call center campaign: its findings, worked out on the server from the
// call files (TertiaryHospitalsDashboard), laid out as the Honhaar page, with the three uploads and every call below.
class TertiaryHospitalsFeedbackController extends Controller implements HasCardFigures
{
    // Filters and the CSV download work as on the other initiative pages.
    use ManagesPsrpVisits;

    private const TABLE = 'shcme_tertiary_hospitals_feedback';

    // Every column of our calls file, in its order, under its own headings, then what the Call Status means.
    // Phone numbers are shown partly hidden. "sort" names the column a shown value sorts by.
    private const RECORD_COLUMNS = [
        'sr_no' => ['label' => 'SR. NO', 'type' => 'number'],
        'name' => ['label' => 'NAME', 'type' => 'text'],
        'phone_shown' => ['label' => 'PHONE', 'type' => 'text', 'sort' => 'phone'],
        'district' => ['label' => 'DISTRICT', 'type' => 'text'],
        'mrn' => ['label' => 'MRN', 'type' => 'text'],
        'visit_date' => ['label' => 'DATE', 'type' => 'text'],
        'hospital_name' => ['label' => 'HOSPITAL NAME', 'type' => 'text'],
        'tehsil' => ['label' => 'TEHSIL', 'type' => 'text'],
        'clinic' => ['label' => 'CLINIC', 'type' => 'text'],
        'section' => ['label' => 'SECTION', 'type' => 'text'],
        'department' => ['label' => 'DEPARTMENT', 'type' => 'text'],
        'call_status' => ['label' => 'CALL STATUS', 'type' => 'text'],
        'doctor_behavior_good' => ['label' => "DOCTOR'S BEHAVIOR GOOD?", 'type' => 'text'],
        'free_medicines_received' => ['label' => 'FREE MEDICINES RECEIVED?', 'type' => 'text'],
        'satisfied_with_service' => ['label' => "SATISFIED WITH HOSPITAL'S SERVICE?", 'type' => 'text'],
        'remarks' => ['label' => 'REMARKS', 'type' => 'text'],
        'call_result_text' => ['label' => 'Call result', 'type' => 'text', 'sort' => 'call_result'],
    ];

    // Everything kept for a call, shown when its row is opened.
    private const RECORD_DETAILS = [
        'sr_no' => 'SR. NO',
        'name' => 'NAME',
        'phone_shown' => 'PHONE',
        'district' => 'DISTRICT',
        'mrn' => 'MRN',
        'visit_date' => 'DATE (patient visit)',
        'hospital_name' => 'HOSPITAL NAME',
        'tehsil' => 'TEHSIL',
        'clinic' => 'CLINIC',
        'section' => 'SECTION',
        'department' => 'DEPARTMENT',
        'call_status' => 'CALL STATUS',
        'doctor_behavior_good' => "DOCTOR'S BEHAVIOR GOOD?",
        'free_medicines_received' => 'FREE MEDICINES RECEIVED?',
        'satisfied_with_service' => "SATISFIED WITH HOSPITAL'S SERVICE?",
        'remarks' => 'REMARKS',
        'call_result_text' => 'Call result',
        'file_name' => 'Uploaded in file',
    ];

    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    // The longest the records table's search or sort may take (milliseconds), within the web server's 60 seconds.
    private const RECORDS_TIME_LIMIT_MS = 25000;

    // Sent by the page when only the records table needs refreshing.
    private const RECORDS_HEADER = 'X-Psrp-Records';

    public function __construct(private TertiaryHospitalsDashboard $dashboard)
    {
    }

    public function show(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $filters = $this->filters($request);
        $table = $this->tableOptions($request);
        $totals = $this->dashboard->totals();
        $counts = $this->dashboard->checkCounts($filters);

        // Counting a million rows for every page of the table is slow, so with no search the counts already
        // worked out are used. A search or sort that would run too long over millions of calls is stopped in
        // time, with a note, so the page never times out.
        $recordsNote = null;
        $page = $this->withinTime(
            fn () => $this->callRecords($filters, $table)
                ->paginate($table['per_page'], total: $this->knownTotal($table, $counts))
                ->withQueryString()
                ->fragment('psrp-records'),
            $recordsNote,
            $table['per_page']
        );

        $records = [
            'initiative' => $initiative,
            'filters' => $filters,
            'table' => $table,
            'totals' => ['visits' => $totals['calls']],
            'dataChecks' => $this->dataCheckCounts($counts),
            'records' => $page,
            'recordsNote' => $recordsNote,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'exportUrl' => route('initiatives.tertiary-hospitals-feedback.export', ['initiative' => $initiative] + $request->except(['page', 'per_page'])),
            'searchHint' => 'Name, phone, MRN, hospital or district',
            'detailFields' => self::RECORD_DETAILS,
            'recordFields' => ['title' => 'name', 'sr' => 'sr_no', 'district' => 'hospital_name', 'date' => null],
        ];

        if ($request->hasHeader(self::RECORDS_HEADER)) {
            return response()
                ->view('call_center.shared.records', $records)
                ->header('Vary', self::RECORDS_HEADER);
        }

        return response()
            ->view('initiatives.specialized_healthcare.tertiary_hospitals_feedback.show', $records + [
                'topbar' => $this->topbar($initiative),
                'files' => $initiative->filesByType(),
                'uploads' => $this->uploads($request, $initiative),
            ])
            ->header('Vary', self::RECORDS_HEADER);
    }

    // The page's figures for all of Punjab and each district, for the chosen visit dates.
    public function data(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $filters = $this->filters($request);
        // Quick: added up from the summary tables. While the patients are still being counted the answer says so
        // (meta.pending), and its version differs from the finished one, so the browser does not keep it.
        $data = $this->dashboard->data($filters['from'], $filters['to']);
        $version = $this->dashboard->version().'-'.$filters['from'].'-'.$filters['to'].'-'.($data['meta']['pending'] ? 'counting' : 'done');

        return $this->dashboardData($request, new class($data, $version)
        {
            public function __construct(private array $figures, private string $tag)
            {
            }

            public function data(): array
            {
                return $this->figures;
            }

            public function version(): string
            {
                return $this->tag;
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
            'tertiary-hospitals-feedback-calls-'.now()->format('Y-m-d').'.csv'
        );
    }

    // The card on the Call Center page shows this page's banner figures, counted the same way.
    public function cardFigures(Initiative $initiative): array
    {
        return $this->topbar($initiative)['stats'];
    }

    // While the patients are still being counted the figures are not final, so they are not kept as they are.
    public function cardFiguresVersion(): string
    {
        return $this->dashboard->version().'-'.($this->dashboard->data()['meta']['pending'] ? 'counting' : 'done');
    }

    // Five cards, numbered by the page's styles, from the call files and the uploaded reports. They show all of
    // Punjab here, and the page's script keeps the first four in step with its filters.
    private function topbar(Initiative $initiative): array
    {
        $totals = $this->dashboard->totals();
        [$yes, $no] = $this->dashboard->data()['agg']['ALL']['sat'];

        return [
            'title' => $initiative->name,
            'description' => 'The call center phones patients of the tertiary care hospitals and asks about their visit: '
                .'the doctor\'s behaviour, free medicines, and whether they are satisfied with the hospital\'s service.',
            'stats' => [
                array_filter([
                    'label' => 'Calls made',
                    'value' => $totals['calls'],
                    'extra' => $totals['calls'] === 0 ? null : new HtmlString('<b>'.number_format($totals['hospitals']).'</b> hospitals'),
                    'id' => 'c-calls',
                ], fn ($item) => $item !== null),
                [
                    'label' => 'Patients called',
                    'value' => $totals['people'],
                    'info' => 'Each phone number counted once',
                    'id' => 'c-people',
                ],
                array_filter([
                    'label' => 'Calls connected',
                    'value' => $totals['connected'],
                    'info' => $totals['calls'] === 0 ? null : number_format(100 * $totals['connected'] / $totals['calls'], 1).'% of calls made',
                    'id' => 'c-connected',
                ], fn ($item) => $item !== null),
                [
                    'label' => 'Satisfaction rate',
                    'value' => $yes + $no === 0 ? null : 100 * $yes / ($yes + $no),
                    'display' => $yes + $no === 0 ? '—' : number_format(100 * $yes / ($yes + $no), 1).'%',
                    'info' => 'Patients who said yes to "Satisfied with the hospital\'s service?"',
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

    // The background upload still being read, and the latest result not yet shown to whoever uploaded it.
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
            'sort' => array_key_exists($sort, self::RECORD_COLUMNS) ? $sort : 'id',
            'dir' => $this->text($request, 'dir') === 'desc' ? 'desc' : 'asc',
            'search' => mb_substr($this->text($request, 'search'), 0, 100),
            'check' => array_key_exists($check, $this->dashboard->dataChecks()) ? $check : '',
            'per_page' => in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 25,
        ];
    }

    // The number of rows the table shows, when it is already known.
    private function knownTotal(array $table, array $counts): ?int
    {
        return $table['search'] !== '' ? null : ($counts[$table['check'] === '' ? 'all' : $table['check']] ?? null);
    }

    // Each data check's label and how many calls it finds.
    private function dataCheckCounts(array $counts): array
    {
        return collect($this->dashboard->dataChecks())
            ->map(fn ($check, $key) => ['label' => $check['label'], 'count' => $counts[$key] ?? 0])
            ->all();
    }

    // Runs the records table's queries with MySQL's time limit for a SELECT, well inside the web server's 60
    // seconds. When it is reached, the table shows no rows and a note saying how to narrow the search.
    private function withinTime(callable $query, ?string &$note, int $perPage): LengthAwarePaginator
    {
        DB::statement('SET SESSION MAX_EXECUTION_TIME = '.self::RECORDS_TIME_LIMIT_MS);

        try {
            return $query();
        } catch (QueryException $e) {
            // 3024: the time limit was reached.
            if ((int) ($e->errorInfo[1] ?? 0) !== 3024) {
                throw $e;
            }

            $note = 'This search or sort goes through millions of calls and took too long, so it was stopped. '
                .'Choose a district or dates above, or search for something more exact (a full phone number or MRN), and try again.';

            return (new LengthAwarePaginator([], 0, $perPage, 1, ['path' => LengthAwarePaginator::resolveCurrentPath()]))
                ->withQueryString()
                ->fragment('psrp-records');
        } finally {
            DB::statement('SET SESSION MAX_EXECUTION_TIME = 0');
        }
    }

    private function callRecords(array $filters, array $table): Builder
    {
        $search = addcslashes($table['search'], '\\%_');
        $check = $table['check'] === '' ? null : $this->dashboard->dataChecks()[$table['check']];
        $sort = self::RECORD_COLUMNS[$table['sort']]['sort'] ?? $table['sort'];

        return $this->dashboard->filtered(TertiaryHospitalCall::query(), $filters)
            ->with('file:id,original_name')
            ->when($table['search'] !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    foreach (['name', 'phone', 'mrn', 'hospital_name', 'district', 'remarks'] as $column) {
                        $query->orWhere($column, 'like', "%{$search}%");
                    }
                });
            })
            ->when($check !== null, fn ($query) => $query->whereRaw('('.$check['rule'].')', $check['bindings']))
            ->orderBy($sort, $table['dir'])
            ->orderBy('id');
    }
}
