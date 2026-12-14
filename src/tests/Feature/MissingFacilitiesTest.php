<?php

namespace Tests\Feature;

use App\Models\Department;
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
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

// Provision of Missing Facilities to Government Schools: the department's sheet and our visits, the page's figures
// as the design counts them, the records' data checks, the department's card, and only two upload buttons until
// the department's responses come.
class MissingFacilitiesTest extends TestCase
{
    use RefreshDatabase;

    private const VISIT_HEADINGS = ['sr_no', 'district', 'emis_code', 'school_name', 'latitude', 'longitude', 'total_enrolled_students', 'total_present_students',
        'total_teachers', 'total_present_teachers', 'total_nonteaching_staff', 'total_present_nonteaching_staff', 'total_classrooms', 'classroom_condition',
        'total_washrooms', 'required_facility', 'total_approved_washrooms', 'total_constructed_washrooms', 'total_under_construction_washrooms',
        'additional_washrooms_construction_started', 'washrooms_not_started_issue', 'new_washrooms_construction_date', 'washrooms_construction_stage',
        'new_washrooms_facilities_available', 'washrooms_cleanliness', 'approved_boundary_wall_length', 'boundary_wall_construction_started',
        'boundary_wall_not_started_issue', 'boundary_wall_construction_date', 'boundary_wall_construction_stage', 'boundary_wall_condition', 'work_in_progress',
        'official_visit_frequency', 'work_as_per_timeline', 'school_cleanliness', 'clean_drinking_water_available', 'construction_standard_satisfactory',
        'image_links', 'visit_date'];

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
            'table_name' => 'missing_facilities',
            'name' => 'Provision of Missing Facilities to Government Schools',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'sed']);
        $this->department->givePermissionTo('sed.missing_facilities');
    }

    public function test_the_uploads_and_the_page_count_as_the_design_does(): void
    {
        $this->uploadList();
        $number = fn ($value) => $value === null ? null : (float) $value;
        $this->assertSame(
            [['32430140', 'Rajanpur', 'School boundary wall, Additional washrooms', 0.0, 1.0], ['33160317', 'Faisalabad', 'Additional washrooms', null, 2.0],
                ['35210001', 'Lahore', 'School boundary wall', 100.5, null], ['37110077', 'Attock', 'Additional washrooms', null, 2.0],
                ['37110129', 'Attock', 'School boundary wall', 280.0, null]],
            DB::table('missing_facilities_schools')->orderBy('emis_code')->get()
                ->map(fn ($row) => [$row->emis_code, $row->district, $row->required_facility, $number($row->boundary_wall_measurement_work_started), $number($row->total_approved_toilets)])->all()
        );
        $this->assertNull(DB::table('missing_facilities_schools')->where('emis_code', '33160317')->value('latitude'));

        // A file uploaded again with more rows adds only what is new, and changes only what changed.
        $this->assertSame(['added' => 5, 'updated' => 0, 'unchanged' => 0], $this->uploadVisits($this->visits()));
        $this->assertSame(['added' => 1, 'updated' => 1, 'unchanged' => 4], $this->uploadVisits($this->visits(true)));
        $this->assertSame(6, DB::table('missing_facilities')->count());
        // Dates stay as typed, the one after the visit too; the approved length keeps its decimals.
        $this->assertSame(['2026-05-10', 280.25], [
            DB::table('missing_facilities')->where('emis_code', '37110129')->value('boundary_wall_construction_date'),
            (float) DB::table('missing_facilities')->where('emis_code', '37110129')->value('approved_boundary_wall_length'),
        ]);

        $this->actingAs($this->admin)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertSee('Provision of Missing Facilities to Government Schools')
            ->assertSee('In the department&#039;s sheet, in 4 districts: 3 need a boundary wall, 3 need washrooms', false)
            ->assertSee('80% of total schools, in 3 districts, visited 27 Apr 2026 to 10 Jun 2026')
            ->assertSee('Taken at 3 of 4 schools visited. Open them from the map')
            ->assertSee('No department response yet to the issues SMU sent')
            ->assertSee('Explore the records')
            ->assertSee('Export this section, with every district in the table, to PDF')
            ->assertDontSee('About the data');

        $data = $this->actingAs($this->admin)->getJson(route('initiatives.missing-facilities.data', $this->initiative))->assertOk()->json();
        $schools = collect($data['schools'])->keyBy('e');

        $this->assertSame(['Attock', 'Faisalabad', 'Lahore', 'Rajanpur'], array_column($data['districts'], 'n'));
        $this->assertSame([2, 1, 1], [$data['districts'][0]['tot'], $data['districts'][0]['b'], $data['districts'][0]['w']]);
        $this->assertSame(['2026-04-27', '2026-06-10'], [$data['meta']['vFirst'], $data['meta']['vLast']]);
        // The school not on the sheet is left out; the school not visited is listed in short form.
        $this->assertSame(['32430140', '33160317', '37110077', '37110129'], $schools->pluck('e')->sort()->values()->all());
        $this->assertSame([['35210001', 'GPS LAHORE ONE', 2, 'B', 100.5]], array_map(fn ($s) => [$s[0], $s[1], $s[2], $s[6], $s[9]], $data['unvisited']));

        // Washrooms not started where the department says work started; the reason as the design groups it.
        $a = $schools['37110077']['v'][0];
        $this->assertSame(['W', 'N', 1, 'Funds not released', 0, 'Never inspected', 2], [$a['f'], $a['st'], $a['claim'], $a['rs'], $a['wip'], $a['ins'], count($a['ph'])]);
        $this->assertSame('1wWQD89OTkFGeoVlElwejtHsnQOwxPiRt', $a['ph'][0]);
        $this->assertSame(1, $a['tl']); // corrected by the second upload
        // A wall completed, placed at the sheet's location for want of a GPS reading.
        $b = $schools['37110129']['v'][0];
        $this->assertSame(['B', 'C', 1, 'D', 33.702129, '2026-05-10'], [$b['f'], $b['st'], $b['claim'], $b['ls'], $b['la'], $b['cd']]);
        // No facility marked, the sheet lists both: the one the form has answers for.
        $c = $schools['32430140']['v'][0];
        $this->assertSame(['W', 1, 'P', 'Roof construction is underway', 1], [$c['f'], $c['ff'], $c['st'], $c['sg'], $c['claim']]);
        $this->assertArrayNotHasKey('ph', $c);
        // Visited twice: both visits, oldest first.
        $this->assertSame([['2026-04-30', 'P'], ['2026-06-10', 'C']], array_map(fn ($v) => [$v['vd'], $v['st']], $schools['33160317']['v']));
        $this->assertArrayNotHasKey('claim', $schools['33160317']['v'][0]);

        // The records' data checks.
        $this->actingAs($this->admin)->get(route('initiatives.show', $this->initiative))->assertViewHas('dataChecks', fn ($checks) => array_map(fn ($check) => $check['count'], $checks) === [
            'not_in_list' => 1, 'district_differs' => 1, 'no_facility' => 1, 'started_not_started_stage' => 0, 'not_started_later_stage' => 1,
            'no_stage' => 1, 'both_listed' => 1, 'not_listed' => 0, 'washrooms_differ' => 1, 'no_gps' => 2, 'start_after_visit' => 1,
        ]);

        // The district is the sheet's, whatever the visit says.
        $this->actingAs($this->admin)->get(route('initiatives.show', [$this->initiative, 'district' => 'Faisalabad']))
            ->assertViewHas('records', fn ($records) => $records->total() === 2 && $records->pluck('emis_code')->unique()->values()->all() === ['33160317']);

        // The department's card: total, visited, photos and responses.
        $cards = app(InitiativeCardFigures::class)->forInitiatives(collect([$this->initiative]))[$this->initiative->id];
        $this->assertSame([['Total schools', '5'], ['Visited by SMU', '4'], ['Photos from the visits', '6'], ['Department response', '0']],
            array_map(fn ($card) => [$card['label'], $card['value']], $cards));
        $this->assertSame(['school', 'camera'], [$cards[0]['icon'], $cards[2]['icon']]);
    }

    public function test_only_the_visit_and_department_sheet_uploads_show(): void
    {
        $page = $this->actingAs($this->admin)->get(route('initiatives.show', $this->initiative))->assertOk();

        $this->assertSame([InitiativeFile::TYPE_DEPARTMENT_LIST, InitiativeFile::TYPE_OUR_VISITS], $this->uploadTypes($page->getContent()));
        $this->assertStringContainsString(route('initiatives.missing-facilities.import', $this->initiative), $page->getContent());
        $page->assertDontSee('Submit response');

        // A department user sees the page, with no upload buttons.
        $page = $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))->assertOk();
        $this->assertSame([], $this->uploadTypes($page->getContent()));
    }

    public function test_an_empty_page_and_a_bad_visit_file(): void
    {
        $this->actingAs($this->admin)->get(route('initiatives.show', $this->initiative))
            ->assertOk()->assertSee('No department sheet yet')->assertSee('No visit in this selection');
        $this->assertSame(['districts' => [], 'schools' => [], 'unvisited' => []],
            array_intersect_key($this->actingAs($this->admin)->getJson(route('initiatives.missing-facilities.data', $this->initiative))->json(), array_flip(['districts', 'schools', 'unvisited'])));

        // One bad row saves no rows.
        $rows = $this->visits();
        $rows[1][25] = '12.345';
        $this->postVisits($rows);
        $this->assertArrayHasKey('failure', session('psrpImport'));
        $this->assertSame(0, DB::table('missing_facilities')->count());
    }

    // The upload buttons on the page, by file type.
    private function uploadTypes(string $html): array
    {
        preg_match_all('/data-file-dialog="initiativeFileDialog-([a-z_]+)"/', $html, $types);
        $found = array_values(array_unique($types[1]));
        sort($found);

        return $found;
    }

    private function counts(): array
    {
        return array_intersect_key(session('psrpImport'), array_flip(['added', 'updated', 'unchanged']));
    }

    private function uploadList(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('schools')->fromArray(strictNullComparison: true, source: [
            ['sr_no', 'emis_code', 'school_name', 'school_level', 'gender', 'district', 'tehsil', 'latitude', 'longitude', 'required_facility',
                'boundary_wall_measurement_work_started', 'total_approved_toilets', 'toilet_work_started', 'number_of_toilets_where_work_started'],
            [1, 37110077, 'GGHS BOOTA', 'High', 'Female', 'Attock', 'Attock', 33.698957, 72.413608, 'Additional washrooms', 'Null', 2, 'Yes', 2],
            [2, 37110129, 'GPS DHOK JAWANDA', 'Primary', 'Male', 'Attock', 'Attock', 33.702129, 72.379149, 'School boundary wall', 280, 'Null', 'Null', 'Null'],
            [3, 32430140, 'GPS KOT ALLAH BUX', 'Primary', 'Male', 'Rajanpur', 'Rajanpur', 28.743482, 69.99924, 'School boundary wall, Additional washrooms', 0, 1, 'Yes', 1],
            [4, 33160317, 'GGPS 547/GB', 'Primary', 'Female', 'Faisalabad', 'Faisalabad', 'Null', 'Null', 'Additional washrooms', 'Null', 2, 'Null', 'Null'],
            [5, 35210001, 'GPS LAHORE ONE', 'Middle', 'Male', 'Lahore', 'Lahore City', 31.5204, 74.3587, 'School boundary wall', 100.5, 'Null', 'Null', 'Null'],
        ]);

        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_LIST,
            'file' => UploadedFile::fake()->createWithContent('Missing Facilities - Department File.xlsx', $this->xlsx($book)),
        ])->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey('failure', session('psrpImport') ?? [], json_encode(session('psrpImport')));
    }

    // The visit file's own headings and blanks ("Null"). With $grown, the first visit is corrected and the
    // school visited earlier is visited again. Coordinates have all seven decimals and lengths two, as the
    // table keeps them: the test database (SQLite) drops trailing zeros, which MySQL keeps.
    private function visits(bool $grown = false): array
    {
        $photos = 'https://drive.google.com/open?id=1wWQD89OTkFGeoVlElwejtHsnQOwxPiRt, https://drive.google.com/open?id=1JCWkcL2YxhmfS6botKvzyzxqexY-lnwA';
        $rows = [
            $this->visitRow(['sr_no' => 1, 'district' => 'Attock', 'emis_code' => 37110077, 'school_name' => 'GGHS BOOTA', 'latitude' => 33.6989571, 'longitude' => 72.4136081,
                'required_facility' => 'Additional washrooms', 'total_approved_washrooms' => 2, 'additional_washrooms_construction_started' => 'No',
                'washrooms_not_started_issue' => 'Funds not issued yet', 'washrooms_construction_stage' => 'Work not started yet', 'washrooms_cleanliness' => 'Dirty',
                'work_in_progress' => 'No, work stopped', 'official_visit_frequency' => 'Never inspected', 'work_as_per_timeline' => 'No',
                'image_links' => $photos, 'visit_date' => '2026-04-27']),
            $this->visitRow(['sr_no' => 2, 'district' => 'Attock', 'emis_code' => 37110129, 'school_name' => 'GPS DHOK JAWANDA', 'latitude' => 'Null', 'longitude' => 'Null',
                'required_facility' => 'School boundary wall', 'approved_boundary_wall_length' => 280.25, 'boundary_wall_construction_started' => 'Yes',
                'boundary_wall_construction_date' => '2026-05-10', 'boundary_wall_construction_stage' => 'Work Completed', 'boundary_wall_condition' => 'Good',
                'work_in_progress' => 'Yes, work in progress', 'official_visit_frequency' => 'Monthly', 'image_links' => 'https://drive.google.com/open?id=1ZOPPsi5ZG7TlLRjazc_Z9a8IyGtrQnY9',
                'visit_date' => '2026-04-28']),
            // No facility marked; the form has the washroom answers.
            $this->visitRow(['sr_no' => 3, 'district' => 'Rajanpur', 'emis_code' => 32430140, 'school_name' => 'GPS KOT ALLAH BUX', 'latitude' => 28.7434821, 'longitude' => 69.9992401,
                'required_facility' => 'Null', 'total_approved_washrooms' => 2, 'additional_washrooms_construction_started' => 'Yes',
                'washrooms_construction_stage' => 'Roof construction is underway', 'image_links' => 'Null', 'visit_date' => '2026-04-29']),
            // Marked not started, with a later stage; the district differs from the sheet's.
            $this->visitRow(['sr_no' => 4, 'district' => 'Jhang', 'emis_code' => 33160317, 'school_name' => 'GGPS 547/GB', 'latitude' => 30.8387301, 'longitude' => 72.9097381,
                'required_facility' => 'Additional washrooms', 'additional_washrooms_construction_started' => 'No',
                'washrooms_construction_stage' => 'Walls/Structure construction is in progress', 'image_links' => 'https://drive.google.com/open?id=1G3PolciY0QcLZ4xpdu5vvSHMO0riwrFz',
                'visit_date' => '2026-04-30']),
            $this->visitRow(['sr_no' => 5, 'district' => 'Lahore', 'emis_code' => 99999999, 'school_name' => 'Not on the sheet', 'latitude' => 31.5204001, 'longitude' => 74.3587001,
                'required_facility' => 'School boundary wall', 'boundary_wall_construction_started' => 'Yes', 'visit_date' => '2026-05-02']),
        ];

        if ($grown) {
            $rows[0][array_search('work_as_per_timeline', self::VISIT_HEADINGS, true)] = 'Yes';
            $rows[] = $this->visitRow(['sr_no' => 6, 'district' => 'Faisalabad', 'emis_code' => 33160317, 'school_name' => 'GGPS 547/GB', 'latitude' => 'Null', 'longitude' => 'Null',
                'required_facility' => 'Additional washrooms', 'additional_washrooms_construction_started' => 'Yes', 'washrooms_construction_stage' => 'Work Completed',
                'image_links' => 'https://drive.google.com/open?id=1kI3GrVA_gE8GomEdUOcHZewPSdt_8hYk, https://drive.google.com/open?id=1Vg4RH4fjlY0cBel5Tt8MAHKMoM02aTUt',
                'visit_date' => '2026-06-10']);
        }

        return $rows;
    }

    // A visit row in the file's column order, "Null" where the field team left a field blank.
    private function visitRow(array $values): array
    {
        $defaults = ['total_enrolled_students' => 150, 'total_present_students' => 100, 'total_teachers' => 4, 'total_present_teachers' => 3,
            'total_nonteaching_staff' => 0, 'total_present_nonteaching_staff' => 0, 'total_classrooms' => 4, 'classroom_condition' => 'Clean', 'total_washrooms' => 2,
            'work_in_progress' => 'No, work stopped', 'official_visit_frequency' => 'Sometimes', 'work_as_per_timeline' => 'Yes', 'school_cleanliness' => 'Clean',
            'clean_drinking_water_available' => 'Yes', 'construction_standard_satisfactory' => 'Yes'];

        return array_map(fn ($heading) => $values[$heading] ?? $defaults[$heading] ?? 'Null', self::VISIT_HEADINGS);
    }

    private function postVisits(array $rows): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Sheet1')->fromArray([self::VISIT_HEADINGS, ...$rows], strictNullComparison: true);

        $this->actingAs($this->admin)->post(route('initiatives.missing-facilities.import', $this->initiative), [
            'file' => UploadedFile::fake()->createWithContent('Missing Facilities - Visit File.xlsx', $this->xlsx($book)),
        ]);
    }

    private function uploadVisits(array $rows): array
    {
        $this->postVisits($rows);
        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));

        return $this->counts();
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
