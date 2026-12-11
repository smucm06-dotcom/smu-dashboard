<?php

namespace Tests\Feature;

use App\Dashboards\Initiatives\BoardOfRevenue\AraziRecordCentersDashboard;
use App\Jobs\CallCenter\ProcessCallCenterUpload;
use App\Models\CallCenterUpload;
use App\Models\Department;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Initiatives\BoardOfRevenue\AraziRecordCenterCall;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\CallCenterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Board of Revenue Arazi Record Centers, a call center campaign: the two uploads read in the background, the
// calls linked to the department's list, the design's rules for the figures, the hidden bribe names, and who may
// see and upload what.
class AraziRecordCentersTest extends TestCase
{
    use RefreshDatabase;

    private Initiative $campaign;

    private User $admin;

    private User $viewer;

    // The department's list: CNIC ...001 is in it twice (its first row counts); ...004 gives D's mauza.
    private const LIST_CSV = <<<'CSV'
Sr. No,Division,District,Tehsil,Center,Mauza,Date,Month,Process,Name,CNIC,Phone Number,Times in Source
1,Lahore,Lahore,Lahore City,Center 1,Mauza A1,2026-02-03,February,Fard,Person A,3520100000001,3001111111,1
2,Lahore,Lahore,Lahore City,Center 1,Mauza A2,2026-02-04,February,Fard,Person A,3520100000001,3001111111,1
3,Multan,Multan,Multan,Center 2,Mauza D,2026-03-01,March,ROD,Person D,3520100000004,3004444444,1
CSV;

    // A is called after two visits (a bribe the first time, no problem the latest); the two calls with no CNIC are
    // two citizens; C names a label the design does not list and writes the tehsil in English; D names who asked
    // for a bribe, and the name of the person is kept but never shown.
    private const CALLS_CSV = <<<'CSV'
Compiled Sr. No,Beneficiary Name,CNIC,Contact No,Contact Valid?,District,Division,Tehsil,Mauza,Service Center,Service Date,Service Type,Call Status,Call Status (grouped),Visited Arazi Center / Patwari?,Staff Behaviour OK?,Required Documents/Certificate Received?,Bribe Demanded/Paid?,Satisfied with Service?,Remarks / Issue (cleaned),Name of Person Demanded Bribe
1,Person A,35201-0000000-1,03001111111,Valid,Lahore,Null,لاہور سٹی,Null,Center 1,2025-01-10,نقل,C,Connected,Yes,Yes,No,Yes,No,Patwari demanded bribe,Null
2,Person A,35201-0000000-1,03001111111,Valid,Lahore,Null,لاہور سٹی,Null,Center 1,2026-03-05,نقل,Connected,Connected,Yes,Yes,Yes,No,Yes,Null,Null
3,Person B,Null,03002222222,Valid,Gujrat,Null,گجرات,Null,Center 3,2025-01-15,نقل,NC,Not Connected,Not applied,Null,Null,Null,Null,Null,Null
4,Person X,Null,03003333333,Valid,Gujrat,Null,گجرات,Null,Center 3,2025-01-15,نقل,W,Wrong Number,Not applied,Null,Null,Null,Null,Null,Null
5,Person C,3520100000003,03005555555,Valid,Multan,Null,ARIFWALA,Null,Center 2,2026-03-08,"انتقال, Fard",connected,Connected,Yes,No,Yes,No,No,Card stuck in the machine,Null
6,Person D,3520100000004,03004444444,Valid,Multan,Null,ملتان,Null,Center 2,2026-03-10,ROD,Connected,Connected,Yes,Yes,Yes,Yes,No,ARC staff and Agent demanded bribe; Extra / unofficial fee charged (Rs 500),Hidden Name Zed
CSV;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        // The departments of every call center campaign (CallCenterSeeder).
        Department::create(['code' => 'IND', 'name' => 'Industries, Commerce & Investment']);
        Department::create(['code' => 'HED', 'name' => 'Higher Education']);
        Department::create(['code' => 'SHCME', 'name' => 'Specialized Healthcare & Medical Education']);
        Department::create(['code' => 'BOR', 'name' => 'Punjab Board of Revenue']);
        Department::create(['code' => 'HUDPHE', 'name' => 'Housing Urban Development & Public Health Engineering']);
        $this->seed(CallCenterSeeder::class);
        $this->seed(AccessControlSeeder::class);

        $this->campaign = Initiative::where('table_name', 'bor_arazi_record_centers')->firstOrFail();
        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->viewer = User::factory()->create()->assignRole(['smu-user', 'bor']);
        $this->viewer->givePermissionTo('bor.arazi_record_centers');
    }

    private function upload(string $type, string $name, string $csv): CallCenterUpload
    {
        $path = 'call-center-test/'.$name;
        Storage::disk('local')->put($path, $csv);

        $upload = CallCenterUpload::create([
            'initiative_id' => $this->campaign->id,
            'type' => $type,
            'original_name' => $name,
            'stored_path' => $path,
            'fingerprint' => hash('sha256', $csv),
            'status' => CallCenterUpload::STATUS_QUEUED,
            'uploaded_by' => $this->admin->id,
        ]);

        (new ProcessCallCenterUpload($upload->id))->handle();

        return $upload->refresh();
    }

    private function uploadBoth(): void
    {
        $this->assertSame(CallCenterUpload::STATUS_DONE, $this->upload(InitiativeFile::TYPE_DEPARTMENT_LIST, 'list.csv', self::LIST_CSV)->status);
        $this->assertSame(CallCenterUpload::STATUS_DONE, $this->upload(InitiativeFile::TYPE_OUR_VISITS, 'calls.csv', self::CALLS_CSV)->status);
    }

    public function test_the_campaign_belongs_to_the_board_of_revenue(): void
    {
        $this->assertSame('BOR', $this->campaign->department->code);
        $this->assertSame('Punjab Board of Revenue', $this->campaign->department->name);
        $this->assertSame('Board of Revenue Arazi Record Centers', $this->campaign->name);
    }

    public function test_every_row_is_kept_and_the_calls_are_linked_by_cnic(): void
    {
        $this->uploadBoth();

        $this->assertDatabaseCount('bor_arazi_record_centers_citizens', 3);
        $this->assertDatabaseCount('bor_arazi_record_centers', 6);

        $calls = AraziRecordCenterCall::orderBy('source_sr')->get()->keyBy('source_sr');
        $first = DB::table('bor_arazi_record_centers_citizens')->where('source_sr', 1)->value('id');

        // A CNIC in the list twice: its first row. The CNIC's dashes do not matter.
        $this->assertSame('3520100000001', $calls[1]->citizen_key);
        $this->assertEquals($first, $calls[1]->citizen_id);
        $this->assertSame('Mauza A1', $calls[1]->list_mauza);
        // No CNIC: not linked, kept empty.
        $this->assertNull($calls[3]->citizen_key);
        $this->assertNull($calls[3]->cnic);
        $this->assertNull($calls[5]->citizen_id);
        // Kept as typed.
        $this->assertSame('Hidden Name Zed', $calls[6]->bribe_person);
        $this->assertSame('2026-03-10', $calls[6]->service_date->format('Y-m-d'));
    }

    public function test_the_figures_follow_the_designs_rules(): void
    {
        $this->uploadBoth();

        $data = app(AraziRecordCentersDashboard::class)->data();
        $all = $data['agg']['ALL'];
        $groups = array_column(AraziRecordCentersDashboard::GROUPS, 0);
        $atom = fn (string $label) => array_search($label, array_column($data['meta']['atoms'], 0), true);

        $this->assertSame(6, $all['calls']);
        // A, the two calls with no CNIC, C and D.
        $this->assertSame(5, $all['people']);
        $this->assertSame(3, $all['fb']);
        // A is counted from the latest call (no problem), so the issues are C's and D's.
        $this->assertSame(2, $all['iss']);
        $this->assertSame(3, $all['anyiss']);
        $this->assertSame([3, 0, 0], $all['visit']);
        $this->assertSame([4, 1, 0, 0], $all['ncalls']);

        // C, D and Connected written as C or in small letters are all connected.
        $this->assertSame([4, 1, 1, 0, 0], $all['out']);

        // D: the bribe answer, the bribe named in the remarks, and the fee with its note in brackets.
        $this->assertSame(1, $all['atom'][$atom('Said a bribe was demanded or paid')]);
        $this->assertSame(1, $all['atom'][$atom('Bribe named in the remarks')]);
        $this->assertSame(1, $all['atom'][$atom('Extra / unofficial fee charged')]);
        $this->assertSame([0, 1, 1, 0, 0], $all['who']);
        $this->assertSame(1, $all['cat'][array_search('bribe', $groups, true)]);

        // A label the design does not list still counts, under "Other issue", by its own name.
        $this->assertContains(['Card stuck in the machine', array_search('other', $groups, true)], $data['meta']['atoms']);
        $this->assertSame(1, $all['cat'][array_search('other', $groups, true)]);
        $this->assertSame(1, $all['cat'][array_search('staff', $groups, true)]);

        // A had a problem on an earlier visit that was gone by the latest call.
        $this->assertSame([1, 1, 1, 0], $all['chg']);

        // Services: each named in a call counts (Fard is the same service as نقل).
        $this->assertSame([2, 1], array_slice($all['svc'][0], 0, 2));
        $this->assertSame(1, $all['svc'][1][0]);
        $this->assertSame(1, $all['svc'][4][0]);

        // The months with calls, the two rounds, and the months since calls started.
        $this->assertSame(['2025-01', '2026-03'], $data['meta']['months']);
        $this->assertSame('2026-02', $data['meta']['round2']);
        $this->assertSame(15, $data['meta']['span_months']);
        $this->assertSame([3, 3], $all['mcalls']);
        $this->assertSame([1, 2], $all['miss']);

        // A district's tehsils (in English, shown in Urdu) and the mauza taken from the department's list.
        $multan = $data['agg']['Multan'];
        $this->assertEqualsCanonicalizing(['عارفوالا', 'ملتان'], array_column($multan['teh'], 0));
        $this->assertSame([['Mauza D', 'ملتان', 1, 1]], $multan['mz']);
        $this->assertSame(1, $multan['mz_known']);
        $this->assertSame([], $all['teh']);
        $this->assertSame(['Gujrat', 'Lahore', 'Multan'], $data['dists']);

        // A date range counts only the calls for visits in it.
        $dated = app(AraziRecordCentersDashboard::class)->data('2026-01-01', '2026-12-31');
        $this->assertSame(3, $dated['agg']['ALL']['calls']);
        $this->assertSame(['2026-03'], $dated['meta']['months']);
        $this->assertNull($dated['meta']['round2']);
        $this->assertSame(['first' => '2025-01-10', 'last' => '2026-03-10', 'undated' => 0], $data['meta']['dated']);

        $this->assertSame(['calls' => 6, 'people' => 5, 'peopleLabel' => 'citizens', 'lastCall' => '2026-03-10'], app(AraziRecordCentersDashboard::class)->summary());
    }

    public function test_a_new_list_replaces_the_old_one(): void
    {
        $this->uploadBoth();

        $result = $this->upload(InitiativeFile::TYPE_DEPARTMENT_LIST, 'list-2.csv', self::LIST_CSV."\n4,Multan,Multan,Multan,Center 2,Mauza C,2026-03-01,March,Fard,Person C,3520100000003,3005555555,1");

        $this->assertSame(['list.csv'], $result->result['replaced']);
        $this->assertDatabaseCount('bor_arazi_record_centers_citizens', 4);
        $this->assertSame('Mauza C', AraziRecordCenterCall::where('source_sr', 5)->first()->list_mauza);
    }

    public function test_the_names_of_people_said_to_have_asked_for_a_bribe_are_never_shown(): void
    {
        $this->uploadBoth();

        $page = $this->actingAs($this->admin)->get(route('initiatives.show', $this->campaign))->assertOk()->getContent();
        $this->assertStringNotContainsString('Hidden Name Zed', $page);
        $this->assertStringNotContainsString('Name of Person Demanded Bribe', $page);

        $csv = $this->actingAs($this->admin)->get(route('initiatives.arazi-record-centers.export', $this->campaign))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Hidden Name Zed', $csv);
        $this->assertStringContainsString('Remarks / Issue (cleaned)', $csv);

        $json = $this->actingAs($this->admin)->get(route('initiatives.arazi-record-centers.data', $this->campaign))->assertOk()->getContent();
        $this->assertStringNotContainsString('Hidden Name Zed', $json);
    }

    public function test_the_admin_uploads_data_and_the_department_only_reports(): void
    {
        $this->uploadBoth();

        $page = $this->actingAs($this->admin)->get(route('initiatives.show', $this->campaign))->assertOk()->getContent();
        foreach ([InitiativeFile::TYPE_OUR_VISITS, InitiativeFile::TYPE_DEPARTMENT_LIST, InitiativeFile::TYPE_DEPARTMENT_RESPONSE, InitiativeFile::TYPE_OUR_REPORT] as $type) {
            $this->assertStringContainsString('name="type" value="'.$type.'"', $page);
        }
        $this->assertStringContainsString('Board of Revenue Arazi Record Centers', $page);
        $this->assertStringContainsString('Reports Sent to Department', $page);
        $this->assertStringNotContainsString('Calls connected', $page);

        $page = $this->actingAs($this->viewer)->get(route('initiatives.show', $this->campaign))->assertOk()->getContent();
        $this->assertStringContainsString('name="type" value="'.InitiativeFile::TYPE_OUR_REPORT.'"', $page);
        $this->assertStringNotContainsString('name="type" value="'.InitiativeFile::TYPE_OUR_VISITS.'"', $page);
        $this->assertStringNotContainsString('name="type" value="'.InitiativeFile::TYPE_DEPARTMENT_LIST.'"', $page);

        $this->actingAs($this->viewer)->getJson(route('initiatives.arazi-record-centers.data', $this->campaign))
            ->assertOk()
            ->assertJsonPath('agg.ALL.calls', 6);

        // The district filter and a data check on the records table.
        $this->actingAs($this->viewer)->get(route('initiatives.show', ['initiative' => $this->campaign, 'district' => 'Multan', 'check' => 'other_remark']))
            ->assertOk()
            ->assertSee('Person C')
            ->assertDontSee('Person D');

        // The background uploads are for admins only.
        $this->actingAs($this->viewer)
            ->post(route('initiatives.call-center.uploads.store', $this->campaign), ['type' => InitiativeFile::TYPE_OUR_VISITS])
            ->assertForbidden();
    }

    public function test_someone_without_access_cannot_open_the_page(): void
    {
        $other = User::factory()->create()->assignRole(['smu-user', 'bor']);

        $this->actingAs($other)->get(route('initiatives.show', $this->campaign))->assertForbidden();
        $this->actingAs($other)->getJson(route('initiatives.arazi-record-centers.data', $this->campaign))->assertForbidden();
    }
}
