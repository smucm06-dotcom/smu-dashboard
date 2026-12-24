<?php

namespace Tests\Feature;

use App\Dashboards\Initiatives\SchoolEducation\EcceClassifier;
use App\Models\Department;
use App\Models\DepartmentResponseDocument;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Role;
use App\Models\User;
use App\Support\InitiativeCards\InitiativeCardFigures;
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

// Early Childhood Care and Education: the three uploads (department list, our visits, the department's
// response), the page's figures as the design counts them, the records' data checks, the department's card,
// and Submit response, which writes a report's Sr, district and EMIS code on every row as the department does.
class EarlyChildhoodCareEducationTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const RESPONSES = 'early_childhood_care_education_responses';

    private Initiative $initiative;

    private User $admin;

    private User $department;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $department = Department::create(['code' => 'SED', 'name' => 'School Education']);
        $this->initiative = Initiative::create([
            'department_id' => $department->id,
            'table_name' => 'early_childhood_care_education',
            'name' => 'Early Childhood Care and Education',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'sed']);
        $this->department->givePermissionTo('sed.ecce');
    }

    public function test_the_uploads_and_the_page_count_as_the_design_does(): void
    {
        $this->uploadList();
        $this->assertSame(
            [['31110001', 'Bahawalpur', 'Bahawalpur City', 'SED'], ['32330002', 'Muzaffargarh', 'Kot Adu', 'Outsource'], ['32330003', 'Muzaffargarh', 'Muzaffargarh', 'SED']],
            DB::table('early_childhood_care_education_schools')->orderBy('emis_code')->get()->map(fn ($row) => [$row->emis_code, $row->district, $row->tehsil, $row->outsource_status])->all()
        );
        $this->assertNull(DB::table('early_childhood_care_education_schools')->where('emis_code', '32330003')->value('latitude'));

        // Every visit row is kept, the same day twice included; a file uploaded again adds only what is new.
        $this->assertSame(['added' => 5, 'updated' => 0, 'unchanged' => 0], $this->uploadVisits(array_slice($this->visits(), 0, 5)));
        $this->assertSame(['added' => 1, 'updated' => 1, 'unchanged' => 4], $this->uploadVisits($this->visits(true)));
        $this->assertSame(6, DB::table('early_childhood_care_education')->count());

        $this->uploadResponses($this->responseFile());
        $this->assertSame(4, DB::table(self::RESPONSES)->count());

        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertSee('Early Childhood Care and Education')
            ->assertSee('Department file, in 3 districts')
            ->assertSee('100% of total schools, 4 visits from Oct 2026 to Nov 2026')
            ->assertSee('Schools with at least one issue at the latest visit, 67% of visited')
            ->assertSee('Schools, on 4 points SMU raised; usually within 11 days')
            ->assertSee('Schools SMU went back to, to see what changed on the ground')
            ->assertSee('Explore the records')
            ->assertDontSee('About the data');

        $data = $this->actingAs($this->department)->getJson(route('initiatives.ecce.data', $this->initiative))->assertOk()->json();
        $schools = collect($data['schools'])->keyBy('k');

        // Kot Adu tehsil is a district of its own; the same day twice is one visit, the later one.
        $this->assertSame(['Bahawalpur', 'Kot Addu', 'Muzaffargarh'], $schools->pluck('d')->sort()->values()->all());
        $this->assertSame(['2026-10-05', '2026-11-20'], array_column($schools['31110001']['v'], 'dt'));
        $this->assertSame([], $schools['31110001']['v'][0]['iss']);
        $this->assertSame(['nofn'], $schools['32330002']['v'][0]['iss']);
        $this->assertSame(['schclosed'], $schools['32330003']['v'][0]['iss']);
        $this->assertNull($schools['32330003']['v'][0]['fac']);
        $this->assertSame(1, $schools['32330002']['o']);

        // The points SMU raised, read as the design reads them; a school not in the list has no pin.
        $points = collect($schools['31110001']['r']);
        $this->assertSame([['furn'], ['toilet']], $points->pluck('c')->all());
        $this->assertSame(['fixed', 'fixed'], $points->pluck('t')->all());
        $this->assertSame(['2026-10-05', '2026-11-20'], [$points[0]['tv'], $points[0]['fu']]);
        $this->assertSame(['plan'], array_column($schools['32330002']['r'], 't'));
        $this->assertSame([['EMIS 3222025', 'fixed', 1]], array_map(fn ($r) => [$r['n'], $r['t'], $r['sa']], $data['extra']));
        $this->assertSame(['2026-10-10'], $data['meta']['reports']);
        $this->assertSame('Unsafe building or too few rooms', $data['meta']['topics']['build']);

        // The records' data checks.
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))->assertViewHas('dataChecks', fn ($checks) => array_map(fn ($check) => $check['count'], $checks) === [
            'not_in_list' => 1, 'same_day' => 1, 'district_differs' => 1, 'students_absent_above' => 1,
            'teachers_absent_above' => 0, 'checklist_blank' => 1, 'functional_and_closed' => 1,
        ]);

        // A district made from a tehsil filters the records too.
        $this->actingAs($this->department)->get(route('initiatives.show', [$this->initiative, 'district' => 'Kot Addu']))
            ->assertViewHas('records', fn ($records) => $records->total() === 1 && $records->first()->emis_code === '32330002');

        // The department's card shows the page's first, second, issues and responses figures.
        $cards = app(InitiativeCardFigures::class)->forInitiatives(collect([$this->initiative]))[$this->initiative->id];
        $this->assertSame([['Total schools', '3'], ['Visited by SMU', '3'], ['Issues found', '2'], ['Department responses', '3']],
            array_map(fn ($card) => [$card['label'], $card['value']], $cards));
        $this->assertSame('triangle-alert', $cards[2]['icon']);
    }

    public function test_the_response_file_uploaded_again_changes_only_what_changed(): void
    {
        $this->uploadList();
        $this->uploadResponses($this->responseFile());

        $this->uploadResponses($this->responseFile());
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 3], $this->counts());

        $this->uploadResponses($this->responseFile(['Toilet cleaned.' => 'Toilet repaired and cleaned.']));
        $this->assertSame(['added' => 0, 'updated' => 1, 'unchanged' => 2], $this->counts());
        $this->assertSame('Toilet repaired and cleaned.', DB::table(self::RESPONSES)->where('issue', 'Toilet dirty')->value('response'));
        $this->assertSame(4, DB::table(self::RESPONSES)->count());
    }

    public function test_submit_response_writes_the_report_details_on_every_row(): void
    {
        $this->uploadList();
        $this->uploadResponses($this->responseFile());

        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()->assertSee('Submit response')->assertSee('School name or EMIS')->assertSee('Type a school name or EMIS code');
        $this->assertSame([['e' => '32330002', 'n' => 'GPS Kot Adu Road', 'd' => 'Kot Addu']], $this->actingAs($this->department)
            ->getJson(route('initiatives.responses.schools', [$this->initiative, 'q' => '32330002']))->json());

        // A new report on a school.
        $this->submit(['emis_code' => '32330003', 'report' => 'new', 'reported_at' => '2026-11-12', 'responded_at' => '2026-11-20', 'items' => [
            ['issue' => 'Room locked', 'response' => 'Room opened and in use now.'], ['issue' => 'No water', 'response' => 'Water cooler installed.'],
        ]])->assertSessionHas('initiativeFileSaved');

        $sheet = $this->sheet();
        $this->assertSame([], $sheet->getMergeCells());
        $this->assertSame([[4, 'Muzaffargarh', '32330003', 'Room locked'], [4, 'Muzaffargarh', '32330003', 'No water']], [
            [(int) $sheet->getCell('A6')->getValue(), $sheet->getCell('B6')->getValue(), (string) $sheet->getCell('C6')->getValue(), $sheet->getCell('E6')->getValue()],
            [(int) $sheet->getCell('A7')->getValue(), $sheet->getCell('B7')->getValue(), (string) $sheet->getCell('C7')->getValue(), $sheet->getCell('E7')->getValue()],
        ]);
        $this->assertSame(route('initiatives.responses.evidence', [$this->initiative, DepartmentResponseDocument::sole()]), $sheet->getCell('H6')->getValue());
        $this->assertSame([$this->department->id], DB::table(self::RESPONSES)->where('emis_code', '32330003')->pluck('submitted_by')->unique()->values()->all());

        // The same school and date again is the report already in the sheet.
        $this->submit(['emis_code' => '32330003', 'report' => 'new', 'reported_at' => '2026-11-12', 'responded_at' => '2026-11-20', 'items' => [['issue' => 'x', 'response' => 'y']]])
            ->assertSessionHasErrorsIn('responseForm', ['reported_at' => 'A report of this date on this school is already in the sheet. Choose it above to answer it.']);

        // A report in the sheet answered in place: one point added, the report below moves down.
        $reports = $this->actingAs($this->department)->getJson(route('initiatives.responses.reports', [$this->initiative, 'e' => '31110001']))->json();
        $this->assertSame([['2026-10-10', 1, 2]], array_map(fn ($r) => [$r['date'], $r['sr'], count($r['items'])], $reports));
        $this->submit(['emis_code' => '31110001', 'report' => $reports[0]['key'], 'responded_at' => '2026-10-20', 'items' => [
            ['response' => 'Furniture has been provided.'], ['response' => 'Toilet cleaned.'], ['issue' => 'Charts missing', 'response' => 'Charts displayed.'],
        ]])->assertSessionHas('initiativeFileSaved');

        $sheet = $this->sheet();
        $this->assertSame(['Lack of furniture in ECCE room', 'Toilet dirty', 'Charts missing', 'ECCE classroom not functional'],
            array_map(fn ($row) => $sheet->getCell('E'.$row)->getValue(), [2, 3, 4, 5]));
        $this->assertSame([1, 'Bahawalpur', '31110001'], [(int) $sheet->getCell('A4')->getValue(), $sheet->getCell('B4')->getValue(), (string) $sheet->getCell('C4')->getValue()]);
        $this->assertSame('2026-10-10', ExcelDate::excelToDateTimeObject($sheet->getCell('D4')->getValue())->format('Y-m-d'));
        $this->assertSame(3, DB::table(self::RESPONSES)->where('emis_code', '31110001')->count());

        // The department's next upload can start from this file.
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->latest('id')->firstOrFail();
        $this->uploadResponses(Storage::disk('local')->get($file->stored_path));
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 4], $this->counts());
    }

    public function test_the_response_types_follow_the_design(): void
    {
        $this->assertSame('fixed', EcceClassifier::type('Furniture has been provided to the ECCE room.'));
        $this->assertSame('plan', EcceClassifier::type('Furniture will be provided after availability of funds.'));
        $this->assertSame('disp', EcceClassifier::type('The classroom was already clean on the day.'));
        $this->assertSame('other', EcceClassifier::type('Outsourced school, under the supervision of PEF.'));
        $this->assertSame(['fixed', true], [EcceClassifier::type('Explanation called from the teacher.'), EcceClassifier::staffAction('Explanation called from the teacher.')]);
        $this->assertSame(['furn', 'toilet'], EcceClassifier::topics('Lack of chairs and the washroom is dirty'));
        $this->assertSame(['other'], EcceClassifier::topics('Something else'));
    }

    private function counts(): array
    {
        return array_intersect_key(session('psrpImport'), array_flip(['added', 'updated', 'unchanged']));
    }

    private function submit(array $fields)
    {
        return $this->actingAs($this->department)->post(route('initiatives.responses.report.store', $this->initiative),
            $fields + ['evidence' => [$this->pdf()]]);
    }

    private function sheet()
    {
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->latest('id')->firstOrFail();

        return IOFactory::load(Storage::disk('local')->path($file->stored_path))->getActiveSheet();
    }

    private function uploadList(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([
            ['EMIS Code', 'School Name', 'District', 'Tehsil', 'Phase', 'Outsource Status', 'Latitude ', 'Longitude ', 'School Head Name', 'School Head Contact'],
            [31110001, 'GPS Model Town', 'BAHAWALPUR', 'BAHAWALPUR CITY', 'Phase-I', 'SED', 29.3912345, 71.6812345, 'Head One', '03000000000'],
            [32330002, 'GPS Kot Adu Road', 'MUZAFFARGARH', 'KOT ADU', 'Phase-I', 'Outsource', 30.4712345, 70.9612345, 'Head Two', '03000000001'],
            [32330003, 'GGPS Basti', 'MUZAFFARGARH', 'MUZAFFARGARH', 'Phase-II', 'SED', '-', '-', 'Head Three', '03000000002'],
        ]);

        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_LIST,
            'file' => UploadedFile::fake()->createWithContent('Early Childhood Classrooms - Departmen File.xlsx', $this->xlsx($book)),
        ])->assertSessionHasNoErrors();
    }

    // The visit file's own headings and blanks ("Null"). With $grown, the first visit is corrected and one is added.
    private function visits(bool $grown = false): array
    {
        $no = array_fill(0, 9, 'No');
        $rows = [
            // Same school, same day: the later entry is the one the page counts.
            ['2026-10-05 09:00:00', 'Field Agent', 'a@example.test', 'Bahawalpur', '31110001', 'GPS Model Town', 29.3912345, 71.6812345, 'Yes', 300, 20, 30, 10, 2, 0, 'Good', 'Yes', 5, 10, 2, 2, 'Yes', ...array_fill(0, 8, 'Yes'), 'ECCE kits, water', 'Yes', 'No', 'No', 'No', 'No', 'No', 'No', 'No', 'Yes'],
            ['2026-10-05 11:00:00', 'Field Agent', 'a@example.test', 'Bahawalpur', '31110001', 'GPS Model Town', 29.3912345, 71.6812345, 'Yes', 300, 20, 2, 10, 2, 0, 'Good', 'Yes', 5, 10, 2, 2, 'Yes', ...array_fill(0, 8, 'Yes'), 'ECCE kits, water', ...$no],
            ['2026-10-07 10:00:00', 'DFP', 'b@example.test', 'Kot Addu', '32330002', 'GPS Kot Adu Road', 30.4712345, 70.9612345, 'No', 200, 15, 3, 8, 1, 0, 'Average', 'No', 0, 0, 0, 1, 'No', ...array_fill(0, 8, 'No'), 'None', ...$no],
            ['2026-10-08 10:00:00', 'Field Agent', 'c@example.test', 'Layyah', '32330003', 'GGPS Basti', 'Null', 'Null', 'School closed', 'Null', 'Null', 'Null', 'Null', 'Null', 'Null', 'Null', 'Null', 'Null', 'Null', 'Null', 'Null', 'Null', ...array_fill(0, 8, 'Null'), 'Null', ...array_fill(0, 9, 'Null')],
            ['2026-10-09 10:00:00', 'Field Agent', 'd@example.test', 'Layyah', '99999999', 'Not on the list', 'Null', 'Null', 'Yes', 100, 10, 1, 5, 1, 0, 'Good', 'Yes', 1, 1, 1, 1, 'Yes', ...array_fill(0, 8, 'Yes'), 'All', ...$no],
        ];

        if ($grown) {
            $rows[2][11] = 4;
            $rows[] = ['2026-11-20 10:00:00', 'Field Agent', 'a@example.test', 'Bahawalpur', '31110001', 'GPS Model Town', 29.3912345, 71.6812345, 'Yes', 300, 22, 2, 10, 2, 0, 'Good', 'Yes', 5, 10, 2, 2, 'Yes', ...array_fill(0, 8, 'Yes'), 'ECCE kits, water', ...$no];
        }

        return $rows;
    }

    private function uploadVisits(array $rows): array
    {
        $headings = ['timestamp', 'district_agent', 'email', 'district', 'emis_code', 'school_name', 'latitude', 'longitude', 'ecce_classroom_functional',
            'students_registered_as_school', 'students_registered_as_ecce', 'number_of_students_absent_ecce', 'total_teachers_in_school', 'number_of_ecce_teachers_assigned',
            'number_of_ecce_teachers_absent', 'classroom_cleanliness', 'furniture_available', 'total_desks', 'total_chairs', 'total_tables', 'total_air_fans', 'stationery_available',
            'facility_ecce_kits', 'facility_children_seating_furniture', 'facility_charts_posters_materials', 'facility_teaching_materials', 'facility_clean_drinking_water',
            'facility_children_toilet', 'facility_fans_ventilation', 'facility_classroom_cleaning', 'facilities_available', 'lack_of_furniture', 'no_teaching_materials',
            'poor_cleanliness', 'lack_of_fans_ventilation', 'no_clean_drinking_water', 'unusable_dirty_toilet', 'low_child_attendance', 'teacher_absenteeism', 'classroom_closed'];

        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('ecce_visits')->fromArray([$headings, ...$rows]);

        $this->actingAs($this->admin)->post(route('initiatives.ecce.import', $this->initiative), [
            'file' => UploadedFile::fake()->createWithContent('ECCE classrooms - Visit.xlsx', $this->xlsx($book)),
        ]);

        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));

        return $this->counts();
    }

    // As the department keeps it: Sr, district, EMIS code and the SMU report date on every row of a report.
    private function responseFile(array $replace = []): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('ecce_responses');
        $sheet->fromArray(['sr_no', 'district', 'emis_code', 'smu_visit_date', 'analysis_report_remarks', 'department_response_date', 'department_response']);
        $date = fn (string $iso) => ExcelDate::PHPToExcel(new \DateTime($iso));
        $rows = [
            [1, 'Bahawalpur', 31110001, $date('2026-10-10'), 'Lack of furniture in ECCE room', $date('2026-10-20'), 'Furniture has been provided.'],
            [1, 'Bahawalpur', 31110001, $date('2026-10-10'), 'Toilet dirty', $date('2026-10-20'), 'Toilet cleaned.'],
            [2, 'Kot Addu', 32330002, $date('2026-10-10'), 'ECCE classroom not functional', $date('2026-10-25'), 'Funds awaited, furniture will be provided.'],
            [3, 'Layyah', 3222025, $date('2026-10-10'), 'Teacher absent', $date('2026-10-22'), 'Explanation called from the teacher.'],
        ];

        foreach ($rows as $index => $row) {
            $row[6] = $replace[$row[6]] ?? $row[6];
            $sheet->fromArray($row, null, 'A'.($index + 2));
        }

        $sheet->getStyle('D2:D5')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $sheet->getStyle('F2:F5')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        return $this->xlsx($book);
    }

    private function uploadResponses(string $content): void
    {
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->createWithContent('ECCE- Response.xlsx', $content),
        ]);

        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));
    }

    private function xlsx(Spreadsheet $book): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }
}
