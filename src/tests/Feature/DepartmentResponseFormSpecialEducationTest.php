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

// Submit response on the Special Education page: a reply to a whole SMU report on an institute, as the
// response sheet has it (ReportResponseForm): the institute once, in cells merged down the report's rows, and
// one issue with the department's response per row.
class DepartmentResponseFormSpecialEducationTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const TABLE = 'special_education_institutes_responses';

    private Initiative $initiative;

    private User $admin;

    private User $department;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $department = Department::create(['code' => 'SPE', 'name' => 'Special Education']);
        $this->initiative = Initiative::create([
            'department_id' => $department->id,
            'table_name' => 'special_education_institutes',
            'name' => 'Special Education Institutes',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'spe']);
        $this->department->givePermissionTo('spe.special_education_institutes');

        $list = InitiativeFile::create([
            'initiative_id' => $this->initiative->id,
            'type' => InitiativeFile::TYPE_DEPARTMENT_LIST,
            'original_name' => 'list.xlsx',
            'stored_path' => 'initiatives/list.xlsx',
        ]);

        foreach ([['32130911', 'Govt.Shadab School for MCC, D.G.Khan.', 'Dera Ghazi Khan'], ['36130244', 'Govt. Special Education Centre Multan', 'Multan']] as [$emis, $name, $district]) {
            DB::table('special_education_institutes_list')->insert([
                'initiative_file_id' => $list->id, 'emis_code' => $emis, 'institution_name' => $name, 'district' => $district,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_the_form_finds_the_institute_and_its_reports(): void
    {
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()->assertSee('Submit response')->assertSee('Institute Name or EMIS')
            ->assertSee('Overall Key Issues')->assertSee('SMU Report Date')->assertSee('Department Response Date');

        $this->assertSame([['e' => '36130244', 'n' => 'Govt. Special Education Centre Multan', 'd' => 'Multan']], $this->actingAs($this->department)
            ->getJson(route('initiatives.responses.schools', [$this->initiative, 'q' => 'multan']))->json());
        $this->actingAs($this->department)->getJson(route('initiatives.responses.reports', [$this->initiative, 'e' => '36130244']))->assertOk()->assertExactJson([]);

        $this->upload($this->departmentFile());
        $reports = $this->actingAs($this->department)->getJson(route('initiatives.responses.reports', [$this->initiative, 'e' => '32130911']))->json();
        $this->assertCount(1, $reports);
        $this->assertSame(['2025-04-17', 1, 3, ['issue' => 'Shortage of teachers', 'response' => '']], [$reports[0]['date'], $reports[0]['sr'], count($reports[0]['items']), $reports[0]['items'][2]]);
    }

    public function test_a_new_report_starts_the_file_laid_out_like_the_sheet(): void
    {
        $this->submit()->assertSessionHas('initiativeFileSaved',
            'Reply added for Govt. Special Education Centre Multan, EMIS 36130244: 2 issues, with 1 PDF. It was added to the end of Special Education department response.xlsx.');

        $rows = DB::table(self::TABLE)->orderBy('id')->get();
        $this->assertSame([['Washrooms not clean', 'Cleaning staff deployed.'], ['Free uniform not provided', 'Uniforms issued.']],
            $rows->map(fn ($row) => [$row->issue, $row->response])->all());
        $this->assertSame(['36130244', 'Multan', 'Govt. Special Education Centre Multan', '2026-11-12', '2026-11-20', 1, $this->department->id],
            [$rows[0]->emis_code, $rows[0]->district, $rows[0]->institution_name, substr($rows[0]->reported_at, 0, 10), substr($rows[1]->responded_at, 0, 10), (int) $rows[0]->source_sr, (int) $rows[1]->submitted_by]);

        $sheet = $this->sheet();
        $this->assertEqualsCanonicalizing(['A2:A3', 'B2:B3', 'C2:C3'], array_keys($sheet->getMergeCells()));
        $this->assertSame(['Evidence PDF 1', route('initiatives.responses.evidence', [$this->initiative, DepartmentResponseDocument::sole()])], [$sheet->getCell('H1')->getValue(), $sheet->getCell('H2')->getValue()]);

        // The page shows the report with its PDF.
        $data = $this->actingAs($this->department)->getJson(route('initiatives.special-education-institutes.data', $this->initiative))->assertOk()->json();
        $report = collect($data['schools'])->firstWhere('e', '36130244')['r'][0];
        $this->assertSame([DepartmentResponseDocument::sole()->id], $report['pd']);

        // The same institute and date again is the report already in the sheet.
        $this->submit()->assertSessionHasErrorsIn('responseForm', ['reported_at' => 'A report of this date on this institute is already in the sheet. Choose it above to answer it.']);
    }

    public function test_a_report_in_the_sheet_is_answered_in_place_and_the_reports_below_move_down(): void
    {
        $this->upload($this->departmentFile());
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->sole();
        $key = $this->reportKey('32130911');

        // Every issue already in the sheet needs a response; an added issue needs its text.
        $this->submit(['emis_code' => '32130911', 'report' => $key, 'reported_at' => null, 'items' => [
            ['response' => 'Stipends released.'], ['response' => 'Fuel provided.'], ['response' => ''], ['issue' => '', 'response' => 'Extra.'],
        ]])->assertSessionHasErrorsIn('responseForm', ['items.2.response' => 'Write the department\'s response to issue 3.', 'items.3.issue' => 'Write issue 4.']);
        $this->submit(['emis_code' => '32130911', 'report' => $key, 'responded_at' => '2025-04-01', 'items' => [['response' => 'a'], ['response' => 'b'], ['response' => 'c']]])
            ->assertSessionHasErrorsIn('responseForm', ['responded_at' => "Department Response Date can't be before SMU Report Date (17-Apr-2025)."]);

        // The issues stay as they are, whatever is sent for them; one issue is added.
        $this->submit(['emis_code' => '32130911', 'report' => $key, 'reported_at' => '2026-01-01', 'items' => [
            ['issue' => 'Changed by hand', 'response' => 'Stipends released.'], ['response' => 'Fuel provided.'], ['response' => 'Two teachers posted.'],
            ['issue' => 'Bus driver post vacant', 'response' => 'Recruitment under way.'],
        ]])->assertSessionHas('initiativeFileSaved',
            'Reply updated for Govt.Shadab School for MCC, D.G.Khan., EMIS 32130911: 4 issues, with 1 PDF. Its rows were updated in Special Education Dept Response Sheet.xlsx.');

        $sheet = $this->sheet();
        $this->assertEqualsCanonicalizing(['A1:G1', 'A3:A6', 'B3:B6', 'C3:C6', 'A7:A8', 'B7:B8', 'C7:C8'], array_keys($sheet->getMergeCells()));
        $this->assertSame(['Delayed stipend provision', 'Shortage of fuel', 'Shortage of teachers', 'Bus driver post vacant', 'Washrooms not clean'],
            array_map(fn ($row) => $sheet->getCell('D'.$row)->getValue(), [3, 4, 5, 6, 7]));
        $this->assertSame(['Stipends released.', 'Fuel provided.', 'Two teachers posted.', 'Recruitment under way.'], array_map(fn ($row) => $sheet->getCell('E'.$row)->getValue(), [3, 4, 5, 6]));
        $this->assertSame(['2025-04-17', '2025-04-17', '2026-12-01'], [$this->date($sheet, 'F3'), $this->date($sheet, 'F6'), $this->date($sheet, 'G6')]);
        $this->assertSame([2, 'Multan'], [(int) $sheet->getCell('A7')->getValue(), $sheet->getCell('B7')->getValue()]);
        $this->assertSame(route('initiatives.responses.evidence', [$this->initiative, DepartmentResponseDocument::sole()]), $sheet->getCell('H3')->getValue());
        $this->assertSame(6, $file->refresh()->row_count);

        $shadab = DB::table(self::TABLE)->where('emis_code', '32130911')->orderBy('id')->get();
        $this->assertSame(['Stipends released.', 'Fuel provided.', 'Two teachers posted.', 'Recruitment under way.'], $shadab->pluck('response')->all());
        $this->assertSame([$this->department->id], $shadab->pluck('submitted_by')->unique()->values()->all());
        $this->assertSame(2, DB::table(self::TABLE)->where('emis_code', '36130244')->count());

        // The department's next upload can start from this file, and the PDFs stay with the report.
        $path = tempnam(sys_get_temp_dir(), 'resp');
        file_put_contents($path, Storage::disk('local')->get($file->stored_path));
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => new UploadedFile($path, 'Special Education Dept Response Sheet.xlsx', null, null, true),
        ]);
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 2], array_intersect_key(session('psrpImport'), array_flip(['added', 'updated', 'unchanged'])));
        @unlink($path);

        $book = IOFactory::load(Storage::disk('local')->path($file->refresh()->stored_path));
        $book->getActiveSheet()->setCellValue('E4', 'Fuel provided for the whole year.');
        $changed = tempnam(sys_get_temp_dir(), 'resp').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($changed);
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => new UploadedFile($changed, 'Special Education Dept Response Sheet.xlsx', null, null, true),
        ]);
        $this->assertSame(1, session('psrpImport')['updated'] ?? null, json_encode(session('psrpImport')));
        @unlink($changed);

        $data = $this->actingAs($this->department)->getJson(route('initiatives.special-education-institutes.data', $this->initiative))->assertOk()->json();
        $this->assertSame([DepartmentResponseDocument::sole()->id], collect($data['schools'])->firstWhere('e', '32130911')['r'][0]['pd']);

        // Answering again adds PDFs to the report's PDFs; a photo it was sent with before PDFs replaced them stays linked.
        $photo = $this->oldPhoto($this->initiative->id, (new \App\Models\Initiatives\SpecialEducation\SpecialEducationResponse)->getTable(), (int) DepartmentResponseDocument::sole()->response_id, $this->reportKey('32130911'));
        $this->submit(['emis_code' => '32130911', 'report' => $this->reportKey('32130911'), 'items' => [
            ['response' => 'a'], ['response' => 'b'], ['response' => 'c'], ['response' => 'd'],
        ]])->assertSessionHas('initiativeFileSaved');
        $sheet = $this->sheet();
        $this->assertSame(['Evidence PDF 1', 'Image 1', 'Evidence PDF 2'], [$sheet->getCell('H2')->getValue(), $sheet->getCell('I2')->getValue(), $sheet->getCell('J2')->getValue()]);
        $this->assertSame(route('initiatives.responses.image', [$this->initiative, $photo]), $sheet->getCell('I3')->getValue());
        $this->assertSame(route('initiatives.responses.evidence', [$this->initiative, DepartmentResponseDocument::orderByDesc('id')->first()]), $sheet->getCell('J3')->getValue());
        $this->assertSame(2, DepartmentResponseDocument::count());
        $this->assertSame([$this->reportKey('32130911')], DepartmentResponseDocument::pluck('report_key')->unique()->values()->all());
        $report = collect($this->actingAs($this->department)->getJson(route('initiatives.special-education-institutes.data', $this->initiative))->json('schools'))->firstWhere('e', '32130911')['r'][0];
        $this->assertSame([[$photo->id], DepartmentResponseDocument::orderBy('position')->pluck('id')->all()], [$report['im'], $report['pd']]);
    }

    public function test_only_users_of_special_education_submit_here(): void
    {
        $other = User::factory()->create()->assignRole(['department-user', 'spe']);

        $this->actingAs($other)->post(route('initiatives.responses.report.store', $this->initiative), $this->fields())->assertForbidden();
        $this->actingAs($other)->getJson(route('initiatives.responses.reports', [$this->initiative, 'e' => '36130244']))->assertForbidden();
        $this->actingAs($this->admin)->post(route('initiatives.responses.report.store', $this->initiative), $this->fields())->assertSessionHas('initiativeFileSaved');
    }

    private function submit(array $changes = [])
    {
        return $this->actingAs($this->department)->post(route('initiatives.responses.report.store', $this->initiative), $this->fields($changes));
    }

    private function fields(array $changes = []): array
    {
        return array_merge([
            'emis_code' => '36130244',
            'report' => 'new',
            'reported_at' => '2026-11-12',
            'responded_at' => '2026-12-01',
            'items' => [
                ['issue' => 'Washrooms not clean', 'response' => 'Cleaning staff deployed.'],
                ['issue' => 'Free uniform not provided', 'response' => 'Uniforms issued.'],
            ],
            'evidence' => [$this->pdf()],
        ], $changes === [] ? ['responded_at' => '2026-11-20'] : $changes);
    }

    private function reportKey(string $emis): string
    {
        return $this->actingAs($this->department)->getJson(route('initiatives.responses.reports', [$this->initiative, 'e' => $emis]))->json('0.key');
    }

    private function sheet()
    {
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->latest('id')->firstOrFail();

        return IOFactory::load(Storage::disk('local')->path($file->stored_path))->getActiveSheet();
    }

    private function date($sheet, string $cell): string
    {
        return ExcelDate::excelToDateTimeObject($sheet->getCell($cell)->getValue())->format('Y-m-d');
    }

    // As the department keeps it: a title, headings in row 2, each institute's Sr, district and name merged
    // down its issue rows, and the dates on every row.
    private function departmentFile(): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('A1', 'SPECIAL EDUCATION DEPARTMENT');
        $sheet->mergeCells('A1:G1');
        $sheet->fromArray(['Sr.No. ', 'District', 'Institute Name', 'Overall Key Issues', 'Department Response', 'SMU Report Date', 'Department Response Date'], null, 'A2');
        $reported = ExcelDate::PHPToExcel(new \DateTime('2025-04-17'));
        $replied = ExcelDate::PHPToExcel(new \DateTime('2025-04-24'));
        $sheet->fromArray([1, 'Dera Ghazi Khan', 'Govt.Shadab School for MCC, D.G.Khan.', 'Delayed stipend provision', 'Delayed by budget release.', $reported, $replied], null, 'A3');
        $sheet->fromArray([null, null, null, 'Shortage of fuel', 'Instructions circulated.', $reported, $replied], null, 'A4');
        $sheet->fromArray([null, null, null, 'Shortage of teachers', null, $reported, $replied], null, 'A5');
        $sheet->fromArray([2, 'Multan', 'Govt. Special Education Centre Multan', 'Washrooms not clean', 'Cleaning staff deployed.', $reported, $replied], null, 'A6');
        $sheet->fromArray([null, null, null, 'Free uniform not provided', 'Uniforms issued.', $reported, $replied], null, 'A7');

        foreach (['A', 'B', 'C'] as $column) {
            $sheet->mergeCells($column.'3:'.$column.'5');
            $sheet->mergeCells($column.'6:'.$column.'7');
        }

        $sheet->getStyle('F3:G7')->getNumberFormat()->setFormatCode('m/d/yyyy');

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
            'file' => UploadedFile::fake()->createWithContent('Special Education Dept Response Sheet.xlsx', $content),
        ]);

        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));
    }
}
