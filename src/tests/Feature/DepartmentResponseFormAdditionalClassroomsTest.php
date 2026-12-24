<?php

namespace Tests\Feature;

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
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Concerns\EvidencePdfs;
use Tests\TestCase;

// Submit response on the Additional Classrooms page, as on PSRP (DepartmentResponseFormTest), with its own
// response file: no school name, the SMU visit date as the key, a title row above the headings, and the
// response date before the remark. Schools come from the department's list only.
class DepartmentResponseFormAdditionalClassroomsTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const TABLE = 'additional_classrooms_responses';

    private Initiative $initiative;

    private User $admin;

    private User $department;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Department::create(['code' => 'SED', 'name' => 'School Education']);
        $this->initiative = Initiative::create([
            'department_id' => Department::firstOrFail()->id,
            'table_name' => 'additional_classrooms',
            'name' => 'Additional Classrooms',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'sed']);
        $this->department->givePermissionTo('sed.additional_classrooms');

        $list = InitiativeFile::create([
            'initiative_id' => $this->initiative->id,
            'type' => InitiativeFile::TYPE_DEPARTMENT_LIST,
            'original_name' => 'list.xlsx',
            'stored_path' => 'initiatives/list.xlsx',
        ]);

        foreach ([['33160226', 'GHS Chak 61 JB', 'Faisalabad'], ['33220068', 'GES Jhang Sadar', 'Jhang']] as [$emis, $name, $district]) {
            DB::table('additional_classrooms_schools')->insert([
                'initiative_file_id' => $list->id, 'emis_code' => $emis, 'school_name' => $name, 'district' => $district,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_the_form_has_the_response_files_own_fields(): void
    {
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()->assertSee('Submit response')
            ->assertSee('SMU Visit Date')->assertSee('Department Response Date')->assertSee('Analysis Report Remark')->assertSee('Department Response')
            ->assertSee('EMIS Code or school name');

        $this->assertSame([['e' => '33220068', 'n' => 'GES Jhang Sadar', 'd' => 'Jhang']], $this->actingAs($this->department)
            ->getJson(route('initiatives.responses.schools', [$this->initiative, 'q' => 'jhang sadar']))->json());
    }

    public function test_a_reply_is_saved_shown_and_updated(): void
    {
        $this->submit()->assertSessionHas('initiativeFileSaved',
            'Reply added for GHS Chak 61 JB, EMIS 33160226, with 1 PDF. It was added to the end of Additional Classrooms department response.xlsx.');

        $reply = DB::table(self::TABLE)->sole();
        $this->assertSame(['33160226', 'Faisalabad', '2026-11-12', '2026-11-20', '1. Classroom roof leaking.', '1. Roof repaired.', 1],
            [$reply->emis_code, $reply->district, substr($reply->visit_date, 0, 10), substr($reply->responded_at, 0, 10), $reply->sent_remarks, $reply->response, (int) $reply->source_sr]);
        $this->assertSame($this->department->id, (int) $reply->submitted_by);

        // The page shows the report with its PDF.
        $data = $this->actingAs($this->department)->getJson(route('initiatives.additional-classrooms.data', $this->initiative))->assertOk()->json();
        $school = collect($data['schools'])->firstWhere('e', '33160226');
        $this->assertSame([DepartmentResponseDocument::sole()->id], $school['r'][0]['pd']);

        // The same school and visit again updates it; a PDF is needed every time.
        $this->submit(['evidence' => []])->assertSessionHasErrorsIn('responseForm', ['evidence' => 'Attach at least one PDF as evidence.']);
        $this->submit(['response' => '1. Roof repaired and painted.'])->assertSessionHas('initiativeFileSaved');
        $this->assertSame('1. Roof repaired and painted.', DB::table(self::TABLE)->sole()->response);

        $this->submit(['responded_at' => '2026-11-01'])
            ->assertSessionHasErrorsIn('responseForm', ['responded_at' => "Department Response Date can't be before SMU Visit Date."]);
    }

    public function test_the_reply_goes_into_the_departments_file_under_its_title_row(): void
    {
        $this->upload($this->departmentFile());
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->sole();

        $this->submit()->assertSessionHas('initiativeFileSaved',
            'Reply added for GHS Chak 61 JB, EMIS 33160226, with 1 PDF. It was added to the end of Department Response Additional Classrooms.xlsx.');
        $this->assertSame(2, $file->refresh()->row_count);

        $sheet = IOFactory::load(Storage::disk('local')->path($file->stored_path))->getActiveSheet();
        $date = fn (string $cell) => ExcelDate::excelToDateTimeObject($sheet->getCell($cell)->getValue())->format('Y-m-d');

        $this->assertSame('Additional Classrooms', $sheet->getCell('A1')->getValue());
        $this->assertSame([55, 33160226, 'Faisalabad'], [$sheet->getCell('A4')->getValue(), $sheet->getCell('B4')->getValue(), $sheet->getCell('C4')->getValue()]);
        $this->assertSame(['2026-11-12', '2026-11-20'], [$date('D4'), $date('E4')]);
        $this->assertSame('m/d/yyyy', $sheet->getStyle('E4')->getNumberFormat()->getFormatCode());
        $this->assertSame(['1. Classroom roof leaking.', '1. Roof repaired.'], [$sheet->getCell('F4')->getValue(), $sheet->getCell('G4')->getValue()]);
        $this->assertSame(['Evidence PDF 1', route('initiatives.responses.evidence', [$this->initiative, DepartmentResponseDocument::sole()])],
            [$sheet->getCell('H2')->getValue(), $sheet->getCell('H4')->getValue()]);

        // The department's next upload can start from this file: nothing changes.
        $path = tempnam(sys_get_temp_dir(), 'resp');
        file_put_contents($path, Storage::disk('local')->get($file->stored_path));
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => new UploadedFile($path, 'Department Response Additional Classrooms.xlsx', null, null, true),
        ]);
        $result = session('psrpImport');
        $this->assertArrayNotHasKey('failure', $result, json_encode($result));
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 2], array_intersect_key($result, array_flip(['added', 'updated', 'unchanged'])));
        @unlink($path);
    }

    public function test_only_users_of_additional_classrooms_submit_here(): void
    {
        $other = User::factory()->create()->assignRole(['department-user', 'sed']);

        $this->actingAs($other)->post(route('initiatives.responses.store', $this->initiative), $this->fields())->assertForbidden();
        $this->actingAs($this->admin)->post(route('initiatives.responses.store', $this->initiative), $this->fields())->assertSessionHas('initiativeFileSaved');
    }

    private function submit(array $changes = [])
    {
        return $this->actingAs($this->department)->post(route('initiatives.responses.store', $this->initiative), $this->fields($changes));
    }

    private function fields(array $changes = []): array
    {
        return array_merge([
            'emis_code' => '33160226',
            'visit_date' => '2026-11-12',
            'responded_at' => '2026-11-20',
            'sent_remarks' => '1. Classroom roof leaking.',
            'response' => '1. Roof repaired.',
            'evidence' => [$this->pdf()],
        ], $changes);
    }

    // As the department keeps it: a merged title row, headings in row 2, dates as m/d/yyyy.
    private function departmentFile(): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('A1', 'Additional Classrooms');
        $sheet->mergeCells('A1:G1');
        $sheet->fromArray(['SR', 'EMIS Code', 'District', 'SMU Visit Date', 'Department Response Date', 'Analysis Report Remark', 'Department Response'], null, 'A2');
        $sheet->fromArray([54, 33220068, 'Jhang', ExcelDate::PHPToExcel(new \DateTime('2026-11-18')), ExcelDate::PHPToExcel(new \DateTime('2026-11-20')), '1. Washroom dirty.', '1. Washroom cleaned.'], null, 'A3');
        $sheet->getStyle('D3:E3')->getNumberFormat()->setFormatCode('m/d/yyyy');

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    private function upload(string $content): void
    {
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->createWithContent('Department Response Additional Classrooms.xlsx', $content),
        ]);

        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));
    }
}
