<?php

namespace Tests\Feature;

use App\Dashboards\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardDashboard;
use App\Jobs\CallCenter\ProcessCallCenterUpload;
use App\Models\CallCenterUpload;
use App\Models\Department;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardCall;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\CallCenterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// CM Punjab Asaan Karobar Card, a call center campaign: the two uploads read in the background, the calls linked
// to the department's list, the design's rules for the figures, and who may see and upload what.
class AsaanKarobarCardTest extends TestCase
{
    use RefreshDatabase;

    private Initiative $campaign;

    private User $admin;

    private User $viewer;

    // The department's list: its phone column has no heading, and its phones have no first 0. CNIC ...001 is in
    // the list twice; ...005 shares a phone with ...006.
    private const LIST_CSV = <<<'CSV'
Sr. No,CNIC,DISTRICT,APPROVED LOAN AMOUNT,NAME,
1,3520100000001,Lahore,500000,Person A,3001111111
2,3520100000002,Multan,1000000,Person B,3002222222
3,3520100000001,Kasur,500000,Person A,3001111111
4,3520100000004,,200000,Person D,3004444444
5,3520100000005,Multan,300000,Person E,3005555555
6,3520100000006,Multan,300000,Person F,3005555555
CSV;

    // The calls: A reached twice (a problem first, none on the latest call); B's CNIC is mistyped, so it is found by
    // phone; C is not in the list; E is reached with a label the design does not list.
    private const CALLS_CSV = <<<'CSV'
Sr. No,Date,Name,CNIC,Phone,District,Approved Amount,Call Status,Loan Received?,Type of Business,Business Name,Benefited from the Scheme?,Satisfied with the Programme?,Remarks
1,2025-03-18,Person A,3520100000001,03001111111,Lahore,500000,Connected,No,Trading,Null,Yes,No,"Demand and approval difference, Helpline issue"
2,2025-08-06,Person A,3520100000001,03001111111,Lahore,500000,Connected,Yes,Null,Null,Yes,Yes,Null
3,2025-08-06,Person B,35201000000,03002222222,Gujrat,1000000,Not Connected,Null,Null,Null,Null,Null,Null
4,2025-08-06,Person B,35201000000,03002222222,Gujrat,1000000,Wrong number,Null,Null,Null,Null,Null,Null
5,2025-12-05,Person C,3520199999999,03009999999,Okara,Null,Connected,Yes,Services,Shop,No,No,2nd Installment not received
6,2025-12-05,Person E,3520100000005,03005555555,Multan,300000,Connected,In process,Services,Null,No,No,Card stuck in ATM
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

        $this->campaign = Initiative::where('table_name', 'ind_asaan_karobar_card')->firstOrFail();
        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->viewer = User::factory()->create()->assignRole(['smu-user', 'ind']);
        $this->viewer->givePermissionTo('ind.asaan_karobar_card');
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

    public function test_every_row_is_kept_and_the_calls_are_linked_by_cnic_else_phone(): void
    {
        $this->uploadBoth();

        $this->assertDatabaseCount('ind_asaan_karobar_card_beneficiaries', 6);
        $this->assertDatabaseHas('ind_asaan_karobar_card_beneficiaries', ['source_sr' => 1, 'phone' => '3001111111']);
        $this->assertDatabaseCount('ind_asaan_karobar_card', 6);

        $calls = AsaanKarobarCardCall::orderBy('source_sr')->get()->keyBy('source_sr');

        // A CNIC in the list twice: its first row and district.
        $this->assertSame('cnic', $calls[1]->matched_by);
        $this->assertSame('Lahore', $calls[1]->home_district);
        // Found by phone (03002222222 is 3002222222 in the list).
        $this->assertSame('phone', $calls[3]->matched_by);
        $this->assertSame('Multan', $calls[3]->home_district);
        // Not in the list: the district in the calls file.
        $this->assertNull($calls[5]->beneficiary_id);
        $this->assertSame('Okara', $calls[5]->home_district);
        // Blanks written "Null" are kept empty.
        $this->assertNull($calls[2]->business_type);
        $this->assertNull($calls[5]->approved_amount);
    }

    public function test_the_figures_follow_the_designs_rules(): void
    {
        $this->uploadBoth();

        $data = app(AsaanKarobarCardDashboard::class)->data();
        $all = $data['agg']['ALL'];
        $groups = array_column(AsaanKarobarCardDashboard::GROUPS, 0);

        $this->assertSame(5, $all['dep']);
        $this->assertSame(4, $all['students']);
        $this->assertSame(6, $all['calls']);
        $this->assertSame(3, $all['fb']);

        // A is counted from the latest connected call (no problem), so the issues are C's and E's.
        $this->assertSame(2, $all['iss']);
        $this->assertSame(3, $all['anyiss']);
        $this->assertSame(1, $all['cat'][array_search('second', $groups, true)]);

        // A label the design does not list still counts, under "other", by its own name.
        $this->assertContains(['Card stuck in ATM', array_search('other', $groups, true)], $data['meta']['atoms']);
        $this->assertSame(1, $all['cat'][array_search('other', $groups, true)]);

        // "Wrong number" counts as "Wrong Number".
        $this->assertSame(1, $all['out'][array_search('Wrong Number', $data['meta']['status'], true)]);

        // A said the loan had not reached them, then that it had; the latest answers are counted.
        $this->assertSame([1, 1, 0, 1, 1], $all['chg']);
        $this->assertSame([2, 0, 1], $all['loan']);

        // The district without a name in the list, and the dates on file.
        $this->assertContains(AsaanKarobarCardDashboard::NO_DISTRICT, $data['dists']);
        $this->assertSame(['first' => '2025-03-18', 'last' => '2025-12-05', 'undated' => 0], $data['meta']['dated']);

        // A date range counts only its calls.
        $dated = app(AsaanKarobarCardDashboard::class)->data('2025-08-01', '2025-12-31');
        $this->assertSame(5, $dated['agg']['ALL']['calls']);
        $this->assertSame(5, $dated['agg']['ALL']['dep']);
    }

    public function test_a_new_list_replaces_the_old_one(): void
    {
        $this->uploadBoth();

        $result = $this->upload(InitiativeFile::TYPE_DEPARTMENT_LIST, 'list-2.csv', self::LIST_CSV."\n7,3520199999999,Okara,100000,Person C,3009999999");

        $this->assertSame(['list.csv'], $result->result['replaced']);
        $this->assertDatabaseCount('ind_asaan_karobar_card_beneficiaries', 7);
        $this->assertSame('cnic', AsaanKarobarCardCall::where('source_sr', 5)->value('matched_by'));
    }

    public function test_the_admin_uploads_data_and_the_department_only_reports(): void
    {
        $this->uploadBoth();

        $page = $this->actingAs($this->admin)->get(route('initiatives.show', $this->campaign))->assertOk()->getContent();
        foreach ([InitiativeFile::TYPE_OUR_VISITS, InitiativeFile::TYPE_DEPARTMENT_LIST, InitiativeFile::TYPE_DEPARTMENT_RESPONSE, InitiativeFile::TYPE_OUR_REPORT] as $type) {
            $this->assertStringContainsString('name="type" value="'.$type.'"', $page);
        }
        $this->assertStringContainsString('CM Punjab Asaan Karobar Card', $page);

        $page = $this->actingAs($this->viewer)->get(route('initiatives.show', $this->campaign))->assertOk()->getContent();
        $this->assertStringContainsString('name="type" value="'.InitiativeFile::TYPE_OUR_REPORT.'"', $page);
        $this->assertStringNotContainsString('name="type" value="'.InitiativeFile::TYPE_OUR_VISITS.'"', $page);
        $this->assertStringNotContainsString('name="type" value="'.InitiativeFile::TYPE_DEPARTMENT_LIST.'"', $page);

        $this->actingAs($this->viewer)->getJson(route('initiatives.asaan-karobar-card.data', $this->campaign))
            ->assertOk()
            ->assertJsonPath('agg.ALL.calls', 6);

        // The background uploads are for admins only.
        $this->actingAs($this->viewer)
            ->post(route('initiatives.call-center.uploads.store', $this->campaign), ['type' => InitiativeFile::TYPE_OUR_VISITS])
            ->assertForbidden();
    }

    public function test_someone_without_access_cannot_open_the_page(): void
    {
        $other = User::factory()->create()->assignRole(['smu-user', 'ind']);

        $this->actingAs($other)->get(route('initiatives.show', $this->campaign))->assertForbidden();
        $this->actingAs($other)->getJson(route('initiatives.asaan-karobar-card.data', $this->campaign))->assertForbidden();
    }
}
