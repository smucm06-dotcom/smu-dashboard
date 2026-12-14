<?php

namespace Tests\Feature;

use App\Dashboards\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardDashboard;
use App\Dashboards\Initiatives\SpecializedHealthcare\TertiaryHospitalsDashboard;
use App\Http\Controllers\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardController;
use App\Jobs\CallCenter\CountTertiaryHospitalPatients;
use App\Jobs\CallCenter\ProcessCallCenterUpload;
use App\Jobs\CallCenter\RefreshCampaignTotals;
use App\Models\CallCenterCampaignTotal;
use App\Models\CallCenterUpload;
use App\Models\Department;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Role;
use App\Models\User;
use App\Support\CallCenter\CampaignTotals;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\CallCenterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// The Call Center page's kept totals: worked out in the background after uploads and deletes, as each campaign's
// page counts them, and read by the page without counting any calls.
class CallCenterCampaignTotalsTest extends TestCase
{
    use RefreshDatabase;

    // Every campaign's calls table: the Call Center page must never read them.
    private const CALL_TABLES = '/hed_honhaar|ind_asaan|bor_arazi|hudphe_apni|shcme_t/';

    private const LIST_CSV = <<<'CSV'
Sr. No,CNIC,DISTRICT,APPROVED LOAN AMOUNT,NAME,
1,3520100000001,Lahore,500000,Person A,3001111111
2,3520100000002,Multan,1000000,Person B,3002222222
3,3520100000005,Multan,300000,Person E,3005555555
CSV;

    // Six calls to four people; the latest on 5 Dec 2025.
    private const CALLS_CSV = <<<'CSV'
Sr. No,Date,Name,CNIC,Phone,District,Approved Amount,Call Status,Loan Received?,Type of Business,Business Name,Benefited from the Scheme?,Satisfied with the Programme?,Remarks
1,2025-03-18,Person A,3520100000001,03001111111,Lahore,500000,Connected,No,Trading,Null,Yes,No,"Demand and approval difference, Helpline issue"
2,2025-08-06,Person A,3520100000001,03001111111,Lahore,500000,Connected,Yes,Null,Null,Yes,Yes,Null
3,2025-08-06,Person B,35201000000,03002222222,Gujrat,1000000,Not Connected,Null,Null,Null,Null,Null,Null
4,2025-08-06,Person B,35201000000,03002222222,Gujrat,1000000,Wrong number,Null,Null,Null,Null,Null,Null
5,2025-12-05,Person C,3520199999999,03009999999,Okara,Null,Connected,Yes,Services,Shop,No,No,2nd Installment not received
6,2025-12-05,Person E,3520100000005,03005555555,Multan,300000,Connected,In process,Services,Null,No,No,Card stuck in ATM
CSV;

    private Initiative $campaign;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        Department::create(['code' => 'IND', 'name' => 'Industries, Commerce & Investment']);
        Department::create(['code' => 'HED', 'name' => 'Higher Education']);
        Department::create(['code' => 'SHCME', 'name' => 'Specialized Healthcare & Medical Education']);
        Department::create(['code' => 'BOR', 'name' => 'Punjab Board of Revenue']);
        Department::create(['code' => 'HUDPHE', 'name' => 'Housing Urban Development & Public Health Engineering']);
        $this->seed(CallCenterSeeder::class);
        $this->seed(AccessControlSeeder::class);

        $this->campaign = Initiative::where('table_name', 'ind_asaan_karobar_card')->firstOrFail();
        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
    }

    // Reads a file as the background worker does (the queue runs jobs at once in tests).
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

    private function kept(?Initiative $campaign = null): ?CallCenterCampaignTotal
    {
        return CallCenterCampaignTotal::where('initiative_id', ($campaign ?? $this->campaign)->id)->first();
    }

    private function currentSource(): string
    {
        return app(CampaignTotals::class)->sources([$this->campaign->id])[$this->campaign->id];
    }

    public function test_an_upload_keeps_the_campaigns_totals_as_its_page_counts_them(): void
    {
        $this->uploadBoth();

        $kept = $this->kept();
        $summary = app(AsaanKarobarCardDashboard::class)->summary();
        $banner = array_slice(app(AsaanKarobarCardController::class)->cardFigures($this->campaign), 0, 4);

        $this->assertNotNull($kept);
        $this->assertSame(6, $kept->calls);
        $this->assertSame($summary['calls'], $kept->calls);
        $this->assertSame($summary['people'], $kept->people);
        $this->assertSame($summary['peopleLabel'], $kept->people_label);
        $this->assertSame('2025-12-05', $summary['lastCall']);
        $this->assertSame($summary['lastCall'], $kept->last_call_on->format('Y-m-d'));

        // The card's figures are the page's own first four banner figures.
        $this->assertCount(4, $kept->card_stats);
        $this->assertSame(array_column($banner, 'id'), array_column($kept->card_stats, 'id'));
        $this->assertSame(array_column($banner, 'label'), array_column($kept->card_stats, 'label'));
        $this->assertSame(array_column($banner, 'value'), array_column($kept->card_stats, 'value'));

        $this->assertTrue($kept->complete);
        $this->assertSame($this->currentSource(), $kept->source);
    }

    public function test_the_call_center_page_shows_the_kept_totals_without_counting_any_calls(): void
    {
        $this->uploadBoth();
        $kept = $this->kept();
        Queue::fake();

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $page = $this->actingAs($this->admin)->get(route('call-center.index'))->assertOk();

        foreach ($queries as $sql) {
            $this->assertDoesNotMatchRegularExpression(self::CALL_TABLES, $sql);
        }

        foreach ($kept->card_stats as $stat) {
            $page->assertSee($stat['label']);
        }

        // Its totals are up to date, so nothing is counted again and nothing says so.
        Queue::assertNotPushed(RefreshCampaignTotals::class, fn (RefreshCampaignTotals $job) => $job->initiativeId === $this->campaign->id);
        $page->assertDontSee('Updating figures');
        $this->assertSame(6, $page->viewData('topbar')['stats'][1]['value']);
        $this->assertSame($kept->people, $page->viewData('topbar')['stats'][2]['value']);
    }

    public function test_a_campaign_not_counted_yet_is_worked_out_in_the_background_once(): void
    {
        Queue::fake();

        $this->actingAs($this->admin)->get(route('call-center.index'))
            ->assertOk()
            ->assertSee('Working out the figures…');

        // One request per campaign, however often the page is opened meanwhile.
        $this->actingAs($this->admin)->get(route('call-center.index'))->assertOk();
        Queue::assertPushed(RefreshCampaignTotals::class, 5);
        Queue::assertPushedOn(config('call_center.figures_queue'), RefreshCampaignTotals::class);
    }

    public function test_a_changed_file_shows_the_kept_totals_as_updating_until_counted_again(): void
    {
        $this->uploadBoth();
        Queue::fake();

        // A report PDF uploaded on the campaign's page.
        InitiativeFile::create([
            'initiative_id' => $this->campaign->id,
            'type' => InitiativeFile::TYPE_OUR_REPORT,
            'original_name' => 'report.pdf',
            'stored_path' => 'initiatives/report.pdf',
            'uploaded_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->get(route('call-center.index'))
            ->assertOk()
            ->assertSee('Updating figures');
        Queue::assertPushed(RefreshCampaignTotals::class, fn (RefreshCampaignTotals $job) => $job->initiativeId === $this->campaign->id);

        (new RefreshCampaignTotals($this->campaign->id))->handle(app(CampaignTotals::class));

        $this->assertSame($this->currentSource(), $this->kept()->source);
        $this->actingAs($this->admin)->get(route('call-center.index'))->assertOk()->assertDontSee('Updating figures');
    }

    public function test_totals_kept_too_long_are_counted_again_quietly(): void
    {
        $this->uploadBoth();
        $this->kept()->update(['refreshed_at' => now()->subHours(config('call_center.totals_refresh_hours') + 1)]);
        Queue::fake();

        $this->actingAs($this->admin)->get(route('call-center.index'))->assertOk()->assertDontSee('Updating figures');

        Queue::assertPushed(RefreshCampaignTotals::class, fn (RefreshCampaignTotals $job) => $job->initiativeId === $this->campaign->id);
    }

    public function test_deleting_a_calls_file_counts_the_totals_again(): void
    {
        $this->uploadBoth();
        $this->assertSame(6, $this->kept()->calls);

        $file = InitiativeFile::where('initiative_id', $this->campaign->id)->where('type', InitiativeFile::TYPE_OUR_VISITS)->firstOrFail();
        $this->actingAs($this->admin)->delete(route('initiatives.files.destroy', [$this->campaign, $file]))->assertRedirect();

        $kept = $this->kept();
        $this->assertSame(0, $kept->calls);
        $this->assertSame(0, $kept->people);
        $this->assertNull($kept->last_call_on);
        $this->assertSame($this->currentSource(), $kept->source);
    }

    public function test_a_new_calls_file_adds_to_the_kept_totals(): void
    {
        $this->uploadBoth();

        $more = "Sr. No,Date,Name,CNIC,Phone,District,Approved Amount,Call Status,Loan Received?,Type of Business,Business Name,Benefited from the Scheme?,Satisfied with the Programme?,Remarks\n"
            ."1,2026-01-10,Person B,3520100000002,03002222222,Multan,1000000,Connected,Yes,Trading,Null,Yes,Yes,Null\n";
        $this->assertSame(CallCenterUpload::STATUS_DONE, $this->upload(InitiativeFile::TYPE_OUR_VISITS, 'more.csv', $more)->status);

        $kept = $this->kept();
        $this->assertSame(7, $kept->calls);
        $this->assertSame(app(AsaanKarobarCardDashboard::class)->summary()['people'], $kept->people);
        $this->assertSame('2026-01-10', $kept->last_call_on->format('Y-m-d'));
        $this->assertSame($this->currentSource(), $kept->source);
    }

    public function test_tertiarys_patients_counted_for_all_dates_refresh_its_totals(): void
    {
        $tertiary = Initiative::where('table_name', 'shcme_tertiary_hospitals_feedback')->firstOrFail();
        // Counting Tertiary's patients needs MySQL (the tests run on SQLite): only what follows the count is checked.
        $dashboard = $this->mock(TertiaryHospitalsDashboard::class, fn ($mock) => $mock->shouldReceive('countPeople')->twice()->andReturn([]));
        Queue::fake();

        (new CountTertiaryHospitalPatients('2025-01-01', '2025-01-31'))->handle($dashboard);
        Queue::assertNotPushed(RefreshCampaignTotals::class);

        (new CountTertiaryHospitalPatients)->handle($dashboard);
        Queue::assertPushed(RefreshCampaignTotals::class, fn (RefreshCampaignTotals $job) => $job->initiativeId === $tertiary->id);
    }

    public function test_the_command_works_out_every_campaigns_totals(): void
    {
        // Tertiary's figures need MySQL (the tests run on SQLite), so here it has no totals set up and is skipped.
        config(['call_center.campaigns.shcme_tertiary_hospitals_feedback.summary' => null]);
        $this->uploadBoth();
        CallCenterCampaignTotal::query()->delete();

        $this->artisan('call-center:refresh-totals')
            ->expectsOutputToContain('skipped: Tertiary Hospitals')
            ->assertSuccessful();

        $this->assertSame(4, CallCenterCampaignTotal::count());
        $this->assertSame(6, $this->kept()->calls);
        $this->assertTrue(CallCenterCampaignTotal::get()->every(fn (CallCenterCampaignTotal $kept) => $kept->source !== ''));

        $this->artisan('call-center:refresh-totals', ['campaign' => 'not_a_campaign'])->assertFailed();

        Queue::fake();
        $this->artisan('call-center:refresh-totals', ['campaign' => 'ind_asaan_karobar_card', '--queue' => true])->assertSuccessful();
        Queue::assertPushed(RefreshCampaignTotals::class, 1);
    }

    public function test_the_call_tables_have_the_sr_no_index(): void
    {
        $this->assertTrue(Schema::hasIndex('hed_honhaar_scholarship', 'hed_honhaar_calls_sr_index'));
        $this->assertTrue(Schema::hasIndex('ind_asaan_karobar_card', 'ind_akc_calls_sr_index'));
        $this->assertTrue(Schema::hasIndex('bor_arazi_record_centers', 'bor_arc_calls_sr_index'));
        $this->assertTrue(Schema::hasIndex('hudphe_apni_chhat_apna_ghar', 'acag_calls_sr_index'));
    }
}
