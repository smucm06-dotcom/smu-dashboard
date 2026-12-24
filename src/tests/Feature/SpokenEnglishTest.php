<?php

namespace Tests\Feature;

use App\Dashboards\Initiatives\SchoolEducation\SpokenEnglishClassifier;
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

// Spoken English Programme (PEF schools): the three uploads (the department's list of schools, our visit file with a
// Visit Date column, blank for some, and a school listed twice, the department's response sheet with one finding per
// row), the page's figures as the design counts them, the visit dates and the date filter, the records' data checks,
// the department's card, the kinds of response, and Submit response, which writes each finding into its own row of
// the response sheet.
class SpokenEnglishTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const VISITS = 'spoken_english_initiative_pef';

    private const RESPONSES = 'spoken_english_initiative_pef_responses';

    private const BERLITZ = 'M/s. International Learning Centers (Berlitz International Pakistan) & M/s. Whinstone (Pvt) Ltd (Joint Venture)';

    private const PREMIER = 'M/s. Premier DLC (Pvt.) Ltd. & Beacon House National University (Joint Venture)';

    // The visit file's own headings (its spelling of "Registerd" included).
    private const VISIT_HEADINGS = ['Sr.', 'District', 'Tehsil', 'School Name', 'Training Organization', 'Code', 'Total Training Sessions Completed',
        'Registerd Students', 'Present Students', '% Present Students', 'Average Score obtained', 'Lat', 'Long', 'Visit Date'];

    private const RESPONSE_HEADINGS = ['record_id', 'sr_no', 'school_name', 'school_code', 'pef_school_code', 'district', 'tehsil', 'finding_category',
        'smu_finding', 'smu_visit_date', 'department_response', 'department_response_date', 'data_note'];

    private Initiative $initiative;

    private User $admin;

    private User $department;

    private User $smu;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $department = Department::create(['code' => 'SED', 'name' => 'School Education']);
        $this->initiative = Initiative::create([
            'department_id' => $department->id,
            'table_name' => 'spoken_english_initiative_pef',
            'name' => 'Spoken English Initiative – PEF Schools',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'sed']);
        $this->department->givePermissionTo('sed.spoken_english_pef');
        $this->smu = User::factory()->create()->assignRole(['smu-user', 'sed']);
        $this->smu->givePermissionTo('sed.spoken_english_pef');
    }

    public function test_the_page_loads_before_any_file_is_uploaded(): void
    {
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertSee('Spoken English Initiative – PEF Schools')
            ->assertSee('No department sheet yet')
            ->assertSee('What the department says')
            ->assertSee('How districts compare')
            ->assertSee('Explore the records')
            ->assertSee('id="f-from"', false)
            ->assertSee('id="f-to"', false)
            ->assertDontSee('About the data');

        $data = $this->actingAs($this->department)->getJson(route('initiatives.spoken-english.data', $this->initiative))->assertOk()->json();
        $this->assertSame([[], [], false], [$data['schools'], $data['nomatch'], $data['meta']['hasList']]);
    }

    public function test_the_uploads_and_the_page_count_as_the_design_does(): void
    {
        $this->uploadList();
        // The district in one spelling; a location outside Punjab is not kept.
        $this->assertSame(
            [['1', 'Multan'], ['2', 'Lahore'], ['3', 'Chakwal'], ['4', 'Dera Ghazi Khan']],
            DB::table('spoken_english_initiative_pef_schools')->orderBy('source_sr')->get()->map(fn ($row) => [$row->school_code, $row->district])->all()
        );
        $this->assertNull(DB::table('spoken_english_initiative_pef_schools')->where('school_code', '3')->value('latitude'));

        // Every row is kept, a school's repeated rows numbered 1, 2, … in the file's order; a file uploaded again adds
        // what is new and updates what changed. (Only "added" is counted here: the test database gives back 0.6 where
        // MySQL gives back 0.60000000, so its "updated" and "unchanged" counts differ from the real ones.)
        $this->assertSame(2, $this->uploadVisits(array_slice($this->visits(), 0, 2))['added']);
        $this->assertSame(2, $this->uploadVisits($this->visits(true))['added']);
        $this->assertSame(0, $this->uploadVisits($this->visits(true))['added']);
        $this->assertSame(4, DB::table(self::VISITS)->count());
        // A school's rows are numbered by visit date; a visit with no date is kept blank.
        $this->assertSame([[1, 1, '2025-12-15'], [2, 4, '2026-01-20']], DB::table(self::VISITS)->where('school_code', '1')->orderBy('entry')->get()
            ->map(fn ($row) => [(int) $row->entry, (int) $row->source_sr, substr((string) $row->visited_at, 0, 10)])->all());
        $this->assertNull(DB::table(self::VISITS)->where('school_code', '99')->value('visited_at'));
        $this->assertEquals(6.6, DB::table(self::VISITS)->where('school_code', '2')->value('average_score'));

        $this->uploadResponses($this->responseFile());
        $this->assertSame(['1', '2', null], DB::table(self::RESPONSES)->orderBy('id')->pluck('school_code')->all());

        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()
            ->assertSee('Schools in the department sheet, in 4 districts')
            ->assertSee('75% of total schools')
            ->assertSee('125 of 170 registered students were present on the visit day')
            ->assertSee('67% of visited schools had low attendance or a low English score')
            ->assertSee('Schools SMU reported to the department; it usually responded within 9 days');

        $data = $this->actingAs($this->department)->getJson(route('initiatives.spoken-english.data', $this->initiative))->assertOk()->json();
        $schools = collect($data['schools'])->keyBy('k');

        // The listed schools in the sheet's order, then the school SMU visited that is not on the list.
        $this->assertSame(['1', '2', '3', '4', '99'], array_column($data['schools'], 'k'));
        $this->assertSame([0, 0, 0, 0, 1], $schools->map(fn ($s) => $s['x'] ?? 0)->values()->all());
        $this->assertSame(['B', 'P', 'P', 'B'], [$schools['1']['fm'], $schools['2']['fm'], $schools['3']['fm'], $schools['4']['fm']]);
        $this->assertSame('Brook Field Public High School', $schools['1']['n']);
        $this->assertNull($schools['3']['la']);
        $this->assertNull($schools['3']['v']);
        $this->assertSame([43, 100, 60], [$schools['1']['v']['ss'], $schools['1']['v']['rg'], $schools['1']['v']['pr']]);
        $this->assertEquals(8, $schools['1']['v']['sc']);
        $this->assertSame(['Layyah', null], [$schools['99']['d'], $schools['99']['la']]);
        // Every visit of a school with its date, the row lowest in the file first; that one is its visit until
        // dates are chosen.
        $this->assertSame(['2026-01-20', '2025-12-15'], array_column($schools['1']['av'], 'dt'));
        $this->assertSame([$schools['1']['av'][0], '2025-12-20', null, []],
            [$schools['1']['v'], $schools['2']['v']['dt'], $schools['99']['v']['dt'], $schools['3']['av']]);

        // Each finding: its topic, the kind of response, and both dates.
        $this->assertSame([['att', 'act', '2025-12-17', '2025-12-26']], array_map(fn ($r) => [$r['c'], $r['t'], $r['rd'], $r['dd']], $schools['1']['r']));
        $this->assertSame([['score', 'fig']], array_map(fn ($r) => [$r['c'], $r['t']], $schools['2']['r']));
        // A finding with no school code is listed by name, with no pin.
        $this->assertSame([['Rana Science High School', null, [['sess', 'disp']]]],
            array_map(fn ($s) => [$s['n'], $s['d'], array_map(fn ($r) => [$r['c'], $r['t']], $s['r'])], $data['nomatch']));
        $this->assertSame(['2025-12-17', '2026-04-29'], $data['meta']['reports']);
        $this->assertSame(['att', 'score', 'sess', 'rep', 'susp'], array_keys($data['meta']['topics']));

        // The records' data checks.
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))->assertViewHas('dataChecks', fn ($checks) => array_map(fn ($check) => $check['count'], $checks) === [
            'not_in_list' => 1, 'repeated' => 2, 'repeated_differs' => 0, 'present_above' => 0, 'share_differs' => 1, 'score_above' => 0, 'no_gps' => 1,
        ]);

        // A district chosen filters the records as the findings show it: the sheet's district, or the visit's own.
        $this->actingAs($this->department)->get(route('initiatives.show', [$this->initiative, 'district' => 'Multan']))
            ->assertViewHas('records', fn ($records) => $records->total() === 2);
        $this->actingAs($this->department)->get(route('initiatives.show', [$this->initiative, 'district' => 'Layyah']))
            ->assertViewHas('records', fn ($records) => $records->total() === 1);

        // Dates chosen keep the visits made between them; a visit with no date is left out once dates are chosen.
        $this->actingAs($this->department)->get(route('initiatives.show', [$this->initiative, 'from' => '2025-12-16', 'to' => '2025-12-31']))
            ->assertViewHas('records', fn ($records) => $records->pluck('school_code')->all() === ['2']);
        $this->actingAs($this->department)->get(route('initiatives.show', [$this->initiative, 'from' => '2025-12-01']))
            ->assertViewHas('records', fn ($records) => $records->total() === 3);
        // Dates entered the wrong way round mean the same range; with the district too.
        $this->actingAs($this->department)->get(route('initiatives.show', [$this->initiative, 'district' => 'Multan', 'from' => '2026-01-31', 'to' => '2026-01-01']))
            ->assertViewHas('records', fn ($records) => $records->pluck('source_sr')->all() === [4])
            ->assertViewHas('dataChecks', fn ($checks) => $checks['repeated']['count'] === 1);

        // The department's card shows the page's total, visited, issues and responses figures.
        $cards = app(InitiativeCardFigures::class)->forInitiatives(collect([$this->initiative]))[$this->initiative->id];
        $this->assertSame([['Total schools', '4'], ['Visited by SMU', '3'], ['Schools with an issue', '2'], ['Department responses', '3']],
            array_map(fn ($card) => [$card['label'], $card['value']], $cards));
        $this->assertSame('school', $cards[0]['icon']);

        // The map's download: the visits asked for, under the visit file's own headings.
        $ids = DB::table(self::VISITS)->where('school_code', '1')->pluck('id')->implode(',');
        $download = $this->actingAs($this->department)->post(route('initiatives.spoken-english.map-download', $this->initiative), ['ids' => $ids, 'file_name' => 'Low attendance'])->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $download->streamedContent());
        $rows = IOFactory::load($path)->getActiveSheet()->toArray();
        unlink($path);
        $this->assertSame([self::VISIT_HEADINGS, 1], [$rows[0], (int) $rows[1][5]]);
        $this->assertSame(['2025-12-15', '2026-01-20'], [$rows[1][13], $rows[2][13]]);
        $this->assertCount(3, $rows);

        // The records' CSV can be uploaded again as it is.
        $csv = $this->actingAs($this->admin)->get(route('initiatives.spoken-english.export', $this->initiative))->assertOk()->streamedContent();
        $this->actingAs($this->admin)->post(route('initiatives.spoken-english.import', $this->initiative), [
            'file' => UploadedFile::fake()->createWithContent('Spoken English - records.csv', $csv),
        ]);
        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));
        $this->assertSame(0, $this->counts()['added']);
        $this->assertSame(4, DB::table(self::VISITS)->count());
        $this->assertSame(['2025-12-15', '2026-01-20'], DB::table(self::VISITS)->where('school_code', '1')->orderBy('entry')->pluck('visited_at')
            ->map(fn ($date) => substr((string) $date, 0, 10))->all());

        // A later visit of a school, even one with other figures and placed higher in the file, becomes its next row:
        // the earlier rows stay as they were.
        $rows = $this->visits(true);
        array_unshift($rows, [5, 'Multan', 'Multan', 'Brook Field Public High School', self::BERLITZ, 1, 50, 100, 90, 0.9, 8.5, 30.1794, 71.5173, '2026-02-10']);
        $this->assertSame(1, $this->uploadVisits($rows)['added']);
        $this->assertSame([[1, '2025-12-15', 60], [2, '2026-01-20', 60], [3, '2026-02-10', 90]], DB::table(self::VISITS)->where('school_code', '1')->orderBy('entry')->get()
            ->map(fn ($row) => [(int) $row->entry, substr((string) $row->visited_at, 0, 10), (int) $row->present_students])->all());
    }

    public function test_a_visit_file_with_a_bad_row_saves_nothing(): void
    {
        $rows = $this->visits();
        $rows[1][7] = 'forty';

        $this->actingAs($this->admin)->post(route('initiatives.spoken-english.import', $this->initiative), [
            'file' => UploadedFile::fake()->createWithContent('Spoken English - Visit.xlsx', $this->visitFile($rows)),
        ]);

        $this->assertArrayHasKey('failure', session('psrpImport'));
        $this->assertSame(0, DB::table(self::VISITS)->count());
    }

    public function test_only_admins_upload_the_visits_and_list(): void
    {
        foreach ([$this->department, $this->smu] as $user) {
            $this->actingAs($user)->post(route('initiatives.spoken-english.import', $this->initiative), [
                'file' => UploadedFile::fake()->createWithContent('Spoken English - Visit.xlsx', $this->visitFile($this->visits())),
            ])->assertForbidden();
        }

        $this->assertSame(0, DB::table(self::VISITS)->count());
    }

    public function test_the_kinds_of_response_follow_the_design(): void
    {
        $this->assertSame('att', SpokenEnglishClassifier::topic('Low Attendance', 'Students present were few'));
        $this->assertSame('score', SpokenEnglishClassifier::topic('Lower Linguistic Performance', null));
        $this->assertSame('sess', SpokenEnglishClassifier::topic('Low Training Completion', null));
        $this->assertSame('rep', SpokenEnglishClassifier::topic('Reporting Failures', null));
        $this->assertSame('susp', SpokenEnglishClassifier::topic('Program Suspension for Assessment', null));
        // An issue the department added has no category: its own words are read.
        $this->assertSame('att', SpokenEnglishClassifier::topic(null, 'Attendance was low on the visit day'));
        $this->assertSame('x:Infrastructure', SpokenEnglishClassifier::topic('Infrastructure', 'Classrooms too small'));
        $this->assertSame('other', SpokenEnglishClassifier::topic(null, 'Certificates not given'));

        $this->assertSame('fig', SpokenEnglishClassifier::kind('As per the dashboard summary report, on average 32 sessions have been completed.'));
        $this->assertSame('disp', SpokenEnglishClassifier::kind('155 students out of 196 were present on that day.'));
        $this->assertSame('disp', SpokenEnglishClassifier::kind('The monitor counted only one group of students.'));
        $this->assertSame('expl', SpokenEnglishClassifier::kind('Sessions were paused due to winter vacation.'));
        $this->assertSame('act', SpokenEnglishClassifier::kind('The firm has been directed to improve the scores.'));
        // Wording that fits none of the four goes to "Other response".
        $this->assertSame('other', SpokenEnglishClassifier::kind('Noted.'));
        $this->assertSame('other', SpokenEnglishClassifier::kind(null));

        $this->assertSame(
            ['att' => 'Low attendance', 'score' => 'Low English score', 'sess' => 'Few training sessions held',
                'rep' => 'School could not report training figures', 'susp' => 'Training not running on the visit day',
                'x:Infrastructure' => 'Infrastructure', 'other' => 'Other issue'],
            SpokenEnglishClassifier::topicLabels(['att', 'x:Infrastructure', 'other'])
        );
    }

    public function test_submit_response_writes_each_finding_into_its_own_row(): void
    {
        $this->uploadList();
        $this->uploadResponses($this->responseFile());

        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()->assertSee('Submit response')->assertSee('School name or school code');
        $this->assertSame([['e' => '1', 'n' => 'Brook Field Public High School', 'd' => 'Multan']], $this->actingAs($this->department)
            ->getJson(route('initiatives.responses.schools', [$this->initiative, 'q' => 'Brook']))->json());

        // An SMU user reads the page but doesn't reply for the department.
        $this->actingAs($this->smu)->post(route('initiatives.responses.report.store', $this->initiative), [])->assertForbidden();

        // A report date can't be in the future.
        $this->submit(['emis_code' => '4', 'report' => 'new', 'smu_visit_date' => now()->addDays(3)->toDateString(), 'department_response_date' => now()->toDateString(),
            'items' => [['issue' => 'x', 'response' => 'y']]])->assertSessionHasErrorsIn('responseForm', ['smu_visit_date']);

        // A report in the sheet answered in place, with an issue the department adds: it gets the next record_id and
        // Sr, and the school as the sheet already writes it.
        $reports = $this->actingAs($this->department)->getJson(route('initiatives.responses.reports', [$this->initiative, 'e' => '1']))->json();
        $this->assertSame([['2025-12-17', 1, 1]], array_map(fn ($r) => [$r['date'], $r['sr'], count($r['items'])], $reports));
        $this->submit(['emis_code' => '1', 'report' => $reports[0]['key'], 'department_response_date' => '2025-12-27', 'items' => [
            ['response' => 'The school was directed to ensure full attendance.'],
            ['issue' => 'Certificates not given', 'response' => 'Certificates will be given after the final test.'],
        ]])->assertSessionHas('initiativeFileSaved');

        // A new report on a school with none in the sheet.
        $this->submit(['emis_code' => '4', 'report' => 'new', 'smu_visit_date' => '2026-12-01', 'department_response_date' => '2026-12-10', 'items' => [
            ['issue' => 'Low attendance on the visit day', 'response' => 'Sessions were paused due to winter vacation.'],
        ]])->assertSessionHas('initiativeFileSaved');

        $sheet = $this->sheet();
        $this->assertSame(['Evidence PDF 1', 'The school was directed to ensure full attendance.'], [$sheet->getCell('N1')->getValue(), $sheet->getCell('K2')->getValue()]);
        $this->assertSame('2025-12-27', ExcelDate::excelToDateTimeObject($sheet->getCell('L2')->getValue())->format('Y-m-d'));
        $this->assertSame(route('initiatives.responses.evidence', [$this->initiative, DepartmentResponseDocument::orderBy('id')->first()]), $sheet->getCell('N2')->getValue());
        $this->assertSame(
            [['SE-004', 4, 'Brook Field Public High School', '1', 'Multan', 'Certificates not given'], ['SE-005', 5, 'Ghazi Public School', '4', 'Dera Ghazi Khan', 'Low attendance on the visit day']],
            array_map(fn ($row) => [$sheet->getCell('A'.$row)->getValue(), (int) $sheet->getCell('B'.$row)->getValue(), $sheet->getCell('C'.$row)->getValue(),
                (string) $sheet->getCell('D'.$row)->getValue(), $sheet->getCell('F'.$row)->getValue(), $sheet->getCell('I'.$row)->getValue()], [5, 6])
        );
        $this->assertSame([$this->department->id], DB::table(self::RESPONSES)->whereIn('school_code', ['1', '4'])->pluck('submitted_by')->unique()->values()->all());

        // The page reads the replies straight away, with their PDFs.
        $data = $this->actingAs($this->department)->getJson(route('initiatives.spoken-english.data', $this->initiative))->json();
        $schools = collect($data['schools'])->keyBy('k');
        $this->assertSame([['att', 'act'], ['other', 'other']], array_map(fn ($r) => [$r['c'], $r['t']], $schools['1']['r']));
        $this->assertSame([['att', 'expl', '2026-12-01']], array_map(fn ($r) => [$r['c'], $r['t'], $r['rd']], $schools['4']['r']));
        $this->assertCount(1, $schools['1']['r'][0]['pd']);

        // The department's next upload can start from this file.
        $file = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->latest('id')->firstOrFail();
        $this->uploadResponses(Storage::disk('local')->get($file->stored_path));
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 5], $this->counts());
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

    // The department's list, as it keeps it: districts in capitals and in its own spellings.
    private function uploadList(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([
            ['Sr. No.', 'Division', 'District', 'Tehsil', 'Organization', 'School Code', 'School Name', 'Latitude', 'Longitude'],
            [1, 'Multan', 'MULTAN', 'MULTAN', self::BERLITZ, 1, 'Brook Field Public High School', 30.1794, 71.5173],
            [2, 'Lahore', 'Lahore', 'Model Town', self::PREMIER, 2, 'Iqra Model School', 31.4834, 74.3260],
            [3, 'Rawalpindi', 'Chakwal', 'Chakwal', self::PREMIER, 3, 'Al Noor Public School', 12.5, 72.8],
            [4, 'Dera Ghazi Khan', 'D.G. Khan', 'D.G. Khan', self::BERLITZ, 4, 'Ghazi Public School', 30.0459, 70.6403],
        ]);

        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_LIST,
            'file' => UploadedFile::fake()->createWithContent('Spoken English - Department.xlsx', $this->xlsx($book)),
        ])->assertSessionHasNoErrors();
    }

    // Our visit file: visit dates (one blank), a school listed twice with the same figures on two dates, and a school
    // not on the list with no location. With $grown, school 2's score is corrected and the rest of the file is there.
    private function visits(bool $grown = false): array
    {
        $rows = [
            [1, 'Multan', 'Multan', 'Brook Field Public High School', self::BERLITZ, 1, 43, 100, 60, 0.6, 8, 30.1794, 71.5173, '2025-12-15'],
            // % present as written in the file, not 45 ÷ 50.
            [2, 'Lahore', 'Model Town', 'Iqra Model School', self::PREMIER, 2, 30, 50, 45, 0.8, 6.5, 31.4834, 74.3260, '2025-12-20'],
        ];

        if ($grown) {
            $rows[1][10] = 6.6;
            $rows[] = [3, 'Layyah', 'Layyah', 'City Public School', self::BERLITZ, 99, 12, 20, 20, 1, 9.5, 'Not Found', 'Not Found', null];
            $rows[] = [4, 'Multan', 'Multan', 'Brook Field Public High School', self::BERLITZ, 1, 43, 100, 60, 0.6, 8, 30.1794, 71.5173, '2026-01-20'];
        }

        return $rows;
    }

    // The visit dates as real Excel dates shown as yyyy-mm-dd, as in the visit file.
    private function visitFile(array $rows): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([self::VISIT_HEADINGS, ...array_map(
            fn ($row) => array_replace($row, [13 => isset($row[13]) ? ExcelDate::PHPToExcel(new \DateTime($row[13])) : null]),
            $rows
        )]);
        $sheet->getStyle('N2:N'.(count($rows) + 1))->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        return $this->xlsx($book);
    }

    private function uploadVisits(array $rows): array
    {
        $this->actingAs($this->admin)->post(route('initiatives.spoken-english.import', $this->initiative), [
            'file' => UploadedFile::fake()->createWithContent('Spoken English - Visit.xlsx', $this->visitFile($rows)),
        ]);

        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));

        return $this->counts();
    }

    // As the department keeps it: one finding per row, "Null" for a blank, dates as dates.
    private function responseFile(): string
    {
        $date = fn (string $iso) => ExcelDate::PHPToExcel(new \DateTime($iso));
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('spoken_english_responses');
        $sheet->fromArray([
            self::RESPONSE_HEADINGS,
            ['SE-001', 1, 'Brook Field Public High School', 1, '251', 'Multan', 'Multan', 'Low Attendance', 'Low Attendance', $date('2025-12-17'),
                'The school has been directed to ensure attendance.', $date('2025-12-26'), 'Null'],
            ['SE-002', 2, 'Iqra Model School', 2, '6-LHR-0010', 'Lahore', 'Model Town', 'Lower Linguistic Performance', 'Relatively Lower Linguistic Performance',
                $date('2025-12-17'), 'As per the dashboard summary report, on average 32 sessions have been completed.', $date('2025-12-26'), 'Null'],
            ['SE-003', 3, 'Rana Science High School', 'Null', 'Null', 'Null', 'Null', 'Low Training Completion', 'Low Training Completion in Certain Schools',
                $date('2026-04-29'), 'Total 44 participants were present in two groups.', $date('2026-05-06'), 'No code in source'],
        ]);
        $sheet->getStyle('J2:J4')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $sheet->getStyle('L2:L4')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        return $this->xlsx($book);
    }

    private function uploadResponses(string $content): void
    {
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->createWithContent('Spoken English - Response.xlsx', $content),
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
