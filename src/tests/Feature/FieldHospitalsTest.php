<?php

namespace Tests\Feature;

use App\Imports\Initiatives\HealthPopulation\FieldHospitalVisitImport;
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
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Concerns\EvidencePdfs;
use Tests\TestCase;

// Field Hospitals (Health & Population): our visit file (one row per visit, "Null" for an empty cell, some columns
// kept but never shown), the department's response sheet matched to the visits by the form's Timestamp, the page's
// problems as the design counts them, who sees which buttons, and Submit response, which writes the reply into the
// visit's own row of the latest response sheet.
class FieldHospitalsTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const RESPONSE_HEADINGS = ['Visit Timestamp', 'District', 'Location | Vehicle Number', 'On-Ground Observations', 'Unavailable Medicines', 'Department Response', 'Action Status'];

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
            'table_name' => 'hep_field_hospitals',
            'name' => 'Field Hospitals',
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
            ->assertSee('Field Hospitals')
            ->assertSee('The issues that stand out')
            ->assertSee('How districts compare')
            ->assertSee('Explore the records')
            ->assertSee('id="f-from"', false)
            ->assertSee('data-file-dialog="fhResponseDialog"', false)
            ->assertDontSee('About the data')
            ->assertDontSee('Upload CSV');

        $this->actingAs($this->smu)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertDontSee('data-file-dialog="fhResponseDialog"', false);

        $data = $this->actingAs($this->department)->getJson(route('initiatives.field-hospitals.data', $this->initiative))->assertOk()->json();
        $this->assertSame([], $data['hosp']);
        $this->assertSame(41, $data['meta']['districts']);
    }

    public function test_the_uploads_and_the_problems_count_as_the_design_does(): void
    {
        $this->assertSame(4, $this->uploadVisits($this->visits())['added']);
        // The same file again adds nothing; the hidden columns are kept in the database.
        $this->assertSame(0, $this->uploadVisits($this->visits())['added']);
        $this->assertSame('Ali 0300-0000000', DB::table('hep_field_hospitals')->where('form_timestamp', '2025-07-01 09:00:00')->value('satisfied_patients_contacts'));
        $this->assertNull(DB::table('hep_field_hospitals')->where('form_timestamp', '2025-07-01 09:00:00')->value('vehicle_number'));

        $this->uploadResponses($this->responseFile());
        $this->assertSame(2, DB::table('hep_field_hospitals_responses')->count());

        $data = $this->actingAs($this->department)->getJson(route('initiatives.field-hospitals.data', $this->initiative))->assertOk()->json();
        $hospitals = collect($data['hosp'])->keyBy('d');
        $this->assertSame(['Lahore', 'Multan'], $hospitals->keys()->all());
        $this->assertSame('S', $hospitals['Lahore']['ty']);
        $this->assertNotNull($hospitals['Lahore']['la']);

        [$first, $second, $third] = $hospitals['Lahore']['v'];
        // A small hospital's X-ray machine and room are not counted; one medicine missing; the vaccinator alone
        // being absent is not a problem.
        $this->assertSame(['med', 'tab'], $first['f']);
        $this->assertSame(['Paracetamol 500mg Tablet'], $first['mm']);
        $this->assertSame([[], []], [$first['eq'], $first['cl']]);
        $this->assertSame(1, $first['vac']);
        $this->assertSame(['1AbCdEfGhIjK'], $first['ph']);
        // Not found anywhere: only that and the schedule, awareness and staff answers count.
        $this->assertSame(['nf', 'sch'], $second['f']);
        $this->assertSame([], $third['f']);

        // The reply: partly actioned, its topics read from its wording, a phone number hidden.
        $this->assertSame('P', $first['r']['s']);
        $this->assertSame(['med'], $first['r']['th']);
        $this->assertStringContainsString('[number removed]', $first['r']['o']);
        $this->assertSame('N', $second['r']['s']);
        $this->assertNull($third['r']);

        // Nothing hidden reaches the page or its downloads.
        $json = json_encode($data);
        $this->assertStringNotContainsString('0300-0000000', $json);
        $csv = $this->actingAs($this->smu)->get(route('initiatives.field-hospitals.export', $this->initiative))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Satisfied Patients Name', $csv);
        $this->assertStringNotContainsString('Email Address', $csv);
        $this->assertStringContainsString('UC and Location', $csv);

        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertSee('One per district, in 2 of Punjab&#039;s 41 districts', false)
            ->assertSee('Of 2 reports with issues sent to the department');
    }

    public function test_the_master_file_uploaded_again_with_new_rows_adds_only_those_and_skips_the_staff_columns(): void
    {
        // The staff count columns at the end of the file are no longer stored: the file is accepted and they are skipped.
        $staff = ['Shortage of Staff' => 'No', 'Number of Staff Present' => 6];
        $first = $this->uploadVisits(array_slice($this->visits(), 0, 2), $staff);
        $this->assertSame(2, $first['added']);
        $this->assertSame(['Shortage of Staff', 'Number of Staff Present'], $first['ignoredColumns']);
        $this->assertFalse(Schema::hasColumn('hep_field_hospitals', 'shortage_of_staff'));
        $this->assertFalse(Schema::hasColumn('hep_field_hospitals', 'staff_present_count'));

        // The same master file with two new visits added at the bottom, and later without the staff columns: only the two are added.
        $again = $this->uploadVisits($this->visits(), $staff);
        $this->assertSame([2, 0, 2], [$again['added'], $again['updated'], $again['unchanged']]);
        $this->assertSame(4, DB::table('hep_field_hospitals')->count());

        $without = $this->uploadVisits($this->visits());
        $this->assertSame([0, 0, 4], [$without['added'], $without['updated'], $without['unchanged']]);
        $this->assertSame(4, DB::table('hep_field_hospitals')->count());
    }

    public function test_a_department_user_replies_to_a_visit_report_and_its_row_in_the_sheet_is_updated(): void
    {
        $this->uploadVisits($this->visits());
        $this->uploadResponses($this->responseFile());

        $reports = $this->actingAs($this->department)
            ->getJson(route('initiatives.field-hospitals.responses.reports', [$this->initiative, 'district' => 'Lahore']))
            ->assertOk()->json();
        $this->assertSame(['2025-07-20 10:00:00', '2025-07-01 09:00:00'], array_column($reports, 't'));
        $this->assertSame(['', 'Partially Actioned'], array_column($reports, 's'));

        // SMU users can't reply, and a visit that is not in the sheet can't be answered.
        $this->actingAs($this->smu)->postJson(route('initiatives.field-hospitals.responses.store', $this->initiative), [])->assertForbidden();
        $this->actingAs($this->department)->postJson(route('initiatives.field-hospitals.responses.store', $this->initiative), [
            'district' => 'Lahore',
            'visit' => '2025-07-25 10:00:00',
            'department_response' => 'Done.',
            'action_status' => 'Fully Actioned',
            'evidence' => [$this->pdf('a.pdf')],
        ])->assertStatus(422)->assertJsonValidationErrors('visit');

        $this->actingAs($this->department)->postJson(route('initiatives.field-hospitals.responses.store', $this->initiative), [
            'district' => 'Lahore',
            'visit' => '2025-07-20 10:00:00',
            'department_response' => "The hospital was moved for flood duty.\n• It is back on schedule.",
            'action_status' => 'Fully Actioned',
            'evidence' => [$this->pdf('a.pdf'), $this->pdf('b.pdf')],
        ])->assertOk()->assertJsonStructure(['redirect']);

        $reply = DB::table('hep_field_hospitals_responses')->where('visit_timestamp', '2025-07-20 10:00:00')->first();
        $this->assertSame(['Fully Actioned', $this->department->id], [$reply->action_status, (int) $reply->submitted_by]);
        $this->assertSame(2, DepartmentResponseDocument::where('response_id', $reply->id)->count());

        // Only the visit's own row changed in the sheet, with its PDFs as links; it still uploads cleanly.
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->sole();
        $sheet = IOFactory::load(Storage::disk('local')->path($file->stored_path))->getActiveSheet();
        $this->assertSame(['Evidence PDF 1', 'Evidence PDF 2'], [$sheet->getCell('H1')->getValue(), $sheet->getCell('I1')->getValue()]);
        $this->assertSame('Fully Actioned', $sheet->getCell('G3')->getValue());
        $this->assertStringContainsString('flood duty', (string) $sheet->getCell('F3')->getValue());
        $this->assertSame('Partially Actioned', $sheet->getCell('G2')->getValue());
        $this->assertNull($sheet->getCell('H2')->getValue());

        $data = $this->actingAs($this->smu)->getJson(route('initiatives.field-hospitals.data', $this->initiative))->assertOk()->json();
        $second = collect($data['hosp'])->firstWhere('d', 'Lahore')['v'][1];
        $this->assertSame('F', $second['r']['s']);
        $this->assertSame(['loc'], $second['r']['th']);
        $this->assertCount(2, $second['r']['pd']);
        $this->assertSame([], $second['r']['im']);
    }

    // Four visits: three to Lahore's small hospital, one to Multan's large one.
    private function visits(): array
    {
        $base = [
            'district' => 'Lahore', 'uc_and_location' => 'UC-1 Shadbagh', 'vehicle_number' => 'LEA 12', 'hospital_type' => 'Small Field Hospital',
            'operating_on_schedule' => 'Yes', 'at_designated_location' => 'Available at the scheduled location', 'optimal_location_awareness' => 'Easily accessible location',
            'staff_on_duty' => 'Yes', 'absent_staff' => 'None', 'lab_tests_available' => 'Yes', 'tablets_for_emr' => 'Yes', 'data_in_emr' => 'Yes',
            'patient_satisfaction' => 'All satisfied', 'patients_asked' => 5, 'patients_satisfied' => 5, 'overall_rating' => 'Good',
            'email_address' => 'agent@example.test', 'satisfied_patients_contacts' => 'Null',
        ];

        return [
            ['form_timestamp' => '2025-07-01 09:00:00', 'visited_at' => '2025-07-01', 'vehicle_number' => 'Null', 'staff_on_duty' => 'No', 'absent_staff' => 'Vaccinator',
                'tablets_for_emr' => 'No', 'med_paracetamol_500mg_tablet' => 'Not available', 'eq_x_ray_machine' => 'Not available', 'clean_x_ray_room' => 'Unclean',
                'image_links' => 'https://drive.google.com/open?id=1AbCdEfGhIjK', 'satisfied_patients_contacts' => 'Ali 0300-0000000'] + $base,
            ['form_timestamp' => '2025-07-20 10:00:00', 'visited_at' => '2025-07-20', 'at_designated_location' => 'Not available at any location',
                'operating_on_schedule' => 'No', 'tablets_for_emr' => 'No', 'med_paracetamol_500mg_tablet' => 'Not available'] + $base,
            ['form_timestamp' => '2025-08-02 11:30:00', 'visited_at' => '2025-08-02'] + $base,
            ['form_timestamp' => '2025-07-05 12:00:00', 'visited_at' => '2025-07-05', 'district' => 'Multan', 'hospital_type' => 'Large Field Hospital'] + $base,
        ];
    }

    private function uploadVisits(array $visits, array $extraColumns = []): array
    {
        $labels = FieldHospitalVisitImport::labels();
        $rows = [array_values($labels)];

        foreach ($visits as $visit) {
            $rows[] = array_map(fn ($column) => $visit[$column] ?? 'Available', array_keys($labels));
        }

        // Cleanliness answers are "Clean", not "Available".
        foreach ($rows as $index => &$row) {
            if ($index > 0) {
                foreach (array_keys($labels) as $position => $column) {
                    if (str_starts_with($column, 'clean_') && $row[$position] === 'Available') {
                        $row[$position] = 'Clean';
                    } elseif (! str_starts_with($column, 'med_') && ! str_starts_with($column, 'eq_') && $row[$position] === 'Available') {
                        $row[$position] = 'Null';
                    }
                }
            }
        }

        unset($row);

        // Columns the page does not use, at the end of the sheet: their heading and values are added to every row.
        foreach ($extraColumns as $heading => $value) {
            foreach ($rows as $index => &$row) {
                $row[] = $index === 0 ? $heading : $value;
            }
            unset($row);
        }

        $this->actingAs($this->admin)
            ->post(route('initiatives.field-hospitals.import', $this->initiative), ['file' => $this->xlsx($rows, 'visits.xlsx')])
            ->assertRedirect();

        $result = session('psrpImport');
        $this->assertArrayNotHasKey('failure', $result, json_encode($result));

        return $result;
    }

    private function responseFile(): array
    {
        return [
            self::RESPONSE_HEADINGS,
            ['2025-07-01 09:00:00', 'Lahore', 'UC-1 Shadbagh | Null', 'Paracetamol was not available. Patient Ali (0300-1234567) waited.', 'Paracetamol 500mg Tablet',
                'Medicines will be issued by MSD next week.', 'Partially Actioned'],
            ['2025-07-20 10:00:00', 'Lahore', 'UC-1 Shadbagh | LEA 12', 'The hospital was not found at any location.', 'Paracetamol 500mg Tablet', 'No Response', 'No Response'],
        ];
    }

    private function uploadResponses(array $rows): void
    {
        $this->actingAs($this->admin)
            ->post(route('initiatives.files.store', $this->initiative), [
                'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
                'file' => $this->xlsx($rows, 'responses.xlsx'),
            ])
            ->assertRedirect();

        $result = session('psrpImport');
        $this->assertArrayNotHasKey('failure', $result ?? [], json_encode($result));
    }

    private function xlsx(array $rows, string $name): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'fh').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return new UploadedFile($path, $name, null, null, true);
    }
}
