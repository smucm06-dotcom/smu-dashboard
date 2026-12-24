<?php

namespace Tests\Feature;

use App\Dashboards\Initiatives\HealthPopulation\ClinicOnWheelsDashboard;
use App\Http\Controllers\Initiatives\HealthPopulation\ClinicOnWheelsController;
use App\Imports\Initiatives\HealthPopulation\ClinicOnWheelsVisitImport;
use App\Imports\LargeSpreadsheetReader;
use App\Imports\SpreadsheetReader;
use App\Models\Department;
use App\Models\DepartmentResponseDocument;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Concerns\EvidencePdfs;
use Tests\TestCase;

// Clinic on Wheels (Health & Population): our visit file (one row per visit, "Null" for an empty cell, some columns
// kept but never shown), the department's response sheet matched to the visits by the form's Timestamp and the
// district, the page's problems as the design counts them, who sees which buttons, and Submit response.
class ClinicOnWheelsTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const RESPONSE_HEADINGS = ['Visit Timestamp', 'District', 'COW Location | Vehicle Number', 'On-Ground Observations', 'Unavailable Medicines', 'Department Response', 'Action Status'];

    private Initiative $initiative;

    private User $admin;

    private User $department;

    private User $smu;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $department = Department::create(['code' => 'HEP', 'name' => 'Health & Population']);
        $this->initiative = Initiative::create([
            'department_id' => $department->id,
            'table_name' => 'hep_clinic_on_wheels',
            'name' => 'Clinic on Wheels',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);
        $permission = $this->initiative->fresh()->permission;

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'hep']);
        $this->department->givePermissionTo($permission);
        $this->smu = User::factory()->create()->assignRole(['smu-user', 'hep']);
        $this->smu->givePermissionTo($permission);
    }

    public function test_the_page_loads_before_any_file_is_uploaded_with_the_right_buttons(): void
    {
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertSee('Clinic on Wheels')
            ->assertSee('How districts compare')
            ->assertSee('Explore the records')
            ->assertSee('id="f-from"', false)
            ->assertSee('data-file-dialog="cowResponseDialog"', false)
            ->assertDontSee('About the data')
            ->assertDontSee('Upload CSV');

        $this->actingAs($this->smu)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertDontSee('data-file-dialog="cowResponseDialog"', false);

        $data = $this->data($this->department);
        $this->assertSame([], $data['v']['id']);
        $this->assertSame(41, $data['meta']['districts']);
    }

    public function test_a_user_without_the_permission_reaches_nothing_and_only_admins_upload(): void
    {
        $other = User::factory()->create()->assignRole('smu-user');

        foreach (['data', 'visits', 'places', 'export', 'responses.reports'] as $name) {
            $this->actingAs($other)->get(route('initiatives.clinic-on-wheels.'.$name, $this->initiative))->assertForbidden();
        }

        $this->actingAs($other)->post(route('initiatives.clinic-on-wheels.map-download', $this->initiative), ['ids' => '1'])->assertForbidden();

        foreach ([$this->department, $this->smu] as $user) {
            $this->actingAs($user)
                ->post(route('initiatives.clinic-on-wheels.import', $this->initiative), ['file' => $this->xlsx([['Timestamp']], 'visits.xlsx')])
                ->assertForbidden();
        }
    }

    public function test_the_uploads_and_the_problems_count_as_the_design_does(): void
    {
        $this->assertSame(5, $this->uploadVisits($this->visits())['added']);
        // The same file again adds nothing.
        $again = $this->uploadVisits($this->visits());
        $this->assertSame([0, 0, 5], [$again['added'], $again['updated'], $again['unchanged']]);
        // The columns that are never shown are kept in the database; "Null" is a blank.
        $first = DB::table('hep_clinic_on_wheels')->where('form_timestamp', '2025-07-01 09:00:00')->first();
        $this->assertSame('Ali 0300-0000000', $first->satisfied_patients_contacts);
        $this->assertSame('agent@example.test', $first->respondent_email);
        $this->assertNull($first->additional_remarks);

        $this->uploadResponses($this->responseFile());
        $this->assertSame(3, DB::table('hep_clinic_on_wheels_responses')->count());

        $data = $this->data($this->department);
        $visits = $this->visitsOf($data);

        // The same vehicle written two ways is one clinic; a visit with no vehicle number is no clinic.
        $this->assertCount(3, $visits['Lahore|1234']);
        $this->assertCount(1, $visits['Multan|1234']);
        $this->assertCount(1, $visits['Multan|']);

        [$first, $second, $third] = $visits['Lahore|1234'];
        $this->assertSame(['doc', 'med', 'strp', 'tab'], $first['f']);
        $this->assertSame([5, 5], [$first['pa'], $first['ps']]);
        // Not found anywhere: its medicines, tablets and patients don't count.
        $this->assertSame(['nf', 'sch'], $second['f']);
        $this->assertSame([], $third['f']);

        // The replies, matched by Timestamp and district: Lahore's is not given to Multan's visit of the same second.
        $this->assertSame(['P', 'N', '-'], array_column($visits['Lahore|1234'], 's'));
        $this->assertSame('F', $visits['Multan|1234'][0]['s']);
        $this->assertContains('med', $first['th']);

        // What is shown when a visit is opened: phone and identity card numbers hidden, dates kept.
        $detail = $this->actingAs($this->department)
            ->getJson(route('initiatives.clinic-on-wheels.visits', [$this->initiative, 'ids' => $first['id'].','.$second['id']]))
            ->assertOk()->json();
        $this->assertCount(2, $detail);
        $observation = $detail[$first['id']]['o'];
        $this->assertSame(2, substr_count($observation, '[number removed]'));
        $this->assertStringContainsString('01-07-2025', $observation);
        $this->assertSame(['Doctor'], $detail[$first['id']]['ab']);
        $this->assertSame(['1AbCdEfGhIjK'], $detail[$first['id']]['ph']);
        $this->assertSame('', $detail[$second['id']]['x']);

        $this->actingAs($this->smu)->getJson(route('initiatives.clinic-on-wheels.places', [$this->initiative, 'q' => 'shadbagh']))
            ->assertOk()->assertJsonCount(3);
        $this->actingAs($this->smu)->getJson(route('initiatives.clinic-on-wheels.places', [$this->initiative, 'q' => '%%']))
            ->assertOk()->assertJsonCount(0);

        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertSee('Vehicles seen by SMU in 2 of Punjab&#039;s 41 districts', false)
            ->assertSee('Of 3 reports with issues sent to the department');
    }

    public function test_the_columns_not_shown_never_leave_the_database_and_a_download_uploads_again(): void
    {
        $this->uploadVisits($this->visits());
        $labels = ClinicOnWheelsVisitImport::labels();
        $ids = DB::table('hep_clinic_on_wheels')->pluck('id')->implode(',');

        $this->actingAs($this->smu);
        $csv = $this->get(route('initiatives.clinic-on-wheels.export', $this->initiative))->assertOk()->streamedContent();
        $page = $this->get(route('initiatives.show', $this->initiative))->assertOk()->getContent();
        $json = json_encode([$this->data($this->smu), $this->getJson(route('initiatives.clinic-on-wheels.visits', [$this->initiative, 'ids' => $ids]))->json()]);

        foreach (ClinicOnWheelsController::HIDDEN as $column) {
            $this->assertStringNotContainsString($labels[$column], $csv);
            $this->assertStringNotContainsString($labels[$column], $page);
        }

        foreach ([$csv, $page, $json] as $shown) {
            $this->assertStringNotContainsString('0300-0000000', $shown);
            $this->assertStringNotContainsString('agent@example.test', $shown);
        }

        $path = tempnam(sys_get_temp_dir(), 'cow').'.xlsx';
        file_put_contents($path, $this->post(route('initiatives.clinic-on-wheels.map-download', $this->initiative), ['ids' => $ids, 'file_name' => 'All visits'])->assertOk()->streamedContent());
        $result = $this->upload(new UploadedFile($path, 'visits.xlsx', null, null, true));
        $this->assertSame([0, 0, 5], [$result['added'], $result['updated'], $result['unchanged']]);
        $this->assertSame(2, DB::table('hep_clinic_on_wheels')->where('respondent_email', 'agent@example.test')->count());
    }

    public function test_one_wrong_row_saves_nothing(): void
    {
        $visits = $this->visits();
        $visits[4]['form_timestamp'] = $visits[3]['form_timestamp'];
        $visits[4]['district'] = $visits[3]['district'];

        $result = $this->upload($this->visitFile($visits), false);
        $this->assertSame(1, $result['badRows']);
        $this->assertSame(0, DB::table('hep_clinic_on_wheels')->count());
    }

    public function test_the_reader_for_large_files_reads_what_the_usual_one_does(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Guide')->fromArray([['How to fill this file'], ['Timestamp', 'when the form was sent']], null, 'A1', true);
        $book->createSheet()->setTitle('Visits')->fromArray([['Timestamp', 'District'], ['2025-07-01', 'Lahore'], [null, null], ['2025-07-02', 'Multan']], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'cow').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $wanted = fn (array $rows) => collect($rows)->contains(fn ($row) => in_array('District', $row, true));

        $large = app(LargeSpreadsheetReader::class)->readSheet($path, 'xlsx', 100, $wanted);
        $this->assertSame(app(SpreadsheetReader::class)->readSheet($path, 'xlsx', 100, $wanted), $large);
        $this->assertSame(['Visits', [1, 2, 4]], [$large['sheet'], array_keys($large['rows'])]);
    }

    public function test_numbers_that_identify_a_person_are_hidden_and_dates_stay(): void
    {
        foreach (['0300-1234567', '03001234567', '+92 300 1234567', '35201-1234567-1', '3520112345671', '0300-123456'] as $number) {
            $this->assertSame('Ali ([number removed]) waited.', ClinicOnWheelsDashboard::masked("Ali ({$number}) waited."));
        }

        $kept = 'Visited on 18-12-2025 at 10:30, vehicle GBF 529, UC 59 chak 12/11L, 2025-06-12.';
        $this->assertSame($kept, ClinicOnWheelsDashboard::masked($kept));
    }

    public function test_a_department_user_replies_to_a_visit_report_and_its_row_in_the_sheet_is_updated(): void
    {
        $this->uploadVisits($this->visits());
        $this->uploadResponses($this->responseFile());
        $store = route('initiatives.clinic-on-wheels.responses.store', $this->initiative);

        $reports = $this->actingAs($this->department)
            ->getJson(route('initiatives.clinic-on-wheels.responses.reports', [$this->initiative, 'district' => 'Lahore']))
            ->assertOk()->json();
        $this->assertSame(['2025-07-20 10:00:00', '2025-07-01 09:00:00'], array_column($reports, 't'));

        // One report in full, only in its own district; odd input is answered with nothing.
        $one = fn (array $query) => $this->getJson(route('initiatives.clinic-on-wheels.responses.reports', [$this->initiative] + $query))->assertOk()->json();
        $this->assertStringContainsString('not found', $one(['district' => 'Lahore', 'visit' => '2025-07-20 10:00:00'])['o']);
        $this->assertEmpty($one(['district' => 'Multan', 'visit' => '2025-07-20 10:00:00']));
        $this->assertEmpty($one(['district' => ['x'], 'visit' => ['y']]));

        // SMU users can't reply, and a visit that is not in the sheet can't be answered.
        $this->actingAs($this->smu)->postJson($store, [])->assertForbidden();
        $reply = [
            'district' => 'Lahore',
            'visit' => '2025-07-25 10:00:00',
            'department_response' => "The clinic was moved for flood duty.\n• It is back on schedule.",
            'action_status' => 'Full Action Taken',
        ];
        $this->actingAs($this->department)->postJson($store, $reply + ['evidence' => [$this->pdf('a.pdf')]])
            ->assertStatus(422)->assertJsonValidationErrors('visit');

        // Multan's visit was sent in the same second as Lahore's first: only Multan's is answered.
        $this->postJson($store, ['district' => 'Multan', 'visit' => '2025-07-01 09:00:00'] + $reply + ['evidence' => [$this->pdf('a.pdf'), $this->pdf('b.pdf')]])
            ->assertOk()->assertJsonStructure(['redirect']);

        $saved = DB::table('hep_clinic_on_wheels_responses')->where('visit_timestamp', '2025-07-01 09:00:00')->get()->keyBy('district');
        $this->assertSame(['Full Action Taken', $this->department->id], [$saved['Multan']->action_status, (int) $saved['Multan']->submitted_by]);
        $this->assertStringContainsString('flood duty', $saved['Multan']->department_response);
        $this->assertSame('Partial Action Taken', $saved['Lahore']->action_status);
        $this->assertNull($saved['Lahore']->submitted_by);
        $this->assertSame(2, DepartmentResponseDocument::where('response_id', $saved['Multan']->id)->count());

        // Only the visit's own row changed in the sheet, with its PDFs as links.
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->sole();
        $sheet = IOFactory::load(Storage::disk('local')->path($file->stored_path))->getActiveSheet();
        $this->assertSame(['Evidence PDF 1', 'Evidence PDF 2'], [$sheet->getCell('H1')->getValue(), $sheet->getCell('I1')->getValue()]);
        $this->assertStringContainsString('flood duty', (string) $sheet->getCell('F4')->getValue());
        $this->assertStringContainsString('issued', (string) $sheet->getCell('F2')->getValue());
        $this->assertNull($sheet->getCell('H2')->getValue());

        // The updated sheet uploads again without a problem and changes nothing.
        $before = DB::table('hep_clinic_on_wheels_responses')->orderBy('id')->get(['visit_timestamp', 'district', 'department_response', 'action_status'])->toArray();
        $this->uploadResponseFile(new UploadedFile(Storage::disk('local')->path($file->stored_path), 'responses.xlsx', null, null, true));
        $this->assertEquals($before, DB::table('hep_clinic_on_wheels_responses')->orderBy('id')->get(['visit_timestamp', 'district', 'department_response', 'action_status'])->toArray());
    }

    // Three visits to one Lahore clinic, one to a Multan clinic with the same number and in the same second as the
    // first, and one in Multan with no vehicle number.
    private function visits(): array
    {
        $base = [
            'district' => 'Lahore', 'cow_location' => 'UC-1 Shadbagh', 'vehicle_number' => 'LEG 1234',
            'operating_on_schedule' => 'Yes', 'location_on_schedule' => 'Available at the scheduled location', 'residents_aware' => 'Residents aware',
            'all_staff_on_duty' => 'Yes', 'absent_staff' => 'All staff available', 'tablets_for_emr' => 'Yes', 'data_in_emr' => 'Yes',
            'patient_reported_issues' => 'None of the above', 'patients_asked' => 5, 'patients_satisfied' => 5, 'overall_rating' => 'Good',
        ];

        return [
            ['form_timestamp' => '2025-07-01 09:00:00', 'visited_at' => '2025-07-01', 'absent_staff' => 'Doctor', 'tablets_for_emr' => 'No',
                'med_ors' => 'Not available', 'strip_hb' => 'Not available', 'image_links' => 'https://drive.google.com/open?id=1AbCdEfGhIjK',
                'satisfied_patients_contacts' => 'Ali 0300-0000000', 'respondent_email' => 'agent@example.test'] + $base,
            ['form_timestamp' => '2025-07-20 10:00:00', 'visited_at' => '2025-07-20', 'vehicle_number' => 'leg-1234', 'location_on_schedule' => 'Not available at any location',
                'operating_on_schedule' => 'No', 'tablets_for_emr' => 'No', 'med_ors' => 'Not available', 'respondent_email' => 'agent@example.test'] + $base,
            ['form_timestamp' => '2025-08-02 11:30:00', 'visited_at' => '2025-08-02'] + $base,
            ['form_timestamp' => '2025-07-01 09:00:00', 'visited_at' => '2025-07-01', 'district' => 'Multan', 'cow_location' => 'UC-9', 'med_ors' => 'Not available'] + $base,
            ['form_timestamp' => '2025-07-06 12:00:00', 'visited_at' => '2025-07-06', 'district' => 'Multan', 'cow_location' => 'UC-10', 'vehicle_number' => 'Null'] + $base,
        ];
    }

    private function visitFile(array $visits): UploadedFile
    {
        $labels = ClinicOnWheelsVisitImport::labels();
        $rows = [array_values($labels)];

        foreach ($visits as $visit) {
            $rows[] = array_map(fn ($column) => $visit[$column]
                ?? (preg_match('/^(med|strip|eq)_/', $column) === 1 ? 'Available' : 'Null'), array_keys($labels));
        }

        return $this->xlsx($rows, 'visits.xlsx');
    }

    private function uploadVisits(array $visits): array
    {
        return $this->upload($this->visitFile($visits));
    }

    private function upload(UploadedFile $file, bool $works = true): array
    {
        $this->actingAs($this->admin)
            ->post(route('initiatives.clinic-on-wheels.import', $this->initiative), ['file' => $file])
            ->assertRedirect();

        $result = session('psrpImport');
        $this->assertSame($works, ! isset($result['failure']), json_encode($result));

        return $result;
    }

    private function responseFile(): array
    {
        return [
            self::RESPONSE_HEADINGS,
            ['2025-07-01 09:00:00', 'Lahore', 'UC-1 Shadbagh | LEG 1234', 'On 01-07-2025 ORS was not available. Patient Ali (0300-1234567, 35201-1234567-1) waited.', 'ORS',
                'The medicines will be issued next week.', 'Partial Action Taken'],
            ['2025-07-20 10:00:00', 'Lahore', 'UC-1 Shadbagh | leg-1234', 'The clinic was not found at any location.', 'ORS', 'No Response', 'No Response'],
            ['2025-07-01 09:00:00', 'Multan', 'UC-9 | LEG 1234', 'ORS was not available.', 'ORS', 'The medicines were supplied.', 'Full Action Taken'],
        ];
    }

    private function uploadResponses(array $rows): void
    {
        $this->uploadResponseFile($this->xlsx($rows, 'responses.xlsx'));
    }

    private function uploadResponseFile(UploadedFile $file): void
    {
        $this->actingAs($this->admin)
            ->post(route('initiatives.files.store', $this->initiative), ['type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE, 'file' => $file])
            ->assertRedirect();

        $result = session('psrpImport');
        $this->assertArrayNotHasKey('failure', $result ?? [], json_encode($result));
    }

    private function data(User $user): array
    {
        return $this->actingAs($user)->getJson(route('initiatives.clinic-on-wheels.data', $this->initiative))->assertOk()->json();
    }

    // The download's visits, by "district|vehicle key", with their problems and topics as ids.
    private function visitsOf(array $data): array
    {
        $names = fn (int $set, array $list) => array_values(array_map(fn ($i) => $list[$i][0], array_filter(array_keys($list), fn ($i) => ($set >> $i) & 1)));
        $visits = [];

        foreach ($data['v']['id'] as $i => $id) {
            $unit = $data['u'][$data['v']['u'][$i]];
            $visits[$data['d'][$unit[0]][0].'|'.$unit[1]][] = [
                'id' => $id,
                'f' => collect($names($data['v']['f'][$i], $data['meta']['chk']))->sort()->values()->all(),
                'pa' => $data['v']['pa'][$i],
                'ps' => $data['v']['ps'][$i],
                's' => $data['v']['s'][$i],
                'th' => $names($data['v']['th'][$i], $data['meta']['themes']),
            ];
        }

        return $visits;
    }

    private function xlsx(array $rows, string $name): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'cow').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return new UploadedFile($path, $name, null, null, true);
    }
}
