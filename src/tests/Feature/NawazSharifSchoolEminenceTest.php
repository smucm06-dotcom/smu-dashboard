<?php

namespace Tests\Feature;

use App\Dashboards\Initiatives\SchoolEducation\NsseClassifier;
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

// Nawaz Sharif School of Eminence: the three uploads (the department's list of campuses, our visits in rounds, the
// department's response), the page's figures as the design counts them, the records' data checks, the
// department's card, and Submit response, which writes a report as the department's sheet has it: Sr, district,
// site name and both dates once, merged down the report's rows.
class NawazSharifSchoolEminenceTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const RESPONSES = 'nawaz_sharif_school_eminence_responses';

    private const ATTOCK = 'ATK-ATK-NSSE-0002-01';

    private const NAROWAL = 'NRW-NRW-NSSE-0001-01';

    private const LODHRAN = 'LDN-LDN-NSSE-0003-01';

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
            'table_name' => 'nawaz_sharif_school_eminence',
            'name' => 'Nawaz Sharif School of Eminence',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'sed']);
        $this->department->givePermissionTo('sed.nsse');
    }

    public function test_the_page_loads_before_any_file_is_uploaded(): void
    {
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertSee('No department file yet')
            ->assertSee('Impact and Department Response')
            ->assertSee('How districts compare')
            ->assertSee('Explore the records')
            ->assertDontSee('About the data');

        $data = $this->actingAs($this->department)->getJson(route('initiatives.nsse.data', $this->initiative))->assertOk()->json();
        $this->assertSame([[], []], [$data['schools'], $data['extra']]);
        $this->assertSame([0, 0, []], [$data['meta']['minKey'], $data['meta']['maxKey'], $data['meta']['rounds']]);
    }

    public function test_the_uploads_and_the_page_count_as_the_design_does(): void
    {
        $this->uploadList();
        $this->assertSame(
            [[self::ATTOCK, 'Attock', 'Girls'], [self::LODHRAN, 'Lodhran', 'Boys'], [self::NAROWAL, 'Narowal', 'Boys']],
            DB::table('nawaz_sharif_school_eminence_schools')->orderBy('school_code')->get()->map(fn ($row) => [$row->school_code, $row->district, $row->allocated_campus])->all()
        );
        // "-" is no location; a location outside Punjab is not kept either.
        $this->assertNull(DB::table('nawaz_sharif_school_eminence_schools')->where('school_code', self::LODHRAN)->value('latitude'));

        // A campus has one visit per round; a file uploaded again adds what is new and updates what changed.
        $this->assertSame(['added' => 3, 'updated' => 0, 'unchanged' => 0], $this->uploadVisits(array_slice($this->visits(), 0, 3)));
        $this->assertSame(['added' => 1, 'updated' => 1, 'unchanged' => 2], $this->uploadVisits($this->visits(true)));
        $this->assertSame(4, DB::table('nawaz_sharif_school_eminence')->count());
        $this->assertSame(12, DB::table('nawaz_sharif_school_eminence')->where('school_id', 'NSSE-002')->value('total_teachers'));

        $this->uploadResponses($this->responseFile());
        $this->assertSame(3, DB::table(self::RESPONSES)->count());
        // The campus of each report, found by its site name in the same district; none for a site on no list.
        $this->assertSame([self::NAROWAL, self::NAROWAL, null], DB::table(self::RESPONSES)->orderBy('id')->pluck('school_code')->all());
        // Both dates are merged down the report's rows in the file, and read on every row.
        $this->assertSame([['2026-10-21', '2026-10-26'], ['2026-10-21', '2026-10-26'], ['2026-11-11', '2026-11-20']],
            DB::table(self::RESPONSES)->orderBy('id')->get()->map(fn ($row) => [$row->reported_at, $row->responded_at])->all());

        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertSee('Nawaz Sharif School of Eminence')
            ->assertSee('Functional schools in the department file, in 3 districts')
            ->assertSee('67% of total schools; 4 visits in two rounds, plus 1 campus not in the list')
            ->assertSee('Schools with at least one issue at the latest visit, 33% of visited')
            ->assertSee('Schools SMU reported to the department; it usually responded within 7 days')
            ->assertSee('Schools SMU saw in Round 1 and again in Round 2')
            ->assertSee('Impact and Department Response')
            ->assertSee('Explore the records')
            ->assertDontSee('About the data');

        $data = $this->actingAs($this->department)->getJson(route('initiatives.nsse.data', $this->initiative))->assertOk()->json();
        $schools = collect($data['schools'])->keyBy('k');

        // The three listed campuses, then the campus SMU visited that is not on the list, at the field team's GPS.
        $this->assertSame([self::ATTOCK, self::NAROWAL, self::LODHRAN, 'NSSE-051'], $schools->keys()->all());
        $this->assertSame([0, 0, 0, 1], $schools->pluck('x')->all());
        $this->assertSame(['Layyah', null], [$schools['NSSE-051']['d'], $schools['NSSE-051']['la']]);
        $this->assertSame([1, 2], array_column($schools[self::ATTOCK]['v'], 'rd'));
        $this->assertSame(['2026-05-02', '2026-09-20'], array_column($schools[self::ATTOCK]['v'], 'dt'));
        $this->assertSame([2, 0], [$schools[self::ATTOCK]['v'][0]['fn'], $schools[self::ATTOCK]['v'][0]['bio']]);
        $this->assertSame(['G', 'Rented'], [$schools[self::ATTOCK]['v'][0]['ty'], $schools[self::ATTOCK]['v'][0]['b']]);
        $this->assertSame(['abc123', 'def456'], $schools[self::ATTOCK]['v'][0]['ph']);
        $this->assertSame([], $schools[self::LODHRAN]['v']);

        // The points SMU raised, read as the design reads them; a report on no campus on file has no pin.
        $points = collect($schools[self::NAROWAL]['r']);
        $this->assertSame(['act', 'disp'], $points->pluck('t')->all());
        $this->assertSame(['other', 'class'], $points->pluck('c')->all());
        $this->assertSame([['Unknown Road, Kasur', 'Kasur', 'act', 'wash']], array_map(fn ($r) => [$r['n'], $r['d'], $r['t'], $r['c']], $data['extra']));
        $this->assertSame([1, 2], $data['meta']['rounds']);
        $this->assertSame([20260502, 20260920], [$data['meta']['minKey'], $data['meta']['maxKey']]);
        $this->assertSame(['2026-10-21', '2026-11-11'], $data['meta']['reports']);
        $this->assertSame('Fewer classrooms or classroom condition', $data['meta']['topics']['class']);

        // The records' data checks.
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))->assertViewHas('dataChecks', fn ($checks) => array_map(fn ($check) => $check['count'], $checks) === [
            'not_in_list' => 1, 'round_order' => 0, 'students_present_above' => 1, 'teachers_present_above' => 0,
            'classrooms_above' => 0, 'washrooms_above' => 0, 'no_gps' => 1, 'no_photos' => 1,
        ]);

        // A district chosen filters the records as the findings show it, and so do the dates.
        $this->actingAs($this->department)->get(route('initiatives.show', [$this->initiative, 'district' => 'Attock']))
            ->assertViewHas('records', fn ($records) => $records->total() === 2);
        $this->actingAs($this->department)->get(route('initiatives.show', [$this->initiative, 'from' => '2026-07-01']))
            ->assertViewHas('records', fn ($records) => $records->total() === 2);

        // The department's card shows the page's first four figures.
        $cards = app(InitiativeCardFigures::class)->forInitiatives(collect([$this->initiative]))[$this->initiative->id];
        $this->assertSame([['Total schools', '3'], ['Visited by SMU', '2'], ['Issues found', '1'], ['Department responses', '2']],
            array_map(fn ($card) => [$card['label'], $card['value']], $cards));
        $this->assertSame('school', $cards[0]['icon']);

        // The map's download: the visits asked for, under the visit file's own headings.
        $ids = DB::table('nawaz_sharif_school_eminence')->where('school_id', 'NSSE-002')->pluck('id')->implode(',');
        $download = $this->actingAs($this->department)->post(route('initiatives.nsse.map-download', $this->initiative), ['ids' => $ids, 'file_name' => 'No biometric attendance'])->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $download->streamedContent());
        $rows = IOFactory::load($path)->getActiveSheet()->toArray();
        unlink($path);
        $this->assertSame([self::VISIT_HEADINGS, 'NSSE-002'], [$rows[0], $rows[1][0]]);
        $this->assertCount(2, $rows);
    }

    public function test_the_response_file_uploaded_again_changes_only_what_changed(): void
    {
        $this->uploadList();
        $this->uploadResponses($this->responseFile());

        $this->uploadResponses($this->responseFile());
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 2], $this->counts());

        $this->uploadResponses($this->responseFile(['Washrooms have been cleaned.' => 'Washrooms have been repaired and cleaned.']));
        $this->assertSame(['added' => 0, 'updated' => 1, 'unchanged' => 1], $this->counts());
        $this->assertSame('Washrooms have been repaired and cleaned.', DB::table(self::RESPONSES)->where('issue', 'Washrooms dirty.')->value('response'));
        $this->assertSame(3, DB::table(self::RESPONSES)->count());
    }

    public function test_a_visit_file_with_a_bad_row_saves_nothing(): void
    {
        $rows = $this->visits();
        $rows[1][2] = 0;

        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('nsse_visits')->fromArray([self::VISIT_HEADINGS, ...$rows]);
        $this->actingAs($this->admin)->post(route('initiatives.nsse.import', $this->initiative), [
            'file' => UploadedFile::fake()->createWithContent('NSSE - Visit.xlsx', $this->xlsx($book)),
        ]);

        $this->assertArrayHasKey('failure', session('psrpImport'));
        $this->assertSame(0, DB::table('nawaz_sharif_school_eminence')->count());
    }

    public function test_submit_response_writes_the_report_as_the_department_sheet_has_it(): void
    {
        $this->uploadList();
        $this->uploadResponses($this->responseFile());

        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()->assertSee('Submit response')->assertSee('Site Name or School code')->assertSee('Type a campus name or school code');
        $this->assertSame([['e' => self::NAROWAL, 'n' => 'Manak Bypass, Main Narowal Road, Narowal', 'd' => 'Narowal']], $this->actingAs($this->department)
            ->getJson(route('initiatives.responses.schools', [$this->initiative, 'q' => 'NRW-NRW']))->json());

        // A code that is not a school code is refused.
        $this->submit(['emis_code' => 'NRW NRW', 'report' => 'new', 'reported_at' => '2026-11-25', 'responded_at' => '2026-12-02', 'items' => [['issue' => 'x', 'response' => 'y']]])
            ->assertSessionHasErrorsIn('responseForm', ['emis_code']);

        // A new report on a campus: its Sr, district, site name and both dates once, merged down its rows.
        $this->submit(['emis_code' => self::LODHRAN, 'report' => 'new', 'reported_at' => '2026-11-25', 'responded_at' => '2026-12-02', 'items' => [
            ['issue' => 'Library closed', 'response' => 'Library opened and in use now.'], ['issue' => 'No drinking water', 'response' => 'Water filter installed.'],
        ]])->assertSessionHas('initiativeFileSaved');

        $sheet = $this->sheet();
        $this->assertSame([3, 'Lodhran', 'Kehror Pakka Road, Lodhran', 'Library closed', 'No drinking water'], [
            (int) $sheet->getCell('A6')->getValue(), $sheet->getCell('B6')->getValue(), $sheet->getCell('C6')->getValue(), $sheet->getCell('D6')->getValue(), $sheet->getCell('D7')->getValue(),
        ]);
        foreach (['A6:A7', 'B6:B7', 'C6:C7', 'E6:E7', 'G6:G7'] as $range) {
            $this->assertContains($range, array_values($sheet->getMergeCells()));
        }
        $this->assertSame('2026-12-02', ExcelDate::excelToDateTimeObject($sheet->getCell('G6')->getValue())->format('Y-m-d'));
        $this->assertSame(route('initiatives.responses.evidence', [$this->initiative, DepartmentResponseDocument::sole()]), $sheet->getCell('H6')->getValue());
        $this->assertSame([self::LODHRAN], DB::table(self::RESPONSES)->where('site_name', 'Kehror Pakka Road, Lodhran')->pluck('school_code')->unique()->values()->all());
        $this->assertSame([$this->department->id], DB::table(self::RESPONSES)->where('school_code', self::LODHRAN)->pluck('submitted_by')->unique()->values()->all());

        // A report in the sheet answered in place: one point added, both merges grow and the reports below move down.
        $reports = $this->actingAs($this->department)->getJson(route('initiatives.responses.reports', [$this->initiative, 'e' => self::NAROWAL]))->json();
        $this->assertSame([['2026-10-21', 1, 2]], array_map(fn ($r) => [$r['date'], $r['sr'], count($r['items'])], $reports));
        $this->submit(['emis_code' => self::NAROWAL, 'report' => $reports[0]['key'], 'responded_at' => '2026-10-26', 'items' => [
            ['response' => 'The school has been directed to install the biometric system.'], ['response' => 'The school has a total of 12 classrooms; the SMU team counted wrong.'],
            ['issue' => 'PTMs not held', 'response' => 'PTMs will be held every month.'],
        ]])->assertSessionHas('initiativeFileSaved');

        $sheet = $this->sheet();
        $this->assertSame(['Biometric attendance system not available.', 'Total classrooms decreased from 12 to 10.', 'PTMs not held', 'Washrooms dirty.'],
            array_map(fn ($row) => $sheet->getCell('D'.$row)->getValue(), [3, 4, 5, 6]));
        foreach (['A3:A5', 'C3:C5', 'E3:E5', 'G3:G5', 'A7:A8', 'G7:G8'] as $range) {
            $this->assertContains($range, array_values($sheet->getMergeCells()));
        }
        $this->assertSame(3, DB::table(self::RESPONSES)->where('school_code', self::NAROWAL)->count());

        // The department's next upload can start from this file.
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->latest('id')->firstOrFail();
        $this->uploadResponses(Storage::disk('local')->get($file->stored_path));
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 3], $this->counts());
    }

    public function test_the_response_types_follow_the_design(): void
    {
        $this->assertSame('act', NsseClassifier::type('Biometric attendance system not available.', 'The school has been directed to install it.'));
        $this->assertSame('disp', NsseClassifier::type('Total classrooms decreased.', 'The SMU team counted wrong; there are 12 classrooms.'));
        $this->assertSame('none', NsseClassifier::type('Washrooms dirty.', 'Washrooms dirty.'));
        $this->assertSame('pos', NsseClassifier::type('Functional classrooms increased from 8 to 10.', 'No action required.'));
        $this->assertSame('expl', NsseClassifier::type('Enrolment decreased from 300 to 120.', 'The first figure was students registered for the admission test.'));
        $this->assertSame('enrol', NsseClassifier::topic('Enrolment decreased from 300 to 120.', 'expl'));
        $this->assertNull(NsseClassifier::topic('Functional classrooms increased.', 'pos'));
    }

    private const VISIT_HEADINGS = ['school_id', 'sr_no', 'round', 'district', 'division', 'tehsil', 'site', 'school_type', 'school_building_status',
        'total_enrolled_students', 'school_fully_functional', 'students_present_on_visit_day', 'total_teachers', 'teachers_present_during_visit',
        'teachers_receiving_salaries_on_time', 'all_teachers_16_year_educated', 'total_non_teaching_staff', 'non_teaching_staff_present_during_visit',
        'biometric_system_available', 'ai_based_attendance_system_available', 'lms_digital_system_functional', 'student_performance_tracked',
        'total_classrooms', 'functional_classrooms', 'classroom_condition', 'air_conditioned_classrooms_available', 'smart_classrooms_available',
        'internet_connectivity_available', 'student_furniture_adequate', 'first_aid_kit_available', 'cctv_cameras_installed', 'boundary_wall_complete',
        'total_washrooms', 'functional_washrooms', 'washroom_condition', 'clean_drinking_water_available', 'science_lab_available',
        'science_lab_fully_functional', 'total_science_labs', 'science_lab_condition', 'it_lab_available', 'it_lab_fully_functional', 'total_it_labs',
        'it_lab_condition', 'steam_lab_available', 'steam_lab_fully_functional', 'total_steam_labs', 'steam_lab_condition', 'digital_library_available',
        'digital_library_condition', 'electricity_available', 'alternative_power_source_available', 'playground_available', 'sports_equipment_available',
        'ptm_meetings_conducted_regularly', 'parent_participation_level', 'latitude', 'longitude', 'image_links', 'visit_date'];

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

    // The department's list, as it keeps it (the focal person's name and number are made up here).
    private function uploadList(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([
            ['Sr. #', 'School Code', 'School Name/Applicant Name', 'Allocated Campus', 'Division', 'District', 'Tehsil', 'Category',
                'Applicant Name / Name of Focal Person', 'School Focal  Person Contac No.', 'Campus Address', 'GIS Coordinates', 'Pin Location '],
            [1, self::ATTOCK, 'Nawaz Sharif School of Eminence', 'Girls', 'Rawalpindi', 'Attock', 'Attock', '04 Ed-Tech Firm', 'Focal One', '0300-0000000',
                'Near Roots Millenium School, Main Rawalpindi Road, Attock', '33.8202082, 72.3777243', 'https://maps.app.goo.gl/example1'],
            [2, self::NAROWAL, 'Nawaz Sharif School of Eminence', 'Boys', 'Gujranwala', 'NAROWAL', 'Narowal', '01 Individual', 'Focal Two', '0300-0000001',
                'Manak Bypass, Main Narowal Road, Narowal', '32.1012345, 74.8712345', "https://maps.app.goo.gl/example2\u{00A0}"],
            [3, self::LODHRAN, 'Nawaz Sharif School of Eminence', 'Boys', 'Multan', 'Lodhran', 'Lodhran', '02 School Chain', 'Focal Three', '0300-0000002',
                'Kehror Pakka Road, Lodhran', '-', null],
        ]);

        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_LIST,
            'file' => UploadedFile::fake()->createWithContent('Nawaz Sharif School of Eminence - Department.xlsx', $this->xlsx($book)),
        ])->assertSessionHasNoErrors();
    }

    // The visit file's own headings and blanks ("Null"). With $grown, the Narowal visit is corrected and Attock's
    // Round 2 visit is added.
    private function visits(bool $grown = false): array
    {
        $row = function (array $values): array {
            $defaults = [
                'school_type' => 'For Girls', 'school_building_status' => 'Rented Building', 'total_enrolled_students' => 100, 'school_fully_functional' => 'Yes',
                'students_present_on_visit_day' => 80, 'total_teachers' => 10, 'teachers_present_during_visit' => 9, 'total_non_teaching_staff' => 4,
                'non_teaching_staff_present_during_visit' => 4, 'total_classrooms' => 10, 'functional_classrooms' => 10, 'classroom_condition' => 'Clean',
                'air_conditioned_classrooms_available' => 'No', 'total_washrooms' => 4, 'functional_washrooms' => 4, 'washroom_condition' => 'Clean',
                'total_science_labs' => 1, 'science_lab_condition' => 'Clean', 'total_it_labs' => 1, 'it_lab_condition' => 'Clean', 'total_steam_labs' => 1,
                'steam_lab_condition' => 'Clean', 'digital_library_condition' => 'Clean', 'parent_participation_level' => 'High', 'latitude' => 33.8202082,
                'longitude' => 72.3777243, 'image_links' => 'https://drive.google.com/open?id=abc123, https://drive.google.com/open?id=def456',
            ];

            return array_map(fn ($heading) => $values[$heading] ?? $defaults[$heading] ?? 'Yes', self::VISIT_HEADINGS);
        };

        $attock = ['district' => 'Attock', 'division' => 'Rawalpindi', 'tehsil' => 'Attock', 'site' => 'Near Roots Millenium School, Main Rawalpindi Road, Attock'];
        $rows = [
            $row(['school_id' => 'NSSE-001', 'sr_no' => 1, 'round' => 1, ...$attock, 'school_fully_functional' => 'Partially', 'biometric_system_available' => 'No',
                'students_present_on_visit_day' => 0, 'visit_date' => '2026-05-02']),
            $row(['school_id' => 'NSSE-002', 'sr_no' => 2, 'round' => 1, 'district' => 'Narowal', 'division' => 'Gujranwala', 'tehsil' => 'Narowal',
                'site' => 'Manak Bypass, Main Narowal Road, Narowal', 'school_type' => 'For Boys', 'biometric_system_available' => 'No', 'visit_date' => '2026-06-10']),
            // A campus that is not on the department's list, with more students present than enrolled, no GPS and no photos.
            $row(['school_id' => 'NSSE-051', 'sr_no' => 3, 'round' => 1, 'district' => 'Layyah', 'division' => 'D.G. Khan', 'tehsil' => 'Layyah',
                'site' => 'Chowk Azam Road, Layyah', 'students_present_on_visit_day' => 120, 'latitude' => 'Null', 'longitude' => 'Null', 'image_links' => '',
                'visit_date' => '2026-07-20']),
        ];

        if ($grown) {
            $rows[1][array_search('total_teachers', self::VISIT_HEADINGS, true)] = 12;
            $rows[] = $row(['school_id' => 'NSSE-001', 'sr_no' => 4, 'round' => 2, ...$attock, 'visit_date' => '2026-09-20']);
        }

        return $rows;
    }

    private function uploadVisits(array $rows): array
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('nsse_visits')->fromArray([self::VISIT_HEADINGS, ...$rows]);

        $this->actingAs($this->admin)->post(route('initiatives.nsse.import', $this->initiative), [
            'file' => UploadedFile::fake()->createWithContent('Nawaz Sharif School of Eminence - Visit.xlsx', $this->xlsx($book)),
        ]);

        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));

        return $this->counts();
    }

    // As the department keeps it: a title row, then one block per report with Sr, district, site name and both
    // dates merged down the block.
    private function responseFile(array $replace = []): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('NSSE');
        $sheet->setCellValue('A1', 'NAWAZ SHARIF SCHOOL OF EMINENCE-NSSE (RESPONSE SHEET)');
        $sheet->mergeCells('A1:G1');
        $sheet->fromArray(['Sr.No. ', 'District', 'Site Name ', 'SMU Analysis ', 'SMU Report Date', 'Department Response', 'Department Response Date'], null, 'A2');
        $date = fn (string $iso) => ExcelDate::PHPToExcel(new \DateTime($iso));
        $rows = [
            [1, 'Narowal', 'Manak Bypass, Main Narowal Road, Narowal', 'Biometric attendance system not available.', $date('2026-10-21'), 'The school has been directed to install the biometric system.', $date('2026-10-26')],
            [null, null, null, 'Total classrooms decreased from 12 to 10.', null, 'The school has a total of 12 classrooms; the SMU team counted wrong.', null],
            [2, 'Kasur', 'Unknown Road, Kasur', 'Washrooms dirty.', $date('2026-11-11'), 'Washrooms have been cleaned.', $date('2026-11-20')],
        ];

        foreach ($rows as $index => $row) {
            $row[5] = $replace[$row[5]] ?? $row[5];
            $sheet->fromArray($row, null, 'A'.($index + 3));
        }

        foreach (['A3:A4', 'B3:B4', 'C3:C4', 'E3:E4', 'G3:G4'] as $range) {
            $sheet->mergeCells($range);
        }
        $sheet->getStyle('E3:E5')->getNumberFormat()->setFormatCode('dd-mm-yyyy');
        $sheet->getStyle('G3:G5')->getNumberFormat()->setFormatCode('dd-mm-yyyy');

        return $this->xlsx($book);
    }

    private function uploadResponses(string $content): void
    {
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->createWithContent('Nawaz Sharif School of Eminence- Response .xlsx', $content),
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
