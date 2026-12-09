<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Special Education's department response file: one report per institute visit, one row per issue, the
// institute's Sr, district and name written once (AppendingReportResponseImport). Each upload adds new
// reports and replaces changed ones; every file is kept; any heading or row problem saves nothing.
class SpecialEducationResponseAppendTest extends TestCase
{
    use RefreshDatabase;

    private const HEADINGS = ['Sr.No.', 'District', 'Institute Name', 'Overall Key Issues', 'Department Response', 'SMU Report Date', 'Department Response Date'];

    private User $admin;

    private Initiative $initiative;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-09 10:00:00');
        Storage::fake('local');
        $department = Department::create(['code' => 'SPE', 'name' => 'Special Education']);
        $this->seed(AccessControlSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->initiative = Initiative::create([
            'department_id' => $department->id,
            'table_name' => 'special_education_institutes',
            'name' => 'Special Education Institutes',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_each_upload_adds_new_reports_replaces_changed_ones_and_keeps_every_file(): void
    {
        $first = [
            ['1', 'Lahore', 'Govt. Special School A', 'Shortage of teachers', 'Posts advertised', '18.04.2025', '25.04.2025'],
            ['', '', '', 'No bus', '', '18.04.2025', ''],
            ['2', 'Multan', 'Govt. Special School B', 'Washrooms unclean', 'Cleaned', '20.04.2025', '28.04.2025'],
        ];
        $this->upload('Responses.csv', self::HEADINGS, $first);
        $this->assertSame(['added' => 2, 'updated' => 0, 'unchanged' => 0], $this->counts());
        $this->assertSame(3, DB::table('special_education_institutes_responses')->count());

        // The department answered the second issue of school A, and added school C.
        $second = $first;
        $second[1][4] = 'Bus provided';
        $second[] = ['3', 'Lahore', 'Govt. Special School C', 'No ramp', 'Ramp built', '02.05.2025', '10.05.2025'];
        $this->upload('Responses again.csv', self::HEADINGS, $second);
        $this->assertSame(['added' => 1, 'updated' => 1, 'unchanged' => 1], $this->counts());

        $this->upload('Responses again.csv', self::HEADINGS, $second);
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 3], $this->counts());

        $this->assertSame(4, DB::table('special_education_institutes_responses')->count());
        $this->assertSame('Bus provided', DB::table('special_education_institutes_responses')->where('issue', 'No bus')->value('response'));
        $this->assertSame(3, $this->initiative->files()->count());
    }

    public function test_a_reply_date_after_today_is_read_with_day_and_month_swapped_and_listed(): void
    {
        $this->upload('Responses.csv', self::HEADINGS, [
            ['1', 'Lahore', 'Govt. Special School A', 'Shortage of teachers', 'Posts advertised', '23.08.2026', '11.12.2026'],
        ]);

        $result = session('psrpImport');
        $this->assertSame(1, $result['added']);
        $this->assertSame([['row' => 2, 'column' => 'Department Response Date', 'from' => '11-12-2026', 'to' => '12-11-2026']], $result['swappedDates']);
        $this->assertSame('2026-11-12', substr(DB::table('special_education_institutes_responses')->value('responded_at'), 0, 10));
    }

    public function test_a_future_date_that_cannot_be_swapped_or_a_typed_year_saves_nothing(): void
    {
        $this->upload('Responses.csv', self::HEADINGS, [
            ['1', 'Lahore', 'Govt. Special School A', 'Shortage of teachers', 'Posts advertised', '07/05/202', '25.05.2025'],
            ['2', 'Lahore', 'Govt. Special School B', 'No bus', 'Bus provided', '23.08.2026', '25.12.2026'],
        ]);

        $result = session('psrpImport');
        $this->assertSame([2, 3], array_column($result['problems'], 'row'));
        $this->assertStringContainsString('not a date', $result['problems'][0]['message']);
        $this->assertStringContainsString('in the future', $result['problems'][1]['message']);
        $this->assertSame(0, DB::table('special_education_institutes_responses')->count());
        $this->assertSame(0, $this->initiative->files()->count());
    }

    public function test_a_changed_heading_saves_nothing(): void
    {
        $headings = self::HEADINGS;
        $headings[3] = 'Key Issues';

        $this->upload('Responses.csv', $headings, [
            ['1', 'Lahore', 'Govt. Special School A', 'Shortage of teachers', 'Posts advertised', '18.04.2025', '25.04.2025'],
        ]);

        $messages = array_column(session('psrpImport')['problems'], 'message', 'column');
        $this->assertStringContainsString('is not in', $messages['Column D']);
        $this->assertStringContainsString('is missing', $messages['Overall Key Issues']);
        $this->assertSame(0, $this->initiative->files()->count());
    }

    public function test_deleting_a_response_file_keeps_its_replies(): void
    {
        $this->upload('Responses.csv', self::HEADINGS, [
            ['1', 'Lahore', 'Govt. Special School A', 'Shortage of teachers', 'Posts advertised', '18.04.2025', '25.04.2025'],
        ]);
        $file = $this->initiative->files()->firstOrFail();

        $this->actingAs($this->admin)->delete(route('initiatives.files.destroy', [$this->initiative, $file]))->assertRedirect();

        $this->assertNull(InitiativeFile::find($file->id));
        $this->assertSame(1, DB::table('special_education_institutes_responses')->whereNull('initiative_file_id')->count());
    }

    private function upload(string $name, array $headings, array $rows)
    {
        $csv = implode("\n", array_map(
            fn ($values) => implode(',', array_map(fn ($value) => '"'.str_replace('"', '""', (string) $value).'"', $values)),
            [$headings, ...$rows]
        ));

        return $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->createWithContent($name, $csv),
        ]);
    }

    private function counts(): array
    {
        $result = session('psrpImport');
        $this->assertArrayNotHasKey('failure', $result, $result['failure'] ?? '');

        return array_intersect_key($result, array_flip(['added', 'updated', 'unchanged']));
    }
}
