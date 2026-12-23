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

// Submit response on the PSRP Phase 2 page, as on Phase 1 (DepartmentResponseFormTest), with Phase 2's own
// response file: no school name, the SMU visit date as the key, and the department's file with a title row
// and the "PSPR-PEF Response" / "PSPR-PEF Response Date" headings swapped, which a written row must follow.
class DepartmentResponseFormPhase2Test extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const TABLE = 'public_school_reorganization_phase_2_responses';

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
            'table_name' => 'public_school_reorganization_phase_2',
            'name' => 'PSRP Phase 2',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'sed']);
        $this->department->givePermissionTo('sed.psrp_phase_2');

        $list = InitiativeFile::create([
            'initiative_id' => $this->initiative->id,
            'type' => InitiativeFile::TYPE_DEPARTMENT_LIST,
            'original_name' => 'list.xlsx',
            'stored_path' => 'initiatives/list.xlsx',
        ]);

        foreach ([['37110274', 'GES Dhok Jhang', 'Attock'], ['37220205', 'GPS Kot Sultan', 'Jhelum']] as [$emis, $name, $district]) {
            DB::table('public_school_reorganization_phase_2_schools')->insert([
                'initiative_file_id' => $list->id, 'emis_code' => $emis, 'school_name' => $name, 'district' => $district,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_the_form_has_phase_2s_own_fields(): void
    {
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()->assertSee('Submit response')
            ->assertSee('SMU Visit Date')->assertSee('Analysis Report Remarks')->assertSee('PSPR-PEF Response')->assertSee('PSPR-PEF Response Date')
            ->assertSee('EMIS Code or school name')
            ->assertDontSee('SMU Audit Report Date');

        $this->assertSame([['e' => '37110274', 'n' => 'GES Dhok Jhang', 'd' => 'Attock']], $this->actingAs($this->department)
            ->getJson(route('initiatives.responses.schools', [$this->initiative, 'q' => 'dhok']))->json());
    }

    public function test_a_reply_is_saved_with_the_district_from_the_list(): void
    {
        $this->submit()->assertSessionHas('initiativeFileSaved',
            'Reply added for GES Dhok Jhang, EMIS 37110274, with 1 PDF. It was added to the end of PSRP Phase 2 department response.xlsx.');

        $reply = DB::table(self::TABLE)->sole();
        $this->assertSame(['37110274', 'Attock', '2026-11-12', '2026-11-20', 'Classrooms dirty', 'Cleaned and painted.', 1],
            [$reply->emis_code, $reply->district, substr($reply->visit_date, 0, 10), substr($reply->responded_at, 0, 10), $reply->sent_remarks, $reply->response, (int) $reply->source_sr]);
        $this->assertSame($this->department->id, (int) $reply->submitted_by);

        // The page shows it with its PDF.
        $school = collect($this->actingAs($this->department)->getJson(route('initiatives.psrp-phase-2.data', $this->initiative))->json('schools'))
            ->firstWhere('e', '37110274');
        $this->assertSame([DepartmentResponseDocument::sole()->id], $school['r'][0]['pd']);

        // The same school and visit again updates it; a PDF is needed every time.
        $this->submit(['evidence' => []])->assertSessionHasErrorsIn('responseForm', ['evidence' => 'Attach at least one PDF as evidence.']);
        $this->submit(['response' => 'Fixed.'])->assertSessionHas('initiativeFileSaved');
        $this->assertSame('Fixed.', DB::table(self::TABLE)->sole()->response);

        $this->submit(['responded_at' => '2026-11-01'])
            ->assertSessionHasErrorsIn('responseForm', ['responded_at' => "PSPR-PEF Response Date can't be before SMU Visit Date."]);
    }

    public function test_the_reply_goes_into_the_departments_file_under_its_swapped_headings(): void
    {
        $this->upload($this->departmentFile());
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->sole();
        $this->assertSame('2025-09-17', substr(DB::table(self::TABLE)->sole()->responded_at, 0, 10));

        $this->submit()->assertSessionHas('initiativeFileSaved',
            'Reply added for GES Dhok Jhang, EMIS 37110274, with 1 PDF. It was added to the end of Dept Responses PSRP 2.xlsx.');
        $this->assertSame(2, $file->refresh()->row_count);

        $sheet = IOFactory::load(Storage::disk('local')->path($file->stored_path))->getActiveSheet();
        $date = fn (string $cell) => ExcelDate::excelToDateTimeObject($sheet->getCell($cell)->getValue())->format('Y-m-d');

        // Row 4, under the file's own columns: the reply's date where the file keeps dates (F), its text in G.
        $this->assertSame([2, 37110274, 'Attock'], [$sheet->getCell('A4')->getValue(), $sheet->getCell('B4')->getValue(), $sheet->getCell('C4')->getValue()]);
        $this->assertSame(['2026-11-12', '2026-11-20'], [$date('D4'), $date('F4')]);
        $this->assertSame('m/d/yyyy', $sheet->getStyle('F4')->getNumberFormat()->getFormatCode());
        $this->assertSame(['Classrooms dirty', 'Cleaned and painted.'], [$sheet->getCell('E4')->getValue(), $sheet->getCell('G4')->getValue()]);
        $this->assertSame(['Evidence PDF 1', route('initiatives.responses.evidence', [$this->initiative, DepartmentResponseDocument::sole()])],
            [$sheet->getCell('H2')->getValue(), $sheet->getCell('H4')->getValue()]);
        $this->assertSame('SCHOOL REORGANIZATION PROGRAM PHASE 2', $sheet->getCell('A1')->getValue());

        // Updating the reply that came with the file fills in its own row.
        $this->submit(['emis_code' => '37220205', 'visit_date' => '2025-09-10', 'responded_at' => '2025-09-18', 'sent_remarks' => 'Old remark', 'response' => 'New reply'])
            ->assertSessionHas('initiativeFileSaved');
        $sheet = IOFactory::load(Storage::disk('local')->path($file->stored_path))->getActiveSheet();
        $this->assertSame(['New reply', '2025-09-18'], [$sheet->getCell('G3')->getValue(), ExcelDate::excelToDateTimeObject($sheet->getCell('F3')->getValue())->format('Y-m-d')]);
        $this->assertNull($sheet->getCell('A5')->getValue());

        // The department's next upload can start from this file: nothing changes.
        $path = tempnam(sys_get_temp_dir(), 'resp');
        file_put_contents($path, Storage::disk('local')->get($file->stored_path));
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => new UploadedFile($path, 'Dept Responses PSRP 2.xlsx', null, null, true),
        ]);
        $result = session('psrpImport');
        $this->assertArrayNotHasKey('failure', $result, json_encode($result));
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 2], array_intersect_key($result, array_flip(['added', 'updated', 'unchanged'])));
        @unlink($path);
    }

    public function test_only_users_of_phase_2_submit_here(): void
    {
        $phase1User = User::factory()->create()->assignRole(['department-user', 'sed']);

        $this->actingAs($phase1User)->post(route('initiatives.responses.store', $this->initiative), $this->fields())->assertForbidden();
        $this->actingAs($this->admin)->post(route('initiatives.responses.store', $this->initiative), $this->fields())->assertSessionHas('initiativeFileSaved');
    }

    private function submit(array $changes = [])
    {
        return $this->actingAs($this->department)->post(route('initiatives.responses.store', $this->initiative), $this->fields($changes));
    }

    private function fields(array $changes = []): array
    {
        return array_merge([
            'emis_code' => '37110274',
            'visit_date' => '2026-11-12',
            'sent_remarks' => 'Classrooms dirty',
            'response' => 'Cleaned and painted.',
            'responded_at' => '2026-11-20',
            'evidence' => [$this->pdf()],
        ], $changes);
    }

    // As the department keeps it: a title row, headings in row 2 (some with trailing spaces), and the reply
    // date under "PSPR-PEF Response" with the reply under "PSPR-PEF Response Date".
    private function departmentFile(): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('A1', 'SCHOOL REORGANIZATION PROGRAM PHASE 2');
        $sheet->mergeCells('A1:G1');
        $sheet->fromArray(['Sr', 'EMIS Code ', 'District ', 'SMU Visit Date ', 'Analysis Report Remarks', 'PSPR-PEF Response ', 'PSPR-PEF Response Date'], null, 'A2');
        $sheet->fromArray([1, 37220205, 'Jhelum', ExcelDate::PHPToExcel(new \DateTime('2025-09-10')), 'Old remark', ExcelDate::PHPToExcel(new \DateTime('2025-09-17')), 'Old reply'], null, 'A3');
        $sheet->getStyle('D3')->getNumberFormat()->setFormatCode('m/d/yyyy');
        $sheet->getStyle('F3')->getNumberFormat()->setFormatCode('m/d/yyyy');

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
            'file' => UploadedFile::fake()->createWithContent('Dept Responses PSRP 2.xlsx', $content),
        ]);

        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));
    }
}
