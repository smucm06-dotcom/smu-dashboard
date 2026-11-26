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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;

// Tertiary Hospitals Patient Feedback, a call center campaign. Until its design arrives the page has the topbar,
// the three uploads and every call below it.
class TertiaryHospitalsFeedbackController extends Controller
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

    // Sent by the page when only the records table needs refreshing.
    private const RECORDS_HEADER = 'X-Psrp-Records';

    public function __construct(private TertiaryHospitalsDashboard $dashboard)
    {
    }

    public function show(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        // No filter bar until the design arrives, so the records show every call.
        $filters = ['district' => '', 'from' => '', 'to' => ''];
        $table = $this->tableOptions($request);
        $totals = $this->dashboard->totals();

        $records = [
            'initiative' => $initiative,
            'filters' => $filters,
            'table' => $table,
            'totals' => ['visits' => $totals['calls']],
            'dataChecks' => $this->dataCheckCounts(),
            // Counting a million rows for every page of the table is slow, so with no search the totals already
            // worked out are used.
            'records' => $this->callRecords($table)
                ->paginate($table['per_page'], total: $this->knownTotal($table, $totals))
                ->withQueryString()
                ->fragment('psrp-records'),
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

    public function export(Request $request, Initiative $initiative)
    {
        $this->ensureThisInitiative($initiative);

        $table = $this->tableOptions($request);

        return $this->downloadCsv(
            $this->callRecords($table)->cursor(),
            $table['columns'],
            'tertiary-hospitals-feedback-calls-'.now()->format('Y-m-d').'.csv'
        );
    }

    // Four cards, numbered 1 to 4 by the page's styles, from the call files and the uploaded reports.
    private function topbar(Initiative $initiative): array
    {
        $totals = $this->dashboard->totals();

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
    private function knownTotal(array $table, array $totals): ?int
    {
        return match (true) {
            $table['search'] !== '' => null,
            $table['check'] === '' => $totals['calls'],
            default => $this->dashboard->checkCounts()[$table['check']] ?? null,
        };
    }

    // Each data check's label and how many calls it finds.
    private function dataCheckCounts(): array
    {
        $counts = $this->dashboard->checkCounts();

        return collect($this->dashboard->dataChecks())
            ->map(fn ($check, $key) => ['label' => $check['label'], 'count' => $counts[$key] ?? 0])
            ->all();
    }

    private function callRecords(array $table): Builder
    {
        $search = addcslashes($table['search'], '\\%_');
        $check = $table['check'] === '' ? null : $this->dashboard->dataChecks()[$table['check']];
        $sort = self::RECORD_COLUMNS[$table['sort']]['sort'] ?? $table['sort'];

        return TertiaryHospitalCall::query()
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
