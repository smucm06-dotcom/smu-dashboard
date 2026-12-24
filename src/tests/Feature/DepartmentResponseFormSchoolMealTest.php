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

// Submit response on the School Meal page, as on PSRP (DepartmentResponseFormTest), with its own response
// file: the SMU letter date as the report date, the page's districts (a tehsil the files name as a district),
// and observations shared by several schools as merged cells.
class DepartmentResponseFormSchoolMealTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const TABLE = 'punjab_schools_meal_program_responses';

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
            'table_name' => 'punjab_schools_meal_program',
            'name' => 'School Meal',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'sed']);
        $this->department->givePermissionTo('sed.school_meal');

        $list = InitiativeFile::create([
            'initiative_id' => $this->initiative->id,
            'type' => InitiativeFile::TYPE_DEPARTMENT_LIST,
            'original_name' => 'list.xlsx',
            'stored_path' => 'initiatives/list.xlsx',
        ]);

        foreach ([
            ['32320171', 'GPS Kot Addu City', 'Muzaffargarh', 'Kot Adu'],
            ['32320687', 'GGPS Basti Arain', 'Muzaffargarh', 'Kot Adu'],
            ['32320624', 'GPS Chak 5', 'Muzaffargarh', 'Kot Adu'],
            ['32310001', 'GPS Muzaffargarh', 'Muzaffargarh', 'Muzaffargarh'],
        ] as [$emis, $name, $district, $tehsil]) {
            DB::table('punjab_schools_meal_program_schools')->insert([
                'initiative_file_id' => $list->id, 'emis_code' => $emis, 'school_name' => $name, 'district' => $district,
                'tehsil' => $tehsil, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Our visit file names Kot Addu as a district, so its schools are under it on the page.
        DB::table('punjab_schools_meal_program')->insert([
            'visited_at' => '2026-11-05 10:00:00', 'district' => 'Kot Addu', 'emis_code' => '32320171', 'school_name' => 'GPS Kot Addu City',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_form_has_the_response_files_own_fields_and_the_pages_district(): void
    {
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()->assertSee('Submit response')
            ->assertSee('SMU Observation')->assertSee('SMU letter data')->assertSee('Department Response date')
            ->assertSee('Submitting again for the same school and SMU letter data updates that reply');

        $this->assertSame([['e' => '32320687', 'n' => 'GGPS Basti Arain', 'd' => 'Kot Addu']], $this->actingAs($this->department)
            ->getJson(route('initiatives.responses.schools', [$this->initiative, 'q' => 'basti']))->json());
        $this->assertSame('Muzaffargarh', $this->actingAs($this->department)
            ->getJson(route('initiatives.responses.schools', [$this->initiative, 'q' => '32310001']))->json('0.d'));
    }

    public function test_a_reply_is_saved_shown_and_updated(): void
    {
        $this->submit()->assertSessionHas('initiativeFileSaved',
            'Reply added for GGPS Basti Arain, EMIS 32320687, with 1 PDF. It was added to the end of School Meal department response.xlsx.');

        $reply = DB::table(self::TABLE)->sole();
        $this->assertSame(['32320687', 'Kot Addu', '2026-11-12', '2026-11-20', 'Milk stock not stored properly.', 'Storage arranged.', 1, null],
            [$reply->emis_code, $reply->district, substr($reply->letter_date, 0, 10), substr($reply->responded_at, 0, 10), $reply->smu_observation, $reply->response, (int) $reply->source_sr, $reply->observation_block]);
        $this->assertSame($this->department->id, (int) $reply->submitted_by);

        $data = $this->actingAs($this->department)->getJson(route('initiatives.school-meal.data', $this->initiative))->assertOk()->json();
        $report = collect($data['reports'] ?? [])->firstWhere('e', '32320687')
            ?? collect($data['schools'])->flatMap(fn ($school) => $school['r'] ?? [])->firstWhere('e', '32320687');
        $this->assertSame([DepartmentResponseDocument::sole()->id], $report['pd']);

        $this->submit(['evidence' => []])->assertSessionHasErrorsIn('responseForm', ['evidence' => 'Attach at least one PDF as evidence.']);
        $this->submit(['response' => 'Storage arranged and checked.'])->assertSessionHas('initiativeFileSaved');
        $this->assertSame('Storage arranged and checked.', DB::table(self::TABLE)->sole()->response);

        $this->submit(['responded_at' => '2026-11-01'])
            ->assertSessionHasErrorsIn('responseForm', ['responded_at' => "Department Response date can't be before SMU letter data."]);
    }

    public function test_a_school_sharing_an_observation_gets_its_own_response_cell(): void
    {
        $this->upload($this->departmentFile());
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->sole();
        $this->assertSame([3, 3, 3], $this->blocks());

        // The middle school answers again with the same observation, letter and response date: only its
        // response leaves the shared cell.
        $this->submit(['emis_code' => '32320687', 'letter_date' => '2026-11-10', 'responded_at' => '2026-11-15',
            'smu_observation' => 'Stock not received in time.', 'response' => 'Supplier warned for this school.'])
            ->assertSessionHas('initiativeFileSaved', 'Reply updated for GGPS Basti Arain, EMIS 32320687, with 1 PDF. Its row was updated in Department Response School Meal.xlsx.');

        $sheet = $this->sheet($file);
        $this->assertEqualsCanonicalizing(['A1:G1', 'D3:D5', 'E3:E5', 'G3:G5'], array_keys($sheet->getMergeCells()));
        $this->assertSame(['Supplier told to deliver on time.', 'Supplier warned for this school.', 'Supplier told to deliver on time.'],
            [$sheet->getCell('F3')->getValue(), $sheet->getCell('F4')->getValue(), $sheet->getCell('F5')->getValue()]);
        $this->assertSame(['Supplier told to deliver on time.', 'Supplier warned for this school.', 'Supplier told to deliver on time.'],
            DB::table(self::TABLE)->orderBy('source_sr')->pluck('response')->all());
        $this->assertSame([3, 3, 3], $this->blocks());

        // The first school's observation changes: it leaves the shared observation, the other two still share it.
        // Its letter and response dates are the same, so those cells stay shared by all three.
        $this->submit(['emis_code' => '32320171', 'letter_date' => '2026-11-10', 'responded_at' => '2026-11-15',
            'smu_observation' => 'Stock not received in time; milk expired.', 'response' => 'Expired milk replaced.'])
            ->assertSessionHas('initiativeFileSaved');

        $sheet = $this->sheet($file);
        $this->assertEqualsCanonicalizing(['A1:G1', 'D4:D5', 'E3:E5', 'G3:G5'], array_keys($sheet->getMergeCells()));
        $this->assertSame(['Stock not received in time; milk expired.', 'Stock not received in time.'], [$sheet->getCell('D3')->getValue(), $sheet->getCell('D4')->getValue()]);
        $this->assertSame([null, 4, 4], $this->blocks());
        $this->assertSame(2, DB::table(self::TABLE)->where('submitted_by', $this->department->id)->count());

        // A new school goes at the end, and the department's next upload can start from this file.
        $this->submit(['emis_code' => '32310001'])->assertSessionHas('initiativeFileSaved');
        $this->assertSame([4, 32310001], [(int) $this->sheet($file)->getCell('A6')->getValue(), (int) $this->sheet($file)->getCell('C6')->getValue()]);

        $path = tempnam(sys_get_temp_dir(), 'resp');
        file_put_contents($path, Storage::disk('local')->get($file->stored_path));
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => new UploadedFile($path, 'Department Response School Meal.xlsx', null, null, true),
        ]);
        $result = session('psrpImport');
        $this->assertArrayNotHasKey('failure', $result, json_encode($result));
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 4], array_intersect_key($result, array_flip(['added', 'updated', 'unchanged'])));
        $this->assertSame([null, 4, 4, null], DB::table(self::TABLE)->orderBy('source_sr')->pluck('observation_block')->map(fn ($block) => $block === null ? null : (int) $block)->all());
        @unlink($path);
    }

    public function test_only_users_of_school_meal_submit_here(): void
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
            'emis_code' => '32320687',
            'smu_observation' => 'Milk stock not stored properly.',
            'letter_date' => '2026-11-12',
            'response' => 'Storage arranged.',
            'responded_at' => '2026-11-20',
            'evidence' => [$this->pdf()],
        ], $changes);
    }

    // The three replies' observation blocks, by Sr.
    private function blocks(): array
    {
        return DB::table(self::TABLE)->orderBy('source_sr')->limit(3)->pluck('observation_block')
            ->map(fn ($block) => $block === null ? null : (int) $block)->all();
    }

    private function sheet(InitiativeFile $file)
    {
        return IOFactory::load(Storage::disk('local')->path($file->refresh()->stored_path))->getActiveSheet();
    }

    // As the department keeps it: a merged title row, headings in row 2, one observation, letter date,
    // response and response date shared by three schools (merged cells), dates as m/d/yyyy.
    private function departmentFile(): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('A1', 'SCHOOL NUTRITION PROGRAMME');
        $sheet->mergeCells('A1:G1');
        $sheet->fromArray(['Sr. No. ', 'District ', 'EMIS ', 'SMU Observation ', 'SMU letter data', 'Response ', 'Department Response date'], null, 'A2');
        $sheet->fromArray([1, 'Kot Addu', 32320171, 'Stock not received in time.', ExcelDate::PHPToExcel(new \DateTime('2026-11-10')), 'Supplier told to deliver on time.', ExcelDate::PHPToExcel(new \DateTime('2026-11-15'))], null, 'A3');
        $sheet->fromArray([2, 'Kot Addu', 32320687], null, 'A4');
        $sheet->fromArray([3, 'Kot Addu', 32320624], null, 'A5');

        foreach (['D', 'E', 'F', 'G'] as $column) {
            $sheet->mergeCells($column.'3:'.$column.'5');
        }

        $sheet->getStyle('E3:E5')->getNumberFormat()->setFormatCode('m/d/yyyy');
        $sheet->getStyle('G3:G5')->getNumberFormat()->setFormatCode('m/d/yyyy');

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
            'file' => UploadedFile::fake()->createWithContent('Department Response School Meal.xlsx', $content),
        ]);

        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));
    }
}
