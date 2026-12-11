<?php

namespace Tests\Feature;

use App\Dashboards\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharDashboard;
use App\Jobs\CallCenter\ProcessCallCenterUpload;
use App\Models\CallCenterUpload;
use App\Models\Department;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharCall;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\CallCenterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Apni Chhat Apna Ghar, a call center campaign: the two uploads read in the background, the calls linked to the
// department's list, the design's rules for the figures, the hidden bribe details, and who may see and upload what.
class ApniChhatApnaGharTest extends TestCase
{
    use RefreshDatabase;

    private Initiative $campaign;

    private User $admin;

    private User $viewer;

    // The department's list: A in Lahore, B and C in Multan. D is not in it.
    private const LIST_CSV = <<<'CSV'
Serial,CNIC,ID,Name,Phone Number,District,Date
1,3520100000001,FCLH1-ACAG-1,Person A,3001111111,Lahore,25-05-2025
2,3520100000002,FCLH1-ACAG-2,Person B,3002222222,Multan,26-05-2025
3,3520100000003,FCLH1-ACAG-3,Person C,3003333333,Multan,27-05-2025
CSV;

    private const HEAD = 'Sr. No,Call Date,Application Number,Beneficiary Name,CNIC,Phone,District,Loan Approved,Loan Disbursed,Date (in file),Tranche Status,MFI,Second Tranche Date,Loan Category,Call Status,Survey Form,Installment Received?,House Completed?,Satisfied with Programme?,1st Installment Received?,House Construction Started?,Construction Stage,2nd Installment Received?,BOP Branch Staff Cooperative?,MFI / Institution Team Cooperative?,Faced Delay / Difficulty / Bribe Demand?,Details of Person Who Demanded Bribe,Satisfied with Loan Process Overall?,Remarks,Any Other Issue,Same Call on Another Date?';

    // A is called in all three rounds: not satisfied, then waiting for the 2nd installment with the house not
    // complete, then everything fine. B (written as Lahore, listed in Multan) is at the foundation (2nd installment
    // not yet due) with money cut, then at the lintel without it and a bribe named. C does not connect, then does
    // not want the loan, then names a remark the design does not list. D is not in the list.
    private static function calls(): string
    {
        return self::HEAD."\n".implode("\n", [
            '1,2025-11-20,FCLH1-ACAG-1,Person A,35201-0000000-1,03001111111,Lahore,Null,Null,Null,Null,Null,Null,Null,Connected,1st question set,Yes,Null,No,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null',
            '2,2026-02-10,FCLH1-ACAG-1,Person A,3520100000001,03001111111,Lahore,Null,Null,Null,Null,Null,Null,Null,Connected,2nd question set,Yes,No,Yes,Null,Null,Null,Null,Null,Null,Null,Null,Null,visit done and 2nd Installment not received,Null,Yes',
            '3,2026-10-01,FCLH1-ACAG-1,Person A,3520100000001,03001111111,Lahore,1500000,1500000,2025-07-25,Both Tranches Released,AKH,2026-08-29,Construction of new house,Connected,3rd question set,Null,Null,Null,Yes,Yes,Completed,Yes,Fully cooperative,Fully cooperative,No,Null,Satisfied,Null,Null,Yes',
            '4,2026-10-05,FCLH1-ACAG-2,Person B,3520100000002,03002222222,Lahore,1500000,750000,2025-07-25,1st Tranche Released,BOP,-,Construction of new house,Connected,3rd question set,Null,Null,Null,Yes,Yes,Foundation,No,Partially cooperative,Fully cooperative,Yes,Deduction of 6k from bank,Partially satisfied,Null,Null,Null',
            '5,2026-10-06,FCLH1-ACAG-2,Person B,3520100000002,03002222222,Lahore,1500000,750000,2025-07-25,1st Tranche Released,BOP,Null,Construction of new house,Connected,3rd question set,Null,Null,Null,Yes,Yes,Roof / Lentil,No,Fully cooperative,Fully cooperative,Yes,Hidden Name Zed demanded bribe,Not satisfied,Null,Null,Null',
            '6,2026-10-07,FCLH1-ACAG-3,Person C,3520100000003,03003333333,Multan,Null,Null,Null,Null,Null,Null,Null,Not Connected,3rd question set,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null',
            "7,2026-10-08,FCLH1-ACAG-3,Person C,3520100000003,03003333333,Multan,Null,Null,Null,Null,Null,Null,Null,Connected,3rd question set,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Null,Don\u{2019}t want to avail,Null,Null",
            '8,2026-10-09,FCLH1-ACAG-4,Person D,3520100000004,03004444444,Okara,Null,Null,Null,Null,Null,Null,Null,Connected,3rd question set,Null,Null,Null,Yes,Yes,Completed,Yes,Fully cooperative,Fully cooperative,No,Null,Satisfied,Null,Null,Null',
            '9,2026-10-10,FCLH1-ACAG-3,Person C,3520100000003,03003333333,Multan,Null,Null,Null,Null,Null,Null,Null,Connected,3rd question set,Null,Null,Null,Yes,Yes,Completed,Yes,Fully cooperative,Fully cooperative,No,Null,Satisfied,Card stuck in the machine,Null,Null',
        ]);
    }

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

        $this->campaign = Initiative::where('table_name', 'hudphe_apni_chhat_apna_ghar')->firstOrFail();
        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->viewer = User::factory()->create()->assignRole(['smu-user', 'hudphe']);
        $this->viewer->givePermissionTo('hudphe.apni_chhat_apna_ghar');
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
        $this->assertSame(CallCenterUpload::STATUS_DONE, $this->upload(InitiativeFile::TYPE_OUR_VISITS, 'calls.csv', self::calls())->status);
    }

    public function test_the_campaign_belongs_to_hudphe(): void
    {
        $this->assertSame('HUDPHE', $this->campaign->department->code);
        $this->assertSame('Apni Chhat Apna Ghar', $this->campaign->name);
    }

    public function test_every_row_is_kept_and_the_calls_are_linked_by_cnic(): void
    {
        $this->uploadBoth();

        $this->assertDatabaseCount('hudphe_apni_chhat_apna_ghar_beneficiaries', 3);
        $this->assertDatabaseCount('hudphe_apni_chhat_apna_ghar', 9);

        // "Date (in file)" is not kept (the user, 4 Dec 2026).
        $this->assertFalse(Schema::hasColumn('hudphe_apni_chhat_apna_ghar', 'date_in_file'));

        $calls = ApniChhatApnaGharCall::orderBy('source_sr')->get()->keyBy('source_sr');

        // The CNIC's dashes do not matter; the call counts in the list's district.
        $this->assertSame('3520100000001', $calls[1]->beneficiary_key);
        $this->assertNotNull($calls[1]->beneficiary_id);
        $this->assertSame('Multan', $calls[4]->counted_district);
        $this->assertSame('Lahore', $calls[4]->district);
        // Not in the list: its own district.
        $this->assertNull($calls[8]->beneficiary_id);
        $this->assertSame('Okara', $calls[8]->counted_district);
        // "Null" and "-" are empty; numbers and dates as typed.
        $this->assertNull($calls[1]->loan_approved);
        $this->assertNull($calls[4]->second_tranche_date);
        $this->assertSame(750000, $calls[4]->loan_disbursed);
        $this->assertSame('2026-08-29', $calls[3]->second_tranche_date->format('Y-m-d'));
        $this->assertSame('Hidden Name Zed demanded bribe', $calls[5]->bribe_details);
        $this->assertSame('2025-05-25', \Illuminate\Support\Facades\DB::table('hudphe_apni_chhat_apna_ghar_beneficiaries')->where('source_sr', 1)->value('list_date'));
    }

    public function test_the_figures_follow_the_designs_rules(): void
    {
        $this->uploadBoth();

        $data = app(ApniChhatApnaGharDashboard::class)->data();
        $all = $data['agg']['ALL'];
        $atom = fn (string $label) => array_search($label, array_column($data['meta']['atoms'], 0), true);
        $group = fn (string $key) => array_search($key, array_column(ApniChhatApnaGharDashboard::GROUPS, 0), true);
        [$r1, $r2, $r3] = $all['sets'];

        // The department list, and the people called (one CNIC each).
        $this->assertSame(3, $all['dep']);
        $this->assertSame(4, $all['people']);
        $this->assertSame(3, $all['called_dep']);
        $this->assertSame(3, $all['rep']);
        $this->assertSame([1, 1, 2, 0, 0], $all['nc']);
        $this->assertSame([3, 0, 1], $all['nsets']);
        $this->assertSame([1, 1, 4], $all['setp']);
        $this->assertSame([0, 0, 2], $all['setrep']);

        // 1st round: "not satisfied" with no other issue is an issue of its own.
        $this->assertSame([1, 1, 1, 1], [$r1['calls'], $r1['fb'], $r1['iss'], $r1['atom'][$atom('Said not satisfied, no reason given')]]);
        // 2nd round: the remark.
        $this->assertSame(1, $r2['cat'][$group('inst2')]);

        // 3rd round: not connected, did not want the loan (curly apostrophe) and not in the list are not feedback.
        $this->assertSame(['calls' => 7, 'con' => 6, 'fb' => 4, 'out' => 1, 'notdep' => 1, 'iss' => 3], array_intersect_key($r3, array_flip(['calls', 'con', 'fb', 'out', 'notdep', 'iss'])));
        // The 2nd installment: received (A, C), not yet due at the foundation (B), due at the lintel (B).
        $this->assertSame([2, 1, 0, 1], $r3['q'][7]);
        $this->assertSame(1, $r3['atom'][$atom('2nd installment not received though the lintel was built')]);
        // The details: money cut, and a bribe named; neither is also a "delay".
        $this->assertSame(1, $r3['atom'][$atom('Money cut from the installment by bank / MFI')]);
        $this->assertSame(1, $r3['atom'][$atom('Bribe demanded or paid (named on the call)')]);
        $this->assertSame(0, $r3['atom'][$atom('Faced delay or difficulty')]);
        $this->assertSame(1, $r3['atom'][$atom('BOP branch staff only partly cooperative')]);
        // "Partially satisfied" with another issue named is not counted again.
        $this->assertSame(0, $r3['atom'][$atom('Said only partly satisfied, no reason given')]);
        // A remark the design does not list counts under "Other issue", by its own name.
        $this->assertContains(['Card stuck in the machine', $group('other')], $data['meta']['atoms']);
        $this->assertSame(1, $r3['cat'][$group('other')]);

        // Impact: A's problems were gone by the latest call (a later round), the house completed and the 2nd
        // installment received; B still had a problem and the house is not complete.
        $this->assertSame(
            ['had' => 2, 'gone' => 1, 'gone_same' => 0, 'gone_next' => 1, 'still' => 1, 'newp' => 0, 'hn' => 2, 'hdone' => 1, 'i2had' => 1, 'i2got' => 1],
            array_intersect_key($all, array_flip(['had', 'gone', 'gone_same', 'gone_next', 'still', 'newp', 'hn', 'hdone', 'i2had', 'i2got']))
        );

        // Districts: the list's, then a call's own for a CNIC not in the list.
        $this->assertSame(['Lahore', 'Multan', 'Okara'], $data['dists']);
        $this->assertSame(2, $data['agg']['Multan']['dep']);
        $this->assertSame(5, $data['agg']['Multan']['sets'][2]['calls']);
        $this->assertSame(0, $data['agg']['Okara']['dep']);

        // The rounds' dates.
        $this->assertSame(['name' => '3rd question set', 'first' => '2026-10-01', 'last' => '2026-10-10'], $data['meta']['sets'][2]);

        // A date range counts only the calls in it; the department list stays.
        $dated = app(ApniChhatApnaGharDashboard::class)->data('2026-10-01', '2026-12-31');
        $this->assertSame(0, $dated['agg']['ALL']['sets'][0]['calls']);
        $this->assertSame(7, $dated['agg']['ALL']['sets'][2]['calls']);
        $this->assertSame(4, $dated['agg']['ALL']['people']);
        $this->assertSame(3, $dated['agg']['ALL']['dep']);
        $this->assertNull($dated['meta']['sets'][0]['first']);

        $this->assertSame(['calls' => 9, 'people' => 4, 'peopleLabel' => 'beneficiaries', 'lastCall' => '2026-10-10'], app(ApniChhatApnaGharDashboard::class)->summary());
    }

    public function test_a_new_list_replaces_the_old_one(): void
    {
        $this->uploadBoth();

        $result = $this->upload(InitiativeFile::TYPE_DEPARTMENT_LIST, 'list-2.csv', self::LIST_CSV."\n4,3520100000004,FCLH1-ACAG-4,Person D,3004444444,Okara,28-05-2025");

        $this->assertSame(['list.csv'], $result->result['replaced']);
        $this->assertDatabaseCount('hudphe_apni_chhat_apna_ghar_beneficiaries', 4);
        $this->assertNotNull(ApniChhatApnaGharCall::where('source_sr', 8)->first()->beneficiary_id);
    }

    public function test_the_same_calls_file_cannot_be_added_twice(): void
    {
        $this->uploadBoth();

        $again = $this->upload(InitiativeFile::TYPE_OUR_VISITS, 'calls-again.csv', self::calls());

        $this->assertSame(CallCenterUpload::STATUS_FAILED, $again->status);
        $this->assertDatabaseCount('hudphe_apni_chhat_apna_ghar', 9);
    }

    public function test_a_file_with_a_bad_row_saves_nothing(): void
    {
        $this->upload(InitiativeFile::TYPE_DEPARTMENT_LIST, 'list.csv', self::LIST_CSV);

        $bad = str_replace('2026-10-10', 'not a date', self::calls());
        $upload = $this->upload(InitiativeFile::TYPE_OUR_VISITS, 'bad.csv', $bad);

        $this->assertSame(CallCenterUpload::STATUS_FAILED, $upload->status);
        $this->assertDatabaseCount('hudphe_apni_chhat_apna_ghar', 0);
    }

    public function test_the_bribe_details_are_never_shown(): void
    {
        $this->uploadBoth();

        $page = $this->actingAs($this->admin)->get(route('initiatives.show', $this->campaign))->assertOk()->getContent();
        $this->assertStringNotContainsString('Hidden Name Zed', $page);
        $this->assertStringNotContainsString('Details of Person Who Demanded Bribe', $page);

        $csv = $this->actingAs($this->admin)->get(route('initiatives.apni-chhat-apna-ghar.export', $this->campaign))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Hidden Name Zed', $csv);
        $this->assertStringContainsString('Survey Form', $csv);

        $json = $this->actingAs($this->admin)->get(route('initiatives.apni-chhat-apna-ghar.data', $this->campaign))->assertOk()->getContent();
        $this->assertStringNotContainsString('Hidden Name Zed', $json);
    }

    public function test_the_admin_uploads_data_and_the_department_only_reports(): void
    {
        $this->uploadBoth();

        $page = $this->actingAs($this->admin)->get(route('initiatives.show', $this->campaign))->assertOk()->getContent();
        foreach ([InitiativeFile::TYPE_OUR_VISITS, InitiativeFile::TYPE_DEPARTMENT_LIST, InitiativeFile::TYPE_DEPARTMENT_RESPONSE, InitiativeFile::TYPE_OUR_REPORT] as $type) {
            $this->assertStringContainsString('name="type" value="'.$type.'"', $page);
        }
        // The design's four cards, and no "Reports Sent" card (the user, 4 Dec 2026).
        foreach (['Beneficiaries in the department list', 'Beneficiaries called', 'Calls made', 'Repeat calls'] as $card) {
            $this->assertStringContainsString($card, $page);
        }
        $this->assertStringNotContainsString('Reports Sent to Department', $page);
        $this->assertStringNotContainsString('About the data', $page);

        $page = $this->actingAs($this->viewer)->get(route('initiatives.show', $this->campaign))->assertOk()->getContent();
        $this->assertStringContainsString('name="type" value="'.InitiativeFile::TYPE_OUR_REPORT.'"', $page);
        $this->assertStringNotContainsString('name="type" value="'.InitiativeFile::TYPE_OUR_VISITS.'"', $page);
        $this->assertStringNotContainsString('name="type" value="'.InitiativeFile::TYPE_DEPARTMENT_LIST.'"', $page);

        $this->actingAs($this->viewer)->getJson(route('initiatives.apni-chhat-apna-ghar.data', $this->campaign))
            ->assertOk()
            ->assertJsonPath('agg.ALL.people', 4);

        // The district filter (the list's district) and a data check on the records table.
        $this->actingAs($this->viewer)->get(route('initiatives.show', ['initiative' => $this->campaign, 'district' => 'Multan', 'check' => 'other_remark']))
            ->assertOk()
            ->assertSee('Person C')
            ->assertDontSee('Person B');

        // The background uploads are for admins only.
        $this->actingAs($this->viewer)
            ->post(route('initiatives.call-center.uploads.store', $this->campaign), ['type' => InitiativeFile::TYPE_OUR_VISITS])
            ->assertForbidden();
    }

    public function test_someone_without_access_cannot_open_the_page(): void
    {
        $other = User::factory()->create()->assignRole(['smu-user', 'hudphe']);

        $this->actingAs($other)->get(route('initiatives.show', $this->campaign))->assertForbidden();
        $this->actingAs($other)->getJson(route('initiatives.apni-chhat-apna-ghar.data', $this->campaign))->assertForbidden();
    }
}
